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
     * Lit un fichier.
     *
     * @param string $path Chemin du fichier.
     * @param string $filename Nom du fichier, pour son extension.
     * @return array ['headers' => string[], 'rows' => [['line' => int, 'cells' => string[]]]].
     */
    public static function read_file(string $path, string $filename): array {
        global $CFG;

        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($extension, self::SPREADSHEETS, true)) {
            return self::read_text((string) file_get_contents($path));
        }
        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(false);
            $sheet = $reader->load($path)->getSheet(0);
        } catch (\Throwable $error) {
            throw new \moodle_exception('error:importunreadable', 'mod_ose', '', $filename);
        }
        $lines = [];
        foreach ($sheet->getRowIterator() as $row) {
            $cells = [];
            $iterator = $row->getCellIterator();
            $iterator->setIterateOnlyExistingCells(false);
            foreach ($iterator as $cell) {
                $value = $cell->getCalculatedValue();
                $filled = $value !== null && $value !== '' && is_numeric($value);
                if ($filled && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                    // Une date de classeur est un nombre de jours : on la rend lisible et sans ambiguïté.
                    $value = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('Y-m-d');
                }
                $cells[] = trim((string) $value);
            }
            $lines[$row->getRowIndex()] = $cells;
        }
        return self::build($lines);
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
     * @return array
     */
    private static function build(array $lines): array {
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
            $rows[] = ['line' => $number, 'cells' => $cells];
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
