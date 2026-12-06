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

namespace mod_ose\local\output;

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\prefill\settings;
use mod_ose\local\verification\vocabulary as verif;

/**
 * Bilan de paiement d'une campagne, lu dans les résultats enregistrés du jeu validé : colonnes
 * déduites du paramétrage (circuits et indicateurs de paiement), comparaison avec la campagne
 * précédente.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bilan {
    /**
     * Colonnes du bilan, dans l'ordre de l'export : service et plafond, colonnes de base, une
     * colonne par circuit dérogatoire ou pour information, puis les indicateurs de paiement.
     *
     * @param settings $settings Paramétrage.
     * @return array Résultat (bilan:…, pay:…) => libellé.
     */
    public static function columns(settings $settings): array {
        $content = $settings->content;
        $columns = [];
        $items = [];
        foreach ($content['payment'] ?? [] as $item) {
            $items[$item['id']] = $item['label'] !== '' ? (string) $item['label'] : (string) $item['id'];
        }
        foreach ([vocabulary::PAY_SERVICE, vocabulary::PAY_CEILING] as $role) {
            $id = payment::role_item($content, $role);
            if ($id !== '') {
                $columns[vocabulary::RESULT_PAY . $id] = $items[$id];
            }
        }
        foreach ([vocabulary::BILAN_SERVICE, vocabulary::BILAN_LEAVE, vocabulary::BILAN_INFO] as $id) {
            $columns[vocabulary::RESULT_BILAN . $id] = get_string('bilancol_' . $id, 'mod_ose');
        }
        $skip = [$settings->text('circuit_refus'), $settings->text('circuit_conge')];
        foreach ($content['circuits'] ?? [] as $circuit) {
            if ($circuit['role'] === verif::ROLE_SERVICE || in_array($circuit['id'], $skip, true)) {
                continue;
            }
            $label = $circuit['column'] !== '' ? $circuit['column']
                : ($circuit['label'] !== '' ? $circuit['label'] : $circuit['id']);
            $columns[vocabulary::RESULT_BILAN . vocabulary::BILAN_CIRCUIT_PREFIX . $circuit['id']] = (string) $label;
        }
        foreach ($items as $id => $label) {
            $key = vocabulary::RESULT_PAY . $id;
            if (!isset($columns[$key])) {
                $columns[$key] = $label;
            }
        }
        return $columns;
    }

    /** Colonnes triables de la liste des agents. */
    const SORTS = ['name' => 'a.lastname, a.firstname, a.id', 'department' => 'deptname, a.lastname, a.firstname, a.id',
        'status' => 'a.status, a.lastname, a.firstname, a.id'];

    /**
     * Agents de la campagne dont la vérification n'est pas validée : ils restent hors des tableaux de
     * bord, des bilans et des extraits CNECA, ce que les pages annoncent.
     *
     * @param int $campaignid Campagne.
     * @return int
     */
    public static function unvalidated(int $campaignid): int {
        global $DB;

        return (int) $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {ose_agent} a
          LEFT JOIN {ose_verif_agent} v ON v.agentid = a.id AND v.campaignid = a.campaignid
              WHERE a.campaignid = :campaignid AND a.included = 1 AND (v.id IS NULL OR v.state <> :validated)",
            ['campaignid' => $campaignid, 'validated' => verif::AGENT_VALIDATED]
        );
    }

    /**
     * Agents d'une campagne qui ont un bilan, triés par nom (ou selon $sort).
     *
     * @param int $campaignid Campagne.
     * @param array $filters search (nom), deptid, status (statut de l'agent), agentid.
     * @param string $sort Colonne de tri (SORTS).
     * @param string $dir Sens.
     * @return \stdClass[] Agents, avec deptname et verifstate.
     */
    public static function agents(int $campaignid, array $filters = [], string $sort = 'name', string $dir = 'ASC'): array {
        global $DB;

        // Seuls les agents dont la vérification est validée : les chiffres d'un agent encore en
        // vérification ne sont pas arrêtés, et ne doivent ni entrer dans les tableaux ni partir à la CNECA.
        $where = ['a.campaignid = :campaignid', 'a.included = 1', 'v.state = :validated'];
        $params = ['campaignid' => $campaignid, 'validated' => verif::AGENT_VALIDATED,
            'item' => vocabulary::RESULT_BILAN . vocabulary::BILAN_RETAINED,
            'kind' => campaign_calculator::KIND_VALIDATED, 'mode' => campaign_calculator::MODE_REALISED];
        if (!empty($filters['deptid'])) {
            $where[] = 'a.deptid = :deptid';
            $params['deptid'] = (int) $filters['deptid'];
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $where[] = 'a.status = :status';
            $params['status'] = (string) $filters['status'];
        }
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $fullname = $DB->sql_concat('a.lastname', "' '", 'a.firstname');
            $where[] = $DB->sql_like($fullname, ':search', false, false);
            $params['search'] = '%' . $DB->sql_like_escape(trim((string) $filters['search'])) . '%';
        }
        if (!empty($filters['agentid'])) {
            $where[] = 'a.id = :agentid';
            $params['agentid'] = (int) $filters['agentid'];
        }
        $order = self::SORTS[$sort] ?? self::SORTS['name'];
        if ($dir === 'DESC') {
            $order = implode(', ', array_map(static function (string $column): string {
                return trim($column) . ' DESC';
            }, explode(',', $order)));
        }
        $sql = "SELECT a.*, COALESCE(d.name, '') AS deptname, v.state AS verifstate
                  FROM {ose_agent} a
                  JOIN {ose_result} r ON r.agentid = a.id AND r.campaignid = a.campaignid AND r.kind = :kind
                       AND r.mode = :mode AND r.item = :item
             LEFT JOIN {ose_dept} d ON d.id = a.deptid
                  JOIN {ose_verif_agent} v ON v.agentid = a.id AND v.campaignid = a.campaignid
                 WHERE " . implode(' AND ', $where) . "
              ORDER BY $order";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Valeurs enregistrées du bilan et du paiement.
     *
     * @param int $campaignid Campagne.
     * @param int[]|null $agentids Agents ; nul pour tous.
     * @return array Agent => résultat => valeur (texte) ou nul.
     */
    public static function values(int $campaignid, ?array $agentids = null): array {
        global $DB;

        if ($agentids !== null && !$agentids) {
            return [];
        }
        $params = ['campaignid' => $campaignid, 'kind' => campaign_calculator::KIND_VALIDATED,
            'mode' => campaign_calculator::MODE_REALISED,
            'bilan' => $DB->sql_like_escape(vocabulary::RESULT_BILAN) . '%',
            'pay' => $DB->sql_like_escape(vocabulary::RESULT_PAY) . '%'];
        $select = "campaignid = :campaignid AND kind = :kind AND mode = :mode
                   AND (" . $DB->sql_like('item', ':bilan') . " OR " . $DB->sql_like('item', ':pay') . ")";
        if ($agentids !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
            $select .= " AND agentid $insql";
            $params += $inparams;
        }
        $values = [];
        $rs = $DB->get_recordset_select('ose_result', $select, $params, '', 'id, agentid, item, value');
        foreach ($rs as $row) {
            $values[(int) $row->agentid][$row->item] = $row->value;
        }
        $rs->close();
        return $values;
    }

    /**
     * Agents de la campagne précédente correspondant à ceux-ci : même compte, sinon même
     * identifiant RH.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $agents Agents de la campagne.
     * @return array [campagne précédente (id, 0 si aucune), agent => agent précédent].
     */
    public static function previous(\stdClass $campaign, array $agents): array {
        global $DB;

        $previousid = (int) ($campaign->previousid ?? 0);
        if (!$previousid) {
            $previous = $DB->get_records_select(
                'ose_campaign',
                'oseid = :oseid AND id <> :id AND startdate < :startdate',
                ['oseid' => $campaign->oseid, 'id' => $campaign->id, 'startdate' => (int) $campaign->startdate],
                'startdate DESC',
                'id',
                0,
                1
            );
            $previousid = $previous ? (int) reset($previous)->id : 0;
        }
        if (!$previousid) {
            return [0, []];
        }
        $byuser = [];
        $byhrid = [];
        $rs = $DB->get_recordset('ose_agent', ['campaignid' => $previousid], '', 'id, userid, hrid');
        foreach ($rs as $old) {
            if ($old->userid) {
                $byuser[(int) $old->userid] = (int) $old->id;
            }
            if ((string) $old->hrid !== '') {
                $byhrid[(string) $old->hrid] = (int) $old->id;
            }
        }
        $rs->close();
        $map = [];
        foreach ($agents as $agent) {
            $match = ($agent->userid ? ($byuser[(int) $agent->userid] ?? 0) : 0)
                ?: ((string) $agent->hrid !== '' ? ($byhrid[(string) $agent->hrid] ?? 0) : 0);
            if ($match) {
                $map[(int) $agent->id] = $match;
            }
        }
        return [$previousid, $map];
    }

    /**
     * Lignes du bilan : valeurs, valeurs de l'année précédente, écarts et alerte.
     *
     * @param \stdClass $campaign Campagne.
     * @param settings $settings Paramétrage.
     * @param array $filters deptid, status, agentid, flagged (seulement les écarts à regarder).
     * @param \stdClass[]|null $agents Agents déjà lus (une page de la liste) ; nul pour ceux du filtre.
     * @return \stdClass[] agent, values, previous (ou nul), diffs, flagged.
     */
    public static function rows(\stdClass $campaign, settings $settings, array $filters = [], ?array $agents = null): array {
        $agents = $agents ?? self::agents((int) $campaign->id, $filters);
        $values = self::values((int) $campaign->id, array_keys($agents));
        [$previousid, $map] = self::previous($campaign, $agents);
        $oldvalues = $previousid ? self::values($previousid, array_values($map)) : [];
        $columns = array_keys(self::columns($settings));
        $threshold = decimal::of((string) ($settings->number('seuil_ecart_bilan') ?? 0)) ?? decimal::zero();
        $rows = [];
        foreach ($agents as $agent) {
            $row = (object) ['agent' => $agent, 'values' => $values[(int) $agent->id] ?? [], 'previous' => null,
                'diffs' => [], 'flagged' => false];
            $oldid = $map[(int) $agent->id] ?? 0;
            if ($oldid && isset($oldvalues[$oldid])) {
                $row->previous = $oldvalues[$oldid];
                foreach ($columns as $column) {
                    $diff = self::diff($row->values[$column] ?? null, $row->previous[$column] ?? null);
                    $row->diffs[$column] = $diff;
                    if ($diff !== null && $diff->abs()->cmp($threshold) > 0 && !$threshold->is_zero()) {
                        $row->flagged = true;
                    }
                }
            }
            if (!empty($filters['flagged']) && !$row->flagged) {
                continue;
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Totaux des colonnes pour des agents, lus en flux : la page n'affiche qu'une page d'agents
     * mais totalise tout le filtre, sans charger toute la campagne en mémoire.
     *
     * @param int $campaignid Campagne.
     * @param int[] $agentids Agents.
     * @return decimal[] Résultat => total.
     */
    public static function totals(int $campaignid, array $agentids): array {
        global $DB;

        $totals = [];
        foreach (array_chunk($agentids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $params += ['campaignid' => $campaignid, 'kind' => campaign_calculator::KIND_VALIDATED,
                'mode' => campaign_calculator::MODE_REALISED,
                'bilan' => $DB->sql_like_escape(vocabulary::RESULT_BILAN) . '%',
                'pay' => $DB->sql_like_escape(vocabulary::RESULT_PAY) . '%'];
            $rs = $DB->get_recordset_select(
                'ose_result',
                "campaignid = :campaignid AND kind = :kind AND mode = :mode AND agentid $insql
                 AND (" . $DB->sql_like('item', ':bilan') . " OR " . $DB->sql_like('item', ':pay') . ")",
                $params,
                '',
                'id, item, value'
            );
            foreach ($rs as $row) {
                $value = decimal::of((string) $row->value);
                if ($value) {
                    $totals[$row->item] = ($totals[$row->item] ?? decimal::zero())->add($value);
                }
            }
            $rs->close();
        }
        return $totals;
    }

    /**
     * Écart entre deux valeurs enregistrées.
     *
     * @param string|null $new Valeur de la campagne.
     * @param string|null $old Valeur de la campagne précédente.
     * @return decimal|null Nul si l'une manque.
     */
    public static function diff(?string $new, ?string $old): ?decimal {
        if ($new === null || $old === null || $new === '' || $old === '') {
            return null;
        }
        $a = decimal::of($new);
        $b = decimal::of($old);
        return $a && $b ? $a->sub($b) : null;
    }

    /**
     * Valeur affichée : une décimale au plus, « – » si elle manque.
     *
     * @param string|decimal|null $value Valeur.
     * @param int $decimals Décimales.
     * @return string
     */
    public static function format($value, int $decimals = 2): string {
        if ($value === null || $value === '') {
            return '–';
        }
        $decimal = $value instanceof decimal ? $value : decimal::of((string) $value);
        return $decimal ? format_float($decimal->to_float(), $decimals, true, true) : '–';
    }
}
