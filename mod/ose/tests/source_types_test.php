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
use mod_ose\local\config\config_manager;
use mod_ose\local\import\preview;
use mod_ose\local\import\table_reader;
use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\source_importer;
use mod_ose\local\source\source_type;

/**
 * Tests des douze types de source et de l'analyse commune : fichier valide, colonne manquante,
 * date hors période, nom inconnu, doublon, cellules fusionnées, scission, colonnes dans le désordre.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\source\source_type
 * @covers    \mod_ose\local\source\analyser
 * @covers    \mod_ose\local\source\source_importer
 * @covers    \mod_ose\local\source\hours_splitter
 * @covers    \mod_ose\local\import\table_reader
 * @covers    \mod_ose\local\source\s1
 * @covers    \mod_ose\local\source\s2
 * @covers    \mod_ose\local\source\s3
 * @covers    \mod_ose\local\source\s4
 * @covers    \mod_ose\local\source\s5
 * @covers    \mod_ose\local\source\s6
 * @covers    \mod_ose\local\source\s7
 * @covers    \mod_ose\local\source\s8
 * @covers    \mod_ose\local\source\s9
 * @covers    \mod_ose\local\source\s10
 * @covers    \mod_ose\local\source\s11
 * @covers    \mod_ose\local\source\s12
 * @covers    \mod_ose\local\source\s13
 */
final class source_types_test extends \advanced_testcase {
    /** @var \stdClass Campagne en collecte, du 1er septembre 2025 au 31 août 2026. */
    private $campaign;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /** @var \stdClass[] Agents, par repère. */
    private $agents = [];

