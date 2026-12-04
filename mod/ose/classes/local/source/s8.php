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
 * Réunions de département ou de groupe de travail : liste des présents, liste des convoqués, ou
 * cumul d'heures par agent et par période.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s8 extends source_type {
    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'meeting' => ['required' => true],
            'date' => ['type' => self::DATE],
            'place' => ['type' => self::CHOICE, 'list' => 'lieux_reunion'],
            'duration' => ['type' => self::NUMBER],
            'present' => ['type' => self::NAMES],
            'invited' => ['type' => self::NAMES],
            'agent' => ['type' => self::NAMES],
            'period' => [],
        ];
    }

    /**
     * Le cumul par période ne porte pas de dates.
     *
     * @return bool
     */
    public function date_optional(): bool {
        return true;
    }

    /**
     * Une ligne par liste de personnes renseignée ; la valeur de présence vient du paramétrage.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        $common = ['meeting' => $data['meeting'], 'date' => $data['date'], 'place' => $data['place'],
            'duration' => $data['duration'], 'period' => $data['period']];
        $present = $this->variable('presence_presents');
        $items = [];
        // Une réunion datée exige sa date ; seul le cumul d'heures par agent s'en passe.
        $nodate = [get_string('sourceanomaly:required', 'mod_ose', $this->label('date'))];
        foreach (['present' => $present, 'invited' => $this->variable('presence_convoques')] as $field => $presence) {
            if ($data[$field] !== '') {
                $messages = $data['date'] === '' ? $nodate : [];
                $items[] = $this->item($common + ['presence' => $presence], $data[$field], $messages);
            }
        }
        if ($data['agent'] !== '') {
            $messages = $data['duration'] === '' ? [get_string('sourceanomaly:required', 'mod_ose', $this->label('duration'))] : [];
            $items[] = $this->item($common + ['presence' => $present], $data['agent'], $messages, true);
        }
        if (!$items) {
            $items[] = $this->item($common, null, [get_string('sourceanomaly:nopeople', 'mod_ose')]);
        }
        return $items;
    }
}
