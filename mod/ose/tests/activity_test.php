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

use mod_ose\api\activity_tables;
use mod_ose\local\activity\mission_manager;
use mod_ose\local\activity\proof;
use mod_ose\local\activity\ripec_c2;
use mod_ose\local\activity\training;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\config\config_validator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\connector\stage_connector;
use mod_ose\local\connector\sync_manager;
use mod_ose\local\connector\these_connector;
use mod_ose\local\output\individual;
use mod_ose\local\prefill\line_builder;
use mod_ose\local\prefill\settings;
use mod_ose\local\source\analyser;

/**
 * Référentiels d'activités : types de formation et preuves, missions, référents de stage
 * (mod_stage), rôles de thèse (mod_these), tableaux partagés et services web.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\activity\training
 * @covers    \mod_ose\local\activity\proof
 * @covers    \mod_ose\local\activity\mission_manager
 * @covers    \mod_ose\form\mission_form
 * @covers    \mod_ose\form\mission_assign_form
 * @covers    \mod_ose\local\connector\missions_connector
 * @covers    \mod_ose\local\connector\stage_connector
 * @covers    \mod_ose\local\activity\ripec_c2
 * @covers    \mod_ose\local\connector\these_connector
 * @covers    \mod_ose\api\activity_tables
 * @covers    \mod_ose\privacy\provider
 */
final class activity_test extends \advanced_testcase {
    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Module. */
    private $ose;

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \stdClass Cours. */
    private $course;

    /**
     * Campagne en collecte, avec le paramétrage livré.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $this->course->id]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($this->ose, ['state' => campaign_manager::STATE_COLLECTE]);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
    }

    /**
     * Un agent avec son compte.
     *
     * @param string $lastname Nom.
     * @return array [agent, user]
     */
    private function agent_with_user(string $lastname): array {
        $user = $this->getDataGenerator()->create_user(['lastname' => $lastname, 'firstname' => 'Test']);
        $agent = $this->generator->create_agent($this->campaign, ['lastname' => $lastname, 'firstname' => 'Test',
            'userid' => $user->id]);
        return [$agent, $user];
    }

    /**
     * Lignes de source d'un lot.
     *
     * @param int $batchid Lot.
     * @return \stdClass[]
     */
    private function source_lines(int $batchid): array {
        global $DB;
        return array_values($DB->get_records('ose_source_line', ['batchid' => $batchid], 'id'));
    }

    /**
     * La section « Types de formation » se normalise, se contrôle et donne les obligatoires.
     */
    public function test_training_types_section(): void {
        $content = config_manager::normalise($this->generator->config_fixture('preset:2025-2026'));
        $this->assertContains('trainings', config_manager::SECTIONS);
        $mandatory = training::mandatory_labels($content);
        $this->assertCount(2, $mandatory);
        $this->assertSame([], (new config_validator(new formula_evaluator()))->validate($content));

        $content['trainings'][0]['proof'] = 'nobody';
        $messages = (new config_validator(new formula_evaluator()))->validate($content);
        $this->assertCount(1, $messages);

        // Section vide : la liste « formations_obligatoires » reste le repli.
        $content['trainings'] = [];
        $settings = new settings((int) $this->campaign->id, $content);
        $this->assertSame($settings->list('formations_obligatoires'), $settings->mandatory_trainings());

        // Le plus long libellé contenu dans l'intitulé l'emporte, sans égard à la casse.
        $content = config_manager::normalise($this->generator->config_fixture('preset:2025-2026'));
        $type = training::match($content, 'formation initiale à la pédagogie (module 2)');
        $this->assertSame(training::PROOF_AGENT, $type['proof']);
        $this->assertNull(training::match($content, ''));
    }

    /**
     * Une formation obligatoire réalisée apparaît comme telle dans l'OSE individuel.
     */
    public function test_mandatory_training_realised(): void {
        $agent = $this->generator->create_agent($this->campaign);
        $settings = new settings((int) $this->campaign->id);
        [$first, $second] = $settings->mandatory_trainings();
        $this->generator->create_declaration_line($this->campaign, $agent, ['formation' => $first, 'date' => '2026-01-10',
            'realisee' => 'Oui'], 'formations');
        $this->generator->create_declaration_line($this->campaign, $agent, ['formation' => $second, 'date' => '2026-01-11',
            'realisee' => 'Non'], 'formations');
        $this->assertSame([$first => true, $second => false], individual::mandatory($agent, $settings));
    }

