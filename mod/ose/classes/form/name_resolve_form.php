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

use mod_ose\local\matching\name_matcher;

/**
 * Décision sur un nom à rapprocher.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class name_resolve_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['id', 'campaignid', 'entryid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);

        $outcomes = [];
        foreach ([name_matcher::OUTCOME_AGENT, name_matcher::OUTCOME_EXTERNAL, name_matcher::OUTCOME_IGNORE] as $outcome) {
            $outcomes[$outcome] = get_string('nameoutcome_' . $outcome, 'mod_ose');
        }
        $mform->addElement('select', 'outcome', get_string('namedecision', 'mod_ose'), $outcomes);
        $mform->addElement('select', 'agentid', get_string('agent', 'mod_ose'), $this->_customdata['agents']);

        $this->add_action_buttons(true, get_string('nameresolvesave', 'mod_ose'));
    }

    /**
     * Désigner un agent exige d'en choisir un.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (($data['outcome'] ?? '') === name_matcher::OUTCOME_AGENT && empty($data['agentid'])) {
            $errors['agentid'] = get_string('error:aliasagentrequired', 'mod_ose');
        }
        return $errors;
    }
}
