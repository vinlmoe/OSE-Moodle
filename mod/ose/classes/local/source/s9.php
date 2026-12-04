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
 * Offre de formation : les modules et leurs responsables, pour la coordination.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s9 extends source_type {
    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'module' => ['required' => true],
            'year' => [],
            'semester' => [],
            'studenthours' => ['type' => self::NUMBER, 'required' => true],
            'responsible' => ['type' => self::NAMES, 'required' => true],
        ];
    }

    /**
     * Une ligne par responsable.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        return [$this->item($data, $data['responsible'])];
    }
}
