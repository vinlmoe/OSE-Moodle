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
 * Dépôt d'un fichier à importer, ou collage de son contenu.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_upload_form extends \moodleform {
    use reads_draft_file;

    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement(
            'filepicker',
            'importfile',
            get_string('importfile', 'mod_ose'),
            null,
            ['accepted_types' => ['.xlsx', '.xls', '.ods', '.csv', '.txt']]
        );
        // Le collage dispense de fichier : utile pour quelques lignes, et sans JavaScript.
        $mform->addElement('textarea', 'pasted', get_string('importpasted', 'mod_ose'), ['rows' => 8, 'cols' => 80]);
        $mform->setType('pasted', PARAM_RAW);
        $mform->addHelpButton('pasted', 'importpasted', 'mod_ose');

        $this->add_action_buttons(true, get_string('importread', 'mod_ose'));
    }

    /**
     * Il faut un fichier ou un contenu collé.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim($data['pasted'] ?? '') === '' && !$this->draft_file((int) ($data['importfile'] ?? 0))) {
            $errors['pasted'] = get_string('error:importnofile', 'mod_ose');
        }
        return $errors;
    }
}
