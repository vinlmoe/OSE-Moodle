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
use mod_ose\local\declaration\declaration_xlsx;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\prefill\settings;

/**
 * Formules d'eqTD des exports : le tableur, recalculant le classeur, retrouve l'eqTD du module
 * pour chaque rubrique du barème 2025-2026, suit un changement d'heures ou de coefficient, et
 * garde la valeur là où la formule ne serait pas fidèle.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\calc\excel_formula
 * @covers    \mod_ose\local\declaration\declaration_xlsx
 * @covers    \mod_ose\local\output\bilan_xlsx
 * @covers    \mod_ose\local\output\xlsx_stream
 */
final class excel_formula_test extends \advanced_testcase {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \stdClass Agent. */
    private $agent;

    /** @var \stdClass[] Lignes, par nom. */
    private $lines = [];

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /**
     * Une campagne au paramétrage 2025-2026 et un agent qui a une ligne de chaque sorte.
     */
    protected function setUp(): void {
        global $CFG, $DB;

        parent::setUp();
        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($campaign, $this->generator->config_fixture('preset:2025-2026'));
        $this->agent = $this->generator->create_agent($campaign, ['campus' => 'Agro']);
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_DECLARATION, ['id' => $campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $campaign->id]);

        $teaching = ['cursus' => 'IUT', 'module' => 'M1', 'intitule' => 'Cours', 'date' => '', 'type_heure' => 'TD',
            'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée', 'heures_deplacement' => '',
            'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''];
        $meeting = ['instance' => 'Conseil', 'date' => '', 'lieu' => 'Agro', 'heures_deplacement' => '', 'presence' => 'Oui',
            'previsionnel' => 'Non', 'commentaire' => ''];
        $lines = [
            'cm' => ['enseignement', ['heures' => '10', 'type_heure' => 'CM', 'heures_deplacement' => '2,1'] + $teaching],
            'td' => ['enseignement', ['heures' => '7.5'] + $teaching],
            'tcete' => ['enseignement', ['heures' => '4', 'type_heure' => 'TC été'] + $teaching],
            'elected' => ['reunions', ['heures' => '3', 'statut_reunion' => 'Elu (titulaire ou suppléant)',
                'heures_deplacement' => '3'] + $meeting],
            'aeveto' => ['reunions', ['heures' => '4', 'statut_reunion' => 'Enseignant', 'instance' => 'AE Veto'] + $meeting],
            'listener' => ['reunions', ['heures' => '4', 'statut_reunion' => 'Auditeur'] + $meeting],
            'referent' => ['encadrement', ['type_encadrement' => 'Enseignant référent', 'etudiant' => 'X', 'titre' => '',
                'date' => '', 'nombre' => '', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => '']],
            'thesis' => ['encadrement', ['type_encadrement' => 'Travaux de synthèse bibliographique', 'etudiant' => 'Y',
                'titre' => '', 'date' => '', 'nombre' => '3', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => '']],
            'coordination' => ['coordination', ['module' => 'M2', 'annee' => '1', 'semestre' => 'S1', 'heures_etudiantes' => '100',
                'nb_enseignants' => '6', 'enseignant_exterieur' => 'Oui', 'charge_edt' => 'Non', 'realise' => 'Oui',
                'previsionnel' => 'Non', 'commentaire' => '']],
            'digital' => ['innovation', ['type_innovation' => 'Conception de ressources numériques', 'intitule' => 'R',
                'heures' => '2', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => '']],
            'visit' => ['visites', ['cursus' => 'IUT', 'module' => 'M3', 'intitule' => 'Ferme', 'date' => '',
                'demi_journees' => '', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => '']],
            'mission' => ['missions', ['mission' => 'Référent', 'eqtd' => '12', 'renouveler' => 'Oui', 'commentaire' => '']],
        ];
        foreach ($lines as $name => [$rubric, $data]) {
            $this->lines[$name] = $this->generator->create_declaration_line($this->campaign, $this->agent, $data, $rubric);
        }
    }

