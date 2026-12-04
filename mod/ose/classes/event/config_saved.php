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

namespace mod_ose\event;

/**
 * Nouvelle version du paramétrage des calculs enregistrée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_saved extends referential_event_base {
    /** Table de l'objet de l'événement. */
    const OBJECT_TABLE = 'ose_config';

    /** Page où l'on retrouve l'objet. */
    const PAGE = 'parameters_versions.php';

    /**
     * Nom de l'événement.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventconfigsaved', 'mod_ose');
    }

    /**
     * Description de l'événement pour les journaux.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' saved version '{$this->other['version']}' of the calculation settings "
            . "in the campaign '{$this->other['label']}'.";
    }
}
