<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_ose\local\verification;

use mod_ose\local\calc\decimal;

/**
 * Validation d'office des lignes d'un agent, selon les règles du paramétrage : une proposition,
 * toujours modifiable par le validateur. Classe pure : elle reçoit les lignes appariées et
 * calculées, et rend pour chacune un état, un circuit et la règle appliquée.
 *
 * Dans tous les cas : une ligne non réalisée ou absente n'est pas comptée ; une ligne dont l'eqTD
 * n'est pas calculable est « Incomplète » ; une ligne ajoutée ou en hausse est « A vérifier » ; une
 * ligne sans règle active, ou sous une règle désactivée, attend le validateur.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auto_validator {
    /** @var array[] Règles du paramétrage, dans leur ordre. */
    private $rules;

    /** @var string[] Circuits connus. */
    private $circuits;

    /** @var callable fonction(string $rubric): string — champ de base d'une rubrique. */
    private $basefield;

    /**
     * Constructeur.
     *
     * @param array[] $rules Règles (section « rules » du paramétrage).
     * @param string[] $circuits Identifiants des circuits.
     * @param callable $basefield fonction(string $rubric): string.
     */
    public function __construct(array $rules, array $circuits, callable $basefield) {
        $this->rules = $rules;
        $this->circuits = $circuits;
        $this->basefield = $basefield;
    }

    /**
     * Règle qui s'applique à une ligne déclarée : la première de sa rubrique dont la catégorie
     * convient.
     *
     * @param string $rubric Rubrique.
     * @param string $category Catégorie.
     * @return array|null
     */
    public function rule_for(string $rubric, string $category): ?array {
        foreach ($this->rules as $rule) {
            if ($rule['rubric'] === $rubric && ($rule['category'] === '' || $rule['category'] === $category)) {
                return $rule;
            }
        }
        return null;
    }

    /**
     * Valeur comparée d'une ligne.
     *
     * @param array $rule Règle.
     * @param array $line Ligne : rubric, data, eqtd, capped.
     * @return decimal|null
     */
    private function value(array $rule, array $line): ?decimal {
        switch ($rule['compare']) {
            case vocabulary::COMPARE_BASE:
                $field = ($this->basefield)((string) $line['rubric']);
                $value = $field === '' ? null : decimal::of((string) ($line['data'][$field] ?? ''));
                // Une valeur de base vide (une réunion sans durée, un encadrement sans nombre) vaut une unité dans
                // les barèmes ; elle se compare à l'identique.
                return $value ?? decimal::of(1);
            case vocabulary::COMPARE_CAPPED_EQTD:
                return $line['capped'] ?? null;
        }
        return $line['eqtd'] ?? null;
    }

    /**
     * Clé du groupe d'une ligne : la règle, puis les valeurs de ses champs de regroupement.
     *
     * @param array $rule Règle.
     * @param array $line Ligne.
     * @return string
     */
    private static function group(array $rule, array $line): string {
        $parts = [$rule['id']];
        if ($rule['scope'] === vocabulary::SCOPE_GROUP) {
            foreach ($rule['groupby'] as $field) {
                $parts[] = \core_text::strtolower(trim((string) ($line['data'][$field] ?? '')));
            }
        }
        return implode("\x1f", $parts);
    }

    /**
     * Propose un état pour chaque ligne d'un agent.
     *
     * @param array[] $items Lignes : declared (rubric, data, eqtd, capped, category, circuit) ou nul,
     *      initial (rubric, data, eqtd, capped, category) ou nul, nature.
     * @return array[] Même ordre : [status, circuit, rule].
     */
    public function propose(array $items): array {
        // Totaux par groupe : déclaré des lignes que la règle couvre, initial des lignes initiales
        // de la même rubrique dans les catégories retenues.
        $declaredtotals = [];
        $initialtotals = [];
        $rules = [];
        foreach ($items as $index => $item) {
            $declared = $item['declared'];
            if (!$declared || $declared['category'] === vocabulary::CATEGORY_NOTREALISED) {
                continue;
            }
            $rule = $this->rule_for($declared['rubric'], $declared['category']);
            $rules[$index] = $rule;
            if (!$rule || !in_array($rule['scope'], [vocabulary::SCOPE_AGENT, vocabulary::SCOPE_GROUP], true)) {
                continue;
            }
            $key = self::group($rule, $declared);
            $value = $this->value($rule, $declared);
            $declaredtotals[$key] = ($declaredtotals[$key] ?? decimal::zero())->add($value ?? decimal::zero());
        }
        foreach ($this->rules as $rule) {
            if (!in_array($rule['scope'], [vocabulary::SCOPE_AGENT, vocabulary::SCOPE_GROUP], true)) {
                continue;
            }
            $categories = $rule['initialcategories'] ?: ($rule['category'] !== '' ? [$rule['category']] : vocabulary::CATEGORIES);
            foreach ($items as $item) {
                $initial = $item['initial'];
                if (!$initial || $initial['rubric'] !== $rule['rubric'] || !in_array($initial['category'], $categories, true)) {
                    continue;
                }
                if ($initial['category'] === vocabulary::CATEGORY_NOTREALISED) {
                    continue;
                }
                $key = self::group($rule, $initial);
                $initialtotals[$key] = ($initialtotals[$key] ?? decimal::zero())->add($this->value($rule, $initial)
                    ?? decimal::zero());
            }
        }

        $result = [];
        foreach ($items as $index => $item) {
            $result[$index] = $this->decide($item, $rules[$index] ?? null, $declaredtotals, $initialtotals);
        }
        return $result;
    }

    /**
     * État proposé pour une ligne.
     *
     * @param array $item Ligne.
     * @param array|null $rule Règle qui s'applique.
     * @param decimal[] $declaredtotals Totaux déclarés par groupe.
     * @param decimal[] $initialtotals Totaux initiaux par groupe.
     * @return array [status, circuit, rule]
     */
    private function decide(array $item, ?array $rule, array $declaredtotals, array $initialtotals): array {
        $declared = $item['declared'];
        $initial = $item['initial'];
        if (!$declared || $declared['category'] === vocabulary::CATEGORY_NOTREALISED) {
            return [vocabulary::STATUS_NOTCOUNTED, '', ''];
        }
        if ($declared['eqtd'] === null) {
            return [vocabulary::STATUS_INCOMPLETE, '', $rule['id'] ?? ''];
        }
        if (!$rule) {
            return [vocabulary::STATUS_TOCHECK, '', ''];
        }
        $tocheck = [vocabulary::STATUS_TOCHECK, '', $rule['id']];
        if (!$rule['enabled'] || $rule['scope'] === vocabulary::SCOPE_NEVER) {
            return $tocheck;
        }
        $circuit = $rule['circuit'] === vocabulary::CIRCUIT_OF_LINE ? (string) ($declared['circuit'] ?? '') : $rule['circuit'];
        if ($circuit === '' || !in_array($circuit, $this->circuits, true)) {
            // Un circuit inconnu n'est jamais validé d'office.
            return $tocheck;
        }
        // Une ligne ajoutée, ou dont la valeur comparée augmente, attend toujours le validateur.
        $tolerance = decimal::of((string) $rule['tolerance']) ?? decimal::zero();
        $value = $this->value($rule, $declared);
        $before = $initial ? $this->value($rule, $initial) : null;
        if (!$initial || $value === null || $before === null || $value->cmp($before->add($tolerance)) > 0) {
            return $tocheck;
        }
        $validated = [vocabulary::STATUS_VALIDATED, $circuit, $rule['id']];
        switch ($rule['scope']) {
            case vocabulary::SCOPE_FIXED:
            case vocabulary::SCOPE_LINE:
                return $validated;
        }
        $key = self::group($rule, $declared);
        $total = $declaredtotals[$key] ?? decimal::zero();
        $limit = ($initialtotals[$key] ?? decimal::zero())->add($tolerance);
        if ($total->cmp($limit) <= 0) {
            return $validated;
        }
        if ($rule['fallback'] === vocabulary::FALLBACK_IDENTICAL && $item['nature'] === classifier::NATURE_IDENTICAL) {
            return $validated;
        }
        return $tocheck;
    }
}
