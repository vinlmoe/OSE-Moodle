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

use mod_ose\local\verification\vocabulary;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Réponse du destinataire à une demande de confirmation : « Confirmé », « Refusé » ou « À
 * modifier », avec un commentaire (obligatoire sauf pour « Confirmé »).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class confirm_answer_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'requestid');
        $mform->setType('requestid', PARAM_INT);
        $choices = [];
        foreach (vocabulary::ANSWERS as $answer) {
            $choices[] = $mform->createElement('radio', 'answer', '', get_string('verifanswer_' . $answer, 'mod_ose'), $answer);
        }
        $mform->addGroup($choices, 'answergroup', get_string('verifanswer', 'mod_ose'), ' ', false);
        $mform->addRule('answergroup', null, 'required', null, 'client');
        $mform->addElement('textarea', 'comment', get_string('verifanswercomment', 'mod_ose'), ['rows' => 4, 'cols' => 70]);
        $mform->setType('comment', PARAM_TEXT);
        $this->add_action_buttons(true, get_string('verifanswersend', 'mod_ose'));
    }

    /**
     * Le commentaire dit ce qui ne va pas.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $answer = (string) ($data['answer'] ?? '');
        if (!in_array($answer, vocabulary::ANSWERS, true)) {
            $errors['answergroup'] = get_string('required');
        } else if ($answer !== vocabulary::ANSWER_CONFIRMED && trim((string) ($data['comment'] ?? '')) === '') {
            $errors['comment'] = get_string('verifcommentrequired', 'mod_ose');
        }
        return $errors;
    }
}
