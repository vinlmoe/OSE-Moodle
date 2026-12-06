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

use mod_ose\local\campaign_seeder;

/**
 * Tests des reprises d'une campagne sur la suivante.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\campaign_seeder
 * @covers    \mod_ose\local\campaign_manager::create
 * @covers    \mod_ose\local\timezone_check
 * @covers    \mod_ose\form\campaign_wizard_form
 */
final class campaign_seeder_test extends \advanced_testcase {
    /** @var \stdClass Cours. */
    private $course;

    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \context_module Contexte de l'activité. */
    private $context;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /**
     * Prépare une activité.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $this->course]);
        $this->context = \context_module::instance($this->ose->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
    }


    /**
     * Départements, responsables et sources attendues sont copiés ; la copie désigne ses propres départements.
     */
    public function test_departments_and_sources_are_copied(): void {
        global $DB;

        $head = $this->getDataGenerator()->create_user();
        $first = $this->generator->create_campaign($this->ose);
        $dept = $this->generator->create_dept($first, ['name' => 'Clinique']);
        $this->generator->create_dept_head($dept, $head->id);
        $this->generator->create_source_def($first, ['title' => 'Planning', 'deptid' => $dept->id,
            'duedate' => $first->startdate + DAYSECS]);
        $this->generator->create_source_def($first, ['title' => 'Missions', 'depositorid' => $head->id]);

        $second = $this->generator->create_campaign($this->ose, ['previousid' => $first->id], ['departments', 'sourcedefs']);

        $this->assertEquals($first->id, $second->previousid);
        $newdept = $DB->get_record('ose_dept', ['campaignid' => $second->id], '*', MUST_EXIST);
        $this->assertSame('Clinique', $newdept->name);
        $this->assertNotEquals($dept->id, $newdept->id);
        $this->assertTrue($DB->record_exists('ose_dept_head', ['deptid' => $newdept->id, 'userid' => $head->id]));

        $planning = $DB->get_record('ose_source_def', ['campaignid' => $second->id, 'title' => 'Planning'], '*', MUST_EXIST);
        $this->assertEquals($newdept->id, $planning->deptid);
        $this->assertEquals($second->startdate + DAYSECS, $planning->duedate);
        $missions = $DB->get_record('ose_source_def', ['campaignid' => $second->id, 'title' => 'Missions'], '*', MUST_EXIST);
        $this->assertEquals($head->id, $missions->depositorid);

        // La campagne d'origine est intacte.
        $this->assertSame(1, $DB->count_records('ose_dept', ['campaignid' => $first->id]));
        $this->assertSame(2, $DB->count_records('ose_source_def', ['campaignid' => $first->id]));
    }

    /**
     * Sources copiées sans les départements : la source d'un département reste à réattribuer.
     */
    public function test_sources_without_departments(): void {
        global $DB;

        $first = $this->generator->create_campaign($this->ose);
        $dept = $this->generator->create_dept($first);
        $this->generator->create_source_def($first, ['deptid' => $dept->id]);

        $second = $this->generator->create_campaign($this->ose, ['previousid' => $first->id], ['sourcedefs']);

        $this->assertSame(0, $DB->count_records('ose_dept', ['campaignid' => $second->id]));
        $copy = $DB->get_record('ose_source_def', ['campaignid' => $second->id], '*', MUST_EXIST);
        $this->assertNull($copy->deptid);
    }

    /**
     * Une reprise annoncée mais pas encore disponible est ignorée, sans erreur ; rien sans option.
     */
    public function test_unavailable_or_no_option(): void {
        global $DB;

        $first = $this->generator->create_campaign($this->ose);
        $this->generator->create_dept($first);

        $this->assertFalse(campaign_seeder::options()['importtemplates']['available']);
        $second = $this->generator->create_campaign($this->ose, ['previousid' => $first->id], ['importtemplates']);
        $this->assertSame(0, $DB->count_records('ose_dept', ['campaignid' => $second->id]));
        $this->assertSame(['importtemplates'], json_decode($second->seedoptions));
    }

