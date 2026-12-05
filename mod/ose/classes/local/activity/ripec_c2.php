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
 * saisis), regroupés par agent et par groupe de mission, convertis en euros.
 *
 * La valeur du point vient de l'enveloppe annuelle répartie au prorata des points (variable
 * « ripec_c2_enveloppe ») ; sans enveloppe, de la valeur fixe « ripec_c2_valeur_point ». Le montant
 * d'un agent est plafonné en euros par le plafond le plus élevé des groupes de ses missions (table
 * « ripec_c2_groupes ») ; avec une enveloppe, ce que le plafond retient est réparti entre les
 * agents qui restent sous le leur, au prorata de leurs points, jusqu'à épuiser l'enveloppe ou
 * plafonner tout le monde.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ripec_c2 {
    /** Variable : enveloppe annuelle en euros, répartie au prorata des points. */
    const VAR_BUDGET = 'ripec_c2_enveloppe';

    /** Variable : valeur fixe du point en euros, lue sans enveloppe. */
    const VAR_POINT = 'ripec_c2_valeur_point';

    /** Table : plafond en euros par agent, selon le groupe de mission. */
    const TABLE_GROUPS = 'ripec_c2_groupes';

    /** @var settings Paramétrage de la campagne. */
    private $settings;

    /** @var int Campagne. */
    private $campaignid;

    /** @var \stdClass|null Répartition de la campagne, calculée une fois. */
    private $distribution = null;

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
     * Groupes de mission et leur plafond par agent, en euros.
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
     * Enveloppe annuelle.
     *
     * @return float 0 si elle n'est pas paramétrée : la valeur du point est alors fixe.
     */
    public function budget(): float {
        return max(0.0, (float) $this->settings->number(self::VAR_BUDGET));
    }

    /**
     * Paramétrage de 0.11.0 : plafonds de groupe en points et plafond de points par agent, sans
     * enveloppe. Les plafonds seraient lus en euros : la page des missions le signale.
     *
     * @return bool
     */
    public function legacy(): bool {
        return $this->settings->number(self::VAR_BUDGET) === null && $this->settings->number('ripec_c2_plafond_agent') !== null;
    }

    /**
     * Valeur du point : celle de la répartition de l'enveloppe, sinon la valeur fixe.
     *
     * @return float 0 si rien n'est paramétré.
     */
    public function point_value(): float {
        return $this->distribution()->pointvalue;
    }

    /**
     * Plafond d'un agent : le plus élevé des groupes de ses missions.
     *
     * @param string[] $groups Groupes des missions de l'agent.
     * @return array [plafond en euros (0 : aucun), groupe qui le donne].
     */
    public function ceiling(array $groups): array {
        $ceilings = $this->groups();
        $best = [0.0, ''];
        foreach ($groups as $group) {
            $value = $ceilings[$group] ?? 0.0;
            if ($value > $best[0]) {
                $best = [$value, (string) $group];
            }
        }
        return $best;
    }

    /**
     * Points par agent, sans montant.
     *
     * @return \stdClass[] Agent => agentid, name, hrid, assignments (avec points), groups (groupe => points), total.
     */
    private function points(): array {
        $agents = [];
        foreach (mission_manager::assignments($this->campaignid) as $assignment) {
            $points = mission_manager::points($assignment);
            if ($points <= 0) {
                continue;
            }
            $id = (int) $assignment->agentid;
            if (!isset($agents[$id])) {
                $agents[$id] = (object) ['agentid' => $id, 'name' => trim($assignment->lastname . ' ' . $assignment->firstname),
                    'hrid' => (string) $assignment->hrid, 'assignments' => [], 'groups' => [], 'total' => 0.0];
            }
            $assignment->points = $points;
            $group = (string) $assignment->c2group;
            $agents[$id]->assignments[] = $assignment;
            $agents[$id]->groups[$group] = ($agents[$id]->groups[$group] ?? 0) + $points;
            $agents[$id]->total += $points;
        }
        foreach ($agents as $agent) {
            $agent->total = round($agent->total, 4);
            ksort($agent->groups);
        }
        return $agents;
    }

    /**
     * Répartition de la campagne : valeur du point, montant de chaque agent, plafonds atteints.
     *
     * @return \stdClass agents (comme summary()), budget, pointvalue, points (total), distributed, leftover.
     */
    public function distribution(): \stdClass {
        if ($this->distribution !== null) {
            return $this->distribution;
        }
        $agents = $this->points();
        $budget = $this->budget();
        $points = 0.0;
        foreach ($agents as $agent) {
            [$agent->ceiling, $agent->ceilinggroup] = $this->ceiling(array_keys($agent->groups));
            $agent->capped = false;
            $agent->amount = 0.0;
            $points += $agent->total;
        }
        if ($budget > 0) {
            // Répartition au prorata des points ; un agent dont la part dépasse son plafond le
            // reçoit, et le reste de l'enveloppe se répartit à nouveau entre les autres.
            $open = $agents;
            $remaining = $budget;
            $value = 0.0;
            while ($open && $remaining > 0) {
                $sum = array_sum(array_map(static function (\stdClass $agent): float {
                    return $agent->total;
                }, $open));
                $value = $remaining / $sum;
                $capped = array_filter($open, static function (\stdClass $agent) use ($value): bool {
                    return $agent->ceiling > 0 && $agent->total * $value > $agent->ceiling;
                });
                if (!$capped) {
                    foreach ($open as $agent) {
                        $agent->amount = $agent->total * $value;
                    }
                    $remaining = 0.0;
                    break;
                }
                foreach ($capped as $id => $agent) {
                    $agent->amount = $agent->ceiling;
                    $agent->capped = true;
                    $remaining -= $agent->ceiling;
                    unset($open[$id]);
                }
            }
            $leftover = max(0.0, $remaining);
        } else {
            $value = max(0.0, (float) $this->settings->number(self::VAR_POINT));
            foreach ($agents as $agent) {
                $agent->amount = $agent->total * $value;
                if ($agent->ceiling > 0 && $agent->amount > $agent->ceiling) {
                    $agent->amount = $agent->ceiling;
                    $agent->capped = true;
                }
            }
            $leftover = 0.0;
        }
        $distributed = 0.0;
        foreach ($agents as $agent) {
            $agent->rawamount = round($agent->total * $value, 2);
            $agent->amount = round($agent->amount, 2);
            $distributed += $agent->amount;
            $agent->alerts = [];
            if ($agent->capped) {
                $agent->alerts[] = get_string('ripecc2:capped', 'mod_ose', (object) [
                    'amount' => format_float($agent->rawamount, 2), 'ceiling' => format_float($agent->ceiling, 2),
                    'group' => $agent->ceilinggroup]);
            }
            foreach (array_keys($agent->groups) as $group) {
                if ($group === '' || !array_key_exists($group, $this->groups())) {
                    $agent->alerts[] = get_string('ripecc2:nogroup', 'mod_ose');
                    break;
                }
            }
        }
        uasort($agents, static function (\stdClass $a, \stdClass $b): int {
            return strcmp(\core_text::strtolower($a->name), \core_text::strtolower($b->name));
        });
        $this->distribution = (object) ['agents' => $agents, 'budget' => $budget, 'pointvalue' => $value,
            'points' => round($points, 4), 'distributed' => round($distributed, 2), 'leftover' => round($leftover, 2)];
        return $this->distribution;
    }

    /**
     * Synthèse par agent des missions qui donnent des points.
     *
     * @param int $agentid Agent, 0 pour tous.
     * @return \stdClass[] Agent => agentid, name, hrid, assignments (avec points), groups (groupe => points),
     *                     total, ceiling (euros), ceilinggroup, rawamount (avant plafond), amount, capped, alerts.
     */
    public function summary(int $agentid = 0): array {
        $agents = $this->distribution()->agents;
        if ($agentid) {
            return isset($agents[$agentid]) ? [$agentid => $agents[$agentid]] : [];
        }
        return $agents;
    }

    /**
     * Plafonnements et missions sans groupe d'un agent.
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
        $keys = ['hrid', 'agent', 'mission', 'group', 'share', 'points', 'pointvalue', 'amount', 'agenttotal', 'ceiling',
            'agentamount', 'alerts'];
        foreach ($keys as $key) {
            $columns[$key] = get_string('ripecc2col:' . $key, 'mod_ose');
        }
        return $columns;
    }

    /**
     * Lignes de l'export RH : une par affectation qui donne des points ; le montant de l'agent
     * (plafonné) est réparti entre ses affectations au prorata de leurs points.
     *
     * @return array[]
     */
    public function export_rows(): array {
        $rows = [];
        $value = $this->point_value();
        foreach ($this->summary() as $agent) {
            foreach ($agent->assignments as $assignment) {
                $amount = $agent->total > 0 ? $agent->amount * $assignment->points / $agent->total : 0.0;
                $rows[] = ['hrid' => $agent->hrid, 'agent' => $agent->name, 'mission' => (string) $assignment->label,
                    'group' => (string) $assignment->c2group, 'share' => self::format(mission_manager::share($assignment)),
                    'points' => self::format($assignment->points), 'pointvalue' => format_float($value, 4, false),
                    'amount' => format_float(round($amount, 2), 2, false), 'agenttotal' => self::format($agent->total),
                    'ceiling' => $agent->ceiling > 0 ? format_float($agent->ceiling, 2, false) : '',
                    'agentamount' => format_float($agent->amount, 2, false), 'alerts' => implode(' ; ', $agent->alerts)];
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
