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

use mod_ose\local\agent_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\journal;
use mod_ose\local\responsibility;

/**
 * Réattribution de lignes de source attribuées à tort : une séance d'emploi du temps notée au
 * nom d'un collègue, un cours d'une source déposé sous le mauvais nom. La décision vise
 * l'empreinte de la ligne (ses champs et le nom lu) : elle est réappliquée à chaque nouvelle
 * analyse, après un nouveau dépôt ou une synchronisation, tant que la ligne est inchangée.
 *
 * Une réattribution est d'abord une proposition. Les collègues concernés (la personne qui perd
 * la ligne, celles qui la reçoivent, sauf l'auteur) la confirment ou la refusent ; un refus, ou un
 * collègue sans compte, la renvoie au gestionnaire des sources qui arbitre. Le gestionnaire des
 * sources applique directement ses propres décisions. Une ligne peut revenir à plusieurs
 * enseignants : elle est alors comptée en co-intervention pour chacun.
 *
 * Le gestionnaire des sources cherche dans toute la campagne. Un déposant cherche dans les
 * sources qui lui sont confiées, un responsable de département dans les lignes des agents de
 * son département. Un enseignant voit ses lignes et les lignes sans agent ; il ne voit celles
 * de ses collègues qu'en cherchant des mots précis (au moins trois caractères), et ne peut
 * proposer que ce qui le concerne : une ligne à son nom, ou une ligne qu'il dit sienne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_reassigner {
    /** Lignes par page de résultats. */
    const PERPAGE = 50;

    /** Lignes au plus pour une réattribution de toutes les lignes trouvées. */
    const MAXLINES = 2000;

    /** Proposition en attente des collègues concernés. */
    const STATE_PENDING = 'pending';

    /** Proposition refusée par un collègue, ou sans réponse possible : le gestionnaire arbitre. */
    const STATE_ARBITRATION = 'arbitration';

    /** Proposition acceptée : appliquée aux lignes. */
    const STATE_ACCEPTED = 'accepted';

    /** Proposition refusée par le gestionnaire. */
    const STATE_REFUSED = 'refused';

    /** Proposition retirée par son auteur. */
    const STATE_CANCELLED = 'cancelled';

    /** Longueur minimale de la recherche pour qu'un enseignant voie les lignes de ses collègues. */
    const MINSEARCH = 3;

    /**
     * Réattributions acceptées d'une source, par empreinte de ligne : la plus récente l'emporte.
     *
     * @param int $sourcedefid Source attendue.
     * @return \stdClass[]
     */
    public static function for_source(int $sourcedefid): array {
        global $DB;

        $reassigns = [];
        $records = $DB->get_records_sql(
            "SELECT r.*
               FROM {ose_line_reassign} r
               JOIN {ose_reassign_proposal} p ON p.id = r.proposalid
              WHERE r.sourcedefid = :sourcedefid AND p.state = :accepted
           ORDER BY r.timecreated, r.id",
            ['sourcedefid' => $sourcedefid, 'accepted' => self::STATE_ACCEPTED]
        );
        foreach ($records as $record) {
            $reassigns[$record->linekey] = $record;
        }
        return $reassigns;
    }

    /**
     * Enseignants à qui revient une décision : l'agent désigné puis les autres.
     *
     * @param \stdClass $record Décision ou proposition (toagentid, coagentids).
     * @return int[]
     */
    public static function targets(\stdClass $record): array {
        $ids = array_merge([(int) $record->toagentid], array_map('intval', explode(',', (string) ($record->coagentids ?? ''))));
        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Vrai si l'utilisateur peut chercher des lignes et proposer des réattributions.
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
     * Ce que l'utilisateur peut voir : sources confiées, départements dirigés, et pour un
     * enseignant ses propres lignes. Nul pour le gestionnaire des sources, qui voit tout.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return array|null ['sources' => int[], 'depts' => int[], 'agentid' => int], vide si rien.
     */
    private static function scope(\context_module $context, \stdClass $campaign, int $userid): ?array {
        if (has_capability('mod/ose:managesources', $context, $userid)) {
            return null;
        }
        $sources = has_capability('mod/ose:deposit', $context, $userid)
            ? array_keys(responsibility::sources_to_deposit((int) $campaign->id, $userid)) : [];
        $depts = has_capability('mod/ose:viewdepartment', $context, $userid)
            ? array_keys(responsibility::departments_headed((int) $campaign->id, $userid)) : [];
        $agent = has_capability('mod/ose:declare', $context, $userid)
            ? agent_manager::get_for_user((int) $campaign->id, $userid) : null;
        $agentid = $agent && $agent->included ? (int) $agent->id : 0;
        return $sources || $depts || $agentid ? ['sources' => $sources, 'depts' => $depts, 'agentid' => $agentid] : [];
    }

    /**
     * Agent de l'utilisateur dans la campagne, 0 s'il n'en a pas.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return int
     */
    public static function own_agent(\stdClass $campaign, int $userid): int {
        $agent = agent_manager::get_for_user((int) $campaign->id, $userid);
        return $agent ? (int) $agent->id : 0;
    }

    /**
     * Clause SQL des lignes réattribuables par l'utilisateur (alias l pour la ligne, b pour le
     * lot) : lignes des dépôts en vigueur, hors propositions à vérifier.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @param string $q Mots cherchés : au moins MINSEARCH caractères ouvrent à un enseignant les lignes de ses collègues.
     * @param bool $strict Vrai pour ne garder que les sources confiées et les départements dirigés.
     * @return array [SQL, paramètres]
     */
    private static function where(
        \context_module $context,
        \stdClass $campaign,
        int $userid,
        string $q = '',
        bool $strict = false
    ): array {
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
        if (!$strict && !empty($scope['agentid'])) {
            if (\core_text::strlen(trim($q)) >= self::MINSEARCH) {
                $or[] = '1 = 1';
            } else {
                $or[] = '(l.agentid = :ownagent OR l.agentid IS NULL)';
                $params['ownagent'] = $scope['agentid'];
            }
        }
        $where .= $or ? ' AND (' . implode(' OR ', $or) . ')' : ' AND 1 = 0';
        return [$where, $params];
    }

    /**
     * Requête des lignes correspondant aux filtres, dans le périmètre de l'utilisateur.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @param array $filters q (texte), agentid (-1 : sans agent), sourcedefid, from et to (horodatages).
     * @return array [from, where, params].
     */
    private static function filtered(\context_module $context, \stdClass $campaign, int $userid, array $filters): array {
        global $DB;

        $q = trim((string) ($filters['q'] ?? ''));
        [$where, $params] = self::where($context, $campaign, $userid, $q);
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
        return [$from, $where, $params];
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

        [$from, $where, $params] = self::filtered($context, $campaign, $userid, $filters);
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
     * Identifiants de toutes les lignes trouvées, pour « toutes les lignes trouvées ».
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @param array $filters Filtres de search().
     * @return int[]|null Nul au-delà de MAXLINES lignes.
     */
    public static function search_ids(\context_module $context, \stdClass $campaign, int $userid, array $filters): ?array {
        global $DB;

        [$from, $where, $params] = self::filtered($context, $campaign, $userid, $filters);
        $sql = "SELECT l.id FROM $from WHERE $where ORDER BY l.id";
        $ids = array_keys($DB->get_records_sql($sql, $params, 0, self::MAXLINES + 1));
        return count($ids) > self::MAXLINES ? null : array_map('intval', $ids);
    }

    /**
     * Propose de réattribuer des lignes. Appliquée tout de suite si l'auteur est gestionnaire des
     * sources, ou si personne d'autre n'est concerné ; sinon les collègues concernés sont consultés.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int[] $lineids Lignes choisies.
     * @param int[] $toagentids Enseignants à qui elles reviennent, le premier désigné, les autres en co-intervention.
     * @param bool $keepboth Vrai si elles restent aussi à la personne d'origine (co-intervention).
     * @param string $reason Motif, obligatoire.
     * @return \stdClass|null Proposition (avec count, nombre de lignes), nulle si rien ne change.
     */
    public static function propose(
        \context_module $context,
        \stdClass $campaign,
        array $lineids,
        array $toagentids,
        bool $keepboth,
        string $reason
    ): ?\stdClass {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        if (!self::can_use($context, $campaign, (int) $USER->id)) {
            throw new \required_capability_exception($context, 'mod/ose:deposit', 'nopermissions', '');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $toagentids = array_values(array_unique(array_filter(array_map('intval', $toagentids))));
        if (!$toagentids) {
            throw new \moodle_exception('error:reassignnoagent', 'mod_ose');
        }
        [$insql, $inparams] = $DB->get_in_or_equal($toagentids, SQL_PARAMS_NAMED, 'ag');
        $targets = $DB->get_records_select(
            'ose_agent',
            "id $insql AND campaignid = :campaignid AND included = 1",
            $inparams + ['campaignid' => $campaign->id]
        );
        if (count($targets) !== count($toagentids)) {
            throw new \moodle_exception('error:reassignnoagent', 'mod_ose');
        }
        $lineids = array_values(array_unique(array_filter(array_map('intval', $lineids))));
        if (!$lineids) {
            throw new \moodle_exception('error:reassignnone', 'mod_ose');
        }

        // Seules comptent les lignes que l'utilisateur peut voir : un identifiant ajouté à la main est ignoré.
        $manages = has_capability('mod/ose:managesources', $context);
        $ownagent = self::own_agent($campaign, (int) $USER->id);
        [$where, $params] = self::where($context, $campaign, (int) $USER->id, str_repeat('x', self::MINSEARCH));
        [$strictwhere, $strictparams] = self::where($context, $campaign, (int) $USER->id, '', true);
        [$insql, $inparams] = $DB->get_in_or_equal($lineids, SQL_PARAMS_NAMED, 'line');
        $sql = "SELECT l.*, b.sourcedefid
                  FROM {ose_source_line} l
                  JOIN {ose_source_batch} b ON b.id = l.batchid
                 WHERE %s AND l.id $insql";
        $lines = $DB->get_records_sql(sprintf($sql, $where), $params + $inparams);
        $authority = $DB->get_records_sql(sprintf($sql, $strictwhere), $strictparams + $inparams);

        $types = [];
        $chosen = [];
        $concerned = $toagentids;
        foreach ($lines as $line) {
            $from = (int) $line->agentid;
            // Un enseignant ne propose que ce qui le concerne.
            if (!isset($authority[$line->id]) && $from !== $ownagent && !in_array($ownagent, $toagentids, true)) {
                continue;
            }
            $gain = array_diff($toagentids, [$from]);
            if (!$gain && (!$keepboth || count($toagentids) === 1)) {
                continue;
            }
            $chosen[] = $line;
            if ($from) {
                $concerned[] = $from;
            }
        }
        if (!$chosen) {
            return null;
        }

        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $proposal = (object) [
            'campaignid' => $campaign->id,
            'toagentid' => $toagentids[0],
            'coagentids' => implode(',', array_slice($toagentids, 1)),
            'keepboth' => (int) $keepboth,
            'reason' => \core_text::substr($reason, 0, 255),
            'state' => self::STATE_PENDING,
            'proposerid' => $USER->id,
            'arbiterid' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $proposal->id = $DB->insert_record('ose_reassign_proposal', $proposal);
        foreach ($chosen as $line) {
            $data = (array) json_decode((string) $line->data, true);
            $type = $types[$line->sourcetype] ??= source_type::create(
                $line->sourcetype,
                \mod_ose\local\config\config_manager::content($campaign->id),
                (int) $campaign->id
            );
            $DB->insert_record('ose_line_reassign', (object) [
                'campaignid' => $campaign->id,
                'sourcedefid' => $line->sourcedefid,
                'linekey' => analyser::line_key($data, (string) $line->rawname),
                'summary' => $type->describe($data),
                'fromagentid' => $line->agentid ?: null,
                'rawname' => $line->rawname,
                'toagentid' => $proposal->toagentid,
                'coagentids' => $proposal->coagentids,
                'keepboth' => (int) $keepboth,
                'reason' => $proposal->reason,
                'usermodified' => $USER->id,
                'timecreated' => $now,
                'proposalid' => $proposal->id,
            ]);
        }
        $proposal->count = count($chosen);

        // Collègues à consulter : tous ceux que la décision touche, sauf l'auteur.
        $concerned = array_diff(array_unique($concerned), [$ownagent]);
        $asks = [];
        if (!$manages && $concerned) {
            [$insql, $inparams] = $DB->get_in_or_equal($concerned, SQL_PARAMS_NAMED, 'cc');
            foreach ($DB->get_records_select('ose_agent', "id $insql", $inparams, 'lastname, firstname', 'id, userid') as $agent) {
                $ask = (object) ['proposalid' => $proposal->id, 'agentid' => $agent->id, 'userid' => (int) $agent->userid,
                    'answer' => '', 'timeanswered' => 0];
                $ask->id = $DB->insert_record('ose_reassign_ask', $ask);
                $asks[] = $ask;
            }
        }
        journal::add($campaign->oseid, $campaign->id, 'reassign_proposed', 'agent', (int) $proposal->toagentid, [
            'count' => $proposal->count,
            'keepboth' => (int) $keepboth,
            'targets' => $toagentids,
            'reason' => $reason,
        ]);
        $transaction->allow_commit();

        if (!$asks) {
            self::apply($campaign, $proposal);
            if ($manages && $concerned) {
                reassign_notifier::applied($campaign, $proposal, $concerned);
            }
        } else {
            self::advance($context, $campaign, $proposal, true);
        }
        return $DB->get_record('ose_reassign_proposal', ['id' => $proposal->id]) ?: null;
    }

    /**
     * Fait avancer une proposition en attente : demandes envoyées, accord de tous ou passage à
     * l'arbitrage.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $proposal Proposition.
     * @param bool $first Vrai juste après la proposition : les demandes partent.
     */
    private static function advance(\context_module $context, \stdClass $campaign, \stdClass $proposal, bool $first): void {
        global $DB;

        $asks = $DB->get_records('ose_reassign_ask', ['proposalid' => $proposal->id]);
        $refused = array_filter($asks, static fn($ask) => $ask->answer === 'no');
        $waiting = array_filter($asks, static fn($ask) => $ask->answer === '' && $ask->userid);
        $unreachable = array_filter($asks, static fn($ask) => $ask->answer === '' && !$ask->userid);
        if ($refused || (!$waiting && $unreachable)) {
            $DB->update_record('ose_reassign_proposal', (object) ['id' => $proposal->id,
                'state' => self::STATE_ARBITRATION, 'timemodified' => time()]);
            reassign_notifier::arbitration($context, $campaign, $proposal);
        } else if (!$waiting) {
            self::apply($campaign, $proposal);
            reassign_notifier::outcome($campaign, $proposal, true);
        } else {
            if ($first) {
                reassign_notifier::ask($campaign, $proposal, $waiting);
            }
        }
    }

    /**
     * Exécute une action sur une proposition sous son verrou, dans une transaction validée avant
     * que le verrou ne soit rendu. L'action relit la proposition : deux dernières réponses
     * envoyées en même temps ne l'appliquent pas deux fois.
     *
     * @param int $proposalid Proposition.
     * @param callable $action Action.
     */
    private static function locked(int $proposalid, callable $action): void {
        \mod_ose\local\atomic::locked('mod_ose_reassign', 'ose_reassign_' . $proposalid, $action);
    }

    /**
     * Applique une proposition acceptée : elle remplace les décisions plus anciennes sur les
     * mêmes lignes, puis les lignes des dépôts en vigueur sont réécrites.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $proposal Proposition.
     */
    private static function apply(\stdClass $campaign, \stdClass $proposal): void {
        global $DB;

        $DB->update_record('ose_reassign_proposal', (object) ['id' => $proposal->id, 'state' => self::STATE_ACCEPTED,
            'timemodified' => time()]);
        $sourcedefs = [];
        foreach ($DB->get_records('ose_line_reassign', ['proposalid' => $proposal->id]) as $record) {
            $DB->delete_records_select(
                'ose_line_reassign',
                'sourcedefid = :sourcedefid AND linekey = :linekey AND id <> :id AND proposalid IN (
                    SELECT p.id FROM {ose_reassign_proposal} p WHERE p.state = :accepted)',
                ['sourcedefid' => $record->sourcedefid, 'linekey' => $record->linekey, 'id' => $record->id,
                    'accepted' => self::STATE_ACCEPTED]
            );
            $sourcedefs[$record->sourcedefid] = true;
        }
        journal::add($campaign->oseid, $campaign->id, 'lines_reassigned', 'agent', (int) $proposal->toagentid, [
            'proposalid' => (int) $proposal->id,
            'keepboth' => (int) $proposal->keepboth,
            'reason' => (string) $proposal->reason,
        ]);
        foreach (array_keys($sourcedefs) as $sourcedefid) {
            $current = batch_manager::current((int) $sourcedefid);
            if ($current) {
                batch_manager::relines((int) $current->id);
            }
        }
    }

    /**
     * Réponse d'un collègue consulté.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $proposalid Proposition.
     * @param bool $agree Vrai pour confirmer.
     * @param string $comment Commentaire, obligatoire pour un refus.
     */
    public static function answer(
        \context_module $context,
        \stdClass $campaign,
        int $proposalid,
        bool $agree,
        string $comment
    ): void {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        self::locked($proposalid, function () use ($context, $campaign, $proposalid, $agree, $comment, $DB, $USER): void {
            $proposal = self::get_proposal($campaign, $proposalid);
            $ask = $DB->get_record(
                'ose_reassign_ask',
                ['proposalid' => $proposal->id, 'userid' => $USER->id, 'answer' => ''],
                '*',
                IGNORE_MULTIPLE
            );
            if (!$ask || $proposal->state !== self::STATE_PENDING) {
                throw new \moodle_exception('error:reassignnotpending', 'mod_ose');
            }
            $comment = trim($comment);
            if (!$agree && $comment === '') {
                throw new \moodle_exception('error:reasonrequired', 'mod_ose');
            }
            $DB->update_record('ose_reassign_ask', (object) ['id' => $ask->id, 'answer' => $agree ? 'yes' : 'no',
                'comment' => $comment, 'timeanswered' => time()]);
            journal::add(
                $campaign->oseid,
                $campaign->id,
                $agree ? 'reassign_confirmed' : 'reassign_contested',
                'agent',
                (int) $ask->agentid,
                ['proposalid' => (int) $proposal->id, 'comment' => $comment]
            );
            self::advance($context, $campaign, $proposal, false);
        });
    }

    /**
     * Arbitrage du gestionnaire des sources, sur une proposition en attente ou contestée.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $proposalid Proposition.
     * @param bool $accept Vrai pour appliquer.
     * @param string $comment Commentaire, transmis aux personnes concernées.
     */
    public static function arbitrate(
        \context_module $context,
        \stdClass $campaign,
        int $proposalid,
        bool $accept,
        string $comment
    ): void {
        global $DB, $USER;

        require_capability('mod/ose:managesources', $context);
        campaign_manager::require_not_closed($campaign);
        self::locked($proposalid, function () use ($campaign, $proposalid, $accept, $comment, $DB, $USER): void {
            $proposal = self::get_proposal($campaign, $proposalid);
            if (!in_array($proposal->state, [self::STATE_PENDING, self::STATE_ARBITRATION], true)) {
                throw new \moodle_exception('error:reassignnotpending', 'mod_ose');
            }
            $DB->update_record('ose_reassign_proposal', (object) ['id' => $proposal->id, 'arbiterid' => $USER->id,
                'arbitercomment' => trim($comment), 'state' => $accept ? $proposal->state : self::STATE_REFUSED,
                'timemodified' => time()]);
            journal::add($campaign->oseid, $campaign->id, 'reassign_arbitrated', 'agent', (int) $proposal->toagentid, [
                'proposalid' => (int) $proposal->id,
                'accepted' => (int) $accept,
                'comment' => trim($comment),
            ]);
            if ($accept) {
                self::apply($campaign, $proposal);
            }
            reassign_notifier::outcome($campaign, self::get_proposal($campaign, $proposalid), $accept);
        });
    }

    /**
     * Retrait d'une proposition par son auteur, tant qu'elle n'est pas tranchée.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $proposalid Proposition.
     */
    public static function cancel(\context_module $context, \stdClass $campaign, int $proposalid): void {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        self::locked($proposalid, function () use ($context, $campaign, $proposalid, $DB, $USER): void {
            $proposal = self::get_proposal($campaign, $proposalid);
            if ((int) $proposal->proposerid !== (int) $USER->id && !has_capability('mod/ose:managesources', $context)) {
                throw new \required_capability_exception($context, 'mod/ose:managesources', 'nopermissions', '');
            }
            if (!in_array($proposal->state, [self::STATE_PENDING, self::STATE_ARBITRATION], true)) {
                throw new \moodle_exception('error:reassignnotpending', 'mod_ose');
            }
            $DB->update_record('ose_reassign_proposal', (object) ['id' => $proposal->id, 'state' => self::STATE_CANCELLED,
                'timemodified' => time()]);
            journal::add($campaign->oseid, $campaign->id, 'reassign_cancelled', 'agent', (int) $proposal->toagentid, [
                'proposalid' => (int) $proposal->id,
            ]);
        });
    }

    /**
     * Proposition de la campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $proposalid Proposition.
     * @return \stdClass
     */
    public static function get_proposal(\stdClass $campaign, int $proposalid): \stdClass {
        global $DB;

        return $DB->get_record('ose_reassign_proposal', ['id' => $proposalid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
    }

    /**
     * Vrai si l'utilisateur peut lire une proposition : le gestionnaire des sources, son auteur et
     * les collègues consultés.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $proposal Proposition.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_view_proposal(\context_module $context, \stdClass $proposal, int $userid): bool {
        global $DB;

        return has_capability('mod/ose:managesources', $context, $userid) || (int) $proposal->proposerid === $userid
            || $DB->record_exists('ose_reassign_ask', ['proposalid' => $proposal->id, 'userid' => $userid]);
    }

    /**
     * Propositions visibles : toutes pour le gestionnaire des sources ; pour les autres, les leurs
     * et celles sur lesquelles on les consulte.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return \stdClass[] Avec linecount, myanswer (null si pas consulté), toname.
     */
    public static function proposals(\context_module $context, \stdClass $campaign, int $userid): array {
        global $DB;

        $where = 'p.campaignid = :campaignid';
        $params = ['campaignid' => $campaign->id, 'me' => $userid];
        if (!has_capability('mod/ose:managesources', $context, $userid)) {
            $where .= ' AND (p.proposerid = :me2 OR a.id IS NOT NULL)';
            $params['me2'] = $userid;
        }
        return $DB->get_records_sql(
            "SELECT p.*, a.answer AS myanswer,
                    (SELECT COUNT(1) FROM {ose_line_reassign} r WHERE r.proposalid = p.id) AS linecount,
                    ta.lastname AS tolastname, ta.firstname AS tofirstname
               FROM {ose_reassign_proposal} p
          LEFT JOIN {ose_reassign_ask} a ON a.proposalid = p.id AND a.userid = :me
          LEFT JOIN {ose_agent} ta ON ta.id = p.toagentid
              WHERE $where
           ORDER BY CASE WHEN p.state IN ('pending', 'arbitration') THEN 0 ELSE 1 END, p.timemodified DESC, p.id DESC",
            $params
        );
    }

    /**
     * Nombre de demandes de confirmation qui attendent l'utilisateur.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return int
     */
    public static function waiting_count(\stdClass $campaign, int $userid): int {
        global $DB;

        return $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {ose_reassign_ask} a
               JOIN {ose_reassign_proposal} p ON p.id = a.proposalid
              WHERE p.campaignid = :campaignid AND p.state = :pending AND a.userid = :userid AND a.answer = ''",
            ['campaignid' => $campaign->id, 'pending' => self::STATE_PENDING, 'userid' => $userid]
        );
    }

    /**
     * Nombre de propositions à arbitrer.
     *
     * @param \stdClass $campaign Campagne.
     * @return int
     */
    public static function arbitration_count(\stdClass $campaign): int {
        global $DB;

        return $DB->count_records('ose_reassign_proposal', ['campaignid' => $campaign->id, 'state' => self::STATE_ARBITRATION]);
    }

    /**
     * Décisions appliquées : toutes pour le gestionnaire des sources, les siennes pour les autres.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Utilisateur.
     * @return \stdClass[] Avec sourcetitle, fromname et toname.
     */
    public static function decisions(\context_module $context, \stdClass $campaign, int $userid): array {
        global $DB;

        $where = 'r.campaignid = :campaignid AND p.state = :accepted';
        $params = ['campaignid' => $campaign->id, 'accepted' => self::STATE_ACCEPTED];
        if (!has_capability('mod/ose:managesources', $context, $userid)) {
            $where .= ' AND r.usermodified = :userid';
            $params['userid'] = $userid;
        }
        return $DB->get_records_sql(
            "SELECT r.*, s.title AS sourcetitle,
                    fa.lastname AS fromlastname, fa.firstname AS fromfirstname,
                    ta.lastname AS tolastname, ta.firstname AS tofirstname
               FROM {ose_line_reassign} r
               JOIN {ose_reassign_proposal} p ON p.id = r.proposalid
               JOIN {ose_source_def} s ON s.id = r.sourcedefid
          LEFT JOIN {ose_agent} fa ON fa.id = r.fromagentid
          LEFT JOIN {ose_agent} ta ON ta.id = r.toagentid
              WHERE $where
           ORDER BY r.timecreated DESC, r.id DESC",
            $params
        );
    }

    /**
     * Annule une décision appliquée : la ligne revient à ce que dit la source.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $reassignid Décision.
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
