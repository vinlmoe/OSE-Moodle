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

namespace mod_ose\output;

use renderable;
use renderer_base;
use templatable;
use mod_ose\local\output\cneca;
use mod_ose\local\output\vocabulary;

/**
 * Tableau CNECA (gabarit mod_ose/cneca_table) : en-têtes, lignes, sous-totaux en gras,
 * valeurs à une décimale et « – » pour zéro ; la ligne « Non classé » est masquée si elle est
 * nulle.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cneca_table implements renderable, templatable {
    /** @var array Tableau rendu par \\mod_ose\\local\\output\\cneca::table(). */
    private $table;

    /** @var string Légende. */
    private $caption;

    /**
     * Tableau.
     *
     * @param array $table Tableau.
     * @param string $caption Légende.
     */
    public function __construct(array $table, string $caption = '') {
        $this->table = $table;
        $this->caption = $caption;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base|null $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(?renderer_base $output = null): array {
        $columns = [];
        foreach ($this->table['columns'] as $label) {
            $columns[] = ['label' => $label];
        }
        $rows = [];
        foreach ($this->table['rows'] as $row => [$label, $axis]) {
            if ($row === vocabulary::CNECA_UNCLASSIFIED && $this->table['cells'][$row][vocabulary::CNECA_TOTAL]->is_zero()) {
                continue;
            }
            $cells = [];
            foreach (array_keys($this->table['columns']) as $column) {
                $cells[] = ['value' => cneca::format($this->table['cells'][$row][$column]), 'key' => $row . '|' . $column];
            }
            $rows[] = ['label' => $label, 'subtotal' => $axis === vocabulary::AXIS_SUBTOTAL, 'cells' => $cells];
        }
        return ['caption' => $this->caption, 'activity' => get_string('cnecaactivity', 'mod_ose'), 'columns' => $columns,
            'rows' => $rows];
    }
}
