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

use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\prefill\generator;

/**
 * Tests des tâches qui n'avaient pas le leur : recalcul des lignes après un changement de
 * paramétrage, génération du préremplissage, synchronisations planifiées des connecteurs.
 * Chacune est reprenable : relancée, elle ne fait rien de plus.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\task\refresh_lines
 * @covers    \mod_ose\task\generate_prefill
 * @covers    \mod_ose\task\sync_hal
 * @covers    \mod_ose\task\sync_hyperplanning
 */
final class tasks_test extends \advanced_testcase {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \stdClass Agent. */
    private $agent;

    /**
     * Une campagne paramétrée avec le jeu livré et un agent.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        global $CFG;

        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $generator->create_campaign($ose);
        $generator->create_config(
            $this->campaign,
            config_manager::import_json(file_get_contents($CFG->dirroot . '/mod/ose/db/presets/2025-2026.json'))
        );
        $this->agent = $generator->create_agent($this->campaign, ['lastname' => 'Lenoir', 'firstname' => 'Karim']);
    }

    /**
     * Sans ligne, rien n'est mis en file ; avec des lignes, une seule tâche par campagne, qui ouvre
     * un recalcul ; une campagne supprimée entre-temps est ignorée sans erreur.
     */
    public function test_refresh_lines(): void {
        global $DB;

        task\refresh_lines::queue((int) $this->campaign->id);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(task\refresh_lines::class));

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $generator->create_declaration_line($this->campaign, $this->agent, ['heures' => '4', 'type_heure' => 'CM']);
        task\refresh_lines::queue((int) $this->campaign->id);
        task\refresh_lines::queue((int) $this->campaign->id);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\refresh_lines::class), 'Une seule tâche par campagne.');
        $this->runAdhocTasks(task\refresh_lines::class);
        $this->assertTrue($DB->record_exists('ose_recalc_run', ['campaignid' => $this->campaign->id]));

        $task = new task\refresh_lines();
        $task->set_custom_data(['campaignid' => 999999]);
        $task->execute();
        $this->assertFalse($DB->record_exists('ose_recalc_run', ['campaignid' => 999999]));
    }

    /**
     * La tâche de génération mène une génération mise en file jusqu'au bout ; rejouée, ou sur une
     * génération disparue, elle ne fait rien.
     */
    public function test_generate_prefill(): void {
        global $DB;

        // La génération se lance en contrôle ou en déclaration.
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_CONTROLE, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $run = generator::queue($this->campaign, (int) get_admin()->id);
        $task = new task\generate_prefill();
        $task->set_custom_data(['runid' => (int) $run->id]);
        ob_start();
        $task->execute();
        $task->execute();
        ob_end_clean();
        $this->assertSame(generator::STATE_DONE, $DB->get_field('ose_prefill_run', 'state', ['id' => $run->id]));
        $this->assertSame(1, $DB->count_records('ose_prefill_run', ['campaignid' => $this->campaign->id]));

        $task->set_custom_data(['runid' => 999999]);
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertFalse($DB->record_exists('ose_prefill_run', ['id' => 999999]));
    }

    /**
     * Les synchronisations planifiées ne font rien tant que le connecteur n'est pas configuré, et
     * ne lisent que les campagnes en collecte ou en contrôle.
     */
    public function test_scheduled_syncs_without_configuration(): void {
        $this->campaign = $this->getDataGenerator()->get_plugin_generator('mod_ose')
            ->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        foreach ([new task\sync_hal(), new task\sync_hyperplanning()] as $task) {
            $this->assertNotSame('', $task->get_name());
            ob_start();
            $task->execute();
            $output = ob_get_clean();
            $this->assertSame('', $output, get_class($task) . ' ne fait rien sans configuration.');
        }
    }
}
