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
 * Preuve d'une formation, versée par l'agent sur sa ligne de déclaration.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_proof_form extends \moodleform {
    /**
     * Options de la zone de fichiers.
     *
     * @return array
     */
    public static function options(): array {
        return ['subdirs' => 0, 'maxfiles' => \mod_ose\local\activity\proof::MAXFILES,
            'accepted_types' => ['.pdf', '.jpg', '.jpeg', '.png'], 'maxbytes' => 0];
    }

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
        $mform->addElement('hidden', 'proofsave', 1);
        $mform->setType('proofsave', PARAM_INT);
        $mform->addElement('filemanager', 'proof_filemanager', get_string('prooffiles', 'mod_ose'), null, self::options());
        $mform->addHelpButton('proof_filemanager', 'prooffiles', 'mod_ose');
        $this->add_action_buttons(false, get_string('proofsave', 'mod_ose'));
    }
}
