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

namespace mod_ose\local\declaration;

use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\formula_evaluator;

/**
 * Synthèse du prévisionnel d'une campagne : eqTD prévu par agent (avec l'écart au service dû),
 * par département, par regroupement (cursus et module, selon le paramétrage), et activités
 * que leur enseignant ne reprendra pas (« Par un autre enseignant », « Pas cette année »).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forecast_summary {
    /**
     * Calcule la synthèse.
     *
     * @param \stdClass $campaign Campagne.
     * @param line_rules $rules Règles.
     * @return \stdClass agents [{agent, dept, eqtd, due, gap}], departments [{dept, eqtd, due, gap}],
     *      groups [{keys (champ => valeur), eqtd}], groupfields (champs), reassign [{agent, ref, rubric,
     *      keys, label, value}].
     */
    public static function compute(\stdClass $campaign, line_rules $rules): \stdClass {
        global $DB;

        $settings = $rules->settings;
        $evaluator = new formula_evaluator();
        $dueid = $settings->text('indicateur_service_du');
        $groupfields = $settings->words('champs_regroupement_previsionnel');
        $toreassign = array_map('trim', explode(',', $settings->text('previsionnel_a_reattribuer')));
        $toreassign = array_values(array_filter($toreassign, 'strlen'));
        $depts = \mod_ose\local\department_manager::menu((int) $campaign->id);
        $agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id], 'lastname, firstname, id');
        $peragent = [];
        $groups = [];
        $reassign = [];
        $lines = $DB->get_recordset(
            'ose_line',
            ['campaignid' => $campaign->id],
            'agentid, rubric, ref',
            'id, agentid, rubric, ref, data, eqtd'
        );
        // Ce qui ne dépend que de la rubrique est lu une fois par rubrique, pas à chaque ligne.
        $byrubric = [];
        foreach ($lines as $line) {
            $rubric = (string) $line->rubric;
            if (!isset($byrubric[$rubric])) {
                $exists = (bool) $settings->rubric($rubric);
                $byrubric[$rubric] = (object) ['exists' => $exists,
                    'fields' => $exists ? array_map(static function (string $fieldid) use ($settings, $rubric): bool {
                        return (bool) $settings->field($rubric, $fieldid);
                    }, array_combine($groupfields, $groupfields) ?: []) : [],
                    'service' => $exists && $rules->counts_for_service($rubric),
                    'forecastfields' => $exists ? $rules->forecast_fields($rubric) : [], 'counted' => []];
                foreach ($byrubric[$rubric]->forecastfields as $fieldid) {
                    $byrubric[$rubric]->counted[$fieldid] = array_flip($rules->counted_values($rubric, $fieldid));
                }
            }
            $known = $byrubric[$rubric];
            if (!$known->exists || !isset($agents[$line->agentid])) {
                continue;
            }
            $data = (array) json_decode((string) $line->data, true);
            $keys = [];
            foreach ($known->fields as $fieldid => $present) {
                $keys[$fieldid] = $present ? (string) ($data[$fieldid] ?? '') : '';
            }
            // Prévue (line_rules::forecast) : un champ du prévisionnel porte une valeur comptée.
            $forecast = false;
            foreach ($known->counted as $fieldid => $values) {
                if (isset($values[(string) ($data[$fieldid] ?? '')])) {
                    $forecast = true;
                    break;
                }
            }
            if ($known->service && $forecast) {
                $eqtd = (float) $line->eqtd;
                $peragent[$line->agentid] = ($peragent[$line->agentid] ?? 0.0) + $eqtd;
                $key = implode("\x1f", $keys);
                $groups[$key] = ['keys' => $keys, 'eqtd' => ($groups[$key]['eqtd'] ?? 0.0) + $eqtd];
            }
            foreach ($known->forecastfields as $fieldid) {
                $value = (string) ($data[$fieldid] ?? '');
                if (in_array($value, $toreassign, true)) {
                    $reassign[] = ['agentid' => (int) $line->agentid, 'ref' => $line->ref, 'rubric' => $line->rubric,
                        'keys' => $keys, 'value' => $value, 'eqtd' => $line->eqtd];
                }
            }
        }
        $lines->close();

        $result = (object) ['agents' => [], 'departments' => [], 'groups' => [], 'groupfields' => $groupfields,
            'reassign' => [], 'dueid' => $dueid];
        $bydept = [];
        foreach ($agents as $agent) {
            if (!$agent->included && !isset($peragent[$agent->id])) {
                continue;
            }
            $due = null;
            if ($dueid !== '') {
                $due = agent_calculator::synthesis($evaluator, $settings->content, $agent)[$dueid] ?? null;
            }
            $eqtd = $peragent[$agent->id] ?? 0.0;
            $dept = $depts[$agent->deptid] ?? get_string('nodepartment', 'mod_ose');
            $result->agents[] = ['agent' => trim($agent->lastname . ' ' . $agent->firstname), 'dept' => $dept,
                'eqtd' => $eqtd, 'due' => $due, 'gap' => $due === null ? null : $eqtd - (float) $due];
            $bydept[$dept] = $bydept[$dept] ?? ['dept' => $dept, 'eqtd' => 0.0, 'due' => 0.0];
            $bydept[$dept]['eqtd'] += $eqtd;
            $bydept[$dept]['due'] += (float) $due;
        }
        ksort($bydept);
        foreach ($bydept as $row) {
            $row['gap'] = $row['eqtd'] - $row['due'];
            $result->departments[] = $row;
        }
        ksort($groups);
        $result->groups = array_values($groups);
        foreach ($reassign as $item) {
            $agent = $agents[$item['agentid']];
            $item['agent'] = trim($agent->lastname . ' ' . $agent->firstname);
            $item['rubriclabel'] = format_string($settings->rubric($item['rubric'])['label']);
            $result->reassign[] = $item;
        }
        return $result;
    }

    /**
     * Tableaux de la synthèse : intitulés et lignes, prêts pour la page comme pour le classeur.
     *
     * @param \stdClass $summary Résultat de compute().
     * @param line_rules $rules Règles.
     * @return array Titre => ['headers' => string[], 'rows' => array[]] ; les nombres restent des nombres.
     */
    public static function tables(\stdClass $summary, line_rules $rules): array {
        $groupheaders = [];
        foreach ($summary->groupfields as $fieldid) {
            $label = $fieldid;
            foreach ($rules->settings->rubrics() as $rubric) {
                $field = $rules->settings->field($rubric['id'], $fieldid);
                if ($field) {
                    $label = format_string($field['label']);
                    break;
                }
            }
            $groupheaders[] = $label;
        }
        $eqtd = get_string('eqtd', 'mod_ose');
        $due = get_string('forecastdue', 'mod_ose');
        $gap = get_string('forecastgap', 'mod_ose');
        $round = static function ($value) {
            return $value === null ? '' : round((float) $value, 2);
        };
        $tables = [];
        $tables[get_string('forecastbyagent', 'mod_ose')] = ['headers' => [get_string('agent', 'mod_ose'),
            get_string('department', 'mod_ose'), $eqtd, $due, $gap], 'rows' => array_map(static function (array $row) use ($round) {
                return [$row['agent'], $row['dept'], $round($row['eqtd']), $round($row['due']), $round($row['gap'])];
            }, $summary->agents)];
        $tables[get_string('forecastbydept', 'mod_ose')] = ['headers' => [get_string('department', 'mod_ose'), $eqtd, $due, $gap],
            'rows' => array_map(static function (array $row) use ($round) {
                return [$row['dept'], $round($row['eqtd']), $round($row['due']), $round($row['gap'])];
            }, $summary->departments)];
        $tables[get_string('forecastbygroup', 'mod_ose')] = ['headers' => array_merge($groupheaders, [$eqtd]),
            'rows' => array_map(static function (array $row) use ($round) {
                return array_merge(array_values($row['keys']), [$round($row['eqtd'])]);
            }, $summary->groups)];
        $tables[get_string('forecastreassign', 'mod_ose')] = ['headers' => array_merge(
            [get_string('agent', 'mod_ose'),
            get_string('lineref', 'mod_ose'), get_string('rubric', 'mod_ose')],
            $groupheaders,
            [get_string('forecastchoice', 'mod_ose'), $eqtd]
        ), 'rows' => array_map(static function (array $row) use ($round) {
                return array_merge(
                    [$row['agent'], $row['ref'], $row['rubriclabel']],
                    array_values($row['keys']),
                    [$row['value'], $round($row['eqtd'])]
                );
        }, $summary->reassign)];
        return $tables;
    }
}
