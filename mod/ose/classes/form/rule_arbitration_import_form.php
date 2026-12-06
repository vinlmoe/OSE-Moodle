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
 * Relecture d'un classeur d'arbitrage par règle : le fichier exporté et rempli, ou son contenu
 * collé depuis le tableur. Le classeur ne fait que remplir la grille : rien n'est écrit avant la
 * confirmation.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_arbitration_import_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['id', 'campaignid', 'deptid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('hidden', 'kind');
        $mform->setType('kind', PARAM_ALPHANUM);
        $mform->addElement('hidden', 'action', 'import');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('filepicker', 'importfile', get_string('importfile', 'mod_ose'), null, ['accepted_types' => ['.xlsx',
            '.xls', '.ods', '.csv']]);
        $mform->addElement('textarea', 'pasted', get_string('rulebatchpasted', 'mod_ose'), ['rows' => 6, 'cols' => 80]);
        $mform->setType('pasted', PARAM_RAW);
        $mform->addHelpButton('pasted', 'rulebatchpasted', 'mod_ose');
        $this->add_action_buttons(true, get_string('rulebatchimportread', 'mod_ose'));
    }

    /**
     * Un fichier ou un contenu collé est exigé.
     *
     * @param array $data Données.
     * @param array $files Fichiers.
     * @return array Erreurs.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['pasted'] ?? '')) === '' && !$this->get_draft_files('importfile')) {
            $errors['pasted'] = get_string('rulebatchimportnothing', 'mod_ose');
        }
        return $errors;
    }
}
