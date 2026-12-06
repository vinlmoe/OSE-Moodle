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

namespace mod_ose\local\import;

use mod_ose\local\agent_manager;
use mod_ose\local\matching\name_matcher;

/**
 * Import de l'extraction RH (SLE) : complète la fiche des agents de la campagne (corps, campus,
 * quotité, temps partiel, absences) et dresse le rapprochement avec la liste des enseignants.
 *
 * L'import ne crée aucun agent : une ligne qui ne correspond à personne reste à rapprocher.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sle_importer extends importer {
    /** Mot qui, dans la nature du temps de travail, signale un temps partiel. */
    const PARTTIME_MARK = 'partiel';

    /** Distance d'édition maximale d'une proposition de correspondance. */
    const MAX_DISTANCE = 4;

    #[\Override]
    public function type(): string {
        return 'sle';
    }

    #[\Override]
    public function capability(): string {
        return 'mod/ose:managehr';
    }

    #[\Override]
    public function fields(): array {
        return ['hrid' => true, 'lastname' => true, 'firstname' => true, 'campus' => false, 'corps' => false, 'etpt' => false,
            'worktime' => false, 'parttimestart' => false, 'parttimeend' => false, 'sickstart' => false, 'sickend' => false,
            'effective' => false];
    }

    /**
     * Ce qu'une ligne du SLE dit de la fiche d'un agent.
     *
     * @param array $data Cellules de la ligne, par champ.
     * @param string[] $messages Messages de la ligne, complétés.
     * @return array Champ de ose_agent => valeur.
     */
    public static function values(array $data, array &$messages): array {
        $values = ['hrid' => trim($data['hrid'])];
        foreach (['campus', 'corps'] as $field) {
            if (trim($data[$field]) !== '') {
                $values[$field] = trim($data[$field]);
            }
        }
        $dates = [];
        foreach (['parttimestart', 'parttimeend', 'sickstart', 'sickend'] as $field) {
            $dates[$field] = table_reader::parse_date($data[$field]);
            if ($dates[$field] === null) {
                $messages[] = get_string('import:error:baddate', 'mod_ose', $data[$field]);
                $dates[$field] = 0;
            }
        }
        if (trim($data['etpt']) !== '') {
            $etpt = table_reader::parse_number($data['etpt']);
            if ($etpt === null || $etpt < 0 || $etpt > 1) {
                $messages[] = get_string('import:error:badetpt', 'mod_ose', $data['etpt']);
            } else {
                // Le SLE donne une fraction d'équivalent temps plein, la fiche une quotité en pour cent.
                $values['quota'] = round($etpt * 100, 4);
            }
        }
        $values['parttime'] = (int) (mb_stripos($data['worktime'], self::PARTTIME_MARK) !== false
            || $dates['parttimestart'] || $dates['parttimeend']);
        // Le SLE renseigne un arrêt, il n'en efface pas : un congé saisi à la main par le gestionnaire
        // (congé spécial, par exemple) n'y figure pas et doit survivre à l'import.
        if ($dates['sickstart'] || $dates['sickend']) {
            $values['onleave'] = 1;
            $values['leavestart'] = $dates['sickstart'];
            $values['leaveend'] = $dates['sickend'];
        }
        return $values;
    }

    #[\Override]
    public function analyse(\stdClass $campaign, array $rows): array {
        global $DB;

        $agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id]);
        $index = teacher_importer::index_agents($agents);
        $lists = self::agent_lists((int) $campaign->id);
        $lines = [];
        $seen = [];
        foreach ($rows as $row) {
            $data = $row['data'];
            $line = ['line' => $row['line'], 'label' => trim($data['lastname'] . ' ' . $data['firstname']), 'messages' => [],
                'data' => [], 'targetid' => null, 'action' => self::ACTION_ERROR];
            if (trim($data['hrid']) === '' || trim($data['lastname']) === '') {
                $line['messages'][] = get_string('import:error:hridrequired', 'mod_ose');
                $lines[] = $line;
                continue;
            }
            $hrid = \core_text::strtolower(trim($data['hrid']));
            if (isset($seen[$hrid])) {
                $line['messages'][] = get_string('import:error:duplicateline', 'mod_ose', $seen[$hrid]);
                $lines[] = $line;
                continue;
            }
            $seen[$hrid] = $row['line'];

            $warnings = [];
            if (preg_match('/\R|;/u', trim($data['sickstart'])) || preg_match('/\R|;/u', trim($data['sickend']))) {
                // Plusieurs arrêts dans la même cellule : la fiche ne peut en garder qu'un. On ne rejette pas
                // la ligne (corps, quotité, campus restent utiles) ; les périodes sont laissées au
                // validateur, qui fixe l'eqTD de congé (règle P1).
                $warnings[] = get_string('import:warning:sickperiods', 'mod_ose');
                $data['sickstart'] = '';
                $data['sickend'] = '';
            }
            $errors = [];
            $values = self::canonical_values($lists, self::values($data, $errors));
            if ($errors) {
                $line['messages'] = $errors;
                $lines[] = $line;
                continue;
            }
            $key = name_matcher::sorted_key($data['lastname'] . ' ' . $data['firstname']);
            $agentid = teacher_importer::find($index, $values['hrid'], '', $key);
            if (!$agentid) {
                $line['action'] = self::ACTION_UNMATCHED;
                $line['data'] = $values;
                $line['proposals'] = self::proposals($index['name'], $key);
                $line['messages'][] = get_string('import:sle:unmatched', 'mod_ose');
                $lines[] = $line;
                continue;
            }
            $changes = array_filter($values, static function ($value, string $field) use ($agents, $agentid): bool {
                $current = $agents[$agentid]->$field;
                return is_numeric($value) && is_numeric($current) ? (float) $current != (float) $value
                    : (string) $current !== (string) $value;
            }, ARRAY_FILTER_USE_BOTH);
            $line['targetid'] = $agentid;
            $line['data'] = $changes;
            $line['action'] = $changes ? self::ACTION_UPDATE : self::ACTION_UNCHANGED;
            $line['messages'] = array_merge($line['messages'], $warnings);
            $lines[] = $line;
        }
        return $lines;
    }

    /**
     * Agents dont le nom est proche d'un nom du SLE.
     *
     * @param array $names Clé « mots triés » => identifiants d'agent.
     * @param string $key Clé cherchée.
     * @return array Identifiant d'agent => distance d'édition, la plus petite en tête.
     */
    public static function proposals(array $names, string $key): array {
        $proposals = [];
        foreach ($names as $agentkey => $ids) {
            $distance = levenshtein($key, (string) $agentkey);
            if ($distance <= self::MAX_DISTANCE) {
                foreach ($ids as $id) {
                    $proposals[$id] = $distance;
                }
            }
        }
        asort($proposals);
        return $proposals;
    }

    #[\Override]
    public function apply(\stdClass $campaign, array $lines): array {
        global $DB;

        $matched = [];
        $unmatched = [];
        foreach ($lines as $line) {
            if ($line['targetid']) {
                $matched[] = $line['targetid'];
            }
            if ($line['action'] === self::ACTION_UPDATE) {
                $data = (object) $line['data'];
                $data->id = $line['targetid'];
                agent_manager::save($campaign, $data, 'import');
            } else if ($line['action'] === self::ACTION_UNMATCHED) {
                $unmatched[] = ['line' => $line['line'], 'label' => $line['label'], 'data' => $line['data']];
            }
        }
        // Présents d'un seul côté : les lignes du SLE sans agent, et les agents absents du SLE.
        $missing = $DB->get_fieldset_select('ose_agent', 'id', 'campaignid = ? AND included = 1', [$campaign->id]);
        return ['unmatched' => $unmatched, 'missing' => array_values(array_diff(array_map('intval', $missing), $matched))];
    }

    /**
     * Rattache à un agent une ligne du SLE restée sans correspondance, et la retire du compte rendu.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $import Import appliqué.
     * @param int $line Numéro de la ligne dans le fichier.
     * @param int $agentid Agent retenu.
     */
    public static function attach(\stdClass $campaign, \stdClass $import, int $line, int $agentid): void {
        global $DB;

        $report = (array) json_decode((string) $import->report, true);
        foreach ($report['unmatched'] ?? [] as $index => $entry) {
            if ((int) $entry['line'] !== $line) {
                continue;
            }
            $transaction = $DB->start_delegated_transaction();
            $data = (object) $entry['data'];
            $data->id = $agentid;
            agent_manager::save($campaign, $data, 'reconciliation');
            unset($report['unmatched'][$index]);
            $report['unmatched'] = array_values($report['unmatched']);
            $report['missing'] = array_values(array_diff($report['missing'] ?? [], [$agentid]));
            $DB->update_record('ose_import', (object) ['id' => $import->id,
                'report' => json_encode($report, JSON_UNESCAPED_UNICODE), 'timemodified' => time()]);
            $transaction->allow_commit();
            return;
        }
        throw new \moodle_exception('error:slelinegone', 'mod_ose');
    }
}
