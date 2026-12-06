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

use mod_ose\local\activity\mission_manager;

/**
 * Affectation d'une mission à un agent : quote-part, eqTD et points accordés (vides : la
 * quote-part de ceux de la mission), commentaire. Affecter de nouveau le même agent à la même
 * mission met l'affectation à jour.
 *
 * Données attendues : missions (identifiant => libellé), agents (identifiant => nom).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mission_assign_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['id', 'campaignid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('select', 'assignmission', get_string('missionlabel', 'mod_ose'), $this->_customdata['missions']);
        $mform->setType('assignmission', PARAM_INT);
        $mform->addElement(
            'select',
            'assignagent',
            get_string('agent', 'mod_ose'),
            ['' => get_string('choosedots')] + $this->_customdata['agents']
        );
        $mform->setType('assignagent', PARAM_INT);
        $mform->addRule('assignagent', null, 'required', null, 'client');
        $default = get_string('missiondefault', 'mod_ose');
        $mform->addElement('text', 'assignshare', get_string('missionshare', 'mod_ose'), ['size' => 5, 'placeholder' => '100']);
        $mform->setType('assignshare', PARAM_RAW_TRIMMED);
        $mform->addElement(
            'text',
            'assigneqtd',
            get_string('missioneqtdgranted', 'mod_ose'),
            ['size' => 8, 'placeholder' => $default]
        );
        $mform->setType('assigneqtd', PARAM_RAW_TRIMMED);
        $mform->addElement(
            'text',
            'assignc2points',
            get_string('missionc2pointsgranted', 'mod_ose'),
            ['size' => 8, 'placeholder' => $default]
        );
        $mform->setType('assignc2points', PARAM_RAW_TRIMMED);
        $mform->addElement('text', 'assigncomment', get_string('missioncomment', 'mod_ose'), ['size' => 30]);
        $mform->setType('assigncomment', PARAM_TEXT);

        $this->add_action_buttons(false, get_string('missionassign', 'mod_ose'));
    }

    /**
     * Une mission et un agent de la campagne ; des nombres valides.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['assignagent']) || !isset($this->_customdata['agents'][$data['assignagent']])) {
            $errors['assignagent'] = get_string('required');
        }
        if (empty($data['assignmission']) || !isset($this->_customdata['missions'][$data['assignmission']])) {
            $errors['assignmission'] = get_string('required');
        }
        $checks = ['assignshare' => 'error:missionshare', 'assigneqtd' => 'error:missioneqtd',
            'assignc2points' => 'error:missionc2points'];
        foreach ($checks as $field => $error) {
            $message = mission_manager::input_error((string) ($data[$field] ?? ''), $error);
            if ($message !== null) {
                $errors[$field] = $message;
            }
        }
        return $errors;
    }
}
