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

use mod_ose\local\activity\training;

/**
 * Attestations de formation : déposées par le déposant désigné pour les types de formation
 * dont la preuve est « versée par un déposant ». Chaque ligne devient une formation suivie,
 * préremplie et réputée prouvée ; les attestations sont les pièces jointes du lot.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class s13 extends source_type {
    /** Liste virtuelle : les libellés des types de formation du paramétrage. */
    const TRAININGS = 'types_formation';

    /**
     * Champs du type.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'agent' => ['type' => self::NAMES, 'required' => true],
            'training' => ['type' => self::CHOICE, 'list' => self::TRAININGS, 'required' => true],
            'title' => [],
            'date' => ['type' => self::DATE, 'required' => true],
            'hours' => ['type' => self::NUMBER],
        ];
    }

    /**
     * Les types de formation tiennent lieu de liste ; sans type paramétré, toute valeur est admise.
     *
     * @param string $id Identifiant de la liste.
     * @return string[]|null
     */
    public function list_values(string $id): ?array {
        if ($id === self::TRAININGS && !\mod_ose\local\config\config_manager::get_item($this->config, 'lists', $id)) {
            $labels = training::labels($this->config);
            return $labels ?: null;
        }
        return parent::list_values($id);
    }
}
