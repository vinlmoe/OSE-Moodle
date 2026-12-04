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

/**
 * Tests de la machine à états des campagnes : transitions permises et refusées, motif des retours
 * en arrière, campagne unique en cours, transition concurrente, journalisation, prévisionnel.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\campaign_manager
 * @covers    \mod_ose\local\journal
 */
final class campaign_state_machine_test extends \advanced_testcase {
    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /**
     * Prépare une activité et un gestionnaire connecté.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
    }

    /**
     * Une campagne naît en préparation, prévisionnel fermé, et sa création est journalisée.
     */
    public function test_create(): void {
        global $DB;

        $sink = $this->redirectEvents();
        $campaign = $this->generator->create_campaign($this->ose, ['label' => '2025-2026']);

        $this->assertSame(campaign_manager::STATE_PREPARATION, $campaign->state);
        $this->assertSame(campaign_manager::FORECAST_FERME, $campaign->forecaststate);
        $this->assertTrue($DB->record_exists('ose_log', ['campaignid' => $campaign->id, 'action' => 'campaign_created']));
        $events = array_filter($sink->get_events(), static function ($event) {
            return $event instanceof \mod_ose\event\campaign_created;
        });
        $this->assertCount(1, $events);
    }

    /**
     * Deux campagnes d'une même instance ne portent pas le même libellé.
     */
    public function test_label_is_unique(): void {
        $this->generator->create_campaign($this->ose, ['label' => '2025-2026']);
        $this->expectException(\moodle_exception::class);
        $this->generator->create_campaign($this->ose, ['label' => '2025-2026']);
    }

    /**
     * Graphe des transitions du réalisé : l'état suivant, et les seuls retours prévus.
     */
    public function test_allowed_transitions(): void {
        $this->assertSame(['collecte' => false], campaign_manager::allowed_transitions('preparation'));
        $this->assertSame(['controle' => false, 'preparation' => true], campaign_manager::allowed_transitions('collecte'));
        $this->assertSame(['declaration' => false, 'collecte' => true], campaign_manager::allowed_transitions('controle'));
        $this->assertSame(['verification' => false, 'controle' => true], campaign_manager::allowed_transitions('declaration'));
        $this->assertSame(['validee' => false, 'declaration' => true], campaign_manager::allowed_transitions('verification'));
        $this->assertSame(['cloturee' => false, 'verification' => true], campaign_manager::allowed_transitions('validee'));
        $this->assertSame([], campaign_manager::allowed_transitions('cloturee'));
        $this->assertSame([], campaign_manager::allowed_transitions('inconnu'));
    }

    /**
     * Une campagne parcourt les sept états dans l'ordre, chaque transition étant journalisée.
     */
    public function test_forward_through_all_states(): void {
        global $DB;

        $campaign = $this->generator->create_campaign($this->ose);
        $sink = $this->redirectEvents();
        $campaign = $this->generator->transition($campaign, campaign_manager::STATE_CLOTUREE);

        $this->assertSame(campaign_manager::STATE_CLOTUREE, $DB->get_field('ose_campaign', 'state', ['id' => $campaign->id]));
        $this->assertSame(6, $DB->count_records('ose_log', ['campaignid' => $campaign->id, 'action' => 'campaign_state_changed']));
        $events = array_filter($sink->get_events(), static function ($event) {
            return $event instanceof \mod_ose\event\campaign_state_changed;
        });
        $this->assertCount(6, $events);
        $last = end($events);
        $this->assertSame('validee', $last->other['from']);
        $this->assertSame('cloturee', $last->other['to']);
    }

    /**
     * On ne saute pas d'étape.
     */
    public function test_skipping_a_state_is_refused(): void {
        $campaign = $this->generator->create_campaign($this->ose);
        $this->expectExceptionMessage(get_string('error:transitionnotallowed', 'mod_ose'));
        campaign_manager::transition($campaign->id, 'preparation', 'controle');
    }

    /**
     * Un retour ne remonte que d'un état : de la vérification, on ne revient pas au contrôle.
     */
    public function test_backward_not_in_the_list_is_refused(): void {
        $campaign = $this->generator->create_campaign($this->ose, ['state' => 'verification']);
        $this->expectExceptionMessage(get_string('error:transitionnotallowed', 'mod_ose'));
        campaign_manager::transition($campaign->id, 'verification', 'controle', 'Motif');
    }

