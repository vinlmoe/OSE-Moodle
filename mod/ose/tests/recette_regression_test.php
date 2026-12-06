<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_ose;

use mod_ose\local\calc\scope;
use mod_ose\local\config\config_manager;
use mod_ose\local\import\importer;
use mod_ose\local\import\preview;
use mod_ose\local\import\table_reader;
use mod_ose\local\source\source_type;

/**
 * Défauts révélés par le rejeu du préremplissage 2025-2026 sur les fichiers réels : chaque test
 * reproduit, sur des données fictives, la forme du fichier qui faisait échouer le module.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\import\table_reader
 * @covers    \mod_ose\local\import\importer
 * @covers    \mod_ose\local\import\sle_importer
 * @covers    \mod_ose\local\import\teacher_importer
 * @covers    \mod_ose\local\calc\scope
 * @covers    \mod_ose\local\source\source_type
 */
final class recette_regression_test extends \advanced_testcase {
    /** @var \stdClass Campagne, avec le paramétrage 2025-2026. */
    private $campaign;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /**
     * Prépare une campagne munie du paramétrage livré (listes de campus et de statuts).
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $preset = config_manager::import_json(file_get_contents($CFG->dirroot . '/mod/ose/db/presets/2025-2026.json'));
        $this->generator->create_config($this->campaign, $preset);
    }

    /**
     * Enregistre un classeur d'une feuille et rend son chemin.
     *
     * @param array $rows Lignes, intitulés en tête.
     * @param callable|null $alter Retouche de la feuille avant l'enregistrement.
     * @return string
     */
    private function workbook(array $rows, ?callable $alter = null): string {
        global $CFG;
        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows);
        if ($alter) {
            $alter($sheet);
        }
        $path = make_request_directory() . '/classeur.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->save($path);
        return $path;
    }

    /**
     * Importe un classeur par le parcours commun et confirme l'aperçu.
     *
     * @param string $type Type d'import.
     * @param string $path Classeur.
     * @return array [lignes de l'aperçu, compte rendu]
     */
    private function import(string $type, string $path): array {
        $importer = importer::create($type);
        $record = preview::start($this->campaign, $importer, 'classeur.xlsx', table_reader::read_file($path, 'classeur.xlsx'));
        $this->assertSame([], preview::missing_required($importer, $record));
        $lines = preview::lines($record, $importer, $this->campaign);
        return [$lines, preview::confirm($record, $importer, $this->campaign)];
    }

    /**
     * Un mémo commençant par « + » est enregistré par le tableur comme une formule que le lecteur
     * ne sait pas recalculer : tout le classeur était refusé. La cellule garde désormais la valeur
     * enregistrée, et les autres lignes sont lues.
     */
    public function test_unreadable_formula_does_not_reject_the_workbook(): void {
        $path = $this->workbook([['Matière', 'Mémo'], ['Anatomie', ''], ['Chimie', 'Cours']], static function ($sheet): void {
            $sheet->setCellValue('B2', '=+ Octave Pelletan §Méthode d\'enquête');
        });

        $table = table_reader::read_file($path, 'classeur.xlsx');
        $this->assertSame(['Matière', 'Mémo'], $table['headers']);
        $this->assertSame(['Anatomie', 'Chimie'], array_column(array_column($table['rows'], 'cells'), 0));
        $this->assertSame('Cours', $table['rows'][1]['cells'][1]);
    }

    /**
     * Extraction RH réelle : identifiant « id_personne », campus « Véto », corps de plus de
     * cinquante caractères (l'écriture échouait), plusieurs arrêts dans une cellule (la ligne
     * était rejetée en entier).
     */
    public function test_sle_extract_as_delivered(): void {
        global $DB;

        $agents = [];
        foreach ([['Hébrard', 'Élodie', 'Veto'], ['Vasseur', 'Joséphine', 'Agro']] as [$lastname, $firstname, $campus]) {
            $agents[$lastname] = $this->generator->create_agent($this->campaign, ['lastname' => $lastname,
                'firstname' => $firstname, 'campus' => $campus]);
        }
        $corps = 'Professeur certifié de l\'enseignement agricole (PCEA)';
        $path = $this->workbook([
            ['id_personne', 'nom', 'prenom', 'campus', 'corps', 'date de debut des maladies', 'date de fin des maladies', 'etpt'],
            ['4101', 'HEBRARD', 'Elodie', 'Véto', $corps, '', '', '1'],
            ['4102', 'VASSEUR', 'Joséphine', 'agro', 'Maître de conférences', "10/01/2026\n01/12/2025", "12/01/2026\n05/12/2025",
                '0,8'],
        ]);

        [$lines] = $this->import('sle', $path);
        $this->assertSame(['update', 'update'], array_column($lines, 'action'));
        $this->assertSame([get_string('import:warning:sickperiods', 'mod_ose')], $lines[1]['messages']);

        $hebrard = $DB->get_record('ose_agent', ['id' => $agents['Hébrard']->id]);
        $this->assertSame('4101', $hebrard->hrid);
        $this->assertSame($corps, $hebrard->corps);
        $this->assertSame('Veto', $hebrard->campus, 'Le campus est écrit comme dans la liste du paramétrage.');
        $vasseur = $DB->get_record('ose_agent', ['id' => $agents['Vasseur']->id]);
        $this->assertSame('Agro', $vasseur->campus);
        $this->assertEquals(80, $vasseur->quota);
        $this->assertEquals(0, $vasseur->onleave, 'Les arrêts multiples sont laissés au validateur.');
    }

    /**
     * Liste des enseignants : campus et statut ramenés à leur liste ; une valeur inconnue est gardée.
     */
    public function test_teacher_list_values_follow_the_lists(): void {
        global $DB;

        $path = $this->workbook([
            ['Nom', 'Prénom', 'Campus', 'Statut', 'id_personne'],
            ['Lenoir', 'Agathe', 'VÉTO', 'prag', '4103'],
            ['Tessier', 'Bruno', 'Lyon', 'EC', '4104'],
        ]);
        $this->import('teachers', $path);

        $lenoir = $DB->get_record('ose_agent', ['campaignid' => $this->campaign->id, 'hrid' => '4103'], '*', MUST_EXIST);
        $this->assertSame('Veto', $lenoir->campus);
        $this->assertSame('PRAG', $lenoir->status);
        $this->assertSame('Lyon', $DB->get_field('ose_agent', 'campus', ['campaignid' => $this->campaign->id, 'hrid' => '4104']));
    }

    /**
     * Table de paramètres : « AE veto » déposé trouve la ligne « AE Veto » du barème des réunions,
     * au lieu de tomber sur la ligne « sinon ».
     */
    public function test_table_keys_ignore_case_and_accents(): void {
        $table = ['keys' => ['statut', 'instance'], 'rows' => [
            ['keys' => ['Élu', '*'], 'value' => 2.1],
            ['keys' => ['Enseignant', 'AE Veto'], 'value' => 2.1],
            ['keys' => ['*', '*'], 'value' => 4.1],
        ]];
        $scope = new scope([], ['diviseur' => $table]);

        $this->assertSame([true, 2.1], $scope->lookup('diviseur', ['Enseignant', 'AE veto']));
        $this->assertSame([true, 2.1], $scope->lookup('diviseur', ['enseignant', ' AE  VETO ']));
        $this->assertSame([true, 2.1], $scope->lookup('diviseur', ['Elu', 'CA']));
        $this->assertSame([true, 4.1], $scope->lookup('diviseur', ['Enseignant', 'AE Agro']));
    }

    /**
     * Calendrier des instances : la colonne « Localisation » est reconnue comme lieu. Le champ
     * étant facultatif, aucune correspondance n'était demandée et le déplacement n'était pas calculé.
     */
    public function test_meeting_place_alias(): void {
        $type = source_type::create('S6', config_manager::content((int) $this->campaign->id));
        $this->assertContains('localisation', $type->aliases('place'));
    }
}
