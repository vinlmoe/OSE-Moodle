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

use mod_ose\local\activity\training;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\record\record_manager;

/**
 * Une entrée du dossier permanent : les champs de sa rubrique et, pour une rubrique sans champ
 * date (une expertise), sa période ; sans date de fin, l'entrée est en cours et vaut chaque année.
 *
 * Données attendues : settings, rubric.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_form extends \moodleform {
    /** Préfixe des champs de la rubrique. */
    const PREFIX = 'f_';

    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        /** @var \mod_ose\local\prefill\settings $settings */
        $settings = $this->_customdata['settings'];
        $rubricid = (string) $this->_customdata['rubric'];

        // stamp : date de dernière modification lue à l'affichage, pour refuser d'écraser une mise à
        // jour faite entre-temps.
        foreach (['id', 'campaignid', 'agentid', 'recordid', 'stamp'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('hidden', 'rubric');
        $mform->setType('rubric', PARAM_ALPHANUMEXT);

        $comment = (new line_rules($settings))->comment_field($rubricid);
        $trainingfield = $rubricid === ($settings->text('rubrique_formations') ?: 'formations')
            && training::types($settings->content) ? ($settings->text('champ_formation') ?: 'formation') : '';
        $datefield = record_manager::date_field($settings, $rubricid);
        foreach ($settings->rubric($rubricid)['fields'] as $field) {
            $name = self::PREFIX . $field['id'];
            $label = format_string($field['label']);
            if ($field['type'] === 'list') {
                $options = ['' => get_string('choosedots')];
                foreach ($settings->list((string) $field['list']) as $value) {
                    $options[$value] = $value;
                }
                $mform->addElement('select', $name, $label, $options);
            } else if ($field['id'] === $comment) {
                $mform->addElement('textarea', $name, $label, ['rows' => 3, 'cols' => 60]);
            } else if ($field['id'] === $trainingfield) {
                $mform->addElement('text', $name, $label, ['size' => 50, 'list' => 'ose-training-types']);
                $options = '';
                foreach (training::labels($settings->content) as $value) {
                    $options .= \html_writer::tag('option', '', ['value' => $value]);
                }
                $mform->addElement('html', \html_writer::tag('datalist', $options, ['id' => 'ose-training-types']));
            } else {
                $mform->addElement('text', $name, $label, ['size' => $field['type'] === 'text' ? 50 : 12]);
            }
            $mform->setType($name, PARAM_RAW_TRIMMED);
            if ($field['type'] === 'date') {
                $mform->addElement('static', $name . '_help', '', get_string('linedateformat', 'mod_ose'));
            }
            if ($field['id'] === $datefield) {
                $mform->addRule($name, get_string('required'), 'required', null, 'client');
            }
        }
        if ($datefield === '') {
            $mform->addElement('date_selector', 'startdate', get_string('recordstart', 'mod_ose'));
            $mform->addElement('date_selector', 'enddate', get_string('recordend', 'mod_ose'), ['optional' => true]);
            $mform->addElement('static', 'periodhelp', '', get_string('recordperiod_help', 'mod_ose'));
        }
        $this->add_action_buttons(true, get_string('recordsave', 'mod_ose'));
    }

    /**
     * Valeurs des champs de la rubrique.
     *
     * @param \stdClass|array $data Données soumises.
     * @return array Champ => valeur.
     */
    public static function values($data): array {
        $values = [];
        foreach ((array) $data as $name => $value) {
            if (strpos($name, self::PREFIX) === 0) {
                $values[substr($name, strlen(self::PREFIX))] = (string) $value;
            }
        }
        return $values;
    }

    /**
     * Valeurs d'une entrée à mettre dans le formulaire.
     *
     * @param \stdClass $record Entrée.
     * @return array
     */
    public static function defaults(\stdClass $record): array {
        $defaults = ['startdate' => (int) $record->startdate, 'enddate' => (int) $record->enddate];
        foreach ((array) json_decode((string) $record->data, true) as $fieldid => $value) {
            $defaults[self::PREFIX . $fieldid] = $value;
        }
        return $defaults;
    }

    /**
     * Contrôle : celui de record_manager::check.
     *
     * @param array $data Données soumises.
     * @param array $files Fichiers.
     * @return array Erreurs.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        [, , , $checks] = record_manager::check(
            $this->_customdata['settings'],
            (string) $this->_customdata['rubric'],
            self::values($data),
            (int) ($data['startdate'] ?? 0),
            (int) ($data['enddate'] ?? 0)
        );
        $labels = [];
        foreach ($this->_customdata['settings']->rubric((string) $this->_customdata['rubric'])['fields'] ?? [] as $field) {
            $labels[$field['id']] = format_string($field['label']);
        }
        foreach ($checks as $fieldid => $key) {
            $name = $fieldid === '_period' ? 'enddate' : ($fieldid === '_line' ? 'buttonar' : self::PREFIX . $fieldid);
            $errors[$name] = get_string($key, 'mod_ose', $labels[$fieldid] ?? '');
        }
        return $errors;
    }
}
