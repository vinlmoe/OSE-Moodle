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

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\campaign_manager;
use mod_ose\local\output\agent_output;
use mod_ose\local\output\bilan;
use mod_ose\local\output\payment;
use mod_ose\local\output\vocabulary;
use mod_ose\local\prefill\settings;

/**
 * Bilan de paiement : paramétrage 2025-2026 (fixtures), cohérence, comparatif, export.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\output\payment
 * @covers    \mod_ose\local\output\bilan
 * @covers    \mod_ose\local\output\agent_output
 */
final class payment_test extends \advanced_testcase {
    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Campagne. */
    private $campaign;

    /**
     * Campagne au préréglage 2025-2026, validée.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
    }

    /**
     * Agent enseignant-chercheur (service 192, plafond HC 50) et ses lignes validées, chacune une
     * mission dont l'eqTD est saisi, dans le circuit donné.
     *
     * @param array $lines [circuit, eqTD].
     * @param float|null $leave eqTD de congé fixé.
     * @param array $record Champs de l'agent.
     * @return \stdClass Agent.
     */
    private function agent(array $lines, ?float $leave = null, array $record = []): \stdClass {
        $agent = $this->generator->create_agent($this->campaign, $record);
        foreach ($lines as [$circuit, $eqtd]) {
            $this->generator->create_validated_line(
                $this->campaign,
                $agent,
                'missions',
                ['mission' => 'Mission ' . $circuit, 'eqtd' => (string) $eqtd, 'renouveler' => 'Non', 'commentaire' => ''],
                $circuit
            );
        }
        $this->generator->validate_agent($this->campaign, $agent, $leave);
        return $agent;
    }

    /**
     * Valeurs enregistrées du bilan d'un agent, en nombres.
     *
     * @param \stdClass $agent Agent.
     * @return float[] Résultat => valeur.
     */
    private function stored(\stdClass $agent): array {
        $values = bilan::values((int) $this->campaign->id, [(int) $agent->id])[(int) $agent->id] ?? [];
        return array_map('floatval', array_filter($values, static function ($value): bool {
            return $value !== null;
        }));
    }

    /**
     * Fixtures du script de paiement 2025-2026.
     *
     * @return array
     */
    public static function fixtures(): array {
        return [
            'sous le service' => [[['ssp', 150]], null, ['sous_plafond' => 150, 'solde' => -42, 'hc' => 0,
                'hc_derog' => 0, 'heqtd_a_payer' => 0]],
            'au-delà du plafond HC' => [[['ssp', 300]], null, ['solde' => 108, 'hc' => 50, 'heqtd_a_payer' => 50]],
            'dérogatoires imputées sur un solde négatif' => [[['ssp', 150], ['fc', 30]], null, ['derogatoires' => 30,
                'solde' => -42, 'h_derog' => 30, 'hc_derog' => 0, 'heqtd_a_payer' => 0]],
            'dérogatoires au-delà du solde négatif' => [[['ssp', 150], ['fc', 60]], null, ['hc_derog' => 18,
                'heqtd_a_payer' => 18]],
            'TC été au-delà de 20' => [[['ssp', 192], ['tc_ete', 30]], null, ['tcete' => 30, 'tc_ete_paye' => 20,
                'sous_plafond_paye' => 202, 'solde' => 10, 'hc' => 10, 'h_derog' => 20, 'hc_derog' => 20,
                'heqtd_a_payer' => 30]],
            'circuits pour information hors montant' => [[['ssp', 200], ['chels', 40], ['non_verif', 10], ['rapc', 5]], null,
                ['nonverif' => 55, 'derogatoires' => 0, 'solde' => 8, 'hc' => 8, 'heqtd_a_payer' => 8]],
            'congés' => [[['ssp', 150], ['conge_special', 12]], 38.0, ['congspe' => 50, 'solde' => 8, 'hc' => 8,
                'heqtd_a_payer' => 8]],
            'refus hors bilan' => [[['ssp', 192], ['non_valid', 25]], null, ['retenu' => 192, 'heqtd_a_payer' => 0]],
        ];
    }

