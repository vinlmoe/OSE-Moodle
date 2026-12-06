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
use mod_ose\local\calc\analyser;
use mod_ose\local\calc\analysis_context;
use mod_ose\local\calc\evaluator;
use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\calc\line_attributes;
use mod_ose\local\verification\vocabulary;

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
            $tables[$table['id']] = ['keys' => count($table['keys']), 'type' => self::table_type($table)];
            $this->check_table($table);
        }
        $lists = array_column($content['lists'], 'id');
        foreach ($content['lists'] as $list) {
            if (array_diff($list['realised'], $list['values'])) {
                $this->error('config:realisednotinlist', $list['id']);
            }
        }
        foreach ($content['trainings'] as $training) {
            if (
                !in_array($training['count'], \mod_ose\local\activity\training::COUNTS, true)
                    || !in_array($training['proof'], \mod_ose\local\activity\training::PROOFS, true)
            ) {
                $this->error('config:trainingkind', $training['id']);
            }
        }
        foreach (referential::problems($content) as [$key, $a]) {
            $this->error($key, $a);
        }
        $base = [];
        foreach ($content['variables'] as $variable) {
            if (trim((string) $variable['value']) === '') {
                $this->error('config:variableempty', $variable['id']);
            }
            $base[$variable['id']] = is_numeric(str_replace(',', '.', trim((string) $variable['value'])))
                ? analyser::NUMBER : analyser::STRING;
        }
        $base += agent_calculator::ATTRIBUTE_TYPES;

        // Un même identifiant ne peut pas désigner deux choses dans une formule.
        $indicators = [];
        foreach (config_manager::FORMULA_SECTIONS as $section) {
            $indicators = array_merge($indicators, array_column($content[$section], 'id'));
        }
        $bilan = \mod_ose\local\output\vocabulary::bilan_identifiers($content);
        $names = array_merge($variables, $attributes, $indicators, $bilan);
        foreach (array_diff_assoc($names, array_unique($names)) as $duplicate) {
            $this->error('config:ambiguousid', $duplicate);
        }

        // Attributs de ligne que lisent les agrégats : les champs de toutes les rubriques et ceux
        // que le moteur ajoute. Un champ de types différents selon la rubrique n'a pas de type sûr.
        $allfields = [];
        $rubricfields = [];
        foreach ($content['rubrics'] as $rubric) {
            $rubricfields[$rubric['id']] = $this->check_rubric($rubric, $lists);
            foreach ($rubric['fields'] as $field) {
                $type = self::field_type((string) $field['type']);
                $known = $allfields[$field['id']] ?? $type;
                $allfields[$field['id']] = $known === $type ? $type : analyser::ANY;
            }
        }
        $lineattributes = line_attributes::NAMES + $allfields;

        foreach ($content['rubrics'] as $rubric) {
            $fields = [];
            foreach ($rubric['fields'] as $field) {
                $fields[$field['id']] = self::field_type((string) $field['type']);
            }
            $context = $this->context($base + $fields, $tables, $lists, null);
            // Une rubrique sans formule n'ouvre droit à rien, ou reçoit son eqTD par saisie directe.
            if (trim((string) $rubric['formula']) !== '') {
                $this->check_formula($rubric['formula'], $context, $rubric['id']);
            }
            foreach ($rubric['caps'] as $cap) {
                $label = $rubric['id'] . ' / ' . $cap['id'];
                if (trim((string) $cap['condition']) !== '') {
                    $this->check_formula($cap['condition'], $context, $label);
                }
                $capcontext = $this->context($base + [self::CAP_TOTAL => analyser::NUMBER], $tables, $lists, null);
                $this->check_formula($cap['formula'], $capcontext, $label);
            }
        }

        $graph = [];
        $indicatortypes = array_fill_keys($indicators, analyser::ANY);
        foreach (config_manager::FORMULA_SECTIONS as $section) {
            // La synthèse lit l'agent et ses lignes par les agrégats ; un circuit se décide ligne
            // par ligne ; les autres sections pourront lire une ligne et l'agent.
            if ($section === 'synthesis') {
                $context = $this->context($base + $indicatortypes, $tables, $lists, $lineattributes);
            } else if ($section === 'circuits') {
                $context = $this->context($base + $indicatortypes + $allfields, $tables, $lists, null);
            } else if ($section === 'payment') {
                // Le paiement lit les colonnes du bilan, les indicateurs et l'agent, sans les lignes.
                $context = $this->context(
                    $base + $indicatortypes + array_fill_keys($bilan, analyser::NUMBER),
                    $tables,
                    $lists,
                    null
                );
            } else if ($section === 'cneca') {
                // La ventilation CNECA se décide ligne par ligne, sur ses champs et ses attributs.
                $context = $this->context($base + $allfields + line_attributes::NAMES, $tables, $lists, null);
            } else {
                $context = $this->context($base + $indicatortypes + $allfields, $tables, $lists, $lineattributes);
            }
            foreach ($content[$section] as $item) {
                // Un circuit sans condition n'est attribué que par le validateur.
                if (in_array($section, ['circuits', 'cneca'], true) && trim((string) $item['formula']) === '') {
                    $graph[$item['id']] = [];
                    continue;
                }
                $validation = $this->check_formula($item['formula'], $context, $item['id']);
                $graph[$item['id']] = $validation ? array_values(array_intersect($validation->references, $indicators)) : [];
            }
        }
        $this->check_cycles($graph);
        $this->check_references($content, array_keys($allfields), $indicators, $bilan);
        $this->check_verification($content, $rubricfields);
        $this->check_outputs($content);

        return $this->errors;
    }

    /**
     * Contrôle les variables qui désignent un élément du paramétrage par son identifiant ou par
     * une valeur de liste : une faute de frappe y désactiverait une règle sans bruit (le moteur
     * ne trouverait jamais la rubrique, le circuit ou le contexte nommé).
     *
     * Familles reconnues par leur préfixe : rubrique_* (rubrique), champ_* (champ d'une
     * rubrique), circuit_* (circuit), indicateur_* (indicateur ou colonne du bilan), contexte_*
     * (valeur de la liste du champ des contextes), realise_* (valeur de la liste du champ
     * « réalisé »), tc_ete_type et hp_type_ete (valeur de la liste du champ des types d'heure).
     *
     * @param array $content Paramétrage.
     * @param string[] $fields Identifiants des champs de toutes les rubriques.
     * @param string[] $indicators Identifiants des indicateurs.
     * @param string[] $bilan Colonnes du bilan.
     */
    private function check_references(array $content, array $fields, array $indicators, array $bilan): void {
        $values = [];
        foreach ($content['variables'] as $variable) {
            $values[$variable['id']] = trim((string) $variable['value']);
        }
        $lists = array_column($content['lists'], 'values', 'id');
        // Liste d'un champ, désigné par sa variable champ_<nom> ou par son nom.
        $listof = static function (string $canonical) use ($content, $values, $lists): ?array {
            $id = $values['champ_' . $canonical] ?? $canonical;
            foreach ($content['rubrics'] as $rubric) {
                foreach ($rubric['fields'] as $field) {
                    if ($field['id'] === $id && !empty($field['list']) && isset($lists[$field['list']])) {
                        return $lists[$field['list']];
                    }
                }
            }
            return null;
        };
        $families = [
            'rubrique_' => array_column($content['rubrics'], 'id'),
            'champ_' => $fields,
            'circuit_' => array_column($content['circuits'], 'id'),
            'indicateur_' => array_merge($indicators, $bilan),
            'contexte_' => $listof('contexte'),
            'realise_' => $listof('realise'),
        ];
        $types = $listof('type_heure');
        foreach ($values as $id => $value) {
            if ($value === '') {
                continue;
            }
            $known = null;
            if ($id === 'tc_ete_type' || $id === 'hp_type_ete') {
                $known = $types;
            } else {
                foreach ($families as $prefix => $targets) {
                    if (strpos($id, $prefix) === 0) {
                        $known = $targets;
                        break;
                    }
                }
            }
            if ($known !== null && !in_array($value, $known, true)) {
                $this->error('config:variabletarget', (object) ['variable' => $id, 'value' => $value]);
            }
        }
    }

    /**
     * Contrôle les circuits de validation et les règles de validation d'office : rôles,
     * rubriques, champs et circuits connus.
     *
     * @param array $content Paramétrage.
     * @param array $rubricfields Rubrique => identifiants de ses champs.
     */
    private function check_verification(array $content, array $rubricfields): void {
        $circuits = array_column($content['circuits'], 'id');
        foreach ($content['circuits'] as $circuit) {
            if (!in_array($circuit['role'], vocabulary::ROLES, true)) {
                $this->error('config:circuitrole', $circuit['id']);
            }
        }
        foreach ($content['rules'] as $rule) {
            $id = $rule['id'];
            if (!isset($rubricfields[$rule['rubric']])) {
                $this->error('config:rulerubric', $id);
                continue;
            }
            if ($rule['category'] !== '' && !in_array($rule['category'], vocabulary::CATEGORIES, true)) {
                $this->error('config:rulecategory', $id);
            }
            foreach ($rule['initialcategories'] as $category) {
                if (!in_array($category, vocabulary::CATEGORIES, true)) {
                    $this->error('config:rulecategory', $id);
                }
            }
            if (!in_array($rule['scope'], vocabulary::SCOPES, true)) {
                $this->error('config:rulescope', $id);
            }
            if (!in_array($rule['compare'], vocabulary::COMPARES, true)) {
                $this->error('config:rulecompare', $id);
            }
            if (!in_array($rule['fallback'], vocabulary::FALLBACKS, true)) {
                $this->error('config:rulefallback', $id);
            }
            if (!is_numeric($rule['tolerance'])) {
                $this->error('config:ruletolerance', $id);
            }
            if (array_diff($rule['groupby'], $rubricfields[$rule['rubric']])) {
                $this->error('config:rulegroupby', $id);
            }
            $needscircuit = $rule['scope'] !== vocabulary::SCOPE_NEVER;
            $known = $rule['circuit'] === vocabulary::CIRCUIT_OF_LINE || in_array($rule['circuit'], $circuits, true);
            if (($needscircuit || $rule['circuit'] !== '') && !$known) {
                $this->error('config:rulecircuit', $id);
            }
        }
    }

    /**
     * Contrôle les indicateurs de paiement et la ventilation CNECA : rôles et axes connus, un
     * rôle tenu au plus une fois.
     *
     * @param array $content Paramétrage.
     */
    private function check_outputs(array $content): void {
        $roles = [];
        foreach ($content['payment'] as $item) {
            if (!in_array($item['role'], \mod_ose\local\output\vocabulary::PAY_ROLES, true)) {
                $this->error('config:payrole', $item['id']);
            } else if ($item['role'] !== '' && isset($roles[$item['role']])) {
                $this->error('config:payroletwice', $item['id']);
            }
            $roles[$item['role']] = true;
        }
        foreach ($content['cneca'] as $item) {
            if (!in_array($item['axis'], \mod_ose\local\output\vocabulary::AXES, true)) {
                $this->error('config:cnecaaxis', $item['id']);
            }
        }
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
     * @param analysis_context $context Ce que la formule peut lire.
     * @param string $owner Élément qui porte la formule.
     * @return \mod_ose\local\calc\validation|null Nul si la formule est fautive.
     */
    private function check_formula(string $formula, analysis_context $context, string $owner) {
        if ($this->evaluator instanceof formula_evaluator) {
            $validation = $this->evaluator->analyse($formula, $context);
        } else {
            $keys = array_map(static function (array $table): int {
                return $table['keys'];
            }, $context->tables);
            $validation = $this->evaluator->validate($formula, array_keys($context->identifiers), $keys);
        }
        foreach ($validation->messages() as $message) {
            $this->error('config:formulaerror', ['owner' => $owner, 'message' => $message]);
        }
        return $validation->is_valid() ? $validation : null;
    }

    /**
     * Contexte d'analyse d'une formule.
     *
     * @param array $identifiers Identifiant => type.
     * @param array $tables Table => ['keys', 'type'].
     * @param string[] $lists Listes.
     * @param array|null $lineattributes Attributs de ligne des agrégats ; nul si les agrégats sont refusés.
     * @return analysis_context
     */
    private function context(array $identifiers, array $tables, array $lists, ?array $lineattributes): analysis_context {
        $context = new analysis_context();
        foreach ($identifiers as $name => $type) {
            $context->identifiers[mb_strtolower((string) $name)] = $type;
        }
        foreach ($tables as $name => $table) {
            $context->tables[mb_strtolower((string) $name)] = $table;
        }
        $context->lists = array_values($lists);
        $context->aggregates = $lineattributes !== null;
        $context->lineattributes = $lineattributes === null ? [] : array_change_key_case($lineattributes, CASE_LOWER);
        return $context;
    }

    /**
     * Type d'un champ de rubrique dans une formule.
     *
     * @param string $type Type du champ.
     * @return string
     */
    private static function field_type(string $type): string {
        switch ($type) {
            case 'number':
                return analyser::NUMBER;
            case 'bool':
                return analyser::BOOL;
        }
        return analyser::STRING;
    }

    /**
     * Type des valeurs d'une table : nombre si toutes en sont, texte si aucune n'en est.
     *
     * @param array $table Table.
     * @return string
     */
    private static function table_type(array $table): string {
        $numeric = 0;
        foreach ($table['rows'] as $row) {
            $numeric += is_numeric(str_replace(',', '.', trim((string) ($row['value'] ?? '')))) ? 1 : 0;
        }
        if ($table['rows'] && $numeric === count($table['rows'])) {
            return analyser::NUMBER;
        }
        return $numeric === 0 && $table['rows'] ? analyser::STRING : analyser::ANY;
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
