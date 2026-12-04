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
 * Réouverture de la déclaration d'un seul agent pendant la vérification.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reopen_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'campaignid');
        $mform->setType('campaignid', PARAM_INT);
        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);

        $mform->addElement('select', 'agentid', get_string('agent', 'mod_ose'), $this->_customdata['agents']);
        $mform->addRule('agentid', null, 'required', null, 'client');

        $mform->addElement('date_time_selector', 'deadline', get_string('reopendeadline', 'mod_ose'));
        $mform->setDefault('deadline', time() + WEEKSECS);

        $mform->addElement('textarea', 'reason', get_string('reason', 'mod_ose'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addRule('reason', get_string('error:reasonrequired', 'mod_ose'), 'required', null, 'client');

        $this->add_action_buttons(true, get_string('reopendeclaration', 'mod_ose'));
    }

    /**
     * Contrôle de l'agent, de la date limite et du motif.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!array_key_exists($data['agentid'] ?? 0, $this->_customdata['agents']) || empty($data['agentid'])) {
            $errors['agentid'] = get_string('required');
        }
        if (($data['deadline'] ?? 0) <= time()) {
            $errors['deadline'] = get_string('error:deadlinepast', 'mod_ose');
        }
        if (trim($data['reason'] ?? '') === '') {
            $errors['reason'] = get_string('error:reasonrequired', 'mod_ose');
        }
        return $errors;
    }
}