    /**
     * Le paramétrage de paiement 2025-2026 donne le montant du script de paiement.
     *
     * @dataProvider fixtures
     * @param array $lines Lignes [circuit, eqTD].
     * @param float|null $leave eqTD de congé.
     * @param array $expected Colonne ou indicateur => valeur.
     */
    public function test_payment_fixtures(array $lines, ?float $leave, array $expected): void {
        $agent = $this->agent($lines, $leave);
        $stored = $this->stored($agent);
        foreach ($expected as $id => $value) {
            $key = in_array($id, vocabulary::BILAN_BASE, true) ? vocabulary::RESULT_BILAN . $id : vocabulary::RESULT_PAY . $id;
            $this->assertArrayHasKey($key, $stored, $id);
            $this->assertEqualsWithDelta($value, $stored[$key], 0.0001, $id);
        }
        // Le recalcul de l'agent dit la même chose que les résultats enregistrés.
        $output = agent_output::compute(
            new campaign_calculator(new settings((int) $this->campaign->id)),
            $agent
        );
        $this->assertEqualsWithDelta(
            $stored[vocabulary::RESULT_PAY . 'heqtd_a_payer'],
            $output->pay(vocabulary::PAY_TOTAL)->to_float(),
            0.0001
        );
    }

    /**
     * Pour chaque agent, somme des lignes retenues = sous plafond + congés + TC d'été +
     * dérogatoires + non vérifiées, à 0,01 près.
     */
    public function test_coherence(): void {
        $circuits = ['ssp', 'tc_ete', 'surcharge_rh', 'conge_special', 'fc', 'chels', 'rapc', 'ensv', 'non_verif', 'non_valid'];
        $calculator = new campaign_calculator(new settings((int) $this->campaign->id));
        for ($i = 0; $i < 6; $i++) {
            $lines = [];
            foreach ($circuits as $rank => $circuit) {
                if (($rank + $i) % 3 !== 0) {
                    $lines[] = [$circuit, round(7.3 * ($rank + 1) + $i * 1.7, 2)];
                }
            }
            $agent = $this->agent($lines, $i % 2 ? 6.5 : null);
            $stored = $this->stored($agent);
            $output = agent_output::compute($calculator, $agent);
            $sum = decimal::of((string) ($i % 2 ? 6.5 : 0));
            foreach ($output->retained() as $line) {
                $sum = $sum->add($line->eqtd);
            }
            $parts = 0.0;
            foreach (['sous_plafond', 'congspe', 'tcete', 'derogatoires', 'nonverif'] as $id) {
                $parts += $stored[vocabulary::RESULT_BILAN . $id];
            }
            $this->assertEqualsWithDelta($sum->to_float(), $parts, 0.01);
            $this->assertEqualsWithDelta($parts, $stored[vocabulary::RESULT_BILAN . 'retenu'], 0.01);
        }
    }

