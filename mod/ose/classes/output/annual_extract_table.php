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

/**
 * Tableau libre de l'extrait annuel (gabarit partiel mod_ose/annual_extract_table) :
 * formations suivies, expertises.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annual_extract_table implements renderable, templatable {
    /** @var array head (libellés), rows (lignes de textes). */
    private $table;

    /**
     * Tableau.
     *
     * @param array $table head, rows.
     */
    public function __construct(array $table) {
        $this->table = $table;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base|null $output Moteur de rendu.
     * @return array head, rows (cells), empty.
     */
    public function export_for_template(?renderer_base $output = null): array {
        $rows = [];
        foreach ($this->table['rows'] as $row) {
            $rows[] = ['cells' => array_map(static function ($cell): array {
                return ['value' => (string) $cell];
            }, array_values($row))];
        }
        return ['head' => array_map(static function ($label): array {
            return ['label' => (string) $label];
        }, array_values($this->table['head'])), 'rows' => $rows, 'empty' => !$rows];
    }
}
