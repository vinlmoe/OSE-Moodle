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

use mod_ose\local\campaign_counters;
use mod_ose\local\campaign_manager;
use mod_ose\local\matching\name_matcher;
use mod_ose\local\responsibility;
use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\source_importer;
use mod_ose\local\source\sourcedef_manager;

/**
 * Tests du cycle de vie d'un lot de dépôt, de ses accès et des sources attendues.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\source\batch_manager
 * @covers    \mod_ose\local\source\sourcedef_manager
 * @covers    \mod_ose\task\analyse_batch
 * @covers    ::ose_pluginfile
 */
final class batch_test extends \advanced_testcase {
    /** @var \stdClass Cours. */
    private $course;

    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \context_module Contexte de l'activité. */
    private $context;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /** @var \stdClass Campagne en collecte. */
    private $campaign;

    /** @var \stdClass Chef de service, déposant de la première source. */
    private $head;

    /** @var \stdClass Autre déposant, d'une autre source. */
    private $other;

    /** @var \stdClass Gestionnaire. */
    private $manager;

    /** @var \stdClass Source confiée au chef de service. */
    private $sourcedef;

    /**
     * Prépare une campagne en collecte, deux déposants de deux sources et un gestionnaire.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        require_once($CFG->dirroot . '/mod/ose/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        $this->course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $this->course]);
        $this->context = \context_module::instance($this->ose->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->head = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->manager = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        $campaign = $this->generator->create_campaign($this->ose);
        $this->generator->create_config($campaign, $this->generator->config_fixture('config_sources'));
        $this->generator->create_agent($campaign, ['lastname' => 'Hébrard', 'firstname' => 'Élodie']);
        $this->generator->create_agent($campaign, ['lastname' => 'Vasseur', 'firstname' => 'Joséphine']);
        $this->sourcedef = $this->generator->create_source_def($campaign, ['sourcetype' => 'S8', 'title' => 'Réunions',
            'depositorid' => $this->head->id]);
        $this->campaign = $this->generator->transition($campaign, campaign_manager::STATE_COLLECTE);
    }

    /**
     * Lignes S8 valides.
     *
     * @param string $present Présents.
     * @return array
     */
    private function rows(string $present = 'Hébrard Élodie, Vasseur Joséphine'): array {
        return [['meeting' => 'Réunion A', 'date' => '10/02/2026', 'duration' => '1,5', 'present' => $present]];
    }

