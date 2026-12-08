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

namespace mod_ose\local\output;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Classeur xlsx écrit en flux, feuille après feuille et ligne après ligne : la mémoire ne
 * dépend pas du nombre de lignes.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xlsx_stream {
    /** @var Writer Écrivain OpenSpout. */
    private $writer;

    /** @var bool Vrai tant que la première feuille n'a pas été nommée. */
    private $first = true;

    /** @var int Lignes écrites, en-têtes compris. */
    public $rows = 0;

    /** @var string Chemin du fichier. */
    private $path;

    /** @var bool Une formule a été écrite. */
    private $formulas = false;

    /**
     * Ouvre le classeur.
     *
     * @param string $path Chemin du fichier.
     */
    public function __construct(string $path) {
        $this->path = $path;
        $this->writer = new Writer();
        $this->writer->openToFile($path);
    }

    /**
     * Commence une feuille.
     *
     * @param string $name Nom (31 caractères au plus).
     * @param array $header En-têtes.
     */
    public function sheet(string $name, array $header): void {
        $sheet = $this->first ? $this->writer->getCurrentSheet() : $this->writer->addNewSheetAndMakeItCurrent();
        $this->first = false;
        $sheet->setName(\core_text::substr(str_replace(['/', '\\', '?', '*', ':', '[', ']'], ' ', $name), 0, 31));
        $this->row($header);
    }

    /**
     * Écrit une ligne. Les décimaux deviennent des nombres.
     *
     * Un texte est toujours écrit comme une cellule de texte : OpenSpout ferait une formule de
     * toute chaîne commençant par « = », et un commentaire libre de l'agent s'exécuterait à
     * l'ouverture du classeur. Une formule n'est écrite que demandée comme telle :
     * ['formula' => '=…'], produite par le module (excel_formula).
     *
     * @param array $values Valeurs.
     */
    public function row(array $values): void {
        $cells = [];
        foreach ($values as $value) {
            if ($value instanceof \mod_ose\local\calc\decimal) {
                $value = round($value->to_float(), 4);
            } else if (is_bool($value)) {
                $value = $value ? 1 : 0;
            }
            if (is_array($value) && isset($value['formula'])) {
                // OpenSpout recopie la formule telle quelle dans le XML de la feuille : elle y est
                // donc échappée ici (« < » d'une comparaison, « & » d'un texte).
                $cells[] = new FormulaCell('=' . htmlspecialchars(substr((string) $value['formula'], 1), ENT_XML1), null, null);
                $this->formulas = true;
                continue;
            }
            if ($value === null || is_int($value) || is_float($value)) {
                $cells[] = Cell::fromValue($value);
            } else {
                $cells[] = new StringCell((string) $value, null);
            }
        }
        $this->writer->addRow(new Row($cells));
        $this->rows++;
    }

    /**
     * Ferme le classeur.
     */
    public function close(): void {
        $this->writer->close();
        if ($this->formulas) {
            self::calculate_on_load($this->path);
        }
    }

    /**
     * Demande au tableur de calculer les formules à l'ouverture : OpenSpout n'écrit pas leur
     * résultat, et un tableur qui se fierait aux valeurs enregistrées afficherait des cellules
     * vides.
     *
     * @param string $path Classeur.
     */
    private static function calculate_on_load(string $path): void {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return;
        }
        $workbook = $zip->getFromName('xl/workbook.xml');
        if ($workbook !== false && strpos($workbook, '<calcPr') === false) {
            $workbook = str_replace('</workbook>', '<calcPr fullCalcOnLoad="1"/></workbook>', $workbook);
            $zip->addFromString('xl/workbook.xml', $workbook);
        }
        $zip->close();
    }
}
