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
 * Correspondance entre les colonnes d'un fichier et les champs d'un import.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_mapping_form extends \moodleform {
    /**
     * Un champ de l'import par ligne, avec la liste des colonnes du fichier.
     */
    protected function definition() {
        $mform = $this->_form;
        $importer = $this->_customdata['importer'];

        $columns = [-1 => get_string('importnocolumn', 'mod_ose')];
        foreach ($this->_customdata['headers'] as $index => $header) {
            $columns[$index] = $header !== '' ? $header : get_string('importcolumn', 'mod_ose', $index + 1);
        }
        foreach ($importer->fields() as $field => $required) {
            $mform->addElement('select', 'map_' . $field, $importer->label($field), $columns);
            $mform->setDefault('map_' . $field, -1);
            if ($required) {
                $mform->addRule('map_' . $field, null, 'required', null, 'client');
            }
        }
        $this->add_action_buttons(true, get_string('importmappingsave', 'mod_ose'));
    }

    /**
     * Chaque champ obligatoire a sa colonne, et une colonne ne sert qu'une fois.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $used = [];
        foreach ($this->_customdata['importer']->fields() as $field => $required) {
            $index = (int) ($data['map_' . $field] ?? -1);
            if ($index < 0) {
                if ($required) {
                    $errors['map_' . $field] = get_string('required');
                }
                continue;
            }
            if (isset($used[$index])) {
                $errors['map_' . $field] = get_string('error:importcolumntwice', 'mod_ose');
            }
            $used[$index] = true;
        }
        return $errors;
    }
}
