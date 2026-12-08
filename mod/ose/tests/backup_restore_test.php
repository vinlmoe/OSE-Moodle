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

namespace mod_ose;

use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\decision_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\vocabulary;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests de l'aller-retour sauvegarde / restauration d'une activité qui porte deux campagnes.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \backup_ose_activity_structure_step
 * @covers    \restore_ose_activity_structure_step
 */
final class backup_restore_test extends \advanced_testcase {
    /** @var string[] Tables du préremplissage et de la publication. */
    const PREFILL_TABLES = ['ose_prefill_run', 'ose_line_key', 'ose_prefill_proposal', 'ose_prefill_line', 'ose_publication',
        'ose_line_initial', 'ose_line', 'ose_line_history', 'ose_declaration'];

    /** @var string[] Tables de la vérification. */
    const VERIFICATION_TABLES = ['ose_verif_agent', 'ose_verif_line', 'ose_verif_decision', 'ose_confirm_request',
        'ose_arbitration'];

    /** Tables des sorties, rattachées à une campagne. */
    const OUTPUT_TABLES = ['ose_individual', 'ose_claim', 'ose_cneca_edition', 'ose_cneca_fix'];

    /**
     * Sauvegarde un cours et le restaure dans un nouveau cours.
     *
     * @param \stdClass $course Cours à copier.
     * @param bool $userinfo Avec les données utilisateur.
     * @return int Identifiant du nouveau cours.
     */
    private function backup_and_restore(\stdClass $course, bool $userinfo): int {
        global $USER, $CFG;

        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        // Le dossier de la sauvegarde est gardé pour être restauré tel quel.
        $CFG->keeptempdirectoriesonbackup = true;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($userinfo);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Copie', 'copie' . $course->id, $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value($userinfo);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * Prépare une activité à deux campagnes, la seconde reprenant la première.
     *
     * @return array [cours, instance, agent].
     */
    private function prepare(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $agent = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course, 'name' => 'OSE']);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');

        $first = $generator->create_campaign($ose, ['label' => '2024-2025', 'state' => 'verification']);
        $dept = $generator->create_dept($first, ['name' => 'Clinique']);
        $generator->create_dept_head($dept, $agent->id);
        $generator->create_source_def($first, ['title' => 'Planning', 'deptid' => $dept->id]);
        $generator->create_source_def($first, ['title' => 'Missions', 'depositorid' => $agent->id]);
        \mod_ose\local\campaign_manager::reopen_declaration($first->id, $agent->id, time() + DAYSECS, 'Oubli');
        $first = $generator->transition($first, 'validee');
        \mod_ose\local\campaign_manager::forecast_transition($first->id, 'ferme', 'ouvert');
        $generator->create_campaign(
            $ose,
            ['label' => '2025-2026', 'previousid' => $first->id, 'state' => 'collecte'],
            ['departments', 'sourcedefs']
        );

