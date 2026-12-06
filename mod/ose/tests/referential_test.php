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

use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\config\config_manager;
use mod_ose\local\config\config_validator;
use mod_ose\local\config\item_codec;
use mod_ose\local\config\referential;

/**
 * Tests du référentiel d'équivalences horaires : phrases données pour information, valeurs lues
 * dans le barème, contrôles de cohérence, export et import JSON.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\config\referential
 * @covers    \mod_ose\local\config\config_manager::normalise_item
 * @covers    \mod_ose\local\config\config_manager::import_json_into
 * @covers    \mod_ose\local\config\config_manager::export_referential_json
 * @covers    \mod_ose\local\config\item_codec
 * @covers    \mod_ose\output\referential_table
 * @covers    \mod_ose\local\config\config_usage
 */
final class referential_test extends \advanced_testcase {
    /**
     * Petit paramétrage : une liste, une variable, une table à une clé, une table à deux clés.
     *
     * @return array
     */
    private static function content(): array {
        return config_manager::normalise([
            'lists' => [['id' => 'types', 'label' => 'Types', 'values' => ['Jury', 'Stage']]],
            'variables' => [['id' => 'demi_journee', 'value' => '0,5']],
            'tables' => [
                ['id' => 'forfait', 'keys' => ['type'], 'rows' => [['keys' => ['Jury'], 'value' => 1.5],
                    ['keys' => ['Stage'], 'value' => 6]]],
                ['id' => 'diviseur', 'keys' => ['statut', 'instance'], 'rows' => [
                    ['keys' => ['Elu', '*'], 'value' => 2.1], ['keys' => ['Enseignant', 'AE'], 'value' => 2.1],
                    ['keys' => ['*', '*'], 'value' => 4.1]]],
            ],
            'rubrics' => [['id' => 'encadrement', 'label' => 'Encadrement']],
            'referential' => [
                ['id' => 'jury', 'label' => 'Jury', 'rubric' => 'encadrement', 'list' => 'types', 'ref' => 'forfait',
                    'text' => 'Jury de thèse (hors encadrant)'],
                ['id' => 'visite', 'label' => 'Visite', 'ref' => 'demi_journee'],
                ['id' => 'elu', 'label' => 'Elu', 'ref' => 'diviseur'],
                ['id' => 'enseignant', 'label' => 'Enseignant', 'ref' => 'diviseur'],
                ['id' => 'textes', 'label' => 'Textes', 'text' => 'Arrêté du 27 décembre 2010', 'counted' => false],
            ],
        ]);
    }

    /**
     * Valeurs par défaut d'une phrase : ouvre droit à des OSE, aucun lien.
     */
    public function test_normalise_defaults(): void {
        $item = config_manager::normalise_item('referential', ['id' => 'x', 'label' => ' Libellé ']);
        $this->assertSame(['id' => 'x', 'label' => 'Libellé', 'rubric' => '', 'list' => '', 'text' => '', 'ref' => '',
            'unit' => '', 'counted' => true, 'description' => ''], $item);
        $this->assertFalse(config_manager::normalise_item('referential', ['counted' => 0])['counted']);
    }

    /**
     * La valeur se lit dans la variable ou dans la ligne de table du libellé, à défaut dans la
     * ligne générale « * ».
     */
    public function test_value_is_read_from_the_scale(): void {
        $content = self::content();
        $items = array_column($content['referential'], null, 'id');
        $this->assertEquals(1.5, referential::value($content, $items['jury']));
        $this->assertEquals(0.5, referential::value($content, $items['visite']));
        $this->assertEquals(2.1, referential::value($content, $items['elu']));
        // Le cas particulier d'une instance n'est pas le cas général : la ligne « * » s'applique.
        $this->assertEquals(4.1, referential::value($content, $items['enseignant']));
        $this->assertNull(referential::value($content, $items['textes']));

        // Changer le barème change la valeur affichée : le référentiel ne garde aucune copie.
        $content['tables'][0]['rows'][0]['value'] = 2;
        $this->assertEquals(2, referential::value($content, $items['jury']));
    }

    /**
     * Le paramétrage est accepté ; chaque incohérence est refusée avec son message.
     */
    public function test_problems(): void {
        $content = self::content();
        $this->assertSame([], referential::problems($content));

        $bad = $content;
        $bad['referential'][] = config_manager::normalise_item('referential', ['id' => 'a', 'label' => 'Absent',
            'rubric' => 'inconnue', 'list' => 'types', 'ref' => 'forfait']);
        $bad['referential'][] = config_manager::normalise_item('referential', ['id' => 'b', 'label' => 'B',
            'list' => 'nulle', 'ref' => 'nulle']);
        $keys = array_column(referential::problems($bad), 0);
        $this->assertSame(['config:referentialrubric', 'config:referentiallabel', 'config:referentialrow',
            'config:referentiallist', 'config:referentialref'], $keys);

        $errors = implode(' ', (new config_validator(new formula_evaluator()))->validate($bad));
        $this->assertStringContainsString('"a"', str_replace(['« ', ' »'], '"', $errors));
    }

