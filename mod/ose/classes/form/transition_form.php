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
 * Confirmation d'une transition d'une campagne, avec son motif.
 *
 * Le formulaire porte l'état de départ que le gestionnaire a vu : la transition est refusée si
 * la campagne en a changé entre l'affichage et l'envoi.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transition_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (
            ['id' => PARAM_INT, 'campaignid' => PARAM_INT, 'machine' => PARAM_ALPHA, 'from' => PARAM_ALPHA,
                'to' => PARAM_ALPHA] as $name => $type
        ) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $type);
        }

        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);

        $mform->addElement('textarea', 'reason', get_string('reason', 'mod_ose'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('reason', PARAM_TEXT);
        if ($this->_customdata['backward']) {
            $mform->addRule('reason', get_string('error:reasonrequired', 'mod_ose'), 'required', null, 'client');
        }

        if (!empty($this->_customdata['acknowledge'])) {
            // Des agents ne sont pas validés : la transition doit être confirmée explicitement.
            $mform->addElement('advcheckbox', 'acknowledge', '', get_string(
                'transitionacknowledge',
                'mod_ose',
                $this->_customdata['acknowledge']
            ));
        }

        $this->add_action_buttons(true, get_string('confirm'));
    }

    /**
     * Le motif d'un retour en arrière ne peut pas être fait d'espaces.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ($this->_customdata['backward'] && trim($data['reason'] ?? '') === '') {
            $errors['reason'] = get_string('error:reasonrequired', 'mod_ose');
        }
        if (!empty($this->_customdata['acknowledge']) && empty($data['acknowledge'])) {
            $errors['acknowledge'] = get_string('error:transitionacknowledge', 'mod_ose');
        }
        return $errors;
    }
}