    /**
     * Prépare une campagne en collecte, son paramétrage de test et trois agents (personnes fictives).
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose, ['state' => campaign_manager::STATE_COLLECTE]);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('config_sources'));
        $people = ['hebrard' => ['Hébrard', 'Élodie'], 'vasseur' => ['Vasseur', 'Joséphine'], 'marchand' => ['Marchand', 'Paul']];
        foreach ($people as $key => [$last, $first]) {
            $this->agents[$key] = $this->generator->create_agent($this->campaign, ['lastname' => $last, 'firstname' => $first]);
        }
    }

    /**
     * Pour chaque type : deux lignes valides, le nombre de lignes qu'elles produisent, le champ
     * qui désigne une personne et celui qui porte la date.
     *
     * @return array
     */
    public static function type_provider(): array {
        $h = 'Hébrard Élodie';
        $v = 'Vasseur Joséphine';
        return [
            'S1' => ['S1', [
                ['agent' => $h, 'cursus' => 'Master', 'module' => 'M1', 'title' => 'Cours A', 'date' => '15/10/2025',
                    'hours' => '2', 'hourtype' => 'Magistral', 'context' => 'Interne', 'travelhours' => '1,5'],
                ['agent' => $v, 'cursus' => 'Master', 'module' => 'M1', 'title' => 'Cours B', 'date' => '16/10/2025',
                    'hours' => '3', 'hourtype' => 'dirige', 'context' => 'externe'],
            ], 2, 'agent', 'date'],
            'S2' => ['S2', [
                ['agent' => $h, 'date' => '03/11/2025', 'activity' => 'Consultation', 'hours' => '4', 'service' => 'Unité A'],
                ['agent' => $v, 'date' => '04/11/2025', 'activity' => 'Garde', 'hours' => '6', 'hourtype' => 'Pratique'],
            ], 2, 'agent', 'date'],
            'S3' => ['S3', [
                ['agent' => $h, 'training' => 'Stage', 'title' => 'Session 1', 'date' => '12/01/2026', 'hours0' => '3',
                    'funder' => 'Fonds A', 'paidelsewhere' => 'non'],
                ['agent' => $v, 'training' => 'Stage', 'title' => 'Session 2', 'date' => '13/01/2026', 'hours1' => '2',
                    'funder' => 'fonds b', 'paidelsewhere' => 'Oui'],
            ], 2, 'agent', 'date'],
            'S4' => ['S4', [
                ['student' => 'Etudiant Un', 'title' => 'Thèse A', 'date' => '20/06/2026', 'director' => $h, 'president' => $v,
                    'members' => 'Marchand Paul'],
                ['student' => 'Etudiant Deux', 'title' => 'Thèse B', 'date' => '21/06/2026', 'director' => $v],
            ], 4, 'director', 'date'],
            'S5' => ['S5', [
                ['agent' => $h, 'supervisiontype' => 'Tutorat', 'student' => 'Etudiant Un', 'date' => '02/02/2026', 'count' => '2'],
                ['agent' => $v, 'supervisiontype' => 'tutorat', 'student' => 'Etudiant Deux'],
            ], 2, 'agent', 'date'],
            'S6' => ['S6', [
                ['instance' => 'Conseil', 'date' => '05/12/2025', 'place' => 'Site nord', 'duration' => '2'],
                ['instance' => 'Conseil', 'date' => '06/03/2026', 'place' => 'visio', 'duration' => '1,5'],
            ], 2, null, 'date'],
            'S7' => ['S7', [
                ['instance' => 'Conseil', 'agent' => $h, 'meetingstatus' => 'Membre', 'campus' => 'Site nord'],
                ['instance' => 'Conseil', 'agent' => $v, 'meetingstatus' => 'Invité', 'campus' => 'Site sud'],
            ], 2, 'agent', null],
            'S8' => ['S8', [
                ['meeting' => 'Réunion A', 'date' => '10/02/2026', 'place' => 'Visio', 'duration' => '1,5',
                    'present' => $h . ', ' . $v],
                ['meeting' => 'Réunion B', 'date' => '11/02/2026', 'duration' => '2', 'invited' => 'Marchand Paul'],
            ], 3, 'present', 'date'],
            'S9' => ['S9', [
                ['module' => 'M2', 'year' => 'A1', 'semester' => 'S1', 'studenthours' => '30', 'responsible' => $h],
                ['module' => 'M3', 'year' => 'A1', 'semester' => 'S2', 'studenthours' => '12,5', 'responsible' => $v],
            ], 2, 'responsible', null],
            'S10' => ['S10', [
                ['agent' => $h, 'mission' => 'Mission X', 'eqtd' => '12'],
                ['agent' => $v, 'mission' => 'Mission Y', 'eqtd' => '6,5'],
            ], 2, 'agent', null],
            'S11' => ['S11', [
                ['agent' => $h, 'cursus' => 'Master', 'module' => 'M1', 'title' => 'Visite A', 'date' => '14/04/2026',
                    'halfdays' => '2'],
                ['agent' => $v, 'cursus' => 'Master', 'module' => 'M1', 'title' => 'Visite B', 'date' => '15/04/2026',
                    'halfdays' => '1'],
            ], 2, 'agent', 'date'],
            'S12' => ['S12', [
                ['agent' => $h, 'group' => 'Groupe Y'],
                ['agent' => $v, 'group' => 'Groupe Y'],
            ], 2, 'agent', null],
            'S13' => ['S13', [
                ['agent' => $h, 'training' => 'Formation à la sécurité', 'title' => 'Habilitation', 'date' => '14/04/2026',
                    'hours' => '7'],
                ['agent' => $v, 'training' => 'Formation à la sécurité', 'date' => '15/04/2026'],
            ], 2, 'agent', 'date'],
        ];
    }

    /**
     * Type de source de la campagne de test.
     *
     * @param string $code Code du type.
     * @return source_type
     */
    private function type(string $code): source_type {
        return source_type::create($code, config_manager::content($this->campaign->id));
    }