    /**
     * Dépose, rejette avec motif, redépose, accepte : rien n'est supprimé, tout est journalisé.
     */
    public function test_lifecycle(): void {
        global $DB;

        $this->setUser($this->head);
        $sink = $this->redirectEvents();
        $first = $this->generator->create_batch($this->sourcedef, $this->rows('Hébrard Élodie, Inconnu Total'));
        $this->assertSame(batch_manager::STATE_CHECKED, $first->state);
        $this->assertEquals($this->head->id, $first->userid);
        $this->assertSame(2, $DB->count_records('ose_source_line', ['batchid' => $first->id]));
        $this->assertSame(1, json_decode($first->report, true)[analyser::STATUS_UNMATCHED]);
        $names = array_map('get_class', $sink->get_events());
        $this->assertContains(\mod_ose\event\batch_submitted::class, $names);
        $this->assertContains(\mod_ose\event\batch_checked::class, $names);

        // Le gestionnaire rejette : un motif est obligatoire.
        $this->setUser($this->manager);
        try {
            batch_manager::reject($first->id, '   ');
            $this->fail('Un rejet sans motif doit être refusé.');
        } catch (\moodle_exception $error) {
            $this->assertSame('error:reasonrequired', $error->errorcode);
        }
        $rejected = batch_manager::reject($first->id, 'Un nom est illisible.');
        $this->assertSame(batch_manager::STATE_REJECTED, $rejected->state);
        $this->assertSame('Un nom est illisible.', $rejected->rejectreason);
        $this->assertEquals($this->manager->id, $rejected->decidedby);
        $this->assertSame($rejected->id, batch_manager::current($this->sourcedef->id)->id);

        // Le chef redépose : l'ancien lot est remplacé, il reste en base avec ses lignes.
        $this->setUser($this->head);
        $second = $this->generator->create_batch($this->sourcedef, $this->rows());
        $old = $DB->get_record('ose_source_batch', ['id' => $first->id], '*', MUST_EXIST);
        $this->assertSame(batch_manager::STATE_REPLACED, $old->state);
        $this->assertEquals($second->id, $old->replacedby);
        $this->assertSame('Un nom est illisible.', $old->rejectreason);
        $this->assertSame(2, $DB->count_records('ose_source_line', ['batchid' => $first->id]));
        $this->assertSame($second->id, batch_manager::current($this->sourcedef->id)->id);
        $this->assertCount(2, batch_manager::history($this->sourcedef->id));

        // Le gestionnaire accepte ; une seconde décision est refusée.
        $this->setUser($this->manager);
        $this->assertSame(1, campaign_counters::batches_to_check($this->campaign->id));
        $accepted = batch_manager::accept($second->id);
        $this->assertSame(batch_manager::STATE_ACCEPTED, $accepted->state);
        $this->assertSame(0, campaign_counters::batches_to_check($this->campaign->id));
        $this->assertSame(1, campaign_counters::get($this->campaign)['countsourcesreceived']);
        foreach (['accept', 'reject'] as $decision) {
            try {
                batch_manager::$decision($second->id, 'Trop tard');
                $this->fail('Une décision sur un lot déjà décidé doit être refusée.');
            } catch (\moodle_exception $error) {
                $this->assertSame('error:batchstatechanged', $error->errorcode);
            }
        }
        $this->assertSame(batch_manager::STATE_ACCEPTED, $DB->get_field('ose_source_batch', 'state', ['id' => $second->id]));

        $actions = $DB->get_fieldset_select('ose_log', 'action', 'oseid = ? AND objecttype = ?', [$this->ose->id, 'source_batch']);
        sort($actions);
        $this->assertSame(['batch_accepted', 'batch_checked', 'batch_checked', 'batch_rejected', 'batch_submitted',
            'batch_submitted'], $actions);
    }

    /**
     * Un lot remplacé ou un brouillon ne se décide pas ; un lot déposé ne se supprime pas.
     */
    public function test_state_guards(): void {
        global $DB;

        $this->setUser($this->head);
        $draft = $this->generator->create_batch($this->sourcedef, $this->rows(), ['state' => batch_manager::STATE_DRAFT]);
        $this->assertSame(batch_manager::STATE_DRAFT, $draft->state);
        $this->assertNull(batch_manager::current($this->sourcedef->id));
        $this->assert_refused('error:batchstatechanged', static function () use ($draft): void {
            batch_manager::accept($draft->id);
        });

        $batch = $this->generator->create_batch($this->sourcedef, $this->rows());
        $this->assert_refused('error:batchstate', function () use ($batch): void {
            batch_manager::delete_draft($batch, $this->context);
        });
        $this->assert_refused('error:batchstate', static function () use ($batch): void {
            batch_manager::submit($batch->id);
        });
        batch_manager::delete_draft($draft, $this->context);
        $this->assertFalse($DB->record_exists('ose_source_batch', ['id' => $draft->id]));
        $this->assertTrue($DB->record_exists('ose_source_batch', ['id' => $batch->id]));
    }

    /**
     * Vérifie qu'un appel est refusé avec le code d'erreur attendu.
     *
     * @param string $code Code d'erreur.
     * @param callable $call Appel.
     */
    private function assert_refused(string $code, callable $call): void {
        try {
            $call();
            $this->fail('Exception attendue : ' . $code);
        } catch (\moodle_exception $error) {
            $this->assertSame($code, $error->errorcode);
        }
    }

