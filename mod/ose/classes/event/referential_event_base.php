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
 * Base des événements des référentiels d'une campagne : agents, paramétrage, imports, noms.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class referential_event_base extends \core\event\base {
    /** Table de l'objet de l'événement. */
    const OBJECT_TABLE = '';

    /** Page où l'on retrouve l'objet. */
    const PAGE = 'administration.php';

    /**
     * Nature de l'événement.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = static::OBJECT_TABLE;
    }

    /**
     * Page de l'administration du module où l'on retrouve l'objet.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/ose/' . static::PAGE, ['id' => $this->contextinstanceid]);
    }

    /**
     * Contrôle des données de l'événement.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['label'])) {
            throw new \coding_exception('The \'label\' value must be set in other.');
        }
    }

    /**
     * Correspondance de l'objet à la restauration.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => static::OBJECT_TABLE, 'restore' => static::OBJECT_TABLE];
    }

    /**
     * Correspondance des autres données à la restauration : aucune ne désigne un identifiant.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
