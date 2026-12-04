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

namespace mod_ose\local\source;

/**
 * Encadrements : enseignants référents, tutorats, stages, apprentis, résidents, validations des acquis, jurys.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s5 extends source_type {
    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'agent' => ['type' => self::NAMES, 'required' => true],
            'supervisiontype' => ['type' => self::CHOICE, 'required' => true, 'list' => 'types_encadrement'],
            'student' => [],
            'title' => [],
            'date' => ['type' => self::DATE],
            'count' => ['type' => self::NUMBER],
        ];
    }
}
