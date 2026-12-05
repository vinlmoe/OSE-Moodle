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

namespace mod_ose\local\source;

use mod_ose\local\import\table_reader;

/**
 * Grille de saisie en ligne d'une source. Elle reprend les lignes du dépôt en vigueur, qu'il
 * vienne d'un fichier ou de la grille : on y corrige, supprime et ajoute des lignes, et le
 * dépôt suivant porte exactement ce que la grille montre. Rien n'est donc écrasé à l'insu du
 * déposant.
 *
 * Les lignes s'affichent par pages : chaque cellule est une variable du formulaire, et PHP en
 * limite le nombre (max_input_vars).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grid {
    /** Lignes vides ajoutées à chaque demande. */
    const STEP = 5;
    /** Lignes par page, au plus. */
    const MAXPERPAGE = 50;

    /** @var int Nombre maximal de valeurs suggérées pour une colonne. */
    const MAXSUGGEST = 200;

    /** @var string[] Champs de texte libre, sans suggestion. */
    const FREETEXT = ['comment', 'hours'];

    /**
     * Lignes par page pour un type : assez peu pour rester sous la limite de variables de PHP.
     *
     * @param source_type $type Type de source.
     * @return int
     */
    public static function perpage(source_type $type): int {
        $limit = (int) ini_get('max_input_vars') ?: 1000;
        // Par ligne : une cellule par champ, la case « Supprimer » et la feuille d'origine.
        $byrow = count($type->fields()) + 2;
        return max(self::STEP, min(self::MAXPERPAGE, intdiv($limit - 100, $byrow)));
    }

    /**
     * Lignes envoyées par la grille, de l'indice $start à $start + $shown : lignes vides et
     * lignes cochées « Supprimer » écartées.
     *
     * @param source_type $type Type de source.
     * @param array $cells Champ => [indice => texte].
     * @param array $deleted Indice => case cochée.
     * @param array $sheets Indice => feuille d'origine.
     * @param int $start Premier indice affiché.
     * @param int $shown Nombre de lignes affichées.
     * @return array Lignes : ['line' => 0, 'sheet' => string, 'data' => [champ => texte]].
     */
    public static function posted(
        source_type $type,
        array $cells,
        array $deleted,
        array $sheets,
        int $start,
        int $shown
    ): array {
        $rows = [];
        $fields = array_keys($type->fields());
        for ($index = $start; $index < $start + $shown; $index++) {
            if (!empty($deleted[$index])) {
                continue;
            }
            $data = [];
            foreach ($fields as $field) {
                $data[$field] = trim((string) ($cells[$field][$index] ?? ''));
            }
            if (implode('', $data) === '') {
                continue;
            }
            $rows[] = ['line' => 0, 'sheet' => (string) ($sheets[$index] ?? ''), 'data' => $data];
        }
        return $rows;
    }

    /**
     * Recopie la ligne du dessus dans les cellules vides d'une ligne : la ligne du dessus est
     * celle envoyée par la page, ou la ligne en cours quand elle est sur la page précédente. Une
     * cellule déjà remplie n'est jamais écrasée.
     *
     * @param source_type $type Type de source.
     * @param array $cells Champ => [indice => texte], tel qu'envoyé.
     * @param array $rows Lignes en cours.
     * @param int $index Indice de la ligne à remplir.
     * @param int $start Premier indice affiché.
     * @return array Cellules complétées.
     */
    public static function copy_above(source_type $type, array $cells, array $rows, int $index, int $start): array {
        if ($index < 1) {
            return $cells;
        }
        $rows = array_values($rows);
        foreach (array_keys($type->fields()) as $field) {
            $above = $index - 1 >= $start ? (string) ($cells[$field][$index - 1] ?? '')
                : (string) ($rows[$index - 1]['data'][$field] ?? '');
            if (trim((string) ($cells[$field][$index] ?? '')) === '' && trim($above) !== '') {
                $cells[$field][$index] = $above;
            }
        }
        return $cells;
    }

    /**
     * Remplace, dans les lignes en cours, celles qu'une page affichait par ce qu'elle a renvoyé,
     * puis renumérote : la ligne n de la grille est la ligne n du rapport.
     *
     * @param array $rows Lignes en cours.
     * @param int $start Première ligne affichée.
     * @param int $existing Nombre de lignes en cours que la page affichait.
     * @param array $posted Lignes renvoyées par la page.
     * @return array
     */
    public static function merge(array $rows, int $start, int $existing, array $posted): array {
        $rows = array_values($rows);
        $merged = array_merge(array_slice($rows, 0, $start), $posted, array_slice($rows, $start + $existing));
        foreach ($merged as $index => &$row) {
            $row['line'] = $index + 1;
        }
        return $merged;
    }

    /**
     * Vérification à blanc : les remarques de l'analyse pour chaque ligne, sans rien écrire ni
     * inscrire de nom dans la file des noms à rapprocher.
     *
     * @param \stdClass $campaign Campagne.
     * @param source_type $type Type de source.
     * @param array $rows Lignes numérotées.
     * @return array Numéro de ligne => remarques.
     */
    public static function check(\stdClass $campaign, source_type $type, array $rows): array {
        $messages = [];
        if (!$rows) {
            return $messages;
        }
        foreach ((new analyser($campaign, $type))->analyse($rows) as $line) {
            $found = $line['messages'];
            if ($line['status'] === analyser::STATUS_UNMATCHED && !$found) {
                $found[] = get_string('gridunmatched', 'mod_ose', $line['rawname']);
            }
            if ($line['outofperiod']) {
                $found[] = get_string('sourceoutofperiod', 'mod_ose');
            }
            foreach ($found as $message) {
                $messages[$line['line']][$message] = $message;
            }
        }
        return array_map('array_values', $messages);
    }

    /**
     * Contexte du gabarit mod_ose/deposit_grid.
     *
     * @param source_type $type Type de source.
     * @param array $rows Lignes en cours.
     * @param int $start Première ligne affichée.
     * @param int $count Nombre de lignes en cours affichées.
     * @param int $blank Lignes vides ajoutées à la fin.
     * @param array $messages Numéro de ligne => remarques.
     * @param string[] $names Noms des agents de la campagne, proposés dans les cellules de nom.
     * @param array $fixed Champ => valeur remplie d'office, non modifiable.
     * @param array $allowed Champ => seules valeurs proposées.
     * @return array
     */
    public static function context(
        source_type $type,
        array $rows,
        int $start,
        int $count,
        int $blank,
        array $messages,
        array $names,
        array $fixed = [],
        array $allowed = []
    ): array {
        $fields = $type->fields();
        $datalists = [];
        $columns = [];
        $hourtypes = defined(get_class($type) . '::HOURTYPES') ? constant(get_class($type) . '::HOURTYPES')
            : hours_splitter::HOURTYPES;
        foreach ($fields as $field => $spec) {
            $column = ['field' => $field, 'label' => $type->label($field), 'required' => $spec['required'],
                'type' => $spec['type'], 'options' => null, 'list' => '', 'separator' => '', 'placeholder' => '',
                'inputmode' => 'text'];
            if (isset($fixed[$field])) {
                // Champ rempli d'office (l'enseignant qui saisit pour lui-même) : ni liste ni saisie.
                $column['fixed'] = (string) $fixed[$field];
            } else if (isset($allowed[$field])) {
                // Valeurs permises de la source : elles seules sont proposées.
                if ($spec['type'] === source_type::CHOICE) {
                    $column['options'] = array_values($allowed[$field]);
                } else {
                    $column['list'] = 'ose-grid-' . $field;
                    $datalists[$column['list']] = array_values($allowed[$field]);
                }
            } else if ($spec['type'] === source_type::CHOICE && ($values = $type->list_values($spec['list'])) !== null) {
                $column['options'] = $values;
            } else if ($spec['type'] === source_type::BOOL) {
                $column['options'] = [self::bool_word('yes') => get_string('yes'), self::bool_word('no') => get_string('no')];
            } else if ($spec['type'] === source_type::NAMES) {
                // Plusieurs intervenants possibles, séparés par des virgules.
                $column['list'] = 'ose-grid-names';
                $column['separator'] = ',';
                $datalists['ose-grid-names'] = $names;
                if (!$names) {
                    $column['list'] = '';
                    unset($datalists['ose-grid-names']);
                }
            } else if ($field === 'hourtype' && ($values = $type->list_values($hourtypes)) !== null) {
                // Texte suggéré plutôt que liste fermée : une cellule peut porter « CM/TD ».
                $column['list'] = 'ose-grid-hourtypes';
                $column['separator'] = '/';
                $datalists['ose-grid-hourtypes'] = $values;
            } else if ($spec['type'] === source_type::TEXT && !in_array($field, self::FREETEXT, true)) {
                // Valeurs du paramétrage suggérées, puis valeurs déjà saisies dans ce dépôt.
                $values = ($spec['suggest'] !== '' ? $type->list_values($spec['suggest']) : null) ?? [];
                foreach ($rows as $row) {
                    $values[] = trim((string) ($row['data'][$field] ?? ''));
                }
                $values = array_slice(array_values(array_unique(array_filter($values, 'strlen'))), 0, self::MAXSUGGEST);
                if ($values) {
                    $column['list'] = 'ose-grid-' . $field;
                    $datalists[$column['list']] = $values;
                }
            }
            if ($spec['type'] === source_type::DATE) {
                $column['placeholder'] = get_string('griddateplaceholder', 'mod_ose');
            } else if ($spec['type'] === source_type::NUMBER || $field === 'hours') {
                $column['inputmode'] = 'decimal';
            }
            $columns[] = $column;
        }

        $context = ['columns' => [], 'rows' => [], 'datalists' => [], 'colspan' => count($columns) + 2];
        foreach ($columns as $column) {
            $context['columns'][] = ['label' => $column['label'], 'required' => $column['required']];
        }
        foreach ($datalists as $id => $values) {
            $context['datalists'][] = ['id' => $id, 'values' => array_map(static function ($value): array {
                return ['value' => (string) $value];
            }, array_values($values))];
        }
        $rows = array_values($rows);
        for ($offset = 0; $offset < $count + $blank; $offset++) {
            $index = $start + $offset;
            $row = $offset < $count ? $rows[$index] : ['sheet' => '', 'data' => []];
            $number = $index + 1;
            $cells = [];
            foreach ($columns as $column) {
                $value = isset($column['fixed']) ? $column['fixed'] : (string) ($row['data'][$column['field']] ?? '');
                $cell = ['name' => 'f_' . $column['field'] . '[' . $index . ']', 'value' => $value,
                    'label' => get_string('gridcelllabel', 'mod_ose', (object) ['field' => $column['label'], 'row' => $number]),
                    'list' => $column['list'], 'separator' => $column['separator'], 'placeholder' => $column['placeholder'],
                    'inputmode' => $column['inputmode'], 'inputtype' => 'text', 'isselect' => $column['options'] !== null,
                    'readonly' => isset($column['fixed']), 'options' => []];
                if ($column['type'] === source_type::DATE) {
                    $time = table_reader::parse_date($value);
                    if ($time !== null) {
                        // Date lisible : sélecteur de date du navigateur, valeur au format AAAA-MM-JJ.
                        $cell['inputtype'] = 'date';
                        $cell['value'] = $time ? userdate($time, '%Y-%m-%d', 99, false) : '';
                    }
                }
                if ($column['type'] === source_type::BOOL) {
                    $bool = analyser::parse_bool($value);
                    $known = $bool === null ? null : self::bool_word($bool ? 'yes' : 'no');
                    $cell['options'] = self::options($value, $known, $column['options']);
                } else if ($column['options'] !== null) {
                    $known = analyser::find_in_list($value, $column['options']);
                    $cell['options'] = self::options($value, $known, array_combine($column['options'], $column['options']));
                }
                $cells[] = $cell;
            }
            $rowmessages = $offset < $count ? ($messages[$number] ?? []) : [];
            $context['rows'][] = ['index' => $index, 'number' => $number, 'sheet' => (string) ($row['sheet'] ?? ''),
                'cancopy' => $index > 0,
                'copylabel' => get_string('gridcopyabove', 'mod_ose', (object) ['from' => $number - 1, 'to' => $number]),
                'isnew' => $offset >= $count, 'cells' => $cells, 'messages' => $rowmessages, 'hasmessages' => (bool) $rowmessages,
                'deletelabel' => get_string('griddeleterow', 'mod_ose', $number)];
        }
        return $context;
    }

    /**
     * Options d'une liste déroulante de la grille.
     *
     * @param string $value Valeur de la cellule.
     * @param string|null $known Option correspondant à la valeur, nulle si aucune.
     * @param array $choices Valeur envoyée => libellé.
     * @return array Liste de {value, label, selected}.
     */
    private static function options(string $value, ?string $known, array $choices): array {
        $options = [['value' => '', 'label' => '', 'selected' => $value === '']];
        if ($value !== '' && $known === null) {
            // Valeur déposée hors liste : gardée telle quelle, l'analyse la signale.
            $options[] = ['value' => $value, 'label' => $value, 'selected' => true];
        }
        foreach ($choices as $choice => $label) {
            $options[] = ['value' => (string) $choice, 'label' => (string) $label,
                'selected' => $known !== null && (string) $choice === $known];
        }
        return $options;
    }

    /**
     * Mot envoyé pour oui ou non : le premier mot reconnu par l'analyse.
     *
     * @param string $word « yes » ou « no ».
     * @return string
     */
    private static function bool_word(string $word): string {
        return explode('|', get_string('sourcebool:' . $word, 'mod_ose'))[0];
    }

    /**
     * Noms des agents inclus de la campagne, « Nom Prénom », pour l'aide à la saisie.
     *
     * @param int $campaignid Campagne.
     * @return string[]
     */
    public static function agent_names(int $campaignid): array {
        global $DB;

        $names = [];
        foreach (
            $DB->get_records(
                'ose_agent',
                ['campaignid' => $campaignid, 'included' => 1],
                'lastname, firstname',
                'id, lastname, firstname'
            ) as $agent
        ) {
            $names[] = trim($agent->lastname . ' ' . $agent->firstname);
        }
        return array_values(array_unique($names));
    }
}
