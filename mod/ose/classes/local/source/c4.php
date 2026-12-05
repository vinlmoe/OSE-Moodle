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
 * Rôles de thèse (connecteur « these », mod_these) : une ligne par rôle tenu dans une thèse soutenue.
 *
 * La ligne est attribuée à l'agent dont le compte est celui de l'enseignant ; un enseignant sans
 * fiche d'agent est signalé, et son nom est proposé au rapprochement.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class c4 extends source_type {
    /** Code du type. */
    const CODE = 'C4';

    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'supervisiontype' => [],
            'student' => ['required' => true],
            'title' => [],
            'date' => ['type' => self::DATE],
            'agentid' => ['type' => self::NUMBER],
            'agentname' => ['required' => true],
            'role' => [],
            'dossierid' => ['type' => self::NUMBER],
        ];
    }

    /**
     * Alimenté par un connecteur.
     *
     * @return bool
     */
    public function from_connector(): bool {
        return true;
    }

    /**
     * Pas de dépôt de fichier.
     *
     * @return bool
     */
    public function accepts_file(): bool {
        return false;
    }

    /**
     * L'agent est connu par son compte ; sinon, la ligne est signalée.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        if ((int) $data['agentid']) {
            $item = $this->item($data, $data['agentname']);
            $item['agentid'] = (int) $data['agentid'];
            return [$item];
        }
        return [$this->item($data, $data['agentname'], [get_string('sourceanomaly:noagentrecord', 'mod_ose')])];
    }

    /**
     * Champs techniques.
     *
     * @return string[]
     */
    public function technical_fields(): array {
        return ['agentid', 'role', 'dossierid'];
    }
}