    /**
     * Exporte la déclaration et la relit avec le moteur de calcul du tableur.
     *
     * @return array [classeur, règles]
     */
    private function export(): array {
        $rules = new line_rules(new settings((int) $this->campaign->id));
        $path = make_request_directory() . '/declaration.xlsx';
        declaration_xlsx::save((new declaration_xlsx($rules))->build($this->agent), $path);
        return [\PhpOffice\PhpSpreadsheet\IOFactory::load($path), $rules, $path];
    }

    /**
     * Cellule d'eqTD d'une ligne.
     *
     * @param \PhpOffice\PhpSpreadsheet\Spreadsheet $workbook Classeur.
     * @param line_rules $rules Règles.
     * @param \stdClass $line Ligne.
     * @return \PhpOffice\PhpSpreadsheet\Cell\Cell
     */
    private function cell(\PhpOffice\PhpSpreadsheet\Spreadsheet $workbook, line_rules $rules, \stdClass $line) {
        $rubric = $rules->settings->rubric($line->rubric);
        $sheet = $workbook->getSheetByName(declaration_xlsx::sheet_title($rubric));
        foreach ($sheet->getRowIterator(2) as $row) {
            if ($sheet->getCell([1, $row->getRowIndex()])->getValue() === $line->ref) {
                return $sheet->getCell([count($rubric['fields']) + 2, $row->getRowIndex()]);
            }
        }
        $this->fail('Ligne absente : ' . $line->ref);
    }

    /**
     * Chaque eqTD calculé est une formule dont le tableur retrouve la valeur du module ; la
     * saisie directe reste une valeur.
     */
    public function test_formulas_give_module_values(): void {
        global $DB;

        [$workbook, $rules] = $this->export();
        foreach ($this->lines as $name => $line) {
            $line = $DB->get_record('ose_line', ['id' => $line->id]);
            $this->assertNotNull($line->eqtd, $name);
            $cell = $this->cell($workbook, $rules, $line);
            if ($name === 'mission') {
                $this->assertFalse($cell->isFormula(), $name);
                $this->assertEqualsWithDelta(12.0, (float) $cell->getValue(), 0.0001);
                continue;
            }
            $this->assertTrue($cell->isFormula(), $name . ' : ' . $cell->getValue());
            $this->assertEqualsWithDelta(
                (float) $line->eqtd,
                (float) $cell->getCalculatedValue(),
                0.0001,
                $name . ' : ' . $cell->getValue()
            );
        }
        $this->assertNotNull($workbook->getSheetByName(declaration_xlsx::parameters_title()));
    }

    /**
     * Changer les heures, le type d'heure ou un coefficient dans le classeur recalcule l'eqTD
     * comme le module le ferait.
     */
    public function test_formulas_follow_changes(): void {
        [$workbook, $rules] = $this->export();
        $cell = $this->cell($workbook, $rules, $this->lines['cm']);
        $sheet = $cell->getWorksheet();
        $row = $cell->getRow();
        $sheet->setCellValue('F' . $row, 20);
        $sheet->setCellValue('G' . $row, 'td');
        $expected = $rules->settings->eqtd('enseignement', ['heures' => '20', 'type_heure' => 'TD', 'heures_deplacement' => '2.1']
            + (array) json_decode($this->lines['cm']->data, true), $this->agent);
        \PhpOffice\PhpSpreadsheet\Calculation\Calculation::getInstance($workbook)->clearCalculationCache();
        $this->assertEqualsWithDelta($expected, (float) $cell->getCalculatedValue(), 0.0001);

        // Coefficient du TD changé dans la feuille des paramètres.
        $parameters = $workbook->getSheetByName(declaration_xlsx::parameters_title());
        foreach ($parameters->getRowIterator() as $paramrow) {
            $index = $paramrow->getRowIndex();
            if ($parameters->getCell([3, $index])->getValue() === 'TD') {
                $parameters->setCellValue([2, $index], 2);
            }
        }
        \PhpOffice\PhpSpreadsheet\Calculation\Calculation::getInstance($workbook)->clearCalculationCache();
        $this->assertEqualsWithDelta(20 * 2 + 2.1 / 4.2, (float) $cell->getCalculatedValue(), 0.0001);
    }