    /**
     * Preuve par l'agent : signalée sans pièce, plus avec ; une ligne d'attestation déposée
     * est réputée prouvée.
     */
    public function test_agent_proof(): void {
        global $DB;

        $agent = $this->generator->create_agent($this->campaign);
        $settings = new settings((int) $this->campaign->id);
        $context = \context_module::instance($this->ose->cmid);
        $line = $this->generator->create_declaration_line($this->campaign, $agent, ['formation' => 'Formation initiale à la '
            . 'pédagogie', 'date' => '2026-01-10', 'realisee' => 'Oui'], 'formations');
        $other = $this->generator->create_declaration_line($this->campaign, $agent, ['formation' => 'Autre formation',
            'date' => '2026-01-10', 'realisee' => 'Oui'], 'formations');

        $this->assertTrue(proof::expected($settings, $line));
        $this->assertFalse(proof::expected($settings, $other));
        $this->assertTrue(proof::missing($settings, $line, proof::lines_with_files($context->id)));

        get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'mod_ose',
            'filearea' => proof::AREA, 'itemid' => $line->id, 'filepath' => '/', 'filename' => 'attestation.pdf'], '%PDF-1.4');
        $this->assertFalse(proof::missing($settings, $line, proof::lines_with_files($context->id)));
        $this->assertStringContainsString('attestation.pdf', proof::html(
            $context,
            $settings,
            $line,
            proof::lines_with_files($context->id)
        ));

        $DB->set_field('ose_line', 'flags', line_builder::FLAG_PROOF, ['id' => $other->id]);
        $deposited = $DB->get_record('ose_line', ['id' => $other->id]);
        $this->assertTrue(proof::deposited($deposited));
        $this->assertFalse(proof::expected($settings, $deposited));

        // L'agent et le validateur lisent la preuve ; un tiers non.
        $user = $this->getDataGenerator()->create_user();
        $this->assertFalse(proof::can_view($context, $agent, (int) $user->id));
        $DB->set_field('ose_agent', 'userid', $user->id, ['id' => $agent->id]);
        $this->assertTrue(proof::can_manage($context, $DB->get_record('ose_agent', ['id' => $agent->id]), (int) $user->id));
    }

    /**
     * Une attestation S13 devient une formation suivie, réalisée et prouvée.
     */
    public function test_s13_line_builder(): void {
        $agent = $this->generator->create_agent($this->campaign);
        $builder = new line_builder(new settings((int) $this->campaign->id));
        $line = (object) ['status' => analyser::STATUS_OK, 'sourcetype' => 'S13', 'nodate' => 0,
            'linedate' => make_timestamp(2026, 3, 2), 'cointervention' => 0, 'outofperiod' => 0, 'rawname' => 'X',
            'agentid' => $agent->id, 'data' => json_encode(['training' => 'Formation aux transitions écologiques',
                'title' => 'Climat et élevage', 'hours' => '7', 'date' => '2026-03-02'])];
        $items = $builder->from_source($line, 1, $agent);
        $this->assertCount(1, $items);
        [$rubric, , $data, $flags] = $items[0];
        $this->assertSame('formations', $rubric);
        $this->assertSame('Formation aux transitions écologiques', $data['formation']);
        $this->assertSame('Oui', $data['realisee']);
        $this->assertSame('Climat et élevage', $data['commentaire']);
        $this->assertContains(line_builder::FLAG_PROOF, $flags);
    }

    /**
     * Missions : deux affectations donnent deux lignes de mission préremplies, avec leurs eqTD ;
     * une seconde synchronisation sans changement ne crée pas de lot.
     */
    public function test_missions_connector(): void {
        $a = $this->generator->create_agent($this->campaign);
        $b = $this->generator->create_agent($this->campaign);
        $mission = mission_manager::save_mission($this->campaign, ['label' => 'Référent handicap', 'eqtd' => '12'], 2);
        mission_manager::assign($this->campaign, $mission, (int) $a->id, '', 'Toute l\'année', 2);
        mission_manager::assign($this->campaign, $mission, (int) $b->id, '6,5', '', 2);

        $this->redirectMessages();
        $result = sync_manager::run('missions', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $result->result);
        $lines = $this->source_lines((int) $result->batchid);
        $this->assertCount(2, $lines);
        $eqtd = [];
        $builder = new line_builder(new settings((int) $this->campaign->id));
        foreach ($lines as $line) {
            $this->assertSame(analyser::STATUS_OK, $line->status);
            [[$rubric, , $data]] = $builder->from_source($line, 1, $line->agentid == $a->id ? $a : $b);
            $this->assertSame(line_builder::MISSIONS, $rubric);
            $eqtd[(int) $line->agentid] = $data['eqtd'];
        }
        $this->assertEquals([(int) $a->id => '12', (int) $b->id => '6.5'], $eqtd);

        $again = sync_manager::run('missions', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_UNCHANGED, $again->result);
    }

    /**
     * Mission tenue à plusieurs : eqTD et points RIPEC C2 suivent la quote-part, sauf valeur saisie ;
     * la quote-part se lit dans la ligne préremplie ; dépassements de plafond (groupe, agent) signalés ;
     * export RH.
     */
    public function test_mission_shares_and_ripec_c2(): void {
        $a = $this->generator->create_agent($this->campaign, ['lastname' => 'Arnaud', 'hrid' => 'M10']);
        $b = $this->generator->create_agent($this->campaign, ['lastname' => 'Bertin', 'hrid' => 'M11']);
        $c = $this->generator->create_agent($this->campaign, ['lastname' => 'Colin', 'hrid' => 'M12']);
        $direction = mission_manager::save_mission($this->campaign, ['label' => 'Direction des études', 'eqtd' => '20',
            'c2points' => '30', 'c2group' => 'G1'], 2);
        $relations = mission_manager::save_mission($this->campaign, ['label' => 'Relations internationales',
            'c2points' => '25', 'c2group' => 'G2'], 2);
        mission_manager::assign($this->campaign, $direction, (int) $a->id, '', '', 2, '50');
        mission_manager::assign($this->campaign, $direction, (int) $b->id, '', '', 2, '50 %', '45');
        mission_manager::assign($this->campaign, $relations, (int) $b->id, '', '', 2);

        $byagent = [];
        foreach (mission_manager::assignments((int) $this->campaign->id) as $assignment) {
            $byagent[$assignment->lastname][$assignment->label] = [mission_manager::share($assignment),
                mission_manager::eqtd($assignment), mission_manager::points($assignment)];
        }
        $this->assertEquals([50.0, '10', 15.0], $byagent['Arnaud']['Direction des études']);
        $this->assertEquals([50.0, '10', 45.0], $byagent['Bertin']['Direction des études']);
        $this->assertEquals([100.0, '', 25.0], $byagent['Bertin']['Relations internationales']);
        $this->assertEquals([$direction => 100.0, $relations => 100.0], mission_manager::shares((int) $this->campaign->id));

        // Une quote-part hors de ]0 ; 100] est refusée ; un troisième titulaire porte la somme au-delà de 100 %.
        foreach (['0', '120', 'moitié'] as $wrong) {
            try {
                mission_manager::assign($this->campaign, $direction, (int) $c->id, '', '', 2, $wrong);
                $this->fail('Quote-part acceptée : ' . $wrong);
            } catch (\moodle_exception $error) {
                $this->assertSame('error:missionshare', $error->errorcode);
            }
        }
        mission_manager::assign($this->campaign, $direction, (int) $c->id, '', '', 2, '25');
        $this->assertEquals(125.0, mission_manager::shares((int) $this->campaign->id)[$direction]);

        // Plafonds du jeu livré, en euros ; sans enveloppe, valeur fixe du point (100 €).
        $tutorat = mission_manager::save_mission($this->campaign, ['label' => 'Tutorat', 'c2points' => '100',
            'c2group' => 'G3'], 2);
        $stages = mission_manager::save_mission($this->campaign, ['label' => 'Stages', 'c2points' => '100',
            'c2group' => 'G3'], 2);
        $d = $this->generator->create_agent($this->campaign, ['lastname' => 'Durand', 'hrid' => 'M13']);
        $e = $this->generator->create_agent($this->campaign, ['lastname' => 'Etienne', 'hrid' => 'M14']);
        mission_manager::assign($this->campaign, $tutorat, (int) $d->id, '', '', 2);
        mission_manager::assign($this->campaign, $relations, (int) $d->id, '', '', 2, '100');
        mission_manager::assign($this->campaign, $stages, (int) $e->id, '', '', 2);
        $ripec = new ripec_c2((int) $this->campaign->id);
        $this->assertEquals(['G1' => 18000.0, 'G2' => 12000.0, 'G3' => 6000.0], $ripec->groups());
        $this->assertFalse($ripec->legacy());
        $this->assertSame([12000.0, 'G2'], $ripec->ceiling(['G3', 'G2']));
        $this->assertSame([18000.0, 'G1'], $ripec->ceiling(['G2', 'G1', 'G3']));
        $this->assertEquals(100.0, $ripec->point_value());
        $summary = $ripec->summary();
        $this->assertEquals(['G1' => 15.0], $summary[$a->id]->groups);
        $this->assertEquals(1500.0, $summary[$a->id]->amount);
        $this->assertSame([], $summary[$a->id]->alerts);
        $this->assertEquals(['G1' => 45.0, 'G2' => 25.0], $summary[$b->id]->groups);
        $this->assertEquals(70.0, $summary[$b->id]->total);
        $this->assertEquals(7000.0, $summary[$b->id]->amount);
        $this->assertEquals(7.5, $summary[$c->id]->total);
        // Une mission G3 et une G2 : le plafond le plus élevé (G2, 12 000 €) s'applique.
        $this->assertEquals(125.0, $summary[$d->id]->total);
        $this->assertEquals(12500.0, $summary[$d->id]->rawamount);
        $this->assertEquals(12000.0, $summary[$d->id]->amount);
        $this->assertSame('G2', $summary[$d->id]->ceilinggroup);
        $this->assertTrue($summary[$d->id]->capped);
        $this->assertCount(1, $summary[$d->id]->alerts);
        $this->assertSame($summary[$d->id]->alerts, $ripec->alerts((int) $d->id));
        // Une seule mission G3 : plafond de 6 000 €.
        $this->assertEquals(6000.0, $summary[$e->id]->amount);

        // Enveloppe annuelle répartie au prorata des points : 31 750 € pour 317,5 points font
        // 100 € le point ; Durand et Etienne atteignent leur plafond, les 13 750 € restants se
        // répartissent entre les 92,5 points des autres.
        $content = $this->generator->config_fixture('preset:2025-2026');
        $withbudget = static function (array $content, float $budget): array {
            foreach ($content['variables'] as $index => $variable) {
                if ($variable['id'] === ripec_c2::VAR_BUDGET) {
                    $content['variables'][$index]['value'] = $budget;
                }
            }
            return $content;
        };
        $ripec = new ripec_c2((int) $this->campaign->id, new settings((int) $this->campaign->id, $withbudget($content, 31750)));
        $distribution = $ripec->distribution();
        $this->assertEquals(317.5, $distribution->points);
        $this->assertEqualsWithDelta(13750 / 92.5, $distribution->pointvalue, 0.000001);
        $this->assertEquals(12000.0, $distribution->agents[$d->id]->amount);
        $this->assertEquals(6000.0, $distribution->agents[$e->id]->amount);
        $this->assertEquals(round(15 * 13750 / 92.5, 2), $distribution->agents[$a->id]->amount);
        $this->assertEquals(round(70 * 13750 / 92.5, 2), $distribution->agents[$b->id]->amount);
        $this->assertFalse($distribution->agents[$b->id]->capped);
        $this->assertEqualsWithDelta(31750.0, $distribution->distributed, 0.02);
        $this->assertEquals(0.0, $distribution->leftover);

        // Enveloppe trop large : chacun reçoit son plafond, le reliquat est affiché.
        $large = new settings((int) $this->campaign->id, $withbudget($content, 1000000));
        $ripec = new ripec_c2((int) $this->campaign->id, $large);
        $distribution = $ripec->distribution();
        $this->assertEquals(72000.0, $distribution->distributed);
        $this->assertEquals(928000.0, $distribution->leftover);

        // Export RH : une ligne par affectation, montant de l'agent réparti au prorata des points.
        $ripec = new ripec_c2((int) $this->campaign->id);
        $rows = $ripec->export_rows();
        $this->assertCount(7, $rows);
        $this->assertSame(array_keys(ripec_c2::export_columns()), array_keys($rows[0]));
        $this->assertSame(['M10', 'Direction des études', 'G1', '50', '15', '1500.00', '18000.00', '1500.00'], [$rows[0]['hrid'],
            $rows[0]['mission'], $rows[0]['group'], $rows[0]['share'], $rows[0]['points'], $rows[0]['amount'],
            $rows[0]['ceiling'], $rows[0]['agentamount']]);
        $durand = array_values(array_filter($rows, static function (array $row): bool {
            return $row['hrid'] === 'M13';
        }));
        $this->assertEqualsWithDelta(12000.0, array_sum(array_map(static function (array $row): float {
            return (float) $row['amount'];
        }, $durand)), 0.01);

        // La ligne préremplie porte la quote-part et l'eqTD qui en découle.
        $this->redirectMessages();
        $result = sync_manager::run('missions', $this->campaign, 2);
        $builder = new line_builder(new settings((int) $this->campaign->id));
        $found = false;
        foreach ($this->source_lines((int) $result->batchid) as $line) {
            if ((int) $line->agentid !== (int) $a->id) {
                continue;
            }
            [[, , $data, , $extra]] = $builder->from_source($line, 1, $a);
            $this->assertSame('10', $data['eqtd']);
            $this->assertSame(get_string('missionsharenote', 'mod_ose', '50'), $extra['comment']);
            $found = true;
        }
        $this->assertTrue($found);
    }

    /**
     * Reprise des missions de la campagne précédente, agents rapprochés.
     */
    public function test_missions_copy_from_previous(): void {
        global $DB;

        $old = $this->generator->create_agent($this->campaign, ['lastname' => 'Durand', 'hrid' => 'M1']);
        $gone = $this->generator->create_agent($this->campaign, ['lastname' => 'Parti', 'hrid' => 'M2']);
        $mission = mission_manager::save_mission($this->campaign, ['label' => 'Tutorat'], 2);
        mission_manager::assign($this->campaign, $mission, (int) $old->id, '4', '', 2);
        mission_manager::assign($this->campaign, $mission, (int) $gone->id, '', '', 2);

        $next = $this->generator->create_campaign($this->ose);
        $DB->set_field('ose_campaign', 'previousid', $this->campaign->id, ['id' => $next->id]);
        $next = $DB->get_record('ose_campaign', ['id' => $next->id]);
        $this->generator->create_agent($next, ['lastname' => 'Durand', 'hrid' => 'M1']);
        $this->assertSame([1, 1, 1], mission_manager::copy_from_previous($next, 2));
        // Rejouée, la reprise ne duplique pas la mission.
        $this->assertSame([0, 1, 1], mission_manager::copy_from_previous($next, 2));
        $this->assertCount(1, mission_manager::missions((int) $next->id));
    }

    /**
     * eqTD d'une mission en décimal de bout en bout : la saisie à virgule est gardée exacte,
     * la quote-part se calcule sans flottant, les formulaires refusent ce que l'enregistrement
     * refuse ; la suppression annonce et emporte les affectations.
     */
    public function test_mission_eqtd_decimal_and_delete(): void {
        global $DB;

        $a = $this->generator->create_agent($this->campaign);
        $b = $this->generator->create_agent($this->campaign);
        $mission = mission_manager::save_mission($this->campaign, ['label' => 'Tutorat', 'eqtd' => '0,1'], 2);
        $this->assertSame('0.1', decimal::of($DB->get_field('ose_mission', 'eqtd', ['id' => $mission]))->to_string());
        mission_manager::assign($this->campaign, $mission, (int) $a->id, '', '', 2, '33,3333');
        mission_manager::assign($this->campaign, $mission, (int) $b->id, '2,0001', '', 2);
        $eqtd = [];
        foreach (mission_manager::assignments((int) $this->campaign->id) as $assignment) {
            $eqtd[(int) $assignment->agentid] = mission_manager::eqtd($assignment);
        }
        $this->assertSame([(int) $a->id => '0.0333', (int) $b->id => '2.0001'], $eqtd);

        $this->assertNull(mission_manager::input_error('', 'error:missioneqtd'));
        $this->assertNull(mission_manager::input_error('12,5', 'error:missioneqtd'));
        $this->assertNotNull(mission_manager::input_error('-1', 'error:missioneqtd'));
        $this->assertNotNull(mission_manager::input_error('1e3', 'error:missioneqtd'));
        $this->assertNull(mission_manager::input_error('50 %', 'error:missionshare'));
        $this->assertNotNull(mission_manager::input_error('0', 'error:missionshare'));
        $this->assertNotNull(mission_manager::input_error('100,01', 'error:missionshare'));

        // Les formulaires de la page des missions appliquent les mêmes règles.
        \mod_ose\form\mission_form::mock_submit(['missionlabel' => 'Stage', 'missioneqtd' => 'beaucoup']);
        $form = new \mod_ose\form\mission_form(null, ['groups' => ['G1' => 10.0]]);
        $this->assertNull($form->get_data());
        $this->assertStringContainsString('id_missionc2group', $form->render());
        \mod_ose\form\mission_assign_form::mock_submit(['assignmission' => $mission, 'assignagent' => $a->id,
            'assignshare' => '40', 'assigneqtd' => '1,25']);
        $form = new \mod_ose\form\mission_assign_form(null, ['missions' => [$mission => 'Tutorat'],
            'agents' => [(int) $a->id => 'A']]);
        $this->assertSame('1,25', $form->get_data()->assigneqtd);

        $this->assertSame(2, mission_manager::count_assignments((int) $this->campaign->id, $mission));
        mission_manager::delete_mission($this->campaign, $mission);
        $this->assertSame(0, mission_manager::count_assignments((int) $this->campaign->id, $mission));
        $this->assertFalse($DB->record_exists('ose_mission', ['id' => $mission]));
    }

    /**
     * Activité mod_stage et ses référents.
     *
     * @param string $name Nom (promotion).
     * @param array $pairs [[étudiant, enseignant]].
     * @return int Activité.
     */
    private function stage(string $name, array $pairs): int {
        global $DB;

        $stageid = $DB->insert_record('stage', (object) ['course' => $this->course->id, 'name' => $name,
            'timecreated' => time(), 'timemodified' => time()]);
        foreach ($pairs as [$student, $teacher]) {
            $DB->insert_record('stage_entry_teacher', (object) ['stageid' => $stageid, 'studentid' => $student->id,
                'teacherid' => $teacher->id]);
        }
        return $stageid;
    }

    /**
     * Référents : un instantané sur deux activités donne une ligne par couple ; rejoué sans
     * changement, aucun nouveau lot ; un enseignant sans fiche est signalé.
     */
    public function test_stage_connector(): void {
        global $DB;

        if (!(new stage_connector())->is_configured()) {
            $this->markTestSkipped('mod_stage n\'est pas installé sur ce site de test.');
        }
        [$agent, $teacher] = $this->agent_with_user('Martin');
        $outsider = $this->getDataGenerator()->create_user(['lastname' => 'Externe', 'firstname' => 'Zoé']);
        $s1 = $this->getDataGenerator()->create_user(['lastname' => 'Élève', 'firstname' => 'Un']);
        $s2 = $this->getDataGenerator()->create_user(['lastname' => 'Élève', 'firstname' => 'Deux']);
        $s3 = $this->getDataGenerator()->create_user(['lastname' => 'Élève', 'firstname' => 'Trois']);
        $a1 = $this->stage('A1 2025-2026', [[$s1, $teacher], [$s2, $teacher]]);
        $a2 = $this->stage('A2 2025-2026', [[$s3, $outsider]]);
        $ignored = $this->stage('A3 autre année', [[$s3, $teacher]]);

        $this->assertArrayHasKey($ignored, (new stage_connector())->activities());
        // Sans activité choisie, rien n'est lu : échec dit, sans lot ni instantané.
        $failed = sync_manager::run('stage', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_FAILED, $failed->result);
        $this->assertSame(get_string('connectorerror:noactivity', 'mod_ose'), $failed->message);
        $this->assertSame(0, $DB->count_records('ose_referent'));
        $this->assertFalse((new stage_connector())->has_activities((int) $this->campaign->id));
        sync_manager::set_options((int) $this->campaign->id, 'stage', ['activities' => [$a1, $a2]]);
        $this->assertTrue((new stage_connector())->has_activities((int) $this->campaign->id));
        $this->redirectMessages();
        $sink = $this->redirectEvents();
        $result = sync_manager::run('stage', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $result->result);
        $this->assertSame(['count' => 3, 'unmatched' => 1, 'ignored' => 0], $result->snapshot);
        $events = array_filter($sink->get_events(), static function ($event) {
            return $event instanceof \mod_ose\event\referents_snapshot_saved;
        });
        $this->assertCount(1, $events);

        $lines = $this->source_lines((int) $result->batchid);
        $this->assertCount(3, $lines);
        $statuses = array_count_values(array_column($lines, 'status'));
        $this->assertSame(2, $statuses[analyser::STATUS_OK]);
        $this->assertSame(1, $statuses[analyser::STATUS_ANOMALY]);
        foreach ($lines as $line) {
            if ($line->status === analyser::STATUS_OK) {
                $this->assertEquals($agent->id, $line->agentid);
                $this->assertSame('Enseignant référent', json_decode($line->data, true)['supervisiontype']);
            } else {
                $this->assertStringContainsString(get_string('sourceanomaly:noagentrecord', 'mod_ose'), $line->messages);
            }
        }

        // Instantané : une ligne par couple, lisible par les autres modules.
        $this->assertSame(3, $DB->count_records('ose_referent', ['campaignid' => $this->campaign->id]));
        $this->assertCount(2, activity_tables::students_of_teacher((int) $teacher->id));
        $this->assertSame('Martin Test', activity_tables::referents_of_student((int) $s1->id)[0]->teachername);

        // Rejoué sans changement : pas de nouveau lot, instantané renouvelé.
        $again = sync_manager::run('stage', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_UNCHANGED, $again->result);
        $this->assertSame((int) $result->batchid, (int) $again->batchid);
        $this->assertSame(3, $DB->count_records('ose_referent', ['campaignid' => $this->campaign->id]));

        // Une attribution change dans mod_stage : nouveau lot. Rien n'a été écrit dans mod_stage.
        $DB->delete_records('stage_entry_teacher', ['stageid' => $a2]);
        $this->assertSame(sync_manager::RESULT_CREATED, sync_manager::run('stage', $this->campaign, 2)->result);
        $this->assertSame(3, $DB->count_records('stage_entry_teacher'));
        $this->assertSame(2, $DB->count_records('ose_referent', ['campaignid' => $this->campaign->id]));
    }

    /**
     * Dossier mod_these.
     *
     * @param int $theseid Activité.
     * @param \stdClass $student Étudiant.
     * @param int $status État.
     * @param int $date Soutenance.
     * @param int $directorid Directeur.
     * @param array $jury [[rôle, compte ou 0]].
     * @param int $confidential 1 si confidentiel.
     * @return int Dossier.
     */
    private function dossier(
        int $theseid,
        \stdClass $student,
        int $status,
        int $date,
        int $directorid,
        array $jury,
        int $confidential = 0
    ): int {
        global $DB;

        $id = $DB->insert_record('these_dossier', (object) ['theseid' => $theseid, 'userid' => $student->id,
            'status' => $status, 'title' => 'Thèse de ' . $student->lastname, 'directorid' => $directorid,
            'confidential' => $confidential, 'defensedate' => $date, 'timecreated' => time(), 'timemodified' => time()]);
        foreach ($jury as $index => [$role, $userid]) {
            $DB->insert_record('these_jury', (object) ['dossierid' => $id, 'juryrole' => $role,
                'fullname' => 'Membre ' . $index, 'userid' => $userid, 'sortorder' => $index, 'timecreated' => time()]);
        }
        return $id;
    }

    /**
     * Thèses : seules les soutenances de la période et de l'état minimal sont retenues ; un titre
     * confidentiel n'est pas copié ; les membres sans compte sont comptés.
     */
    public function test_these_connector(): void {
        global $DB;

        if (!(new these_connector())->is_configured()) {
            $this->markTestSkipped('mod_these n\'est pas installé sur ce site de test.');
        }
        [$agent, $teacher] = $this->agent_with_user('Directeur');
        [, $president] = $this->agent_with_user('President');
        $theseid = $DB->insert_record('these', (object) ['course' => $this->course->id, 'name' => 'Thèses',
            'timecreated' => time(), 'timemodified' => time()]);
        $inperiod = make_timestamp(2026, 3, 12);
        $students = [];
        foreach (['Alpha', 'Beta', 'Gamma', 'Delta'] as $name) {
            $students[$name] = $this->getDataGenerator()->create_user(['lastname' => $name]);
        }
        // Retenue : programmée, dans la période ; un membre sans compte, un invité.
        $kept = $this->dossier($theseid, $students['Alpha'], 90, $inperiod, (int) $teacher->id, [['president', $president->id],
            ['member', 0], ['guest', 0], ['director', $teacher->id]], 1);
        // Écartées : état trop bas, hors période, annulée.
        $this->dossier($theseid, $students['Beta'], 60, $inperiod, (int) $teacher->id, []);
        $this->dossier($theseid, $students['Gamma'], 100, make_timestamp(2027, 1, 10), (int) $teacher->id, []);
        $this->dossier($theseid, $students['Delta'], -1, $inperiod, (int) $teacher->id, []);

        sync_manager::set_options((int) $this->campaign->id, 'these', ['activities' => [$theseid]]);
        $this->redirectMessages();
        $result = sync_manager::run('these', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $result->result);
        $this->assertSame(['count' => 2, 'unmatched' => 0, 'ignored' => 1], $result->snapshot);

        $roles = activity_tables::rows(activity_tables::THESES, (int) $this->campaign->id);
        $this->assertSame(['director', 'president'], array_values(array_unique(array_column($roles, 'role'))));
        foreach ($roles as $role) {
            $this->assertEquals($kept, $role->dossierid);
            $this->assertSame('', $role->title, 'Titre confidentiel non copié.');
        }
        $this->assertCount(1, activity_tables::thesis_roles_of_teacher((int) $teacher->id));

        $lines = $this->source_lines((int) $result->batchid);
        $this->assertCount(2, $lines);
        $types = [];
        foreach ($lines as $line) {
            $data = json_decode($line->data, true);
            $types[$data['role']] = $data['supervisiontype'];
            $this->assertSame('2026-03-12', $data['date']);
        }
        $settings = new settings((int) $this->campaign->id);
        $this->assertSame($settings->text('these_role_director'), $types['director']);
        $this->assertSame($settings->text('these_role_president'), $types['president']);

        // État minimal abaissé : le dossier « Beta » entre aussi.
        sync_manager::set_options((int) $this->campaign->id, 'these', ['activities' => [$theseid], 'minstatus' => 60]);
        $this->assertSame(3, sync_manager::run('these', $this->campaign, 2)->snapshot['count']);
        $this->assertSame((int) $agent->id, (int) $DB->get_field_select(
            'ose_thesis_role',
            'MAX(agentid)',
            'campaignid = ? AND role = ?',
            [$this->campaign->id, 'director']
        ));
    }

    /**
     * Confidentialité : missions, instantanés et preuves s'exportent et s'effacent avec la personne.
     */
    public function test_privacy(): void {
        global $DB;

        [$agent, $user] = $this->agent_with_user('Privé');
        $context = \context_module::instance($this->ose->cmid);
        $mission = mission_manager::save_mission($this->campaign, ['label' => 'Tutorat'], 2);
        mission_manager::assign($this->campaign, $mission, (int) $agent->id, '3', '', 2);
        $DB->insert_record('ose_referent', (object) ['campaignid' => $this->campaign->id, 'stageid' => 1,
            'stagename' => 'A1', 'studentid' => 2, 'studentname' => 'Étudiant', 'teacherid' => $user->id,
            'teachername' => 'Privé Test', 'agentid' => $agent->id, 'timesnapshot' => time()]);
        $line = $this->generator->create_declaration_line($this->campaign, $agent, ['formation' => 'Formation initiale à la '
            . 'pédagogie'], 'formations');
        get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'mod_ose',
            'filearea' => proof::AREA, 'itemid' => $line->id, 'filepath' => '/', 'filename' => 'attestation.pdf'], '%PDF');

        $this->assertContains((int) $context->id, array_map(
            'intval',
            \mod_ose\privacy\provider::get_contexts_for_userid((int) $user->id)->get_contextids()
        ));
        $contextlist = new \core_privacy\local\request\approved_contextlist($user, 'mod_ose', [$context->id]);
        \mod_ose\privacy\provider::export_user_data($contextlist);
        $writer = \core_privacy\local\request\writer::with_context($context);
        $exported = $writer->get_data([get_string('privacy:path:activities', 'mod_ose')]);
        $this->assertCount(1, $exported->missions);
        $this->assertCount(1, $exported->referents);
        $this->assertNotEmpty($writer->get_files([get_string('privacy:path:proofs', 'mod_ose'), (string) $line->id]));

        \mod_ose\privacy\provider::delete_data_for_user($contextlist);
        $this->assertSame(0, $DB->count_records('ose_mission_agent'));
        $this->assertSame(0, $DB->count_records('ose_referent'));
        $this->assertSame([], proof::files($context->id, (int) $line->id));
        $this->assertSame(1, $DB->count_records('ose_mission'), 'Le catalogue reste.');
    }

    /**
     * Services web : un tiers sans capacité est refusé ; l'enseignant lit ses propres lignes.
     */
    public function test_web_services_access(): void {
        global $DB;

        $teacher = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $now = time();
        $DB->insert_record('ose_referent', (object) ['campaignid' => $this->campaign->id, 'stageid' => 1,
            'stagename' => 'A1', 'studentid' => $other->id, 'studentname' => 'Étudiant', 'teacherid' => $teacher->id,
            'teachername' => 'Enseignant', 'agentid' => null, 'timesnapshot' => $now]);
        $this->getDataGenerator()->enrol_user($teacher->id, $this->course->id, 'student');
        $this->getDataGenerator()->enrol_user($other->id, $this->course->id, 'student');

        $this->setUser($teacher);
        $result = \core_external\external_api::clean_returnvalue(
            \mod_ose\external\get_referents::execute_returns(),
            \mod_ose\external\get_referents::execute((int) $this->ose->cmid, 0, (int) $teacher->id)
        );
        $this->assertSame((int) $this->campaign->id, $result['campaignid']);
        $this->assertCount(1, $result['referents']);

        $this->setUser($other);
        try {
            \mod_ose\external\get_referents::execute((int) $this->ose->cmid, 0, (int) $teacher->id);
            $this->fail('Un tiers sans capacité ne lit pas les référents d\'un autre.');
        } catch (\required_capability_exception $error) {
            $this->assertSame('nopermissions', $error->errorcode);
        }
        $this->expectException(\required_capability_exception::class);
        \mod_ose\external\get_thesis_roles::execute((int) $this->ose->cmid);
    }

    /**
     * Justificatif de mission (audit A1 à A5) : une mission qui demande la description de l'activité
     * signale la ligne tant qu'elle manque ; l'enregistrement est tracé dans l'historique de la
     * ligne, refusé sur une empreinte périmée, puis figé une fois l'agent validé. Le catalogue
     * refuse deux missions de même libellé et le renommage d'une mission déjà déclarée.
     */
    public function test_mission_proof(): void {
        global $DB;

        [$agent, $user] = $this->agent_with_user('Garnier');
        $context = \context_module::instance($this->ose->cmid);
        $sink = $this->redirectEvents();
        $missionid = mission_manager::save_mission($this->campaign, ['label' => 'Référent handicap', 'eqtd' => '12',
            'proofmode' => proof::MISSION_ACTIVITY], 2);
        // Une modification du référentiel est un événement Moodle (audit G8).
        $events = array_values(array_filter($sink->get_events(), static function ($event): bool {
            return $event instanceof \mod_ose\event\referential_changed;
        }));
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertSame('missions', $events[0]->other['what']);
        $this->assertSame('Référent handicap', $events[0]->other['item']);
        $line = $this->generator->create_declaration_line($this->campaign, $agent, ['mission' => 'referent  HANDICAP',
            'eqtd' => '12'], 'missions');
        $this->assertSame(
            [(int) $line->id => $line->ref],
            proof::missions_missing((int) $this->campaign->id, [$line->id]),
            'Le libellé est rapproché du catalogue sans tenir compte des accents, de la casse ni des espaces.'
        );
        $this->assertSame([(int) $line->id => $line->ref], proof::agent_missions_missing(
            (int) $this->campaign->id,
            (int) $agent->id
        ));

        // Enregistrement : tracé, puis la ligne n'est plus signalée.
        $stamp = proof::stamp((int) $context->id, $line);
        proof::save(
            $context,
            $this->campaign,
            $agent,
            (int) $line->id,
            null,
            'Suivi de quatre étudiants',
            $stamp,
            (int) $user->id
        );
        $this->assertSame([], proof::missions_missing((int) $this->campaign->id, [$line->id]));
        $history = $DB->get_record('ose_line_history', ['lineid' => $line->id, 'action' => 'proof'], '*', MUST_EXIST);
        $this->assertSame('', json_decode($history->olddata, true)['proofnote']);
        $this->assertSame('Suivi de quatre étudiants', json_decode($history->newdata, true)['proofnote']);
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'proof_saved', 'objectid' => $line->id]));

        // Une seconde personne partie du même affichage ne recouvre pas la première.
        try {
            proof::save($context, $this->campaign, $agent, (int) $line->id, null, 'Autre texte', $stamp, (int) $user->id);
            $this->fail('Une empreinte périmée est refusée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:proofstale', $e->errorcode);
        }

        // L'agent validé : le justificatif fonde des eqTD retenus, il est figé.
        $DB->insert_record('ose_verif_agent', (object) ['campaignid' => $this->campaign->id, 'agentid' => $agent->id,
            'state' => \mod_ose\local\verification\vocabulary::AGENT_VALIDATED, 'timemodified' => time()]);
        $fresh = $DB->get_record('ose_line', ['id' => $line->id]);
        $this->assertTrue(proof::frozen($this->campaign, $fresh));
        try {
            proof::save(
                $context,
                $this->campaign,
                $agent,
                (int) $line->id,
                null,
                'Modifié après validation',
                proof::stamp((int) $context->id, $fresh),
                (int) $user->id
            );
            $this->fail('Un justificatif figé ne se modifie plus.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:prooffrozen', $e->errorcode);
        }

        // Catalogue : libellé en double refusé, renommage d'une mission déclarée refusé.
        try {
            mission_manager::save_mission($this->campaign, ['label' => 'REFERENT handicap'], 2);
            $this->fail('Deux missions de même libellé seraient indiscernables.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:missionlabelduplicate', $e->errorcode);
        }
        try {
            mission_manager::save_mission($this->campaign, ['id' => $missionid, 'label' => 'Référente handicap',
                'proofmode' => proof::MISSION_ACTIVITY], 2);
            $this->fail('Renommer détacherait la ligne déclarée de son justificatif.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:missionrenameused', $e->errorcode);
        }
    }
}
