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

use mod_ose\event\declaration_recalled;
use mod_ose\event\declaration_submitted;
use mod_ose\local\campaign_manager;
use mod_ose\local\journal;
use mod_ose\local\notification\mailer;

/**
 * Vie d'une déclaration : à compléter → soumise → en vérification → en attente de confirmation
 * → validée, plus « rouverte » et « non déposée » ; ce que l'agent peut y modifier à un instant
 * donné.
 *
 * Chaque changement d'état est une mise à jour conditionnelle sur l'état attendu, sous verrou :
 * une double soumission ne passe qu'une fois.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_manager {
    /** Aucune publication encore : rien à déclarer. */
    const STATE_UNPUBLISHED = 'unpublished';
    /** Publiée, à vérifier et compléter par l'agent. */
    const STATE_TOCOMPLETE = 'tocomplete';
    /** Soumise par l'agent. */
    const STATE_SUBMITTED = 'submitted';
    /** En cours de vérification par le gestionnaire. */
    const STATE_INREVIEW = 'inreview';
    /** Décisions du gestionnaire en attente de confirmation par l'agent. */
    const STATE_AWAITING = 'awaiting';
    /** Validée. */
    const STATE_VALIDATED = 'validated';
    /** Rouverte par le gestionnaire, avec une échéance propre. */
    const STATE_REOPENED = 'reopened';
    /** Non soumise à la fermeture du dépôt des déclarations. */
    const STATE_NOTSUBMITTED = 'notsubmitted';

    /** États dans l'ordre du circuit. */
    const STATES = [self::STATE_UNPUBLISHED, self::STATE_TOCOMPLETE, self::STATE_SUBMITTED, self::STATE_INREVIEW,
        self::STATE_AWAITING, self::STATE_VALIDATED, self::STATE_REOPENED, self::STATE_NOTSUBMITTED];

    /** États où l'agent travaille sur sa déclaration. */
    const OPEN_STATES = [self::STATE_TOCOMPLETE, self::STATE_REOPENED];

    /** Non déposée, traitée sur la base de l'initiale. */
    const TREATMENT_INITIAL = 'initial';

    /** Tout est modifiable. */
    const MODE_FULL = 'full';
    /** Seules les colonnes du prévisionnel sont modifiables. */
    const MODE_FORECAST = 'forecast';
    /** Lecture seule. */
    const MODE_READONLY = 'readonly';

    /**
     * Déclaration d'un agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return \stdClass|null Nul si elle n'est pas publiée.
     */
    public static function get(int $campaignid, int $agentid): ?\stdClass {
        global $DB;

        return $DB->get_record('ose_declaration', ['campaignid' => $campaignid, 'agentid' => $agentid]) ?: null;
    }

    /**
     * Crée la déclaration d'un agent à sa publication. Appelée dans la transaction de la publication.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param int $userid Auteur de la publication.
     * @param int $now Instant de la publication.
     * @return int Identifiant.
     */
    public static function create(int $campaignid, int $agentid, int $userid, int $now): int {
        global $DB;

        return $DB->insert_record('ose_declaration', (object) ['campaignid' => $campaignid, 'agentid' => $agentid,
            'state' => self::STATE_TOCOMPLETE, 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => $userid]);
    }

    /**
     * État d'une déclaration, « non publiée » s'il n'y en a pas.
     *
     * @param \stdClass|null $declaration Déclaration.
     * @return string
     */
    public static function state(?\stdClass $declaration): string {
        return $declaration ? (string) $declaration->state : self::STATE_UNPUBLISHED;
    }

    /**
     * Échéance qui s'applique : celle de la réouverture, sinon celle de la campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass|null $declaration Déclaration.
     * @return int 0 s'il n'y en a pas.
     */
    public static function due(\stdClass $campaign, ?\stdClass $declaration): int {
        if ($declaration && $declaration->state === self::STATE_REOPENED && $declaration->duedate) {
            return (int) $declaration->duedate;
        }
        return (int) $campaign->declarationsdue;
    }

    /**
     * L'échéance est-elle passée ? Une échéance est un jour : il reste ouvert jusqu'à son dernier instant.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass|null $declaration Déclaration.
     * @param int|null $now Instant courant.
     * @return bool
     */
    public static function past_due(\stdClass $campaign, ?\stdClass $declaration, ?int $now = null): bool {
        $due = self::due($campaign, $declaration);
        return $due > 0 && ($now ?? time()) >= self::end_of_day($due);
    }

    /**
     * Premier instant du jour qui suit une date.
     *
     * @param int $day Date.
     * @return int
     */
    private static function end_of_day(int $day): int {
        $date = usergetdate($day);
        return make_timestamp($date['year'], $date['mon'], $date['mday']) + DAYSECS;
    }

    /**
     * Ce que l'agent peut modifier dans sa déclaration en ce moment.
     *
     * Tout, tant que la déclaration est à compléter (ou rouverte) et l'échéance non passée ; les
     * seules colonnes du prévisionnel quand le réalisé est fermé et le prévisionnel encore ouvert ;
     * rien sinon.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass|null $declaration Déclaration.
     * @param int|null $now Instant courant.
     * @return string Un des MODE_*.
     */
    public static function mode(\stdClass $campaign, ?\stdClass $declaration, ?int $now = null): string {
        if (!$declaration || $campaign->state === campaign_manager::STATE_CLOTUREE) {
            return self::MODE_READONLY;
        }
        $open = !self::past_due($campaign, $declaration, $now);
        if ($declaration->state === self::STATE_TOCOMPLETE && $campaign->state === campaign_manager::STATE_DECLARATION && $open) {
            return self::MODE_FULL;
        }
        if ($declaration->state === self::STATE_REOPENED && $open) {
            return self::MODE_FULL;
        }
        if (
            $campaign->forecaststate === campaign_manager::FORECAST_OUVERT
            && self::realised_closed($campaign, $declaration, $now)
        ) {
            return self::MODE_FORECAST;
        }
        return self::MODE_READONLY;
    }

    /**
     * Le réalisé est-il fermé pour cet agent : dépôt des déclarations terminé, ou échéance passée ?
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $declaration Déclaration.
     * @param int|null $now Instant courant.
     * @return bool
     */
    private static function realised_closed(\stdClass $campaign, \stdClass $declaration, ?int $now): bool {
        $position = array_search(campaign_manager::STATE_DECLARATION, campaign_manager::STATES);
        $after = array_slice(campaign_manager::STATES, $position + 1);
        if (in_array($campaign->state, $after, true)) {
            return true;
        }
        return $campaign->state === campaign_manager::STATE_DECLARATION && self::past_due($campaign, $declaration, $now);
    }

    /**
     * Soumet une déclaration. Refusée s'il reste des lignes à confirmer ou incomplètes, sans
     * attestation, ou si l'état a changé depuis l'affichage.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param bool $attested Attestation sur l'honneur cochée.
     * @param int $userid Auteur.
     * @return \stdClass La déclaration soumise.
     */
    public static function submit(\stdClass $campaign, \stdClass $agent, bool $attested, int $userid): \stdClass {
        global $DB;

        if (!$attested) {
            throw new \moodle_exception('error:attestationrequired', 'mod_ose');
        }
        return self::locked((int) $agent->id, function () use ($campaign, $agent, $userid, $DB): \stdClass {
            $declaration = self::get((int) $campaign->id, (int) $agent->id);
            if (!$declaration || self::mode($campaign, $declaration) !== self::MODE_FULL) {
                throw new \moodle_exception('error:declarationnotopen', 'mod_ose');
            }
            $counts = line_store::counts((int) $campaign->id, (int) $agent->id);
            if ($counts[line_rules::STATUS_TOCONFIRM] || $counts[line_rules::STATUS_INCOMPLETE]) {
                throw new \moodle_exception('error:declarationnotready', 'mod_ose', '', (object) [
                    'toconfirm' => $counts[line_rules::STATUS_TOCONFIRM],
                    'incomplete' => $counts[line_rules::STATUS_INCOMPLETE],
                ]);
            }
            $now = time();
            $declaration->state = self::STATE_SUBMITTED;
            $declaration->submitcount++;
            $declaration->timesubmitted = $now;
            $declaration->submittedby = $userid;
            $declaration->attestation = 1;
            $declaration->timemodified = $now;
            $declaration->usermodified = $userid;
            $transaction = $DB->start_delegated_transaction();
            $DB->update_record('ose_declaration', $declaration);
            journal::add(
                $campaign->oseid,
                $campaign->id,
                'declaration_submitted',
                'agent',
                $agent->id,
                ['count' => (int) $declaration->submitcount]
            );
            if ($agent->userid) {
                // L'instant de la soumission identifie l'accusé : une soumission, un accusé.
                mailer::queue($campaign, mailer::TYPE_SUBMITTED, 0, (int) $agent->userid, $now);
            }
            $transaction->allow_commit();
            self::trigger(declaration_submitted::class, $campaign, $agent, $declaration);
            mailer::send_pending((int) $campaign->id);
            if ($campaign->state === \mod_ose\local\campaign_manager::STATE_VERIFICATION) {
                // Déclaration rouverte puis soumise pendant la vérification : elle y revient.
                \mod_ose\local\verification\verification_manager::queue((int) $campaign->id, (int) $agent->id);
            }
            return $declaration;
        });
    }

    /**
     * Rappelle une déclaration soumise pour la modifier, tant que l'échéance n'est pas passée et
     * que le dépôt des déclarations est ouvert.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param int $userid Auteur.
     * @return \stdClass La déclaration.
     */
    public static function recall(\stdClass $campaign, \stdClass $agent, int $userid): \stdClass {
        global $DB;

        return self::locked((int) $agent->id, function () use ($campaign, $agent, $userid, $DB): \stdClass {
            $declaration = self::get((int) $campaign->id, (int) $agent->id);
            if (!self::can_recall($campaign, $declaration)) {
                throw new \moodle_exception('error:declarationnotrecallable', 'mod_ose');
            }
            $now = time();
            // Une déclaration rouverte redevient rouverte : son échéance propre tient toujours.
            $declaration->state = $declaration->duedate ? self::STATE_REOPENED : self::STATE_TOCOMPLETE;
            $declaration->timerecalled = $now;
            $declaration->timemodified = $now;
            $declaration->usermodified = $userid;
            $transaction = $DB->start_delegated_transaction();
            $DB->update_record('ose_declaration', $declaration);
            journal::add($campaign->oseid, $campaign->id, 'declaration_recalled', 'agent', $agent->id, []);
            $transaction->allow_commit();
            self::trigger(declaration_recalled::class, $campaign, $agent, $declaration);
            return $declaration;
        });
    }

    /**
     * L'agent peut-il rappeler sa déclaration ?
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass|null $declaration Déclaration.
     * @return bool
     */
    public static function can_recall(\stdClass $campaign, ?\stdClass $declaration): bool {
        if (!$declaration || $declaration->state !== self::STATE_SUBMITTED || self::past_due($campaign, $declaration)) {
            return false;
        }
        if ($declaration->duedate) {
            return $campaign->state === campaign_manager::STATE_VERIFICATION;
        }
        return $campaign->state === campaign_manager::STATE_DECLARATION;
    }

    /**
     * Rouvre la déclaration d'un agent, avec une échéance propre. Appelée par la réouverture
     * individuelle du gestionnaire.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Compte de l'agent.
     * @param int $deadline Échéance.
     * @param int $byuserid Gestionnaire.
     */
    public static function reopen(\stdClass $campaign, int $userid, int $deadline, int $byuserid): void {
        global $DB;

        $agent = \mod_ose\local\agent_manager::get_for_user((int) $campaign->id, $userid);
        $declaration = $agent ? self::get((int) $campaign->id, (int) $agent->id) : null;
        if (!$declaration) {
            return;
        }
        $declaration->state = self::STATE_REOPENED;
        $declaration->duedate = $deadline;
        $declaration->treatment = '';
        $declaration->timemodified = time();
        $declaration->usermodified = $byuserid;
        $DB->update_record('ose_declaration', $declaration);
        // L'agent l'apprend par courriel, avec le motif et sa nouvelle échéance ; l'instant de la
        // réouverture identifie l'envoi. Il part avec la file (tâche planifiée), après la transaction.
        mailer::queue($campaign, mailer::TYPE_REOPENED, 0, $userid, (int) $declaration->timemodified);
    }

    /**
     * Fermeture du dépôt des déclarations : celles qui n'ont pas été soumises sont « non déposées ».
     *
     * @param \stdClass $campaign Campagne.
     * @return int Nombre de déclarations marquées.
     */
    public static function close(\stdClass $campaign): int {
        global $DB;

        $params = ['campaignid' => $campaign->id, 'from' => self::STATE_TOCOMPLETE];
        $count = $DB->count_records('ose_declaration', ['campaignid' => $campaign->id, 'state' => self::STATE_TOCOMPLETE]);
        $DB->execute('UPDATE {ose_declaration} SET state = :to, timemodified = :now
                       WHERE campaignid = :campaignid AND state = :from', $params + ['to' => self::STATE_NOTSUBMITTED,
            'now' => time()]);
        return $count;
    }

    /**
     * Retour au dépôt des déclarations : les non déposées redeviennent à compléter.
     *
     * @param \stdClass $campaign Campagne.
     */
    public static function reopen_all(\stdClass $campaign): void {
        global $DB;

        $DB->execute('UPDATE {ose_declaration} SET state = :to, treatment = :none, timemodified = :now
                       WHERE campaignid = :campaignid AND state = :from', ['campaignid' => $campaign->id,
            'from' => self::STATE_NOTSUBMITTED, 'to' => self::STATE_TOCOMPLETE, 'none' => '', 'now' => time()]);
    }

    /**
     * Le gestionnaire traite une déclaration non déposée sur la base de l'initiale : elle passe
     * en vérification telle qu'elle est.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param int $userid Gestionnaire.
     */
    public static function treat_as_initial(\stdClass $campaign, \stdClass $agent, int $userid): void {
        global $DB;

        self::locked((int) $agent->id, function () use ($campaign, $agent, $userid, $DB): void {
            $declaration = self::get((int) $campaign->id, (int) $agent->id);
            if (!$declaration || $declaration->state !== self::STATE_NOTSUBMITTED) {
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            }
            $DB->update_record('ose_declaration', (object) ['id' => $declaration->id, 'state' => self::STATE_INREVIEW,
                'treatment' => self::TREATMENT_INITIAL, 'timemodified' => time(), 'usermodified' => $userid]);
            journal::add($campaign->oseid, $campaign->id, 'declaration_treated_initial', 'agent', $agent->id, []);
        });
        \mod_ose\local\verification\verification_manager::queue((int) $campaign->id, (int) $agent->id);
    }

    /**
     * Des déclarations ont-elles été soumises ?
     *
     * @param int $campaignid Campagne.
     * @return bool
     */
    public static function any_submitted(int $campaignid): bool {
        global $DB;

        return $DB->record_exists_select(
            'ose_declaration',
            'campaignid = :campaignid AND submitcount > 0',
            ['campaignid' => $campaignid]
        );
    }

    /** @var bool[] Agents dont ce processus tient déjà le verrou : un appel imbriqué le réutilise. */
    private static $held = [];

    /**
     * Exécute une action sous le verrou de la déclaration d'un agent.
     *
     * Le verrou est réentrant dans un même processus : la vérification, le calcul des résultats
     * et les décisions s'appellent les uns les autres, et toutes les fabriques de verrous de
     * Moodle ne le sont pas (un appel imbriqué attendrait alors son propre verrou).
     *
     * @param int $agentid Agent.
     * @param callable $action Action.
     * @return mixed Ce que rend l'action.
     */
    public static function locked(int $agentid, callable $action) {
        if (isset(self::$held[$agentid])) {
            return $action();
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_declaration')->get_lock('ose_declaration_' . $agentid, 10);
        if (!$lock) {
            throw new \moodle_exception('error:declarationlocked', 'mod_ose');
        }
        self::$held[$agentid] = true;
        try {
            return $action();
        } finally {
            unset(self::$held[$agentid]);
            $lock->release();
        }
    }

    /**
     * Exécute une action sous les verrous de plusieurs agents, pris dans l'ordre croissant des
     * identifiants : deux décisions en lot qui se recouvrent ne s'attendent pas l'une l'autre.
     * Les verrous ne sont rendus qu'après l'action, transaction comprise : un concurrent ne lit
     * jamais un état que la transaction n'a pas encore validé.
     *
     * @param int[] $agentids Agents.
     * @param callable $action Action.
     * @return mixed Ce que rend l'action.
     */
    public static function locked_many(array $agentids, callable $action) {
        $agentids = array_values(array_unique(array_map('intval', $agentids)));
        sort($agentids);
        if (!$agentids) {
            return $action();
        }
        $first = array_shift($agentids);
        return self::locked($first, function () use ($agentids, $action) {
            return self::locked_many($agentids, $action);
        });
    }

    /**
     * Le verrou de cet agent est-il tenu par ce processus ?
     *
     * @param int $agentid Agent.
     * @return bool
     */
    public static function is_locked(int $agentid): bool {
        return isset(self::$held[$agentid]);
    }

    /**
     * Déclenche un événement de déclaration.
     *
     * @param string $class Classe de l'événement.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param \stdClass $declaration Déclaration.
     * @param array $other Données en plus du libellé de la campagne.
     */
    public static function trigger(
        string $class,
        \stdClass $campaign,
        \stdClass $agent,
        \stdClass $declaration,
        array $other = []
    ): void {
        $params = [
            'objectid' => $declaration->id,
            'context' => campaign_manager::context((int) $campaign->oseid),
            'other' => ['label' => $campaign->label, 'agentid' => (int) $agent->id] + $other,
        ];
        if ($agent->userid) {
            $params['relateduserid'] = (int) $agent->userid;
        }
        $class::create($params)->trigger();
    }
}