    /**
     * Tableau « intitulés puis lignes » d'un type, colonnes dans l'ordre du gabarit.
     *
     * @param string $code Code du type.
     * @param array $rows Lignes : champ => texte.
     * @return array
     */
    private function grid(string $code, array $rows): array {
        $type = $this->type($code);
        $fields = array_keys($type->fields());
        $grid = [array_map([$type, 'label'], $fields)];
        foreach ($rows as $row) {
            $grid[] = array_map(static function (string $field) use ($row): string {
                return $row[$field] ?? '';
            }, $fields);
        }
        return $grid;
    }

    /**
     * Écrit un classeur et rend son chemin.
     *
     * @param array $sheets Nom de feuille => tableau de cellules.
     * @param array $merges Nom de feuille => plages fusionnées.
     * @return string
     */
    private function workbook(array $sheets, array $merges = []): string {
        global $CFG;

        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
        $workbook = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $workbook->removeSheetByIndex(0);
        foreach ($sheets as $name => $cells) {
            $sheet = $workbook->createSheet();
            $sheet->setTitle($name);
            foreach ($cells as $rowindex => $row) {
                foreach (array_values($row) as $colindex => $value) {
                    $sheet->getCell([$colindex + 1, $rowindex + 1])->setValueExplicit(
                        (string) $value,
                        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                    );
                }
            }
            foreach ($merges[$name] ?? [] as $range) {
                $sheet->mergeCells($range);
            }
        }
        $path = make_request_directory() . '/source.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($workbook))->save($path);
        return $path;
    }

    /**
     * Texte CSV d'un tableau.
     *
     * @param array $grid Tableau de cellules.
     * @return string
     */
    private function csv(array $grid): string {
        return implode("\n", array_map(static function (array $row): string {
            return implode(';', $row);
        }, $grid)) . "\n";
    }

    /**
     * Dépose un tableau lu pour une source du type donné, par le parcours d'import, sans
     * correspondance manuelle. Rend le lot et ses lignes.
     *
     * @param string $code Code du type.
     * @param array $table Tableau lu par table_reader.
     * @return array [lot, lignes, source attendue]
     */
    private function deposit(string $code, array $table): array {
        global $DB, $USER;

        $sourcedef = $this->generator->create_source_def($this->campaign, ['sourcetype' => $code, 'depositorid' => $USER->id]);
        $batch = batch_manager::create_draft($sourcedef, $USER->id, batch_manager::ORIGIN_FILE, 'source.xlsx');
        $importer = new source_importer($sourcedef, $batch);
        $record = preview::start($this->campaign, $importer, 'source.xlsx', $table);
        $this->assertSame([], preview::missing_required($importer, $record), 'Aucune correspondance manuelle attendue.');
        preview::confirm($record, $importer, $this->campaign);
        $batch = $DB->get_record('ose_source_batch', ['id' => $batch->id], '*', MUST_EXIST);
        return [$batch, array_values($DB->get_records('ose_source_line', ['batchid' => $batch->id], 'id')), $sourcedef];
    }

    /**
     * Les treize types existent, chacun avec sa classe, son intitulé et ses champs.
     */
    public function test_thirteen_types(): void {
        $codes = source_type::codes();
        $this->assertSame(['S1', 'S2', 'S3', 'S4', 'S5', 'S6', 'S7', 'S8', 'S9', 'S10', 'S11', 'S12', 'S13'], $codes);
        $this->assertSame($codes, array_keys(self::type_provider()));
        foreach ($codes as $code) {
            $type = $this->type($code);
            $this->assertSame($code, $type->code());
            $this->assertNotEmpty($type->title());
            $this->assertNotEmpty($type->help());
            $this->assertContains(true, array_column($type->fields(), 'required'), $code);
            foreach (array_keys($type->fields()) as $field) {
                $this->assertContains(table_reader::normalise_header($type->label($field)), $type->aliases($field));
            }
        }
        $this->expectException(\moodle_exception::class);
        source_type::create('S99', []);
    }

