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
 * Département d'une campagne et ses responsables.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class department_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['id', 'campaignid', 'deptid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);

        $mform->addElement('text', 'name', get_string('deptname', 'mod_ose'), ['maxlength' => 100, 'size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        list_choice::add(
            $mform,
            'campus',
            get_string('campus', 'mod_ose'),
            $this->_customdata['campuses'] ?? [],
            (string) ($this->_customdata['dept']->campus ?? ''),
            20
        );
        $mform->addElement('text', 'sortorder', get_string('deptsortorder', 'mod_ose'), ['size' => 5]);
        $mform->setType('sortorder', PARAM_INT);

        // Être responsable d'un département est une responsabilité, pas un rôle : on la donne ici.
        $users = [0 => get_string('deptnohead', 'mod_ose')] + $this->_customdata['users'];
        $mform->addElement('select', 'head1', get_string('depthead1', 'mod_ose'), $users);
        $mform->addElement('select', 'head2', get_string('depthead2', 'mod_ose'), $users);
        $mform->addHelpButton('head1', 'depthead1', 'mod_ose');

        $this->add_action_buttons();
    }

    /**
     * Un nom, et deux responsables distincts.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim($data['name'] ?? '') === '') {
            $errors['name'] = get_string('required');
        }
        if (!empty($data['head1']) && $data['head1'] == ($data['head2'] ?? 0)) {
            $errors['head2'] = get_string('error:deptsamehead', 'mod_ose');
        }
        $errors += \mod_ose\local\agent_manager::check_lists(
            ['campus' => $this->_customdata['campuses'] ?? []],
            (object) ['campus' => $data['campus'] ?? ''],
            $this->_customdata['dept'] ?? null
        );
        return $errors;
    }
}
