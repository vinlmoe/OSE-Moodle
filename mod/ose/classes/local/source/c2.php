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
 * Type C2 : publications tirées de l'archive ouverte. Le connecteur a déjà attribué chaque
 * publication à un agent ; celles qui ne viennent que de la requête par auteur sont proposées
 * « à vérifier » et ne sont jamais retenues d'office.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class c2 extends source_type {
    /** @var string Code du type. */
    const CODE = 'C2';

    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'halid' => ['required' => true],
            'doi' => [],
            'title' => [],
            'authors' => [],
            'journal' => [],
            'year' => ['type' => self::NUMBER],
            'doctype' => [],
            'agentid' => ['type' => self::NUMBER, 'required' => true],
            'agentname' => [],
            'tocheck' => ['type' => self::BOOL],
        ];
    }

    /**
     * Le type est alimenté par un connecteur.
     *
     * @return bool
     */
    public function from_connector(): bool {
        return true;
    }

    /**
     * Les publications ne viennent que du connecteur : il n'y a pas de fichier à déposer.
     *
     * @return bool
     */
    public function accepts_file(): bool {
        return false;
    }

    /**
     * Une ligne par publication et par agent, déjà attribuée.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        $item = $this->item($data, $data['agentname']);
        $item['agentid'] = (int) $data['agentid'];
        if ($data['tocheck'] === '1') {
            $item['status'] = analyser::STATUS_TOCHECK;
        }
        return [$item];
    }

    /**
     * Champs techniques ajoutés par l'analyse.
     *
     * @return string[]
     */
    public function technical_fields(): array {
        return ['agentid', 'tocheck'];
    }
}
