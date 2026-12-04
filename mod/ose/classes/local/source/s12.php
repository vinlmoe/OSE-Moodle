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
 * Membres d'un groupe de travail sans réunion datée : la durée reste vide et la présence est à confirmer par l'agent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s12 extends source_type {
    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'agent' => ['type' => self::NAMES, 'required' => true],
            'group' => ['required' => true],
        ];
    }

    /**
     * Un groupe sans réunion datée n'a pas de date.
     *
     * @return bool
     */
    public function date_optional(): bool {
        return true;
    }

    /**
     * La ligne ne porte ni date ni durée ; la valeur de présence vient du paramétrage.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        $line = $data + ['duration' => '', 'presence' => $this->variable('presence_convoques')];
        return [$this->item($line, $data['agent'], [], true)];
    }
}
