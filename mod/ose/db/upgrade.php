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

/**
 * Mises à niveau de mod_ose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Met le schéma et les données à niveau depuis une version antérieure.
 *
 * @param int $oldversion Version installée.
 * @return bool
 */
function xmldb_ose_upgrade($oldversion) {
    // Première version publiée : aucune étape. Chaque évolution du schéma ajoutera ici son étape,
    // terminée par upgrade_mod_savepoint(true, <version>, 'ose').
    return true;
}
