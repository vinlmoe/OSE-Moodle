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
use mod_ose\local\prefill\settings;

/**
 * Exports des sorties : bilan de paiement, extrait CNECA, archive des tableaux CNECA, extraits
 * annuels HTML des enseignants-chercheurs.
 *
 * Chaque export est un fichier horodaté de la zone « export », rattaché à son enregistrement
 * (ose_export) ; il n'est jamais écrasé. Au-delà d'un nombre d'agents (variable
 * « seuil_export_differe »), il est préparé par une tâche ad hoc.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_manager {
    /** Zone de fichiers des exports. */
    const AREA = 'export';

    /** Bilan de paiement. */
    const KIND_BILAN = 'bilan';

    /** Extrait CNECA (xlsx). */
    const KIND_CNECA = 'cneca';

    /** Archive des tableaux CNECA individuels (zip de PDF). */
    const KIND_ARCHIVE = 'cnecaarchive';

    /** Extraits annuels HTML des enseignants-chercheurs (zip). */
    const KIND_EXTRACTS = 'extracts';

    /** Sortes d'export. */
    const KINDS = [self::KIND_BILAN, self::KIND_CNECA, self::KIND_ARCHIVE, self::KIND_EXTRACTS];

    /** En attente de la tâche de fond. */
    const STATE_PENDING = 'pending';

    /** En cours. */
    const STATE_RUNNING = 'running';

    /** Prêt. */
    const STATE_DONE = 'done';

    /** Échoué. */
    const STATE_FAILED = 'failed';

    /**
     * Demande un export : il est fait aussitôt, ou confié à une tâche de fond au-delà du seuil.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $kind Sorte.
     * @param int $deptid Département, 0 pour l'établissement.
     * @param int $userid Demandeur.
     * @return \stdClass Export.
     */
    public static function request(\stdClass $campaign, string $kind, int $deptid, int $userid): \stdClass {
        global $DB;

        if (!in_array($kind, self::KINDS, true)) {
            throw new \moodle_exception('error:exportkind', 'mod_ose');
        }
        $export = (object) ['campaignid' => $campaign->id, 'kind' => $kind, 'deptid' => $deptid, 'state' => self::STATE_PENDING,
            'filename' => '', 'filesize' => 0, 'agents' => 0, 'userid' => $userid, 'timecreated' => time(), 'timestarted' => 0,
            'timefinished' => 0, 'error' => null];
        $export->id = $DB->insert_record('ose_export', $export);
        return self::dispatch($campaign, $export, $userid);
    }

    /**
     * Fait l'export aussitôt, ou le confie à une tâche de fond au-delà du seuil (et toujours pour
     * les archives).
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $export Export en attente.
     * @param int $userid Demandeur.
     * @return \stdClass Export.
     */
    private static function dispatch(\stdClass $campaign, \stdClass $export, int $userid): \stdClass {
        global $DB;

        $settings = new settings((int) $campaign->id);
        $threshold = (int) ($settings->number('seuil_export_differe') ?? 0);
        $agents = count(bilan::agents((int) $campaign->id, ['deptid' => (int) $export->deptid]));
        // Une archive de PDF ou d'extraits coûte une page par agent : toujours en tâche de fond,
        // quel que soit le seuil, pour ne pas tenir la requête le temps de la produire.
        $heavy = in_array($export->kind, [self::KIND_ARCHIVE, self::KIND_EXTRACTS], true);
        if ($heavy || ($threshold > 0 && $agents > $threshold)) {
            $task = new \mod_ose\task\generate_export();
            $task->set_custom_data(['exportid' => (int) $export->id]);
            $task->set_userid($userid);
            \core\task\manager::queue_adhoc_task($task);
            return $DB->get_record('ose_export', ['id' => $export->id]);
        }
        return self::run((int) $export->id);
    }

    /**
     * Relance un export échoué : il repart en attente avec le même numéro, la même sorte et le
     * même périmètre, puis suit le même chemin qu'une demande.
     *
     * @param int $exportid Export.
     * @param int $userid Personne qui relance.
     * @return \stdClass Export.
     */
    public static function retry(int $exportid, int $userid): \stdClass {
        global $DB;

        $export = $DB->get_record('ose_export', ['id' => $exportid], '*', MUST_EXIST);
        // Deux personnes peuvent relancer le même export depuis deux pages ouvertes : seule
        // la première, qui le trouve encore échoué, le remet en attente.
        $DB->execute(
            "UPDATE {ose_export} SET state = :pending, error = NULL, timestarted = 0, timefinished = 0
              WHERE id = :id AND state = :failed",
            ['pending' => self::STATE_PENDING, 'id' => $exportid, 'failed' => self::STATE_FAILED]
        );
        $current = $DB->get_record('ose_export', ['id' => $exportid], '*', MUST_EXIST);
        if ($export->state !== self::STATE_FAILED || $current->state !== self::STATE_PENDING) {
            throw new \moodle_exception('error:exportnotfailed', 'mod_ose');
        }
        $campaign = $DB->get_record('ose_campaign', ['id' => $current->campaignid], '*', MUST_EXIST);
        return self::dispatch($campaign, $current, $userid);
    }

    /**
     * Déclare échoués les exports restés en attente ou en cours au-delà du délai réglé
     * (mod_ose/exporttimeout, en minutes) : la tâche qui les préparait s'est arrêtée sans rien
     * écrire, et l'export resterait sinon « en cours » pour toujours. Le délai d'un export en
     * cours compte depuis son début, celui d'un export en attente depuis sa demande.
     *
     * @param int $now Instant de référence.
     * @return int Nombre d'exports déclarés échoués.
     */
    public static function fail_stale(int $now): int {
        global $DB;

        $minutes = (int) get_config('mod_ose', 'exporttimeout');
        if ($minutes <= 0) {
            return 0;
        }
        $limit = $now - $minutes * MINSECS;
        $select = "(state = :running AND timestarted > 0 AND timestarted < :limit1)
                   OR (state = :pending AND timecreated < :limit2)";
        $params = ['running' => self::STATE_RUNNING, 'pending' => self::STATE_PENDING, 'limit1' => $limit, 'limit2' => $limit];
        $ids = $DB->get_fieldset_select('ose_export', 'id', $select, $params);
        if (!$ids) {
            return 0;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ex');
        // La condition d'état est reprise : un export terminé entre-temps n'est pas déclaré échoué.
        $DB->execute(
            "UPDATE {ose_export} SET state = :failed, error = :error, timefinished = :now
              WHERE id $insql AND ($select)",
            $inparams + $params + ['failed' => self::STATE_FAILED, 'now' => $now,
                'error' => get_string('exporttimedout', 'mod_ose', $minutes)]
        );
        return count($ids);
    }

    /**
     * Purge les exports terminés ou échoués plus anciens que la durée de conservation réglée
     * (mod_ose/exportretentiondays) : enregistrement et fichier. Les éditions CNECA, qui portent
     * les codes de vérification, sont dans une autre zone et ne sont jamais purgées ici.
     * Interrompue, la purge reprend où elle s'était arrêtée : chaque export est supprimé avec
     * son fichier dans une même transaction.
     *
     * @param int $now Instant de référence.
     * @return int Nombre d'exports purgés.
     */
    public static function purge(int $now): int {
        global $DB;

        $days = (int) get_config('mod_ose', 'exportretentiondays');
        if ($days <= 0) {
            return 0;
        }
        [$statesql, $params] = $DB->get_in_or_equal([self::STATE_DONE, self::STATE_FAILED], SQL_PARAMS_NAMED, 'st');
        $params['limit'] = $now - $days * DAYSECS;
        $exports = $DB->get_records_sql(
            "SELECT e.id, c.oseid
               FROM {ose_export} e
               JOIN {ose_campaign} c ON c.id = e.campaignid
              WHERE e.state $statesql AND e.timecreated < :limit",
            $params
        );
        $storage = get_file_storage();
        foreach ($exports as $export) {
            $transaction = $DB->start_delegated_transaction();
            $context = campaign_manager::context((int) $export->oseid);
            $storage->delete_area_files($context->id, 'mod_ose', self::AREA, (int) $export->id);
            $DB->delete_records('ose_export', ['id' => $export->id]);
            $transaction->allow_commit();
        }
        return count($exports);
    }

    /**
     * Fait un export.
     *
     * @param int $exportid Export.
     * @return \stdClass Export, prêt ou échoué.
     */
    public static function run(int $exportid): \stdClass {
        global $DB;

        $export = $DB->get_record('ose_export', ['id' => $exportid], '*', MUST_EXIST);
        if ($export->state === self::STATE_DONE) {
            return $export;
        }
        // Une tâche relancée par le cron et une demande faite dans la page peuvent viser le même
        // export : le verrou garantit qu'un seul processus l'écrit.
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_export')->get_lock('export' . $exportid, 0);
        if (!$lock) {
            return $export;
        }
        try {
            return self::write((int) $export->id);
        } finally {
            $lock->release();
        }
    }

    /**
     * Écrit un export, sous verrou.
     *
     * @param int $exportid Export.
     * @return \stdClass Export, prêt ou échoué.
     */
    private static function write(int $exportid): \stdClass {
        global $DB, $CFG;

        // Relu sous verrou : un autre processus a pu le terminer entre-temps.
        $export = $DB->get_record('ose_export', ['id' => $exportid], '*', MUST_EXIST);
        if ($export->state === self::STATE_DONE) {
            return $export;
        }
        $campaign = $DB->get_record('ose_campaign', ['id' => $export->campaignid], '*', MUST_EXIST);
        $DB->update_record('ose_export', (object) ['id' => $export->id, 'state' => self::STATE_RUNNING, 'error' => null,
            'timestarted' => time()]);
        $dir = make_request_directory();
        try {
            $extension = in_array($export->kind, [self::KIND_ARCHIVE, self::KIND_EXTRACTS], true) ? 'zip' : 'xlsx';
            $path = $dir . '/export.' . $extension;
            switch ($export->kind) {
                case self::KIND_BILAN:
                    $writer = new bilan_xlsx($campaign, (int) $export->deptid);
                    $writer->write($path);
                    $count = $writer->count();
                    break;
                case self::KIND_CNECA:
                    $count = cneca_export::xlsx($campaign, (int) $export->deptid, $path);
                    break;
                case self::KIND_EXTRACTS:
                    $count = annual_extract::archive($campaign, (int) $export->deptid, $path, (int) $export->userid);
                    break;
                default:
                    $count = cneca_export::archive($campaign, (int) $export->deptid, $path, (int) $export->userid);
            }
            $filename = self::filename($campaign, $export, $extension);
            $context = campaign_manager::context((int) $campaign->oseid);
            $file = get_file_storage()->create_file_from_pathname([
                'contextid' => $context->id, 'component' => 'mod_ose', 'filearea' => self::AREA, 'itemid' => $export->id,
                'filepath' => '/', 'filename' => $filename, 'userid' => $export->userid,
            ], $path);
            $DB->update_record('ose_export', (object) ['id' => $export->id, 'state' => self::STATE_DONE, 'filename' => $filename,
                'filesize' => $file->get_filesize(), 'agents' => $count, 'timefinished' => time()]);
            \mod_ose\local\verification\verification_manager::trigger(
                \mod_ose\event\bilan_exported::class,
                $campaign,
                0,
                (int) $export->id,
                ['kind' => $export->kind, 'deptid' => (int) $export->deptid]
            );
        } catch (\Throwable $e) {
            $DB->update_record('ose_export', (object) ['id' => $export->id, 'state' => self::STATE_FAILED,
                'error' => $e->getMessage(), 'timefinished' => time()]);
            if (!empty($CFG->debugdeveloper) && (PHPUNIT_TEST || defined('BEHAT_SITE_RUNNING'))) {
                throw $e;
            }
        }
        return $DB->get_record('ose_export', ['id' => $export->id]);
    }

    /**
     * Nom du fichier : sorte, campagne, département, horodatage et numéro, pour ne jamais en
     * écraser un autre.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $export Export.
     * @param string $extension Extension.
     * @return string
     */
    private static function filename(\stdClass $campaign, \stdClass $export, string $extension): string {
        global $DB;

        $parts = [get_string('exportfile_' . $export->kind, 'mod_ose'), $campaign->label];
        if ($export->deptid) {
            $parts[] = (string) $DB->get_field('ose_dept', 'name', ['id' => $export->deptid]);
        }
        $parts[] = date('Ymd-His', (int) $export->timecreated);
        $parts[] = (string) $export->id;
        $name = clean_filename(implode('-', array_filter(array_map('trim', $parts), 'strlen')));
        return str_replace(' ', '_', $name) . '.' . $extension;
    }

    /**
     * Exports d'une campagne, les plus récents en tête.
     *
     * @param int $campaignid Campagne.
     * @param string $kind Sorte, vide pour toutes.
     * @param int $page Page.
     * @param int $perpage Lignes par page (0 : toutes).
     * @return \stdClass[]
     */
    public static function list(int $campaignid, string $kind = '', int $page = 0, int $perpage = 0): array {
        global $DB;

        $params = ['campaignid' => $campaignid];
        if ($kind !== '') {
            $params['kind'] = $kind;
        }
        return $DB->get_records('ose_export', $params, 'timecreated DESC, id DESC', '*', $page * $perpage, $perpage);
    }

    /**
     * Nombre d'exports d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return int
     */
    public static function count(int $campaignid): int {
        global $DB;

        return $DB->count_records('ose_export', ['campaignid' => $campaignid]);
    }

    /**
     * Adresse de téléchargement d'un export prêt.
     *
     * @param \context $context Contexte du module.
     * @param \stdClass $export Export.
     * @return \moodle_url|null
     */
    public static function url(\context $context, \stdClass $export): ?\moodle_url {
        if ($export->state !== self::STATE_DONE || $export->filename === '') {
            return null;
        }
        return \moodle_url::make_pluginfile_url($context->id, 'mod_ose', self::AREA, $export->id, '/', $export->filename, true);
    }

    /**
     * Un utilisateur peut-il télécharger un export ?
     *
     * @param \context $context Contexte du module.
     * @return bool
     */
    public static function can_download(\context $context): bool {
        return has_capability('mod/ose:export', $context);
    }
}
