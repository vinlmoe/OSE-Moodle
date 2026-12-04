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

namespace mod_ose\local\connector;

use mod_ose\local\config\config_manager;
use mod_ose\local\source\analyser;

/**
 * Contrôles livrés au gestionnaire sur le lot d'emploi du temps : ce que le développement des
 * périodes a produit, les lignes non retenues, les séances à plusieurs enseignants, les
 * chevauchements, les enseignants non reconnus, et les deux listes de signalement destinées au
 * validateur. Rien n'est corrigé ni décompté ici : ce ne sont que des listes.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hp_controls {
    /** @var string[] Contrôles, dans l'ordre des onglets. */
    const CONTROLS = ['expanded', 'rejected', 'multiple', 'overlaps', 'unmatched', 'summer', 'signalled'];

    /** @var string Variable du paramétrage : type d'heure signalé quand il tombe dans la période d'été. */
    const SUMMER_TYPE = 'hp_type_ete';
    /** @var string Variable du paramétrage : début de la période d'été (jour-mois). */
    const SUMMER_START = 'tc_ete_debut';
    /** @var string Variable du paramétrage : fin de la période d'été (jour-mois). */
    const SUMMER_END = 'tc_ete_fin';
    /** @var string Variable du paramétrage : statuts des agents dont les séances signalées sont listées. */
    const SIGNAL_STATUSES = 'hp_statuts_signales';

    /**
     * Listes de contrôle d'un lot.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $batchid Lot d'emploi du temps.
     * @return array Contrôle => lignes (colonne => texte).
     */
    public static function build(\stdClass $campaign, int $batchid): array {
        global $DB;

        $config = config_manager::content((int) $campaign->id);
        $variable = static function (string $id) use ($config): string {
            $item = config_manager::get_item($config, 'variables', $id);
            return $item ? trim((string) $item['value']) : '';
        };
        $summer = [$variable(self::SUMMER_TYPE), self::month_day($variable(self::SUMMER_START)),
            self::month_day($variable(self::SUMMER_END))];
        $statuses = array_filter(array_map('trim', explode(',', $variable(self::SIGNAL_STATUSES))), 'strlen');
        $agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id], '', 'id, lastname, firstname, status');

        $controls = array_fill_keys(self::CONTROLS, []);
        $periods = [];
        $shared = [];
        $slots = [];
        $unknown = [];
        $lines = $DB->get_recordset('ose_source_line', ['batchid' => $batchid], 'linenum ASC, id ASC');
        foreach ($lines as $line) {
            $data = (array) json_decode((string) $line->data, true) + ['date' => '', 'slot' => '', 'subject' => '', 'hours' => 0,
                'hourtype' => '', 'signal' => '', 'counted' => '0', 'sessionid' => '', 'expanded' => '0', 'retained' => '1'];
            $agent = $line->agentid && isset($agents[$line->agentid]) ? $agents[$line->agentid] : null;
            $who = $agent ? trim($agent->lastname . ' ' . $agent->firstname) : (string) $line->rawname;
            if ($data['retained'] === '0') {
                $controls['rejected'][] = ['line' => $line->linenum, 'reason' => (string) $line->messages,
                    'period' => (string) ($data['hpperiod'] ?? ''), 'duration' => (string) ($data['hpduration'] ?? ''),
                    'slot' => (string) $data['slot'], 'subject' => (string) $data['subject']];
                continue;
            }
            if ($data['expanded'] === '1') {
                $key = $who . '|' . strtok((string) $data['sessionid'], '@');
                $periods[$key] = $periods[$key] ?? ['agent' => $who, 'period' => (string) ($data['hpperiod'] ?? ''),
                    'subject' => $data['subject'], 'duration' => (string) ($data['hpduration'] ?? ''), 'sessions' => 0,
                    'hours' => 0];
                $periods[$key]['sessions']++;
                $periods[$key]['hours'] += (float) $data['hours'];
            }
            if ($line->cointervention) {
                $shared[$data['sessionid']] = $shared[$data['sessionid']] ?? ['date' => $data['date'], 'slot' => $data['slot'],
                    'subject' => $data['subject'], 'teachers' => []];
                $shared[$data['sessionid']]['teachers'][] = $who;
            }
            if ($who !== '') {
                $key = \core_text::strtolower($who . '|' . $data['date'] . '|' . preg_replace('/\s+/', '', $data['slot']));
                $slots[$key] = $slots[$key] ?? ['agent' => $who, 'date' => $data['date'], 'slot' => $data['slot'],
                    'subjects' => []];
                $slots[$key]['subjects'][$data['sessionid']] = $data['subject'];
            }
            if ($line->status === analyser::STATUS_UNMATCHED) {
                $unknown[$who] = ($unknown[$who] ?? 0) + 1;
            }
            $session = ['agent' => $who, 'date' => $data['date'], 'subject' => $data['subject'], 'hours' => $data['hours']];
            if ($summer[0] !== '' && $data['hourtype'] === $summer[0] && self::in_period($data['date'], $summer[1], $summer[2])) {
                $controls['summer'][] = $session;
            }
            if ($data['signal'] !== '' && $data['counted'] !== '1' && $agent && in_array($agent->status, $statuses, true)) {
                $controls['signalled'][] = ['signal' => $data['signal']] + $session;
            }
        }
        $lines->close();

        $controls['expanded'] = array_values($periods);
        foreach ($shared as $session) {
            $session['teachers'] = implode(', ', $session['teachers']);
            $controls['multiple'][] = $session;
        }
        foreach ($slots as $slot) {
            if (count($slot['subjects']) > 1) {
                $slot['subjects'] = implode(' ; ', $slot['subjects']);
                $controls['overlaps'][] = $slot;
            }
        }
        foreach ($unknown as $name => $count) {
            $controls['unmatched'][] = ['name' => $name, 'sessions' => $count];
        }
        return $controls;
    }

    /**
     * Lit un « jour-mois » du paramétrage.
     *
     * @param string $text « 01-07 ».
     * @return string « 07-01 », vide si le texte est illisible.
     */
    private static function month_day(string $text): string {
        return preg_match('/^(\d{1,2})\D(\d{1,2})$/', $text, $m) ? sprintf('%02d-%02d', $m[2], $m[1]) : '';
    }

    /**
     * Vrai si un jour tombe dans une période de l'année, qui peut enjamber le 1er janvier.
     *
     * @param string $date Jour « AAAA-MM-JJ ».
     * @param string $start Début « MM-JJ ».
     * @param string $end Fin « MM-JJ ».
     * @return bool
     */
    private static function in_period(string $date, string $start, string $end): bool {
        $day = substr($date, 5);
        if ($start === '' || $end === '' || $day === '') {
            return false;
        }
        return $start <= $end ? ($day >= $start && $day <= $end) : ($day >= $start || $day <= $end);
    }
}
