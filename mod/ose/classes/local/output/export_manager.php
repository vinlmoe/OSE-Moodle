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
     * Au-delà de ce délai, un export « en cours » est tenu pour interrompu : le processus qui le
     * faisait est mort (mémoire, délai d'exécution) sans pouvoir noter son échec. Délai
     * technique, sans lien avec le métier.
     */
    const STALE_AFTER = 6 * HOURSECS;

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
            'filename' => '', 'filesize' => 0, 'agents' => 0, 'userid' => $userid, 'timecreated' => time(), 'timefinished' => 0,
            'error' => null];
        $export->id = $DB->insert_record('ose_export', $export);
        $settings = new settings((int) $campaign->id);
        $threshold = (int) ($settings->number('seuil_export_differe') ?? 0);
        $agents = count(bilan::agents((int) $campaign->id, ['deptid' => $deptid]));
        if ($threshold > 0 && $agents > $threshold) {
            $task = new \mod_ose\task\generate_export();
            $task->set_custom_data(['exportid' => (int) $export->id]);
            $task->set_userid($userid);
            \core\task\manager::queue_adhoc_task($task);
            return $DB->get_record('ose_export', ['id' => $export->id]);
        }
        return self::run((int) $export->id);
    }

    /**
     * Fait un export.
     *
     * @param int $exportid Export.
     * @return \stdClass Export, prêt ou échoué.
     */
    public static function run(int $exportid): \stdClass {
        global $DB, $CFG;

        $export = $DB->get_record('ose_export', ['id' => $exportid], '*', MUST_EXIST);
        if ($export->state === self::STATE_DONE) {
            return $export;
        }
        $campaign = $DB->get_record('ose_campaign', ['id' => $export->campaignid], '*', MUST_EXIST);
        $DB->update_record('ose_export', (object) ['id' => $export->id, 'state' => self::STATE_RUNNING]);
        $dir = make_request_directory();
        try {
            $extension = in_array($export->kind, [self::KIND_ARCHIVE, self::KIND_EXTRACTS], true) ? 'zip' : 'xlsx';
            $path = $dir . '/export.' . $extension;
            switch ($export->kind) {
                case self::KIND_BILAN:
                    $sensitive = has_any_capability(
                        ['mod/ose:managehr', 'mod/ose:verify'],
                        campaign_manager::context((int) $campaign->oseid),
                        (int) $export->userid
                    );
                    $writer = new bilan_xlsx($campaign, (int) $export->deptid, $sensitive);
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
     * @return \stdClass[]
     */
    public static function list(int $campaignid, string $kind = ''): array {
        global $DB;

        self::expire_stale($campaignid);
        $params = ['campaignid' => $campaignid];
        if ($kind !== '') {
            $params['kind'] = $kind;
        }
        return $DB->get_records('ose_export', $params, 'timecreated DESC, id DESC');
    }

    /**
     * Note l'échec des exports restés « en cours » au-delà du délai : sans cela, ils restent
     * affichés en préparation pour toujours. Une tâche de fond qui reprend l'export le mène tout
     * de même à son terme.
     *
     * @param int $campaignid Campagne.
     * @param int|null $now Instant de référence.
     */
    public static function expire_stale(int $campaignid, ?int $now = null): void {
        global $DB;

        $now = $now ?? time();
        $DB->execute(
            'UPDATE {ose_export} SET state = :failed, error = :error, timefinished = :now
              WHERE campaignid = :campaignid AND state = :running AND timecreated < :limit',
            ['failed' => self::STATE_FAILED, 'error' => get_string('exportstale', 'mod_ose'), 'now' => $now,
                'campaignid' => $campaignid, 'running' => self::STATE_RUNNING, 'limit' => $now - self::STALE_AFTER]
        );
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
