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

use mod_ose\local\activity\council_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\connector\sync_manager;
use mod_ose\local\prefill\generator;
use mod_ose\local\source\analyser;

/**
 * Conseils et élus : référentiel, mandats, reprise, versement (C6) et statut en réunion donné
 * aux réunions préremplies, dont dépend le diviseur du décompte.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\activity\council_manager
 * @covers    \mod_ose\local\connector\councils_connector
 * @covers    \mod_ose\local\source\c6
 * @covers    \mod_ose\local\prefill\line_builder
 * @covers    \mod_ose\local\prefill\generator
 */
final class council_test extends \advanced_testcase {
    /** Statut qui divise par 2,1 dans le barème livré. */
    const ELECTED = 'Elu (titulaire ou suppléant)';

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Module. */
    private $ose;

    /** @var \stdClass Campagne 2025-2026. */
    private $campaign;

    /**
     * Campagne en collecte, avec le paramétrage livré.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course->id]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($this->ose, ['state' => campaign_manager::STATE_COLLECTE]);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
    }

    /**
     * Conseils et membres : intitulés uniques (alias compris), statut pris dans la liste, mandat
     * ordonné ; une suppression emporte les membres et se lit au journal ; campagne close en lecture seule.
     */
    public function test_referential(): void {
        global $DB;

        $agent = $this->generator->create_agent($this->campaign, ['lastname' => 'Bélier']);
        $ca = council_manager::save_council($this->campaign, ['name' => 'Conseil d\'administration',
            'aliases' => "CA\nC.A."], 2);
        $this->assertSame(['CA', 'C.A.'], explode("\n", $DB->get_field('ose_council', 'aliases', ['id' => $ca])));
        foreach (['ca', 'CONSEIL D\'ADMINISTRATION'] as $duplicate) {
            try {
                council_manager::save_council($this->campaign, ['name' => $duplicate], 2);
                $this->fail('Intitulé en double accepté : ' . $duplicate);
            } catch (\moodle_exception $e) {
                $this->assertSame('error:councilduplicate', $e->errorcode);
            }
        }
        // Le conseil se renomme sans se heurter à lui-même.
        $this->assertSame($ca, council_manager::save_council($this->campaign, ['id' => $ca, 'name' => 'CA',
            'aliases' => 'Conseil d\'administration'], 2));

        foreach (
            [['Président', 0, 0, 'error:councilstatus'], [self::ELECTED, make_timestamp(2026, 1, 1),
                make_timestamp(2025, 1, 1), 'error:councilmandate']] as [$status, $start, $end, $error]
        ) {
            try {
                council_manager::save_member($this->campaign, $ca, (int) $agent->id, $status, $start, $end, '', 2);
                $this->fail('Membre accepté : ' . $error);
            } catch (\moodle_exception $e) {
                $this->assertSame($error, $e->errorcode);
            }
        }
        $id = council_manager::save_member($this->campaign, $ca, (int) $agent->id, self::ELECTED, 0, 0, '', 2);
        // Réinscrit, l'agent garde une seule inscription, mise à jour.
        $this->assertSame($id, council_manager::save_member(
            $this->campaign,
            $ca,
            (int) $agent->id,
            'Membre du GT',
            0,
            0,
            'Suppléant',
            2
        ));
        $this->assertSame('Membre du GT', $DB->get_field('ose_council_member', 'meetingstatus', ['id' => $id]));

        council_manager::delete_council($this->campaign, $ca);
        $this->assertSame(0, $DB->count_records('ose_council_member'));
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'council_deleted', 'objectid' => $ca]));

        $closed = clone $this->campaign;
        $closed->state = campaign_manager::STATE_CLOTUREE;
        $this->expectException(\moodle_exception::class);
        council_manager::save_council($closed, ['name' => 'Conseil des études'], 2);
    }

    /**
     * Le statut d'un agent dépend de l'intitulé (nom ou alias, casse et accents ignorés) et de la
     * date de la réunion, bornes du mandat comprises.
     */
    public function test_status_by_mandate(): void {
        $agent = $this->generator->create_agent($this->campaign);
        $council = council_manager::save_council($this->campaign, ['name' => 'Conseil des études', 'aliases' => 'CEVE'], 2);
        council_manager::save_member(
            $this->campaign,
            $council,
            (int) $agent->id,
            self::ELECTED,
            make_timestamp(2025, 9, 1),
            make_timestamp(2026, 1, 31),
            '',
            2
        );
        $index = council_manager::index((int) $this->campaign->id);

        $this->assertSame(self::ELECTED, council_manager::status($index, 'conseil des ETUDES', (int) $agent->id, '2025-09-01'));
        $this->assertSame(self::ELECTED, council_manager::status($index, 'Ceve', (int) $agent->id, '2026-01-31'));
        $this->assertSame('', council_manager::status($index, 'CEVE', (int) $agent->id, '2026-02-01'));
        $this->assertSame(self::ELECTED, council_manager::status($index, 'CEVE', (int) $agent->id, ''));
        $this->assertSame('', council_manager::status($index, 'Autre', (int) $agent->id, '2025-10-01'));
        $this->assertSame('', council_manager::status($index, 'CEVE', (int) $agent->id + 1, '2025-10-01'));
    }

    /**
     * Reprise : seuls les mandats qui courent encore à l'ouverture de la campagne sont repris ;
     * rejouée, elle ne duplique pas les conseils.
     */
    public function test_copy_from_previous(): void {
        global $DB;

        $kept = $this->generator->create_agent($this->campaign, ['lastname' => 'Durand', 'hrid' => 'M1']);
        $ended = $this->generator->create_agent($this->campaign, ['lastname' => 'Huet', 'hrid' => 'M2']);
        $gone = $this->generator->create_agent($this->campaign, ['lastname' => 'Parti', 'hrid' => 'M3']);
        $council = council_manager::save_council($this->campaign, ['name' => 'CA'], 2);
        council_manager::save_member(
            $this->campaign,
            $council,
            (int) $kept->id,
            self::ELECTED,
            make_timestamp(2024, 9, 1),
            make_timestamp(2028, 8, 31),
            '',
            2
        );
        council_manager::save_member(
            $this->campaign,
            $council,
            (int) $ended->id,
            self::ELECTED,
            0,
            make_timestamp(2026, 6, 30),
            '',
            2
        );
        council_manager::save_member($this->campaign, $council, (int) $gone->id, self::ELECTED, 0, 0, '', 2);

        $next = $this->generator->create_campaign($this->ose);
        $DB->set_field('ose_campaign', 'previousid', $this->campaign->id, ['id' => $next->id]);
        $next = $DB->get_record('ose_campaign', ['id' => $next->id]);
        $this->generator->create_config($next, $this->generator->config_fixture('preset:2025-2026'));
        $this->generator->create_agent($next, ['lastname' => 'Durand', 'hrid' => 'M1']);
        $this->generator->create_agent($next, ['lastname' => 'Huet', 'hrid' => 'M2']);

        // Durand repris ; Huet, au mandat échu, ignoré ; Parti, sans agent, compté perdu.
        $this->assertSame([1, 1, 1], council_manager::copy_from_previous($next, 2));
        $this->assertSame([0, 1, 1], council_manager::copy_from_previous($next, 2));
        $this->assertCount(1, council_manager::councils((int) $next->id));
        $this->assertCount(1, council_manager::members((int) $next->id));
    }

    /**
     * Versement : une ligne de source C6 par membre, attribuée à l'agent, avec les dates du mandat ;
     * rejoué sans changement, aucun nouveau lot.
     */
    public function test_connector(): void {
        global $DB;

        $agent = $this->generator->create_agent($this->campaign, ['lastname' => 'Bélier', 'firstname' => 'Arnaud']);
        $council = council_manager::save_council($this->campaign, ['name' => 'CA'], 2);
        council_manager::save_member(
            $this->campaign,
            $council,
            (int) $agent->id,
            self::ELECTED,
            make_timestamp(2025, 9, 1),
            0,
            '',
            2
        );

        $this->redirectMessages();
        $result = sync_manager::run('councils', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $result->result);
        $lines = array_values($DB->get_records('ose_source_line', ['batchid' => $result->batchid], 'id'));
        $this->assertCount(1, $lines);
        $this->assertSame(analyser::STATUS_OK, $lines[0]->status);
        $this->assertSame('C6', $lines[0]->sourcetype);
        $this->assertEquals($agent->id, $lines[0]->agentid);
        $data = json_decode($lines[0]->data, true);
        $this->assertSame(['CA', self::ELECTED, '2025-09-01', ''], [$data['instance'], $data['meetingstatus'],
            $data['mandatestart'], $data['mandateend']]);

        $this->assertSame(sync_manager::RESULT_UNCHANGED, sync_manager::run('councils', $this->campaign, 2)->result);
    }

    /**
     * Préremplissage : une réunion relevée sans statut (S8) prend celui du mandat de l'agent, et
     * son décompte le diviseur des élus ; hors mandat, elle reste sans statut. Un membre versé
     * (C6) siège aux séances de son mandat seulement ; inscrit aussi dans la composition déposée
     * (S7), il n'y est pas compté deux fois.
     */
    public function test_prefill_meeting_status(): void {
        global $DB;

        $belier = $this->generator->create_agent($this->campaign, ['lastname' => 'Bélier', 'campus' => 'Agro']);
        $durand = $this->generator->create_agent($this->campaign, ['lastname' => 'Durand', 'campus' => 'Agro']);
        $ca = council_manager::save_council($this->campaign, ['name' => 'Conseil d\'administration', 'aliases' => 'CA'], 2);
        council_manager::save_member(
            $this->campaign,
            $ca,
            (int) $belier->id,
            self::ELECTED,
            0,
            make_timestamp(2025, 12, 31),
            '',
            2
        );
        council_manager::save_member(
            $this->campaign,
            $ca,
            (int) $durand->id,
            self::ELECTED,
            make_timestamp(2026, 1, 1),
            0,
            '',
            2
        );

        $sources = [];
        foreach (['S6', 'S7', 'S8', 'C6'] as $type) {
            $sources[$type] = $this->generator->create_source_def($this->campaign, ['sourcetype' => $type, 'title' => $type]);
        }
        $line = static function (?\stdClass $agent, array $data, array $date = []): array {
            return ['agentid' => $agent ? $agent->id : null, 'rawname' => $agent ? $agent->lastname : '', 'data' => $data,
                'linedate' => $date ? make_timestamp($date[0], $date[1], $date[2], 12) : 0, 'nodate' => $date ? 0 : 1];
        };
        $this->generator->create_accepted_batch($sources['S8'], [
            $line($belier, ['meeting' => 'CA', 'place' => 'Agro', 'duration' => '2.1', 'presence' => 'Oui'], [2025, 11, 3]),
            $line($belier, ['meeting' => 'CA', 'place' => 'Agro', 'duration' => '4.1', 'presence' => 'Oui'], [2026, 3, 3]),
        ]);
        $this->generator->create_accepted_batch($sources['S6'], [
            $line(null, ['instance' => 'Conseil d\'administration', 'place' => 'Agro', 'duration' => '2.1'], [2025, 12, 4]),
            $line(null, ['instance' => 'Conseil d\'administration', 'place' => 'Agro', 'duration' => '2.1'], [2026, 4, 2]),
        ]);
        $this->generator->create_accepted_batch($sources['S7'], [
            $line($durand, ['instance' => 'CA', 'meetingstatus' => '', 'campus' => '']),
        ]);
        $this->generator->create_accepted_batch($sources['C6'], [
            $line($durand, ['instance' => 'Conseil d\'administration', 'meetingstatus' => self::ELECTED,
                'mandatestart' => '2026-01-01', 'mandateend' => '', 'agentid' => (string) $durand->id, 'agentname' => 'Durand']),
        ]);

        $campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_CONTROLE);
        $run = generator::queue($campaign, 2);
        $this->assertTrue(generator::process((int) $run->id));

        $meetings = [];
        foreach ($DB->get_records('ose_prefill_line', ['campaignid' => $campaign->id, 'rubric' => 'reunions'], 'id') as $row) {
            $data = json_decode($row->data, true);
            $meetings[] = [(int) $row->agentid, $data['date'], $data['statut_reunion'] ?? '', round((float) $row->eqtd, 2)];
        }
        $this->assertEqualsCanonicalizing([
            // Dans le mandat : diviseur des élus (2,1).
            [(int) $belier->id, '2025-11-03', self::ELECTED, 1.0],
            // Mandat échu : diviseur par défaut (4,1).
            [(int) $belier->id, '2026-03-03', '', 1.0],
            // Membre versé : la séance de décembre précède son mandat ; celle d'avril seule compte, une fois.
            [(int) $durand->id, '2026-04-02', self::ELECTED, 1.0],
        ], $meetings);
    }
}
