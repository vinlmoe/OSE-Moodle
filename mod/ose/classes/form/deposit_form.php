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
 * Dépôt d'une source : un fichier ou un contenu collé, et d'éventuelles pièces jointes.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deposit_form extends \moodleform {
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
        $mform->addElement('textarea', 'pasted', get_string('importpasted', 'mod_ose'), ['rows' => 8, 'cols' => 80]);
        $mform->setType('pasted', PARAM_RAW);
        $mform->addHelpButton('pasted', 'importpasted', 'mod_ose');

        // Pièces non structurées : relevé signé, planning. Conservées avec le lot, jamais analysées.
        $label = get_string('depositattachments', 'mod_ose');
        $mform->addElement('filemanager', 'attachments', $label, null, self::attachment_options());
        $mform->addHelpButton('attachments', 'depositattachments', 'mod_ose');

        $this->add_action_buttons(true, get_string('importread', 'mod_ose'));
    }

    /**
     * Options de la zone des pièces jointes.
     *
     * @return array
     */
    public static function attachment_options(): array {
        return ['subdirs' => 0, 'maxfiles' => 10, 'accepted_types' => ['document', 'image', '.pdf']];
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