    /**
     * Un retour en arrière exige un motif, et le motif est consigné.
     */
    public function test_backward_requires_a_reason(): void {
        global $DB;

        $campaign = $this->generator->create_campaign($this->ose, ['state' => 'controle']);
        try {
            campaign_manager::transition($campaign->id, 'controle', 'collecte', '   ');
            $this->fail('Un retour en arrière sans motif doit être refusé.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reasonrequired', $e->errorcode);
        }
        $this->assertSame('controle', $DB->get_field('ose_campaign', 'state', ['id' => $campaign->id]));

        campaign_manager::transition($campaign->id, 'controle', 'collecte', 'Source manquante');
        $this->assertSame('collecte', $DB->get_field('ose_campaign', 'state', ['id' => $campaign->id]));
        $logs = $DB->get_records('ose_log', ['campaignid' => $campaign->id, 'action' => 'campaign_state_changed'], 'id DESC');
        $detail = json_decode(reset($logs)->detail);
        $this->assertTrue($detail->backward);
        $this->assertSame('Source manquante', $detail->reason);
    }

    /**
     * Chacun des quatre retours prévus est permis avec un motif.
     */
    public function test_each_allowed_backward(): void {
        global $DB;

        foreach (campaign_manager::BACKWARD as $from => $to) {
            $course = $this->getDataGenerator()->create_course();
            $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
            $campaign = $this->generator->create_campaign($ose, ['state' => $from]);
            campaign_manager::transition($campaign->id, $from, $to, 'Motif');
            $this->assertSame($to, $DB->get_field('ose_campaign', 'state', ['id' => $campaign->id]));
        }
    }

