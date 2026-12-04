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
 * Thèses et soutenances : une ligne d'encadrement par rôle tenu dans le jury.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s4 extends source_type {
    /** Préfixe des variables du paramétrage qui donnent le type d'encadrement de chaque rôle du jury. */
    const ROLE_VARIABLE = 'these_role_';

    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'student' => ['required' => true],
            'title' => [],
            'date' => ['type' => self::DATE, 'required' => true],
            'director' => ['type' => self::NAMES],
            'president' => ['type' => self::NAMES],
            'members' => ['type' => self::NAMES],
        ];
    }

    /**
     * Une ligne par rôle renseigné.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        $common = ['student' => $data['student'], 'title' => $data['title'], 'date' => $data['date']];
        $items = [];
        foreach (['director', 'president', 'members'] as $role) {
            if ($data[$role] !== '') {
                $line = $common + ['role' => $role, 'supervisiontype' => $this->variable(self::ROLE_VARIABLE . $role)];
                $items[] = $this->item($line, $data[$role]);
            }
        }
        if (!$items) {
            $items[] = $this->item($common, null, [get_string('sourceanomaly:nojury', 'mod_ose')]);
        }
        return $items;
    }
}