    /**
     * Fichier valide : le gabarit rempli puis redéposé est accepté sans correspondance manuelle.
     *
     * @dataProvider type_provider
     * @param string $code Code du type.
     * @param array $rows Lignes valides.
     * @param int $expected Nombre de lignes produites.
     */
    public function test_template_roundtrip(string $code, array $rows, int $expected): void {
        global $DB;

        $path = $this->workbook(['Feuille' => $this->grid($code, $rows)]);
        $table = table_reader::read_file($path, 'source.xlsx', $this->type($code)->all_sheets());
        [$batch, $lines, $sourcedef] = $this->deposit($code, $table);

        $this->assertSame(batch_manager::STATE_CHECKED, $batch->state);
        $summary = json_decode($batch->report, true);
        $this->assertSame(2, $summary['rows']);
        $this->assertSame($expected, $summary['lines']);
        $this->assertSame($expected, $summary[analyser::STATUS_OK], json_encode(array_column($lines, 'messages')));
        $this->assertSame(0, $summary['outofperiod']);
        foreach ($lines as $line) {
            // Chaque ligne garde son lot et son numéro de ligne dans le fichier.
            $this->assertEquals($batch->id, $line->batchid);
            $this->assertContains((int) $line->linenum, [2, 3]);
            $this->assertSame($code, $line->sourcetype);
        }
        // La correspondance des colonnes est mémorisée pour cette définition de source.
        $this->assertTrue($DB->record_exists('ose_import_map', ['oseid' => $this->campaign->oseid,
            'importtype' => source_importer::type_for($sourcedef->id)]));

        $this->redirectMessages();
        $this->assertSame(batch_manager::STATE_ACCEPTED, batch_manager::accept($batch->id)->state);
    }

    /**
     * Colonnes dans le désordre, intitulés sans accents ni casse, lignes vides : même lecture.
     *
     * @dataProvider type_provider
     * @param string $code Code du type.
     * @param array $rows Lignes valides.
     */
    public function test_shuffled_columns(string $code, array $rows): void {
        $digest = static function (array $lines): array {
            return array_map(static function (\stdClass $line): array {
                return [$line->status, $line->rawname, $line->agentid, json_decode($line->data, true)];
            }, $lines);
        };
        [, $ordered] = $this->deposit($code, table_reader::read_text($this->csv($this->grid($code, $rows))));

        $grid = $this->grid($code, $rows);
        $grid[0] = array_map(static function (string $label): string {
            return \core_text::strtoupper(\core_text::specialtoascii($label));
        }, $grid[0]);
        $shuffled = [];
        foreach ($grid as $row) {
            $shuffled[] = array_merge(['x'], array_reverse($row));
            $shuffled[] = [];
        }
        $shuffled[0][0] = 'Colonne en trop';
        [, $lines] = $this->deposit($code, table_reader::read_text($this->csv($shuffled)));

        $this->assertSame($digest($ordered), $digest($lines));
    }

    /**
     * Colonne obligatoire manquante : le dépôt est arrêté et le message nomme ce qui manque.
     *
     * @dataProvider type_provider
     * @param string $code Code du type.
     * @param array $rows Lignes valides.
     */
    public function test_missing_column(string $code, array $rows): void {
        global $USER;

        $type = $this->type($code);
        $required = array_key_first(array_filter(array_column($type->fields(), 'required')));
        $field = array_keys($type->fields())[$required];
        $grid = $this->grid($code, $rows);
        foreach ($grid as &$row) {
            array_splice($row, $required, 1);
        }
        unset($row);

        $sourcedef = $this->generator->create_source_def($this->campaign, ['sourcetype' => $code, 'depositorid' => $USER->id]);
        $importer = new source_importer($sourcedef);
        $record = preview::start($this->campaign, $importer, 'source.csv', table_reader::read_text($this->csv($grid)));
        $this->assertSame([$field], preview::missing_required($importer, $record));
        $this->assertStringContainsString(
            $type->label($field),
            get_string('depositmissingcolumns', 'mod_ose', $importer->label($field))
        );
    }

