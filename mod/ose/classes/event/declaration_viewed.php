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
 * Déclaration d'un agent consultée par une autre personne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_viewed extends declaration_event_base {
    /**
     * Nature de l'événement.
     */
    protected function init() {
        parent::init();
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Nom de l'événement.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventdeclarationviewed', 'mod_ose');
    }

    /**
     * Description de l'événement pour les journaux.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' viewed" . $this->line_text() . " the declaration with id '$this->objectid' "
            . "of the agent with id '" . (int) $this->other['agentid'] . "' in the campaign '{$this->other['label']}'.";
    }
}
