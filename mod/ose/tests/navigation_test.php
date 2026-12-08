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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/ose/locallib.php');

/**
 * Tests de la barre de navigation et des aides de rendu : chacun ne voit que ce que ses capacités
 * et ses responsabilités permettent.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    ::ose_render_navlinks
 * @covers    ::ose_render_actions
 * @covers    ::ose_render_status_badge
 * @covers    ::ose_format_date
 * @covers    ::ose_get_campaign
 * @covers    \mod_ose\output\campaign_timeline
 * @covers    \mod_ose\output\list_filters
 */
final class navigation_test extends \advanced_testcase {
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
     * Barre de navigation d'un utilisateur inscrit avec un rôle.
     *
     * @param string $role Nom court du rôle.
     * @return string HTML
     */
    private function navlinks_for(string $role): string {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, $role);
        $this->setUser($user);
        $cm = get_coursemodule_from_instance('ose', $this->ose->id);
        return ose_render_navlinks($cm, $this->context);
    }

    /**
     * La destination de la page courante est mise en évidence, y compris depuis une page qui en dépend.
     */
    public function test_navlinks_current_page(): void {
        global $PAGE;

        $this->generator->create_campaign($this->ose);
        $PAGE->set_url('/mod/ose/batch.php', ['id' => $this->ose->cmid]);
        $html = $this->navlinks_for('editingteacher');
        $pattern = '~href="[^"]*sources\.php[^"]*" class="[^"]*btn-primary"\s+aria-current="page"~';
        $this->assertMatchesRegularExpression($pattern, $html);
        $this->assertSame(1, substr_count($html, 'aria-current'));
    }

    /**
     * Chaque rôle standard a sa barre.
     */
    public function test_navlinks_by_role(): void {
        $this->generator->create_campaign($this->ose);

        $agent = $this->navlinks_for('student');
        $this->assertStringContainsString(get_string('navdeclaration', 'mod_ose'), $agent);
        $this->assertStringNotContainsString(get_string('navcampaign', 'mod_ose'), $agent);
        $this->assertStringNotContainsString(get_string('navdashboard', 'mod_ose'), $agent);
        $this->assertStringNotContainsString('administration.php', $agent);

        $board = $this->navlinks_for('teacher');
        $this->assertStringContainsString('dashboard.php', $board);
        $this->assertStringNotContainsString('campaign.php', $board);
        $this->assertStringNotContainsString('view.php', $board);

        $manager = $this->navlinks_for('editingteacher');
        $this->assertStringContainsString('campaign.php', $manager);
        $this->assertStringContainsString('dashboard.php', $manager);
        $this->assertStringContainsString('administration.php', $manager);
        $this->assertStringNotContainsString('view.php', $manager);
        // Gestionnaire et direction sont la même personne : le rôle a aussi les gestes de la direction.
        foreach (['validateplan', 'managerecords', 'manageappeals', 'managecampaign', 'verify'] as $capability) {
            $this->assertTrue(has_capability('mod/ose:' . $capability, $this->context), $capability);
        }
        $this->assertStringContainsString('plan_admin.php', $manager);
        $this->assertStringContainsString('record.php', $manager);
        $this->assertStringContainsString('claims.php', $manager);
    }

    /**
     * Une destination dont la page n'est pas encore livrée n'apparaît pas : pas de lien mort.
     */
    public function test_navlinks_hide_pages_not_delivered(): void {
        global $CFG;

        $html = $this->navlinks_for('editingteacher');
        preg_match_all('#/mod/ose/([a-z_]+\.php)#', $html, $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $script) {
            $this->assertFileExists($CFG->dirroot . '/mod/ose/' . $script);
        }
    }

    /**
     * Boutons, badge et date.
     */
    public function test_render_helpers(): void {
        $this->assertSame('–', trim(ose_render_actions([])));
        $html = ose_render_actions(['Ouvrir' => new \moodle_url('/mod/ose/campaign.php', ['id' => 3])]);
        $this->assertStringContainsString('btn btn-sm btn-secondary', $html);
        $this->assertStringContainsString('>Ouvrir</a>', $html);

        $badge = ose_render_status_badge('En cours', 'badge-info');
        $this->assertStringContainsString('badge badge-info', $badge);
        $this->assertStringContainsString('En cours', $badge);

        $this->assertSame('–', ose_format_date(0));
        $this->assertNotSame('–', ose_format_date(time()));
    }

    /**
     * La campagne d'une autre instance ne s'ouvre pas depuis celle-ci.
     */
    public function test_get_campaign_stays_in_its_instance(): void {
        $this->assertNull(ose_get_campaign($this->ose));
        $mine = $this->generator->create_campaign($this->ose);
        $this->assertEquals($mine->id, ose_get_campaign($this->ose)->id);

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $foreign = $this->generator->create_campaign($other);
        $this->expectException(\dml_missing_record_exception::class);
        ose_get_campaign($this->ose, $foreign->id);
    }

    /**
     * Frise : les étapes passées sont faites, une seule est en cours, les autres à venir.
     */
    public function test_timeline(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('core');

        $campaign = $this->generator->create_campaign($this->ose, ['state' => 'controle']);
        $data = (new \mod_ose\output\campaign_timeline($campaign))->export_for_template($output);

        $this->assertCount(7, $data->steps);
        $this->assertSame([false, false, true, false, false, false, false], array_column($data->steps, 'current'));
        $this->assertSame(get_string('stepdone', 'mod_ose'), $data->steps[1]['badge']['label']);
        $this->assertSame(get_string('steptocome', 'mod_ose'), $data->steps[3]['badge']['label']);
        $this->assertStringContainsString(get_string('state_controle', 'mod_ose'), $data->currentsentence);
    }

    /**
     * Filtres : les paramètres qui ne sont pas des filtres sont gardés en champs cachés.
     */
    public function test_list_filters(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('core');

        $url = new \moodle_url('/mod/ose/journal.php', ['id' => 3, 'campaignid' => 5, 'search' => 'x', 'page' => 2]);
        $filters = new \mod_ose\output\list_filters($url, ['campaignid'], 'x', 'Action', [
            'campaignid' => ['label' => 'Campagne', 'options' => [0 => 'Toutes', 5 => '2025-2026'], 'selected' => 5],
        ]);
        $data = $filters->export_for_template($output);

        $this->assertEquals([['name' => 'id', 'value' => 3]], $data->hidden);
        $this->assertSame('x', $data->search);
        $this->assertSame([false, true], array_column($data->selects[0]['options'], 'selected'));
        $this->assertStringNotContainsString('campaignid', $data->reseturl);
    }
}
