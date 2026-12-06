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
 * Banc d'essai d'une formule : la formule et des valeurs d'exemple.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_test_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['id', 'campaignid', 'agentid', 'lineid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        foreach (['section' => PARAM_ALPHA, 'item' => PARAM_ALPHANUMEXT] as $hidden => $type) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, $type);
        }

        $mform->addElement('textarea', 'formula', get_string('configformula', 'mod_ose'), ['rows' => 3, 'cols' => 80]);
        $mform->setType('formula', PARAM_RAW);
        $mform->addRule('formula', null, 'required', null, 'client');
        $mform->addElement('textarea', 'examples', get_string('formulaexamples', 'mod_ose'), ['rows' => 6, 'cols' => 80]);
        $mform->setType('examples', PARAM_RAW);
        $mform->addHelpButton('examples', 'formulaexamples', 'mod_ose');

        $this->add_action_buttons(true, get_string('formulacompute', 'mod_ose'));
    }
}
