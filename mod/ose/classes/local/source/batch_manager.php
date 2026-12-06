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
use mod_ose\local\config\config_manager;
use mod_ose\local\journal;
use mod_ose\local\notification\mailer;
use mod_ose\local\responsibility;

/**
 * Lots de dépôt d'une source attendue. Un lot suit le cycle brouillon → déposé → contrôlé →
 * accepté ou rejeté ; un nouveau dépôt remplace le précédent sans le supprimer.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class batch_manager {
    /** Brouillon : saisi ou lu, pas encore déposé. */
    const STATE_DRAFT = 'draft';
    /** Déposé : en attente d'analyse. */
    const STATE_SUBMITTED = 'submitted';
    /** Contrôlé : analysé, en attente de décision. */
    const STATE_CHECKED = 'checked';
    /** Accepté par le gestionnaire. */
    const STATE_ACCEPTED = 'accepted';
    /** Rejeté par le gestionnaire, avec un motif. */
    const STATE_REJECTED = 'rejected';
    /** Remplacé par un dépôt plus récent. */
    const STATE_REPLACED = 'replaced';

    /** Dépôt d'un fichier. */
    const ORIGIN_FILE = 'file';
    /** Saisie dans la grille en ligne. */
    const ORIGIN_GRID = 'grid';
    /** Lot créé par la synchronisation d'un connecteur. */
    const ORIGIN_CONNECTOR = 'connector';

    /** Zone de fichiers : le fichier déposé. */
    const AREA_FILE = 'batchfile';
    /** Zone de fichiers : les pièces jointes non structurées. */
    const AREA_ATTACHMENT = 'attachment';

    /**
     * Ouvre un brouillon pour une source attendue.
     *
     * @param \stdClass $sourcedef Source attendue.
     * @param int $userid Déposant.
     * @param string $origin Fichier ou grille.
     * @param string $filename Nom du fichier.
     * @return \stdClass Le lot.
     */
    public static function create_draft(\stdClass $sourcedef, int $userid, string $origin, string $filename = ''): \stdClass {
        global $DB;

        $now = time();
        $batch = (object) [
            'sourcedefid' => $sourcedef->id,
            'campaignid' => $sourcedef->campaignid,
            'userid' => $userid,
            'state' => self::STATE_DRAFT,
            'origin' => $origin,
            'filename' => \core_text::substr($filename, 0, 255),
            'content' => json_encode([]),
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $batch->id = $DB->insert_record('ose_source_batch', $batch);
        return $DB->get_record('ose_source_batch', ['id' => $batch->id], '*', MUST_EXIST);
    }

    /**
     * Brouillon de grille d'un déposant pour une source, s'il en a un.
     *
     * @param int $sourcedefid Source attendue.
     * @param int $userid Déposant.
     * @return \stdClass|null
     */
    public static function grid_draft(int $sourcedefid, int $userid): ?\stdClass {
        global $DB;

        $drafts = $DB->get_records('ose_source_batch', ['sourcedefid' => $sourcedefid, 'userid' => $userid,
            'state' => self::STATE_DRAFT, 'origin' => self::ORIGIN_GRID], 'id DESC', '*', 0, 1);
        return $drafts ? reset($drafts) : null;
    }

    /**
     * Enregistre les lignes d'un brouillon sans le déposer.
     *
     * @param \stdClass $batch Lot.
     * @param array $rows Lignes : ['line' => int, 'sheet' => string, 'data' => [champ => texte]].
     */
    public static function save_rows(\stdClass $batch, array $rows): void {
        global $DB;

        if ($batch->state !== self::STATE_DRAFT) {
            throw new \moodle_exception('error:batchstate', 'mod_ose');
        }
        $DB->update_record('ose_source_batch', (object) ['id' => $batch->id, 'timemodified' => time(),
            'content' => json_encode(array_values($rows), JSON_UNESCAPED_UNICODE)]);
    }

    /**
     * Dépose un brouillon : il remplace le dépôt précédent de la même source, puis il est analysé,
     * tout de suite ou par une tâche si le fichier est gros.
     *
     * @param int $batchid Lot.
     * @param array|null $rows Lignes à déposer ; nul pour déposer celles du brouillon.
     * @return \stdClass Le lot à jour.
     */
    public static function submit(int $batchid, ?array $rows = null): \stdClass {
        global $DB;

        $lock = self::lock($batchid);
        try {
            $batch = $DB->get_record('ose_source_batch', ['id' => $batchid], '*', MUST_EXIST);
            if ($batch->state !== self::STATE_DRAFT) {
                throw new \moodle_exception('error:batchstate', 'mod_ose');
            }
            $campaign = $DB->get_record('ose_campaign', ['id' => $batch->campaignid], '*', MUST_EXIST);
            campaign_manager::require_not_closed($campaign);
            $sourcedef = $DB->get_record('ose_source_def', ['id' => $batch->sourcedefid], '*', MUST_EXIST);
            $now = time();

            $transaction = $DB->start_delegated_transaction();
            // Le dépôt précédent reste en base avec ses lignes : il est seulement marqué remplacé.
            // Saisie par l'enseignant : seul son propre dépôt précédent est remplacé.
            [$insql, $params] = $DB->get_in_or_equal([self::STATE_SUBMITTED, self::STATE_CHECKED, self::STATE_ACCEPTED,
                self::STATE_REJECTED], SQL_PARAMS_NAMED);
            $own = '';
            if (sourcedef_manager::is_self($sourcedef)) {
                $own = ' AND userid = :userid';
                $params['userid'] = $batch->userid;
            }
            $DB->execute(
                "UPDATE {ose_source_batch} SET state = :replaced, replacedby = :newid, timemodified = :now
                  WHERE sourcedefid = :sourcedefid AND id <> :id AND state $insql$own",
                $params + ['replaced' => self::STATE_REPLACED, 'newid' => $batch->id, 'now' => $now,
                    'sourcedefid' => $batch->sourcedefid, 'id' => $batch->id]
            );
            $update = (object) ['id' => $batch->id, 'state' => self::STATE_SUBMITTED, 'timesubmitted' => $now,
                'timemodified' => $now];
            if ($rows !== null) {
                $update->content = json_encode(array_values($rows), JSON_UNESCAPED_UNICODE);
            }
            $DB->update_record('ose_source_batch', $update);
            journal::add($campaign->oseid, $campaign->id, 'batch_submitted', 'source_batch', $batch->id, [
                'sourcedefid' => (int) $batch->sourcedefid,
                'origin' => $batch->origin,
                'filename' => $batch->filename,
            ]);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        self::trigger('batch_submitted', $batch, $campaign);

        $count = count((array) json_decode((string) $DB->get_field('ose_source_batch', 'content', ['id' => $batchid]), true));
        if ($count > (int) get_config('mod_ose', 'analysisthreshold')) {
            // Gros fichier : l'analyse se fait hors de la page, et la tâche peut être rejouée sans dommage.
            $task = new \mod_ose\task\analyse_batch();
            $task->set_custom_data(['batchid' => $batchid]);
            $task->set_userid($batch->userid);
            \core\task\manager::queue_adhoc_task($task, true);
        } else {
            self::analyse($batchid);
        }
        return $DB->get_record('ose_source_batch', ['id' => $batchid], '*', MUST_EXIST);
    }

    /**
     * Analyse un lot déposé et écrit ses lignes. Rejouer l'analyse d'un lot déjà contrôlé ne fait rien.
     *
     * @param int $batchid Lot.
     * @return bool Vrai si l'analyse a eu lieu.
     */
    public static function analyse(int $batchid): bool {
        global $DB;

        $lock = self::lock($batchid);
        try {
            $batch = $DB->get_record('ose_source_batch', ['id' => $batchid]);
            if (!$batch || $batch->state !== self::STATE_SUBMITTED) {
                return false;
            }
            $campaign = $DB->get_record('ose_campaign', ['id' => $batch->campaignid], '*', MUST_EXIST);
            $now = time();

            $transaction = $DB->start_delegated_transaction();
            $summary = self::write_lines($batch, $campaign);
            $DB->update_record('ose_source_batch', (object) ['id' => $batch->id, 'state' => self::STATE_CHECKED,
                'report' => json_encode($summary), 'timeanalysed' => $now, 'timemodified' => $now]);
            journal::add($campaign->oseid, $campaign->id, 'batch_checked', 'source_batch', $batch->id, ['summary' => $summary]);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        self::trigger('batch_checked', $batch, $campaign);
        $sourcedef = $DB->get_record('ose_source_def', ['id' => $batch->sourcedefid]);
        if ($sourcedef && sourcedef_manager::is_self($sourcedef) && self::clean($summary)) {
            // Saisie par l'enseignant sans anomalie : acceptée d'office, sans attendre le gestionnaire.
            $batch = self::move($batchid, self::STATE_ACCEPTED, ['decidedby' => 0, 'timedecided' => time()]);
            self::decided($batch, 'batch_accepted', mailer::TYPE_ACCEPTED);
        }
        return true;
    }

    /**
     * Un rapport d'analyse est-il sans anomalie ni ligne à rapprocher ?
     *
     * @param array $summary Compteurs de l'analyse.
     * @return bool
     */
    public static function clean(array $summary): bool {
        $statuses = [analyser::STATUS_ANOMALY, analyser::STATUS_UNMATCHED, analyser::STATUS_EXTERNAL, analyser::STATUS_TOCHECK];
        foreach ($statuses as $status) {
            if (!empty($summary[$status])) {
                return false;
            }
        }
        return !empty($summary[analyser::STATUS_OK]);
    }

    /**
     * Analyse le contenu d'un lot et réécrit ses lignes, réattributions comprises.
     *
     * @param \stdClass $batch Lot.
     * @param \stdClass $campaign Campagne.
     * @return int[] Compteurs du rapport.
     */
    private static function write_lines(\stdClass $batch, \stdClass $campaign): array {
        global $DB;

        $sourcedef = $DB->get_record('ose_source_def', ['id' => $batch->sourcedefid], '*', MUST_EXIST);
        $type = source_type::create($sourcedef->sourcetype, config_manager::content($campaign->id), (int) $campaign->id);
        $rows = (array) json_decode((string) $batch->content, true);
        $reassigns = line_reassigner::for_source((int) $sourcedef->id);
        $lines = (new analyser($campaign, $type, $reassigns))->analyse($rows, 'batch:' . $batch->id . ':');
        if (sourcedef_manager::is_self($sourcedef)) {
            $lines = self::self_lines($sourcedef, (int) $batch->userid, $lines);
        }
        $DB->delete_records('ose_source_line', ['batchid' => $batch->id]);
        $now = time();
        $records = [];
        foreach ($lines as $line) {
            $records[] = (object) [
                'batchid' => $batch->id,
                'campaignid' => $campaign->id,
                'sourcetype' => $sourcedef->sourcetype,
                'sheet' => \core_text::substr($line['sheet'], 0, 100),
                'linenum' => $line['line'],
                'agentid' => $line['agentid'],
                'rawname' => \core_text::substr($line['rawname'], 0, 255),
                'status' => $line['status'],
                'outofperiod' => $line['outofperiod'],
                'nodate' => $line['nodate'],
                'cointervention' => $line['cointervention'],
                'linedate' => $line['linedate'],
                'data' => json_encode($line['data'], JSON_UNESCAPED_UNICODE),
                'messages' => implode("\n", $line['messages']),
                'reassignid' => $line['reassignid'],
                'timecreated' => $now,
            ];
        }
        $DB->insert_records('ose_source_line', $records);
        return analyser::summary($rows, $lines);
    }

    /**
     * Saisie par l'enseignant : chaque ligne est la sienne, et doit entrer dans les restrictions.
     *
     * @param \stdClass $sourcedef Source attendue.
     * @param int $userid Déposant.
     * @param array $lines Lignes analysées.
     * @return array Lignes corrigées.
     */
    public static function self_lines(\stdClass $sourcedef, int $userid, array $lines): array {
        $agent = sourcedef_manager::self_agent((int) $sourcedef->campaignid, $userid);
        $restrictions = sourcedef_manager::restrictions($sourcedef);
        foreach ($lines as &$line) {
            if ($line['status'] === analyser::STATUS_IGNORED) {
                continue;
            }
            if (!$agent) {
                $line['agentid'] = null;
                $line['status'] = analyser::STATUS_ANOMALY;
                $line['messages'] = [get_string('selfnoagent', 'mod_ose')];
                continue;
            }
            $tocheck = [analyser::STATUS_UNMATCHED, analyser::STATUS_EXTERNAL, analyser::STATUS_TOCHECK];
            if (in_array($line['status'], $tocheck, true)) {
                // Le nom saisi ne compte pas : la ligne est celle du déposant.
                $line['status'] = analyser::STATUS_OK;
                $line['messages'] = [];
            }
            $line['agentid'] = (int) $agent->id;
            $line['rawname'] = $agent->lastname . ' ' . $agent->firstname;
            foreach (sourcedef_manager::outside($restrictions, (array) $line['data']) as $field) {
                $line['status'] = analyser::STATUS_ANOMALY;
                $line['messages'][] = get_string('selfoutside', 'mod_ose', (object) ['field' => $field,
                    'values' => implode(' ; ', $restrictions[$field])]);
            }
        }
        return $lines;
    }

    /**
     * Réécrit les lignes d'un lot en vigueur sans changer son état : après une réattribution ou
     * son annulation. Un lot accepté reste accepté.
     *
     * @param int $batchid Lot.
     */
    public static function relines(int $batchid): void {
        global $DB;

        $lock = self::lock($batchid);
        try {
            $batch = $DB->get_record('ose_source_batch', ['id' => $batchid], '*', MUST_EXIST);
            if (in_array($batch->state, [self::STATE_DRAFT, self::STATE_SUBMITTED, self::STATE_REPLACED], true)) {
                return;
            }
            $campaign = $DB->get_record('ose_campaign', ['id' => $batch->campaignid], '*', MUST_EXIST);
            $transaction = $DB->start_delegated_transaction();
            $summary = self::write_lines($batch, $campaign);
            $DB->update_record('ose_source_batch', (object) ['id' => $batch->id, 'report' => json_encode($summary),
                'timemodified' => time()]);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
    }

    /**
     * Refait l'analyse d'un lot contrôlé, par exemple après le rapprochement de ses noms.
     *
     * @param int $batchid Lot.
     */
    public static function reanalyse(int $batchid): void {
        self::move($batchid, self::STATE_SUBMITTED, []);
        self::analyse($batchid);
    }

    /**
     * Accepte un lot contrôlé.
     *
     * @param int $batchid Lot.
     * @return \stdClass Le lot à jour.
     */
    public static function accept(int $batchid): \stdClass {
        global $USER;

        $batch = self::move($batchid, self::STATE_ACCEPTED, ['decidedby' => $USER->id, 'timedecided' => time()]);
        self::decided($batch, 'batch_accepted', mailer::TYPE_ACCEPTED);
        return $batch;
    }

    /**
     * Rejette un lot contrôlé.
     *
     * @param int $batchid Lot.
     * @param string $reason Motif, obligatoire.
     * @return \stdClass Le lot à jour.
     */
    public static function reject(int $batchid, string $reason): \stdClass {
        global $USER;

        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $batch = self::move($batchid, self::STATE_REJECTED, ['decidedby' => $USER->id, 'timedecided' => time(),
            'rejectreason' => $reason]);
        self::decided($batch, 'batch_rejected', mailer::TYPE_REJECTED);
        return $batch;
    }

    /**
     * Fait quitter l'état « contrôlé » à un lot. La mise à jour porte sur cet état : de deux
     * décisions simultanées, une seule passe, l'autre est refusée.
     *
     * @param int $batchid Lot.
     * @param string $to Nouvel état.
     * @param array $fields Autres champs à écrire.
     * @return \stdClass Le lot à jour.
     */
    private static function move(int $batchid, string $to, array $fields): \stdClass {
        global $DB;

        $lock = self::lock($batchid);
        try {
            $batch = $DB->get_record('ose_source_batch', ['id' => $batchid], '*', MUST_EXIST);
            campaign_manager::require_not_closed($DB->get_record('ose_campaign', ['id' => $batch->campaignid], '*', MUST_EXIST));
            if ($batch->state !== self::STATE_CHECKED) {
                throw new \moodle_exception('error:batchstatechanged', 'mod_ose');
            }
            $sets = [];
            $params = ['id' => $batchid, 'checked' => self::STATE_CHECKED];
            foreach ($fields + ['state' => $to, 'timemodified' => time()] as $field => $value) {
                $sets[] = "$field = :$field";
                $params[$field] = $value;
            }
            $DB->execute('UPDATE {ose_source_batch} SET ' . implode(', ', $sets) . ' WHERE id = :id AND state = :checked', $params);
        } finally {
            $lock->release();
        }
        return $DB->get_record('ose_source_batch', ['id' => $batchid], '*', MUST_EXIST);
    }

    /**
     * Suites d'une décision : journal, événement, courriel au déposant.
     *
     * @param \stdClass $batch Lot décidé.
     * @param string $action Action du journal, qui nomme aussi l'événement.
     * @param string $mailtype Courriel à envoyer.
     */
    private static function decided(\stdClass $batch, string $action, string $mailtype): void {
        global $DB;

        $campaign = $DB->get_record('ose_campaign', ['id' => $batch->campaignid], '*', MUST_EXIST);
        journal::add($campaign->oseid, $campaign->id, $action, 'source_batch', $batch->id, [
            'sourcedefid' => (int) $batch->sourcedefid,
            'reason' => (string) $batch->rejectreason,
        ]);
        self::trigger($action, $batch, $campaign);
        if ($batch->origin === self::ORIGIN_CONNECTOR) {
            // Personne n'a déposé ce lot : il n'y a personne à prévenir de la décision.
            return;
        }
        mailer::queue($campaign, $mailtype, (int) $batch->sourcedefid, (int) $batch->userid, (int) $batch->id);
        mailer::send_pending((int) $campaign->id);
    }

    /**
     * Supprime un brouillon et ses fichiers. Un lot déposé ne se supprime pas.
     *
     * @param \stdClass $batch Lot.
     * @param \context_module $context Contexte du module.
     */
    public static function delete_draft(\stdClass $batch, \context_module $context): void {
        global $DB;

        if ($batch->state !== self::STATE_DRAFT) {
            throw new \moodle_exception('error:batchstate', 'mod_ose');
        }
        $storage = get_file_storage();
        foreach ([self::AREA_FILE, self::AREA_ATTACHMENT] as $area) {
            $storage->delete_area_files($context->id, 'mod_ose', $area, $batch->id);
        }
        $DB->delete_records('ose_source_batch', ['id' => $batch->id, 'state' => self::STATE_DRAFT]);
    }

    /**
     * Dépôt en vigueur d'une source : le dernier lot déposé, qu'il soit en attente, contrôlé,
     * accepté ou rejeté.
     *
     * @param int $sourcedefid Source attendue.
     * @return \stdClass|null
     */
    public static function current(int $sourcedefid): ?\stdClass {
        $current = self::current_for([$sourcedefid]);
        return $current[$sourcedefid] ?? null;
    }

    /**
     * Dépôts en vigueur de plusieurs sources.
     *
     * @param int[] $sourcedefids Sources attendues.
     * @return \stdClass[] Source attendue => lot (sans son contenu).
     */
    public static function current_for(array $sourcedefids): array {
        global $DB;

        if (!$sourcedefids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($sourcedefids, SQL_PARAMS_NAMED);
        $fields = 'id, sourcedefid, campaignid, userid, state, origin, filename, report, rejectreason, replacedby, decidedby,
            timedecided, timesubmitted, timeanalysed, timecreated, timemodified';
        $batches = $DB->get_records_select(
            'ose_source_batch',
            "sourcedefid $insql AND state NOT IN (:draft, :replaced)",
            $params + ['draft' => self::STATE_DRAFT, 'replaced' => self::STATE_REPLACED],
            'id ASC',
            $fields
        );
        $current = [];
        foreach ($batches as $batch) {
            $current[$batch->sourcedefid] = $batch;
        }
        return $current;
    }

    /**
     * Lot en vigueur d'un déposant pour une source.
     *
     * @param int $sourcedefid Source attendue.
     * @param int $userid Déposant.
     * @return \stdClass|null
     */
    public static function current_own(int $sourcedefid, int $userid): ?\stdClass {
        global $DB;

        $batches = $DB->get_records_select(
            'ose_source_batch',
            'sourcedefid = :sourcedefid AND userid = :userid AND state NOT IN (:draft, :replaced)',
            ['sourcedefid' => $sourcedefid, 'userid' => $userid, 'draft' => self::STATE_DRAFT, 'replaced' => self::STATE_REPLACED],
            'id DESC',
            'id, sourcedefid, campaignid, userid, state, origin, filename, report, rejectreason, replacedby, decidedby,
                timedecided, timesubmitted, timeanalysed, timecreated, timemodified',
            0,
            1
        );
        return $batches ? reset($batches) : null;
    }

    /**
     * Lots en vigueur de sources attendues : un par source, un par enseignant pour une source
     * saisie par l'enseignant.
     *
     * @param int[] $sourcedefids Sources attendues.
     * @return \stdClass[] Lots, dans l'ordre des identifiants.
     */
    public static function current_batches(array $sourcedefids): array {
        global $DB;

        if (!$sourcedefids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($sourcedefids, SQL_PARAMS_NAMED);
        $self = $DB->get_records_select_menu('ose_source_def', "id $insql", $params, '', 'id, selfdeposit');
        $batches = $DB->get_records_select(
            'ose_source_batch',
            "sourcedefid $insql AND state NOT IN (:draft, :replaced)",
            $params + ['draft' => self::STATE_DRAFT, 'replaced' => self::STATE_REPLACED],
            'id ASC',
            'id, sourcedefid, campaignid, userid, state, origin, filename, replacedby, timedecided'
        );
        $current = [];
        foreach ($batches as $batch) {
            $owner = !empty($self[$batch->sourcedefid]) ? (int) $batch->userid : 0;
            $current[$batch->sourcedefid . ':' . $owner] = $batch;
        }
        return array_values($current);
    }

    /**
     * Dépôt contrôlé suivant, qui attend la décision du gestionnaire : celui qui suit le dépôt
     * courant, ou le premier de la file quand le courant est le dernier.
     *
     * @param int $campaignid Campagne.
     * @param int $after Dépôt courant, exclu.
     * @return int|null Identifiant du dépôt, null si aucun autre n'attend.
     */
    public static function next_to_check(int $campaignid, int $after): ?int {
        global $DB;

        $ids = array_map('intval', $DB->get_fieldset_select(
            'ose_source_batch',
            'id',
            'campaignid = :campaignid AND state = :state AND id <> :after',
            ['campaignid' => $campaignid, 'state' => self::STATE_CHECKED, 'after' => $after]
        ));
        if (!$ids) {
            return null;
        }
        sort($ids);
        foreach ($ids as $id) {
            if ($id > $after) {
                return $id;
            }
        }
        return $ids[0];
    }

    /**
     * Tous les dépôts d'une source, du plus récent au plus ancien, brouillons exclus.
     *
     * @param int $sourcedefid Source attendue.
     * @return \stdClass[]
     */
    public static function history(int $sourcedefid): array {
        global $DB;

        return $DB->get_records_select(
            'ose_source_batch',
            'sourcedefid = :sourcedefid AND state <> :draft',
            ['sourcedefid' => $sourcedefid, 'draft' => self::STATE_DRAFT],
            'id DESC',
            'id, sourcedefid, userid, state, origin, filename, timesubmitted, timedecided, replacedby'
        );
    }

    /**
     * Vrai si l'utilisateur peut lire un lot et télécharger ses fichiers : le gestionnaire des
     * sources, et les déposants désignés pour cette source. Le déposant d'une autre source ne
     * le peut pas.
     *
     * @param \context_module $context Contexte du module.
     * @param \stdClass $batch Lot.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_view(\context_module $context, \stdClass $batch, int $userid): bool {
        global $DB;

        if (has_capability('mod/ose:managesources', $context, $userid)) {
            return true;
        }
        $sourcedef = $DB->get_record('ose_source_def', ['id' => $batch->sourcedefid]);
        if ($sourcedef && sourcedef_manager::is_self($sourcedef) && (int) $batch->userid !== $userid) {
            return false;
        }
        return $sourcedef && responsibility::can_deposit($context, $sourcedef, $userid);
    }

    /**
     * Vrai si l'utilisateur peut déposer pour une source : le déposant désigné pendant la
     * collecte, le gestionnaire des sources tant que la campagne n'est pas clôturée.
     *
     * @param \context_module $context Contexte du module.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $sourcedef Source attendue.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_deposit(\context_module $context, \stdClass $campaign, \stdClass $sourcedef, int $userid): bool {
        if ($campaign->state === campaign_manager::STATE_CLOTUREE) {
            return false;
        }
        if (has_capability('mod/ose:managesources', $context, $userid)) {
            return true;
        }
        return $campaign->state === campaign_manager::STATE_COLLECTE && responsibility::can_deposit($context, $sourcedef, $userid);
    }

    /**
     * Verrou d'un lot.
     *
     * @param int $batchid Lot.
     * @return \core\lock\lock
     */
    private static function lock(int $batchid): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_batch')->get_lock('ose_batch_' . $batchid, 10);
        if (!$lock) {
            throw new \moodle_exception('error:locktimeout', 'mod_ose');
        }
        return $lock;
    }

    /**
     * Déclenche l'événement d'un lot.
     *
     * @param string $name Nom court de l'événement.
     * @param \stdClass $batch Lot.
     * @param \stdClass $campaign Campagne.
     */
    private static function trigger(string $name, \stdClass $batch, \stdClass $campaign): void {
        $class = '\\mod_ose\\event\\' . $name;
        $class::create([
            'objectid' => $batch->id,
            'context' => campaign_manager::context($campaign->oseid),
            'relateduserid' => $batch->userid,
            'other' => ['label' => $campaign->label, 'sourcedefid' => (int) $batch->sourcedefid],
        ])->trigger();
    }
}
