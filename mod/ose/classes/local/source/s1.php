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
 * Cours hors emploi du temps. Une ligne qui mêle plusieurs types d'heure est scindée : chaque type garde son coefficient.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s1 extends source_type {
    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'agent' => ['type' => self::NAMES, 'required' => true],
            'cursus' => ['suggest' => 'cursus'],
            'module' => [],
            'title' => [],
            'date' => ['type' => self::DATE, 'required' => true],
            'dateend' => ['type' => self::DATE],
            // Texte, et non nombre : la cellule porte plusieurs volumes quand la ligne mêle plusieurs types.
            'hours' => ['required' => true],
            'hourtype' => ['required' => true],
            'context' => ['type' => self::CHOICE, 'list' => 'contextes'],
            'travelhours' => ['type' => self::NUMBER],
            'comment' => [],
        ];
    }

    /**
     * Une ligne par type d'heure.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        return array_map(function (array $line) use ($data): array {
            return $this->item($line['data'], $data['agent'], $line['messages']);
        }, hours_splitter::split($this, $data));
    }
}