    /**
     * Une ligne dont l'eqTD retenu n'est pas celui de la formule, ou dont la clé de table ne se
     * retrouve qu'en ignorant les accents, garde sa valeur.
     */
    public function test_value_kept_when_formula_unfaithful(): void {
        global $DB;

        $DB->set_field('ose_line', 'eqtd', '99.0000', ['id' => $this->lines['td']->id]);
        $data = json_decode($this->lines['referent']->data, true);
        $data['type_encadrement'] = 'Enseignant referent';
        $DB->set_field('ose_line', 'data', json_encode($data, JSON_UNESCAPED_UNICODE), ['id' => $this->lines['referent']->id]);

        [$workbook, $rules] = $this->export();
        $cell = $this->cell($workbook, $rules, $this->lines['td']);
        $this->assertFalse($cell->isFormula());
        $this->assertEqualsWithDelta(99.0, (float) $cell->getValue(), 0.0001);
        $cell = $this->cell($workbook, $rules, $this->lines['referent']);
        $this->assertFalse($cell->isFormula());
        $this->assertEqualsWithDelta((float) $this->lines['referent']->eqtd, (float) $cell->getValue(), 0.0001);
    }

    /**
     * Le classeur aux formules se réimporte sans écart ni erreur : la feuille des paramètres
     * n'est pas une rubrique.
     */
    public function test_round_trip_ignores_parameters(): void {
        [, $rules, $path] = $this->export();
        $parsed = (new declaration_xlsx($rules))->parse($path, 'declaration.xlsx', $this->agent);
        $this->assertSame(['changes' => [], 'added' => [], 'errors' => [], 'ignored' => []], $parsed);
    }

    /**
     * Bilan de la campagne : l'eqTD du détail est une formule qui lit les heures déclarées et le
     * type d'heure de la ligne ; le tableur retrouve la valeur validée. Le classeur demande le
     * calcul à l'ouverture, OpenSpout n'écrivant pas le résultat des formules.
     */
    public function test_bilan_detail_formulas(): void {
        global $DB;

        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->campaign->id]);
        $agent = $this->generator->create_agent($this->campaign, ['lastname' => 'Bilan']);
        $teaching = (array) json_decode($this->lines['cm']->data, true);
        $expected = [];
        foreach (
            [['enseignement', $teaching], ['enseignement', ['type_heure' => 'TD', 'heures' => '3'] + $teaching],
                ['reunions', (array) json_decode($this->lines['aeveto']->data, true)],
                ['encadrement', (array) json_decode($this->lines['thesis']->data, true)],
                ['missions', ['mission' => 'M', 'eqtd' => '5', 'renouveler' => 'Non', 'commentaire' => '']]] as [$rubric, $data]
        ) {
            $line = $this->generator->create_validated_line($this->campaign, $agent, $rubric, $data, 'ssp');
            $expected[$line->ref] = (float) $line->eqtd;
        }
        $this->generator->validate_agent($this->campaign, $agent);

        $path = make_request_directory() . '/bilan.xlsx';
        (new \mod_ose\local\output\bilan_xlsx($this->campaign))->write($path);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $this->assertStringContainsString('<calcPr fullCalcOnLoad="1"/>', $zip->getFromName('xl/workbook.xml'));
        $zip->close();

        $workbook = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $sheet = $workbook->getSheetByName(get_string('bilansheet_detail', 'mod_ose'));
        $this->assertNotNull($workbook->getSheetByName(declaration_xlsx::parameters_title()));
        $formulas = 0;
        foreach ($sheet->getRowIterator(2) as $row) {
            $index = $row->getRowIndex();
            $ref = (string) $sheet->getCell('E' . $index)->getValue();
            $this->assertArrayHasKey($ref, $expected);
            $cell = $sheet->getCell('L' . $index);
            if ($cell->isFormula()) {
                $formulas++;
            }
            $message = $ref . ' : ' . $cell->getValue();
            $this->assertEqualsWithDelta($expected[$ref], (float) $cell->getCalculatedValue(), 0.0001, $message);
        }
        // Les quatre lignes calculées ; la mission, saisie directe, reste une valeur.
        $this->assertSame(4, $formulas);
    }
}
