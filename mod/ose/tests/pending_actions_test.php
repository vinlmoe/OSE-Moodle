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

use mod_ose\local\pending_actions;

/**
 * Actions en attente du gestionnaire : la plus pressante d'abord, seulement celles qui ont un
 * objet, seulement à qui peut agir.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\pending_actions
 */
final class pending_actions_test extends \advanced_testcase {
    /**
     * Un arbitrage, un nom à rapprocher et un recalcul à confirmer : dans cet ordre pour le
     * gestionnaire ; rien pour un agent.
     */
    public function test_order_and_rights(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $cm = get_coursemodule_from_instance('ose', $ose->id);
        $context = \context_module::instance($cm->id);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $generator->create_campaign($ose);

        $manager = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $agent = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($manager);
        $this->assertSame([], pending_actions::get($context, $cm, $campaign), 'Rien en attente : rien d\'affiché.');

        $DB->insert_record('ose_recalc_run', (object) ['campaignid' => $campaign->id, 'status' => 'ready']);
        $DB->insert_record('ose_unmatched', (object) ['campaignid' => $campaign->id, 'rawname' => 'Durand P.',
            'normkey' => 'durand p', 'source' => 'test', 'status' => 'pending']);
        $DB->insert_record('ose_unmatched', (object) ['campaignid' => $campaign->id, 'rawname' => 'Martin',
            'normkey' => 'martin', 'source' => 'test', 'status' => 'resolved']);
        $DB->insert_record('ose_reassign_proposal', (object) ['campaignid' => $campaign->id, 'state' => 'arbitration',
            'coagentids' => '', 'reason' => 'Test']);

        $actions = pending_actions::get($context, $cm, $campaign);
        $this->assertSame([
            get_string('pendingarbitrations', 'mod_ose', 1),
            get_string('pendingnames', 'mod_ose', 1),
            get_string('pendingrecalc', 'mod_ose', 1),
        ], array_keys($actions));
        $this->assertStringContainsString('/mod/ose/reassign.php', reset($actions)->out(false));

        $this->setUser($agent);
        $this->assertSame([], pending_actions::get($context, $cm, $campaign));
    }
}
