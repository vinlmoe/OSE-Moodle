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
 * Preuve d'une formation, ou justificatif d'une mission, versé par l'agent sur sa ligne de
 * déclaration : fichiers (attestation, lettre de mission) et, pour une mission qui l'admet,
 * description de l'activité réalisée.
 *
 * Données attendues : files (vrai si des fichiers sont admis), note (vrai si une description est
 * admise), mission (vrai pour une ligne de mission).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_proof_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        foreach (['id', 'campaignid', 'agentid', 'lineid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);
        // Empreinte de la preuve lue à l'affichage : un enregistrement sur une preuve changée entre-temps est refusé.
        $mform->addElement('hidden', 'stamp');
        $mform->setType('stamp', PARAM_ALPHANUM);
        $mform->addElement('hidden', 'proofsave', 1);
        $mform->setType('proofsave', PARAM_INT);
        $mission = !empty($this->_customdata['mission']);
        if ($this->_customdata['files'] ?? true) {
            $label = $mission ? 'proofletter' : 'prooffiles';
            $mform->addElement(
                'filemanager',
                'proof_filemanager',
                get_string($label, 'mod_ose'),
                null,
                \mod_ose\local\activity\proof::options()
            );
            $mform->addHelpButton('proof_filemanager', $label, 'mod_ose');
        }
        if (!empty($this->_customdata['note'])) {
            $mform->addElement('textarea', 'proofnote', get_string('proofnote', 'mod_ose'), ['rows' => 6, 'cols' => 70]);
            $mform->setType('proofnote', PARAM_TEXT);
            $mform->addHelpButton('proofnote', 'proofnote', 'mod_ose');
        }
        $this->add_action_buttons(false, get_string('proofsave', 'mod_ose'));
    }
}
