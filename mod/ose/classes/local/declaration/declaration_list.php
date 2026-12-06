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

/**
 * Liste des déclarations d'une campagne pour le gestionnaire et la direction : filtrée,
 * triée et paginée par la base, avec pour chaque agent l'état de sa déclaration, ses lignes à
 * confirmer et incomplètes, et l'état de sa vérification.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_list {
    /** Colonnes triables. */
    const SORTS = [
        'name' => 'a.lastname, a.firstname, a.id',
        'department' => 'deptname, a.lastname, a.firstname, a.id',
        'state' => 'declstate, a.lastname, a.firstname, a.id',
    ];

    /**
     * Une page de la liste.
     *
     * @param int $campaignid Campagne.
     * @param array $filters search (nom), deptid, state (état de déclaration).
     * @param string $sort Colonne (SORTS).
     * @param string $dir Sens.
     * @param int $page Page.
     * @param int $perpage Lignes par page (0 : toutes).
     * @return array [total, lignes : agent (id, lastname, firstname, userid), deptname, declstate,
     *     declarationid, toconfirm, incomplete, verifstate]
     */
    public static function page(
        int $campaignid,
        array $filters,
        string $sort = 'name',
        string $dir = 'ASC',
        int $page = 0,
        int $perpage = 0
    ): array {
        global $DB;

        // Un agent sans déclaration est « non publiée » : la constante est écrite dans la requête,
        // pour servir à la fois au filtre, au tri et à la sélection.
        $declstate = "COALESCE(d.state, '" . declaration_manager::STATE_UNPUBLISHED . "')";
        $where = ['a.campaignid = :campaignid'];
        $params = ['campaignid' => $campaignid];
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $DB->sql_like_escape($search) . '%';
            $where[] = '(' . $DB->sql_like('a.lastname', ':s1', false, false) . ' OR '
                . $DB->sql_like('a.firstname', ':s2', false, false) . ')';
            $params += ['s1' => $like, 's2' => $like];
        }
        if (!empty($filters['deptid'])) {
            $where[] = 'a.deptid = :deptid';
            $params['deptid'] = (int) $filters['deptid'];
        }
        if (($filters['state'] ?? '') !== '') {
            $where[] = "$declstate = :state";
            $params['state'] = (string) $filters['state'];
        }
        $from = '{ose_agent} a
             LEFT JOIN {ose_declaration} d ON d.campaignid = a.campaignid AND d.agentid = a.id
             LEFT JOIN {ose_dept} dp ON dp.id = a.deptid
             LEFT JOIN {ose_verif_agent} va ON va.campaignid = a.campaignid AND va.agentid = a.id';
        $wheresql = implode(' AND ', $where);
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM $from WHERE $wheresql", $params);
        $order = self::SORTS[$sort] ?? self::SORTS['name'];
        if ($dir === 'DESC') {
            $order = implode(', ', array_map(static function (string $column): string {
                return trim($column) . ' DESC';
            }, explode(',', $order)));
        }
        $rows = $DB->get_records_sql(
            "SELECT a.id, a.lastname, a.firstname, a.userid, COALESCE(dp.name, '') AS deptname, d.id AS declarationid,
                    $declstate AS declstate, va.state AS verifstate
               FROM $from
              WHERE $wheresql
           ORDER BY $order",
            $params,
            $perpage ? $page * $perpage : 0,
            $perpage
        );
        // Lignes à confirmer et incomplètes des seuls agents de la page, en une requête.
        foreach ($rows as $row) {
            $row->toconfirm = 0;
            $row->incomplete = 0;
        }
        if ($rows) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
            $rs = $DB->get_recordset_sql(
                "SELECT agentid, status, COUNT(1) AS n
                   FROM {ose_line}
                  WHERE campaignid = :campaignid AND agentid $insql AND status IN (:toconfirm, :incomplete)
               GROUP BY agentid, status",
                $inparams + ['campaignid' => $campaignid, 'toconfirm' => line_rules::STATUS_TOCONFIRM,
                    'incomplete' => line_rules::STATUS_INCOMPLETE]
            );
            foreach ($rs as $count) {
                $field = $count->status === line_rules::STATUS_TOCONFIRM ? 'toconfirm' : 'incomplete';
                $rows[$count->agentid]->$field = (int) $count->n;
            }
            $rs->close();
        }
        return [$total, $rows];
    }
}
