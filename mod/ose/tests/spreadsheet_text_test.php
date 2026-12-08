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

use mod_ose\local\output\spreadsheet_text;
use mod_ose\local\output\xlsx_stream;

/**
 * Textes libres dans les exports : aucun ne s'exécute comme une formule à l'ouverture du
 * classeur, et les nombres restent des nombres.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\output\spreadsheet_text
 * @covers    \mod_ose\local\output\xlsx_stream
 */
final class spreadsheet_text_test extends \advanced_testcase {
    /**
     * Valeurs neutralisées et valeurs laissées telles quelles.
     */
    public function test_value(): void {
        $this->assertSame("'=HYPERLINK(\"https://exemple.test\")", spreadsheet_text::value('=HYPERLINK("https://exemple.test")'));
        $this->assertSame("'+cmd", spreadsheet_text::value('+cmd'));
        $this->assertSame("'@SUM(A1)", spreadsheet_text::value('@SUM(A1)'));
        $this->assertSame("' =1+1", spreadsheet_text::value(' =1+1'));
        $this->assertSame("'- puce", spreadsheet_text::value('- puce'));
        $this->assertSame("'\t=1", spreadsheet_text::value("\t=1"));
        // Nombres, tiret seul (valeur vide de Moodle) et textes ordinaires : inchangés.
        $this->assertSame('-2.5', spreadsheet_text::value('-2.5'));
        $this->assertSame('-', spreadsheet_text::value('-'));
        $this->assertSame('Cours magistral', spreadsheet_text::value('Cours magistral'));
        $this->assertSame(12.5, spreadsheet_text::value(12.5));
        $this->assertNull(spreadsheet_text::value(null));

        $row = spreadsheet_text::row((object) ['motif' => '=1+1', 'eqtd' => 3]);
        $this->assertSame("'=1+1", $row->motif);
        $this->assertSame(3, $row->eqtd);
        $this->assertSame(["'=1+1", 'ok'], spreadsheet_text::row(['=1+1', 'ok']));
    }

    /**
     * Le classeur écrit en flux garde le texte comme texte : relu, la cellule n'est pas une
     * formule.
     */
    public function test_xlsx_stream_writes_text(): void {
        global $CFG;
        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');

        $path = make_request_directory() . '/export.xlsx';
        $stream = new xlsx_stream($path);
        $stream->sheet('Bilan', ['Commentaire', 'eqTD']);
        $stream->row(['=HYPERLINK("https://exemple.test";"Voir")', \mod_ose\local\calc\decimal::of('1.5')]);
        $stream->close();

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        $cell = $sheet->getCell('A2');
        $types = \PhpOffice\PhpSpreadsheet\Cell\DataType::class;
        $this->assertNotSame($types::TYPE_FORMULA, $cell->getDataType());
        $this->assertContains($cell->getDataType(), [$types::TYPE_STRING, $types::TYPE_INLINE]);
        $this->assertSame('=HYPERLINK("https://exemple.test";"Voir")', (string) $cell->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC, $sheet->getCell('B2')->getDataType());
    }
}
