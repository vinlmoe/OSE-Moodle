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

namespace mod_ose\local;

use mod_ose\event\campaign_created;
use mod_ose\event\campaign_forecast_changed;
use mod_ose\event\campaign_state_changed;
use mod_ose\event\campaign_updated;
use mod_ose\event\declaration_reopened;

/**
 * Campagnes : création, machine à états du réalisé, machine à états du prévisionnel, réouverture
 * individuelle d'une déclaration.
 *
 * Les droits (mod/ose:managecampaign) sont vérifiés par les pages ; cette classe garantit les
 * règles : transitions permises, motif obligatoire pour un retour en arrière, une seule campagne
 * en cours par instance, et refus d'une transition demandée depuis un état qui n'est plus le
 * sien (deux gestionnaires ne font pas avancer deux fois la même campagne).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_manager {
    /** Réalisé : référentiels et barèmes en cours de réglage. */
    const STATE_PREPARATION = 'preparation';
    /** Réalisé : dépôts des sources ouverts, synchronisations actives. */
    const STATE_COLLECTE = 'collecte';
    /** Réalisé : collecte fermée, préremplissage généré et contrôlé. */
    const STATE_CONTROLE = 'controle';
    /** Réalisé : initiales publiées, les agents corrigent et soumettent. */
    const STATE_DECLARATION = 'declaration';
    /** Réalisé : déclarations fermées aux agents, le gestionnaire vérifie et décide. */
    const STATE_VERIFICATION = 'verification';
    /** Réalisé : toutes les déclarations validées, sorties produites. */
    const STATE_VALIDEE = 'validee';
    /** Réalisé : lecture seule définitive. */
    const STATE_CLOTUREE = 'cloturee';

    /** Prévisionnel : saisie fermée. */
    const FORECAST_FERME = 'ferme';
    /** Prévisionnel : saisie ouverte. */
    const FORECAST_OUVERT = 'ouvert';
    /** Prévisionnel : saisie close. */
    const FORECAST_CLOS = 'clos';
    /** Prévisionnel : a servi à amorcer la campagne suivante. */
    const FORECAST_REPRIS = 'repris';

    /** Prévisionnel amont : fermé. */
    const PLAN_FERME = 'ferme';
    /** Prévisionnel amont : saisie par les enseignants. */
    const PLAN_SAISIE = 'saisie';
    /** Prévisionnel amont : validation par la direction, saisie close. */
    const PLAN_VALIDATION = 'validation';
    /** Prévisionnel amont : validé, il servira au préremplissage. */
    const PLAN_VALIDE = 'valide';

    /** États du prévisionnel amont, dans l'ordre. */
    const PLAN_STATES = [self::PLAN_FERME, self::PLAN_SAISIE, self::PLAN_VALIDATION, self::PLAN_VALIDE];

    /** Retours en arrière permis pour le prévisionnel amont. */
    const PLAN_BACKWARD = [
        self::PLAN_SAISIE => self::PLAN_FERME,
        self::PLAN_VALIDATION => self::PLAN_SAISIE,
        self::PLAN_VALIDE => self::PLAN_VALIDATION,
    ];

    /** États du réalisé, dans l'ordre du processus. */
    const STATES = [
        self::STATE_PREPARATION,
        self::STATE_COLLECTE,
        self::STATE_CONTROLE,
        self::STATE_DECLARATION,
        self::STATE_VERIFICATION,
        self::STATE_VALIDEE,
        self::STATE_CLOTUREE,
    ];

    /** États du prévisionnel, dans l'ordre. */
    const FORECAST_STATES = [self::FORECAST_FERME, self::FORECAST_OUVERT, self::FORECAST_CLOS, self::FORECAST_REPRIS];

    /** États « en cours » : une seule campagne par instance peut s'y trouver. */
    const ACTIVE_STATES = [self::STATE_COLLECTE, self::STATE_CONTROLE, self::STATE_DECLARATION, self::STATE_VERIFICATION];

    /** Retours en arrière permis pour le réalisé : état de départ => état d'arrivée. */
    const BACKWARD = [
        self::STATE_COLLECTE => self::STATE_PREPARATION,
        self::STATE_CONTROLE => self::STATE_COLLECTE,
        self::STATE_DECLARATION => self::STATE_CONTROLE,
        self::STATE_VERIFICATION => self::STATE_DECLARATION,
        self::STATE_VALIDEE => self::STATE_VERIFICATION,
    ];

    /** Retours en arrière permis pour le prévisionnel. Aucun depuis « repris ». */
    const FORECAST_BACKWARD = [
        self::FORECAST_OUVERT => self::FORECAST_FERME,
        self::FORECAST_CLOS => self::FORECAST_OUVERT,
    ];

    /**
     * Transitions permises depuis un état du réalisé.
     *
     * @param string $from État de départ.
     * @return array État d'arrivée => vrai si c'est un retour en arrière.
     */
    public static function allowed_transitions(string $from): array {
        return self::allowed(self::STATES, self::BACKWARD, $from);
    }

    /**
     * Transitions permises depuis un état du prévisionnel.
     *
     * @param string $from État de départ.
     * @return array État d'arrivée => vrai si c'est un retour en arrière.
     */
    public static function allowed_forecast_transitions(string $from): array {
        return self::allowed(self::FORECAST_STATES, self::FORECAST_BACKWARD, $from);
    }

    /**
     * Transitions permises depuis un état du prévisionnel amont.
     *
     * @param string $from État de départ.
     * @return array État d'arrivée => vrai si c'est un retour en arrière.
     */
    public static function allowed_plan_transitions(string $from): array {
        return self::allowed(self::PLAN_STATES, self::PLAN_BACKWARD, $from);
    }

    /**
     * Transitions permises d'une machine : l'état suivant, et le retour en arrière s'il existe.
     *
     * @param string[] $states États dans l'ordre.
     * @param string[] $backward Retours permis.
     * @param string $from État de départ.
     * @return array État d'arrivée => vrai si c'est un retour en arrière.
     */
    private static function allowed(array $states, array $backward, string $from): array {
        $allowed = [];
        $index = array_search($from, $states, true);
        if ($index === false) {
            return $allowed;
        }
        if (isset($states[$index + 1])) {
            $allowed[$states[$index + 1]] = false;
        }
        if (isset($backward[$from])) {
            $allowed[$backward[$from]] = true;
        }
        return $allowed;
    }

    /**
     * Campagnes d'une instance, la plus récente en tête.
     *
     * @param int $oseid Instance du module.
     * @return \stdClass[] Campagnes indexées par identifiant.
     */
    public static function get_all(int $oseid): array {
        global $DB;

        return $DB->get_records('ose_campaign', ['oseid' => $oseid], 'startdate DESC, id DESC');
    }

    /**
     * Campagne à montrer par défaut : celle qui est en cours ; à défaut la plus récente qui n'est
     * pas clôturée ; à défaut la plus récente.
     *
     * @param int $oseid Instance du module.
     * @return \stdClass|null
     */
    public static function get_current(int $oseid): ?\stdClass {
        $campaigns = self::get_all($oseid);
        foreach ($campaigns as $campaign) {
            if (in_array($campaign->state, self::ACTIVE_STATES, true)) {
                return $campaign;
            }
        }
        foreach ($campaigns as $campaign) {
            if ($campaign->state !== self::STATE_CLOTUREE) {
                return $campaign;
            }
        }
        return $campaigns ? reset($campaigns) : null;
    }

    /**
     * Contrôle le libellé et les dates d'une campagne.
     *
     * @param int $oseid Instance du module.
     * @param \stdClass $data Libellé, dates et échéances.
     * @param int $campaignid Campagne modifiée, 0 pour une création.
     * @return string[] Champ => message d'erreur ; vide si tout est bon.
     */
    public static function validate(int $oseid, \stdClass $data, int $campaignid = 0): array {
        global $DB;

        $errors = [];
        $label = trim((string) ($data->label ?? ''));
        if ($label === '') {
            $errors['label'] = get_string('required');
        } else {
            $select = 'oseid = :oseid AND label = :label AND id <> :id';
            if ($DB->record_exists_select('ose_campaign', $select, ['oseid' => $oseid, 'label' => $label, 'id' => $campaignid])) {
                $errors['label'] = get_string('error:labelexists', 'mod_ose');
            }
        }
        if (empty($data->startdate) || empty($data->enddate) || $data->enddate <= $data->startdate) {
            $errors['enddate'] = get_string('error:enddatebeforestart', 'mod_ose');
        }
        return $errors;
    }

    /**
     * Crée une campagne, à l'état « preparation », et applique les reprises demandées.
     *
     * @param \stdClass $ose Instance du module.
     * @param \stdClass $data Libellé, dates, échéances, previousid.
     * @param string[] $seedoptions Reprises cochées dans l'assistant (voir campaign_seeder).
     * @return \stdClass La campagne créée.
     */
    public static function create(\stdClass $ose, \stdClass $data, array $seedoptions = []): \stdClass {
        global $DB, $USER;

        $errors = self::validate($ose->id, $data);
        if ($errors) {
            throw new \moodle_exception('error:invalidcampaign', 'mod_ose', '', implode(' ', $errors));
        }
        $previous = null;
        if (!empty($data->previousid)) {
            $previous = $DB->get_record('ose_campaign', ['id' => $data->previousid, 'oseid' => $ose->id], '*', MUST_EXIST);
        }

        $now = time();
        $record = (object) [
            'oseid' => $ose->id,
            'label' => trim($data->label),
            'startdate' => (int) $data->startdate,
            'enddate' => (int) $data->enddate,
            'state' => self::STATE_PREPARATION,
            'forecaststate' => self::FORECAST_FERME,
            'planstate' => self::PLAN_FERME,
            // Les paramètres du prévisionnel suivent d'une année sur l'autre, sauf la date limite.
            'planoptions' => $previous && $previous->planoptions !== null ? json_encode(['deadline' => 0]
                + \mod_ose\local\plan\plan_options::get($previous), JSON_UNESCAPED_UNICODE) : null,
            'sourcesdue' => (int) ($data->sourcesdue ?? 0),
            'declarationsdue' => (int) ($data->declarationsdue ?? 0),
            'verificationdue' => (int) ($data->verificationdue ?? 0),
            'previousid' => $previous ? $previous->id : null,
            'seedoptions' => json_encode(array_values($seedoptions)),
            'statetime' => $now,
            'stateuser' => $USER->id,
            'forecasttime' => $now,
            'forecastuser' => $USER->id,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => $USER->id,
        ];

        $transaction = $DB->start_delegated_transaction();
        $record->id = $DB->insert_record('ose_campaign', $record);
        $seeded = $previous ? campaign_seeder::apply($record, $previous, $seedoptions) : [];
        journal::add($ose->id, $record->id, 'campaign_created', 'campaign', $record->id, [
            'label' => $record->label,
            'previousid' => $record->previousid,
            'seedoptions' => array_values($seedoptions),
            'seeded' => $seeded,
        ]);
        $transaction->allow_commit();

        campaign_created::create([
            'objectid' => $record->id,
            'context' => self::context($ose->id),
            'other' => ['label' => $record->label],
        ])->trigger();

        return $record;
    }

    /**
     * Modifie le libellé, les dates et les échéances d'une campagne qui n'est pas clôturée.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $data Libellé, dates, échéances.
     * @return \stdClass La campagne à jour.
     */
    public static function update(\stdClass $campaign, \stdClass $data): \stdClass {
        global $DB, $USER;

        self::require_not_closed($campaign);
        $errors = self::validate($campaign->oseid, $data, $campaign->id);
        if ($errors) {
            throw new \moodle_exception('error:invalidcampaign', 'mod_ose', '', implode(' ', $errors));
        }

        $changes = [];
        foreach (['label', 'startdate', 'enddate', 'sourcesdue', 'declarationsdue', 'verificationdue'] as $field) {
            $value = $field === 'label' ? trim($data->label) : (int) ($data->$field ?? 0);
            if ((string) $campaign->$field !== (string) $value) {
                $changes[$field] = ['old' => $campaign->$field, 'new' => $value];
                $campaign->$field = $value;
            }
        }
        if (!$changes) {
            return $campaign;
        }
        $campaign->timemodified = time();
        $campaign->usermodified = $USER->id;

        $transaction = $DB->start_delegated_transaction();
        $DB->update_record('ose_campaign', $campaign);
        journal::add($campaign->oseid, $campaign->id, 'campaign_updated', 'campaign', $campaign->id, $changes);
        $transaction->allow_commit();

        campaign_updated::create([
            'objectid' => $campaign->id,
            'context' => self::context($campaign->oseid),
            'other' => ['label' => $campaign->label],
        ])->trigger();

        return $campaign;
    }

    /**
     * Fait passer le réalisé d'une campagne d'un état à un autre.
     *
     * @param int $campaignid Campagne.
     * @param string $from État que l'appelant a vu : la transition est refusée s'il a changé.
     * @param string $to État demandé.
     * @param string $reason Motif, obligatoire pour un retour en arrière.
     * @return \stdClass La campagne à jour.
     */
    public static function transition(int $campaignid, string $from, string $to, string $reason = ''): \stdClass {
        return self::move('state', $campaignid, $from, $to, $reason);
    }

    /**
     * Fait passer le prévisionnel d'une campagne d'un état à un autre.
     *
     * @param int $campaignid Campagne.
     * @param string $from État que l'appelant a vu : la transition est refusée s'il a changé.
     * @param string $to État demandé.
     * @param string $reason Motif, obligatoire pour un retour en arrière.
     * @return \stdClass La campagne à jour.
     */
    public static function forecast_transition(int $campaignid, string $from, string $to, string $reason = ''): \stdClass {
        return self::move('forecaststate', $campaignid, $from, $to, $reason);
    }

    /**
     * Fait passer le prévisionnel amont d'une campagne d'un état à un autre.
     *
     * @param int $campaignid Campagne.
     * @param string $from État que l'appelant a vu : la transition est refusée s'il a changé.
     * @param string $to État demandé.
     * @param string $reason Motif, obligatoire pour un retour en arrière.
     * @return \stdClass La campagne à jour.
     */
    public static function plan_transition(int $campaignid, string $from, string $to, string $reason = ''): \stdClass {
        return self::move('planstate', $campaignid, $from, $to, $reason);
    }

    /**
     * Applique une transition de l'une des trois machines, sous verrou.
     *
     * @param string $field « state » (réalisé), « forecaststate » (prévisionnel) ou « planstate » (amont).
     * @param int $campaignid Campagne.
     * @param string $from État vu par l'appelant.
     * @param string $to État demandé.
     * @param string $reason Motif.
     * @return \stdClass La campagne à jour.
     */
    private static function move(string $field, int $campaignid, string $from, string $to, string $reason): \stdClass {
        global $DB, $USER;

        $isstate = $field === 'state';
        $reason = trim($reason);
        $oseid = $DB->get_field('ose_campaign', 'oseid', ['id' => $campaignid], MUST_EXIST);

        // Le verrou porte sur l'instance, pas sur la campagne : la règle « une seule campagne en
        // cours » se vérifie entre campagnes.
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_campaign')->get_lock('ose_' . $oseid, 10);
        if (!$lock) {
            throw new \moodle_exception('error:locktimeout', 'mod_ose');
        }
        try {
            $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid], '*', MUST_EXIST);
            if ($campaign->$field !== $from) {
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            }
            // Une campagne clôturée est en lecture seule, prévisionnel compris.
            self::require_not_closed($campaign);
            $isplan = $field === 'planstate';
            if ($isplan) {
                $allowed = self::allowed_plan_transitions($from);
            } else {
                $allowed = $isstate ? self::allowed_transitions($from) : self::allowed_forecast_transitions($from);
            }
            if (!array_key_exists($to, $allowed)) {
                throw new \moodle_exception('error:transitionnotallowed', 'mod_ose');
            }
            $backward = $allowed[$to];
            if ($backward && $reason === '') {
                throw new \moodle_exception('error:reasonrequired', 'mod_ose');
            }
            if ($isstate) {
                self::check_state_rules($campaign, $from, $to);
            }

            $now = time();
            $campaign->$field = $to;
            $prefix = $isplan ? 'plan' : ($isstate ? 'state' : 'forecast');
            $campaign->{$prefix . 'time'} = $now;
            $campaign->{$prefix . 'user'} = $USER->id;
            $campaign->timemodified = $now;
            $campaign->usermodified = $USER->id;

            $transaction = $DB->start_delegated_transaction();
            $freeze = $isstate ? self::freeze_change($campaign, $from, $to) : null;
            $DB->update_record('ose_campaign', $campaign);
            if ($freeze !== null) {
                journal::add($campaign->oseid, $campaign->id, $freeze, 'campaign', $campaign->id, [
                    'version' => (int) $campaign->frozenversion,
                ]);
            }
            $action = $isplan ? 'campaign_plan_changed' : ($isstate ? 'campaign_state_changed' : 'campaign_forecast_changed');
            journal::add($campaign->oseid, $campaign->id, $action, 'campaign', $campaign->id, [
                'from' => $from,
                'to' => $to,
                'backward' => $backward,
                'reason' => $reason,
            ]);
            // Fermeture du dépôt des déclarations : les déclarations non soumises sont « non
            // déposées » ; y revenir les rend à leurs agents.
            if ($isstate && $from === self::STATE_DECLARATION && $to === self::STATE_VERIFICATION) {
                \mod_ose\local\declaration\declaration_manager::close($campaign);
                // La validation d'office des déclarations soumises part en tâche de fond.
                \mod_ose\local\verification\verification_manager::queue((int) $campaign->id);
            } else if ($isstate && $from === self::STATE_VERIFICATION && $to === self::STATE_DECLARATION) {
                \mod_ose\local\declaration\declaration_manager::reopen_all($campaign);
            }
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        $eventclass = $isstate ? campaign_state_changed::class : campaign_forecast_changed::class;
        if ($isplan) {
            $eventclass = \mod_ose\event\campaign_plan_changed::class;
        }
        $eventclass::create([
            'objectid' => $campaign->id,
            'context' => self::context($campaign->oseid),
            'other' => ['label' => $campaign->label, 'from' => $from, 'to' => $to],
        ])->trigger();

        if ($isstate && $to === self::STATE_COLLECTE) {
            // Ouverture de la collecte : chaque déposant est prévenu, une seule fois par campagne.
            \mod_ose\local\notification\mailer::queue_opening($campaign);
            \mod_ose\local\notification\mailer::send_queued((int) $campaign->id);
        }

        return $campaign;
    }

    /**
     * Règles du réalisé qui ne tiennent pas au seul graphe des transitions : la première
     * entrave relevée par blockers() refuse la transition.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $from État de départ.
     * @param string $to État demandé.
     */
    private static function check_state_rules(\stdClass $campaign, string $from, string $to): void {
        foreach (self::blockers($campaign, $to, $from) as $blocker) {
            throw new \moodle_exception($blocker['code'], 'mod_ose', '', $blocker['a']);
        }
    }

    /**
     * Ce qui empêche le réalisé de passer dans un état : la page de la campagne désactive le
     * bouton et en donne le motif, avant tout envoi.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $to État demandé.
     * @param string|null $from État de départ (celui de la campagne par défaut).
     * @return array[] Entraves : code (chaîne d'erreur), a (paramètre), message (texte).
     */
    public static function blockers(\stdClass $campaign, string $to, ?string $from = null): array {
        global $DB;

        $from = $from ?? (string) $campaign->state;
        $blockers = [];
        $add = static function (string $code, $a = null) use (&$blockers): void {
            $blockers[] = ['code' => $code, 'a' => $a, 'message' => get_string($code, 'mod_ose', $a)];
        };
        if ($campaign->state === self::STATE_CLOTUREE) {
            $add('error:campaignclosed');
            return $blockers;
        }
        // Une seule campagne en cours par instance. Le prévisionnel n'est pas concerné : celui de
        // la campagne N reste ouvert pendant la préparation de N+1.
        if (in_array($to, self::ACTIVE_STATES, true) && !in_array($from, self::ACTIVE_STATES, true)) {
            [$insql, $params] = $DB->get_in_or_equal(self::ACTIVE_STATES, SQL_PARAMS_NAMED);
            $params += ['oseid' => $campaign->oseid, 'id' => $campaign->id];
            if ($DB->record_exists_select('ose_campaign', "oseid = :oseid AND id <> :id AND state $insql", $params)) {
                $add('error:anothercampaignactive');
            }
        }
        // Revenir du dépôt des déclarations au contrôle retirerait aux agents des déclarations
        // qu'ils ont déjà soumises.
        if ($from === self::STATE_DECLARATION && $to === self::STATE_CONTROLE && self::has_submitted_declarations($campaign)) {
            $add('error:declarationssubmitted');
        }
        // Clôture : seulement quand chaque OSE mis à disposition est définitif (délais d'appel
        // échus, appels décidés, appels acceptés remis à disposition).
        if ($to === self::STATE_CLOTUREE) {
            // Un recalcul en attente ne pourrait plus s'appliquer : il est confirmé ou écarté avant.
            if (\mod_ose\local\calc\recalc_manager::open_runs((int) $campaign->id)) {
                $add('error:recalcopen');
            }
            $pending = \mod_ose\local\output\claim_manager::pending((int) $campaign->id);
            if ($pending) {
                $add('error:appealspending', (object) ['window' => $pending['window'] ?? 0,
                    'appeal' => $pending['appeal'] ?? 0, 'reopened' => $pending['reopened'] ?? 0]);
            }
        }
        return $blockers;
    }

    /**
     * Effets chiffrés d'une transition du réalisé, annoncés sur la page de confirmation.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $to État demandé.
     * @return int[] notsubmitted (déclarations non soumises qui seront closes), notvalidated
     *     (agents dont la vérification n'est pas validée).
     */
    public static function impacts(\stdClass $campaign, string $to): array {
        global $DB;

        $declaration = \mod_ose\local\declaration\declaration_manager::class;
        $impacts = ['notsubmitted' => 0, 'notvalidated' => 0];
        if ($campaign->state === self::STATE_DECLARATION && $to === self::STATE_VERIFICATION) {
            $impacts['notsubmitted'] = $DB->count_records('ose_declaration', ['campaignid' => $campaign->id,
                'state' => $declaration::STATE_TOCOMPLETE]);
        }
        if ($campaign->state === self::STATE_VERIFICATION && $to === self::STATE_VALIDEE) {
            [$insql, $params] = $DB->get_in_or_equal([$declaration::STATE_SUBMITTED, $declaration::STATE_INREVIEW,
                $declaration::STATE_AWAITING], SQL_PARAMS_NAMED);
            $impacts['notvalidated'] = $DB->count_records_select(
                'ose_declaration',
                "campaignid = :campaignid AND state $insql",
                $params + ['campaignid' => $campaign->id]
            );
        }
        return $impacts;
    }

    /**
     * Version de paramétrage figée par un changement d'état (audit R5, option A). La validation fige
     * les jeux validé et initial sur la version en vigueur ; un retour en vérification les libère
     * tant qu'aucun OSE individuel n'a été mis à disposition, et les laisse figés sinon : les
     * documents déjà remis à leurs agents restent conformes.
     *
     * @param \stdClass $campaign Campagne, modifiée sur place (frozenversion).
     * @param string $from État de départ.
     * @param string $to État d'arrivée.
     * @return string|null Action à inscrire au journal, ou null si rien ne change.
     */
    private static function freeze_change(\stdClass $campaign, string $from, string $to): ?string {
        global $DB;

        if ($to === self::STATE_VALIDEE && !(int) $campaign->frozenversion) {
            $campaign->frozenversion = \mod_ose\local\config\config_manager::current_version((int) $campaign->id);
            return 'config_frozen';
        }
        if (
            $from === self::STATE_VALIDEE && $to === self::STATE_VERIFICATION && (int) $campaign->frozenversion
            && !$DB->record_exists('ose_individual', ['campaignid' => $campaign->id])
        ) {
            $campaign->frozenversion = 0;
            return 'config_unfrozen';
        }
        return null;
    }

    /**
     * Des déclarations ont-elles déjà été soumises pour cette campagne ? Règle « retour 4 → 3
     * tant qu'aucune déclaration n'est soumise ».
     *
     * @param \stdClass $campaign Campagne.
     * @return bool
     */
    protected static function has_submitted_declarations(\stdClass $campaign): bool {
        return \mod_ose\local\declaration\declaration_manager::any_submitted((int) $campaign->id);
    }

    /**
     * Rouvre la déclaration d'un seul agent pendant la vérification, avec une date limite propre.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent dont la déclaration est rouverte.
     * @param int $deadline Date limite de cette réouverture.
     * @param string $reason Motif.
     * @return \stdClass La réouverture.
     */
    public static function reopen_declaration(int $campaignid, int $agentid, int $deadline, string $reason): \stdClass {
        global $DB, $USER;

        $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid], '*', MUST_EXIST);
        if ($campaign->state !== self::STATE_VERIFICATION) {
            throw new \moodle_exception('error:reopenwrongstate', 'mod_ose');
        }
        if ($deadline <= time()) {
            throw new \moodle_exception('error:deadlinepast', 'mod_ose');
        }
        // OSE définitif : aucun retour possible (le paramètre désigne le compte de l'agent).
        $sheet = \mod_ose\local\agent_manager::get_for_user($campaignid, $agentid);
        if ($sheet && \mod_ose\local\output\claim_manager::is_final($sheet)) {
            throw new \moodle_exception('error:individualfinal', 'mod_ose');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }

        $transaction = $DB->start_delegated_transaction();
        $reopening = $DB->get_record('ose_reopening', ['campaignid' => $campaignid, 'userid' => $agentid]);
        if ($reopening) {
            $reopening->deadline = $deadline;
            $reopening->reason = $reason;
            $reopening->createdby = $USER->id;
            $reopening->timecreated = time();
            $DB->update_record('ose_reopening', $reopening);
        } else {
            $reopening = (object) [
                'campaignid' => $campaignid,
                'userid' => $agentid,
                'deadline' => $deadline,
                'reason' => $reason,
                'createdby' => $USER->id,
                'timecreated' => time(),
            ];
            $reopening->id = $DB->insert_record('ose_reopening', $reopening);
        }
        \mod_ose\local\declaration\declaration_manager::reopen($campaign, $agentid, $deadline, (int) $USER->id);
        journal::add($campaign->oseid, $campaignid, 'declaration_reopened', 'user', $agentid, [
            'deadline' => $deadline,
            'reason' => $reason,
        ]);
        $transaction->allow_commit();

        declaration_reopened::create([
            'objectid' => $campaignid,
            'context' => self::context($campaign->oseid),
            'relateduserid' => $agentid,
            'other' => ['label' => $campaign->label, 'deadline' => $deadline],
        ])->trigger();

        return $reopening;
    }

    /**
     * La déclaration de cet agent est-elle rouverte en ce moment ?
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @return bool
     */
    public static function is_reopened(\stdClass $campaign, int $agentid): bool {
        global $DB;

        if ($campaign->state !== self::STATE_VERIFICATION) {
            return false;
        }
        $select = 'campaignid = :campaignid AND userid = :userid AND deadline > :now';
        return $DB->record_exists_select(
            'ose_reopening',
            $select,
            ['campaignid' => $campaign->id, 'userid' => $agentid, 'now' => time()]
        );
    }

    /**
     * Refuse d'écrire dans une campagne clôturée.
     *
     * @param \stdClass $campaign Campagne.
     */
    public static function require_not_closed(\stdClass $campaign): void {
        if ($campaign->state === self::STATE_CLOTUREE) {
            throw new \moodle_exception('error:campaignclosed', 'mod_ose');
        }
    }

    /**
     * Contexte de l'activité qui porte une instance.
     *
     * @param int $oseid Instance du module.
     * @return \context_module
     */
    public static function context(int $oseid): \context_module {
        $cm = get_coursemodule_from_instance('ose', $oseid, 0, false, MUST_EXIST);
        return \context_module::instance($cm->id);
    }
}
