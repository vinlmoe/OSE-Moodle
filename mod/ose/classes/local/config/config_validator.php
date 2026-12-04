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

namespace mod_ose\local\config;

use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\evaluator;

/**
 * Contrôle d'un paramétrage avant son enregistrement : structure, identifiants, formules,
 * références circulaires. Rien n'est enregistré tant qu'il reste une erreur.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_validator {
    /** Types de champ d'une rubrique. */
    const FIELD_TYPES = ['text', 'number', 'list', 'date', 'bool'];

    /** Identifiant que la formule d'un plafond lit : le total de la rubrique pour l'agent. */
    const CAP_TOTAL = 'total';

    /** @var evaluator Interpréteur. */
    private $evaluator;

    /** @var string[] Erreurs relevées. */
    private $errors = [];

    /**
     * Constructeur.
     *
     * @param evaluator $evaluator Interpréteur.
     */
    public function __construct(evaluator $evaluator) {
        $this->evaluator = $evaluator;
    }

    /**
     * Contrôle un paramétrage.
     *
     * @param array $content Paramétrage normalisé.
     * @return string[] Messages d'erreur ; vide si le paramétrage est acceptable.
     */
    public function validate(array $content): array {
        $this->errors = [];
        foreach (config_manager::SECTIONS as $section) {
            $this->check_ids($section, $content[$section]);
        }

        $variables = array_column($content['variables'], 'id');
        $attributes = array_keys(agent_calculator::ATTRIBUTES);
        $tables = [];
        foreach ($content['tables'] as $table) {
            $tables[$table['id']] = count($table['keys']);
            $this->check_table($table);
        }
        $lists = array_column($content['lists'], 'id');
        foreach ($content['lists'] as $list) {
            if (array_diff($list['realised'], $list['values'])) {
                $this->error('config:realisednotinlist', $list['id']);
            }
        }
        foreach ($content['variables'] as $variable) {
            if (trim((string) $variable['value']) === '') {
                $this->error('config:variableempty', $variable['id']);
            }
        }

        // Un même identifiant ne peut pas désigner deux choses dans une formule.
        $indicators = [];
        foreach (config_manager::FORMULA_SECTIONS as $section) {
            $indicators = array_merge($indicators, array_column($content[$section], 'id'));
        }
        $names = array_merge($variables, $attributes, $indicators);
        foreach (array_diff_assoc($names, array_unique($names)) as $duplicate) {
            $this->error('config:ambiguousid', $duplicate);
        }

        $allfields = [];
        foreach ($content['rubrics'] as $rubric) {
            $fields = $this->check_rubric($rubric, $lists);
            $allfields = array_merge($allfields, $fields);
            $known = array_merge($variables, $attributes, $fields);
            // Une rubrique sans formule n'ouvre droit à rien, ou reçoit son eqTD par saisie directe.
            if (trim((string) $rubric['formula']) !== '') {
                $this->check_formula($rubric['formula'], $known, $tables, $rubric['id']);
            }
            foreach ($rubric['caps'] as $cap) {
                $label = $rubric['id'] . ' / ' . $cap['id'];
                if (trim((string) $cap['condition']) !== '') {
                    $this->check_formula($cap['condition'], $known, $tables, $label);
                }
                $this->check_formula($cap['formula'], array_merge($variables, $attributes, [self::CAP_TOTAL]), $tables, $label);
            }
        }

        $graph = [];
        foreach (config_manager::FORMULA_SECTIONS as $section) {
            // La synthèse ne lit que l'agent ; les autres sections pourront aussi lire une ligne.
            $known = array_merge($variables, $attributes, $indicators, $section === 'synthesis' ? [] : $allfields);
            foreach ($content[$section] as $item) {
                $validation = $this->check_formula($item['formula'], $known, $tables, $item['id']);
                $graph[$item['id']] = $validation ? array_intersect($validation->references, $indicators) : [];
            }
        }
        $this->check_cycles($graph);

        return $this->errors;
    }

    /**
     * Ajoute une erreur.
     *
     * @param string $key Clé de chaîne.
     * @param mixed $a Paramètre de la chaîne.
     */
    private function error(string $key, $a = null): void {
        $this->errors[] = get_string($key, 'mod_ose', $a);
    }

    /**
     * Contrôle les identifiants d'une section : forme et unicité.
     *
     * @param string $section Section.
     * @param array $items Éléments.
     */
    private function check_ids(string $section, array $items): void {
        $seen = [];
        foreach ($items as $item) {
            $id = (string) ($item['id'] ?? '');
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $id)) {
                $this->error('config:badid', $id === '' ? '∅' : $id);
            } else if (isset($seen[$id])) {
                $this->error('config:duplicateid', $id);
            }
            $seen[$id] = true;
        }
    }

    /**
     * Contrôle une table : chaque ligne a autant de clés que la table en déclare.
     *
     * @param array $table Table.
     */
    private function check_table(array $table): void {
        if (!$table['keys']) {
            $this->error('config:tablenokey', $table['id']);
        }
        foreach ($table['rows'] as $index => $row) {
            if (count($row['keys']) !== count($table['keys'])) {
                $this->error('config:tablerowkeys', ['table' => $table['id'], 'row' => $index + 1]);
            }
        }
    }

    /**
     * Contrôle les champs d'une rubrique.
     *
     * @param array $rubric Rubrique.
     * @param string[] $lists Identifiants des listes de valeurs.
     * @return string[] Identifiants des champs.
     */
    private function check_rubric(array $rubric, array $lists): array {
        $this->check_ids('fields', $rubric['fields']);
        $this->check_ids('caps', $rubric['caps']);
        $fields = array_column($rubric['fields'], 'id');
        foreach ($rubric['fields'] as $field) {
            $a = ['rubric' => $rubric['id'], 'field' => $field['id']];
            if (!in_array($field['type'], self::FIELD_TYPES, true)) {
                $this->error('config:fieldtype', $a);
            }
            if ($field['type'] === 'list' && !in_array($field['list'], $lists, true)) {
                $this->error('config:fieldlist', $a);
            }
        }
        if ($rubric['base'] !== '' && !in_array($rubric['base'], $fields, true)) {
            $this->error('config:rubricbase', $rubric['id']);
        }
        return $fields;
    }

    /**
     * Contrôle une formule et rapporte ses erreurs en nommant l'élément qui la porte.
     *
     * @param string $formula Formule.
     * @param string[] $known Identifiants permis.
     * @param int[] $tables Tables : identifiant => nombre de clés.
     * @param string $owner Élément qui porte la formule.
     * @return \mod_ose\local\calc\validation|null Nul si la formule est fautive.
     */
    private function check_formula(string $formula, array $known, array $tables, string $owner) {
        $validation = $this->evaluator->validate($formula, $known, $tables);
        foreach ($validation->messages() as $message) {
            $this->error('config:formulaerror', ['owner' => $owner, 'message' => $message]);
        }
        return $validation->is_valid() ? $validation : null;
    }

    /**
     * Cherche les références circulaires entre indicateurs.
     *
     * @param array $graph Indicateur => indicateurs qu'il lit.
     */
    private function check_cycles(array $graph): void {
        $done = [];
        $reported = [];
        $visit = function (string $node, array $path) use (&$visit, &$done, &$reported, $graph): void {
            if (in_array($node, $path, true)) {
                $cycle = array_slice($path, array_search($node, $path, true));
                $key = $cycle;
                sort($key);
                $key = implode(',', $key);
                if (!isset($reported[$key])) {
                    $reported[$key] = true;
                    $this->error('config:circular', implode(' → ', array_merge($cycle, [$node])));
                }
                return;
            }
            if (isset($done[$node])) {
                return;
            }
            foreach ($graph[$node] ?? [] as $next) {
                $visit($next, array_merge($path, [$node]));
            }
            $done[$node] = true;
        };
        foreach (array_keys($graph) as $node) {
            $visit($node, []);
        }
    }
}