    /**
     * La grille garde un brouillon, que le dépôt transforme en lot analysé.
     */
    public function test_grid_draft(): void {
        $this->setUser($this->head);
        $this->assertNull(batch_manager::grid_draft($this->sourcedef->id, $this->head->id));
        $draft = batch_manager::create_draft($this->sourcedef, $this->head->id, batch_manager::ORIGIN_GRID);
        batch_manager::save_rows($draft, [['line' => 1, 'sheet' => '', 'data' => $this->rows()[0]]]);

        $found = batch_manager::grid_draft($this->sourcedef->id, $this->head->id);
        $this->assertEquals($draft->id, $found->id);
        $this->assertNull(batch_manager::grid_draft($this->sourcedef->id, $this->other->id));
        $this->assertCount(1, json_decode($found->content, true));

        $batch = batch_manager::submit($draft->id);
        $this->assertSame(batch_manager::STATE_CHECKED, $batch->state);
        $this->assertSame(batch_manager::ORIGIN_GRID, $batch->origin);
        $this->assertSame(2, json_decode($batch->report, true)['lines']);
        $this->assertNull(batch_manager::grid_draft($this->sourcedef->id, $this->head->id));
    }

    /**
     * Un gros dépôt est analysé par une tâche, qui peut être rejouée sans rien changer.
     */
    public function test_deferred_analysis_is_idempotent(): void {
        global $DB;

        set_config('analysisthreshold', 0, 'mod_ose');
        $this->setUser($this->head);
        $batch = $this->generator->create_batch($this->sourcedef, $this->rows());
        $this->assertSame(batch_manager::STATE_SUBMITTED, $batch->state);
        $this->assertSame(0, $DB->count_records('ose_source_line', ['batchid' => $batch->id]));
        $tasks = \core\task\manager::get_adhoc_tasks(\mod_ose\task\analyse_batch::class);
        $this->assertCount(1, $tasks);

        $task = reset($tasks);
        ob_start();
        $task->execute();
        $lines = $DB->get_records('ose_source_line', ['batchid' => $batch->id], 'id');
        $this->assertCount(2, $lines);
        $this->assertSame(batch_manager::STATE_CHECKED, $DB->get_field('ose_source_batch', 'state', ['id' => $batch->id]));

        // Rejouée après une panne, la tâche ne refait rien.
        $task->execute();
        ob_end_clean();
        $this->assertFalse(batch_manager::analyse($batch->id));
        $this->assertEquals($lines, $DB->get_records('ose_source_line', ['batchid' => $batch->id], 'id'));
        $this->assertSame(1, $DB->count_records('ose_log', ['action' => 'batch_checked', 'objectid' => $batch->id]));
    }

    /**
     * Après le rapprochement d'un nom, l'analyse refaite rattache la ligne à son agent.
     */
    public function test_reanalyse_after_name_resolution(): void {
        global $DB;

        $this->setUser($this->head);
        $batch = $this->generator->create_batch($this->sourcedef, $this->rows('E. Hebrard-Dupont'));
        $this->assertSame(1, json_decode($batch->report, true)[analyser::STATUS_UNMATCHED]);

        $this->setUser($this->manager);
        $agentid = (int) $DB->get_field('ose_agent', 'id', ['campaignid' => $this->campaign->id, 'lastname' => 'Hébrard']);
        $matcher = new name_matcher($this->campaign->id);
        $queued = $DB->get_record('ose_unmatched', ['campaignid' => $this->campaign->id], '*', MUST_EXIST);
        $matcher->resolve($queued->id, name_matcher::OUTCOME_AGENT, $agentid);
        batch_manager::reanalyse($batch->id);

        $line = $DB->get_record('ose_source_line', ['batchid' => $batch->id], '*', MUST_EXIST);
        $this->assertSame(analyser::STATUS_OK, $line->status);
        $this->assertEquals($agentid, $line->agentid);
        $batch = $DB->get_record('ose_source_batch', ['id' => $batch->id]);
        $this->assertSame(batch_manager::STATE_CHECKED, $batch->state);
        $this->assertSame(0, json_decode($batch->report, true)[analyser::STATUS_UNMATCHED]);
    }

    /**
     * Dépôt suivant à contrôler : celui qui suit le dépôt courant, puis le premier de la file ;
     * aucun quand le courant est le seul.
     */
    public function test_next_to_check(): void {
        $this->setUser($this->head);
        $first = $this->generator->create_batch($this->sourcedef, $this->rows());
        $campaignid = (int) $this->campaign->id;
        $this->assertNull(batch_manager::next_to_check($campaignid, (int) $first->id));

        $this->setAdminUser();
        $othersource = $this->generator->create_source_def($this->campaign, ['sourcetype' => 'S8', 'title' => 'Conseils',
            'depositorid' => get_admin()->id]);
        $second = $this->generator->create_batch($othersource, $this->rows());
        $this->assertSame(batch_manager::STATE_CHECKED, $second->state);
        $this->assertSame((int) $second->id, batch_manager::next_to_check($campaignid, (int) $first->id));
        $this->assertSame((int) $first->id, batch_manager::next_to_check($campaignid, (int) $second->id));
        batch_manager::accept((int) $first->id);
        $this->assertNull(batch_manager::next_to_check($campaignid, (int) $second->id));
    }

