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

use mod_ose\local\agent_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\department_manager;

/**
 * Tests du référentiel des agents et des départements, dont la protection des données d'absence.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\agent_manager
 * @covers    \mod_ose\local\department_manager
 */
final class agent_test extends \advanced_testcase {
    /** @var \stdClass Cours. */
    private $course;

    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \context_module Contexte de l'activité. */
    private $context;

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /**
     * Prépare une campagne.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $this->course]);
        $this->context = \context_module::instance($this->ose->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($this->ose);
    }

    /**
     * Crée une personne inscrite au cours et lui donne, au besoin, une capacité dans l'activité.
     *
     * @param string|null $capability Capacité accordée.
     * @return \stdClass
     */
    private function user_with(?string $capability): \stdClass {
        global $DB;

        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        if ($capability) {
            $roleid = $this->getDataGenerator()->create_role();
            assign_capability($capability, CAP_ALLOW, $roleid, $this->context->id, true);
            role_assign($roleid, $user->id, $this->context->id);
        }
        return $user;
    }

    /**
     * Les dates d'absence ne se lisent qu'avec managehr ou verify, ou par l'agent pour les siennes.
     */
    public function test_sensitive_data_access(): void {
        $self = $this->user_with(null);
        $colleague = $this->user_with(null);
        $hr = $this->user_with('mod/ose:managehr');
        $verifier = $this->user_with('mod/ose:verify');
        $manager = $this->user_with('mod/ose:managecampaign');
        $start = make_timestamp(2026, 3, 2);
        $agent = $this->generator->create_agent($this->campaign, ['userid' => $self->id, 'onleave' => 1,
            'leavestart' => $start, 'leaveend' => $start + WEEKSECS, 'leaveeqtd' => 12.5, 'quota' => 80]);

        foreach ([$self, $hr, $verifier] as $reader) {
            $this->assertTrue(agent_manager::can_view_sensitive($this->context, $agent, $reader->id));
            $seen = agent_manager::for_reader($this->context, $agent, $reader->id);
            $this->assertEquals($start, $seen->leavestart);
            $this->assertEquals(12.5, $seen->leaveeqtd);
        }
        foreach ([$colleague, $manager] as $reader) {
            $this->assertFalse(agent_manager::can_view_sensitive($this->context, $agent, $reader->id));
            $seen = agent_manager::for_reader($this->context, $agent, $reader->id);
            foreach (agent_manager::SENSITIVE as $field) {
                $this->assertObjectNotHasProperty($field, $seen);
            }
            // Le reste de la fiche reste lisible.
            $this->assertEquals(80, $seen->quota);
            $this->assertSame($agent->lastname, $seen->lastname);
        }
        // La fiche d'origine n'est pas altérée par la lecture.
        $this->assertEquals($start, $agent->leavestart);
        $this->assertEquals($agent->id, agent_manager::get_for_user($this->campaign->id, $self->id)->id);
        $this->assertNull(agent_manager::get_for_user($this->campaign->id, $colleague->id));
    }

    /**
     * Le journal dit quels champs ont changé, jamais les dates d'absence.
     */
    public function test_log_has_no_sensitive_value(): void {
        global $DB;

        $start = make_timestamp(2026, 3, 2);
        $agent = agent_manager::save($this->campaign, (object) ['lastname' => 'Hébrard', 'firstname' => 'Élodie']);
        agent_manager::save($this->campaign, (object) ['id' => $agent->id, 'onleave' => 1, 'leavestart' => $start,
            'leaveend' => $start + WEEKSECS]);

        $logs = $DB->get_records('ose_log', ['campaignid' => $this->campaign->id, 'objecttype' => 'agent'], 'id');
        $this->assertSame(['agent_created', 'agent_updated'], array_values(array_column($logs, 'action')));
        $detail = end($logs)->detail;
        $this->assertStringContainsString('leavestart', $detail);
        $this->assertStringNotContainsString((string) $start, $detail);
    }

    /**
     * Règles de saisie : nom, quotité, dates, motif d'exclusion toujours donné à la main.
     */
    public function test_save_validation(): void {
        $agent = agent_manager::save($this->campaign, (object) ['lastname' => ' Vasseur ', 'firstname' => 'Joséphine']);
        $this->assertSame('Vasseur', $agent->lastname);
        $this->assertEquals(100, $agent->quota);
        $this->assertEquals(1, $agent->included);

        $cases = [
            'lastname' => ['lastname' => ' '],
            'quota' => ['lastname' => 'X', 'quota' => 120],
            'exclusionreason' => ['lastname' => 'X', 'included' => 0, 'exclusionreason' => ''],
            'leaveend' => ['lastname' => 'X', 'leavestart' => 2000, 'leaveend' => 1000],
        ];
        foreach ($cases as $field => $data) {
            $this->assertArrayHasKey($field, agent_manager::validate((object) $data));
            try {
                agent_manager::save($this->campaign, (object) $data);
                $this->fail('Enregistrement attendu en échec : ' . $field);
            } catch (\moodle_exception $exception) {
                $this->assertSame('error:agentinvalid', $exception->errorcode);
            }
        }

        $excluded = agent_manager::save($this->campaign, (object) ['id' => $agent->id, 'included' => 0,
            'exclusionreason' => 'Retraité']);
        $this->assertEquals(0, $excluded->included);
        $this->assertSame('Retraité', $excluded->exclusionreason);
        // Réintégrer efface le motif.
        $this->assertSame('', agent_manager::save($this->campaign, (object) ['id' => $agent->id, 'included' => 1])
            ->exclusionreason);
    }

