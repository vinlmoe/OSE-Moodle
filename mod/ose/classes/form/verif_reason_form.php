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
 * Formulaire de motif de la vérification : décision en lot ou de groupe, annulation, validation
 * forcée ou réouverture d'un agent. Les données de la page passent en champs cachés.
 *
 * Données : hidden (nom => type PARAM), submit (libellé), required (motif obligatoire), force
 * (case « valider malgré les lignes en attente »).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verif_reason_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata;

        foreach ($custom['hidden'] ?? [] as $name => $type) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $type);
        }
        if (!empty($custom['force'])) {
            $mform->addElement('advcheckbox', 'force', get_string('verifforce', 'mod_ose'));
            $mform->addHelpButton('force', 'verifforce', 'mod_ose');
        }
        $mform->addElement('textarea', 'reason', get_string('verifreason', 'mod_ose'), ['rows' => 3, 'cols' => 70]);
        $mform->setType('reason', PARAM_TEXT);
        if (!empty($custom['required'])) {
            $mform->addRule('reason', null, 'required', null, 'client');
        }
        $this->add_action_buttons(true, $custom['submit'] ?? get_string('savechanges'));
    }

    /**
     * Un motif fait d'espaces n'en est pas un.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $required = !empty($this->_customdata['required']) || !empty($data['force']);
        if ($required && trim($data['reason'] ?? '') === '') {
            $errors['reason'] = get_string('verifreasonrequired', 'mod_ose');
        }
        return $errors;
    }
}
