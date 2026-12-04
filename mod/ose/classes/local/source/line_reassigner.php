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

use mod_ose\local\campaign_manager;
use mod_ose\local\journal;
use mod_ose\local\responsibility;

/**
 * Réattribution de lignes de source attribuées à tort : une séance d'emploi du temps notée au
 * nom d'un collègue, un cours d'une source déposé sous le mauvais nom. La décision vise
 * l'empreinte de la ligne (ses champs et le nom lu) : elle est réappliquée à chaque nouvelle
 * analyse, après un nouveau dépôt ou une synchronisation, tant que la ligne est inchangée.
 *
 * Le gestionnaire des sources cherche dans toute la campagne. Un déposant cherche dans les
 * sources qui lui sont confiées, un responsable de département dans les lignes des agents de
 * son département : personne ne lit par ce biais ce qu'il ne lit pas ailleurs.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_reassigner {
    /** Lignes par page de résultats. */
    const PERPAGE = 50;

    /**
     * Réattributions d'une source, par empreinte de ligne.
     *
     * @param int $sourcedefid Source attendue.
     * @return \stdClass[]
     */
    public static function for_source(int $sourcedefid): array {
        global $DB;

        $reassigns = [];
        foreach ($DB->get_records('ose_line_reassign', ['sourcedefid' => $sourcedefid]) as $record) {
            $reassigns[$record->linekey] = $record;
        }
        return $reassigns;
    }

    /**
     * Vrai si l'utilisateur peut réattribuer des lignes dans cette campagne.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_use(\context_module $context, \stdClass $campaign, int $userid): bool {
        if ($campaign->state === campaign_manager::STATE_CLOTUREE) {
            return false;
        }
        if (has_capability('mod/ose:managesources', $context, $userid)) {
            return true;
        }
        if ($campaign->state !== campaign_manager::STATE_COLLECTE) {
            return false;
        }
        return (bool) self::scope($context, $campaign, $userid);
    }

    /**
     * Ce que l'utilisateur peut voir : sources confiées et départements dirigés. Nul pour le
     * gestionnaire des sources, qui voit tout.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return array|null ['sources' => int[], 'depts' => int[]], vide si rien.
     */
    private static function scope(\context_module $context, \stdClass $campaign, int $userid): ?array {
        if (has_capability('mod/ose:managesources', $context, $userid)) {
            return null;
        }
        $sources = has_capability('mod/ose:deposit', $context, $userid)
            ? array_keys(responsibility::sources_to_deposit((int) $campaign->id, $userid)) : [];
        $depts = has_capability('mod/ose:viewdepartment', $context, $userid)
            ? array_keys(responsibility::departments_headed((int) $campaign->id, $userid)) : [];
        return $sources || $depts ? ['sources' => $sources, 'depts' => $depts] : [];
    }

    /**
     * Clause SQL des lignes réattribuables par l'utilisateur (alias l pour la ligne, b pour le
     * lot) : lignes des dépôts en vigueur, hors propositions à vérifier.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return array [SQL, paramètres]
     */
    private static function where(\context_module $context, \stdClass $campaign, int $userid): array {
        global $DB;

        [$statesql, $params] = $DB->get_in_or_equal(
            [batch_manager::STATE_CHECKED, batch_manager::STATE_ACCEPTED],
            SQL_PARAMS_NAMED,
            'st'
        );
        $where = "l.campaignid = :campaignid AND b.state $statesql AND l.status <> :tocheck";
        $params += ['campaignid' => $campaign->id, 'tocheck' => analyser::STATUS_TOCHECK];
        $scope = self::scope($context, $campaign, $userid);
        if ($scope === null) {
            return [$where, $params];
        }
        $or = [];
        if ($scope['sources'] ?? []) {
            [$sql, $sparams] = $DB->get_in_or_equal($scope['sources'], SQL_PARAMS_NAMED, 'src');
            $or[] = "b.sourcedefid $sql";
            $params += $sparams;
        }
        if ($scope['depts'] ?? []) {
            [$sql, $dparams] = $DB->get_in_or_equal($scope['depts'], SQL_PARAMS_NAMED, 'dep');
            $or[] = "l.agentid IN (SELECT sa.id FROM {ose_agent} sa WHERE sa.deptid $sql)";
            $params += $dparams;
        }
        $where .= $or ? ' AND (' . implode(' OR ', $or) . ')' : ' AND 1 = 0';
        return [$where, $params];
    }

    /**
     * Recherche des lignes.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @param array $filters q (texte), agentid (-1 : sans agent), sourcedefid, from et to (horodatages).
     * @param int $page Page, à partir de 0.
     * @return array [total, lignes] ; chaque ligne porte aussi sourcetitle et sourcedefid.
     */
    public static function search(
        \context_module $context,
        \stdClass $campaign,
        int $userid,
        array $filters,
        int $page = 0
    ): array {
        global $DB;

        [$where, $params] = self::where($context, $campaign, $userid);
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND (' . $DB->sql_like('l.data', ':q1', false, false) . ' OR '
                . $DB->sql_like('l.rawname', ':q2', false, false) . ')';
            $params += ['q1' => '%' . $DB->sql_like_escape($q) . '%', 'q2' => '%' . $DB->sql_like_escape($q) . '%'];
        }
        $agentid = (int) ($filters['agentid'] ?? 0);
        if ($agentid > 0) {
            $where .= ' AND l.agentid = :agentid';
            $params['agentid'] = $agentid;
        } else if ($agentid < 0) {
            $where .= ' AND l.agentid IS NULL';
        }
        if (!empty($filters['sourcedefid'])) {
            $where .= ' AND b.sourcedefid = :sourcedefid';
            $params['sourcedefid'] = (int) $filters['sourcedefid'];
        }
        if (!empty($filters['from'])) {
            $where .= ' AND l.linedate >= :from';
            $params['from'] = (int) $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where .= ' AND l.linedate < :to';
            $params['to'] = (int) $filters['to'] + DAYSECS;
        }
        $from = "{ose_source_line} l
                 JOIN {ose_source_batch} b ON b.id = l.batchid
                 JOIN {ose_source_def} s ON s.id = b.sourcedefid";
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM $from WHERE $where", $params);
        $lines = $DB->get_records_sql(
            "SELECT l.*, b.sourcedefid, s.title AS sourcetitle
               FROM $from
              WHERE $where
           ORDER BY l.linedate, s.title, l.linenum, l.id",
            $params,
            $page * self::PERPAGE,
            self::PERPAGE
        );
        return [$total, $lines];
    }

    /**
     * Réattribue des lignes à un agent.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int[] $lineids Lignes choisies.
     * @param int $toagentid Agent à qui elles reviennent.
     * @param bool $keepboth Vrai si elles restent aussi à la personne d'origine (co-intervention).
     * @param string $reason Motif, obligatoire.
     * @return int Nombre de lignes réattribuées.
     */
    public static function reassign(
        \context_module $context,
        \stdClass $campaign,
        array $lineids,
        int $toagentid,
        bool $keepboth,
        string $reason
    ): int {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        if (!self::can_use($context, $campaign, (int) $USER->id)) {
            throw new \required_capability_exception($context, 'mod/ose:deposit', 'nopermissions', '');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $agent = $DB->get_record('ose_agent', ['id' => $toagentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        $lineids = array_values(array_unique(array_filter(array_map('intval', $lineids))));
        if (!$lineids) {
            throw new \moodle_exception('error:reassignnone', 'mod_ose');
        }

        // Seules comptent les lignes que l'utilisateur peut voir : un identifiant ajouté à la main est ignoré.
        [$where, $params] = self::where($context, $campaign, (int) $USER->id);
        [$insql, $inparams] = $DB->get_in_or_equal($lineids, SQL_PARAMS_NAMED, 'line');
        $lines = $DB->get_records_sql(
            "SELECT l.*, b.sourcedefid
               FROM {ose_source_line} l
               JOIN {ose_source_batch} b ON b.id = l.batchid
              WHERE $where AND l.id $insql",
            $params + $inparams
        );
        $types = [];
        $batches = [];
        $count = 0;
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        foreach ($lines as $line) {
            if (!$keepboth && (int) $line->agentid === (int) $agent->id) {
                continue;
            }
            $data = (array) json_decode((string) $line->data, true);
            $type = $types[$line->sourcetype] ??= source_type::create(
                $line->sourcetype,
                \mod_ose\local\config\config_manager::content($campaign->id),
                (int) $campaign->id
            );
            $record = (object) [
                'campaignid' => $campaign->id,
                'sourcedefid' => $line->sourcedefid,
                'linekey' => analyser::line_key($data, (string) $line->rawname),
                'summary' => $type->describe($data),
                'fromagentid' => $line->agentid ?: null,
                'rawname' => $line->rawname,
                'toagentid' => $agent->id,
                'keepboth' => (int) $keepboth,
                'reason' => \core_text::substr($reason, 0, 255),
                'usermodified' => $USER->id,
                'timecreated' => $now,
            ];
            // Une nouvelle décision sur la même ligne remplace la précédente.
            $existing = $DB->get_record('ose_line_reassign', ['sourcedefid' => $record->sourcedefid,
                'linekey' => $record->linekey]);
            if ($existing) {
                $record->id = $existing->id;
                $DB->update_record('ose_line_reassign', $record);
            } else {
                $DB->insert_record('ose_line_reassign', $record);
            }
            $batches[$line->batchid] = true;
            $count++;
        }
        if ($count) {
            journal::add($campaign->oseid, $campaign->id, 'lines_reassigned', 'agent', (int) $agent->id, [
                'count' => $count,
                'keepboth' => (int) $keepboth,
                'reason' => $reason,
            ]);
        }
        $transaction->allow_commit();
        foreach (array_keys($batches) as $batchid) {
            batch_manager::relines((int) $batchid);
        }
        return $count;
    }

    /**
     * Réattributions visibles : toutes pour le gestionnaire des sources, les siennes pour les autres.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return \stdClass[] Avec sourcetitle, fromname et toname.
     */
    public static function decisions(\context_module $context, \stdClass $campaign, int $userid): array {
        global $DB;

        $where = 'r.campaignid = :campaignid';
        $params = ['campaignid' => $campaign->id];
        if (!has_capability('mod/ose:managesources', $context, $userid)) {
            $where .= ' AND r.usermodified = :userid';
            $params['userid'] = $userid;
        }
        return $DB->get_records_sql(
            "SELECT r.*, s.title AS sourcetitle,
                    fa.lastname AS fromlastname, fa.firstname AS fromfirstname,
                    ta.lastname AS tolastname, ta.firstname AS tofirstname
               FROM {ose_line_reassign} r
               JOIN {ose_source_def} s ON s.id = r.sourcedefid
          LEFT JOIN {ose_agent} fa ON fa.id = r.fromagentid
          LEFT JOIN {ose_agent} ta ON ta.id = r.toagentid
              WHERE $where
           ORDER BY r.timecreated DESC, r.id DESC",
            $params
        );
    }

    /**
     * Annule une réattribution : la ligne revient à ce que dit la source.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $reassignid Réattribution.
     */
    public static function undo(\context_module $context, \stdClass $campaign, int $reassignid): void {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        $record = $DB->get_record('ose_line_reassign', ['id' => $reassignid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        $manages = has_capability('mod/ose:managesources', $context);
        $author = (int) $record->usermodified === (int) $USER->id;
        if (!$manages && (!$author || !self::can_use($context, $campaign, (int) $USER->id))) {
            throw new \required_capability_exception($context, 'mod/ose:managesources', 'nopermissions', '');
        }
        $DB->delete_records('ose_line_reassign', ['id' => $record->id]);
        journal::add($campaign->oseid, $campaign->id, 'line_reassign_undone', 'agent', (int) $record->toagentid, [
            'summary' => (string) $record->summary,
        ]);
        $current = batch_manager::current((int) $record->sourcedefid);
        if ($current) {
            batch_manager::relines((int) $current->id);
        }
    }
}
