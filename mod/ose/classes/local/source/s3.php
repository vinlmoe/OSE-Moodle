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
 * Formation continue. Les heures sont déposées dans une colonne par type d'heure : chaque colonne remplie donne une ligne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s3 extends source_type {
    /** Liste du paramétrage qui donne les colonnes d'heures. */
    const HOURTYPES = 'types_heure_fc';

    /**
     * Champs du type : les colonnes d'heures suivent la liste du paramétrage.
     *
     * @return array
     */
    protected function definition(): array {
        $fields = [
            'agent' => ['type' => self::NAMES, 'required' => true],
            'training' => [],
            'title' => [],
            'date' => ['type' => self::DATE, 'required' => true],
            'dateend' => ['type' => self::DATE],
        ];
        foreach ($this->list_values(self::HOURTYPES) ?? [] as $index => $value) {
            $fields['hours' . $index] = ['type' => self::NUMBER, 'label' => get_string('sourcefield:hoursof', 'mod_ose', $value),
                'aliases' => [$value]];
        }
        return $fields + [
            'funder' => ['type' => self::CHOICE, 'list' => 'financeurs'],
            'paidelsewhere' => ['type' => self::BOOL],
        ];
    }

    /**
     * Une ligne par colonne d'heures remplie.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        $items = [];
        $common = [];
        foreach ($data as $field => $value) {
            if (!preg_match('/^hours\d+$/', $field)) {
                $common[$field] = $value;
            }
        }
        foreach ($this->list_values(self::HOURTYPES) ?? [] as $index => $value) {
            if (($data['hours' . $index] ?? '') !== '') {
                $items[] = $this->item($common + ['hours' => $data['hours' . $index], 'hourtype' => $value], $data['agent']);
            }
        }
        if (!$items) {
            $items[] = $this->item($common, $data['agent'], [get_string('sourceanomaly:nohours', 'mod_ose')]);
        }
        return $items;
    }
}
