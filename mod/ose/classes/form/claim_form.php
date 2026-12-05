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

use mod_ose\local\output\claim_manager;

/**
 * Formulaire d'une réclamation : ouverture par l'agent, réponse dans le fil, décision du
 * validateur (acceptée ou rejetée, avec sa réponse).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claim_form extends \moodleform {
    /**
     * Définition.
     */
    protected function definition() {
        $mform = $this->_form;
        $mode = $this->_customdata['mode'];
        $label = $mode === 'open' ? 'claimmessage' : ($mode === 'decide' ? 'claimanswer' : 'claimreply');
        $mform->addElement('textarea', 'message', get_string($label, 'mod_ose'), ['rows' => 6, 'cols' => 70]);
        $mform->setType('message', PARAM_TEXT);
        $mform->addRule('message', get_string('required'), 'required', null, 'client');
        if ($mode === 'decide') {
            $mform->addElement('select', 'decision', get_string('claimdecision', 'mod_ose'), [
                '' => get_string('claimdecision_reply', 'mod_ose'),
                claim_manager::STATE_ACCEPTED => get_string('claimdecision_accept', 'mod_ose'),
                claim_manager::STATE_REJECTED => get_string('claimdecision_reject', 'mod_ose'),
            ]);
            $mform->addHelpButton('decision', 'claimdecision', 'mod_ose');
        }
        $this->add_action_buttons(true, get_string($mode === 'open' ? 'claimsubmit' : 'savechanges', $mode === 'open'
            ? 'mod_ose' : 'moodle'));
    }

    /**
     * Contrôle : le texte ne peut pas être vide.
     *
     * @param array $data Données.
     * @param array $files Fichiers.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['message'] ?? '')) === '') {
            $errors['message'] = get_string('required');
        }
        return $errors;
    }
}
