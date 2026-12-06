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

use mod_ose\local\declaration\line_rules;

/**
 * Une ligne de la déclaration, construite à partir des champs de sa rubrique dans le
 * paramétrage : ajout d'une ligne, ou correction depuis la page de détail.
 *
 * Les champs que l'agent ne peut pas modifier sont affichés figés. Le contrôle est celui de
 * line_rules::check, le même que pour la grille et l'import.
 *
 * Données attendues : rules (line_rules), line (ligne telle qu'enregistrée, ou ébauche pour un
 * ajout : rubric, origin, data, origdata), editable (champs modifiables), mode.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_line_form extends \moodleform {
    /** Préfixe des éléments : les identifiants de champ du paramétrage ne heurtent pas ceux du formulaire. */
    const PREFIX = 'f_';

    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        /** @var line_rules $rules */
        $rules = $this->_customdata['rules'];
        $line = $this->_customdata['line'];
        $editable = $this->_customdata['editable'];

        foreach (['id', 'campaignid', 'lineid', 'version', 'forecastonly'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        foreach (['rubric' => PARAM_ALPHANUMEXT, 'returnurl' => PARAM_LOCALURL] as $hidden => $type) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, $type);
        }

        $comment = $rules->comment_field((string) $line->rubric);
        $trainingfield = (string) $line->rubric === ($rules->settings->text('rubrique_formations') ?: 'formations')
            && \mod_ose\local\activity\training::types($rules->settings->content)
            ? ($rules->settings->text('champ_formation') ?: 'formation') : '';
        // Mission : le libellé rattache la ligne au catalogue (et à son justificatif) ; les missions
        // de la campagne sont proposées, la saisie reste libre.
        $missions = [];
        if ((string) $line->rubric === \mod_ose\local\prefill\line_builder::MISSIONS && !empty($line->campaignid)) {
            foreach (\mod_ose\local\activity\mission_manager::missions((int) $line->campaignid) as $mission) {
                $missions[] = (string) $mission->label;
            }
        }
        foreach ($rules->settings->rubric((string) $line->rubric)['fields'] as $field) {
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
            } else if ($field['id'] === $trainingfield) {
                // Intitulé de formation : les types du paramétrage sont proposés, la saisie reste libre.
                $mform->addElement('text', $name, $label, ['size' => 50, 'list' => 'ose-training-types']);
                $options = '';
                foreach (\mod_ose\local\activity\training::labels($rules->settings->content) as $value) {
                    $options .= \html_writer::tag('option', '', ['value' => $value]);
                }
                $mform->addElement('html', \html_writer::tag('datalist', $options, ['id' => 'ose-training-types']));
            } else if ($field['id'] === 'mission' && $missions) {
                $mform->addElement('text', $name, $label, ['size' => 50, 'list' => 'ose-missions']);
                $options = '';
                foreach ($missions as $value) {
                    $options .= \html_writer::tag('option', '', ['value' => $value]);
                }
                $mform->addElement('html', \html_writer::tag('datalist', $options, ['id' => 'ose-missions']));
            } else {
                $mform->addElement('text', $name, $label, ['size' => $field['type'] === 'text' ? 50 : 12]);
            }
            $mform->setType($name, PARAM_RAW_TRIMMED);
            if ($field['type'] === 'date') {
                $mform->addElement('static', $name . '_help', '', get_string('linedateformat', 'mod_ose'));
            }
            if (!in_array($field['id'], $editable, true)) {
                $mform->freeze($name);
            }
        }
        if ($comment !== '' && in_array($comment, $editable, true)) {
            $mform->addElement('static', 'commenthelp', '', get_string(line_rules::is_prefilled($line)
                ? 'linecommenthelp' : 'linecommenthelpadded', 'mod_ose'));
        }
        $this->add_action_buttons(true, get_string($this->_customdata['submitlabel'] ?? 'linesave', 'mod_ose'));
    }

    /**
     * Valeurs du formulaire, par champ du paramétrage.
     *
     * @param \stdClass $data Données soumises.
     * @param string[] $editable Champs à garder.
     * @return array Champ => valeur.
     */
    public static function values(\stdClass $data, array $editable): array {
        $values = [];
        foreach ($editable as $fieldid) {
            $name = self::PREFIX . $fieldid;
            if (property_exists($data, $name)) {
                $values[$fieldid] = (string) $data->$name;
            }
        }
        return $values;
    }

    /**
     * Valeurs d'une ligne à mettre dans le formulaire.
     *
     * @param array $data Champ => valeur.
     * @return array Élément => valeur.
     */
    public static function defaults(array $data): array {
        $defaults = [];
        foreach ($data as $fieldid => $value) {
            $defaults[self::PREFIX . $fieldid] = $value;
        }
        return $defaults;
    }

    /**
     * Rattache à leur champ les erreurs rendues à l'enregistrement (ligne modifiée ailleurs,
     * règle vérifiée sous verrou) ; une erreur qui ne vise aucun champ affiché va sous les boutons.
     *
     * @param string[] $errors Champ => message, « _line » pour la ligne entière.
     */
    public function set_errors(array $errors): void {
        $mform = $this->_form;
        foreach ($errors as $fieldid => $message) {
            $name = self::PREFIX . $fieldid;
            if ($fieldid === '_line' || !$mform->elementExists($name)) {
                $name = 'buttonar';
            }
            $current = $mform->getElementError($name);
            $mform->setElementError($name, $current ? $current . ' ' . $message : $message);
        }
    }

    /**
     * Contrôle : les règles de la déclaration, sans rien enregistrer.
     *
     * @param array $data Données soumises.
     * @param array $files Fichiers.
     * @return array Erreurs.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        /** @var line_rules $rules */
        $rules = $this->_customdata['rules'];
        $values = self::values((object) $data, $this->_customdata['editable']);
        if (!empty($this->_customdata['forced'])) {
            $values = $this->_customdata['forced'] + $values;
        }
        [, $checks] = $rules->check($this->_customdata['line'], $values, $this->_customdata['mode']);
        foreach ($checks as $fieldid => $message) {
            $name = $fieldid === '_line' ? 'buttonar' : self::PREFIX . $fieldid;
            $errors[$name] = $message;
        }
        return $errors;
    }
}
