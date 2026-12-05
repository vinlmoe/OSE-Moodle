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

namespace mod_ose\pdf;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * Base des PDF du module : logo et mentions de l'établissement réglés dans l'administration du
 * module, titre, pied de page numéroté, filigrane, et relevé des chiffres imprimés (pour vérifier
 * que le PDF dit la même chose que la page).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base_pdf extends \pdf {
    /** Zone de fichiers du logo (contexte système). */
    const LOGO_AREA = 'pdflogo';

    /** @var string Titre imprimé en tête de chaque page. */
    protected $doctitle = '';

    /** @var string Filigrane, vide pour aucun. */
    protected $watermark = '';

    /** @var string[] Chiffres imprimés : clé => texte. */
    public $figures = [];

    /** @var bool Vrai une fois le contenu écrit. */
    private $built = false;

    /**
     * Constructeur.
     *
     * @param string $title Titre.
     * @param string $orientation P ou L.
     */
    public function __construct(string $title, string $orientation = 'P') {
        parent::__construct($orientation, 'mm', 'A4', true, 'UTF-8');
        $this->doctitle = $title;
        $this->SetTitle($title);
        $this->SetCreator('Moodle mod_ose');
        $this->SetMargins(15, 32, 15);
        $this->SetHeaderMargin(8);
        $this->SetFooterMargin(12);
        $this->SetAutoPageBreak(true, 22);
        $this->setPrintHeader(true);
        $this->setPrintFooter(true);
        $this->SetFont('helvetica', '', 9);
    }

    /**
     * Écrit le contenu du document.
     */
    abstract protected function build(): void;

    /**
     * En-tête : logo de l'établissement et titre.
     */
    public function Header() { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.LowercaseMethod
        $x = 15;
        $logo = self::logo_path();
        if ($logo !== null) {
            $this->Image($logo, 15, 8, 0, 16, '', '', '', true, 300, '', false, false, 0, 'LT');
            $x = 55;
        }
        $this->SetXY($x, 10);
        $this->SetFont('helvetica', 'B', 12);
        $this->MultiCell(195 - $x, 0, $this->doctitle, 0, 'L');
        $this->SetFont('helvetica', '', 9);
        if ($this->watermark !== '') {
            $this->print_watermark();
        }
    }

    /**
     * Pied de page : mentions de l'établissement et numéro de page.
     */
    public function Footer() { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.LowercaseMethod
        $this->SetY(-18);
        $this->SetFont('helvetica', '', 7);
        $mentions = trim((string) get_config('mod_ose', 'pdfmentions'));
        if ($mentions !== '') {
            $this->MultiCell(150, 0, $mentions, 0, 'L', false, 0);
        }
        $this->SetXY(165, -18);
        $this->Cell(30, 0, get_string('pdfpage', 'mod_ose', (object) ['page' => $this->getAliasNumPage(),
            'pages' => $this->getAliasNbPages()]), 0, 0, 'R');
    }

    /**
     * Filigrane en travers de la page.
     */
    protected function print_watermark(): void {
        $this->StartTransform();
        $this->SetFont('helvetica', 'B', 40);
        $this->SetTextColor(225, 225, 225);
        // Centré sur la page, en portrait comme en paysage.
        $width = $this->getPageWidth();
        $height = $this->getPageHeight();
        $this->Rotate(35, $width / 2, $height / 2);
        $this->Text($width / 2 - $this->GetStringWidth($this->watermark) / 2, $height / 2, $this->watermark);
        $this->StopTransform();
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('helvetica', '', 9);
    }

    /**
     * Chemin d'un fichier temporaire du logo réglé dans l'administration, s'il y en a un.
     *
     * @return string|null
     */
    public static function logo_path(): ?string {
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'mod_ose',
            self::LOGO_AREA,
            0,
            'itemid, filepath, filename',
            false
        );
        $file = reset($files);
        if (!$file || strpos((string) $file->get_mimetype(), 'image/') !== 0) {
            return null;
        }
        return $file->copy_content_to_temp('mod_ose', 'logo_');
    }

    /**
     * Titre de section.
     *
     * @param string $text Titre.
     * @param int $level Niveau (1 ou 2).
     */
    protected function heading(string $text, int $level = 1): void {
        $this->Ln(2);
        $this->SetFont('helvetica', 'B', $level === 1 ? 11 : 10);
        $this->MultiCell(0, 0, $text, 0, 'L');
        $this->SetFont('helvetica', '', 9);
        $this->Ln(1);
    }

    /**
     * Tableau simple.
     *
     * @param array $head En-têtes.
     * @param array $rows Lignes (textes).
     * @param array $align Alignement par colonne (L, R, C).
     * @param array $widths Largeur de chaque colonne, en pourcentage ; vide : répartition automatique.
     * @param int $padding Marge intérieure des cellules.
     */
    protected function table(array $head, array $rows, array $align = [], array $widths = [], int $padding = 2): void {
        $width = static function (int $index) use ($widths): string {
            return isset($widths[$index]) ? ' width="' . $widths[$index] . '%"' : '';
        };
        $html = '<table border="0.3" cellpadding="' . $padding . '"><thead>'
            . '<tr style="background-color:#eeeeee;font-weight:bold;">';
        foreach (array_values($head) as $index => $cell) {
            $html .= '<th' . $width($index) . '>' . s($cell) . '</th>';
        }
        $html .= '</tr></thead>';
        foreach ($rows as $row) {
            $html .= '<tr nobr="true">';
            foreach (array_values($row) as $index => $cell) {
                $html .= '<td align="' . ($align[$index] ?? 'L') . '"' . $width($index) . '>' . s((string) $cell) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</table>';
        $this->writeHTML($html, true, false, false, false, '');
    }

    /**
     * Consigne un chiffre imprimé.
     *
     * @param string $key Clé.
     * @param string $value Texte imprimé.
     * @return string Le texte.
     */
    protected function figure(string $key, string $value): string {
        $this->figures[$key] = $value;
        return $value;
    }

    /**
     * Document, écrit une seule fois.
     */
    public function ensure_built(): void {
        if (!$this->built) {
            $this->built = true;
            $this->AddPage();
            $this->build();
        }
    }

    /**
     * Contenu du PDF.
     *
     * @return string
     */
    public function render_string(): string {
        $this->ensure_built();
        return $this->Output('', 'S');
    }

    /**
     * Envoie le PDF au navigateur.
     *
     * @param string $filename Nom du fichier.
     */
    public function send(string $filename): void {
        $this->ensure_built();
        $this->Output($filename, 'D');
    }
}