    /**
     * Les colonnes du bilan se déduisent du paramétrage : un circuit ou un indicateur ajouté
     * apparaît sans développement.
     */
    public function test_columns_follow_settings(): void {
        $settings = new settings((int) $this->campaign->id);
        $columns = bilan::columns($settings);
        $keys = array_keys($columns);
        $this->assertSame('pay:service_du', $keys[0]);
        $this->assertSame('pay:plafond_hc_paiement', $keys[1]);
        $this->assertSame(['bilan:sous_plafond', 'bilan:congspe', 'bilan:nonverif'], array_slice($keys, 2, 3));
        $this->assertArrayHasKey('bilan:eqtd_circuit_chels', $columns);
        $this->assertArrayNotHasKey('bilan:eqtd_circuit_non_valid', $columns);
        $this->assertSame('pay:heqtd_a_payer', end($keys));

        $content = $settings->content;
        $content['circuits'][] = ['id' => 'nouveau', 'label' => 'Nouveau', 'formula' => '', 'description' => '',
            'column' => 'Nouveau circuit', 'role' => 'paid'];
        $content['payment'][] = ['id' => 'controle', 'label' => 'Contrôle', 'formula' => 'eqtd_circuit_nouveau * 2',
            'description' => '', 'role' => ''];
        $this->generator->create_config($this->campaign, $content);
        $settings = new settings((int) $this->campaign->id);
        $columns = bilan::columns($settings);
        $this->assertSame('Nouveau circuit', $columns['bilan:eqtd_circuit_nouveau']);
        $this->assertSame('Contrôle', $columns['pay:controle']);
        $agent = $this->agent([['ssp', 100], ['nouveau', 4]]);
        $stored = $this->stored($agent);
        $this->assertEqualsWithDelta(4, $stored['bilan:eqtd_circuit_nouveau'], 0.0001);
        $this->assertEqualsWithDelta(8, $stored['pay:controle'], 0.0001);
    }

    /**
     * Le paramétrage de paiement est contrôlé : rôle inconnu ou tenu deux fois, référence
     * circulaire, identifiant ambigu.
     */
    public function test_payment_settings_validation(): void {
        $settings = new settings((int) $this->campaign->id);
        $validator = new local\config\config_validator($settings->evaluator());
        $content = $settings->content;
        $this->assertSame([], $validator->validate($content));
        $bad = $content;
        $bad['payment'][0]['role'] = 'inconnu';
        $this->assertNotEmpty($validator->validate($bad));
        $bad = $content;
        $bad['payment'][1]['role'] = 'service';
        $this->assertNotEmpty($validator->validate($bad));
        $bad = $content;
        $bad['payment'][0]['formula'] = 'heqtd_a_payer';
        $this->assertNotEmpty($validator->validate($bad));
        $bad = $content;
        $bad['variables'][] = ['id' => 'sous_plafond', 'label' => '', 'value' => 1, 'unit' => '', 'description' => ''];
        $this->assertNotEmpty($validator->validate($bad));
    }

    /**
     * Comparaison avec la campagne précédente : écart par colonne, alerte au-delà du seuil,
     * filtre des écarts à regarder.
     */
    public function test_previous_campaign(): void {
        global $DB;

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $this->agent([['ssp', 200]], null, ['userid' => $user1->id]);
        $this->agent([['ssp', 230]], null, ['userid' => $user2->id]);
        $previous = $this->campaign;

        $ose = $DB->get_record('ose', ['id' => $previous->oseid]);
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_CLOTUREE, ['id' => $previous->id]);
        $this->campaign = $this->generator->create_campaign($ose, ['startdate' => $previous->startdate + YEARSECS,
            'previousid' => $previous->id]);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $same = $this->agent([['ssp', 210]], null, ['userid' => $user1->id]);
        $moved = $this->agent([['ssp', 300]], null, ['userid' => $user2->id]);
        $new = $this->agent([['ssp', 100]]);

        $settings = new settings((int) $this->campaign->id);
        $rows = [];
        foreach (bilan::rows($this->campaign, $settings) as $row) {
            $rows[(int) $row->agent->id] = $row;
        }
        $this->assertCount(3, $rows);
        $this->assertFalse($rows[$same->id]->flagged);
        $this->assertEqualsWithDelta(10, $rows[$same->id]->diffs['bilan:sous_plafond']->to_float(), 0.0001);
        $this->assertTrue($rows[$moved->id]->flagged);
        $this->assertEqualsWithDelta(70, $rows[$moved->id]->diffs['bilan:sous_plafond']->to_float(), 0.0001);
        $this->assertNull($rows[$new->id]->previous);
        $flagged = bilan::rows($this->campaign, $settings, ['flagged' => 1]);
        $this->assertCount(1, $flagged);
        $this->assertEquals($moved->id, reset($flagged)->agent->id);
    }
}