    /**
     * Une campagne clôturée ne se modifie plus.
     */
    public function test_closed_campaign(): void {
        $closed = $this->generator->create_campaign($this->ose, ['state' => campaign_manager::STATE_CLOTUREE]);
        $this->expectException(\moodle_exception::class);
        agent_manager::save($closed, (object) ['lastname' => 'Marchand']);
    }

    /**
     * Liste : filtres, liste « à compléter » des agents sans département, doublons de courriel.
     */
    public function test_list_filters_and_duplicates(): void {
        $dept = $this->generator->create_dept($this->campaign, ['name' => 'Alpha']);
        $this->generator->create_agent($this->campaign, ['lastname' => 'Hébrard', 'deptid' => $dept->id, 'status' => 'EC',
            'email' => 'meme@example.com']);
        $this->generator->create_agent($this->campaign, ['lastname' => 'Vasseur', 'status' => 'PRAG',
            'email' => 'MEME@example.com']);
        $this->generator->create_agent($this->campaign, ['lastname' => 'Marchand', 'included' => 0,
            'exclusionreason' => 'Retraité']);

        $this->assertSame(3, agent_manager::count($this->campaign->id));
        $this->assertSame(1, agent_manager::count($this->campaign->id, ['deptid' => $dept->id]));
        $this->assertSame(1, agent_manager::count($this->campaign->id, ['status' => 'PRAG']));
        $this->assertSame(1, agent_manager::count($this->campaign->id, ['search' => 'hébr']));
        $this->assertSame(1, agent_manager::count($this->campaign->id, ['included' => 0]));
        // À compléter : inclus et sans département.
        $orphans = agent_manager::get_list($this->campaign->id, ['deptid' => agent_manager::NO_DEPARTMENT, 'included' => 1]);
        $this->assertSame(['Vasseur'], array_values(array_column($orphans, 'lastname')));
        $this->assertEqualsCanonicalizing(['EC', 'PRAG'], array_values(agent_manager::statuses($this->campaign->id)));

        $duplicates = agent_manager::duplicates($this->campaign->id);
        $this->assertCount(1, $duplicates);
        $this->assertCount(2, reset($duplicates));
    }

    /**
     * L'affectation au département est reprise de la campagne précédente.
     */
    public function test_copy_keeps_department(): void {
        global $DB;

        $dept = $this->generator->create_dept($this->campaign, ['name' => 'Alpha']);
        $start = make_timestamp(2026, 3, 2);
        $this->generator->create_agent($this->campaign, ['lastname' => 'Hébrard', 'deptid' => $dept->id, 'onleave' => 1,
            'leavestart' => $start, 'leaveend' => $start + DAYSECS, 'leaveeqtd' => 4]);

        $next = $this->generator->create_campaign($this->ose, ['previousid' => $this->campaign->id], ['departments', 'agents']);

        $copy = $DB->get_record('ose_agent', ['campaignid' => $next->id], '*', MUST_EXIST);
        $newdept = $DB->get_record('ose_dept', ['campaignid' => $next->id], '*', MUST_EXIST);
        $this->assertEquals($newdept->id, $copy->deptid);
        $this->assertSame('Hébrard', $copy->lastname);
        // Un congé appartient à son année : il n'est pas reconduit.
        $this->assertEquals(0, $copy->onleave);
        $this->assertEquals(0, $copy->leavestart);
        $this->assertNull($copy->leaveeqtd);
    }

    /**
     * Départements : un ou deux responsables, nom unique, suppression refusée s'il est utilisé.
     */
    public function test_departments(): void {
        $head1 = $this->getDataGenerator()->create_user();
        $head2 = $this->getDataGenerator()->create_user();
        $head3 = $this->getDataGenerator()->create_user();

        $dept = department_manager::save($this->campaign, (object) ['name' => 'Alpha', 'campus' => ''], [$head1->id, $head2->id]);
        $this->assertEqualsCanonicalizing([$head1->id, $head2->id], array_map('intval', department_manager::heads($dept->id)));
        $this->assertSame([(int) $dept->id => 'Alpha'], department_manager::menu($this->campaign->id));

        department_manager::save($this->campaign, (object) ['id' => $dept->id, 'name' => 'Alpha', 'campus' => ''], [$head3->id]);
        $this->assertEquals([$head3->id], array_values(array_map('intval', department_manager::heads($dept->id))));

        $refused = [[['name' => ' '], []], [['name' => 'Alpha'], []], [['name' => 'Beta'], [$head1->id, $head2->id, $head3->id]]];
        foreach ($refused as [$data, $heads]) {
            try {
                department_manager::save($this->campaign, (object) ($data + ['campus' => '']), $heads);
                $this->fail('Enregistrement attendu en échec : ' . json_encode($data));
            } catch (\moodle_exception $exception) {
                $this->assertStringStartsWith('error:dept', $exception->errorcode);
            }
        }

        $this->generator->create_agent($this->campaign, ['deptid' => $dept->id]);
        try {
            department_manager::delete($this->campaign, $dept->id);
            $this->fail('La suppression aurait dû être refusée.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('error:deptinuse', $exception->errorcode);
        }
        $empty = department_manager::save($this->campaign, (object) ['name' => 'Beta', 'campus' => ''], []);
        department_manager::delete($this->campaign, $empty->id);
        $this->assertCount(1, department_manager::get_all($this->campaign->id));
    }
}
