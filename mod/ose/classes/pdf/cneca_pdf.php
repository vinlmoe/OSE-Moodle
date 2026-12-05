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

use mod_ose\local\output\cneca;
use mod_ose\local\output\vocabulary;

/**
 * Tableau CNECA « conforme » : logo, titre, nom et département, date d'édition, mention de
 * conformité, filigrane, zéros imprimés « – », une décimale, code de vérification.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cneca_pdf extends base_pdf {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \stdClass Agent. */
    private $agent;

    /** @var array Tableau (cneca::table()). */
    private $cnecatable;

    /** @var \stdClass|null Édition (code de vérification). */
    private $edition;

    /**
     * Constructeur.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param array $table Tableau.
     * @param \stdClass|null $edition Édition ; nul pour un aperçu sans code.
     */
    public function __construct(\stdClass $campaign, \stdClass $agent, array $table, ?\stdClass $edition = null) {
        parent::__construct(get_string('cnecapdftitle', 'mod_ose', format_string($campaign->label)), 'L');
        $this->campaign = $campaign;
        $this->agent = $agent;
        $this->cnecatable = $table;
        $this->edition = $edition;
        $this->watermark = $edition ? get_string('cnecawatermark', 'mod_ose') : get_string('cnecapreview', 'mod_ose');
    }

    /**
     * Contenu.
     */
    protected function build(): void {
        global $DB;

        $dept = $this->agent->deptid ? (string) $DB->get_field('ose_dept', 'name', ['id' => $this->agent->deptid]) : '';
        $this->SetFont('helvetica', 'B', 10);
        $this->MultiCell(
            0,
            0,
            trim($this->agent->lastname . ' ' . $this->agent->firstname) . ($dept !== '' ? ' — ' . $dept : ''),
            0,
            'L'
        );
        $this->SetFont('helvetica', '', 9);
        $time = $this->edition ? (int) $this->edition->timecreated : time();
        $this->MultiCell(
            0,
            0,
            get_string('cnecaissuedon', 'mod_ose', userdate($time, get_string('strftimedate', 'langconfig'))),
            0,
            'L'
        );
        if ($this->edition) {
            [$x, $y] = [$this->GetX(), $this->GetY()];
            $this->write2DBarcode(cneca::check_url($this->edition)->out(false), 'QRCODE,M', 262, 6, 22, 22);
            $this->SetXY($x, $y);
        }
        $this->Ln(2);
        $head = array_merge([get_string('cnecaactivity', 'mod_ose')], array_values($this->cnecatable['columns']));
        $rows = [];
        foreach ($this->cnecatable['rows'] as $row => [$label, $axis]) {
            if ($row === vocabulary::CNECA_UNCLASSIFIED && $this->cnecatable['cells'][$row][vocabulary::CNECA_TOTAL]->is_zero()) {
                continue;
            }
            $cells = [$axis === vocabulary::AXIS_SUBTOTAL ? \core_text::strtoupper($label) : $label];
            foreach (array_keys($this->cnecatable['columns']) as $column) {
                $cells[] = $this->figure($row . '|' . $column, cneca::format($this->cnecatable['cells'][$row][$column]));
            }
            $rows[] = $cells;
        }
        // Tableau sur une seule page : libellés sur une ligne, chiffres en colonnes égales.
        $count = count($this->cnecatable['columns']);
        $align = array_merge(['L'], array_fill(0, $count, 'R'));
        $widths = array_merge([40], array_fill(0, $count, 60 / max(1, $count)));
        $this->SetFont('helvetica', '', 8);
        $this->table($head, $rows, $align, $widths, 1);
        $this->Ln(2);
        $this->SetFont('helvetica', 'I', 9);
        $this->MultiCell(0, 0, get_string('cnecaconform', 'mod_ose', format_string($this->campaign->label)), 0, 'L');
        $this->SetFont('helvetica', '', 8);
        if ($this->edition) {
            $url = cneca::check_url($this->edition)->out(false);
            $this->MultiCell(0, 0, get_string('cnecacheckcode', 'mod_ose', (object) ['code' => $this->edition->token,
                'url' => $url]), 0, 'L');
        }
    }
}
