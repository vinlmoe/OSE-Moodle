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
 * Planning clinique d'un service. Toutes les feuilles du classeur sont lues ; un décompte annuel
 * sans dates est admis, ses lignes portent alors une date technique.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s2 extends source_type {
    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'agent' => ['type' => self::NAMES, 'required' => true],
            'date' => ['type' => self::DATE],
            'dateend' => ['type' => self::DATE],
            'activity' => [],
            'hours' => ['required' => true],
            'hourtype' => [],
            'service' => [],
        ];
    }

    /**
     * Toutes les feuilles sont lues : un service tient souvent une feuille par période.
     *
     * @return bool
     */
    public function all_sheets(): bool {
        return true;
    }

    /**
     * Le décompte annuel ne porte pas de dates.
     *
     * @return bool
     */
    public function date_optional(): bool {
        return true;
    }

    /**
     * Le type d'heure par défaut vient du paramétrage.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        if ($data['hourtype'] === '') {
            $data['hourtype'] = $this->variable('s2_type_defaut');
        }
        return array_map(function (array $line) use ($data): array {
            return $this->item($line['data'], $data['agent'], $line['messages'], true);
        }, hours_splitter::split($this, $data));
    }
}