    /**
     * Un déposant ne lit ni ne télécharge le lot d'un autre ; un agent non désigné ne dépose rien.
     */
    public function test_access(): void {
        $othersource = $this->generator->create_source_def($this->campaign, ['sourcetype' => 'S10', 'title' => 'Missions',
            'depositorid' => $this->other->id]);
        $outsider = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $this->setUser($this->head);
        $batch = $this->generator->create_batch($this->sourcedef, $this->rows());
        get_file_storage()->create_file_from_string(
            ['contextid' => $this->context->id, 'component' => 'mod_ose',
            'filearea' => batch_manager::AREA_ATTACHMENT, 'itemid' => $batch->id, 'filepath' => '/', 'filename' => 'releve.pdf'],
            'Relevé signé'
        );

        // Lecture du lot.
        $this->assertTrue(batch_manager::can_view($this->context, $batch, $this->head->id));
        $this->assertTrue(batch_manager::can_view($this->context, $batch, $this->manager->id));
        $this->assertFalse(batch_manager::can_view($this->context, $batch, $this->other->id));
        $this->assertFalse(batch_manager::can_view($this->context, $batch, $outsider->id));

        // Téléchargement : le fichier n'est pas servi à l'autre déposant, ni à l'agent non désigné.
        $cm = get_coursemodule_from_instance('ose', $this->ose->id);
        foreach ([$this->other, $outsider] as $user) {
            $this->setUser($user);
            $this->assertFalse(ose_pluginfile(
                $this->course,
                $cm,
                $this->context,
                batch_manager::AREA_ATTACHMENT,
                [$batch->id, 'releve.pdf'],
                true
            ));
        }
        // Une zone inconnue, ou un lot d'une autre instance, ne sont servis à personne.
        $this->setUser($this->manager);
        $this->assertFalse(ose_pluginfile($this->course, $cm, $this->context, 'autre', [$batch->id, 'releve.pdf'], true));
        $this->assertFalse(ose_pluginfile(
            $this->course,
            $cm,
            $this->context,
            batch_manager::AREA_ATTACHMENT,
            [$batch->id + 1000, 'releve.pdf'],
            true
        ));
        $this->assertFalse(ose_pluginfile(
            $this->course,
            $cm,
            $this->context,
            batch_manager::AREA_ATTACHMENT,
            [$batch->id, 'absent.pdf'],
            true
        ));

        // Dépôt : chacun pour sa source, l'agent non désigné pour aucune.
        $this->assertTrue(has_capability('mod/ose:deposit', $this->context, $outsider));
        $this->assertSame([], responsibility::sources_to_deposit($this->campaign->id, $outsider->id));
        foreach ([$this->sourcedef, $othersource] as $sourcedef) {
            $this->assertFalse(batch_manager::can_deposit($this->context, $this->campaign, $sourcedef, $outsider->id));
        }
        $this->assertTrue(batch_manager::can_deposit($this->context, $this->campaign, $this->sourcedef, $this->head->id));
        $this->assertFalse(batch_manager::can_deposit($this->context, $this->campaign, $othersource, $this->head->id));
        $this->assertTrue(batch_manager::can_deposit($this->context, $this->campaign, $othersource, $this->other->id));
        $this->assertTrue(batch_manager::can_deposit($this->context, $this->campaign, $othersource, $this->manager->id));
    }

    /**
     * Le déposant ne dépose que pendant la collecte ; le gestionnaire, jusqu'à la clôture.
     */
    public function test_deposit_window(): void {
        $this->setUser($this->manager);
        $campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_CONTROLE);
        $this->assertFalse(batch_manager::can_deposit($this->context, $campaign, $this->sourcedef, $this->head->id));
        $this->assertTrue(batch_manager::can_deposit($this->context, $campaign, $this->sourcedef, $this->manager->id));

