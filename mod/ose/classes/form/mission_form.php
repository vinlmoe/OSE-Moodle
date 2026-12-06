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
 * Mission du catalogue d'une campagne : libellé, eqTD par défaut, description, points RIPEC C2
 * et leur groupe de plafond, justificatif attendu (lettre de mission, description de l'activité).
 * Les nombres sont gardés tels que saisis (virgule admise) et lus en décimal à l'enregistrement.
 *
 * Données attendues : groups (groupes RIPEC C2 du paramétrage), editing (vrai pour une mission
 * existante).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mission_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['id', 'campaignid', 'missionid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('text', 'missionlabel', get_string('missionlabel', 'mod_ose'), ['maxlength' => 255, 'size' => 40]);
        $mform->setType('missionlabel', PARAM_TEXT);
        $mform->addRule('missionlabel', null, 'required', null, 'client');
        $mform->addElement('text', 'missioneqtd', get_string('missioneqtd', 'mod_ose'), ['size' => 8]);
        $mform->setType('missioneqtd', PARAM_RAW_TRIMMED);
        $mform->addElement('text', 'missiondescription', get_string('missiondescription', 'mod_ose'), ['size' => 70]);
        $mform->setType('missiondescription', PARAM_TEXT);
        $mform->addElement('text', 'missionc2points', get_string('missionc2points', 'mod_ose'), ['size' => 8]);
        $mform->setType('missionc2points', PARAM_RAW_TRIMMED);
        $groups = array_keys($this->_customdata['groups'] ?? []);
        $mform->addElement(
            'select',
            'missionc2group',
            get_string('missionc2group', 'mod_ose'),
            ['' => get_string('missionc2nogroup', 'mod_ose')] + array_combine($groups, $groups)
        );

        // Justificatif que l'agent verse sur sa ligne de mission avant que celle-ci puisse être validée.
        $modes = [];
        foreach (\mod_ose\local\activity\proof::MISSION_MODES as $mode) {
            $modes[$mode] = get_string('missionproofmode_' . ($mode !== '' ? $mode : 'none'), 'mod_ose');
        }
        $mform->addElement('select', 'missionproofmode', get_string('missionproofmode', 'mod_ose'), $modes);
        $mform->addHelpButton('missionproofmode', 'missionproofmode', 'mod_ose');
        $editing = !empty($this->_customdata['editing']);
        $this->add_action_buttons($editing, get_string($editing ? 'missionupdate' : 'missionadd', 'mod_ose'));
    }

    /**
     * Un libellé ; des nombres positifs.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['missionlabel'] ?? '')) === '') {
            $errors['missionlabel'] = get_string('error:missionlabel', 'mod_ose');
        }
        foreach (['missioneqtd' => 'error:missioneqtd', 'missionc2points' => 'error:missionc2points'] as $field => $error) {
            $message = mission_manager::input_error((string) ($data[$field] ?? ''), $error);
            if ($message !== null) {
                $errors[$field] = $message;
            }
        }
        return $errors;
    }
}