    /**
     * Les missions et les réglages des connecteurs passent à la nouvelle année avec les agents
     * repris ; le récapitulatif annonce ce qui sera copié ; l'assistant ne propose pas une reprise
     * indisponible.
     */
    public function test_missions_and_connectors_are_carried_over(): void {
        global $DB, $USER;

        $first = $this->generator->create_campaign($this->ose);
        $agent = $this->generator->create_agent($first, ['lastname' => 'Hébrard']);
        $missionid = \mod_ose\local\activity\mission_manager::save_mission(
            $first,
            ['label' => 'Référent', 'eqtd' => '12.5'],
            $USER->id
        );
        \mod_ose\local\activity\mission_manager::assign($first, $missionid, $agent->id, '', 'Note', $USER->id);
        \mod_ose\local\connector\sync_manager::set_options($first->id, 'hal', ['alwaysagents' => [(int) $agent->id]]);

        $selected = ['agents', 'missions', 'connectors', 'importtemplates'];
        $this->assertSame(['agents' => 1, 'missions' => 1, 'connectors' => 1], campaign_seeder::preview($first, $selected));

        $second = $this->generator->create_campaign($this->ose, ['previousid' => $first->id], $selected);
        $newagent = $DB->get_record('ose_agent', ['campaignid' => $second->id], '*', MUST_EXIST);
        $mission = $DB->get_record('ose_mission', ['campaignid' => $second->id], '*', MUST_EXIST);
        $this->assertSame('Référent', $mission->label);
        $this->assertEquals(12.5, $mission->eqtd);
        $this->assertTrue($DB->record_exists('ose_mission_agent', ['missionid' => $mission->id, 'agentid' => $newagent->id]));
        // Les options désignent l'agent de la nouvelle campagne, jamais celui de l'an passé.
        $options = \mod_ose\local\connector\sync_manager::options($second->id, 'hal');
        $this->assertSame([(int) $newagent->id], $options['alwaysagents']);

        // L'assistant ne montre que les reprises disponibles.
        $form = new \mod_ose\form\campaign_wizard_form(null, ['step' => campaign_seeder::STEP_REFERENTIALS,
            'oseid' => $this->ose->id, 'previous' => [0 => '-']]);
        $html = $form->render();
        $this->assertStringContainsString('seed_connectors', $html);
        $this->assertStringNotContainsString('seed_importtemplates', $html);
    }

    /**
     * Les pages où l'on saisit les dates d'une campagne avertissent tant que le fuseau du site
     * n'est pas imposé.
     */
    public function test_timezone_warning(): void {
        global $CFG;

        $CFG->forcetimezone = '99';
        $this->assertFalse(\mod_ose\local\timezone_check::forced());
        $this->assertNotSame('', \mod_ose\local\timezone_check::warning());
        $CFG->forcetimezone = 'Europe/Paris';
        $this->assertTrue(\mod_ose\local\timezone_check::forced());
        $this->assertSame('', \mod_ose\local\timezone_check::warning());
    }

    /**
     * Chaque étape de l'assistant a ses options, et toutes ont leur libellé.
     */
    public function test_options_by_step(): void {
        $this->assertSame(['settings'], array_keys(campaign_seeder::options_for_step(campaign_seeder::STEP_SETTINGS)));
        $this->assertContains('departments', array_keys(campaign_seeder::options_for_step(campaign_seeder::STEP_REFERENTIALS)));
        $this->assertContains('forecast', array_keys(campaign_seeder::options_for_step(campaign_seeder::STEP_SEEDDATA)));
        foreach (array_keys(campaign_seeder::options()) as $key) {
            $this->assertTrue(get_string_manager()->string_exists('seed_' . $key, 'mod_ose'));
        }
    }
}
