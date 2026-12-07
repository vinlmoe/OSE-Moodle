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
use mod_ose\local\source\grid;
use mod_ose\local\source\source_type;

/**
 * Grille de saisie d'une source en ligne (gabarit mod_ose/deposit_grid). Le contexte est
 * préparé par \mod_ose\local\source\grid::context(), qui connaît les champs du type de source.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deposit_grid implements renderable, templatable {
    /** @var array Arguments de grid::context(). */
    private $args;

    /**
     * Grille.
     *
     * @param source_type $type Type de source.
     * @param array $rows Lignes.
     * @param int $start Première ligne de la page.
     * @param int $count Nombre de lignes.
     * @param int $blank Lignes vides proposées.
     * @param array $messages Numéro de ligne => remarques.
     * @param string[] $names Noms des agents de la campagne.
     * @param array $fixed Champ => valeur remplie d'office.
     * @param array $allowed Champ => seules valeurs proposées.
     */
    public function __construct(
        source_type $type,
        array $rows,
        int $start,
        int $count,
        int $blank,
        array $messages,
        array $names,
        array $fixed = [],
        array $allowed = []
    ) {
        $this->args = [$type, $rows, $start, $count, $blank, $messages, $names, $fixed, $allowed];
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return grid::context(...$this->args);
    }
}
