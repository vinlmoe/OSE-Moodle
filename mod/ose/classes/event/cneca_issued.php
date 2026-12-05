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
 * Tableau CNECA édité (PDF conforme avec son code de vérification).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cneca_issued extends verification_event_base {
    /** @var string Table de l'objet. */
    protected const TABLE = 'ose_cneca_edition';

    /**
     * Nature de l'événement.
     */
    protected function init() {
        parent::init();
        $this->data['crud'] = 'c';
    }

    /**
     * Nom de l'événement.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventcnecaissued', 'mod_ose');
    }

    /**
     * Description de l'événement pour les journaux.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' issued the CNECA table of " . $this->agent_text() . ".";
    }

    /**
     * Page de l'objet.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/ose/cneca.php', ['id' => $this->contextinstanceid,
            'agentid' => (int) $this->other['agentid']]);
    }
}