    /**
     * Doublon : la seconde ligne identique est une anomalie qui renvoie à la première.
     *
     * @dataProvider type_provider
     * @param string $code Code du type.
     * @param array $rows Lignes valides.
     * @param int $expected Nombre de lignes produites.
     */
    public function test_duplicate(string $code, array $rows, int $expected): void {
        [$batch, $lines] = $this->deposit($code, table_reader::read_text($this->csv($this->grid($code, [$rows[1], $rows[1]]))));

        $summary = json_decode($batch->report, true);
        $this->assertGreaterThan(0, $summary[analyser::STATUS_ANOMALY]);
        $this->assertEquals($summary['lines'] / 2, $summary[analyser::STATUS_ANOMALY]);
        $last = end($lines);
        $this->assertSame(analyser::STATUS_ANOMALY, $last->status);
        $this->assertEquals(3, $last->linenum);
        $this->assertStringContainsString(get_string('sourceanomaly:duplicate', 'mod_ose', 2), $last->messages);
    }

    /**
     * Nom inconnu : la ligne attend, le nom entre dans la file des noms à rapprocher avec sa source.
     *
     * @dataProvider type_provider
     * @param string $code Code du type.
     * @param array $rows Lignes valides.
     * @param int $expected Nombre de lignes produites.
     * @param string|null $person Champ qui désigne une personne.
     */
    public function test_unknown_name(string $code, array $rows, int $expected, ?string $person): void {
        global $DB;

        if ($person === null) {
            // Un type sans personne ne rapproche aucun nom : ses lignes ne sont rattachées à aucun agent.
            [, $lines] = $this->deposit($code, table_reader::read_text($this->csv($this->grid($code, $rows))));
            $this->assertSame([null, null], array_column($lines, 'agentid'));
            $this->assertSame(0, $DB->count_records('ose_unmatched', ['campaignid' => $this->campaign->id]));
            return;
        }
        $rows[0][$person] = 'Inconnu Total';
        [$batch, $lines] = $this->deposit($code, table_reader::read_text($this->csv($this->grid($code, $rows))));

        $unknown = array_values(array_filter($lines, static function (\stdClass $line): bool {
            return $line->rawname === 'Inconnu Total';
        }));
        $this->assertCount(1, $unknown);
        $this->assertSame(analyser::STATUS_UNMATCHED, $unknown[0]->status);
        $this->assertNull($unknown[0]->agentid);
        $this->assertSame(1, json_decode($batch->report, true)[analyser::STATUS_UNMATCHED]);
        $queued = $DB->get_record(
            'ose_unmatched',
            ['campaignid' => $this->campaign->id, 'rawname' => 'Inconnu Total'],
            '*',
            MUST_EXIST
        );
        $this->assertSame($code, $queued->source);
        $this->assertSame(['batch:' . $batch->id . ':2'], json_decode($queued->linerefs, true));
    }

    /**
     * Date hors période : la ligne est isolée et signalée, pas rejetée.
     *
     * @dataProvider type_provider
     * @param string $code Code du type.
     * @param array $rows Lignes valides.
     * @param int $expected Nombre de lignes produites.
     * @param string|null $person Champ qui désigne une personne.
     * @param string|null $date Champ qui porte la date.
     */
    public function test_out_of_period(string $code, array $rows, int $expected, ?string $person, ?string $date): void {
        if ($date === null) {
            // Un type sans date n'a pas de ligne hors période.
            $this->assertArrayNotHasKey('date', $this->type($code)->fields());
            return;
        }
        $rows[1][$date] = '15/10/2024';
        [$batch, $lines] = $this->deposit($code, table_reader::read_text($this->csv($this->grid($code, $rows))));

        $summary = json_decode($batch->report, true);
        $this->assertGreaterThan(0, $summary['outofperiod']);
        $this->assertSame(0, $summary[analyser::STATUS_ANOMALY]);
        foreach ($lines as $line) {
            $this->assertEquals($line->linenum == 3 ? 1 : 0, $line->outofperiod);
            $this->assertSame(analyser::STATUS_OK, $line->status);
        }
    }

