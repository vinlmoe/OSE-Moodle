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
 * Conseils du module (connecteur interne « conseils ») : une ligne par membre d'un conseil, avec
 * son statut en réunion et son mandat. Comme la composition déposée (S7), elle est croisée avec
 * le calendrier des instances (S6) pour préremplir une réunion par séance.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class c6 extends source_type {
    /** Code du type. */
    const CODE = 'C6';

    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'instance' => ['required' => true],
            'meetingstatus' => ['type' => self::CHOICE, 'list' => 'statuts_reunion'],
            'mandatestart' => [],
            'mandateend' => [],
            'agentid' => ['type' => self::NUMBER, 'required' => true],
            'agentname' => [],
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
     * L'agent est connu.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        $item = $this->item($data, $data['agentname']);
        $item['agentid'] = (int) $data['agentid'];
        return [$item];
    }

    /**
     * Champs techniques.
     *
     * @return string[]
     */
    public function technical_fields(): array {
        return ['agentid'];
    }
}