    /**
     * Le jeu livré porte le référentiel, cohérent avec son barème.
     */
    public function test_delivered_set_has_a_consistent_referential(): void {
        foreach (config_manager::presets() as $name => $path) {
            $content = config_manager::import_json(file_get_contents($path));
            $this->assertNotEmpty($content['referential'], $name);
            $this->assertSame([], referential::problems($content), $name);
            $encadrement = array_filter($content['referential'], static function (array $item): bool {
                return $item['list'] === 'types_encadrement';
            });
            // Chaque type d'encadrement proposé à l'agent a sa phrase et sa valeur.
            $types = array_column($content['lists'], 'values', 'id')['types_encadrement'];
            $this->assertEqualsCanonicalizing($types, array_column($encadrement, 'label'), $name);
            foreach ($encadrement as $item) {
                $this->assertNotNull(referential::value($content, $item), $item['id']);
                $this->assertNotSame('', $item['text'], $item['id']);
            }
        }
    }

    /**
     * Les phrases passent sans perte par l'export puis l'import JSON, et par le formulaire.
     */
    public function test_json_and_form_roundtrip(): void {
        $content = self::content();
        $this->assertSame($content, config_manager::import_json(config_manager::export_json($content)));
        $json = json_decode(config_manager::export_json($content), true);
        $this->assertSame('Jury de thèse (hors encadrant)', $json['referential'][0]['text']);
        foreach ($content['referential'] as $item) {
            $this->assertSame($item, item_codec::from_form('referential', item_codec::to_form('referential', $item)));
        }
    }

    /**
     * Un fichier qui ne contient que le référentiel le remplace dans le brouillon sans toucher au
     * reste du paramétrage ; un fichier complet remplace tout.
     */
    public function test_partial_import_keeps_other_sections(): void {
        $content = self::content();
        $file = ['referential' => [['id' => 'nouvelle', 'label' => 'Stage', 'list' => 'types', 'ref' => 'forfait',
            'text' => 'Stage de fin d\'étude']]];
        $merged = config_manager::import_json_into($content, json_encode($file));
        $this->assertSame(['nouvelle'], array_column($merged['referential'], 'id'));
        foreach (['lists', 'variables', 'tables', 'rubrics'] as $section) {
            $this->assertSame($content[$section], $merged[$section], $section);
        }
        $this->assertEquals(6, referential::value($merged, $merged['referential'][0]));

        // Le référentiel téléchargé porte ses valeurs pour le lecteur et se réimporte tel quel.
        $download = json_decode(config_manager::export_referential_json($content), true);
        $this->assertSame(['referential'], array_keys($download));
        $this->assertEquals(1.5, $download['referential'][0]['value']);
        $reimported = config_manager::import_json_into($content, json_encode($download));
        $this->assertSame($content, $reimported);

        $full = config_manager::normalise(['label' => 'Autre', 'variables' => [['id' => 'seule', 'value' => 1]]]);
        $replaced = config_manager::import_json_into($content, config_manager::export_json($full));
        $this->assertSame($full, $replaced);

        $this->expectException(\moodle_exception::class);
        config_manager::import_json_into($content, json_encode(['autre' => []]));
    }

    /**
     * Renommer une table ou une liste reporte le nouvel identifiant dans le référentiel ; la
     * phrase, texte libre, n'est jamais lue comme une référence.
     */
    public function test_rename_follows_references(): void {
        $content = self::content();
        $content['referential'][4]['text'] = 'forfait';
        $places = \mod_ose\local\config\config_usage::references($content, 'forfait', 'tables');
        $inreferential = array_values(array_filter($places, static function (array $place): bool {
            return $place['section'] === 'referential';
        }));
        $this->assertSame([['section' => 'referential', 'item' => 'jury', 'field' => 'ref', 'formula' => false]], $inreferential);
        $renamed = \mod_ose\local\config\config_usage::rename($content, 'types', 'types_bis', 'lists');
        $this->assertSame('types_bis', $renamed['referential'][0]['list']);
        $this->assertSame('forfait', $renamed['referential'][4]['text']);
    }

    /**
     * Regroupement par rubrique : les phrases générales en tête, puis les rubriques.
     */
    public function test_groups_and_template(): void {
        global $PAGE;

        $this->resetAfterTest();
        $content = self::content();
        $groups = referential::groups($content);
        $this->assertSame(['', 'encadrement'], array_column($groups, 'rubric'));
        $this->assertCount(4, $groups[0]['items']);

        $data = (new \mod_ose\output\referential_table($content))->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data->hasgroups);
        $jury = $data->groups[1]['items'][0];
        $this->assertSame('Jury de thèse (hors encadrant)', $jury['text']);
        $this->assertSame('1.5', $jury['value']);
        $this->assertSame(get_string('referentialcounted', 'mod_ose'), $jury['badge']);
        $textes = $data->groups[0]['items'][3];
        $this->assertSame(get_string('referentialinfo', 'mod_ose'), $textes['badge']);
        $this->assertSame('–', $textes['value']);
    }
}
