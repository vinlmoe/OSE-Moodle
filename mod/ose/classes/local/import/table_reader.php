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

namespace mod_ose\local\import;

/**
 * Lecture d'un tableau déposé (xlsx, xls, csv) ou collé : la première feuille seule, la première
 * ligne non vide comme intitulés, les lignes vides ignorées.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class table_reader {
    /** Extensions lues comme des classeurs. */
    const SPREADSHEETS = ['xlsx', 'xls', 'ods'];

    /**
     * Lit un fichier. Les cellules fusionnées portent toutes la valeur de la fusion.
     *
     * @param string $path Chemin du fichier.
     * @param string $filename Nom du fichier, pour son extension.
     * @param bool $allsheets Vrai pour lire toutes les feuilles d'un classeur, et non la première
     *                        seulement : les colonnes des feuilles suivantes sont rangées d'après
     *                        leurs intitulés sous celles de la première.
     * @return array ['headers' => string[], 'rows' => [['line' => int, 'sheet' => string, 'cells' => string[]]]].
     */
    public static function read_file(string $path, string $filename, bool $allsheets = false): array {
        global $CFG;

        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($extension, self::SPREADSHEETS, true)) {
            return self::read_text((string) file_get_contents($path));
        }
        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(false);
            $workbook = $reader->load($path);
            $sheets = $allsheets ? $workbook->getAllSheets() : [$workbook->getSheet(0)];
        } catch (\Throwable $error) {
            throw new \moodle_exception('error:importunreadable', 'mod_ose', '', $filename);
        }
        $table = null;
        foreach ($sheets as $sheet) {
            $lines = self::sheet_lines($sheet);
            if (!array_filter($lines, 'implode')) {
                continue;
            }
            $part = self::build($lines, $allsheets ? $sheet->getTitle() : '');
            $table = $table === null ? $part : self::append($table, $part);
        }
        if ($table === null) {
            throw new \moodle_exception('error:importempty', 'mod_ose');
        }
        return $table;
    }

    /**
     * Lit les lignes d'une feuille.
     *
     * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet Feuille.
     * @return array Numéro de ligne => cellules.
     */
    private static function sheet_lines(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): array {
        $lines = [];
        foreach ($sheet->getRowIterator() as $row) {
            $cells = [];
            $iterator = $row->getCellIterator();
            $iterator->setIterateOnlyExistingCells(false);
            foreach ($iterator as $cell) {
                try {
                    $value = $cell->getCalculatedValue();
                } catch (\Throwable $error) {
                    // Une formule que le lecteur ne sait pas recalculer (fonction inconnue, formule
                    // matricielle) ne doit pas faire échouer tout le classeur : on garde la valeur
                    // enregistrée par le tableur.
                    $value = $cell->getOldCalculatedValue();
                }
                $filled = $value !== null && $value !== '' && is_numeric($value);
                if ($filled && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                    // Une date de classeur est un nombre de jours : on la rend lisible et sans ambiguïté.
                    $value = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('Y-m-d');
                }
                $cells[] = trim((string) $value);
            }
            $lines[$row->getRowIndex()] = $cells;
        }
        // Une fusion ne garde sa valeur que dans sa première cellule : on la reporte dans les autres.
        foreach ($sheet->getMergeCells() as $range) {
            [[$firstcol, $firstrow], [$lastcol, $lastrow]] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::rangeBoundaries($range);
            $value = $lines[$firstrow][$firstcol - 1] ?? '';
            for ($rownum = $firstrow; $rownum <= $lastrow; $rownum++) {
                for ($col = $firstcol; $col <= $lastcol; $col++) {
                    if (isset($lines[$rownum]) && array_key_exists($col - 1, $lines[$rownum])) {
                        $lines[$rownum][$col - 1] = $value;
                    }
                }
            }
        }
        return $lines;
    }

    /**
     * Ajoute à un tableau les lignes d'une autre feuille, colonne par colonne d'après les intitulés.
     *
     * @param array $table Tableau déjà lu.
     * @param array $part Tableau de la feuille suivante.
     * @return array
     */
    private static function append(array $table, array $part): array {
        $known = array_map([self::class, 'normalise_header'], $table['headers']);
        $target = [];
        foreach ($part['headers'] as $index => $header) {
            $position = array_search(self::normalise_header($header), $known, true);
            if ($position === false || self::normalise_header($header) === '') {
                $position = count($table['headers']);
                $table['headers'][] = $header;
                $known[] = self::normalise_header($header);
            }
            $target[$index] = $position;
        }
        foreach ($part['rows'] as $row) {
            $cells = array_fill(0, count($table['headers']), '');
            foreach ($row['cells'] as $index => $value) {
                if (isset($target[$index])) {
                    $cells[$target[$index]] = $value;
                }
            }
            $table['rows'][] = ['cells' => $cells] + $row;
        }
        return $table;
    }

    /**
     * Lit un texte CSV. Le séparateur est deviné sur la première ligne : point-virgule,
     * tabulation ou virgule.
     *
     * @param string $text Contenu.
     * @return array ['headers' => string[], 'rows' => [['line' => int, 'cells' => string[]]]].
     */
    public static function read_text(string $text): array {
        $text = \core_text::trim_utf8_bom($text);
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = \core_text::convert($text, 'windows-1252', 'utf-8');
        }
        $first = strtok(ltrim($text), "\r\n") ?: '';
        $delimiter = ',';
        foreach ([';', "\t"] as $candidate) {
            if (substr_count($first, $candidate) > substr_count($first, $delimiter)) {
                $delimiter = $candidate;
            }
        }
        $lines = [];
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $text);
        rewind($handle);
        $number = 0;
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $number++;
            $lines[$number] = array_map(static function ($cell): string {
                return trim((string) $cell);
            }, $cells);
        }
        fclose($handle);
        return self::build($lines);
    }

    /**
     * Sépare les intitulés des lignes de données et écarte les lignes vides.
     *
     * @param array $lines Numéro de ligne => cellules.
     * @param string $sheet Nom de la feuille, quand plusieurs sont lues.
     * @return array
     */
    private static function build(array $lines, string $sheet = ''): array {
        $headers = null;
        $rows = [];
        foreach ($lines as $number => $cells) {
            if (implode('', $cells) === '') {
                continue;
            }
            if ($headers === null) {
                $headers = $cells;
                continue;
            }
            $rows[] = ['line' => $number, 'sheet' => $sheet, 'cells' => $cells];
        }
        if ($headers === null) {
            throw new \moodle_exception('error:importempty', 'mod_ose');
        }
        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * Normalise un intitulé de colonne : sans accents ni casse ni ponctuation.
     *
     * @param string $header Intitulé.
     * @return string
     */
    public static function normalise_header(string $header): string {
        $header = \Normalizer::normalize($header, \Normalizer::FORM_D);
        $header = preg_replace('/\p{Mn}+/u', '', $header);
        $header = preg_replace('/[^a-z0-9]+/', ' ', \core_text::strtolower($header));
        return trim($header);
    }

    /**
     * Lit une date écrite dans une cellule : AAAA-MM-JJ, JJ/MM/AAAA ou JJ-MM-AAAA.
     *
     * @param string $text Texte de la cellule.
     * @return int|null Horodatage du jour à minuit, 0 si la cellule est vide, nul si elle est illisible.
     */
    public static function parse_date(string $text): ?int {
        $text = trim($text);
        if ($text === '') {
            return 0;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $text, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $text, $m)) {
            [$year, $month, $day] = [(int) $m[3], (int) $m[2], (int) $m[1]];
        } else {
            return null;
        }
        return checkdate($month, $day, $year) ? make_timestamp($year, $month, $day) : null;
    }

    /**
     * Lit un nombre écrit avec une virgule ou un point.
     *
     * @param string $text Texte de la cellule.
     * @return float|null Nul si la cellule est vide ou illisible.
     */
    public static function parse_number(string $text): ?float {
        $text = str_replace([' ', ','], ['', '.'], trim($text));
        return is_numeric($text) ? (float) $text : null;
    }
}
