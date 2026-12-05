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

use mod_ose\local\verification\verification_manager;

/**
 * Réclamations des agents sur leur OSE individuel : formulaire de l'agent, fil de réponses,
 * décision du validateur. Une réclamation acceptée rouvre la vérification de l'agent, avec la
 * réclamation pour motif (réouverture tracée).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claim_manager {
    /** Ouverte. */
    const STATE_OPEN = 'open';

    /** Acceptée : la vérification de l'agent est rouverte. */
    const STATE_ACCEPTED = 'accepted';

    /** Rejetée. */
    const STATE_REJECTED = 'rejected';

    /** États. */
    const STATES = [self::STATE_OPEN, self::STATE_ACCEPTED, self::STATE_REJECTED];

    /** Classes de badge des états. */
    const BADGES = [self::STATE_OPEN => 'badge-warning', self::STATE_ACCEPTED => 'badge-success',
        self::STATE_REJECTED => 'badge-secondary'];

    /**
     * L'agent peut-il encore réclamer ? OSE mis à disposition, délai non échu, aucune
     * réclamation ouverte.
     *
     * @param \stdClass $agent Agent.
     * @param int|null $now Instant.
     * @return bool
     */
    public static function can_open(\stdClass $agent, ?int $now = null): bool {
        global $DB;

        $published = individual::published((int) $agent->campaignid, (int) $agent->id);
        if (!$published) {
            return false;
        }
        if ($published->claimdue && ($now ?? time()) > (int) $published->claimdue) {
            return false;
        }
        return !$DB->record_exists('ose_claim', ['campaignid' => $agent->campaignid, 'agentid' => $agent->id,
            'state' => self::STATE_OPEN]);
    }

    /**
     * Ouvre une réclamation.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param string $message Texte de la réclamation.
     * @param int $userid Auteur (l'agent).
     * @return \stdClass Réclamation.
     */
    public static function open(\stdClass $campaign, \stdClass $agent, string $message, int $userid): \stdClass {
        global $DB;

        if (trim($message) === '') {
            throw new \moodle_exception('error:claimempty', 'mod_ose');
        }
        if (!individual::is_own($agent, $userid) || !self::can_open($agent)) {
            throw new \moodle_exception('error:claimclosed', 'mod_ose');
        }
        $now = time();
        $published = individual::published((int) $campaign->id, (int) $agent->id);
        $claim = (object) ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'individualid' => $published->id,
            'state' => self::STATE_OPEN, 'userid' => $userid, 'decision' => null, 'decidedby' => 0, 'timedecided' => 0,
            'timecreated' => $now, 'timemodified' => $now];
        $transaction = $DB->start_delegated_transaction();
        $claim->id = $DB->insert_record('ose_claim', $claim);
        self::add_message($claim, $userid, $message);
        $transaction->allow_commit();
        verification_manager::trigger(\mod_ose\event\claim_opened::class, $campaign, (int) $agent->id, (int) $claim->id);
        return $claim;
    }

    /**
     * Ajoute une réponse au fil d'une réclamation ouverte.
     *
     * @param \stdClass $claim Réclamation.
     * @param int $userid Auteur.
     * @param string $message Texte.
     */
    public static function reply(\stdClass $claim, int $userid, string $message): void {
        global $DB;

        if (trim($message) === '') {
            throw new \moodle_exception('error:claimempty', 'mod_ose');
        }
        if ($claim->state !== self::STATE_OPEN) {
            throw new \moodle_exception('error:claimclosed', 'mod_ose');
        }
        self::add_message($claim, $userid, $message);
        $DB->set_field('ose_claim', 'timemodified', time(), ['id' => $claim->id]);
    }

    /**
     * Message du fil.
     *
     * @param \stdClass $claim Réclamation.
     * @param int $userid Auteur.
     * @param string $message Texte.
     */
    private static function add_message(\stdClass $claim, int $userid, string $message): void {
        global $DB;

        $DB->insert_record('ose_claim_message', (object) ['claimid' => $claim->id, 'userid' => $userid,
            'message' => trim($message), 'timecreated' => time()]);
    }

    /**
     * Décide d'une réclamation. Acceptée, elle rouvre la vérification de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $claim Réclamation.
     * @param bool $accept Accepter.
     * @param string $reason Réponse du validateur (obligatoire).
     * @param int $userid Validateur.
     */
    public static function decide(\stdClass $campaign, \stdClass $claim, bool $accept, string $reason, int $userid): void {
        global $DB;

        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        if ($claim->state !== self::STATE_OPEN) {
            throw new \moodle_exception('error:claimclosed', 'mod_ose');
        }
        $state = $accept ? self::STATE_ACCEPTED : self::STATE_REJECTED;
        if ($accept) {
            verification_manager::reopen_agent(
                $campaign,
                (int) $claim->agentid,
                get_string('claimreopenreason', 'mod_ose', (object) ['id' => $claim->id, 'reason' => $reason]),
                $userid
            );
        }
        $now = time();
        $DB->update_record('ose_claim', (object) ['id' => $claim->id, 'state' => $state, 'decision' => $reason,
            'decidedby' => $userid, 'timedecided' => $now, 'timemodified' => $now]);
        self::add_message($claim, $userid, $reason);
        verification_manager::trigger(
            \mod_ose\event\claim_decided::class,
            $campaign,
            (int) $claim->agentid,
            (int) $claim->id,
            ['state' => $state]
        );
    }

    /**
     * Fil d'une réclamation.
     *
     * @param int $claimid Réclamation.
     * @return \stdClass[]
     */
    public static function messages(int $claimid): array {
        global $DB;

        return $DB->get_records('ose_claim_message', ['claimid' => $claimid], 'timecreated, id');
    }

    /**
     * Réclamations d'une campagne, avec le nom de l'agent.
     *
     * @param int $campaignid Campagne.
     * @param string $state État, vide pour tous.
     * @param int $agentid Agent, 0 pour tous.
     * @return \stdClass[]
     */
    public static function list(int $campaignid, string $state = '', int $agentid = 0): array {
        global $DB;

        $params = ['campaignid' => $campaignid];
        $where = 'c.campaignid = :campaignid';
        if ($state !== '') {
            $where .= ' AND c.state = :state';
            $params['state'] = $state;
        }
        if ($agentid) {
            $where .= ' AND c.agentid = :agentid';
            $params['agentid'] = $agentid;
        }
        $sql = "SELECT c.*, a.lastname, a.firstname, a.deptid
                  FROM {ose_claim} c
                  JOIN {ose_agent} a ON a.id = c.agentid
                 WHERE $where
              ORDER BY c.state DESC, c.timecreated DESC";
        return $DB->get_records_sql($sql, $params);
    }
}
