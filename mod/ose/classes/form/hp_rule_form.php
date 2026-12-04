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

use mod_ose\local\connector\hp_classifier;
use mod_ose\local\connector\hp_rules;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Règle de classement des séances. Le bouton « Simuler » dit ce que la règle changerait avant
 * qu'elle ne soit enregistrée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hp_rule_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('hprulename', 'mod_ose'), ['maxlength' => 255, 'size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $effects = [];
        foreach (hp_classifier::EFFECTS as $effect) {
            $effects[$effect] = get_string('hpruleeffect_' . $effect, 'mod_ose');
        }
        $mform->addElement('select', 'effect', get_string('hpruleeffect', 'mod_ose'), $effects);
        $mform->addHelpButton('effect', 'hpruleeffect', 'mod_ose');

        $boxes = [];
        foreach (hp_classifier::FIELDS as $field) {
            $boxes[] = $mform->createElement('advcheckbox', $field, '', get_string('sourcefield:' . $field, 'mod_ose'));
        }
        $mform->addGroup($boxes, 'fields', get_string('hprulefields', 'mod_ose'), ' ', true);
        $mform->hideIf('fields', 'effect', 'eq', hp_classifier::EFFECT_PROMOTION);

        $mform->addElement('text', 'pattern', get_string('hprulepattern', 'mod_ose'), ['size' => 60]);
        $mform->setType('pattern', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('pattern', 'hprulepattern', 'mod_ose');

        $mform->addElement('text', 'value', get_string('hprulevalue', 'mod_ose'), ['maxlength' => 100, 'size' => 30]);
        $mform->setType('value', PARAM_TEXT);
        $mform->addHelpButton('value', 'hprulevalue', 'mod_ose');

        // Les trois champs suivants ne servent qu'à la règle de promotion.
        $mform->addElement('text', 'altvalue', get_string('hprulealtvalue', 'mod_ose'), ['maxlength' => 100, 'size' => 30]);
        $mform->setType('altvalue', PARAM_TEXT);
        $mform->addElement('text', 'scopetypes', get_string('hprulescopetypes', 'mod_ose'), ['maxlength' => 255, 'size' => 30]);
        $mform->setType('scopetypes', PARAM_TEXT);
        $mform->addElement('text', 'scopecursus', get_string('hprulescopecursus', 'mod_ose'), ['maxlength' => 255, 'size' => 30]);
        $mform->setType('scopecursus', PARAM_TEXT);
        foreach (['altvalue', 'scopetypes', 'scopecursus'] as $field) {
            $mform->hideIf($field, 'effect', 'neq', hp_classifier::EFFECT_PROMOTION);
        }

        $mform->addElement('advcheckbox', 'enabled', get_string('hpruleenabled', 'mod_ose'));
        $mform->setDefault('enabled', 1);

        $buttons = [
            $mform->createElement('submit', 'simulate', get_string('hprulesimulate', 'mod_ose')),
            $mform->createElement('submit', 'submitbutton', get_string('hprulesave', 'mod_ose')),
            $mform->createElement('cancel'),
        ];
        $mform->addGroup($buttons, 'buttonar', '', ' ', false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Contrôles : ceux du gestionnaire de règles, pour que l'écran et l'import disent la même chose.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array
     */
    public function validation($data, $files) {
        return parent::validation($data, $files) + hp_rules::validate($data);
    }
}
