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

use mod_ose\output\actions;
use mod_ose\output\annual_extract_table;
use mod_ose\output\calc_trace;
use mod_ose\output\connector_card;
use mod_ose\output\counters;
use mod_ose\output\formula_help;
use mod_ose\output\reassign_search;
use mod_ose\output\status_badge;

/**
 * Classes de rendu : une classe par gabarit, rendue par le moteur de Moodle sous le gabarit de
 * même nom ; badges par le gabarit commun ; textes échappés.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\output\actions
 * @covers    \mod_ose\output\status_badge
 * @covers    \mod_ose\output\counters
 * @covers    \mod_ose\output\formula_help
 * @covers    \mod_ose\output\calc_trace
 * @covers    \mod_ose\output\connector_card
 * @covers    \mod_ose\output\reassign_search
 * @covers    \mod_ose\output\annual_extract_table
 */
final class output_test extends \advanced_testcase {
    /**
     * Moteur de rendu de la page.
     *
     * @return \renderer_base
     */
    private function output(): \renderer_base {
        global $PAGE;

        $PAGE->set_url('/mod/ose/view.php', ['id' => 1]);
        return $PAGE->get_renderer('core');
    }

    /**
     * Chaque gabarit a sa classe de rendu dans classes/output, de même nom.
     */
    public function test_every_template_has_a_class(): void {
        global $CFG;

        foreach (glob($CFG->dirroot . '/mod/ose/templates/*.mustache') as $file) {
            $name = basename($file, '.mustache');
            $class = '\\mod_ose\\output\\' . $name;
            $this->assertTrue(class_exists($class), $name);
            $this->assertTrue(is_subclass_of($class, \templatable::class), $name);
            $this->assertTrue(is_subclass_of($class, \renderable::class), $name);
        }
    }

    /**
     * Badge et boutons rendus par le moteur, texte échappé, tiret sans action.
     */
    public function test_badge_and_actions(): void {
        $this->resetAfterTest();
        $output = $this->output();
        $html = $output->render(new status_badge('<b>Ouvert</b>', 'badge-success'));
        $this->assertStringContainsString('<span class="badge badge-success">&lt;b&gt;Ouvert&lt;/b&gt;</span>', $html);
        $html = $output->render(new actions(['Voir' => new \moodle_url('/mod/ose/view.php', ['id' => 1, 'a' => 2])]));
        $this->assertStringContainsString('href="https://www.example.com/moodle/mod/ose/view.php?id=1&amp;a=2"', $html);
        $this->assertStringContainsString('btn btn-sm btn-secondary', $html);
        $this->assertSame('–', trim($output->render(new actions([]))));
        $this->assertSame(\ose_render_status_badge('X', 'badge-info'), $output->render(new status_badge('X', 'badge-info')));
    }

    /**
     * Compteurs, aide aux formules (groupes vides omis), tableau libre de l'extrait.
     */
    public function test_counters_help_table(): void {
        $this->resetAfterTest();
        $output = $this->output();
        $html = $output->render(new counters('Suivi', ['Sources' => 12, 'Déclarations' => '–']));
        $this->assertStringContainsString('<caption class="sr-only">Suivi</caption>', $html);
        $this->assertStringContainsString('<th scope="row">Sources</th>', $html);

        $data = (new formula_help(['variables' => ['a', 'b'], 'tables' => []]))->export_for_template($output);
        $this->assertCount(1, $data['groups']);
        $this->assertSame('a, b', $data['groups'][0]['names']);

        $data = (new annual_extract_table(['head' => ['Intitulé'], 'rows' => [['Atelier']]]))->export_for_template();
        $this->assertSame([['cells' => [['value' => 'Atelier']]]], $data['rows']);
        $this->assertFalse($data['empty']);
        $this->assertTrue((new annual_extract_table(['head' => [], 'rows' => []]))->export_for_template()['empty']);
    }

    /**
     * Détail d'un calcul : valeurs vides, booléennes et décimales lisibles.
     */
    public function test_calc_trace(): void {
        $this->resetAfterTest();
        $trace = new local\calc\trace();
        $trace->formula = 'heures * coef';
        $trace->value = 3.0;
        $trace->substitutions = ['heures' => 2, 'coef' => 1.5, 'vide' => null, 'np' => false];
        $html = $this->output()->render(new calc_trace($trace));
        $this->assertStringContainsString('heures * coef', $html);
        $this->assertStringContainsString(local\calc\decimal::format(1.5, 4), $html);
        $this->assertStringContainsString(get_string('calcempty', 'mod_ose'), $html);
        $this->assertStringContainsString(get_string('no'), $html);
    }

    /**
     * Carte d'un connecteur et recherche de réattribution : badges par le gabarit commun.
     */
    public function test_cards_and_badges(): void {
        $this->resetAfterTest();
        $output = $this->output();
        $html = $output->render(new connector_card(
            'Publications',
            'Articles',
            new status_badge('À jour', 'badge-success'),
            [['label' => 'Dernière synchronisation', 'value' => 'hier']],
            '',
            '',
            []
        ));
        $this->assertStringContainsString('<span class="badge badge-success">À jour</span>', $html);

        $data = (new reassign_search(['lines' => [
            ['statuslabel' => 'OK', 'statusclass' => 'badge-success', 'unmatched' => true, 'reassigned' => true],
            ['statuslabel' => 'Refusé', 'statusclass' => 'badge-dark', 'unmatched' => false, 'reassigned' => false],
        ]]))->export_for_template($output);
        $this->assertSame(get_string('reassignunmatched', 'mod_ose'), $data['lines'][0]['unmatchedbadge'][0]['label']);
        $this->assertSame(['OK', get_string('reassignedbadge', 'mod_ose')], array_column($data['lines'][0]['badges'], 'label'));
        $this->assertSame([], $data['lines'][1]['unmatchedbadge']);
        $this->assertSame([['label' => 'Refusé', 'class' => 'badge-dark']], $data['lines'][1]['badges']);
    }
}
