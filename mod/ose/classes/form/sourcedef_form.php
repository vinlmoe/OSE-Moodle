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
 * Source attendue : son type, son intitulé, son déposant et son échéance.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sourcedef_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('select', 'sourcetype', get_string('sourcetype', 'mod_ose'), $this->_customdata['types']);
        $mform->addHelpButton('sourcetype', 'sourcetype', 'mod_ose');
        $mform->addElement('text', 'title', get_string('sourcetitle', 'mod_ose'), ['maxlength' => 255, 'size' => 50]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');

        // Le déposant est une personne désignée, ou les responsables d'un département.
        $users = [0 => get_string('sourcenodepositor', 'mod_ose')] + $this->_customdata['users'];
        $mform->addElement('select', 'depositorid', get_string('sourcedepositor', 'mod_ose'), $users);
        $mform->addHelpButton('depositorid', 'sourcedepositor', 'mod_ose');
        $depts = [0 => get_string('sourcenodept', 'mod_ose')] + $this->_customdata['depts'];
        $mform->addElement('select', 'deptid', get_string('sourcedept', 'mod_ose'), $depts);

        $mform->addElement('date_selector', 'duedate', get_string('sourceduedate', 'mod_ose'), ['optional' => true]);
        $mform->addElement('advcheckbox', 'mandatory', get_string('sourcemandatory', 'mod_ose'));
        $mform->setDefault('mandatory', 1);
        $mform->addElement('text', 'sortorder', get_string('deptsortorder', 'mod_ose'), ['size' => 5]);
        $mform->setType('sortorder', PARAM_INT);

        $this->add_action_buttons();
    }

    /**
     * Un intitulé et au moins un déposant.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim($data['title'] ?? '') === '') {
            $errors['title'] = get_string('required');
        }
        // Une source alimentée par un connecteur n'a pas besoin de déposant.
        if (empty($this->_customdata['connector']) && empty($data['depositorid']) && empty($data['deptid'])) {
            $errors['depositorid'] = get_string('error:sourcenodepositor', 'mod_ose');
        }
        return $errors;
    }
}
