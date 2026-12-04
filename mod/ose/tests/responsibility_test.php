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

use mod_ose\local\responsibility;

/**
 * Tests des responsabilités : déposer une source et suivre un département ne tiennent pas à un rôle
 * mais à une désignation, et la capacité seule n'ouvre rien.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\responsibility
 */
final class responsibility_test extends \advanced_testcase {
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
     * Sans responsabilité, rien ; désigné responsable, son seul département ; retirée, plus rien.
     */
    public function test_department_head(): void {
        $agent = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $campaign = $this->generator->create_campaign($this->ose);
        $clinic = $this->generator->create_dept($campaign, ['name' => 'Clinique']);
        $other = $this->generator->create_dept($campaign, ['name' => 'ESPV']);

        // L'agent a la capacité, comme tous les agents : elle ne suffit pas.
        $this->assertTrue(has_capability('mod/ose:viewdepartment', $this->context, $agent));
        $this->assertFalse(responsibility::can_view_department($this->context, $clinic->id, $agent->id));
        $this->assertSame([], responsibility::departments_headed($campaign->id, $agent->id));

        $this->generator->create_dept_head($clinic, $agent->id);
        $this->assertTrue(responsibility::can_view_department($this->context, $clinic->id, $agent->id));
        $this->assertFalse(responsibility::can_view_department($this->context, $other->id, $agent->id));
        $this->assertSame([(int) $clinic->id], array_map('intval', array_keys(
            responsibility::departments_headed($campaign->id, $agent->id)
        )));

        responsibility::remove_department_head($clinic->id, $agent->id);
        $this->assertFalse(responsibility::can_view_department($this->context, $clinic->id, $agent->id));
    }

    /**
     * La désignation ne remplace pas la capacité : un responsable privé de la capacité ne lit rien.
     */
    public function test_department_head_needs_the_capability(): void {
        global $DB;

        $agent = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $campaign = $this->generator->create_campaign($this->ose);
        $dept = $this->generator->create_dept($campaign);
        $this->generator->create_dept_head($dept, $agent->id);

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/ose:viewdepartment', CAP_PROHIBIT, $roleid, $this->context->id, true);
        $this->assertFalse(responsibility::can_view_department($this->context, $dept->id, $agent->id));
    }

    /**
     * La direction, qui lit toutes les déclarations, lit celles de chaque département.
     */
    public function test_viewall_reads_every_department(): void {
        $board = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $campaign = $this->generator->create_campaign($this->ose);
        $dept = $this->generator->create_dept($campaign);
        $this->assertTrue(responsibility::can_view_department($this->context, $dept->id, $board->id));
    }

    /**
     * Déposer : le déposant désigné, ou un responsable du département à qui la source est confiée.
     */
    public function test_deposit(): void {
        $agent = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $colleague = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $campaign = $this->generator->create_campaign($this->ose);
        $dept = $this->generator->create_dept($campaign);
        $personal = $this->generator->create_source_def($campaign, ['depositorid' => $agent->id]);
        $departmental = $this->generator->create_source_def($campaign, ['deptid' => $dept->id]);
        $unassigned = $this->generator->create_source_def($campaign);

        $this->assertTrue(responsibility::can_deposit($this->context, $personal, $agent->id));
        $this->assertFalse(responsibility::can_deposit($this->context, $personal, $colleague->id));
        $this->assertFalse(responsibility::can_deposit($this->context, $departmental, $agent->id));
        $this->assertFalse(responsibility::can_deposit($this->context, $unassigned, $agent->id));
        $this->assertCount(1, responsibility::sources_to_deposit($campaign->id, $agent->id));
        $this->assertCount(0, responsibility::sources_to_deposit($campaign->id, $colleague->id));

        $this->generator->create_dept_head($dept, $colleague->id);
        $this->assertTrue(responsibility::can_deposit($this->context, $departmental, $colleague->id));
        $this->assertFalse(responsibility::can_deposit($this->context, $departmental, $agent->id));
        $this->assertCount(1, responsibility::sources_to_deposit($campaign->id, $colleague->id));

        responsibility::remove_department_head($dept->id, $colleague->id);
        $this->assertFalse(responsibility::can_deposit($this->context, $departmental, $colleague->id));
    }

    /**
     * Le gestionnaire lui-même ne dépose pas une source dont il n'est pas le déposant désigné.
     */
    public function test_manager_is_not_a_depositor_by_role(): void {
        $manager = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $campaign = $this->generator->create_campaign($this->ose);
        $source = $this->generator->create_source_def($campaign);
        $this->assertFalse(responsibility::can_deposit($this->context, $source, $manager->id));
    }
}
