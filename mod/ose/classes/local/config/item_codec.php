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

/**
 * Passage d'un élément du paramétrage à son formulaire de saisie, et retour.
 *
 * Les parties à plusieurs colonnes (lignes d'une table, champs et plafonds d'une rubrique) se
 * saisissent dans une zone de texte, une ligne par élément, colonnes séparées par « | ».
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class item_codec {
    /**
     * Valeurs du formulaire pour un élément.
     *
     * @param string $section Section.
     * @param array $item Élément normalisé.
     * @return array Champ du formulaire => valeur.
     */
    public static function to_form(string $section, array $item): array {
        $sep = ' ' . config_manager::COLUMN_SEPARATOR . ' ';
        $data = ['itemid' => $item['id'], 'label' => $item['label']];
        switch ($section) {
            case 'lists':
                return $data + ['listvalues' => implode("\n", $item['values']), 'realised' => implode("\n", $item['realised'])];
            case 'trainings':
                return $data + ['count' => $item['count'], 'proof' => $item['proof'], 'description' => $item['description']];
            case 'variables':
                return $data + ['value' => config_manager::format_scalar($item['value']), 'unit' => $item['unit'],
                    'description' => $item['description']];
            case 'tables':
                return $data + ['keys' => implode($sep, $item['keys']), 'rows' => config_manager::format_rows($item['rows'])];
            case 'referential':
                return $data + ['rubric' => $item['rubric'], 'list' => $item['list'], 'text' => $item['text'],
                    'ref' => $item['ref'], 'unit' => $item['unit'], 'counted' => (int) $item['counted'],
                    'description' => $item['description']];
            case 'rubrics':
                $fields = [];
                foreach ($item['fields'] as $field) {
                    $fields[] = implode($sep, [$field['id'], $field['label'], $field['type'], $field['list'],
                        (int) $field['required'], (int) $field['editable']]);
                }
                $caps = [];
                foreach ($item['caps'] as $cap) {
                    $caps[] = implode($sep, [$cap['id'], $cap['label'], $cap['condition'], $cap['formula']]);
                }
                return $data + ['enabled' => (int) $item['enabled'], 'fields' => implode("\n", $fields), 'base' => $item['base'],
                    'unit' => $item['unit'], 'direct' => (int) $item['direct'], 'formula' => $item['formula'],
                    'caps' => implode("\n", $caps)];
            case 'circuits':
                return $data + ['formula' => $item['formula'], 'description' => $item['description'],
                    'column' => $item['column'], 'role' => $item['role']];
            case 'payment':
                return $data + ['formula' => $item['formula'], 'description' => $item['description'], 'role' => $item['role']];
            case 'cneca':
                return $data + ['formula' => $item['formula'], 'description' => $item['description'], 'axis' => $item['axis']];
            case 'rules':
                return $data + ['rubric' => $item['rubric'], 'category' => $item['category'], 'enabled' => (int) $item['enabled'],
                    'scope' => $item['scope'], 'groupby' => implode(', ', $item['groupby']), 'compare' => $item['compare'],
                    'initialcategories' => implode(', ', $item['initialcategories']),
                    'tolerance' => config_manager::format_scalar($item['tolerance']), 'circuit' => $item['circuit'],
                    'fallback' => $item['fallback'], 'description' => $item['description']];
        }
        return $data + ['formula' => $item['formula'], 'description' => $item['description']];
    }

    /**
     * Élément décrit par un formulaire envoyé.
     *
     * @param string $section Section.
     * @param array $data Données du formulaire.
     * @return array Élément normalisé.
     */
    public static function from_form(string $section, array $data): array {
        $lines = static function (string $text): array {
            return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), 'strlen'));
        };
        $item = ['id' => $data['itemid'] ?? '', 'label' => $data['label'] ?? ''];
        switch ($section) {
            case 'lists':
                $item += ['values' => $lines($data['listvalues'] ?? ''), 'realised' => $lines($data['realised'] ?? '')];
                break;
            case 'trainings':
                $item += ['count' => $data['count'] ?? '', 'proof' => $data['proof'] ?? '',
                    'description' => $data['description'] ?? ''];
                break;
            case 'variables':
                $item += ['value' => $data['value'] ?? '', 'unit' => $data['unit'] ?? '',
                    'description' => $data['description'] ?? ''];
                break;
            case 'tables':
                $keys = config_manager::parse_columns($data['keys'] ?? '');
                $item += ['keys' => $keys[0] ?? [], 'rows' => config_manager::parse_rows($data['rows'] ?? '')];
                break;
            case 'referential':
                foreach (['rubric', 'list', 'text', 'ref', 'unit', 'description'] as $name) {
                    $item[$name] = $data[$name] ?? '';
                }
                $item['counted'] = !empty($data['counted']);
                break;
            case 'rubrics':
                $fields = [];
                foreach (config_manager::parse_columns($data['fields'] ?? '') as $columns) {
                    $columns = array_pad($columns, 6, '');
                    $fields[] = ['id' => $columns[0], 'label' => $columns[1], 'type' => $columns[2] !== '' ? $columns[2] : 'text',
                        'list' => $columns[3], 'required' => !empty($columns[4]), 'editable' => !empty($columns[5])];
                }
                $caps = [];
                foreach (config_manager::parse_columns($data['caps'] ?? '') as $columns) {
                    $columns = array_pad($columns, 4, '');
                    $caps[] = ['id' => $columns[0], 'label' => $columns[1], 'condition' => $columns[2], 'formula' => $columns[3]];
                }
                $item += ['enabled' => !empty($data['enabled']), 'fields' => $fields, 'base' => $data['base'] ?? '',
                    'unit' => $data['unit'] ?? '', 'direct' => !empty($data['direct']), 'formula' => $data['formula'] ?? '',
                    'caps' => $caps];
                break;
            case 'circuits':
                $item += ['formula' => $data['formula'] ?? '', 'description' => $data['description'] ?? '',
                    'column' => $data['column'] ?? '', 'role' => $data['role'] ?? ''];
                break;
            case 'payment':
                $item += ['formula' => $data['formula'] ?? '', 'description' => $data['description'] ?? '',
                    'role' => $data['role'] ?? ''];
                break;
            case 'cneca':
                $item += ['formula' => $data['formula'] ?? '', 'description' => $data['description'] ?? '',
                    'axis' => $data['axis'] ?? ''];
                break;
            case 'rules':
                foreach (
                    ['rubric', 'category', 'scope', 'groupby', 'compare', 'initialcategories', 'tolerance', 'circuit',
                        'fallback', 'description'] as $name
                ) {
                    $item[$name] = $data[$name] ?? '';
                }
                $item['enabled'] = !empty($data['enabled']);
                break;
            default:
                $item += ['formula' => $data['formula'] ?? '', 'description' => $data['description'] ?? ''];
        }
        return config_manager::normalise_item($section, $item);
    }

    /**
     * Ce qu'une formule d'une section peut lire, pour l'aide à la saisie.
     *
     * @param array $content Paramétrage.
     * @param string $section Section.
     * @param array|null $item Élément en cours de saisie, pour les champs de sa rubrique.
     * @return array variables, tables, fields, attributes, indicators, functions (listes de textes).
     */
    public static function available(array $content, string $section, ?array $item = null): array {
        $indicators = [];
        foreach (config_manager::FORMULA_SECTIONS as $formulasection) {
            $indicators = array_merge($indicators, array_column($content[$formulasection], 'id'));
        }
        $fields = $section === 'rubrics' && $item ? array_column($item['fields'], 'id') : [];
        if ($section === 'payment') {
            // Le paiement lit les colonnes du bilan.
            $indicators = array_merge(\mod_ose\local\output\vocabulary::bilan_identifiers($content), $indicators);
        } else if ($section === 'cneca') {
            // La ventilation se décide ligne par ligne : champs de toutes les rubriques et attributs de ligne.
            foreach ($content['rubrics'] as $rubric) {
                $fields = array_merge($fields, array_column($rubric['fields'], 'id'));
            }
            $fields = array_values(array_unique(array_merge(array_keys(\mod_ose\local\calc\line_attributes::NAMES), $fields)));
        }
        $tables = [];
        foreach ($content['tables'] as $table) {
            $tables[] = $table['id'] . ' (' . implode(' ; ', $table['keys']) . ')';
        }
        return [
            'variables' => array_column($content['variables'], 'id'),
            'tables' => $tables,
            'fields' => $fields,
            'attributes' => array_keys(\mod_ose\local\calc\agent_calculator::ATTRIBUTES),
            'indicators' => in_array($section, config_manager::FORMULA_SECTIONS, true) ? $indicators : [],
            'functions' => \mod_ose\local\calc\formula_evaluator::function_names(),
        ];
    }
}
