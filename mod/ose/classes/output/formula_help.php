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
 * Aide à la saisie d'une formule (gabarit mod_ose/formula_help) : ce qu'elle peut lire,
 * par groupe (variables, tables, champs, attributs de l'agent, indicateurs, fonctions).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_help implements renderable, templatable {
    /** @var array Groupe => identifiants, rendus par item_codec::available(). */
    private $available;

    /**
     * Aide.
     *
     * @param array $available Groupe => identifiants.
     */
    public function __construct(array $available) {
        $this->available = $available;
    }

    /**
     * Données du gabarit ; un groupe vide n'est pas affiché.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $groups = [];
        foreach ($this->available as $key => $names) {
            if ($names) {
                $groups[] = ['title' => get_string('formulahelp_' . $key, 'mod_ose'), 'names' => implode(', ', $names)];
            }
        }
        return ['groups' => $groups];
    }
}
