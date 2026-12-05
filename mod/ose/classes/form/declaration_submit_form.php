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
 * Soumission de la déclaration : attestation sur l'honneur, puis confirmation.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_submit_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['id', 'campaignid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('advcheckbox', 'attestation', '', get_string('declarationattestation', 'mod_ose'));
        $mform->addRule('attestation', get_string('error:attestationrequired', 'mod_ose'), 'required', null, 'client');
        $this->add_action_buttons(true, get_string('submitdeclarationconfirm', 'mod_ose'));
    }

    /**
     * L'attestation est obligatoire.
     *
     * @param array $data Données.
     * @param array $files Fichiers.
     * @return array Erreurs.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['attestation'])) {
            $errors['attestation'] = get_string('error:attestationrequired', 'mod_ose');
        }
        return $errors;
    }
}
