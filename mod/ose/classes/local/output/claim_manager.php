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

use mod_ose\local\campaign_manager;
use mod_ose\local\journal;
use mod_ose\local\notification\mailer;
use mod_ose\local\prefill\settings;
use mod_ose\local\verification\verification_manager;

/**
 * Appels des agents sur leur OSE individuel (le fichier définitif) : formulaire de l'agent, fil
 * de réponses, décision du gestionnaire. Un appel accepté rouvre la vérification de l'agent, avec
 * l'appel pour motif (réouverture tracée) ; la nouvelle mise à disposition ouvre un nouveau délai.
 *
 * Délai d'appel : variable « delai_appel_jours » (à défaut « delai_reclamation_mois »), compté
 * depuis la mise à disposition. Le délai échu, sans appel en cours ni appel accepté en attente de
 * nouvelle mise à disposition, l'OSE est définitif : plus d'appel, plus de réouverture de la
 * vérification ni de la déclaration, plus de nouvelle mise à disposition. Aucun retour possible.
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

    /** Situation d'un agent : OSE pas encore mis à disposition. */
    const STATUS_UNPUBLISHED = 'unpublished';
    /** Délai d'appel en cours. */
    const STATUS_WINDOW = 'window';
    /** Appel déposé, en attente de décision. */
    const STATUS_APPEAL = 'appeal';
    /** Appel accepté : vérification rouverte, nouvelle mise à disposition attendue. */
    const STATUS_REOPENED = 'reopened';
    /** Délai échu : OSE définitif, aucun retour possible. */
    const STATUS_FINAL = 'final';

    /** Classes de badge des situations. */
    const STATUS_BADGES = [self::STATUS_UNPUBLISHED => 'badge-light', self::STATUS_WINDOW => 'badge-info',
        self::STATUS_APPEAL => 'badge-warning', self::STATUS_REOPENED => 'badge-primary',
        self::STATUS_FINAL => 'badge-dark'];

    /**
     * Fin du délai d'appel d'une mise à disposition faite à cet instant : « delai_appel_jours »
     * s'il est défini, sinon « delai_reclamation_mois » ; un délai nul rend l'OSE définitif dès
     * sa mise à disposition.
     *
     * @param settings $settings Paramétrage.
     * @param int $now Instant de la mise à disposition.
     * @return int
     */
    public static function due(settings $settings, int $now): int {
        $days = $settings->number('delai_appel_jours');
        if ($days !== null) {
            return $now + max(0, (int) $days) * DAYSECS;
        }
        // Repli conservé pour les paramétrages enregistrés avant la 0.16.0 (décembre 2026), qui
        // n'ont que « delai_reclamation_mois » ; le jeu livré n'a plus que « delai_appel_jours ».
        // Les campagnes 2025-2026 clôturées, le repli pourra être retiré.
        $months = (int) ($settings->number('delai_reclamation_mois') ?? 0);
        return $months > 0 ? strtotime('+' . $months . ' months', $now) : $now;
    }

    /**
     * Situation d'un agent au regard de l'appel.
     *
     * @param \stdClass $agent Agent.
     * @param int|null $now Instant.
     * @return string Une des constantes STATUS_*.
     */
    public static function status(\stdClass $agent, ?int $now = null): string {
        global $DB;

        $published = individual::published((int) $agent->campaignid, (int) $agent->id);
        if (!$published) {
            return self::STATUS_UNPUBLISHED;
        }
        $claims = $DB->get_records('ose_claim', ['campaignid' => $agent->campaignid, 'agentid' => $agent->id], 'id DESC');
        return self::status_of($published, $claims, $now ?? time());
    }

    /**
     * Situation à partir de la dernière mise à disposition et des appels de l'agent.
     *
     * @param \stdClass $published Dernière mise à disposition.
     * @param \stdClass[] $claims Appels de l'agent.
     * @param int $now Instant.
     * @return string
     */
    public static function status_of(\stdClass $published, array $claims, int $now): string {
        foreach ($claims as $claim) {
            if ($claim->state === self::STATE_OPEN) {
                return self::STATUS_APPEAL;
            }
            if ($claim->state === self::STATE_ACCEPTED && (int) $claim->individualid === (int) $published->id) {
                return self::STATUS_REOPENED;
            }
        }
        // Délai nul hérité des premières versions : pas de date limite, donc jamais définitif.
        if (!(int) $published->claimdue || $now <= (int) $published->claimdue) {
            return self::STATUS_WINDOW;
        }
        return self::STATUS_FINAL;
    }

    /**
     * L'OSE de l'agent est-il définitif ?
     *
     * @param \stdClass $agent Agent.
     * @param int|null $now Instant.
     * @return bool
     */
    public static function is_final(\stdClass $agent, ?int $now = null): bool {
        return self::status($agent, $now) === self::STATUS_FINAL;
    }

    /**
     * Refuse tout retour sur un OSE définitif.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     */
    public static function require_not_final(int $campaignid, int $agentid): void {
        global $DB;

        $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaignid]);
        if ($agent && self::is_final($agent)) {
            throw new \moodle_exception('error:individualfinal', 'mod_ose');
        }
    }

    /**
     * Situation de chaque agent dont l'OSE a été mis à disposition, avec sa dernière mise à
     * disposition et son dernier appel.
     *
     * @param int $campaignid Campagne.
     * @param int|null $now Instant.
     * @return \stdClass[] agentid => {agent, published, claim, status}
     */
    public static function deadlines(int $campaignid, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        $published = [];
        foreach ($DB->get_records('ose_individual', ['campaignid' => $campaignid], 'timepublished, id') as $record) {
            $published[(int) $record->agentid] = $record;
        }
        if (!$published) {
            return [];
        }
        $claims = [];
        foreach ($DB->get_records('ose_claim', ['campaignid' => $campaignid], 'id DESC') as $claim) {
            $claims[(int) $claim->agentid][] = $claim;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($published), SQL_PARAMS_NAMED);
        $agents = $DB->get_records_select('ose_agent', "id $insql", $params, 'lastname, firstname, id');
        $rows = [];
        foreach ($agents as $agent) {
            $own = $claims[(int) $agent->id] ?? [];
            $rows[(int) $agent->id] = (object) ['agent' => $agent, 'published' => $published[(int) $agent->id],
                'claim' => $own ? reset($own) : null,
                'status' => self::status_of($published[(int) $agent->id], $own, $now)];
        }
        return $rows;
    }

    /**
     * Ce qui empêche de clore la campagne : délais d'appel en cours, appels à décider, appels
     * acceptés en attente de nouvelle mise à disposition.
     *
     * @param int $campaignid Campagne.
     * @param int|null $now Instant.
     * @return int[] Situation => nombre d'agents.
     */
    public static function pending(int $campaignid, ?int $now = null): array {
        $counts = [];
        foreach (self::deadlines($campaignid, $now) as $row) {
            if (in_array($row->status, [self::STATUS_WINDOW, self::STATUS_APPEAL, self::STATUS_REOPENED], true)) {
                $counts[$row->status] = ($counts[$row->status] ?? 0) + 1;
            }
        }
        return $counts;
    }

    /**
     * Prolonge le délai d'appel d'un agent (gestionnaire), tant qu'il n'est pas échu : un délai
     * échu ne se rouvre pas.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param int $due Nouvelle fin du délai.
     * @param string $reason Motif.
     * @param int $userid Gestionnaire.
     */
    public static function extend(\stdClass $campaign, \stdClass $agent, int $due, string $reason, int $userid): void {
        global $DB;

        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $published = individual::published((int) $campaign->id, (int) $agent->id);
        $now = time();
        if (!$published || self::status($agent, $now) === self::STATUS_FINAL) {
            throw new \moodle_exception('error:individualfinal', 'mod_ose');
        }
        if ($due <= max($now, (int) $published->claimdue)) {
            throw new \moodle_exception('error:appealextend', 'mod_ose');
        }
        $DB->set_field('ose_individual', 'claimdue', $due, ['id' => $published->id]);
        journal::add((int) $campaign->oseid, (int) $campaign->id, 'appeal_extended', 'agent', (int) $agent->id, [
            'from' => (int) $published->claimdue, 'to' => $due, 'reason' => $reason], $userid);
    }

    /**
     * L'agent peut-il encore faire appel ? OSE mis à disposition, délai non échu, aucun appel
     * déjà déposé sur cette mise à disposition.
     *
     * @param \stdClass $agent Agent.
     * @param int|null $now Instant.
     * @return bool
     */
    public static function can_open(\stdClass $agent, ?int $now = null): bool {
        global $DB;

        // Un appel par mise à disposition : après un appel accepté, la nouvelle mise à
        // disposition ouvre un nouveau délai ; un appel rejeté ne se redépose pas.
        if (self::status($agent, $now) !== self::STATUS_WINDOW) {
            return false;
        }
        $published = individual::published((int) $agent->campaignid, (int) $agent->id);
        return !$DB->record_exists('ose_claim', ['campaignid' => $agent->campaignid, 'agentid' => $agent->id,
            'individualid' => $published->id]);
    }

    /**
     * Ouvre un appel : par l'agent, ou par le gestionnaire pour son compte (appel reçu par
     * courrier ou par courriel), dans le délai.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param string $message Texte de l'appel.
     * @param int $userid Auteur (l'agent, ou le gestionnaire).
     * @param bool $onbehalf Déposé par le gestionnaire pour le compte de l'agent.
     * @return \stdClass Appel.
     */
    public static function open(
        \stdClass $campaign,
        \stdClass $agent,
        string $message,
        int $userid,
        bool $onbehalf = false
    ): \stdClass {
        global $DB;

        if (trim($message) === '') {
            throw new \moodle_exception('error:claimempty', 'mod_ose');
        }
        if (!$onbehalf && !individual::is_own($agent, $userid)) {
            throw new \moodle_exception('error:claimclosed', 'mod_ose');
        }
        // Sous le verrou de l'agent, la possibilité d'ouvrir est relue : deux envois simultanés (double
        // clic, agent et gestionnaire) n'ouvrent pas deux appels.
        $claim = \mod_ose\local\declaration\declaration_manager::locked((int) $agent->id, function () use (
            $campaign,
            $agent,
            $message,
            $userid,
            $onbehalf,
            $DB
        ): \stdClass {
            if (!self::can_open($agent)) {
                throw new \moodle_exception('error:claimclosed', 'mod_ose');
            }
            $now = time();
            $published = individual::published((int) $campaign->id, (int) $agent->id);
            $claim = (object) ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'individualid' => $published->id,
                'state' => self::STATE_OPEN, 'userid' => $userid, 'filedby' => $onbehalf ? $userid : 0, 'decision' => null,
                'decidedby' => 0, 'timedecided' => 0, 'timecreated' => $now, 'timemodified' => $now];
            $transaction = $DB->start_delegated_transaction();
            $claim->id = $DB->insert_record('ose_claim', $claim);
            self::add_message($claim, $userid, $message);
            journal::add((int) $campaign->oseid, (int) $campaign->id, 'appeal_opened', 'agent', (int) $agent->id, [
                'claim' => (int) $claim->id, 'onbehalf' => $onbehalf], $userid);
            $transaction->allow_commit();
            return $claim;
        });
        verification_manager::trigger(\mod_ose\event\claim_opened::class, $campaign, (int) $agent->id, (int) $claim->id);
        return $claim;
    }

    /**
     * Peut-on écrire dans le fil d'un appel ? Seulement l'agent concerné et ceux qui instruisent
     * l'appel (validateur, gestionnaire des appels). Le responsable du département de l'agent, qui
     * peut lire l'OSE de son collègue, ne prend jamais la parole dans son appel.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $agent Agent de l'appel.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_write(\context_module $context, \stdClass $agent, int $userid): bool {
        return individual::is_own($agent, $userid)
            || has_any_capability(['mod/ose:verify', 'mod/ose:manageappeals'], $context, $userid);
    }

    /**
     * Ajoute une réponse au fil d'un appel ouvert. L'auteur est contrôlé ici, et non seulement
     * dans la page : seuls l'agent et ceux qui instruisent l'appel écrivent. Une réponse qui ne
     * vient pas de l'agent lui est annoncée par courriel.
     *
     * @param \stdClass $claim Appel.
     * @param int $userid Auteur.
     * @param string $message Texte.
     */
    public static function reply(\stdClass $claim, int $userid, string $message): void {
        global $DB;

        if (trim($message) === '') {
            throw new \moodle_exception('error:claimempty', 'mod_ose');
        }
        $campaign = $DB->get_record('ose_campaign', ['id' => $claim->campaignid], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['id' => $claim->agentid], '*', MUST_EXIST);
        $context = campaign_manager::context((int) $campaign->oseid);
        if (!self::can_write($context, $agent, $userid)) {
            throw new \required_capability_exception($context, 'mod/ose:manageappeals', 'nopermissions', '');
        }
        // L'état relu, non celui de l'affichage : un appel décidé entre-temps ne reçoit plus de réponse.
        if ($DB->get_field('ose_claim', 'state', ['id' => $claim->id], MUST_EXIST) !== self::STATE_OPEN) {
            throw new \moodle_exception('error:claimclosed', 'mod_ose');
        }
        $transaction = $DB->start_delegated_transaction();
        $messageid = self::add_message($claim, $userid, $message);
        $DB->set_field('ose_claim', 'timemodified', time(), ['id' => $claim->id]);
        if ($agent->userid && (int) $agent->userid !== $userid) {
            // Le message identifie l'envoi : une réponse, un courriel.
            mailer::queue($campaign, mailer::TYPE_CLAIMREPLY, 0, (int) $agent->userid, $messageid);
        }
        $transaction->allow_commit();
        mailer::send_queued((int) $campaign->id);
    }

    /**
     * Message du fil.
     *
     * @param \stdClass $claim Réclamation.
     * @param int $userid Auteur.
     * @param string $message Texte.
     * @return int Identifiant du message.
     */
    private static function add_message(\stdClass $claim, int $userid, string $message): int {
        global $DB;

        return (int) $DB->insert_record('ose_claim_message', (object) ['claimid' => $claim->id, 'userid' => $userid,
            'message' => trim($message), 'timecreated' => time()]);
    }

    /**
     * Décide d'un appel. Accepté, il rouvre la vérification de l'agent. Deux gestionnaires peuvent
     * décider du même appel au même moment : sous le verrou de l'appel et dans une seule
     * transaction, l'état est passé de « ouvert » à la décision par une mise à jour
     * conditionnelle ; le second reçoit un refus explicite, et l'agent n'est jamais rouvert deux
     * fois. L'agent est prévenu par courriel.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $claim Appel, tel qu'il était affiché.
     * @param bool $accept Accepter.
     * @param string $reason Réponse du gestionnaire (obligatoire).
     * @param int $userid Gestionnaire.
     */
    public static function decide(\stdClass $campaign, \stdClass $claim, bool $accept, string $reason, int $userid): void {
        global $DB;

        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $context = campaign_manager::context((int) $campaign->oseid);
        if (!has_capability('mod/ose:manageappeals', $context, $userid)) {
            throw new \required_capability_exception($context, 'mod/ose:manageappeals', 'nopermissions', '');
        }
        if ($claim->state !== self::STATE_OPEN) {
            throw new \moodle_exception('error:claimclosed', 'mod_ose');
        }
        $state = $accept ? self::STATE_ACCEPTED : self::STATE_REJECTED;
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_claim')->get_lock('ose_claim_' . $claim->id, 10);
        if (!$lock) {
            throw new \moodle_exception('error:locktimeout', 'mod_ose');
        }
        try {
            $now = time();
            $transaction = $DB->start_delegated_transaction();
            try {
                self::write_decision($campaign, $claim, $state, $reason, $userid, $now);
                $transaction->allow_commit();
            } catch (\Throwable $error) {
                $transaction->rollback($error);
            }
        } finally {
            $lock->release();
        }
        mailer::send_queued((int) $campaign->id);
        verification_manager::trigger(
            \mod_ose\event\claim_decided::class,
            $campaign,
            (int) $claim->agentid,
            (int) $claim->id,
            ['state' => $state]
        );
    }

    /**
     * Écritures d'une décision, dans la transaction de decide().
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $claim Appel.
     * @param string $state Nouvel état.
     * @param string $reason Réponse du gestionnaire.
     * @param int $userid Gestionnaire.
     * @param int $now Instant de la décision.
     */
    private static function write_decision(
        \stdClass $campaign,
        \stdClass $claim,
        string $state,
        string $reason,
        int $userid,
        int $now
    ): void {
        global $DB;

        // Un autre a décidé entre l'affichage et l'envoi : rien n'est écrit.
        if ($DB->get_field('ose_claim', 'state', ['id' => $claim->id], MUST_EXIST) !== self::STATE_OPEN) {
            throw new \moodle_exception('error:claimstatechanged', 'mod_ose');
        }
        $DB->execute(
            'UPDATE {ose_claim} SET state = :state, decision = :decision, decidedby = :decidedby,
                    timedecided = :timedecided, timemodified = :timemodified
              WHERE id = :id AND state = :open',
            ['state' => $state, 'decision' => $reason, 'decidedby' => $userid, 'timedecided' => $now,
                'timemodified' => $now, 'id' => $claim->id, 'open' => self::STATE_OPEN]
        );
        $after = $DB->get_record('ose_claim', ['id' => $claim->id], '*', MUST_EXIST);
        if ($after->state !== $state || (int) $after->decidedby !== $userid || (int) $after->timedecided !== $now) {
            throw new \moodle_exception('error:claimstatechanged', 'mod_ose');
        }
        if ($state === self::STATE_ACCEPTED) {
            verification_manager::reopen_agent(
                $campaign,
                (int) $claim->agentid,
                get_string('claimreopenreason', 'mod_ose', (object) ['id' => $claim->id, 'reason' => $reason]),
                $userid
            );
        }
        self::add_message($claim, $userid, $reason);
        journal::add((int) $campaign->oseid, (int) $campaign->id, 'appeal_decided', 'agent', (int) $claim->agentid, [
            'claim' => (int) $claim->id, 'state' => $state, 'reason' => $reason], $userid);
        $agentuserid = (int) $DB->get_field('ose_agent', 'userid', ['id' => $claim->agentid]);
        if ($agentuserid) {
            // L'appel identifie l'envoi : une décision, un courriel.
            mailer::queue($campaign, mailer::TYPE_CLAIMDECIDED, 0, $agentuserid, (int) $claim->id);
        }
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
