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

use mod_ose\local\plan\plan_manager;

/**
 * Ligne du prévisionnel amont : les champs de la rubrique, sans réalisation ni prévisionnel de
 * l'année suivante.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_line_form extends \moodleform {
    /** Préfixe des champs de la rubrique. */
    const PREFIX = 'f_';

    /**
     * Définition du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        $rules = $this->_customdata['rules'];
        $rubricid = $this->_customdata['rubric'];

        foreach (['id', 'campaignid', 'lineid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('hidden', 'rubric');
        $mform->setType('rubric', PARAM_ALPHANUMEXT);
        // Version de la ligne affichée : un envoi sur une ligne changée entre-temps est refusé.
        $mform->addElement('hidden', 'stamp');
        $mform->setType('stamp', PARAM_ALPHANUM);

        $comment = $rules->comment_field($rubricid);
        foreach (plan_manager::fields($rules, $rubricid) as $field) {
            $name = self::PREFIX . $field['id'];
            $label = format_string($field['label']);
            if ($field['type'] === 'list') {
                $options = ['' => get_string('choosedots')];
                foreach ($rules->settings->list((string) $field['list']) as $value) {
                    $options[$value] = $value;
                }
                $mform->addElement('select', $name, $label, $options);
            } else if ($field['id'] === $comment) {
                $mform->addElement('textarea', $name, $label, ['rows' => 3, 'cols' => 60]);
            } else {
                $mform->addElement('text', $name, $label, ['size' => $field['type'] === 'text' ? 50 : 12]);
            }
            $mform->setType($name, PARAM_RAW_TRIMMED);
            if ($field['type'] === 'date') {
                $mform->addElement('static', $name . '_help', '', get_string('linedateformat', 'mod_ose'));
            }
        }
        $this->add_action_buttons(true, get_string('linesave', 'mod_ose'));
    }

    /**
     * Valeurs saisies, par champ.
     *
     * @param \stdClass $data Données du formulaire.
     * @return array
     */
    public static function values(\stdClass $data): array {
        $values = [];
        foreach ((array) $data as $name => $value) {
            if (strpos($name, self::PREFIX) === 0) {
                $values[substr($name, strlen(self::PREFIX))] = (string) $value;
            }
        }
        return $values;
    }

    /**
     * Valeurs par défaut du formulaire.
     *
     * @param array $data Champ => valeur.
     * @return array
     */
    public static function defaults(array $data): array {
        $defaults = [];
        foreach ($data as $fieldid => $value) {
            $defaults[self::PREFIX . $fieldid] = $value;
        }
        return $defaults;
    }

    /**
     * Contrôles : ceux du prévisionnel.
     *
     * @param array $data Données.
     * @param array $files Fichiers.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        [, $checks] = plan_manager::check($this->_customdata['rules'], $this->_customdata['rubric'], self::values((object) $data));
        foreach ($checks as $fieldid => $message) {
            $errors[$fieldid === '_line' ? 'buttonar' : self::PREFIX . $fieldid] = $message;
        }
        return $errors;
    }
}
