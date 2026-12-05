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

namespace mod_ose\local\calc;

/**
 * Attributs qu'une ligne présente aux agrégats en plus de ses champs.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_attributes {
    /** Rubrique de la ligne. */
    const RUBRIC = 'rubrique';

    /** eqTD de la ligne après les plafonds de l'agent. */
    const EQTD = 'eqtd';

    /** eqTD de la ligne avant les plafonds. */
    const RAW_EQTD = 'eqtd_ligne';

    /** Vrai si la ligne compte dans le jeu calculé (réalisé, ou prévu pour le prévisionnel). */
    const COUNTED = 'compte';

    /** Vrai si la ligne est « A confirmer » (réalisé seulement). */
    const TO_CONFIRM = 'a_confirmer';

    /** Circuit de la ligne : le premier circuit du paramétrage dont la condition est vraie. */
    const CIRCUIT = 'circuit';

    /** Identifiants et types. */
    const NAMES = [
        self::RUBRIC => analyser::STRING,
        self::EQTD => analyser::NUMBER,
        self::RAW_EQTD => analyser::NUMBER,
        self::COUNTED => analyser::BOOL,
        self::TO_CONFIRM => analyser::BOOL,
        self::CIRCUIT => analyser::STRING,
    ];
}
