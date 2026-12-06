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

namespace mod_ose\local\notification;

use mod_ose\local\agent_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\line_store;
use mod_ose\local\department_manager;
use mod_ose\local\journal;
use mod_ose\local\prefill\publisher;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\sourcedef_manager;

/**
 * Courriels de la collecte : ouverture, rappels avant échéance, rejet et acceptation d'un dépôt.
 * Un envoi est d'abord inscrit dans ose_notification, une seule fois par destinataire, source et
 * occasion, puis expédié par l'API Messages : une panne ou une restauration ne renvoie rien.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mailer {
    /** Ouverture de la collecte. */
    const TYPE_OPENING = 'opening';
    /** Rappel automatique avant l'échéance. */
    const TYPE_REMINDER = 'reminder';
    /** Relance envoyée à la main par le gestionnaire : même texte que le rappel. */
    const TYPE_MANUAL = 'manual';
    /** Dépôt rejeté. */
    const TYPE_REJECTED = 'rejected';
    /** Dépôt accepté. */
    const TYPE_ACCEPTED = 'accepted';
    /** Déclaration préremplie publiée : à l'agent. */
    const TYPE_PUBLISHED = 'published';
    /** Déclaration préremplie publiée : copie aux responsables du département de l'agent. */
    const TYPE_PUBLISHEDCOPY = 'publishedcopy';
    /** Lignes ajoutées par l'établissement à une déclaration publiée. */
    const TYPE_COMPLEMENT = 'complement';

    /** Accusé de réception d'une déclaration soumise. */
    const TYPE_SUBMITTED = 'submitted';
    /** Rappel à l'agent qui n'a pas soumis sa déclaration. */
    const TYPE_DECLREMINDER = 'declreminder';
    /** Rappel de la veille : copie aux responsables du département de l'agent. */
    const TYPE_DECLREMINDERCOPY = 'declremindercopy';
    /** Demande de confirmation d'une ligne, pendant la vérification. */
    const TYPE_CONFIRMREQUEST = 'confirmrequest';
    /** Relance d'une demande de confirmation. */
    const TYPE_CONFIRMREMINDER = 'confirmreminder';

    /** OSE individuel validé mis à disposition : à l'agent. */
    const TYPE_INDIVIDUAL = 'individual';
    /** OSE individuel mis à disposition : copie aux responsables du département de l'agent. */
    const TYPE_INDIVIDUALCOPY = 'individualcopy';

    /** Déclaration rouverte individuellement par le gestionnaire : à l'agent, avec le motif et l'échéance. */
    const TYPE_REOPENED = 'reopened';
    /** Réponse dans le fil d'un appel, par un autre que l'agent : refkey désigne le message. */
    const TYPE_CLAIMREPLY = 'claimreply';
    /** Décision sur un appel : refkey désigne l'appel. */
    const TYPE_CLAIMDECIDED = 'claimdecided';
    /** Prévisionnel rendu à l'enseignant : refkey désigne l'entrée du journal qui porte le motif. */
    const TYPE_PLANGIVENBACK = 'plangivenback';
    /** Ligne du prévisionnel refusée par la direction : refkey désigne la ligne. */
    const TYPE_PLANREFUSED = 'planrefused';

    /** Courriels qui annoncent à l'agent une décision prise sur son dossier. */
    const AGENT_TYPES = [self::TYPE_REOPENED, self::TYPE_CLAIMREPLY, self::TYPE_CLAIMDECIDED, self::TYPE_PLANGIVENBACK,
        self::TYPE_PLANREFUSED];

    /** Courriels de mise à disposition : refkey désigne la mise à disposition (une par version validée). */
    const INDIVIDUAL_TYPES = [self::TYPE_INDIVIDUAL, self::TYPE_INDIVIDUALCOPY];

    /** Courriels des demandes de confirmation : refkey désigne la demande, sourcedefid le numéro de relance. */
    const CONFIRM_TYPES = [self::TYPE_CONFIRMREQUEST, self::TYPE_CONFIRMREMINDER];

    /** Courriels de la déclaration, envoyés au nom de la déclaration et non du dépôt des sources. */
    const DECLARATION_TYPES = [self::TYPE_PUBLISHED, self::TYPE_PUBLISHEDCOPY, self::TYPE_COMPLEMENT, self::TYPE_SUBMITTED,
        self::TYPE_DECLREMINDER, self::TYPE_DECLREMINDERCOPY];

    /** Courriels de l'appel, envoyés au nom de l'OSE individuel. */
    const CLAIM_TYPES = [self::TYPE_CLAIMREPLY, self::TYPE_CLAIMDECIDED];

    /** Courriels qui portent sur l'agent désigné par refkey et vont à un autre que lui. */
    const COPY_TYPES = [self::TYPE_PUBLISHEDCOPY, self::TYPE_DECLREMINDERCOPY];

    /** Textes personnalisables. */
    const TEMPLATES = [self::TYPE_OPENING, self::TYPE_REMINDER, self::TYPE_REJECTED, self::TYPE_ACCEPTED,
        self::TYPE_PUBLISHED, self::TYPE_PUBLISHEDCOPY, self::TYPE_COMPLEMENT, self::TYPE_SUBMITTED, self::TYPE_DECLREMINDER,
        self::TYPE_DECLREMINDERCOPY, self::TYPE_CONFIRMREQUEST, self::TYPE_CONFIRMREMINDER, self::TYPE_INDIVIDUAL,
        self::TYPE_INDIVIDUALCOPY, self::TYPE_REOPENED, self::TYPE_CLAIMREPLY, self::TYPE_CLAIMDECIDED,
        self::TYPE_PLANGIVENBACK, self::TYPE_PLANREFUSED];

    /** Variables remplacées dans les textes. */
    const PLACEHOLDERS = ['firstname', 'lastname', 'campaign', 'source', 'sources', 'duedate', 'reason', 'url', 'agent',
        'count', 'question', 'retained', 'obligation', 'topay', 'claimdue', 'decision', 'line'];

    /** Variables communes à tous les courriels. */
    const COMMON_PLACEHOLDERS = ['firstname', 'lastname', 'campaign', 'url'];

    /**
     * Variables propres à chaque courriel, en plus des variables communes : la page « Courriels »
     * ne propose que celles-là, et refuse un texte qui en emploie une autre.
     */
    const TYPE_PLACEHOLDERS = [
        self::TYPE_OPENING => ['sources'],
        self::TYPE_REMINDER => ['source', 'sources', 'duedate'],
        self::TYPE_REJECTED => ['source', 'sources', 'duedate', 'reason'],
        self::TYPE_ACCEPTED => ['source', 'sources', 'duedate'],
        self::TYPE_PUBLISHED => ['count', 'duedate', 'agent'],
        self::TYPE_PUBLISHEDCOPY => ['count', 'duedate', 'agent'],
        self::TYPE_COMPLEMENT => ['count', 'duedate', 'agent'],
        self::TYPE_SUBMITTED => ['count', 'duedate', 'agent'],
        self::TYPE_DECLREMINDER => ['count', 'duedate', 'agent'],
        self::TYPE_DECLREMINDERCOPY => ['count', 'duedate', 'agent'],
        self::TYPE_CONFIRMREQUEST => ['agent', 'question', 'count'],
        self::TYPE_CONFIRMREMINDER => ['agent', 'question', 'count'],
        self::TYPE_INDIVIDUAL => ['agent', 'retained', 'obligation', 'topay', 'claimdue'],
        self::TYPE_INDIVIDUALCOPY => ['agent', 'retained', 'obligation', 'topay', 'claimdue'],
        self::TYPE_REOPENED => ['duedate', 'reason'],
        self::TYPE_CLAIMREPLY => ['reason'],
        self::TYPE_CLAIMDECIDED => ['decision', 'reason'],
        self::TYPE_PLANGIVENBACK => ['reason'],
        self::TYPE_PLANREFUSED => ['line', 'reason'],
    ];

    /** En attente d'expédition. */
    const STATUS_PENDING = 'pending';
    /** Expédié. */
    const STATUS_SENT = 'sent';
    /** Abandonné : destinataire supprimé ou suspendu. */
    const STATUS_SKIPPED = 'skipped';

    /** Nombre d'essais avant d'abandonner un envoi. */
    const MAX_ATTEMPTS = 5;

    /**
     * Texte d'un courriel : celui de l'instance s'il a été personnalisé, sinon celui de la langue.
     *
     * @param int $oseid Instance du module.
     * @param string $type Type de courriel.
     * @param string|null $lang Langue du texte par défaut.
     * @return \stdClass subject, body, custom (bool).
     */
    public static function template(int $oseid, string $type, ?string $lang = null): \stdClass {
        global $DB;

        $type = $type === self::TYPE_MANUAL ? self::TYPE_REMINDER : $type;
        $custom = $DB->get_record('ose_mail_template', ['oseid' => $oseid, 'type' => $type]);
        if ($custom) {
            return (object) ['subject' => $custom->subject, 'body' => (string) $custom->body, 'custom' => true];
        }
        $manager = get_string_manager();
        return (object) [
            'subject' => $manager->get_string('mail:' . $type . ':subject', 'mod_ose', null, $lang),
            'body' => $manager->get_string('mail:' . $type . ':body', 'mod_ose', null, $lang),
            'custom' => false,
        ];
    }

    /**
     * Variables qu'un courriel peut employer : les communes, puis les siennes.
     *
     * @param string $type Type de courriel.
     * @return string[]
     */
    public static function placeholders(string $type): array {
        $type = $type === self::TYPE_MANUAL ? self::TYPE_REMINDER : $type;
        return array_values(array_unique(array_merge(self::COMMON_PLACEHOLDERS, self::TYPE_PLACEHOLDERS[$type] ?? [])));
    }

    /**
     * Variables d'un texte que ce courriel ne connaît pas : une faute de frappe ou une variable
     * d'un autre courriel partirait telle quelle chez le destinataire.
     *
     * @param string $type Type de courriel.
     * @param string $text Objet ou corps.
     * @return string[] Variables inconnues, sans accolades.
     */
    public static function unknown_placeholders(string $type, string $text): array {
        preg_match_all('/\{\{?\s*([a-zA-Z0-9_]+)\s*\}\}?/', $text, $matches);
        return array_values(array_unique(array_diff($matches[1], self::placeholders($type))));
    }

    /**
     * Aperçu d'un courriel : objet et corps, les variables remplacées par des valeurs d'exemple.
     *
     * @param string $type Type de courriel.
     * @param string $subject Objet.
     * @param string $body Corps.
     * @return string[] [objet, corps].
     */
    public static function preview(string $type, string $subject, string $body): array {
        global $USER;

        $replace = [];
        foreach (self::placeholders($type) as $name) {
            $value = get_string('mailsample_' . $name, 'mod_ose');
            if ($name === 'firstname' || $name === 'lastname') {
                $value = (string) $USER->$name;
            }
            $replace['{' . $name . '}'] = $value;
        }
        return [strtr($subject, $replace), strtr($body, $replace)];
    }

    /**
     * Personnalise le texte d'un courriel pour une instance.
     *
     * @param int $oseid Instance du module.
     * @param string $type Type de courriel.
     * @param string $subject Objet.
     * @param string $body Corps.
     */
    public static function save_template(int $oseid, string $type, string $subject, string $body): void {
        global $DB, $USER;

        if (!in_array($type, self::TEMPLATES, true)) {
            throw new \coding_exception('Unknown mail template: ' . $type);
        }
        $unknown = self::unknown_placeholders($type, $subject . ' ' . $body);
        if ($unknown) {
            throw new \moodle_exception('error:mailplaceholder', 'mod_ose', '', implode(', ', array_map(static function ($name) {
                return '{' . $name . '}';
            }, $unknown)));
        }
        $record = (object) ['oseid' => $oseid, 'type' => $type, 'subject' => \core_text::substr(trim($subject), 0, 255),
            'body' => $body, 'usermodified' => $USER->id, 'timemodified' => time()];
        if ($id = $DB->get_field('ose_mail_template', 'id', ['oseid' => $oseid, 'type' => $type])) {
            $record->id = $id;
            $DB->update_record('ose_mail_template', $record);
        } else {
            $DB->insert_record('ose_mail_template', $record);
        }
        journal::add($oseid, 0, 'mail_template_saved', 'mail_template', 0, ['type' => $type]);
    }

    /**
     * Revient au texte par défaut.
     *
     * @param int $oseid Instance du module.
     * @param string $type Type de courriel.
     */
    public static function reset_template(int $oseid, string $type): void {
        global $DB;

        $DB->delete_records('ose_mail_template', ['oseid' => $oseid, 'type' => $type]);
        journal::add($oseid, 0, 'mail_template_reset', 'mail_template', 0, ['type' => $type]);
    }

    /**
     * Inscrit un envoi, s'il ne l'est pas déjà.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $type Type de courriel.
     * @param int $sourcedefid Source attendue, ou 0.
     * @param int $userid Destinataire.
     * @param int $refkey Ce qui rend l'envoi unique : instant du rappel, lot décidé.
     * @return bool Vrai si l'envoi vient d'être inscrit.
     */
    public static function queue(\stdClass $campaign, string $type, int $sourcedefid, int $userid, int $refkey = 0): bool {
        global $DB;

        $key = ['campaignid' => $campaign->id, 'type' => $type, 'sourcedefid' => $sourcedefid, 'userid' => $userid,
            'refkey' => $refkey];
        // Sous verrou : deux exécutions simultanées n'inscrivent pas deux fois le même envoi.
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_notification')->get_lock('ose_queue_' . $campaign->id, 10);
        if (!$lock) {
            throw new \moodle_exception('error:locktimeout', 'mod_ose');
        }
        try {
            if ($DB->record_exists('ose_notification', $key)) {
                return false;
            }
            $id = $DB->insert_record('ose_notification', (object) ($key + ['oseid' => $campaign->oseid,
                'status' => self::STATUS_PENDING, 'timecreated' => time()]));
            // Retenu pour send_queued() : la requête qui inscrit un envoi n'expédie que les siens.
            $queued = self::queued_cache();
            $queued->set('ids', array_merge((array) ($queued->get('ids') ?: []), [(int) $id]));
        } finally {
            $lock->release();
        }
        return true;
    }

    /**
     * Annonce l'ouverture de la collecte à chaque déposant : un seul courriel, qui liste ses sources.
     *
     * @param \stdClass $campaign Campagne.
     * @return int Nombre d'envois inscrits.
     */
    public static function queue_opening(\stdClass $campaign): int {
        $users = [];
        foreach (sourcedef_manager::get_all((int) $campaign->id) as $sourcedef) {
            $users = array_merge($users, sourcedef_manager::depositors($sourcedef));
        }
        $count = 0;
        foreach (array_unique($users) as $userid) {
            $count += (int) self::queue($campaign, self::TYPE_OPENING, 0, $userid);
        }
        return $count;
    }

    /**
     * Inscrit les rappels dus : pour chaque source d'une campagne en collecte qui n'a pas de dépôt
     * en cours, le dernier rappel dont l'instant est passé. L'instant du rappel identifie l'envoi :
     * il n'est jamais inscrit deux fois pour la même échéance.
     *
     * @param int $now Instant courant.
     * @return int Nombre d'envois inscrits.
     */
    public static function queue_reminders(int $now): int {
        global $DB;

        $days = array_filter(array_map('intval', explode(',', (string) get_config('mod_ose', 'reminderdays'))));
        $count = 0;
        foreach ($DB->get_records('ose_campaign', ['state' => campaign_manager::STATE_COLLECTE]) as $campaign) {
            $sourcedefs = sourcedef_manager::get_all((int) $campaign->id);
            $current = batch_manager::current_for(array_keys($sourcedefs));
            foreach ($sourcedefs as $sourcedef) {
                $batch = $current[$sourcedef->id] ?? null;
                $deposited = $batch && $batch->state !== batch_manager::STATE_REJECTED;
                if (!$sourcedef->duedate || $now >= $sourcedef->duedate || $deposited) {
                    continue;
                }
                $triggers = array_filter(array_map(static function (int $day) use ($sourcedef): int {
                    return $sourcedef->duedate - $day * DAYSECS;
                }, $days), static function (int $trigger) use ($now): bool {
                    return $trigger <= $now;
                });
                if (!$triggers) {
                    continue;
                }
                foreach (sourcedef_manager::depositors($sourcedef) as $userid) {
                    $count += (int) self::queue($campaign, self::TYPE_REMINDER, (int) $sourcedef->id, $userid, max($triggers));
                }
            }
        }
        return $count;
    }

    /**
     * Inscrit les rappels de déclaration dus : à chaque agent dont la déclaration est à compléter
     * (ou rouverte) et dont l'échéance approche, le dernier rappel dont l'instant est passé ; au
     * dernier rappel, une copie aux responsables de son département. Un rappel n'est jamais
     * inscrit deux fois pour la même échéance.
     *
     * @param int $now Instant courant.
     * @return int Nombre d'envois inscrits.
     */
    public static function queue_declaration_reminders(int $now): int {
        global $DB;

        $days = array_values(array_filter(array_map('intval', explode(',', (string) get_config(
            'mod_ose',
            'declarationreminderdays'
        )))));
        if (!$days) {
            return 0;
        }
        $last = min($days);
        $count = 0;
        $states = [campaign_manager::STATE_DECLARATION, campaign_manager::STATE_VERIFICATION];
        [$insql, $params] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED);
        foreach ($DB->get_records_select('ose_campaign', "state $insql", $params) as $campaign) {
            [$opensql, $openparams] = $DB->get_in_or_equal(declaration_manager::OPEN_STATES, SQL_PARAMS_NAMED);
            $declarations = $DB->get_recordset_sql(
                "SELECT d.*, a.userid AS agentuserid, a.deptid
                                                      FROM {ose_declaration} d
                                                      JOIN {ose_agent} a ON a.id = d.agentid
                                                     WHERE d.campaignid = :campaignid AND d.state $opensql AND a.userid > 0",
                ['campaignid' => $campaign->id] + $openparams
            );
            foreach ($declarations as $declaration) {
                // Pendant la vérification, seules les déclarations rouvertes attendent encore l'agent.
                if (
                    $campaign->state === campaign_manager::STATE_VERIFICATION
                        && $declaration->state !== declaration_manager::STATE_REOPENED
                ) {
                    continue;
                }
                $due = declaration_manager::due($campaign, $declaration);
                if (!$due || declaration_manager::past_due($campaign, $declaration, $now)) {
                    continue;
                }
                $triggers = [];
                foreach ($days as $day) {
                    if ($due - $day * DAYSECS <= $now) {
                        $triggers[$due - $day * DAYSECS] = $day;
                    }
                }
                if (!$triggers) {
                    continue;
                }
                $trigger = max(array_keys($triggers));
                $count += (int) self::queue($campaign, self::TYPE_DECLREMINDER, 0, (int) $declaration->agentuserid, $trigger);
                if ($triggers[$trigger] === $last && $declaration->deptid) {
                    foreach (department_manager::heads((int) $declaration->deptid) as $userid) {
                        if ($userid !== (int) $declaration->agentuserid) {
                            $count += (int) self::queue(
                                $campaign,
                                self::TYPE_DECLREMINDERCOPY,
                                0,
                                $userid,
                                (int) $declaration->agentid
                            );
                        }
                    }
                }
            }
            $declarations->close();
        }
        return $count;
    }

    /**
     * Relance à la main les déposants de sources sans dépôt en cours.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $sourcedefs Sources à relancer.
     * @return int Nombre d'envois inscrits.
     */
    public static function remind(\stdClass $campaign, array $sourcedefs): int {
        $now = time();
        $count = 0;
        foreach ($sourcedefs as $sourcedef) {
            foreach (sourcedef_manager::depositors($sourcedef) as $userid) {
                $count += (int) self::queue($campaign, self::TYPE_MANUAL, (int) $sourcedef->id, $userid, $now);
            }
        }
        journal::add($campaign->oseid, $campaign->id, 'sources_reminded', 'campaign', $campaign->id, [
            'sources' => array_values(array_map('intval', array_column($sourcedefs, 'id'))), 'count' => $count]);
        self::send_queued((int) $campaign->id);
        return $count;
    }

    /**
     * Expédie les envois en attente. Chaque envoi est relu sous verrou : il ne part qu'une fois.
     * Sans liste d'identifiants, c'est toute la file : réservé à la tâche planifiée.
     *
     * @param int $campaignid Campagne, ou 0 pour toutes.
     * @param int[]|null $ids Envois à expédier, ou null pour tous ceux en attente.
     * @return int Nombre de courriels expédiés.
     */
    public static function send_pending(int $campaignid = 0, ?array $ids = null): int {
        global $DB;

        if ($ids === []) {
            return 0;
        }
        $select = 'status = :status';
        $params = ['status' => self::STATUS_PENDING];
        if ($campaignid) {
            $select .= ' AND campaignid = :campaignid';
            $params['campaignid'] = $campaignid;
        }
        if ($ids !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_map('intval', $ids), SQL_PARAMS_NAMED, 'nid');
            $select .= " AND id $insql";
            $params += $inparams;
        }
        $factory = \core\lock\lock_config::get_lock_factory('mod_ose_notification');
        $sent = 0;
        foreach ($DB->get_records_select('ose_notification', $select, $params, 'id ASC') as $pending) {
            if (!$lock = $factory->get_lock('ose_send_' . $pending->id, 1)) {
                continue;
            }
            try {
                $notification = $DB->get_record('ose_notification', ['id' => $pending->id, 'status' => self::STATUS_PENDING]);
                if (!$notification) {
                    continue;
                }
                try {
                    $status = self::send($notification);
                } catch (\Throwable $error) {
                    // Un envoi qui échoue (texte, destinataire, passerelle) ne bloque pas la file :
                    // il compte comme une tentative et reste éligible jusqu'à la dernière.
                    debugging('mod_ose: notification ' . $notification->id . ' failed: ' . $error->getMessage(), DEBUG_DEVELOPER);
                    $status = $notification->attempts + 1 >= self::MAX_ATTEMPTS ? self::STATUS_SKIPPED : self::STATUS_PENDING;
                }
                $DB->update_record('ose_notification', (object) ['id' => $notification->id, 'status' => $status,
                    'attempts' => $notification->attempts + 1, 'timesent' => $status === self::STATUS_SENT ? time() : 0]);
                $sent += (int) ($status === self::STATUS_SENT);
            } finally {
                $lock->release();
            }
        }
        return $sent;
    }

    /**
     * Expédie les seuls envois inscrits par la requête en cours : l'agent qui soumet ou le
     * gestionnaire qui décide n'attend pas l'expédition de l'arriéré des autres, que la tâche
     * planifiée « send_notifications » reprend.
     *
     * @param int $campaignid Campagne.
     * @return int Nombre de courriels expédiés.
     */
    public static function send_queued(int $campaignid): int {
        $cache = self::queued_cache();
        $ids = (array) ($cache->get('ids') ?: []);
        $cache->delete('ids');
        return self::send_pending($campaignid, $ids);
    }

    /**
     * Envois inscrits par la requête en cours, dans un cache de requête que Moodle vide.
     *
     * @return \cache
     */
    private static function queued_cache(): \cache {
        return \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_ose', 'queuednotifications');
    }

    /**
     * Expédie un envoi.
     *
     * @param \stdClass $notification Envoi.
     * @return string Nouvel état de l'envoi.
     */
    private static function send(\stdClass $notification): string {
        global $DB;

        $user = $DB->get_record('user', ['id' => $notification->userid, 'deleted' => 0, 'suspended' => 0]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $notification->campaignid]);
        $cm = get_coursemodule_from_instance('ose', $notification->oseid);
        if (!$user || !$campaign || !$cm) {
            return self::STATUS_SKIPPED;
        }
        [$subject, $body, $url] = self::render($notification, $campaign, $user, $cm);

        $message = new \core\message\message();
        $message->component = 'mod_ose';
        $declaration = array_merge(
            self::DECLARATION_TYPES,
            [self::TYPE_REOPENED, self::TYPE_PLANGIVENBACK, self::TYPE_PLANREFUSED]
        );
        $message->name = in_array($notification->type, $declaration, true) ? 'declarationnotice' : 'depositnotice';
        if (in_array($notification->type, self::CONFIRM_TYPES, true)) {
            $message->name = 'confirmrequest';
        }
        if (in_array($notification->type, array_merge(self::INDIVIDUAL_TYPES, self::CLAIM_TYPES), true)) {
            $message->name = 'individualnotice';
        }
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html($body, false, false, true);
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = format_string($campaign->label);
        $message->courseid = $cm->course;
        if (message_send($message)) {
            return self::STATUS_SENT;
        }
        return $notification->attempts + 1 >= self::MAX_ATTEMPTS ? self::STATUS_SKIPPED : self::STATUS_PENDING;
    }

    /**
     * Compose un courriel dans la langue du destinataire.
     *
     * @param \stdClass $notification Envoi.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $user Destinataire.
     * @param \stdClass $cm Module de cours.
     * @return array [objet, corps, adresse de la page à ouvrir].
     */
    public static function render(\stdClass $notification, \stdClass $campaign, \stdClass $user, \stdClass $cm): array {
        global $DB;

        $params = ['id' => $cm->id, 'campaignid' => $campaign->id];
        $url = new \moodle_url('/mod/ose/deposits.php', $params);
        $values = ['firstname' => $user->firstname, 'lastname' => $user->lastname, 'campaign' => $campaign->label,
            'source' => '', 'sources' => '', 'duedate' => '', 'reason' => '', 'agent' => '', 'count' => '', 'question' => '',
            'retained' => '', 'obligation' => '', 'topay' => '', 'claimdue' => '', 'decision' => '', 'line' => ''];
        if (in_array($notification->type, self::DECLARATION_TYPES, true)) {
            return self::render_declaration($notification, $campaign, $user, $cm, $values);
        }
        if (in_array($notification->type, self::AGENT_TYPES, true)) {
            return self::render_agent($notification, $campaign, $user, $cm, $values);
        }
        if (in_array($notification->type, self::INDIVIDUAL_TYPES, true)) {
            $individual = $DB->get_record('ose_individual', ['id' => $notification->refkey]);
            $agent = $individual ? $DB->get_record('ose_agent', ['id' => $individual->agentid]) : null;
            $figures = $individual ? (array) json_decode((string) $individual->figures, true) : [];
            $values['agent'] = $agent ? trim($agent->firstname . ' ' . $agent->lastname) : '';
            foreach (['retained', 'obligation', 'topay'] as $name) {
                $values[$name] = isset($figures[$name]) ? format_float((float) $figures[$name], 2, true, true) : '–';
            }
            $values['claimdue'] = $individual && $individual->claimdue
                ? userdate($individual->claimdue, get_string('strftimedate', 'langconfig'), $user->timezone) : '';
            $url = new \moodle_url('/mod/ose/individual.php', ['id' => $cm->id, 'campaignid' => $campaign->id]
                + ($notification->type === self::TYPE_INDIVIDUALCOPY && $agent ? ['agentid' => $agent->id] : []));
            $values['url'] = $url->out(false);
            $template = self::template((int) $notification->oseid, $notification->type, $user->lang);
            $replace = [];
            foreach ($values as $name => $value) {
                $replace['{' . $name . '}'] = $value;
            }
            return [strtr($template->subject, $replace), strtr($template->body, $replace), $url];
        }
        if (in_array($notification->type, self::CONFIRM_TYPES, true)) {
            $request = $DB->get_record('ose_confirm_request', ['id' => $notification->refkey]);
            $agent = $request ? $DB->get_record('ose_agent', ['id' => $request->agentid]) : null;
            $values['agent'] = $agent ? trim($agent->firstname . ' ' . $agent->lastname) : '';
            $values['question'] = $request ? (string) $request->question : '';
            $values['count'] = (string) $notification->sourcedefid;
            $url = new \moodle_url('/mod/ose/confirm_answer.php', ['id' => $cm->id, 'requestid' => $notification->refkey]);
            $values['url'] = $url->out(false);
            $template = self::template((int) $notification->oseid, $notification->type, $user->lang);
            $replace = [];
            foreach ($values as $name => $value) {
                $replace['{' . $name . '}'] = $value;
            }
            return [strtr($template->subject, $replace), strtr($template->body, $replace), $url];
        }
        $line = static function (\stdClass $sourcedef) use ($user): string {
            if (!$sourcedef->duedate) {
                return $sourcedef->title;
            }
            $due = userdate($sourcedef->duedate, get_string('strftimedate', 'langconfig'), $user->timezone);
            return $sourcedef->title . ' (' . $due . ')';
        };
        if ($notification->sourcedefid && ($sourcedef = $DB->get_record('ose_source_def', ['id' => $notification->sourcedefid]))) {
            $values['source'] = $sourcedef->title;
            $values['sources'] = '- ' . $line($sourcedef);
            $values['duedate'] = $sourcedef->duedate
                ? userdate($sourcedef->duedate, get_string('strftimedate', 'langconfig'), $user->timezone) : '';
        } else {
            $mine = \mod_ose\local\responsibility::sources_to_deposit((int) $campaign->id, (int) $user->id);
            $values['sources'] = implode("\n", array_map(static function (\stdClass $sourcedef) use ($line): string {
                return '- ' . $line($sourcedef);
            }, $mine));
        }
        if (in_array($notification->type, [self::TYPE_REJECTED, self::TYPE_ACCEPTED], true)) {
            $batch = $DB->get_record('ose_source_batch', ['id' => $notification->refkey], 'id, rejectreason');
            if ($batch) {
                $values['reason'] = (string) $batch->rejectreason;
                $url = new \moodle_url('/mod/ose/batch.php', $params + ['batchid' => $batch->id]);
            }
        }
        $values['url'] = $url->out(false);

        $template = self::template((int) $notification->oseid, $notification->type, $user->lang);
        $replace = [];
        foreach ($values as $name => $value) {
            $replace['{' . $name . '}'] = $value;
        }
        return [strtr($template->subject, $replace), strtr($template->body, $replace), $url];
    }

    /**
     * Sujet et texte d'un courriel qui annonce à l'agent une décision prise sur son dossier :
     * réouverture, réponse ou décision d'appel, prévisionnel rendu ou ligne refusée. Le motif
     * saisi par le gestionnaire ou la direction est repris tel quel.
     *
     * @param \stdClass $notification Envoi.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $user Destinataire.
     * @param \stdClass $cm Module de cours.
     * @param array $values Variables communes.
     * @return array [sujet, texte, adresse].
     */
    private static function render_agent(
        \stdClass $notification,
        \stdClass $campaign,
        \stdClass $user,
        \stdClass $cm,
        array $values
    ): array {
        global $DB;

        $params = ['id' => $cm->id, 'campaignid' => $campaign->id];
        $url = new \moodle_url('/mod/ose/declaration.php', $params);
        switch ($notification->type) {
            case self::TYPE_REOPENED:
                $reopening = $DB->get_record('ose_reopening', ['campaignid' => $campaign->id, 'userid' => $user->id]);
                $values['reason'] = $reopening ? (string) $reopening->reason : '';
                $values['duedate'] = $reopening && $reopening->deadline
                    ? userdate((int) $reopening->deadline, get_string('strftimedate', 'langconfig'), $user->timezone) : '';
                break;
            case self::TYPE_CLAIMREPLY:
                $message = $DB->get_record('ose_claim_message', ['id' => $notification->refkey]);
                $values['reason'] = $message ? (string) $message->message : '';
                $url = new \moodle_url('/mod/ose/claim.php', $params + ['claimid' => $message ? $message->claimid : 0]);
                break;
            case self::TYPE_CLAIMDECIDED:
                $claim = $DB->get_record('ose_claim', ['id' => $notification->refkey]);
                $values['reason'] = $claim ? (string) $claim->decision : '';
                $values['decision'] = $claim ? get_string('claimstate_' . $claim->state, 'mod_ose') : '';
                $url = new \moodle_url('/mod/ose/claim.php', $params + ['claimid' => $notification->refkey]);
                break;
            case self::TYPE_PLANGIVENBACK:
                $entry = $DB->get_record('ose_log', ['id' => $notification->refkey]);
                $values['reason'] = $entry ? (string) (json_decode((string) $entry->detail, true)['reason'] ?? '') : '';
                $url = new \moodle_url('/mod/ose/plan.php', $params);
                break;
            case self::TYPE_PLANREFUSED:
                $line = $DB->get_record('ose_plan_line', ['id' => $notification->refkey]);
                $values['reason'] = $line ? (string) $line->reason : '';
                $data = $line ? array_filter(array_map('strval', (array) json_decode((string) $line->data, true)), 'strlen') : [];
                $values['line'] = implode(' · ', array_slice($data, 0, 3));
                $url = new \moodle_url('/mod/ose/plan.php', $params);
                break;
        }
        $values['url'] = $url->out(false);
        $template = self::template((int) $notification->oseid, $notification->type, $user->lang);
        $replace = [];
        foreach ($values as $name => $value) {
            $replace['{' . $name . '}'] = $value;
        }
        return [strtr($template->subject, $replace), strtr($template->body, $replace), $url];
    }

    /**
     * Sujet et texte d'un courriel de la déclaration.
     *
     * @param \stdClass $notification Envoi.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $user Destinataire.
     * @param \stdClass $cm Module de cours.
     * @param array $values Variables communes.
     * @return array [sujet, texte, adresse].
     */
    private static function render_declaration(
        \stdClass $notification,
        \stdClass $campaign,
        \stdClass $user,
        \stdClass $cm,
        array $values
    ): array {
        global $DB;

        $url = new \moodle_url('/mod/ose/declaration.php', ['id' => $cm->id]);
        $due = (int) $campaign->declarationsdue;
        if ($notification->type === self::TYPE_COMPLEMENT) {
            $agent = agent_manager::get_for_user((int) $campaign->id, (int) $user->id);
            $values['count'] = $agent ? (string) $DB->count_records('ose_line', ['campaignid' => $campaign->id,
                'agentid' => $agent->id, 'runid' => $notification->refkey, 'origin' => publisher::ORIGIN_ESTABLISHMENT]) : '';
        } else if (
            in_array(
                $notification->type,
                [self::TYPE_SUBMITTED, self::TYPE_DECLREMINDER, self::TYPE_DECLREMINDERCOPY],
                true
            )
        ) {
            $agent = $notification->type === self::TYPE_DECLREMINDERCOPY
                ? $DB->get_record('ose_agent', ['id' => $notification->refkey])
                : agent_manager::get_for_user((int) $campaign->id, (int) $user->id);
            $declaration = $agent ? declaration_manager::get((int) $campaign->id, (int) $agent->id) : null;
            $due = declaration_manager::due($campaign, $declaration);
            if ($notification->type === self::TYPE_SUBMITTED) {
                $values['count'] = $agent ? (string) $DB->count_records('ose_line', ['campaignid' => $campaign->id,
                    'agentid' => $agent->id]) : '';
            } else {
                $counts = $agent ? line_store::counts((int) $campaign->id, (int) $agent->id) : [];
                $values['count'] = (string) array_sum($counts);
            }
            if ($notification->type === self::TYPE_DECLREMINDERCOPY) {
                $url = new \moodle_url('/mod/ose/department.php', ['id' => $cm->id]);
            }
        } else {
            $agent = $DB->get_record('ose_agent', ['id' => $notification->refkey]);
            // Avant la publication (aperçu du courriel), les lignes sont encore celles du préremplissage.
            $count = $agent ? $DB->count_records('ose_line_initial', ['campaignid' => $campaign->id, 'agentid' => $agent->id]) : 0;
            if ($agent && !$count) {
                $count = $DB->count_records('ose_prefill_line', ['campaignid' => $campaign->id, 'agentid' => $agent->id]);
            }
            $values['count'] = $agent ? (string) $count : '';
        }
        $values['duedate'] = $due ? userdate($due, get_string('strftimedate', 'langconfig'), $user->timezone) : '';
        if ($notification->type === self::TYPE_PUBLISHEDCOPY) {
            $url = new \moodle_url('/mod/ose/department.php', ['id' => $cm->id]);
        }
        $values['agent'] = $agent ? trim($agent->firstname . ' ' . $agent->lastname) : '';
        $values['url'] = $url->out(false);
        $template = self::template((int) $notification->oseid, $notification->type, $user->lang);
        $replace = [];
        foreach ($values as $name => $value) {
            $replace['{' . $name . '}'] = $value;
        }
        return [strtr($template->subject, $replace), strtr($template->body, $replace), $url];
    }
}
