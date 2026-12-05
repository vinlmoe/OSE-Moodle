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

namespace mod_ose\local\activity;

use mod_ose\local\prefill\settings;

/**
 * RIPEC C2 des missions : points accordés par affectation (quote-part de ceux de la mission, ou
 * saisis), regroupés par agent et par groupe de mission, convertis en euros par la valeur du point
 * et rapprochés des plafonds du paramétrage (par agent, et par agent pour chaque groupe). Les
 * dépassements sont signalés, jamais corrigés.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ripec_c2 {
    /** Variable : valeur du point en euros. */
    const VAR_POINT = 'ripec_c2_valeur_point';

    /** Variable : plafond de points par agent, toutes missions. */
    const VAR_CEILING = 'ripec_c2_plafond_agent';

    /** Table : plafond de points par agent, par groupe de mission. */
    const TABLE_GROUPS = 'ripec_c2_groupes';

    /** @var settings Paramétrage de la campagne. */
    private $settings;

    /** @var int Campagne. */
    private $campaignid;

    /**
     * Prépare la lecture d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @param settings|null $settings Paramétrage, lu s'il n'est pas donné.
     */
    public function __construct(int $campaignid, ?settings $settings = null) {
        $this->campaignid = $campaignid;
        $this->settings = $settings ?? new settings($campaignid);
    }

    /**
     * Groupes de mission et leur plafond par agent.
     *
     * @return float[] Groupe => plafond (0 : aucun).
     */
    public function groups(): array {
        $groups = [];
        foreach ($this->settings->tables()[self::TABLE_GROUPS]['rows'] ?? [] as $row) {
            $key = trim((string) ($row['keys'][0] ?? ''));
            if ($key !== '') {
                $groups[$key] = (float) str_replace(',', '.', (string) $row['value']);
            }
        }
        return $groups;
    }

    /**
     * Valeur du point.
     *
     * @return float 0 si elle n'est pas paramétrée.
     */
    public function point_value(): float {
        return (float) $this->settings->number(self::VAR_POINT);
    }

    /**
     * Plafond de points par agent, toutes missions.
     *
     * @return float 0 : aucun.
     */
    public function ceiling(): float {
        return (float) $this->settings->number(self::VAR_CEILING);
    }

    /**
     * Synthèse par agent des missions qui donnent des points.
     *
     * @param int $agentid Agent, 0 pour tous.
     * @return \stdClass[] Agent => agentid, name, hrid, assignments (avec points), groups (groupe => points),
     *                     total, amount, alerts (textes).
     */
    public function summary(int $agentid = 0): array {
        $groups = $this->groups();
        $ceiling = $this->ceiling();
        $value = $this->point_value();
        $agents = [];
        foreach (mission_manager::assignments($this->campaignid) as $assignment) {
            if ($agentid && (int) $assignment->agentid !== $agentid) {
                continue;
            }
            $points = mission_manager::points($assignment);
            if ($points <= 0) {
                continue;
            }
            $id = (int) $assignment->agentid;
            if (!isset($agents[$id])) {
                $agents[$id] = (object) ['agentid' => $id, 'name' => trim($assignment->lastname . ' ' . $assignment->firstname),
                    'hrid' => (string) $assignment->hrid, 'assignments' => [], 'groups' => [], 'total' => 0.0, 'amount' => 0.0,
                    'alerts' => []];
            }
            $assignment->points = $points;
            $group = (string) $assignment->c2group;
            $agents[$id]->assignments[] = $assignment;
            $agents[$id]->groups[$group] = ($agents[$id]->groups[$group] ?? 0) + $points;
            $agents[$id]->total += $points;
        }
        foreach ($agents as $agent) {
            $agent->total = round($agent->total, 4);
            $agent->amount = round($agent->total * $value, 2);
            ksort($agent->groups);
            foreach ($agent->groups as $group => $points) {
                if ($group !== '' && !empty($groups[$group]) && $points > $groups[$group] + 0.00005) {
                    $agent->alerts[] = get_string('ripecc2:groupexceeded', 'mod_ose', (object) ['group' => $group,
                        'points' => self::format($points), 'ceiling' => self::format($groups[$group])]);
                }
            }
            if ($ceiling > 0 && $agent->total > $ceiling + 0.00005) {
                $agent->alerts[] = get_string('ripecc2:agentexceeded', 'mod_ose', (object) [
                    'points' => self::format($agent->total), 'ceiling' => self::format($ceiling)]);
            }
        }
        uasort($agents, static function (\stdClass $a, \stdClass $b): int {
            return strcmp(\core_text::strtolower($a->name), \core_text::strtolower($b->name));
        });
        return $agents;
    }

    /**
     * Dépassements d'un agent.
     *
     * @param int $agentid Agent.
     * @return string[]
     */
    public function alerts(int $agentid): array {
        $summary = $this->summary($agentid);
        return isset($summary[$agentid]) ? $summary[$agentid]->alerts : [];
    }

    /**
     * Colonnes de l'export RH.
     *
     * @return string[] Clé => intitulé.
     */
    public static function export_columns(): array {
        $columns = [];
        foreach (['hrid', 'agent', 'mission', 'group', 'share', 'points', 'pointvalue', 'amount', 'agenttotal', 'alerts'] as $key) {
            $columns[$key] = get_string('ripecc2col:' . $key, 'mod_ose');
        }
        return $columns;
    }

    /**
     * Lignes de l'export RH : une par affectation qui donne des points.
     *
     * @return array[]
     */
    public function export_rows(): array {
        $rows = [];
        $value = $this->point_value();
        foreach ($this->summary() as $agent) {
            foreach ($agent->assignments as $assignment) {
                $rows[] = ['hrid' => $agent->hrid, 'agent' => $agent->name, 'mission' => (string) $assignment->label,
                    'group' => (string) $assignment->c2group, 'share' => self::format(mission_manager::share($assignment)),
                    'points' => self::format($assignment->points), 'pointvalue' => self::format($value),
                    'amount' => format_float(round($assignment->points * $value, 2), 2, false),
                    'agenttotal' => self::format($agent->total), 'alerts' => implode(' ; ', $agent->alerts)];
            }
        }
        return $rows;
    }

    /**
     * Nombre affiché sans zéros inutiles.
     *
     * @param float $value Valeur.
     * @return string
     */
    public static function format(float $value): string {
        return format_float(round($value, 2), -1, false);
    }
}