        return [$course, $ose, $agent];
    }

    /**
     * Avec les données utilisateur : rien ne se perd, et la copie désigne ses propres objets.
     */
    public function test_roundtrip_with_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $newcourseid = $this->backup_and_restore($course, true);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertNotEquals($ose->id, $copy->id);
        $campaigns = $DB->get_records('ose_campaign', ['oseid' => $copy->id], 'startdate');
        $this->assertCount(2, $campaigns);
        [$first, $second] = array_values($campaigns);

        $this->assertSame('2024-2025', $first->label);
        $this->assertSame('validee', $first->state);
        $this->assertSame('ouvert', $first->forecaststate);
        $this->assertSame('collecte', $second->state);
        // La seconde campagne reprend la copie de la première, pas l'originale.
        $this->assertEquals($first->id, $second->previousid);

        foreach ([$first, $second] as $campaign) {
            $dept = $DB->get_record('ose_dept', ['campaignid' => $campaign->id], '*', MUST_EXIST);
            $this->assertTrue($DB->record_exists('ose_dept_head', ['deptid' => $dept->id, 'userid' => $agent->id]));
            $planning = $DB->get_record('ose_source_def', ['campaignid' => $campaign->id, 'title' => 'Planning'], '*', MUST_EXIST);
            $this->assertEquals($dept->id, $planning->deptid);
            $this->assertEquals($agent->id, $DB->get_field('ose_source_def', 'depositorid', ['campaignid' => $campaign->id,
                'title' => 'Missions']));
        }
        $this->assertTrue($DB->record_exists('ose_reopening', ['campaignid' => $first->id, 'userid' => $agent->id]));

        // Le journal suit, rattaché aux campagnes de la copie.
        $this->assertSame(
            $DB->count_records('ose_log', ['oseid' => $ose->id]),
            $DB->count_records('ose_log', ['oseid' => $copy->id])
        );
        $this->assertSame(0, $DB->count_records_select(
            'ose_log',
            'oseid = ? AND campaignid NOT IN (?, ?)',
            [$copy->id, $first->id, $second->id]
        ));

        // L'original n'a pas bougé.
        $this->assertSame(2, $DB->count_records('ose_campaign', ['oseid' => $ose->id]));
    }

    /**
     * Sans les données utilisateur : la structure seule, sans personne.
     */
    public function test_roundtrip_without_user_data(): void {
        global $DB;

        [$course] = $this->prepare();
        $newcourseid = $this->backup_and_restore($course, false);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaignids = $DB->get_fieldset_select('ose_campaign', 'id', 'oseid = ?', [$copy->id]);
        $this->assertCount(2, $campaignids);
        [$insql, $params] = $DB->get_in_or_equal($campaignids);

        $this->assertSame(2, $DB->count_records_select('ose_dept', "campaignid $insql", $params));
        $this->assertSame(4, $DB->count_records_select('ose_source_def', "campaignid $insql", $params));
        $this->assertSame(0, $DB->count_records_select('ose_source_def', "campaignid $insql AND depositorid IS NOT NULL", $params));
        $this->assertSame(0, $DB->count_records_select('ose_reopening', "campaignid $insql", $params));
        $this->assertSame(0, $DB->count_records('ose_log', ['oseid' => $copy->id]));
        $this->assertSame(0, $DB->count_records_select(
            'ose_dept_head',
            "deptid IN (SELECT id FROM {ose_dept} WHERE campaignid $insql)",
            $params
        ));
        $this->assertSame(0, $DB->count_records_select(
            'ose_campaign',
            "id $insql AND (stateuser <> 0 OR usermodified <> 0)",
            $params
        ));
    }

    /**
     * Ajoute les référentiels à la campagne en cours : agent, alias, nom en attente, paramétrage,
     * brouillon, import et correspondance de colonnes mémorisée.
     *
     * @param \stdClass $ose Instance du module.
     * @param \stdClass $agent Personne reliée à la fiche d'agent.
     * @return \stdClass La campagne.
     */
    private function add_referentials(\stdClass $ose, \stdClass $agent): \stdClass {
        global $DB, $USER;

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $ose->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $dept = $DB->get_record('ose_dept', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $sheet = $generator->create_agent($campaign, ['userid' => $agent->id, 'lastname' => 'Hébrard', 'firstname' => 'Élodie',
            'deptid' => $dept->id, 'onleave' => 1, 'leavestart' => 1000, 'leaveend' => 2000]);
        $matcher = new \mod_ose\local\matching\name_matcher($campaign->id);
        $matcher->set_alias('E. Hébrard', \mod_ose\local\matching\name_matcher::OUTCOME_AGENT, $sheet->id);
        $matcher->set_alias('Cabinet Extérieur', \mod_ose\local\matching\name_matcher::OUTCOME_EXTERNAL);
        $matcher->queue('Inconnu Total', 'Planning', 'L4');
        $generator->create_config($campaign);
        \mod_ose\local\config\config_manager::save_draft($campaign, $USER->id, $generator->config_fixture());
        $importer = \mod_ose\local\import\importer::create('sle');
        $text = "Code;Patronyme;Petit nom\nA001;HEBRARD;Elodie\n";
        $import = \mod_ose\local\import\preview::start(
            $campaign,
            $importer,
            'sle.csv',
            \mod_ose\local\import\table_reader::read_text($text)
        );
        $import = \mod_ose\local\import\preview::set_mapping($import, $importer, ['hrid' => 0, 'lastname' => 1, 'firstname' => 2]);
        \mod_ose\local\import\preview::confirm($import, $importer, $campaign);
        return $campaign;
    }

    /**
     * Référentiels avec les données utilisateur : agents, alias et noms en attente suivent, reliés
     * aux objets de la copie ; le paramétrage et la correspondance de colonnes aussi.
     */
    public function test_referentials_with_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $original = $this->add_referentials($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, true);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $sheet = $DB->get_record('ose_agent', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals($agent->id, $sheet->userid);
        $this->assertSame('Hébrard', $sheet->lastname);
        $this->assertEquals(1000, $sheet->leavestart);
        $this->assertEquals($DB->get_field('ose_dept', 'id', ['campaignid' => $campaign->id]), $sheet->deptid);

        $matcher = new \mod_ose\local\matching\name_matcher($campaign->id);
        $this->assertEquals($sheet->id, $matcher->match('E. Hébrard')->agentid);
        $this->assertSame(\mod_ose\local\matching\name_matcher::OUTCOME_EXTERNAL, $matcher->match('Cabinet Extérieur')->outcome);
        $this->assertTrue($DB->record_exists('ose_unmatched', ['campaignid' => $campaign->id, 'rawname' => 'Inconnu Total']));

        $this->assertSame(1, \mod_ose\local\config\config_manager::current_version($campaign->id));
        $this->assertSame(
            \mod_ose\local\config\config_manager::content($original->id),
            \mod_ose\local\config\config_manager::content($campaign->id)
        );
        $this->assertSame(
            $DB->get_field('ose_import_map', 'mapping', ['oseid' => $ose->id, 'importtype' => 'sle']),
            $DB->get_field('ose_import_map', 'mapping', ['oseid' => $copy->id, 'importtype' => 'sle'])
        );
        // Les fichiers déposés et les brouillons sont du travail en cours : ils ne sont pas sauvegardés.
        $this->assertSame(0, $DB->count_records('ose_import', ['oseid' => $copy->id]));
        $this->assertSame(0, $DB->count_records('ose_config_draft', ['campaignid' => $campaign->id]));
    }

    /**
     * Référentiels sans les données utilisateur : le paramétrage suit, aucune personne.
     */
    public function test_referentials_without_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $this->add_referentials($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, false);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $this->assertSame(1, \mod_ose\local\config\config_manager::current_version($campaign->id));
        $this->assertSame(1, $DB->count_records('ose_import_map', ['oseid' => $copy->id]));
        foreach (['ose_agent', 'ose_alias', 'ose_unmatched'] as $table) {
            $this->assertSame(0, $DB->count_records($table, ['campaignid' => $campaign->id]), $table);
        }
    }

    /**
     * Ajoute à la campagne en collecte deux dépôts successifs d'une source, un fichier, un texte de
     * courriel personnalisé et une correspondance de colonnes propre à la source.
     *
     * @param \stdClass $ose Instance du module.
     * @param \stdClass $agent Déposant.
     * @return \stdClass[] [campagne, source attendue, premier lot, second lot].
     */
    private function add_deposits(\stdClass $ose, \stdClass $agent): array {
        global $DB;

        $this->redirectMessages();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $this->add_referentials($ose, $agent);
        $sourcedef = $DB->get_record('ose_source_def', ['campaignid' => $campaign->id, 'title' => 'Missions'], '*', MUST_EXIST);
        // Règles de classement de l'emploi du temps, et état d'un connecteur.
        \mod_ose\local\connector\hp_rules::load_preset($campaign, '2025-2026');
        \mod_ose\local\connector\sync_manager::set_options((int) $campaign->id, 'hal', ['alwaysagents' => [1]]);
        $rows = [['meeting' => 'Réunion A', 'date' => '10/02/2026', 'duration' => '2', 'present' => 'Hébrard Élodie']];
        $first = $generator->create_batch($sourcedef, $rows, ['userid' => $agent->id]);
        \mod_ose\local\source\batch_manager::reject($first->id, 'Durée à vérifier');
        $second = $generator->create_batch($sourcedef, $rows, ['userid' => $agent->id]);
        // Une réattribution, ici une co-animation avec une collègue : elle suit avec ses lignes.
        $lineid = (int) $DB->get_field('ose_source_line', 'id', ['batchid' => $second->id]);
        $colleague = $generator->create_agent($campaign, ['lastname' => 'Vasseur', 'firstname' => 'Joséphine']);
        \mod_ose\local\source\line_reassigner::propose(
            \context_module::instance($ose->cmid),
            $campaign,
            [$lineid],
            [(int) $colleague->id],
            true,
            'Co-animation'
        );
        get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($ose->cmid)->id,
            'component' => 'mod_ose', 'filearea' => 'batchfile', 'itemid' => $second->id, 'filepath' => '/',
            'filename' => 'reunions.csv'], 'contenu');
        \mod_ose\local\notification\mailer::save_template($ose->id, 'reminder', 'Objet maison', 'Corps maison');
        $DB->insert_record('ose_import_map', (object) ['oseid' => $ose->id, 'timemodified' => time(),
            'importtype' => \mod_ose\local\source\source_importer::type_for($sourcedef->id), 'mapping' => '{"seance":"meeting"}']);
        return [$campaign, $sourcedef, $first, $second];
    }

    /**
     * Dépôts avec les données utilisateur : lots, lignes, fichiers et envois suivent, reliés aux
     * objets de la copie ; personne n'est prévenu une seconde fois.
     */
    public function test_deposits_with_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        [$original, $sourcedef] = $this->add_deposits($ose, $agent);
        $notified = $DB->count_records('ose_notification', ['campaignid' => $original->id]);
        $this->assertGreaterThanOrEqual(2, $notified);
        $newcourseid = $this->backup_and_restore($course, true);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $newdef = $DB->get_record('ose_source_def', ['campaignid' => $campaign->id, 'title' => 'Missions'], '*', MUST_EXIST);
        $batches = array_values($DB->get_records('ose_source_batch', ['campaignid' => $campaign->id], 'id'));
        $this->assertCount(2, $batches);
        $this->assertSame(['replaced', 'checked'], array_column($batches, 'state'));
        $this->assertEquals([$newdef->id, $newdef->id], array_column($batches, 'sourcedefid'));
        $this->assertEquals($agent->id, $batches[0]->userid);
        $this->assertEquals($batches[1]->id, $batches[0]->replacedby);
        $this->assertSame('Durée à vérifier', $batches[0]->rejectreason);

        $sheet = $DB->get_record('ose_agent', ['campaignid' => $campaign->id, 'lastname' => 'Hébrard'], '*', MUST_EXIST);
        $colleague = $DB->get_record('ose_agent', ['campaignid' => $campaign->id, 'lastname' => 'Vasseur'], '*', MUST_EXIST);
        $lines = array_values($DB->get_records('ose_source_line', ['batchid' => $batches[1]->id], 'id'));
        $this->assertCount(2, $lines);
        $this->assertEquals($sheet->id, $lines[0]->agentid);
        $this->assertEquals($campaign->id, $lines[0]->campaignid);
        $reassign = $DB->get_record('ose_line_reassign', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals([$newdef->id, $colleague->id], [$reassign->sourcedefid, $reassign->toagentid]);
        $this->assertEquals([null, $reassign->id], array_column($lines, 'reassignid'));
        $this->assertEquals([$sheet->id, $colleague->id], array_column($lines, 'agentid'));
        $proposal = $DB->get_record('ose_reassign_proposal', ['id' => $reassign->proposalid], '*', MUST_EXIST);
        $this->assertEquals([$campaign->id, 'accepted', $colleague->id], [$proposal->campaignid, $proposal->state,
            $proposal->toagentid]);

        $cm = get_coursemodule_from_instance('ose', $copy->id);
        $files = get_file_storage()->get_area_files(
            \context_module::instance($cm->id)->id,
            'mod_ose',
            'batchfile',
            $batches[1]->id,
            'filename',
            false
        );
        $this->assertSame(['reunions.csv'], array_values(array_map(static function (\stored_file $file): string {
            return $file->get_filename();
        }, $files)));

        $this->assertSame('Objet maison', \mod_ose\local\notification\mailer::template($copy->id, 'reminder')->subject);
        $this->assertSame('{"seance":"meeting"}', $DB->get_field('ose_import_map', 'mapping', ['oseid' => $copy->id,
            'importtype' => \mod_ose\local\source\source_importer::type_for($newdef->id)]));

        // Les envois déjà faits sont restaurés comme faits : l'ouverture n'est pas réannoncée.
        $this->assertSame($notified, $DB->count_records('ose_notification', ['campaignid' => $campaign->id]));
        $rejected = $DB->get_record('ose_notification', ['campaignid' => $campaign->id, 'type' => 'rejected'], '*', MUST_EXIST);
        $this->assertEquals($batches[0]->id, $rejected->refkey);
        $this->assertEquals($newdef->id, $rejected->sourcedefid);
        $this->assertSame(0, \mod_ose\local\notification\mailer::queue_opening($campaign));
    }

    /**
     * Dépôts sans les données utilisateur : ni lots, ni lignes, ni envois ; les textes de courriel
     * et la correspondance des colonnes suivent.
     */
    public function test_deposits_without_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $this->add_deposits($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, false);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $tables = ['ose_source_batch', 'ose_source_line', 'ose_notification', 'ose_line_reassign', 'ose_reassign_proposal'];
        foreach ($tables as $table) {
            $this->assertSame(0, $DB->count_records($table, ['campaignid' => $campaign->id]), $table);
        }
        $newdef = $DB->get_record('ose_source_def', ['campaignid' => $campaign->id, 'title' => 'Missions'], '*', MUST_EXIST);
        $this->assertTrue($DB->record_exists('ose_import_map', ['oseid' => $copy->id,
            'importtype' => \mod_ose\local\source\source_importer::type_for($newdef->id)]));
        $this->assertTrue(\mod_ose\local\notification\mailer::template($copy->id, 'reminder')->custom);

        // Les règles de classement sont du paramétrage : elles suivent, dans l'ordre. L'état des
        // connecteurs ne suit pas : une synchronisation le refait.
        $original = $DB->get_record('ose_campaign', ['oseid' => $ose->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $this->assertSame(
            \mod_ose\local\connector\hp_rules::export_json((int) $original->id),
            \mod_ose\local\connector\hp_rules::export_json((int) $campaign->id)
        );
        $this->assertGreaterThan(10, $DB->count_records('ose_hp_rule', ['campaignid' => $campaign->id]));
        $this->assertSame(0, $DB->count_records('ose_connector_state', ['campaignid' => $campaign->id]));
    }

    /**
     * Ajoute à la campagne en collecte un préremplissage publié pour une fiche : génération, clé
     * d'identifiant, proposition, ligne préremplie, publication, instantané initial et ligne de
     * travail.
     *
     * @param \stdClass $ose Instance du module.
     * @param \stdClass $agent Utilisateur qui génère et publie.
     * @return \stdClass La campagne.
     */
    private function add_prefill(\stdClass $ose, \stdClass $agent): \stdClass {
        global $DB;

        [$campaign, $sourcedef, , $batch] = $this->add_deposits($ose, $agent);
        $sheet = $DB->get_record('ose_agent', ['campaignid' => $campaign->id, 'lastname' => 'Hébrard'], '*', MUST_EXIST);
        $now = time();
        $stages = [['type' => 'source', 'sourcedefid' => (int) $sourcedef->id, 'batchid' => (int) $batch->id],
            ['type' => 'finish']];
        $runid = $DB->insert_record('ose_prefill_run', (object) ['campaignid' => $campaign->id, 'userid' => $agent->id,
            'state' => 'done', 'stages' => json_encode($stages), 'stage' => 2, 'position' => 0, 'linecount' => 1,
            'message' => '', 'timecreated' => $now, 'timestarted' => $now, 'timefinished' => $now, 'timemodified' => $now]);
        $sourcekey = 'S10:' . $sourcedef->id . ':cle:' . $sheet->id;
        $DB->insert_record('ose_line_key', (object) ['campaignid' => $campaign->id, 'sourcekey' => $sourcekey,
            'ref' => 'MIS_00001', 'timecreated' => $now]);
        $proposalid = $DB->insert_record('ose_prefill_proposal', (object) ['campaignid' => $campaign->id, 'runid' => $runid,
            'agentid' => $sheet->id, 'kind' => 'p5', 'proposalkey' => 'p5:' . $sheet->id, 'data' => '{}', 'linecount' => 1,
            'state' => 'dismissed', 'value' => null, 'reason' => 'Activité réelle', 'decidedby' => $agent->id,
            'timedecided' => $now, 'timecreated' => $now, 'timemodified' => $now]);
        $data = json_encode(['intitule' => 'Réunion A', 'heures' => 2], JSON_UNESCAPED_UNICODE);
        $DB->insert_record('ose_prefill_line', (object) ['campaignid' => $campaign->id, 'runid' => $runid,
            'agentid' => $sheet->id, 'rubric' => 'missions', 'ref' => 'MIS_00001', 'sourcekey' => $sourcekey,
            'sourcetype' => 'S10', 'sourcelineid' => null, 'origin' => 'source', 'data' => $data, 'eqtd' => 2,
            'flags' => '', 'proposalid' => $proposalid, 'timecreated' => $now, 'timemodified' => $now]);
        $publicationid = $DB->insert_record('ose_publication', (object) ['campaignid' => $campaign->id, 'agentid' => $sheet->id,
            'runid' => $runid, 'scope' => 'agent', 'linecount' => 1, 'userid' => $agent->id, 'timepublished' => $now]);
        $initialid = $DB->insert_record('ose_line_initial', (object) ['campaignid' => $campaign->id, 'agentid' => $sheet->id,
            'publicationid' => $publicationid, 'rubric' => 'missions', 'ref' => 'MIS_00001', 'origin' => 'prefill',
            'data' => $data, 'eqtd' => 2, 'flags' => '', 'timecreated' => $now]);
        $changed = json_encode(['intitule' => 'Réunion A', 'heures' => 3], JSON_UNESCAPED_UNICODE);
        $lineid = $DB->insert_record('ose_line', (object) ['campaignid' => $campaign->id, 'agentid' => $sheet->id,
            'rubric' => 'missions', 'ref' => 'MIS_00001', 'origin' => 'prefill', 'initialid' => $initialid, 'runid' => $runid,
            'data' => $changed, 'origdata' => $data, 'eqtd' => 3, 'flags' => '', 'version' => 2, 'status' => 'ok', 'changed' => 1,
            'timecreated' => $now, 'timemodified' => $now, 'usermodified' => $agent->id]);
        $DB->insert_record('ose_line_history', (object) ['campaignid' => $campaign->id, 'agentid' => $sheet->id,
            'lineid' => $lineid, 'ref' => 'MIS_00001', 'action' => 'update', 'olddata' => $data, 'newdata' => $changed,
            'oldeqtd' => 2, 'neweqtd' => 3, 'userid' => $agent->id, 'timecreated' => $now]);
        $DB->insert_record('ose_declaration', (object) ['campaignid' => $campaign->id, 'agentid' => $sheet->id,
            'state' => 'submitted', 'duedate' => 0, 'submitcount' => 1, 'timesubmitted' => $now, 'submittedby' => $agent->id,
            'attestation' => 1, 'timerecalled' => 0, 'treatment' => '', 'timecreated' => $now, 'timemodified' => $now,
            'usermodified' => $agent->id]);
        \mod_ose\local\calc\result_store::refresh_agent((int) $campaign->id, (int) $sheet->id);
        return $campaign;
    }

    /**
     * Préremplissage avec les données utilisateur : tout suit, relié aux objets de la copie, et
     * l'instantané initial reste celui qui a été publié.
     */
    public function test_prefill_with_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $original = $this->add_prefill($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, true);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $newdef = $DB->get_record('ose_source_def', ['campaignid' => $campaign->id, 'title' => 'Missions'], '*', MUST_EXIST);
        $sheet = $DB->get_record('ose_agent', ['campaignid' => $campaign->id, 'lastname' => 'Hébrard'], '*', MUST_EXIST);
        $batch = $DB->get_record('ose_source_batch', ['campaignid' => $campaign->id, 'state' => 'checked'], '*', MUST_EXIST);

        $run = $DB->get_record('ose_prefill_run', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals([$agent->id, 'done'], [$run->userid, $run->state]);
        $stages = json_decode($run->stages, true);
        $this->assertEquals([$newdef->id, $batch->id], [$stages[0]['sourcedefid'], $stages[0]['batchid']]);

        $sourcekey = 'S10:' . $newdef->id . ':cle:' . $sheet->id;
        $this->assertSame('MIS_00001', $DB->get_field('ose_line_key', 'ref', ['campaignid' => $campaign->id,
            'sourcekey' => $sourcekey]));
        $proposal = $DB->get_record('ose_prefill_proposal', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals(
            ['p5:' . $sheet->id, $sheet->id, $run->id, 'dismissed', $agent->id],
            [$proposal->proposalkey, $proposal->agentid, $proposal->runid, $proposal->state, $proposal->decidedby]
        );
        $prefill = $DB->get_record('ose_prefill_line', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals(
            [$sourcekey, $sheet->id, $run->id, $proposal->id],
            [$prefill->sourcekey, $prefill->agentid, $prefill->runid, $prefill->proposalid]
        );

        $publication = $DB->get_record('ose_publication', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals([$sheet->id, $run->id, $agent->id], [$publication->agentid, $publication->runid,
            $publication->userid]);
        $initial = $DB->get_record('ose_line_initial', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $before = $DB->get_record('ose_line_initial', ['campaignid' => $original->id], '*', MUST_EXIST);
        $this->assertEquals(
            [$sheet->id, $publication->id, 'MIS_00001', $before->data],
            [$initial->agentid, $initial->publicationid, $initial->ref, $initial->data]
        );
        $line = $DB->get_record('ose_line', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals(
            [$sheet->id, $initial->id, $run->id, $agent->id],
            [$line->agentid, $line->initialid, $line->runid, $line->usermodified]
        );
        $this->assertEquals([$sheet->id], array_keys(\mod_ose\local\prefill\publisher::published_agents((int) $campaign->id)));
        $this->assertEquals([$before->data, 2, 'ok', 1], [$line->origdata, $line->version, $line->status, $line->changed]);
        $history = $DB->get_record('ose_line_history', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals([$sheet->id, $line->id, $agent->id, 'update'], [$history->agentid, $history->lineid, $history->userid,
            $history->action]);
        $declaration = $DB->get_record('ose_declaration', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals([$sheet->id, 'submitted', 1, $agent->id], [$declaration->agentid, $declaration->state,
            $declaration->submitcount, $declaration->submittedby]);

        // Les résultats suivent la sauvegarde ; dans une campagne ouverte, un recalcul lancé par la
        // restauration les remet à jour.
        $this->assertGreaterThan(0, $DB->count_records('ose_result', ['campaignid' => $original->id]));
        $this->assertSame(
            $DB->count_records('ose_result', ['campaignid' => $original->id]),
            $DB->count_records('ose_result', ['campaignid' => $campaign->id])
        );
        $recalc = \mod_ose\local\calc\recalc_manager::latest((int) $campaign->id);
        $this->assertNotNull($recalc);
        $this->runAdhocTasks(\mod_ose\task\recalculate::class);
        $this->assertGreaterThan(0, $DB->count_records('ose_result', ['campaignid' => $campaign->id, 'agentid' => $sheet->id]));
        $this->assertEquals(
            $DB->get_records_menu(
                'ose_result',
                ['campaignid' => $original->id, 'kind' => 'declared'],
                'mode, item',
                $DB->sql_concat('mode', "'|'", 'item') . ', value'
            ),
            $DB->get_records_menu(
                'ose_result',
                ['campaignid' => $campaign->id, 'kind' => 'declared'],
                'mode, item',
                $DB->sql_concat('mode', "'|'", 'item') . ', value'
            )
        );
    }

    /**
     * Préremplissage sans les données utilisateur : rien ne suit.
     */
    public function test_prefill_without_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $this->add_prefill($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, false);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        foreach (self::PREFILL_TABLES as $table) {
            $this->assertSame(0, $DB->count_records($table, ['campaignid' => $campaign->id]), $table);
        }
    }

    /**
     * Passe la campagne en cours en vérification et y ajoute une ligne décidée « En attente de
     * confirmation », avec sa demande à l'agent, une ligne refusée, un plafonnement qui remplace
     * une ligne et une ligne manuelle proposée comme modèle.
     *
     * @param \stdClass $ose Instance du module.
     * @param \stdClass $agent Utilisateur, agent de la campagne.
     * @return \stdClass La campagne.
     */
    private function add_verification(\stdClass $ose, \stdClass $agent): \stdClass {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $ose->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $DB->set_field('ose_campaign', 'state', 'verification', ['id' => $campaign->id]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaign->id], '*', MUST_EXIST);
        $generator->create_config($campaign, $generator->config_fixture('preset:2025-2026'));
        $sheet = $generator->create_agent($campaign, ['userid' => $agent->id, 'lastname' => 'Vérifié']);
        $values = ['cursus' => 'IUT', 'module' => 'M1', 'intitule' => 'Cours', 'heures' => '4', 'type_heure' => 'TD',
            'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée', 'realise' => 'Oui'];
        $lines = [];
        foreach (['A', 'B', 'C'] as $title) {
            $data = ['intitule' => $title] + $values;
            $initial = $generator->create_initial_line($campaign, $sheet, $data);
            $line = $generator->create_declaration_line($campaign, $sheet, ['heures' => '6'] + $data);
            $DB->set_field('ose_line', 'initialid', $initial->id, ['id' => $line->id]);
            $lines[$title] = $line;
        }
        $generator->submit_declaration($campaign, $sheet);
        $row = function (string $title) use ($DB, $lines): \stdClass {
            return $DB->get_record('ose_verif_line', ['lineid' => $lines[$title]->id], '*', MUST_EXIST);
        };
        $admin = (int) get_admin()->id;
        decision_manager::decide($campaign, [$row('A')->id => $row('A')->version], vocabulary::ACTION_CONFIRM, '', [
            'recipient' => vocabulary::RECIPIENT_AGENT, 'userid' => $agent->id, 'question' => 'Confirmez-vous ?'], 'Doute', $admin);
        decision_manager::decide(
            $campaign,
            [$row('B')->id => $row('B')->version],
            vocabulary::ACTION_REFUSE,
            '',
            [],
            'Non',
            $admin
        );
        arbitration_manager::record($campaign, (int) $sheet->id, vocabulary::ARBITRATION_REPLACE, ['lines' => [$row('C')->id],
            'rubric' => 'enseignement', 'values' => ['intitule' => 'Plafond'] + $values, 'circuit' => 'ssp'], 'Plafond', $admin);
        arbitration_manager::record($campaign, (int) $sheet->id, vocabulary::ARBITRATION_MANUAL, ['rubric' => 'missions',
            'values' => ['mission' => 'Forfait', 'eqtd' => '5'], 'circuit' => 'ssp'], 'Forfait', $admin, true);
        return $campaign;
    }

    /**
     * Vérification avec les données utilisateur : lignes, décisions, demandes et arbitrages
     * suivent, reliés entre eux dans la copie.
     */
    public function test_verification_with_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $original = $this->add_verification($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, true);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        foreach (self::VERIFICATION_TABLES as $table) {
            $this->assertSame(
                $DB->count_records($table, ['campaignid' => $original->id]),
                $DB->count_records($table, ['campaignid' => $campaign->id]),
                $table
            );
        }
        $sheet = $DB->get_record('ose_agent', ['campaignid' => $campaign->id, 'lastname' => 'Vérifié'], '*', MUST_EXIST);
        $rows = $DB->get_records('ose_verif_line', ['campaignid' => $campaign->id], 'id');
        foreach ($rows as $row) {
            $this->assertEquals($sheet->id, $row->agentid);
            if ($row->lineid) {
                $this->assertEquals($sheet->id, $DB->get_field('ose_line', 'agentid', ['id' => $row->lineid]));
                $this->assertEquals($row->initialid, $DB->get_field('ose_line', 'initialid', ['id' => $row->lineid]));
            }
            if ($row->decisionid) {
                $this->assertEquals($row->id, $DB->get_field('ose_verif_decision', 'verifid', ['id' => $row->decisionid]));
            }
            if ($row->replacedby) {
                $this->assertSame(vocabulary::STATUS_REPLACED, $row->status);
                $this->assertArrayHasKey($row->replacedby, $rows);
            }
            if ($row->arbitrationid) {
                $arbitration = $DB->get_record('ose_arbitration', ['id' => $row->arbitrationid], '*', MUST_EXIST);
                $this->assertEquals($campaign->id, $arbitration->campaignid);
                $this->assertSame($arbitration->ref, $row->ref);
            }
        }
        $request = $DB->get_record('ose_confirm_request', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals([$agent->id, $sheet->id, vocabulary::REQUEST_OPEN], [$request->userid, $request->agentid,
            $request->state]);
        $this->assertEquals($request->verifid, $DB->get_field('ose_verif_decision', 'verifid', ['id' => $request->decisionid]));
        $replace = $DB->get_record('ose_arbitration', ['campaignid' => $campaign->id,
            'type' => vocabulary::ARBITRATION_REPLACE], '*', MUST_EXIST);
        foreach (json_decode($replace->verifids, true) as $verifid) {
            $this->assertArrayHasKey($verifid, $rows);
        }
        // La copie se recalcule à l'identique.
        $before = $DB->get_records_menu('ose_verif_line', ['campaignid' => $campaign->id], 'id', 'id, status');
        verification_manager::apply_agent((int) $campaign->id, (int) $sheet->id);
        $this->assertSame($before, $DB->get_records_menu('ose_verif_line', ['campaignid' => $campaign->id], 'id', 'id, status'));
    }

    /**
     * Vérification sans les données utilisateur : rien ne suit.
     */
    public function test_verification_without_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $this->add_verification($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, false);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        foreach (self::VERIFICATION_TABLES as $table) {
            $this->assertSame(0, $DB->count_records($table, ['campaignid' => $campaign->id]), $table);
        }
    }

    /**
     * Ajoute à la campagne en vérification, passée validée, un agent validé, son OSE mis à
     * disposition, une réclamation avec sa réponse, un tableau CNECA édité et une correction.
     *
     * @param \stdClass $ose Instance du module.
     * @param \stdClass $agent Utilisateur, agent de la campagne.
     * @return \stdClass La campagne.
     */
    private function add_outputs(\stdClass $ose, \stdClass $agent): \stdClass {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $this->add_verification($ose, $agent);
        $DB->set_field('ose_campaign', 'state', 'validee', ['id' => $campaign->id]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaign->id], '*', MUST_EXIST);
        $sheet = $generator->create_agent($campaign, ['userid' => $agent->id, 'lastname' => 'Sorties']);
        $line = $generator->create_validated_line($campaign, $sheet, 'missions', ['mission' => 'M', 'eqtd' => '200',
            'renouveler' => 'Non', 'commentaire' => ''], 'ssp');
        $generator->validate_agent($campaign, $sheet);
        $admin = (int) get_admin()->id;
        \mod_ose\local\output\individual::publish($campaign, [$sheet], $admin);
        $claim = \mod_ose\local\output\claim_manager::open($campaign, $sheet, 'Réclamation', (int) $agent->id);
        \mod_ose\local\output\claim_manager::reply($claim, $admin, 'Réponse');
        \mod_ose\local\output\cneca::issue($campaign, $sheet, $admin);
        \mod_ose\local\output\cneca::fix($campaign, $sheet, (int) $line->id, 'cours', 'licence', 'Correction', $admin);
        return $campaign;
    }

    /**
     * Sorties avec les données utilisateur : OSE mis à disposition, réclamations et leur fil,
     * corrections suivent, reliés à l'agent et à la ligne de la copie. Un tableau édité dont le
     * code existe déjà sur le site (restauration sur le même site) n'est pas repris : son code
     * reste celui de l'original.
     */
    public function test_outputs_with_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $original = $this->add_outputs($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, true);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $sheet = $DB->get_record('ose_agent', ['campaignid' => $campaign->id, 'lastname' => 'Sorties'], '*', MUST_EXIST);
        foreach (['ose_individual', 'ose_claim', 'ose_cneca_fix'] as $table) {
            $this->assertSame(1, $DB->count_records($table, ['campaignid' => $campaign->id, 'agentid' => $sheet->id]), $table);
        }
        $claim = $DB->get_record('ose_claim', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals($DB->get_field('ose_individual', 'id', ['campaignid' => $campaign->id]), $claim->individualid);
        $this->assertSame(2, $DB->count_records('ose_claim_message', ['claimid' => $claim->id]));
        $fix = $DB->get_record('ose_cneca_fix', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals($sheet->id, $DB->get_field('ose_verif_line', 'agentid', ['id' => $fix->verifid]));
        $this->assertSame(0, $DB->count_records('ose_cneca_edition', ['campaignid' => $campaign->id]));
        $this->assertSame(1, $DB->count_records('ose_cneca_edition', ['campaignid' => $original->id]));
    }

    /**
     * Campagne clôturée : elle ne se recalcule ni ne se synchronise plus, donc ses résultats et
     * les réglages de ses connecteurs (décisions HAL comprises) suivent la sauvegarde ; le cache
     * des connecteurs, non. Sans données utilisateur, rien de cela ne suit.
     */
    public function test_closed_campaign_keeps_results(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $original = $this->add_outputs($ose, $agent);
        $DB->set_field('ose_campaign', 'state', 'cloturee', ['id' => $original->id]);
        $options = json_encode(['decisions' => ['hal-123' => 'rejected']]);
        $DB->insert_record('ose_connector_state', (object) ['campaignid' => $original->id, 'connector' => 'hal',
            'cache' => '{"brut":1}', 'timecached' => 100, 'timesuccess' => 100, 'timefailure' => 0, 'failuremessage' => '',
            'usedcache' => 0, 'batchid' => null, 'batchhash' => '', 'options' => $options, 'timemodified' => 100]);
        $results = $DB->count_records('ose_result', ['campaignid' => $original->id]);
        $this->assertGreaterThan(0, $results);

        $copy = $DB->get_record('ose', ['course' => $this->backup_and_restore($course, true)], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $this->assertSame('cloturee', $campaign->state);
        $this->assertSame($results, $DB->count_records('ose_result', ['campaignid' => $campaign->id]));
        $sheet = $DB->get_record('ose_agent', ['campaignid' => $campaign->id, 'lastname' => 'Sorties'], '*', MUST_EXIST);
        $this->assertTrue($DB->record_exists('ose_result', ['campaignid' => $campaign->id, 'agentid' => $sheet->id]));
        $this->assertSame(0, $DB->count_records('ose_recalc_run', ['campaignid' => $campaign->id]));
        $state = $DB->get_record('ose_connector_state', ['campaignid' => $campaign->id, 'connector' => 'hal'], '*', MUST_EXIST);
        $this->assertSame($options, $state->options);
        $this->assertNull($state->cache);

        $copy = $DB->get_record('ose', ['course' => $this->backup_and_restore($course, false)], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $this->assertSame(0, $DB->count_records('ose_result', ['campaignid' => $campaign->id]));
        $this->assertSame(0, $DB->count_records('ose_connector_state', ['campaignid' => $campaign->id]));
    }

    /**
     * Sorties sans les données utilisateur : rien ne suit.
     */
    public function test_outputs_without_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $this->add_outputs($ose, $agent);
        $newcourseid = $this->backup_and_restore($course, false);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        foreach (self::OUTPUT_TABLES as $table) {
            $this->assertSame(0, $DB->count_records($table, ['campaignid' => $campaign->id]), $table);
        }
    }

    /**
     * Référentiels d'activités : mission et affectation, conseil et membre, instantanés des référents et des rôles
     * de thèse, preuve de formation versée sur une ligne.
     *
     * @param \stdClass $ose Instance.
     * @param \stdClass $agentuser Compte de l'agent.
     * @return \stdClass Campagne.
     */
    private function add_activities(\stdClass $ose, \stdClass $agentuser): \stdClass {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $ose->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $generator->create_config($campaign, $generator->config_fixture('preset:2025-2026'));
        $agent = $generator->create_agent($campaign, ['lastname' => 'Activités', 'userid' => $agentuser->id]);
        $mission = \mod_ose\local\activity\mission_manager::save_mission($campaign, ['label' => 'Tutorat', 'eqtd' => '4',
            'c2points' => '10', 'c2group' => 'G2'], 2);
        \mod_ose\local\activity\mission_manager::assign($campaign, $mission, (int) $agent->id, '', 'Note', 2, '50', '7');
        $council = \mod_ose\local\activity\council_manager::save_council($campaign, ['name' => 'CA', 'aliases' => 'Conseil'], 2);
        \mod_ose\local\activity\council_manager::save_member(
            $campaign,
            $council,
            (int) $agent->id,
            'Membre du GT',
            make_timestamp(2025, 9, 1),
            0,
            'Suppléant',
            2
        );
        $now = time();
        $DB->insert_record('ose_referent', (object) ['campaignid' => $campaign->id, 'stageid' => 7, 'stagename' => 'A1',
            'studentid' => 2, 'studentname' => 'Étudiant', 'teacherid' => $agentuser->id, 'teachername' => 'Enseignant',
            'agentid' => $agent->id, 'timesnapshot' => $now]);
        $DB->insert_record('ose_thesis_role', (object) ['campaignid' => $campaign->id, 'theseid' => 3, 'dossierid' => 9,
            'studentid' => 2, 'studentname' => 'Étudiant', 'title' => '', 'confidential' => 1, 'defensedate' => $now,
            'role' => 'president', 'teacherid' => $agentuser->id, 'teachername' => 'Enseignant', 'agentid' => $agent->id,
            'timesnapshot' => $now]);
        $line = $generator->create_declaration_line($campaign, $agent, ['formation' => 'Formation initiale à la pédagogie',
            'realisee' => 'Oui'], 'formations');
        get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($ose->cmid)->id,
            'component' => 'mod_ose', 'filearea' => \mod_ose\local\activity\proof::AREA, 'itemid' => $line->id,
            'filepath' => '/', 'filename' => 'attestation.pdf'], '%PDF-1.4');
        return $campaign;
    }

    /**
     * Référentiels d'activités avec les données utilisateur : tout suit, relié à la copie.
     */
    public function test_activities_with_user_data(): void {
        global $DB;

        [$course, $ose, $agentuser] = $this->prepare();
        $this->add_activities($ose, $agentuser);
        $newcourseid = $this->backup_and_restore($course, true);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['campaignid' => $campaign->id, 'lastname' => 'Activités'], '*', MUST_EXIST);
        $mission = $DB->get_record('ose_mission', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertSame('Tutorat', $mission->label);
        $this->assertEquals([10, 'G2'], [$mission->c2points, $mission->c2group]);
        $assignment = $DB->get_record('ose_mission_agent', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals([$mission->id, $agent->id], [$assignment->missionid, $assignment->agentid]);
        $this->assertEquals([50, 7], [$assignment->share, $assignment->c2points]);
        $council = $DB->get_record('ose_council', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertSame(['CA', 'Conseil'], [$council->name, $council->aliases]);
        $member = $DB->get_record('ose_council_member', ['campaignid' => $campaign->id], '*', MUST_EXIST);
        $this->assertEquals([$council->id, $agent->id, 'Membre du GT', make_timestamp(2025, 9, 1)], [$member->councilid,
            $member->agentid, $member->meetingstatus, $member->mandatestart]);
        foreach (['ose_referent', 'ose_thesis_role'] as $table) {
            $row = $DB->get_record($table, ['campaignid' => $campaign->id], '*', MUST_EXIST);
            $this->assertEquals($agent->id, $row->agentid, $table);
            $this->assertEquals($agentuser->id, $row->teacherid, $table);
        }
        $line = $DB->get_record('ose_line', ['campaignid' => $campaign->id, 'rubric' => 'formations'], '*', MUST_EXIST);
        $cmid = get_coursemodule_from_instance('ose', $copy->id, 0, false, MUST_EXIST)->id;
        $files = \mod_ose\local\activity\proof::files(\context_module::instance($cmid)->id, (int) $line->id);
        $this->assertSame(['attestation.pdf'], array_values(array_map(static function (\stored_file $file): string {
            return $file->get_filename();
        }, $files)));
    }

    /**
     * Référentiels d'activités sans les données utilisateur : rien ne suit.
     */
    public function test_activities_without_user_data(): void {
        global $DB;

        [$course, $ose, $agentuser] = $this->prepare();
        $this->add_activities($ose, $agentuser);
        $newcourseid = $this->backup_and_restore($course, false);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $copy->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $tables = ['ose_mission', 'ose_mission_agent', 'ose_council', 'ose_council_member', 'ose_referent', 'ose_thesis_role'];
        foreach ($tables as $table) {
            $this->assertSame(0, $DB->count_records($table, ['campaignid' => $campaign->id]), $table);
        }
    }

    /**
     * Supprimer l'activité emporte tout ce qu'elle porte.
     */
    public function test_delete_instance(): void {
        global $DB;

        [, $ose, $agent] = $this->prepare();
        $original = $this->add_prefill($ose, $agent);
        $this->add_outputs($ose, $agent);
        $export = \mod_ose\local\output\export_manager::request($original, 'bilan', 0, (int) get_admin()->id);
        $this->assertSame('done', $export->state);
        // L'enregistrement du paramétrage a consommé le brouillon : on en refait un.
        \mod_ose\local\config\config_manager::save_draft(
            $original,
            (int) get_admin()->id,
            \mod_ose\local\config\config_manager::working((int) $original->id, (int) get_admin()->id)[0]
        );
        $run = \mod_ose\local\calc\recalc_manager::start((int) $original->id, (int) $agent->id, true);
        $DB->insert_record('ose_recalc_item', (object) ['runid' => $run->id, 'agentid' => $agent->id, 'lineid' => 0,
            'kind' => 'declared', 'mode' => 'realised', 'item' => 'x', 'oldvalue' => null, 'newvalue' => 1, 'payload' => '{}']);
        $councilid = $DB->insert_record('ose_council', (object) ['campaignid' => $original->id, 'name' => 'CA']);
        $DB->insert_record('ose_council_member', (object) ['campaignid' => $original->id, 'councilid' => $councilid,
            'agentid' => $agent->id, 'meetingstatus' => 'Membre du GT']);
        $tables = ['ose', 'ose_campaign', 'ose_council', 'ose_council_member', 'ose_dept', 'ose_dept_head', 'ose_source_def',
            'ose_reopening', 'ose_log', 'ose_agent',
            'ose_alias', 'ose_unmatched', 'ose_config', 'ose_config_draft', 'ose_import', 'ose_import_map', 'ose_source_batch',
            'ose_source_line', 'ose_notification', 'ose_mail_template', 'ose_hp_rule', 'ose_connector_state', 'ose_line_reassign',
            'ose_reassign_proposal', ...self::PREFILL_TABLES, 'ose_result', 'ose_recalc_run', 'ose_recalc_item',
            ...self::VERIFICATION_TABLES, ...self::OUTPUT_TABLES, 'ose_claim_message', 'ose_export'];
        foreach ($tables as $table) {
            $this->assertGreaterThan(0, $DB->count_records($table), $table);
        }

        course_delete_module($ose->cmid);

        foreach ($tables as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
    }

    /**
     * Dossier permanent : avec les données utilisateur, les entrées et leur historique suivent,
     * rattachés à la copie ; sans elles, rien.
     */
    public function test_permanent_record(): void {
        global $DB;

        [$course, $ose, $agentuser] = $this->prepare();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $ose->id, 'label' => '2025-2026'], '*', MUST_EXIST);
        $generator->create_config($campaign, $generator->config_fixture('preset:2025-2026'));
        $agent = $generator->create_agent($campaign, ['lastname' => 'Dossier', 'hrid' => 'R1', 'userid' => $agentuser->id]);
        $record = \mod_ose\local\record\record_manager::save(
            $campaign,
            $agent,
            'expertises',
            ['organisme' => 'Anses'],
            make_timestamp(2025, 10, 1),
            0,
            (int) $agentuser->id,
            false
        );
        \mod_ose\local\record\record_manager::save(
            $campaign,
            $agent,
            'expertises',
            ['organisme' => 'Anses', 'heures' => '12'],
            make_timestamp(2025, 10, 1),
            0,
            (int) get_admin()->id,
            true,
            $record
        );

        $copy = $DB->get_record('ose', ['course' => $this->backup_and_restore($course, true)], '*', MUST_EXIST);
        $restored = $DB->get_record('ose_record', ['oseid' => $copy->id], '*', MUST_EXIST);
        $this->assertSame('R1', $restored->hrid);
        $this->assertEquals($agentuser->id, $restored->userid);
        $this->assertEquals($agentuser->id, $restored->createdby);
        $this->assertEquals(get_admin()->id, $restored->usermodified);
        $this->assertSame(['organisme' => 'Anses', 'heures' => '12'], json_decode($restored->data, true));
        $this->assertEqualsCanonicalizing(['add', 'update'], $DB->get_fieldset_select(
            'ose_record_history',
            'action',
            'recordid = ?',
            [$restored->id]
        ));

        $bare = $DB->get_record('ose', ['course' => $this->backup_and_restore($course, false)], '*', MUST_EXIST);
        $this->assertFalse($DB->record_exists('ose_record', ['oseid' => $bare->id]));
    }
}