        $campaign->state = campaign_manager::STATE_CLOTUREE;
        $this->assertFalse(batch_manager::can_deposit($this->context, $campaign, $this->sourcedef, $this->manager->id));
    }

    /**
     * Sources attendues : création, modification, type verrouillé après dépôt, suppression.
     */
    public function test_sourcedef_manager(): void {
        global $DB;

        $dept = $this->generator->create_dept($this->campaign, ['name' => 'Alpha']);
        $this->generator->create_dept_head($dept, $this->other->id);
        $this->generator->create_dept_head($dept, $this->head->id);
        $created = sourcedef_manager::save($this->campaign, (object) ['sourcetype' => 'S2', 'title' => ' Planning ',
            'depositorid' => $this->head->id, 'deptid' => $dept->id, 'duedate' => 1000, 'mandatory' => 0]);
        $this->assertSame('Planning', $created->title);
        $this->assertEquals(0, $created->mandatory);
        $depositors = sourcedef_manager::depositors($created);
        sort($depositors);
        $expected = [(int) $this->head->id, (int) $this->other->id];
        sort($expected);
        $this->assertSame($expected, $depositors);
        $this->assertSame('late', sourcedef_manager::status($created, null));
        $created->duedate = time() + DAYSECS;
        $this->assertSame('missing', sourcedef_manager::status($created, null));

        $updated = sourcedef_manager::save($this->campaign, (object) ['id' => $created->id, 'sourcetype' => 'S10',
            'title' => 'Missions', 'depositorid' => $this->head->id]);
        $this->assertSame('S10', $updated->sourcetype);
        $this->assertNull($updated->deptid);

        $this->assert_refused('error:sourcetype', function (): void {
            sourcedef_manager::save($this->campaign, (object) ['sourcetype' => 'S99', 'title' => 'X']);
        });

        // Après un dépôt, le type ne change plus et la source ne se supprime plus.
        $this->setUser($this->head);
        $batch = $this->generator->create_batch($this->sourcedef, $this->rows());
        $this->assertSame(batch_manager::STATE_CHECKED, sourcedef_manager::status($this->sourcedef, $batch));
        $this->setUser($this->manager);
        $this->assert_refused('error:sourcedeftypelocked', function (): void {
            sourcedef_manager::save($this->campaign, (object) ['id' => $this->sourcedef->id, 'sourcetype' => 'S7',
                'title' => 'Réunions', 'depositorid' => $this->head->id]);
        });
        $this->assert_refused('error:sourcedefhasbatches', function (): void {
            sourcedef_manager::delete($this->campaign, $this->sourcedef);
        });
        sourcedef_manager::delete($this->campaign, $updated);
        $this->assertFalse($DB->record_exists('ose_source_def', ['id' => $updated->id]));
        $this->assertCount(1, sourcedef_manager::get_all($this->campaign->id));
    }

    /**
     * La correspondance des colonnes est mémorisée par source, et reprise avec elle l'année suivante.
     */
    public function test_mapping_follows_the_definition(): void {
        global $DB;

        $this->setUser($this->manager);
        $DB->insert_record('ose_import_map', (object) ['oseid' => $this->ose->id, 'timemodified' => time(),
            'importtype' => source_importer::type_for($this->sourcedef->id), 'mapping' => json_encode(['seance' => 'meeting'])]);
        $closing = $this->generator->transition($this->campaign, campaign_manager::STATE_VALIDEE);
        $next = $this->generator->create_campaign($this->ose, ['previousid' => $closing->id], ['sourcedefs']);

        $copy = $DB->get_record('ose_source_def', ['campaignid' => $next->id], '*', MUST_EXIST);
        $this->assertSame('Réunions', $copy->title);
        $this->assertSame(
            json_encode(['seance' => 'meeting']),
            $DB->get_field('ose_import_map', 'mapping', ['oseid' => $this->ose->id,
                'importtype' => source_importer::type_for($copy->id)])
        );
        $this->assertSame(0, $DB->count_records('ose_source_batch', ['campaignid' => $next->id]));
    }
}
