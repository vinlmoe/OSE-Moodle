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

use mod_ose\local\config\config_manager;

/**
 * Import d'un paramétrage en JSON : fichier ou texte collé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_import_form extends \moodleform {
    use reads_draft_file;

    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('filepicker', 'importfile', get_string('importfile', 'mod_ose'), null, ['accepted_types' => ['.json']]);
        $mform->addElement('textarea', 'pasted', get_string('configimportpasted', 'mod_ose'), ['rows' => 6, 'cols' => 80]);
        $mform->setType('pasted', PARAM_RAW);
        $this->add_action_buttons(false, get_string('configimportread', 'mod_ose'));
    }

    /**
     * Le texte doit être un paramétrage lisible.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $file = $this->draft_file((int) ($data['importfile'] ?? 0));
        $json = $file ? $file->get_content() : (string) ($data['pasted'] ?? '');
        try {
            config_manager::import_json($json);
        } catch (\moodle_exception $error) {
            // Le message va sous le champ d'où vient le texte refusé.
            $errors[$file ? 'importfile' : 'pasted'] = $error->getMessage();
        }
        return $errors;
    }
}
