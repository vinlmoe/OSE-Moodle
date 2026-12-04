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
