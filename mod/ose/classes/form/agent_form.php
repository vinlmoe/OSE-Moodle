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

use mod_ose\local\agent_manager;

/**
 * Fiche d'un agent dans une campagne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class agent_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['id', 'campaignid', 'agentid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);

        $mform->addElement('header', 'identity', get_string('agentidentity', 'mod_ose'));
        foreach (['lastname' => 100, 'firstname' => 100, 'shortname' => 100, 'email' => 100, 'hrid' => 50] as $field => $length) {
            $mform->addElement('text', $field, get_string('agent' . $field, 'mod_ose'), ['maxlength' => $length, 'size' => 40]);
            $mform->setType($field, PARAM_TEXT);
            $mform->addRule($field, get_string('maximumchars', '', $length), 'maxlength', $length, 'client');
        }
        $mform->addRule('lastname', null, 'required', null, 'client');
        $mform->addHelpButton('shortname', 'agentshortname', 'mod_ose');
        $mform->addElement('select', 'userid', get_string('agentaccount', 'mod_ose'), [0 => get_string('agentnotlinked', 'mod_ose')]
            + $this->_customdata['users']);

        $mform->addElement('header', 'situation', get_string('agentsituation', 'mod_ose'));
        // Statut et campus prennent leurs valeurs dans les listes de la campagne : celles que
        // lisent le préremplissage et les barèmes. Sans liste, la saisie reste libre.
        $allowed = $this->_customdata['lists'] ?? [];
        $agent = $this->_customdata['agent'] ?? null;
        foreach (['campus' => 20, 'status' => 20, 'corps' => 50, 'discipline' => 255] as $field => $length) {
            if (isset(agent_manager::LIST_FIELDS[$field])) {
                $label = get_string($field === 'campus' ? 'campus' : 'agent' . $field, 'mod_ose');
                list_choice::add($mform, $field, $label, $allowed[$field] ?? [], (string) ($agent->$field ?? ''), $length);
                continue;
            }
            $mform->addElement(
                'text',
                $field,
                get_string($field === 'campus' ? 'campus' : 'agent' . $field, 'mod_ose'),
                ['maxlength' => $length, 'size' => 40]
            );
            $mform->setType($field, PARAM_TEXT);
        }
        $mform->addElement('select', 'deptid', get_string('department', 'mod_ose'), [0 => get_string('nodepartment', 'mod_ose')]
            + $this->_customdata['departments']);
        $mform->addElement('advcheckbox', 'parttime', get_string('agentparttime', 'mod_ose'));
        $mform->addElement('text', 'quota', get_string('agentquota', 'mod_ose'), ['size' => 8]);
        $mform->setType('quota', PARAM_LOCALISEDFLOAT);
        $mform->addElement('advcheckbox', 'januaryentry', get_string('agentjanuaryentry', 'mod_ose'));

        if ($this->_customdata['sensitive']) {
            $mform->addElement('header', 'leave', get_string('agentleave', 'mod_ose'));
            $mform->addElement('advcheckbox', 'onleave', get_string('agentonleave', 'mod_ose'));
            $mform->addElement('date_selector', 'leavestart', get_string('agentleavestart', 'mod_ose'), ['optional' => true]);
            $mform->addElement('date_selector', 'leaveend', get_string('agentleaveend', 'mod_ose'), ['optional' => true]);
            if ($this->_customdata['leaveeqtd']) {
                $mform->addElement('text', 'leaveeqtd', get_string('agentleaveeqtd', 'mod_ose'), ['size' => 8]);
                $mform->setType('leaveeqtd', PARAM_RAW_TRIMMED);
                $mform->addHelpButton('leaveeqtd', 'agentleaveeqtd', 'mod_ose');
            }
        }

        $mform->addElement('header', 'inclusion', get_string('agentinclusion', 'mod_ose'));
        $mform->addElement('advcheckbox', 'included', get_string('agentincludedlabel', 'mod_ose'));
        $mform->addElement(
            'text',
            'exclusionreason',
            get_string('agentexclusionreason', 'mod_ose'),
            ['maxlength' => 255, 'size' => 60]
        );
        $mform->setType('exclusionreason', PARAM_TEXT);
        $mform->addHelpButton('exclusionreason', 'agentexclusionreason', 'mod_ose');

        $this->add_action_buttons();
    }

    /**
     * Contrôle de la fiche : les mêmes règles que l'enregistrement.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $errors += agent_manager::validate((object) $data);
        $original = $this->_customdata['agent'] ?? null;
        $errors += agent_manager::check_lists($this->_customdata['lists'] ?? [], (object) $data, $original);
        if (isset($data['leaveeqtd']) && $data['leaveeqtd'] !== '' && unformat_float($data['leaveeqtd'], true) === false) {
            $errors['leaveeqtd'] = get_string('err_numeric', 'form');
        }
        return $errors;
    }

    /**
     * Données envoyées, l'eqTD de congé lu comme un nombre.
     *
     * @return \stdClass|null
     */
    public function get_data() {
        $data = parent::get_data();
        if ($data && isset($data->leaveeqtd)) {
            $data->leaveeqtd = $data->leaveeqtd === '' ? null : unformat_float($data->leaveeqtd);
        }
        return $data;
    }
}
