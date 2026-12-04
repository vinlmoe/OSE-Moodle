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

namespace mod_ose\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Réglages du connecteur des publications propres à la campagne : date de début des
 * publications demandées, et agents pour lesquels la requête par auteur est toujours faite.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hal_options_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'haloptions', get_string('haloptions', 'mod_ose'));
        $mform->setExpanded('haloptions', false);
        $mform->addElement('date_selector', 'startdate', get_string('halstartdate', 'mod_ose'), ['optional' => true]);
        $mform->addHelpButton('startdate', 'halstartdate', 'mod_ose');
        $select = $mform->addElement(
            'select',
            'alwaysagents',
            get_string('halalwaysagents', 'mod_ose'),
            $this->_customdata['agents'],
            ['size' => 8]
        );
        $select->setMultiple(true);
        $mform->addHelpButton('alwaysagents', 'halalwaysagents', 'mod_ose');

        $this->add_action_buttons(false, get_string('savechanges'));
    }
}
