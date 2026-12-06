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

use mod_ose\local\verification\arbitration_evidence;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/filelib.php');

/**
 * Ajout de pièces justificatives à un arbitrage déjà enregistré. Les pièces s'ajoutent : aucune
 * n'est remplacée ni retirée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class arbitration_evidence_form extends \moodleform {
    /**
     * Options du gestionnaire de fichiers : documents et images courants, sous-dossiers exclus.
     *
     * @return array
     */
    public static function options(): array {
        return ['subdirs' => 0, 'maxfiles' => arbitration_evidence::MAXFILES, 'maxbytes' => 0,
            'accepted_types' => ['.pdf', '.jpg', '.jpeg', '.png', '.odt', '.ods', '.docx', '.xlsx', '.txt', '.eml', '.msg']];
    }

    /**
     * Champs communs au formulaire d'arbitrage et à celui-ci : fichiers et ce qu'ils prouvent.
     *
     * @param \MoodleQuickForm $mform Formulaire.
     */
    public static function add_fields(\MoodleQuickForm $mform): void {
        $mform->addElement('static', 'evidencekept', '', get_string('arbitrationevidence_help', 'mod_ose'));
        $mform->addElement('filemanager', 'evidence', get_string('arbitrationevidencefiles', 'mod_ose'), null, self::options());
        $label = get_string('arbitrationevidencenote', 'mod_ose');
        $mform->addElement('textarea', 'evidencenote', $label, ['rows' => 2, 'cols' => 70]);
        $mform->setType('evidencenote', PARAM_TEXT);
    }

    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'arbitrationid', (int) $this->_customdata['arbitrationid']);
        $mform->setType('arbitrationid', PARAM_INT);
        self::add_fields($mform);
        $this->add_action_buttons(false, get_string('arbitrationevidenceadd', 'mod_ose'));
    }

    /**
     * Au moins un fichier.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $draft = file_get_drafarea_files((int) ($data['evidence'] ?? 0));
        if (empty($draft->list)) {
            $errors['evidence'] = get_string('arbitrationevidencenone', 'mod_ose');
        }
        return $errors;
    }
}
