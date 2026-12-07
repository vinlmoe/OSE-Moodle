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

namespace mod_ose\local\declaration;

/**
 * Déclaration au format du formulaire historique : une feuille par rubrique, nommée d'après
 * elle ; en tête de chaque feuille l'identifiant de la ligne, les champs de la rubrique dans
 * l'ordre du paramétrage, puis les colonnes calculées (eqTD, état).
 *
 * L'import relit ce classeur et ne garde que les écarts avec la déclaration en base, à
 * montrer avant confirmation ; les colonnes calculées ne s'importent pas. Les écarts passent
 * ensuite par line_editor, avec les mêmes règles que la grille.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_xlsx {
    /** Longueur maximale d'un nom de feuille. */
    const SHEET_TITLE_MAX = 31;

    /** @var line_rules Règles. */
    private $rules;

    /**
     * Classeur d'une campagne.
     *
     * @param line_rules $rules Règles.
     */
    public function __construct(line_rules $rules) {
        global $CFG;

        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
        $this->rules = $rules;
    }

    /**
     * Nom de la feuille d'une rubrique.
     *
     * @param array $rubric Rubrique.
     * @return string
     */
    public static function sheet_title(array $rubric): string {
        $title = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', format_string($rubric['label'])));
        return \core_text::substr($title !== '' ? $title : $rubric['id'], 0, self::SHEET_TITLE_MAX);
    }

    /**
     * Nom de la feuille des paramètres lus par les formules d'eqTD.
     *
     * @return string
     */
    public static function parameters_title(): string {
        return \core_text::substr(get_string('xlsxparameters', 'mod_ose'), 0, self::SHEET_TITLE_MAX);
    }

    /**
     * Intitulés des colonnes calculées.
     *
     * @return string[]
     */
    private static function calculated(): array {
        return [get_string('eqtd', 'mod_ose'), get_string('linestate', 'mod_ose')];
    }

    /**
     * Construit le classeur de la déclaration d'un agent.
     *
     * @param \stdClass $agent Agent.
     * @param string[] $hidden Rubriques à ne pas exporter.
     * @return \PhpOffice\PhpSpreadsheet\Spreadsheet
     */
    public function build(\stdClass $agent, array $hidden = []): \PhpOffice\PhpSpreadsheet\Spreadsheet {
        global $DB;

        $workbook = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $workbook->removeSheetByIndex(0);
        $settings = $this->rules->settings;
        $statuses = [line_rules::STATUS_OK => get_string('linestatus_ok', 'mod_ose'),
            line_rules::STATUS_TOCONFIRM => get_string('linestatus_toconfirm', 'mod_ose'),
            line_rules::STATUS_INCOMPLETE => get_string('linestatus_incomplete', 'mod_ose')];
        $formulas = new \mod_ose\local\calc\excel_formula($settings, self::parameters_title());
        foreach ($settings->rubrics() as $rubricid => $rubric) {
            if (in_array($rubricid, $hidden, true)) {
                continue;
            }
            // Colonne de chaque champ : l'eqTD est une formule qui les lit.
            $letters = [];
            $numeric = [];
            foreach (array_values($rubric['fields']) as $index => $field) {
                $letters[$field['id']] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 2);
                if ($field['type'] === 'number') {
                    $numeric[] = $field['id'];
                }
            }
            $sheet = $workbook->createSheet();
            $sheet->setTitle(self::sheet_title($rubric));
            $headers = array_merge([get_string('lineref', 'mod_ose')], array_map(static function (array $field): string {
                return format_string($field['label']);
            }, $rubric['fields']), self::calculated());
            $sheet->fromArray($headers, null, 'A1');
            $sheet->getStyle('1:1')->getFont()->setBold(true);
            $row = 2;
            $lines = $DB->get_recordset('ose_line', ['campaignid' => $agent->campaignid, 'agentid' => $agent->id,
                'rubric' => $rubricid], 'ref');
            foreach ($lines as $line) {
                $data = $settings->fields($rubricid, (array) json_decode((string) $line->data, true));
                $col = 1;
                $sheet->setCellValueExplicit([$col++, $row], $line->ref, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                foreach ($rubric['fields'] as $field) {
                    $value = $data[$field['id']];
                    $number = $field['type'] === 'number' ? \mod_ose\local\config\config_manager::scalar($value) : null;
                    if (is_int($number) || is_float($number)) {
                        // Un nombre, même enregistré avec une virgule : la formule d'eqTD le lit.
                        $sheet->setCellValue([$col++, $row], (float) $number);
                    } else {
                        // Tout le reste en texte : une date reste « AAAA-MM-JJ », un code reste un code.
                        $sheet->setCellValueExplicit([$col++, $row], $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    }
                }
                $formula = $formulas->line($rubricid, $data, $agent, $letters, $numeric, $row, $line->eqtd);
                if ($formula !== null) {
                    $sheet->setCellValueExplicit([$col++, $row], $formula, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA);
                } else {
                    $sheet->setCellValue([$col++, $row], $line->eqtd === null ? '' : round((float) $line->eqtd, 4));
                }
                $sheet->setCellValue([$col, $row], $statuses[$line->status] ?? $line->status);
                $row++;
            }
            $lines->close();
            foreach (range(1, count($headers)) as $col) {
                $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
            }
        }
        // Paramètres lus par les formules, en dernière feuille : changer un coefficient y
        // recalcule le classeur.
        $sheet = $workbook->createSheet();
        $sheet->setTitle(self::parameters_title());
        foreach ($formulas->parameter_rows() as $index => $cells) {
            foreach (array_values($cells) as $col => $value) {
                if (is_string($value)) {
                    $sheet->setCellValueExplicit(
                        [$col + 1, $index + 1],
                        $value,
                        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                    );
                } else if ($value !== null) {
                    $sheet->setCellValue([$col + 1, $index + 1], $value);
                }
            }
        }
        $sheet->getStyle('1:1')->getFont()->setBold(true);
        foreach (range(1, 3) as $col) {
            $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
        }
        $workbook->setActiveSheetIndex(0);
        return $workbook;
    }

    /**
     * Envoie le classeur au navigateur, au fil de son écriture.
     *
     * @param \PhpOffice\PhpSpreadsheet\Spreadsheet $workbook Classeur.
     * @param string $filename Nom du fichier.
     */
    public static function send(\PhpOffice\PhpSpreadsheet\Spreadsheet $workbook, string $filename): void {
        \core\session\manager::write_close();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . clean_filename($filename) . '"');
        header('Cache-Control: private, max-age=0, must-revalidate');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($workbook);
        $writer->save('php://output');
    }

    /**
     * Écrit le classeur dans un fichier.
     *
     * @param \PhpOffice\PhpSpreadsheet\Spreadsheet $workbook Classeur.
     * @param string $path Chemin.
     */
    public static function save(\PhpOffice\PhpSpreadsheet\Spreadsheet $workbook, string $path): void {
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($workbook))->save($path);
    }

    /**
     * Relit un classeur et en tire les écarts avec la déclaration en base.
     *
     * @param string $path Chemin du fichier.
     * @param string $filename Nom du fichier, pour les messages.
     * @param \stdClass $agent Agent.
     * @param string[] $hidden Rubriques non exportées.
     * @return array ['changes' => [{rubric, lineid, ref, version, values (champ => valeur), diffs (champ => [ancien, nouveau])}],
     *      'added' => [{rubric, values, sheetrow}], 'errors' => string[], 'ignored' => string[]].
     */
    public function parse(string $path, string $filename, \stdClass $agent, array $hidden = []): array {
        global $DB;

        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $workbook = $reader->load($path);
        } catch (\Throwable $error) {
            throw new \moodle_exception('error:importunreadable', 'mod_ose', '', s($filename));
        }
        $settings = $this->rules->settings;
        $bytitle = [];
        foreach ($settings->rubrics() as $rubricid => $rubric) {
            if (!in_array($rubricid, $hidden, true)) {
                $bytitle[\core_text::strtolower(self::sheet_title($rubric))] = $rubricid;
                $bytitle[\core_text::strtolower($rubricid)] = $rubricid;
            }
        }
        $result = ['changes' => [], 'added' => [], 'errors' => [], 'ignored' => []];
        $lines = [];
        foreach ($DB->get_records('ose_line', ['campaignid' => $agent->campaignid, 'agentid' => $agent->id]) as $line) {
            $lines[$line->ref] = $line;
        }
        foreach ($workbook->getAllSheets() as $sheet) {
            $title = $sheet->getTitle();
            $rows = $sheet->toArray('', true, false, false);
            $rows = array_values(array_filter($rows, static function (array $row): bool {
                return implode('', array_map('strval', $row)) !== '';
            }));
            if (!$rows) {
                continue;
            }
            $rubricid = $bytitle[\core_text::strtolower(trim($title))] ?? null;
            if ($rubricid === null && \core_text::strtolower(trim($title)) === \core_text::strtolower(self::parameters_title())) {
                // Feuille des paramètres des formules : rien à importer.
                continue;
            }
            if ($rubricid === null) {
                $result['errors'][] = get_string('xlsxunknownsheet', 'mod_ose', s($title));
                continue;
            }
            $rubric = $settings->rubric($rubricid);
            $columns = $this->columns(array_shift($rows), $rubric);
            if ($columns === null) {
                $result['errors'][] = get_string('xlsxbadheaders', 'mod_ose', s($title));
                continue;
            }
            foreach ($rows as $index => $row) {
                $this->read_row($result, $lines, $rubricid, $columns, $row, $title, $index + 2);
            }
        }
        return $result;
    }

    /**
     * Colonnes d'une feuille : position => champ, « _ref » pour l'identifiant, « _calc » pour
     * une colonne calculée.
     *
     * @param array $headers Intitulés.
     * @param array $rubric Rubrique.
     * @return array|null Nul si l'identifiant ou un champ manque.
     */
    private function columns(array $headers, array $rubric): ?array {
        $labels = [\core_text::strtolower(get_string('lineref', 'mod_ose')) => '_ref'];
        foreach ($rubric['fields'] as $field) {
            $labels[\core_text::strtolower(format_string($field['label']))] = $field['id'];
        }
        foreach (self::calculated() as $label) {
            $labels[\core_text::strtolower($label)] = '_calc';
        }
        $columns = [];
        foreach ($headers as $position => $header) {
            $key = \core_text::strtolower(trim((string) $header));
            if (isset($labels[$key])) {
                $columns[$position] = $labels[$key];
            }
        }
        $found = array_values($columns);
        if (
            !in_array('_ref', $found, true) || count(array_intersect(array_column($rubric['fields'], 'id'), $found))
                !== count($rubric['fields'])
        ) {
            return null;
        }
        return $columns;
    }

    /**
     * Lit une ligne d'une feuille.
     *
     * @param array $result Résultat en cours.
     * @param \stdClass[] $lines Lignes de l'agent, par identifiant.
     * @param string $rubricid Rubrique de la feuille.
     * @param array $columns Colonnes.
     * @param array $row Cellules.
     * @param string $title Feuille.
     * @param int $number Numéro de la ligne dans la feuille.
     */
    private function read_row(
        array &$result,
        array $lines,
        string $rubricid,
        array $columns,
        array $row,
        string $title,
        int $number
    ): void {
        $settings = $this->rules->settings;
        $values = [];
        $ref = '';
        foreach ($columns as $position => $fieldid) {
            $cell = $row[$position] ?? '';
            $value = is_float($cell) ? rtrim(rtrim(sprintf('%.4F', $cell), '0'), '.') : trim((string) $cell);
            if ($fieldid === '_ref') {
                $ref = $value;
            } else if ($fieldid !== '_calc') {
                $values[$fieldid] = $value;
            }
        }
        $where = (object) ['sheet' => s($title), 'row' => $number];
        if ($ref === '') {
            $result['added'][] = ['rubric' => $rubricid, 'values' => $values, 'sheetrow' => $where];
            return;
        }
        $line = $lines[$ref] ?? null;
        if (!$line || $line->rubric !== $rubricid) {
            $result['errors'][] = get_string('xlsxunknownref', 'mod_ose', (object) ['ref' => s($ref)] + (array) $where);
            return;
        }
        $current = $settings->fields($rubricid, (array) json_decode((string) $line->data, true));
        $diffs = [];
        foreach ($values as $fieldid => $value) {
            $field = $settings->field($rubricid, $fieldid);
            // Une valeur enregistrée sous une autre écriture (« 2,1 » pour 2.1) n'est pas un écart.
            if ($this->rules->normalise($field, $value)[0] !== $this->rules->normalise($field, (string) $current[$fieldid])[0]) {
                $diffs[$fieldid] = [$current[$fieldid], $value];
            }
        }
        if ($diffs) {
            $result['changes'][] = ['rubric' => $rubricid, 'lineid' => (int) $line->id, 'ref' => $line->ref,
                'version' => (int) $line->version, 'values' => array_map(static function (array $diff): string {
                    return $diff[1];
                }, $diffs), 'diffs' => $diffs];
        }
    }
}