    /**
     * Cellules fusionnées : la valeur de la fusion vaut pour toutes les lignes qu'elle couvre.
     *
     * @dataProvider type_provider
     * @param string $code Code du type.
     * @param array $rows Lignes valides.
     * @param int $expected Nombre de lignes produites.
     */
    public function test_merged_cells(string $code, array $rows, int $expected): void {
        $type = $this->type($code);
        // On fusionne, sur les deux lignes, la première colonne de texte libre qui n'est pas un nom.
        $fields = array_keys($type->fields());
        $index = null;
        foreach ($fields as $position => $field) {
            if ($type->fields()[$field]['type'] === source_type::TEXT && !in_array($field, ['hours', 'hourtype'], true)) {
                $index = $position;
                break;
            }
        }
        $this->assertNotNull($index, $code);
        $grid = $this->grid($code, $rows);
        $grid[1][$index] = 'Valeur fusionnée';
        $grid[2][$index] = '';
        $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1);
        $path = $this->workbook(['Feuille' => $grid], ['Feuille' => [$column . '2:' . $column . '3']]);

        [$batch, $lines] = $this->deposit($code, table_reader::read_file($path, 'source.xlsx', $type->all_sheets()));

        $this->assertSame($expected, json_decode($batch->report, true)[analyser::STATUS_OK]);
        foreach ($lines as $line) {
            $this->assertSame('Valeur fusionnée', json_decode($line->data, true)[$fields[$index]], 'Ligne ' . $line->linenum);
        }
    }

    /**
     * Scission : une ligne qui mêle deux types d'heure donne deux lignes, chacune avec son type
     * et son volume ; sans autant de volumes que de types, c'est une anomalie.
     */
    public function test_s1_split(): void {
        $rows = self::type_provider()['S1'][1];
        $rows[0]['hourtype'] = 'Magistral / dirigé';
        $rows[0]['hours'] = '2/1,5';
        $rows[1]['hourtype'] = 'Magistral/Dirigé';
        $rows[1]['hours'] = '3';
        [$batch, $lines] = $this->deposit('S1', table_reader::read_text($this->csv($this->grid('S1', $rows))));

        $this->assertCount(3, $lines);
        $first = json_decode($lines[0]->data, true);
        $second = json_decode($lines[1]->data, true);
        $this->assertSame(['Magistral', '2'], [$first['hourtype'], $first['hours']]);
        $this->assertSame(['Dirigé', '1.5'], [$second['hourtype'], $second['hours']]);
        $this->assertEquals([2, 2], [$lines[0]->linenum, $lines[1]->linenum]);
        $this->assertSame([analyser::STATUS_OK, analyser::STATUS_OK], [$lines[0]->status, $lines[1]->status]);
        $this->assertEquals($this->agents['hebrard']->id, $lines[1]->agentid);
        $this->assertSame(analyser::STATUS_ANOMALY, $lines[2]->status);
        $this->assertSame(get_string('sourceanomaly:split', 'mod_ose'), $lines[2]->messages);
        $this->assertSame(1, json_decode($batch->report, true)[analyser::STATUS_ANOMALY]);
    }

    /**
     * S2 : toutes les feuilles sont lues, le type par défaut vient du paramétrage, et un décompte
     * sans dates porte une date technique.
     */
    public function test_s2_sheets_and_undated(): void {
        $rows = self::type_provider()['S2'][1];
        $first = $this->grid('S2', [$rows[0]]);
        // La seconde feuille range ses colonnes autrement et ne porte pas de dates.
        $type = $this->type('S2');
        $second = [[$type->label('hours'), $type->label('agent'), $type->label('activity')],
            ['120', 'Vasseur Joséphine', 'Décompte annuel']];
        $path = $this->workbook(['Automne' => $first, 'Annuel' => $second]);

        [$batch, $lines] = $this->deposit('S2', table_reader::read_file($path, 'source.xlsx', true));

        $this->assertCount(2, $lines);
        $this->assertSame(['Automne', 'Annuel'], array_column($lines, 'sheet'));
        $this->assertSame('Pratique', json_decode($lines[0]->data, true)['hourtype']);
        $this->assertEquals([0, 1], array_column($lines, 'nodate'));
        $this->assertEquals($this->campaign->startdate, $lines[1]->linedate);
        $this->assertEquals(0, $lines[1]->outofperiod);
        $this->assertEquals($this->agents['vasseur']->id, $lines[1]->agentid);
        $this->assertSame(1, json_decode($batch->report, true)['nodate']);

        // Sans l'option, seule la première feuille est lue.
        $this->assertCount(1, table_reader::read_file($path, 'source.xlsx')['rows']);
    }

    /**
     * S3 : une ligne par colonne d'heures remplie ; aucune colonne remplie, c'est une anomalie.
     */
    public function test_s3_hour_columns(): void {
        $rows = self::type_provider()['S3'][1];
        $rows[0]['hours1'] = '1,5';
        unset($rows[1]['hours1']);
        [, $lines] = $this->deposit('S3', table_reader::read_text($this->csv($this->grid('S3', $rows))));

        $this->assertCount(3, $lines);
        $data = array_map(static function (\stdClass $line): array {
            return json_decode($line->data, true);
        }, $lines);
        $this->assertSame(['Magistral', '3'], [$data[0]['hourtype'], $data[0]['hours']]);
        $this->assertSame(['Dirigé', '1.5'], [$data[1]['hourtype'], $data[1]['hours']]);
        $this->assertSame(['Fonds A', '0'], [$data[0]['funder'], $data[0]['paidelsewhere']]);
        $this->assertArrayNotHasKey('hours0', $data[0]);
        $this->assertSame(analyser::STATUS_ANOMALY, $lines[2]->status);
        $this->assertSame(get_string('sourceanomaly:nohours', 'mod_ose'), $lines[2]->messages);
    }

    /**
     * S4 : une ligne d'encadrement par rôle, avec le type d'encadrement que le paramétrage lui donne.
     */
    public function test_s4_roles(): void {
        $rows = self::type_provider()['S4'][1];
        [, $lines] = $this->deposit('S4', table_reader::read_text($this->csv($this->grid('S4', [$rows[0]]))));

        $got = array_map(static function (\stdClass $line): array {
            $data = json_decode($line->data, true);
            return [$data['role'], $data['supervisiontype'], (int) $line->agentid];
        }, $lines);
        $this->assertSame([
            ['director', 'Direction', (int) $this->agents['hebrard']->id],
            ['president', 'Présidence', (int) $this->agents['vasseur']->id],
            ['members', 'Jury', (int) $this->agents['marchand']->id],
        ], $got);
    }

    /**
     * S8 : présents, convoqués, cumul sans dates ; la valeur de présence vient du paramétrage.
     */
    public function test_s8_variants(): void {
        $rows = [
            ['meeting' => 'Réunion A', 'date' => '10/02/2026', 'duration' => '1,5',
                'present' => 'Hébrard Élodie et Vasseur Joséphine'],
            ['meeting' => 'Réunion B', 'date' => '11/02/2026', 'duration' => '2', 'invited' => 'Marchand Paul'],
            ['meeting' => 'Cumul', 'duration' => '14', 'agent' => 'Marchand Paul', 'period' => 'Semestre 1'],
            ['meeting' => 'Sans date', 'duration' => '1', 'present' => 'Marchand Paul'],
            ['meeting' => 'Sans personne', 'date' => '12/02/2026', 'duration' => '1'],
        ];
        [, $lines] = $this->deposit('S8', table_reader::read_text($this->csv($this->grid('S8', $rows))));

        $this->assertCount(6, $lines);
        $presence = array_map(static function (\stdClass $line): string {
            return json_decode($line->data, true)['presence'] ?? '';
        }, $lines);
        $this->assertSame(['Oui', 'Oui', 'Non', 'Oui', 'Oui', ''], $presence);
        $this->assertEquals([1, 1, 0, 0, 0, 0], array_column($lines, 'cointervention'));
        $this->assertEquals([0, 0, 0, 1, 0, 0], array_column($lines, 'nodate'));
        $this->assertSame([analyser::STATUS_OK, analyser::STATUS_OK, analyser::STATUS_OK, analyser::STATUS_OK,
            analyser::STATUS_ANOMALY, analyser::STATUS_ANOMALY], array_column($lines, 'status'));
        $this->assertSame(get_string('sourceanomaly:nopeople', 'mod_ose'), $lines[5]->messages);
    }

    /**
     * S12 : ni date ni durée, présence à confirmer.
     */
    public function test_s12_undated_membership(): void {
        $rows = self::type_provider()['S12'][1];
        [, $lines] = $this->deposit('S12', table_reader::read_text($this->csv($this->grid('S12', $rows))));

        $data = json_decode($lines[0]->data, true);
        $this->assertSame(['Groupe Y', '', 'Non'], [$data['group'], $data['duration'], $data['presence']]);
        $this->assertEquals(1, $lines[0]->nodate);
        $this->assertEquals($this->campaign->startdate, $lines[0]->linedate);
    }

    /**
     * Contrôles de type : nombre, date, valeur de liste, oui ou non, champ obligatoire, ordre des dates.
     */
    public function test_field_checks(): void {
        $base = self::type_provider()['S1'][1][0];
        $rows = [
            ['travelhours' => 'beaucoup'] + $base,
            ['date' => '31/02/2026', 'title' => 'B'] + $base,
            ['context' => 'Ailleurs', 'title' => 'C'] + $base,
            ['agent' => '', 'title' => 'D'] + $base,
            ['dateend' => '01/10/2025', 'title' => 'E'] + $base,
            ['hourtype' => 'Inconnu', 'title' => 'F'] + $base,
        ];
        [, $lines] = $this->deposit('S1', table_reader::read_text($this->csv($this->grid('S1', $rows))));

        $type = $this->type('S1');
        $error = static function (string $key, string $field, string $value) use ($type): string {
            return get_string('sourceanomaly:' . $key, 'mod_ose', (object) ['field' => $type->label($field), 'value' => $value]);
        };
        $this->assertSame([
            $error('number', 'travelhours', 'beaucoup'),
            $error('date', 'date', '31/02/2026'),
            $error('choice', 'context', 'Ailleurs'),
            get_string('sourceanomaly:required', 'mod_ose', $type->label('agent')),
            get_string('sourceanomaly:dateorder', 'mod_ose'),
            $error('choice', 'hourtype', 'Inconnu'),
        ], array_column($lines, 'messages'));
        $this->assertSame(array_fill(0, 6, analyser::STATUS_ANOMALY), array_column($lines, 'status'));

        $this->assertTrue(analyser::parse_bool('OUI'));
        $this->assertFalse(analyser::parse_bool('non'));
        $this->assertNull(analyser::parse_bool('peut-être'));
    }

    /**
     * Fichier illisible ou vide : refusé avec un message.
     */
    public function test_unreadable_file(): void {
        $path = make_request_directory() . '/faux.xlsx';
        file_put_contents($path, 'Ceci n\'est pas un classeur.');
        try {
            table_reader::read_file($path, 'faux.xlsx');
            $this->fail('Un fichier illisible doit être refusé.');
        } catch (\moodle_exception $error) {
            $this->assertSame('error:importunreadable', $error->errorcode);
        }
        $this->expectException(\moodle_exception::class);
        table_reader::read_text("\n\n");
    }
}
