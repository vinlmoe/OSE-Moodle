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

use mod_ose\local\notification\mailer;

/**
 * Texte d'un courriel de la collecte : objet et corps, avec des variables entre accolades.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mail_template_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('text', 'subject', get_string('mailsubject', 'mod_ose'), ['maxlength' => 255, 'size' => 70]);
        $mform->setType('subject', PARAM_TEXT);
        $mform->addRule('subject', null, 'required', null, 'client');
        $mform->addElement('textarea', 'body', get_string('mailbody', 'mod_ose'), ['rows' => 12, 'cols' => 80]);
        $mform->setType('body', PARAM_TEXT);
        $mform->addRule('body', null, 'required', null, 'client');
        $mform->addElement('static', 'placeholders', get_string('mailplaceholders', 'mod_ose'), $this->_customdata['placeholders']);

        // L'aperçu renvoie le formulaire tel qu'il est saisi, sans rien enregistrer.
        $buttons = [
            $mform->createElement('submit', 'submitbutton', get_string('savechanges')),
            $mform->createElement('submit', 'previewbutton', get_string('mailpreview', 'mod_ose')),
            $mform->createElement('cancel'),
        ];
        $mform->registerNoSubmitButton('previewbutton');
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Contrôle : une variable que ce courriel ne connaît pas partirait telle quelle chez le
     * destinataire ; elle est refusée sur le champ qui l'emploie.
     *
     * @param array $data Données soumises.
     * @param array $files Fichiers.
     * @return array Erreurs.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        foreach (['subject', 'body'] as $field) {
            $unknown = mailer::unknown_placeholders($this->_customdata['type'], (string) ($data[$field] ?? ''));
            if ($unknown) {
                $errors[$field] = get_string('error:mailplaceholder', 'mod_ose', implode(', ', array_map(static function ($name) {
                    return '{' . $name . '}';
                }, $unknown)));
            }
        }
        return $errors;
    }
}
