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

use mod_ose\local\calc\decimal;
use mod_ose\local\verification\vocabulary;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Décision du validateur sur une ligne : valider dans un circuit, initiale, déplacée, valeur de
 * base corrigée, en attente de confirmation ou refusée. Le motif est obligatoire sauf pour la
 * validation simple ; l'eqTD n'est jamais saisi, il est recalculé.
 *
 * Données : actions (action => libellé), circuits, destinations (rubriques d'activité),
 * types (valeurs du type de la ligne), recipients (« destinataire:utilisateur » => libellé).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verif_decision_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata;

        foreach (['verifid' => PARAM_INT, 'version' => PARAM_INT, 'returnurl' => PARAM_LOCALURL] as $name => $type) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $type);
        }
        $mform->addElement('select', 'action', get_string('verifdecision', 'mod_ose'), $custom['actions']);
        $mform->addHelpButton('action', 'verifdecision', 'mod_ose');
        $mform->addElement('select', 'circuit', get_string('verifcircuit', 'mod_ose'), ['' => get_string(
            'verifcircuitkeep',
            'mod_ose'
        )] + $custom['circuits']);

        $mform->addElement('header', 'movehdr', get_string('verifmovecorrect', 'mod_ose'));
        $mform->addElement('select', 'destination', get_string('verifdestination', 'mod_ose'), ['' => get_string(
            'verifdestinationnone',
            'mod_ose'
        )] + $custom['destinations']);
        $mform->addHelpButton('destination', 'verifdestination', 'mod_ose');
        $mform->addElement('text', 'base', get_string('verifbase', 'mod_ose'), ['size' => 10]);
        $mform->setType('base', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('base', 'verifbase', 'mod_ose');
        $mform->addElement('text', 'type', get_string('veriftype', 'mod_ose'), ['size' => 40]);
        $mform->setType('type', PARAM_TEXT);
        $mform->addHelpButton('type', 'veriftype', 'mod_ose');

        $mform->addElement('header', 'confirmhdr', get_string('verifconfirmrequest', 'mod_ose'));
        $mform->addElement('select', 'recipient', get_string('verifrecipient', 'mod_ose'), ['' => get_string('choosedots')]
            + $custom['recipients']);
        $mform->addElement('textarea', 'question', get_string('verifquestion', 'mod_ose'), ['rows' => 3, 'cols' => 70]);
        $mform->setType('question', PARAM_TEXT);

        $mform->addElement('header', 'reasonhdr', get_string('verifreason', 'mod_ose'));
        $mform->setExpanded('reasonhdr');
        $mform->addElement('textarea', 'reason', get_string('verifreason', 'mod_ose'), ['rows' => 3, 'cols' => 70]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addHelpButton('reason', 'verifreason', 'mod_ose');

        $this->add_action_buttons(true, get_string('verifdecide', 'mod_ose'));
    }

    /**
     * Contrôles propres à chaque décision.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $action = (string) ($data['action'] ?? '');
        if ($action !== vocabulary::ACTION_VALIDATE && trim((string) ($data['reason'] ?? '')) === '') {
            $errors['reason'] = get_string('verifreasonrequired', 'mod_ose');
        }
        if ($action === vocabulary::ACTION_VALIDATE && (string) ($data['circuit'] ?? '') === '') {
            $errors['circuit'] = get_string('verifcircuitrequired', 'mod_ose');
        }
        $base = trim((string) ($data['base'] ?? ''));
        if ($base !== '' && decimal::of($base) === null) {
            $errors['base'] = get_string('verifbasenumber', 'mod_ose');
        }
        if ($action === vocabulary::ACTION_MOVE) {
            if (($data['destination'] ?? '') === '' && ($data['circuit'] ?? '') === '') {
                $errors['destination'] = get_string('verifdestinationrequired', 'mod_ose');
            }
            if (($data['destination'] ?? '') !== '' && $base === '') {
                $errors['base'] = get_string('verifbasenumber', 'mod_ose');
            }
        }
        if ($action === vocabulary::ACTION_CORRECT && $base === '' && trim((string) ($data['type'] ?? '')) === '') {
            $errors['base'] = get_string('verifbasenumber', 'mod_ose');
        }
        if ($action === vocabulary::ACTION_CONFIRM) {
            if (($data['recipient'] ?? '') === '') {
                $errors['recipient'] = get_string('required');
            }
            if (trim((string) ($data['question'] ?? '')) === '') {
                $errors['question'] = get_string('required');
            }
        }
        return $errors;
    }
}
