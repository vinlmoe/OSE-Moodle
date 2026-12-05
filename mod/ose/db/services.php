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
 * Fonctions externes du module.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_ose_save_line' => [
        'classname' => \mod_ose\external\save_line::class,
        'description' => 'Enregistre une ligne de sa déclaration depuis la grille.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/ose:declare',
    ],
    'mod_ose_get_referents' => [
        'classname' => \mod_ose\external\get_referents::class,
        'description' => 'Enseignants référents de stage du dernier instantané (mod/ose:viewall, ou l\'enseignant lui-même).',
        'type' => 'read',
        'ajax' => true,
    ],
    'mod_ose_get_thesis_roles' => [
        'classname' => \mod_ose\external\get_thesis_roles::class,
        'description' => 'Rôles de thèse du dernier instantané (mod/ose:viewall, ou l\'enseignant lui-même).',
        'type' => 'read',
        'ajax' => true,
    ],
];
