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
use mod_ose\local\config\config_manager;
use mod_ose\local\prefill\settings;

/**
 * Le préréglage 2025-2026 exprime le barème : valeurs attendues dans tests/fixtures/calc_2025_2026.json.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\calc\campaign_calculator
 * @covers    \mod_ose\local\calc\agent_calculator
 * @covers    \mod_ose\local\calc\decimal
 */
final class calc_preset_test extends \advanced_testcase {
    /**
     * Rétablit le choix automatique du calcul décimal.
     */
    protected function tearDown(): void {
        decimal::$usebcmath = null;
        parent::tearDown();
    }

    /**
     * Fixture des valeurs attendues.
     *
     * @return array
     */
    private function fixture(): array {
        global $CFG;
        return json_decode(file_get_contents($CFG->dirroot . '/mod/ose/tests/fixtures/calc_2025_2026.json'), true);
    }

    /**
     * Paramétrage du préréglage nommé par la fixture.
     *
     * @return array
     */
    private function content(): array {
        global $CFG;
        $path = $CFG->dirroot . '/mod/ose/db/presets/' . $this->fixture()['preset'] . '.json';
        return config_manager::normalise(config_manager::import_json(file_get_contents($path)));
    }

    /**
     * Agent d'une fixture, complété des valeurs par défaut.
     *
     * @param array $agent Attributs.
     * @return \stdClass
     */
    private function agent(array $agent): \stdClass {
        return (object) ($agent + ['status' => '', 'campus' => '', 'corps' => '', 'quota' => 100, 'parttime' => 0,
            'januaryentry' => 0, 'onleave' => 0, 'leaveeqtd' => null]);
    }

    /**
     * Résultats calculés d'un agent de la fixture.
     *
     * @param array $content Paramétrage.
     * @param array $case Agent de la fixture.
     * @return array Période => identifiant => valeur enregistrée.
     */
    private function results(array $content, array $case): array {
        $calculator = new campaign_calculator(new settings(0, $content));
        $agent = $this->agent($case['agent']);
        $computed = $calculator->agent($agent, $calculator->prepare($case['lines'], $agent));
        $values = [];
        foreach (campaign_calculator::results($computed) as $mode => $items) {
            foreach ($items as $item => $result) {
                $values[$mode][$item] = $result['value'];
            }
        }
        return $values;
    }

    /**
     * Valeurs attendues pour chaque moteur de calcul décimal disponible.
     *
     * @return array
     */
    public static function backend_provider(): array {
        return ['entiers' => [false], 'bcmath' => [true]];
    }

    /**
     * eqTD de chaque ligne de la fixture.
     *
     * @dataProvider backend_provider
     * @param bool $bcmath Calcul par BCMath plutôt que par entiers.
     */
    public function test_lines(bool $bcmath): void {
        if ($bcmath && !function_exists('bcadd')) {
            $this->markTestSkipped('BCMath absent');
        }
        decimal::$usebcmath = $bcmath;
        $calculator = new campaign_calculator(new settings(0, $this->content()));
        $agent = $this->agent(['status' => 'EC']);
        foreach ($this->fixture()['lines'] as $line) {
            $prepared = $calculator->prepare([$line], $agent);
            $this->assertCount(1, $prepared, $line['label']);
            $eqtd = $prepared[0]['eqtd'];
            if ($line['eqtd'] === null) {
                // Une heure non décomptée n'a pas d'eqTD et n'entre dans aucune somme.
                $this->assertNull($eqtd, $line['label']);
            } else {
                $this->assertNotNull($eqtd, $line['label']);
                $this->assertSame($line['eqtd'], $eqtd->stored(), $line['label']);
            }
        }
    }

    /**
     * Plafonds et indicateurs de synthèse de chaque agent de la fixture.
     *
     * @dataProvider backend_provider
     * @param bool $bcmath Calcul par BCMath plutôt que par entiers.
     */
    public function test_agents(bool $bcmath): void {
        if ($bcmath && !function_exists('bcadd')) {
            $this->markTestSkipped('BCMath absent');
        }
        decimal::$usebcmath = $bcmath;
        $content = $this->content();
        foreach ($this->fixture()['agents'] as $case) {
            $values = $this->results($content, $case);
            foreach ($case['expected'] as $mode => $items) {
                foreach ($items as $item => $expected) {
                    $this->assertArrayHasKey($item, $values[$mode], "{$case['label']} {$mode} {$item}");
                    $this->assertSame($expected, $values[$mode][$item], "{$case['label']} {$mode} {$item}");
                }
            }
        }
    }

    /**
     * Les deux moteurs décimaux donnent les mêmes résultats, au dix-millième.
     */
    public function test_backends_agree(): void {
        if (!function_exists('bcadd')) {
            $this->markTestSkipped('BCMath absent');
        }
        $content = $this->content();
        foreach ($this->fixture()['agents'] as $case) {
            decimal::$usebcmath = false;
            $native = $this->results($content, $case);
            decimal::$usebcmath = true;
            $this->assertSame($native, $this->results($content, $case), $case['label']);
        }
    }

    /**
     * Preuve : changer une formule et une table change les résultats, sans toucher au code.
     */
    public function test_changing_formula_and_table_changes_results(): void {
        $content = $this->content();
        $case = $this->fixture()['agents'][0];
        $before = $this->results($content, $case);

        foreach ($content['tables'] as &$table) {
            if ($table['id'] === 'base_service') {
                foreach ($table['rows'] as &$row) {
                    $row['value'] = 2 * (float) $row['value'];
                }
                unset($row);
            }
        }
        unset($table);
        foreach ($content['synthesis'] as &$indicator) {
            if ($indicator['id'] === 'eqtd_cours') {
                $indicator['formula'] = '2 * ' . $indicator['formula'];
            }
        }
        unset($indicator);
        $after = $this->results($content, $case);

        $mode = campaign_calculator::MODE_REALISED;
        $double = static function (string $value): string {
            return decimal::of($value)->mul(decimal::of(2))->stored();
        };
        $this->assertSame($double($before[$mode]['obligation_service']), $after[$mode]['obligation_service']);
        $this->assertSame($double($before[$mode]['eqtd_cours']), $after[$mode]['eqtd_cours']);
        // Les indicateurs qui en dépendent suivent, dans l'ordre de calcul.
        $this->assertNotSame($before[$mode]['total_realise'], $after[$mode]['total_realise']);
        $this->assertSame($before[$mode]['eqtd_activites'], $after[$mode]['eqtd_activites']);
    }
}
