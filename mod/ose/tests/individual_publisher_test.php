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

use mod_ose\local\calc\decimal;
use mod_ose\local\campaign_manager;
use mod_ose\local\output\bilan;
use mod_ose\local\output\individual;
use mod_ose\local\output\individual_publisher;

/**
 * Sorties d'une campagne validée à l'échelle de l'établissement : mise à disposition des OSE
 * individuels en tâche de fond, reprenable sans doublon ; bilan affiché page par page avec des
 * totaux lus en flux.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\output\individual_publisher
 * @covers    \mod_ose\task\publish_individuals
 * @covers    \mod_ose\local\output\bilan
 */
final class individual_publisher_test extends \advanced_testcase {
    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \stdClass[] Agents validés. */
    private $agents = [];

    /**
     * Campagne au préréglage 2025-2026, validée, trois agents validés avec leur compte.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        $this->redirectEmails();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        foreach (['Bernard', 'Martin', 'Petit'] as $index => $lastname) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $agent = $this->generator->create_agent($this->campaign, ['lastname' => $lastname, 'userid' => $user->id]);
            $this->generator->create_validated_line($this->campaign, $agent, 'missions', ['mission' => 'M',
                'eqtd' => (string) (10 * ($index + 1)), 'renouveler' => 'Non', 'commentaire' => ''], 'ssp');
            $this->generator->validate_agent($this->campaign, $agent);
            $this->agents[$lastname] = $agent;
        }
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
    }

    /**
     * Mise à disposition en tâche de fond : enregistrée avec son avancement, une notification
     * par agent, rien en double si la tâche est rejouée.
     */
    public function test_queue_and_process(): void {
        global $DB;

        $run = individual_publisher::queue($this->campaign, 0, (int) get_admin()->id);
        $this->assertSame(individual_publisher::STATE_QUEUED, $run->state);
        $this->assertSame(3, (int) $run->total);
        $this->assertTrue(individual_publisher::is_active((int) $this->campaign->id));
        // Relancer pendant qu'elle attend ne crée pas de seconde mise à disposition.
        $again = individual_publisher::queue($this->campaign, 0, (int) get_admin()->id);
        $this->assertSame((int) $run->id, (int) $again->id);
        $this->assertSame(1, $DB->count_records('ose_publish_run', ['campaignid' => $this->campaign->id]));

        ob_start();
        $this->runAdhocTasks('\mod_ose\task\publish_individuals');
        ob_end_clean();
        $run = individual_publisher::latest((int) $this->campaign->id);
        $this->assertSame(individual_publisher::STATE_DONE, $run->state);
        $this->assertSame(3, (int) $run->published);
        $this->assertFalse(individual_publisher::is_active((int) $this->campaign->id));
        foreach ($this->agents as $agent) {
            $this->assertNotEmpty(individual::published((int) $this->campaign->id, (int) $agent->id));
        }
        $this->assertSame(3, $DB->count_records('ose_notification', ['type' => 'individual']));

        // Une tâche rejouée sur une mise à disposition finie ne fait rien.
        $this->assertTrue(individual_publisher::process((int) $run->id, (int) get_admin()->id));
        $this->assertSame(3, $DB->count_records('ose_notification', ['type' => 'individual']));
    }

    /**
     * Reprise après une panne : la tâche repart de l'agent suivant le dernier traité, et le
     * département choisi borne la mise à disposition.
     */
    public function test_resume_after_failure(): void {
        global $DB;

        individual_publisher::$chunksize = 1;
        $run = individual_publisher::queue($this->campaign, 0, (int) get_admin()->id);
        $ids = array_map(static function (\stdClass $agent): int {
            return (int) $agent->id;
        }, array_values($this->agents));
        sort($ids);
        // Simule une panne après le premier agent : il est publié, la position l'indique.
        individual::publish($this->campaign, [$this->agents['Bernard']], (int) get_admin()->id);
        $DB->update_record('ose_publish_run', (object) ['id' => $run->id, 'position' => $ids[0], 'published' => 1]);
        individual_publisher::failed((int) $run->id, 'Panne');
        $this->assertTrue(individual_publisher::is_active((int) $this->campaign->id));

        $this->assertTrue(individual_publisher::process((int) $run->id, (int) get_admin()->id));
        $run = individual_publisher::latest((int) $this->campaign->id);
        $this->assertSame(individual_publisher::STATE_DONE, $run->state);
        $this->assertSame(3, (int) $run->published);
        $this->assertSame((string) $ids[2], (string) $run->position);
        $this->assertSame('', (string) $run->message);
        $this->assertSame(3, $DB->count_records('ose_notification', ['type' => 'individual']));
        individual_publisher::$chunksize = 50;
    }

    /**
     * Une campagne qui n'est pas validée ne met rien à disposition.
     */
    public function test_queue_requires_validated_campaign(): void {
        global $DB;

        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VERIFICATION, ['id' => $this->campaign->id]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->expectException(\moodle_exception::class);
        individual_publisher::queue($campaign, 0, (int) get_admin()->id);
    }

    /**
     * Bilan page par page : les totaux lus en flux sont ceux de toutes les lignes du filtre.
     */
    public function test_bilan_totals(): void {
        $campaignid = (int) $this->campaign->id;
        $agents = bilan::agents($campaignid);
        $this->assertCount(3, $agents);
        $sorted = bilan::agents($campaignid, [], 'name', 'DESC');
        $this->assertSame('Petit', reset($sorted)->lastname);
        $totals = bilan::totals($campaignid, array_keys($agents));
        $this->assertNotEmpty($totals);

        // Somme agent par agent des valeurs enregistrées : même résultat.
        $expected = [];
        foreach (bilan::values($campaignid, array_keys($agents)) as $values) {
            foreach ($values as $item => $value) {
                $number = decimal::of((string) $value);
                if ($number && isset($totals[$item])) {
                    $expected[$item] = ($expected[$item] ?? decimal::zero())->add($number);
                }
            }
        }
        foreach ($totals as $item => $total) {
            $this->assertSame(0, $total->cmp($expected[$item] ?? decimal::zero()), $item);
        }
        // Une page d'un seul agent ne charge que ses lignes.
        $one = bilan::rows(
            $this->campaign,
            new \mod_ose\local\prefill\settings($campaignid),
            [],
            [$this->agents['Martin']->id => $agents[$this->agents['Martin']->id]]
        );
        $this->assertCount(1, $one);
    }
}
