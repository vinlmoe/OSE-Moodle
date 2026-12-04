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
 * Grille de saisie en ligne d'une source : une ligne répétée par élément, sans JavaScript. Le
 * bouton « Ajouter des lignes » recharge la page avec des lignes vides de plus.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deposit_grid_form extends \moodleform {
    /** Lignes ajoutées à chaque demande. */
    const STEP = 5;

    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        $type = $this->_customdata['type'];

        $repeated = [$mform->createElement('header', 'rowheader', get_string('gridrow', 'mod_ose', '{no}'))];
        $options = [];
        foreach (array_keys($type->fields()) as $field) {
            $repeated[] = $mform->createElement('text', 'f_' . $field, $type->label($field), ['size' => 40]);
            $options['f_' . $field]['type'] = PARAM_TEXT;
        }
        $rows = max(self::STEP, (int) ($this->_customdata['rows'] ?? 0));
        $addlabel = get_string('gridadd', 'mod_ose');
        $this->repeat_elements($repeated, $rows, $options, 'gridrows', 'gridadd', self::STEP, $addlabel, true);

        $label = get_string('depositattachments', 'mod_ose');
        $mform->addElement('filemanager', 'attachments', $label, null, deposit_form::attachment_options());
        $mform->addHelpButton('attachments', 'depositattachments', 'mod_ose');

        $buttons = [
            $mform->createElement('submit', 'submitbutton', get_string('gridsubmit', 'mod_ose')),
            $mform->createElement('submit', 'savedraft', get_string('gridsavedraft', 'mod_ose')),
            $mform->createElement('cancel'),
        ];
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Lignes saisies, lignes vides écartées.
     *
     * @param \stdClass $data Données du formulaire.
     * @return array Lignes : ['line' => int, 'sheet' => '', 'data' => [champ => texte]].
     */
    public function rows(\stdClass $data): array {
        $rows = [];
        $fields = array_keys($this->_customdata['type']->fields());
        for ($index = 0; $index < (int) ($data->gridrows ?? 0); $index++) {
            $line = [];
            foreach ($fields as $field) {
                $line[$field] = trim((string) ($data->{'f_' . $field}[$index] ?? ''));
            }
            if (implode('', $line) !== '') {
                $rows[] = ['line' => $index + 1, 'sheet' => '', 'data' => $line];
            }
        }
        return $rows;
    }

    /**
     * Un dépôt porte au moins une ligne ; un brouillon peut être vide.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!empty($data['submitbutton']) && !$this->rows((object) $data)) {
            $first = 'f_' . array_key_first($this->_customdata['type']->fields());
            $errors[$first . '[0]'] = get_string('error:gridempty', 'mod_ose');
        }
        return $errors;
    }
}