    /**
     * Aucun retour depuis la clôture, et plus aucune écriture : libellé, dates, prévisionnel.
     */
    public function test_closed_campaign_is_read_only(): void {
        $campaign = $this->generator->create_campaign($this->ose, ['state' => 'cloturee']);

        foreach (
            [
            static function () use ($campaign) {
                campaign_manager::transition($campaign->id, 'cloturee', 'validee', 'Motif');
            },
            static function () use ($campaign) {
                campaign_manager::forecast_transition($campaign->id, 'ferme', 'ouvert');
            },
            static function () use ($campaign) {
                campaign_manager::update($campaign, (object) ['label' => 'Autre', 'startdate' => 1, 'enddate' => 2]);
            },
            ] as $write
        ) {
            try {
                $write();
                $this->fail('Une campagne clôturée ne doit plus être modifiable.');
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['error:campaignclosed', 'error:transitionnotallowed']);
            }
        }
    }

    /**
     * Transition concurrente : le second gestionnaire, qui agit depuis un état périmé, est refusé.
     */
    public function test_concurrent_transition_is_refused(): void {
        global $DB;

        $campaign = $this->generator->create_campaign($this->ose);
        // Les deux gestionnaires ont affiché la campagne en préparation ; le premier l'ouvre.
        campaign_manager::transition($campaign->id, 'preparation', 'collecte');
        try {
            campaign_manager::transition($campaign->id, 'preparation', 'collecte');
            $this->fail('Une transition demandée depuis un état périmé doit être refusée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:statechanged', $e->errorcode);
        }
        $this->assertSame('collecte', $DB->get_field('ose_campaign', 'state', ['id' => $campaign->id]));
        $this->assertSame(1, $DB->count_records('ose_log', ['campaignid' => $campaign->id, 'action' => 'campaign_state_changed']));
    }

    /**
     * Une seule campagne en cours par instance ; une autre instance n'est pas concernée.
     */
    public function test_single_active_campaign(): void {
        $this->generator->create_campaign($this->ose, ['state' => 'declaration']);
        $second = $this->generator->create_campaign($this->ose);

        try {
            campaign_manager::transition($second->id, 'preparation', 'collecte');
            $this->fail('Deux campagnes ne peuvent pas être en cours à la fois.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:anothercampaignactive', $e->errorcode);
        }

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $elsewhere = $this->generator->create_campaign($other, ['state' => 'collecte']);
        $this->assertSame('collecte', $elsewhere->state);
    }

    /**
     * Une campagne validée qui revient en vérification redevient « en cours » : refusé si une autre l'est.
     */
    public function test_back_to_verification_respects_single_active(): void {
        $first = $this->generator->create_campaign($this->ose, ['state' => 'validee']);
        $this->generator->create_campaign($this->ose, ['state' => 'collecte']);

        $this->expectExceptionMessage(get_string('error:anothercampaignactive', 'mod_ose'));
        campaign_manager::transition($first->id, 'validee', 'verification', 'Réclamation');
    }

    /**
     * Le prévisionnel a sa propre machine, indépendante du réalisé.
     */
    public function test_forecast_machine(): void {
        global $DB;

        $this->assertSame(['ouvert' => false], campaign_manager::allowed_forecast_transitions('ferme'));
        $this->assertSame(['clos' => false, 'ferme' => true], campaign_manager::allowed_forecast_transitions('ouvert'));
        $this->assertSame(['repris' => false, 'ouvert' => true], campaign_manager::allowed_forecast_transitions('clos'));
        $this->assertSame([], campaign_manager::allowed_forecast_transitions('repris'));

        // Le prévisionnel de N reste ouvert pendant que N+1 est en cours.
        $first = $this->generator->create_campaign($this->ose, ['state' => 'validee']);
        $this->generator->create_campaign($this->ose, ['state' => 'collecte']);
        $first = campaign_manager::forecast_transition($first->id, 'ferme', 'ouvert');
        $this->assertSame('ouvert', $first->forecaststate);
        $this->assertSame('validee', $first->state);

        try {
            campaign_manager::forecast_transition($first->id, 'ouvert', 'ferme');
            $this->fail('Un retour en arrière du prévisionnel exige un motif.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reasonrequired', $e->errorcode);
        }
        try {
            campaign_manager::forecast_transition($first->id, 'ferme', 'ouvert');
            $this->fail('Une transition du prévisionnel depuis un état périmé doit être refusée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:statechanged', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records('ose_log', ['campaignid' => $first->id, 'action' => 'campaign_forecast_changed']));
    }

    /**
     * Campagne montrée par défaut : celle en cours, sinon la plus récente non clôturée.
     */
    public function test_get_current(): void {
        $this->assertNull(campaign_manager::get_current($this->ose->id));
        $closed = $this->generator->create_campaign($this->ose, ['state' => 'cloturee']);
        $this->assertEquals($closed->id, campaign_manager::get_current($this->ose->id)->id);
        $active = $this->generator->create_campaign($this->ose, ['state' => 'verification']);
        $this->generator->create_campaign($this->ose);
        $this->assertEquals($active->id, campaign_manager::get_current($this->ose->id)->id);
    }

    /**
     * Réouverture individuelle : pendant la vérification seulement, avec motif et date à venir.
     */
    public function test_reopen_declaration(): void {
        global $DB;

        $agent = $this->getDataGenerator()->create_user();
        $campaign = $this->generator->create_campaign($this->ose, ['state' => 'declaration']);
        try {
            campaign_manager::reopen_declaration($campaign->id, $agent->id, time() + DAYSECS, 'Oubli');
            $this->fail('Une réouverture individuelle hors vérification doit être refusée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reopenwrongstate', $e->errorcode);
        }

        $campaign = $this->generator->transition($campaign, 'verification');
        $this->assertFalse(campaign_manager::is_reopened($campaign, $agent->id));
        try {
            campaign_manager::reopen_declaration($campaign->id, $agent->id, time() - 10, 'Oubli');
            $this->fail('Une date limite passée doit être refusée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:deadlinepast', $e->errorcode);
        }

        $sink = $this->redirectEvents();
        campaign_manager::reopen_declaration($campaign->id, $agent->id, time() + DAYSECS, 'Oubli');
        campaign_manager::reopen_declaration($campaign->id, $agent->id, time() + 2 * DAYSECS, 'Délai allongé');
        $this->assertTrue(campaign_manager::is_reopened($campaign, $agent->id));
        $this->assertSame(1, $DB->count_records('ose_reopening', ['campaignid' => $campaign->id]));
        $this->assertSame(2, $DB->count_records('ose_log', ['campaignid' => $campaign->id, 'action' => 'declaration_reopened']));
        $event = $sink->get_events()[0];
        $this->assertInstanceOf(\mod_ose\event\declaration_reopened::class, $event);
        $this->assertEquals($agent->id, $event->relateduserid);

        // La réouverture ne vaut que pendant la vérification.
        $campaign = $this->generator->transition($campaign, 'validee');
        $this->assertFalse(campaign_manager::is_reopened($campaign, $agent->id));
    }

    /**
     * Modifier les échéances est journalisé ; ne rien changer n'écrit rien.
     */
    public function test_update(): void {
        global $DB;

        $campaign = $this->generator->create_campaign($this->ose);
        $data = (object) ['label' => $campaign->label, 'startdate' => $campaign->startdate, 'enddate' => $campaign->enddate];
        campaign_manager::update($campaign, $data);
        $this->assertSame(0, $DB->count_records('ose_log', ['campaignid' => $campaign->id, 'action' => 'campaign_updated']));

        $data->declarationsdue = $campaign->enddate;
        campaign_manager::update($campaign, $data);
        $this->assertEquals($campaign->enddate, $DB->get_field('ose_campaign', 'declarationsdue', ['id' => $campaign->id]));
        $this->assertSame(1, $DB->count_records('ose_log', ['campaignid' => $campaign->id, 'action' => 'campaign_updated']));
    }
}
