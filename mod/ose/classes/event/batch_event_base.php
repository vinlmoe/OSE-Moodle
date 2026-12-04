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
 * Base des événements d'un lot de dépôt.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class batch_event_base extends referential_event_base {
    /** Table de l'objet de l'événement. */
    const OBJECT_TABLE = 'ose_source_batch';

    /** Ce que l'événement dit du lot, pour sa description. */
    const VERB = '';

    /**
     * Rapport du lot.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/ose/batch.php', ['id' => $this->contextinstanceid, 'batchid' => $this->objectid]);
    }

    /**
     * Description de l'événement pour les journaux.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' " . static::VERB . " the source batch with id '$this->objectid' "
            . "deposited by the user with id '$this->relateduserid' in the campaign '{$this->other['label']}'.";
    }

    /**
     * Correspondance des autres données à la restauration.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['sourcedefid' => ['db' => 'ose_source_def', 'restore' => 'ose_source_def']];
    }
}
