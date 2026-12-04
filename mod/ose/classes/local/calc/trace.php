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

namespace mod_ose\local\calc;

/**
 * Détail d'un calcul : la formule, les valeurs qu'elle a lues, les tables consultées, le
 * résultat ou la raison pour laquelle il n'y en a pas.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class trace {
    /** @var string Formule calculée. */
    public $formula = '';

    /** @var mixed Résultat, nul s'il est vide ou non calculable. */
    public $value = null;

    /** @var formula_exception|null Raison pour laquelle la formule n'est pas calculable. */
    public $error = null;

    /** @var array Identifiant => valeur lue. */
    public $substitutions = [];

    /** @var array Tables consultées : [['table' => string, 'keys' => array, 'found' => bool, 'value' => mixed]]. */
    public $lookups = [];

    /** @var string[] Identifiants lus alors qu'ils étaient vides. */
    public $missing = [];
}
