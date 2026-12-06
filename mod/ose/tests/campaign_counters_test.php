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
use mod_ose\local\declaration\declaration_list;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\matching\name_matcher;

/**
 * Page d'arrivée du gestionnaire : compteurs réels des déclarations, actions en attente classées
 * et bornées par les capacités, échéances dépassées, transitions entravées et leurs effets
 * chiffrés, liste des déclarations.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\campaign_counters
 * @covers    \mod_ose\local\campaign_manager
 * @covers    \mod_ose\local\declaration\declaration_list
 */
final class campaign_counters_test extends \advanced_testcase {
    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \stdClass Cours. */
    private $course;

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass[] Agents, par nom. */
    private $agents = [];

    /**
     * Campagne en déclaration, trois agents : une déclaration soumise, une à compléter, un agent
     * sans déclaration.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $this->course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($this->ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $this->set_state(campaign_manager::STATE_DECLARATION);
        $dept = $this->generator->create_dept($this->campaign->id, ['name' => 'Alpha']);
        foreach (['Bernard', 'Martin', 'Petit'] as $lastname) {
            $this->agents[$lastname] = $this->generator->create_agent($this->campaign, ['lastname' => $lastname,
                'firstname' => 'Test', 'deptid' => $lastname === 'Petit' ? 0 : $dept->id]);
        }
        $this->declaration('Bernard', declaration_manager::STATE_SUBMITTED);
        $this->declaration('Martin', declaration_manager::STATE_TOCOMPLETE);
    }

    /**
     * Change l'état de la campagne sans passer par la machine à états.
     *
     * @param string $state État.
     */
    private function set_state(string $state): void {
        global $DB;

        $DB->set_field('ose_campaign', 'state', $state, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
    }

    /**
     * Crée la déclaration d'un agent dans un état donné.
     *
     * @param string $name Nom de l'agent.
     * @param string $state État.
     */
    private function declaration(string $name, string $state): void {
        global $DB;

        $declaration = $this->generator->create_declaration($this->campaign, $this->agents[$name]);
        $DB->update_record('ose_declaration', (object) ['id' => $declaration->id, 'state' => $state,
            'submitcount' => $state === declaration_manager::STATE_SUBMITTED ? 1 : 0]);
    }

    /**
     * Les compteurs comptent les déclarations par état, en une requête groupée.
     */
    public function test_counters(): void {
        $counters = campaign_counters::get($this->campaign);
        $this->assertSame(2, $counters['countdeclarationspublished']);
        $this->assertSame(1, $counters['countdeclarationssubmitted']);
        $this->assertSame(1, $counters['countdeclarationstoverify']);
        $this->assertSame(0, $counters['countdeclarationsvalidated']);
        $this->assertSame(0, $counters['countsourcestocheck']);
    }

    /**
     * Actions en attente : seules celles qui ont un nombre et que l'utilisateur peut traiter,
     * chacune menant à sa liste filtrée.
     */
    public function test_actions(): void {
        $context = \context_module::instance($this->ose->cmid);
        (new name_matcher((int) $this->campaign->id))->match_line('Durand Pierre', 'Emploi du temps', '3');
        $actions = campaign_counters::actions($this->campaign, $context);
        $keys = array_column($actions, 'key');
        $this->assertContains('names', $keys);
        $names = $actions[array_search('names', $keys, true)];
        $this->assertSame(1, $names['count']);
        $this->assertStringContainsString('/mod/ose/names.php', $names['url']->out(false));
        foreach ($actions as $action) {
            $this->assertGreaterThan(0, $action['count']);
        }

        // Un agent (étudiant) n'a aucune de ces actions.
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $this->assertSame([], campaign_counters::actions($this->campaign, $context));
    }

    /**
     * Une échéance n'est dépassée qu'au lendemain de son jour, et seulement tant que sa phase court.
     */
    public function test_overdue(): void {
        $this->campaign->declarationsdue = make_timestamp(2026, 3, 15, 12);
        $this->campaign->sourcesdue = make_timestamp(2026, 1, 15, 12);
        $this->campaign->verificationdue = 0;
        $sameday = make_timestamp(2026, 3, 15, 22);
        $after = make_timestamp(2026, 3, 16, 9);
        $this->assertFalse(campaign_counters::overdue($this->campaign, $sameday)['declarationsdue']);
        $this->assertTrue(campaign_counters::overdue($this->campaign, $after)['declarationsdue']);
        // La collecte est finie : son échéance n'est plus suivie.
        $this->assertFalse(campaign_counters::overdue($this->campaign, $after)['sourcesdue']);
        $this->assertFalse(campaign_counters::overdue($this->campaign, $after)['verificationdue']);
    }

    /**
     * Transition entravée : le motif est connu avant tout envoi, et la machine refuse la même chose.
     */
    public function test_blockers(): void {
        $blockers = campaign_manager::blockers($this->campaign, campaign_manager::STATE_CONTROLE);
        $this->assertSame(['error:declarationssubmitted'], array_column($blockers, 'code'));
        $this->assertNotEmpty($blockers[0]['message']);
        $this->assertSame([], campaign_manager::blockers($this->campaign, campaign_manager::STATE_VERIFICATION));
        try {
            campaign_manager::transition(
                (int) $this->campaign->id,
                campaign_manager::STATE_DECLARATION,
                campaign_manager::STATE_CONTROLE,
                'Retour'
            );
            $this->fail('Retour au contrôle malgré des déclarations soumises');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:declarationssubmitted', $e->errorcode);
        }

        // Une autre campagne en cours empêche d'en ouvrir une seconde.
        $other = $this->generator->create_campaign($this->ose, ['label' => '2026-2027']);
        $codes = array_column(campaign_manager::blockers($other, campaign_manager::STATE_COLLECTE), 'code');
        $this->assertSame(['error:anothercampaignactive'], $codes);
    }

    /**
     * Effets chiffrés : déclarations non soumises closes au passage en vérification, agents non
     * validés au passage en « validée ».
     */
    public function test_impacts(): void {
        $impacts = campaign_manager::impacts($this->campaign, campaign_manager::STATE_VERIFICATION);
        $this->assertSame(['notsubmitted' => 1, 'notvalidated' => 0], $impacts);
        $this->set_state(campaign_manager::STATE_VERIFICATION);
        $impacts = campaign_manager::impacts($this->campaign, campaign_manager::STATE_VALIDEE);
        $this->assertSame(['notsubmitted' => 0, 'notvalidated' => 1], $impacts);
    }

    /**
     * Liste des déclarations : agents sans déclaration compris, filtres, tri et pagination.
     */
    public function test_declaration_list(): void {
        $campaignid = (int) $this->campaign->id;
        [$total, $rows] = declaration_list::page($campaignid, []);
        $this->assertSame(3, $total);
        $this->assertSame(['Bernard', 'Martin', 'Petit'], array_values(array_column($rows, 'lastname')));
        $this->assertSame(declaration_manager::STATE_UNPUBLISHED, end($rows)->declstate);

        [$total] = declaration_list::page($campaignid, ['state' => declaration_manager::STATE_UNPUBLISHED]);
        $this->assertSame(1, $total);
        [$total] = declaration_list::page($campaignid, ['search' => 'mart']);
        $this->assertSame(1, $total);
        $deptid = (int) $this->agents['Bernard']->deptid;
        [$total] = declaration_list::page($campaignid, ['deptid' => $deptid]);
        $this->assertSame(2, $total);

        [, $rows] = declaration_list::page($campaignid, [], 'name', 'DESC', 0, 2);
        $this->assertSame(['Petit', 'Martin'], array_values(array_column($rows, 'lastname')));
        [, $rows] = declaration_list::page($campaignid, [], 'department', 'ASC');
        // Sans département, le nom vide vient en tête, quelle que soit la base.
        $this->assertSame('Petit', reset($rows)->lastname);
    }
}
