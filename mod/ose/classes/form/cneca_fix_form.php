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
 * Correction de la ventilation CNECA d'une ligne : ligne et colonne du tableau, motif
 * obligatoire.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cneca_fix_form extends \moodleform {
    /**
     * Définition.
     */
    protected function definition() {
        $mform = $this->_form;
        foreach (['id', 'campaignid', 'agentid', 'verifid'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);
        $mform->addElement('select', 'rowid', get_string('cnecaactivity', 'mod_ose'), $this->_customdata['rows']);
        $mform->addElement('select', 'colid', get_string('cnecacolumn', 'mod_ose'), $this->_customdata['columns']);
        $mform->addElement('textarea', 'reason', get_string('verifreason', 'mod_ose'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addRule('reason', get_string('required'), 'required', null, 'client');
        $this->add_action_buttons(true, get_string('cnecafix', 'mod_ose'));
    }

    /**
     * Contrôle : le motif ne peut pas être vide.
     *
     * @param array $data Données.
     * @param array $files Fichiers.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['reason'] ?? '')) === '') {
            $errors['reason'] = get_string('required');
        }
        return $errors;
    }
}
