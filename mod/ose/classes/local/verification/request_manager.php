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

namespace mod_ose\local\verification;

use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\department_manager;
use mod_ose\local\journal;
use mod_ose\local\notification\mailer;

/**
 * Demandes de confirmation : une ligne « En attente de confirmation » est adressée à l'agent, à
 * un responsable de formation ou au responsable de département, qui répond dans Moodle. La
 * réponse revient au validateur ; elle ne vaut jamais décision.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request_manager {
    /** Délai minimal entre deux relances d'une demande, en secondes. */
    const REMINDER_DELAY = DAYSECS;

    /**
     * Vérifie une demande avant de l'enregistrer.
     *
     * @param array $data recipient, userid, question.
     */
    public static function check(array $data): void {
        if (!in_array((string) ($data['recipient'] ?? ''), vocabulary::RECIPIENTS, true) || empty($data['userid'])) {
            throw new \moodle_exception('error:verifrecipient', 'mod_ose');
        }
        if (trim((string) ($data['question'] ?? '')) === '') {
            throw new \moodle_exception('error:verifquestion', 'mod_ose');
        }
    }

    /**
     * Destinataires possibles d'une demande sur un agent : lui-même, les responsables de son
     * département, et tout participant du cours pour un responsable de formation.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return array Destinataire => [userid => nom].
     */
    public static function recipients(\stdClass $campaign, \stdClass $agent): array {
        global $DB;

        $name = static function (int $userid) use ($DB): ?string {
            $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
            return $user ? fullname($user) : null;
        };
        $result = array_fill_keys(vocabulary::RECIPIENTS, []);
        if ($agent->userid && ($n = $name((int) $agent->userid)) !== null) {
            $result[vocabulary::RECIPIENT_AGENT][(int) $agent->userid] = $n;
        }
        if ($agent->deptid) {
            foreach (department_manager::heads((int) $agent->deptid) as $userid) {
                if (($n = $name($userid)) !== null) {
                    $result[vocabulary::RECIPIENT_DEPARTMENT][$userid] = $n;
                }
            }
        }
        $context = campaign_manager::context((int) $campaign->oseid);
        foreach (get_enrolled_users($context, 'mod/ose:view', 0, 'u.*', 'u.lastname, u.firstname') as $user) {
            $result[vocabulary::RECIPIENT_TRAINING][(int) $user->id] = fullname($user);
        }
        return $result;
    }

    /**
     * Ouvre une demande pour une décision « En attente de confirmation ».
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $row Ligne en vérification.
     * @param \stdClass $decision Décision.
     * @param array $data recipient, userid, question.
     * @param int $askedby Validateur.
     * @return \stdClass La demande.
     */
    public static function open(\stdClass $campaign, \stdClass $row, \stdClass $decision, array $data, int $askedby): \stdClass {
        global $DB;

        self::close_for((int) $row->id);
        $request = (object) [
            'campaignid' => $campaign->id,
            'agentid' => $row->agentid,
            'verifid' => $row->id,
            'decisionid' => $decision->id,
            'recipient' => (string) $data['recipient'],
            'userid' => (int) $data['userid'],
            'question' => trim((string) $data['question']),
            'answer' => '',
            'comment' => '',
            'state' => vocabulary::REQUEST_OPEN,
            'askedby' => $askedby,
            'timecreated' => time(),
            'timeanswered' => 0,
            'timereminded' => 0,
            'reminders' => 0,
        ];
        $request->id = $DB->insert_record('ose_confirm_request', $request);
        mailer::queue($campaign, mailer::TYPE_CONFIRMREQUEST, 0, (int) $request->userid, (int) $request->id);
        journal::add($campaign->oseid, $campaign->id, 'verif_request_sent', 'agent', $row->agentid, [
            'requestid' => (int) $request->id, 'recipient' => $request->recipient,
        ]);
        verification_manager::trigger('\mod_ose\event\confirm_requested', $campaign, (int) $row->agentid, (int) $request->id, [
            'recipient' => $request->recipient,
        ]);
        return $request;
    }

    /**
     * Clôt les demandes d'une ligne : le validateur a décidé.
     *
     * @param int $verifid Ligne en vérification.
     */
    public static function close_for(int $verifid): void {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal([vocabulary::REQUEST_OPEN, vocabulary::REQUEST_ANSWERED], SQL_PARAMS_NAMED);
        $DB->set_field_select(
            'ose_confirm_request',
            'state',
            vocabulary::REQUEST_CLOSED,
            "verifid = :verifid AND state $insql",
            $params + ['verifid' => $verifid]
        );
    }

    /**
     * Réponse du destinataire.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $requestid Demande.
     * @param string $answer Réponse.
     * @param string $comment Commentaire (obligatoire sauf pour « Confirmé »).
     * @param int $userid Auteur de la réponse.
     * @return \stdClass La demande.
     */
    public static function answer(\stdClass $campaign, int $requestid, string $answer, string $comment, int $userid): \stdClass {
        global $DB;

        verification_manager::require_writable($campaign);
        if (!in_array($answer, vocabulary::ANSWERS, true)) {
            throw new \moodle_exception('error:verifanswer', 'mod_ose');
        }
        if ($answer !== vocabulary::ANSWER_CONFIRMED && trim($comment) === '') {
            throw new \moodle_exception('error:verifcomment', 'mod_ose');
        }
        $request = $DB->get_record('ose_confirm_request', ['id' => $requestid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        if ((int) $request->userid !== $userid) {
            throw new \required_capability_exception(
                campaign_manager::context((int) $campaign->oseid),
                'mod/ose:view',
                'nopermissions',
                ''
            );
        }
        // La réponse et la décision du validateur (qui clôt la demande) portent sur la même
        // ligne : même verrou que les décisions, puis mise à jour conditionnelle sur l'état
        // attendu. Une demande close entre l'affichage et l'envoi est refusée explicitement.
        $request = declaration_manager::locked((int) $request->agentid, function () use (
            $campaign,
            $request,
            $answer,
            $comment,
            $DB
        ): \stdClass {
            $state = $DB->get_field('ose_confirm_request', 'state', ['id' => $request->id], MUST_EXIST);
            if ($state !== vocabulary::REQUEST_OPEN) {
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            }
            $transaction = $DB->start_delegated_transaction();
            $now = time();
            $DB->execute(
                'UPDATE {ose_confirm_request}
                    SET answer = :answer, comment = :comment, state = :answered, timeanswered = :now
                  WHERE id = :id AND state = :open',
                ['answer' => $answer, 'comment' => trim($comment), 'answered' => vocabulary::REQUEST_ANSWERED, 'now' => $now,
                    'id' => $request->id, 'open' => vocabulary::REQUEST_OPEN]
            );
            $current = $DB->get_record('ose_confirm_request', ['id' => $request->id], '*', MUST_EXIST);
            journal::add($campaign->oseid, $campaign->id, 'verif_request_answered', 'agent', $current->agentid, [
                'requestid' => (int) $current->id, 'answer' => $answer,
            ]);
            $transaction->allow_commit();
            return $current;
        });
        verification_manager::trigger('\mod_ose\event\confirm_answered', $campaign, (int) $request->agentid, (int) $request->id, [
            'answer' => $answer,
        ]);
        return $request;
    }

    /**
     * Relance une demande sans réponse, au plus une fois par 24 heures.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $requestid Demande.
     * @param int|null $now Instant.
     */
    public static function remind(\stdClass $campaign, int $requestid, ?int $now = null): void {
        global $DB;

        verification_manager::require_writable($campaign);
        $now = $now ?? time();
        $request = $DB->get_record('ose_confirm_request', ['id' => $requestid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        if ($request->state !== vocabulary::REQUEST_OPEN) {
            throw new \moodle_exception('error:statechanged', 'mod_ose');
        }
        if ($request->timereminded && $now - (int) $request->timereminded < self::REMINDER_DELAY) {
            throw new \moodle_exception('error:verifreminded', 'mod_ose');
        }
        $number = (int) $request->reminders + 1;
        // Le numéro de la relance tient la place de la source : chaque relance est un envoi distinct.
        mailer::queue($campaign, mailer::TYPE_CONFIRMREMINDER, $number, (int) $request->userid, (int) $request->id);
        $DB->update_record('ose_confirm_request', (object) ['id' => $request->id, 'timereminded' => $now,
            'reminders' => $number]);
    }

    /**
     * Relance toutes les demandes ouvertes d'une campagne qui peuvent l'être : celles relancées
     * depuis moins de 24 heures sont laissées de côté.
     *
     * @param \stdClass $campaign Campagne.
     * @param int|null $now Instant.
     * @return int[] ['reminded' => nombre relancé, 'skipped' => nombre laissé de côté]
     */
    public static function remind_all(\stdClass $campaign, ?int $now = null): array {
        global $DB;

        verification_manager::require_writable($campaign);
        $now = $now ?? time();
        $result = ['reminded' => 0, 'skipped' => 0];
        $ids = $DB->get_fieldset_select(
            'ose_confirm_request',
            'id',
            'campaignid = :campaignid AND state = :open',
            ['campaignid' => $campaign->id, 'open' => vocabulary::REQUEST_OPEN]
        );
        foreach ($ids as $id) {
            try {
                self::remind($campaign, (int) $id, $now);
                $result['reminded']++;
            } catch (\moodle_exception $e) {
                // Relancée trop récemment, ou close entre-temps : rien à envoyer.
                $result['skipped']++;
            }
        }
        return $result;
    }

    /**
     * Demandes ouvertes qu'une relance générale toucherait.
     *
     * @param int $campaignid Campagne.
     * @param int|null $now Instant.
     * @return int
     */
    public static function remindable(int $campaignid, ?int $now = null): int {
        global $DB;

        $now = $now ?? time();
        return $DB->count_records_select(
            'ose_confirm_request',
            'campaignid = :campaignid AND state = :open AND (timereminded = 0 OR timereminded <= :limit)',
            ['campaignid' => $campaignid, 'open' => vocabulary::REQUEST_OPEN, 'limit' => $now - self::REMINDER_DELAY]
        );
    }

    /**
     * Demandes en attente de réponse d'un destinataire.
     *
     * @param int $campaignid Campagne.
     * @param int $userid Destinataire.
     * @param string[] $states États retenus (par défaut, les demandes ouvertes).
     * @return \stdClass[]
     */
    public static function for_user(int $campaignid, int $userid, array $states = [vocabulary::REQUEST_OPEN]): array {
        global $DB;

        if (!$states) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED, 'st');

        return $DB->get_records_select(
            'ose_confirm_request',
            "campaignid = :campaignid AND userid = :userid AND state $insql",
            $params + ['campaignid' => $campaignid, 'userid' => $userid],
            'timecreated, id'
        );
    }

    /** Colonnes triables de la liste des demandes. */
    const SORTS = ['recipient' => 'u.lastname, u.firstname, r.timecreated, r.id',
        'agent' => 'a.lastname, a.firstname, r.timecreated, r.id', 'ref' => 'v.ref, r.id', 'asked' => 'r.timecreated, r.id'];

    /**
     * Demandes d'une campagne, avec agent, ligne et destinataire.
     *
     * @param int $campaignid Campagne.
     * @param string[] $states États retenus.
     * @param array $filters search (agent, destinataire ou identifiant), deptid.
     * @param string $sort Colonne de tri (SORTS).
     * @param string $dir Sens.
     * @param int $page Page.
     * @param int $perpage Lignes par page (0 : toutes).
     * @return \stdClass[]
     */
    public static function list(
        int $campaignid,
        array $states,
        array $filters = [],
        string $sort = 'recipient',
        string $dir = 'ASC',
        int $page = 0,
        int $perpage = 0
    ): array {
        global $DB;

        [$where, $params] = self::list_where($campaignid, $states, $filters);
        $order = self::SORTS[$sort] ?? self::SORTS['recipient'];
        if ($dir === 'DESC') {
            $order = implode(', ', array_map(static function (string $column): string {
                return trim($column) . ' DESC';
            }, explode(',', $order)));
        }
        $sql = "SELECT r.*, a.lastname AS agentlastname, a.firstname AS agentfirstname, v.ref, v.rubric,
                       u.lastname AS userlastname, u.firstname AS userfirstname
                  FROM {ose_confirm_request} r
                  JOIN {ose_agent} a ON a.id = r.agentid
                  JOIN {ose_verif_line} v ON v.id = r.verifid
             LEFT JOIN {user} u ON u.id = r.userid
                 WHERE $where
              ORDER BY $order";
        return $DB->get_records_sql($sql, $params, $perpage ? $page * $perpage : 0, $perpage);
    }

    /**
     * Nombre de demandes de la liste filtrée.
     *
     * @param int $campaignid Campagne.
     * @param string[] $states États retenus.
     * @param array $filters Filtres (voir list()).
     * @return int
     */
    public static function count(int $campaignid, array $states, array $filters = []): int {
        global $DB;

        [$where, $params] = self::list_where($campaignid, $states, $filters);
        return $DB->count_records_sql("SELECT COUNT(1)
                                         FROM {ose_confirm_request} r
                                         JOIN {ose_agent} a ON a.id = r.agentid
                                         JOIN {ose_verif_line} v ON v.id = r.verifid
                                    LEFT JOIN {user} u ON u.id = r.userid
                                        WHERE $where", $params);
    }

    /**
     * Conditions de la liste des demandes.
     *
     * @param int $campaignid Campagne.
     * @param string[] $states États retenus.
     * @param array $filters Filtres.
     * @return array [SQL, paramètres]
     */
    private static function list_where(int $campaignid, array $states, array $filters): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED);
        $params['campaignid'] = $campaignid;
        $where = ["r.campaignid = :campaignid AND r.state $insql"];
        if (($filters['search'] ?? '') !== '') {
            $like = '%' . $DB->sql_like_escape((string) $filters['search']) . '%';
            $conditions = [];
            foreach (['a.lastname', 'a.firstname', 'u.lastname', 'u.firstname', 'v.ref'] as $index => $column) {
                $conditions[] = $DB->sql_like($column, ':s' . $index, false, false);
                $params['s' . $index] = $like;
            }
            $where[] = '(' . implode(' OR ', $conditions) . ')';
        }
        if (!empty($filters['deptid'])) {
            $where[] = 'a.deptid = :deptid';
            $params['deptid'] = (int) $filters['deptid'];
        }
        return [implode(' AND ', $where), $params];
    }
}
