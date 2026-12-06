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

use mod_ose\local\calc\decimal;
use mod_ose\local\verification\vocabulary;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Arbitrage manuel d'un agent (règles particulières P1 à P5). Les champs utiles dépendent du
 * type ; le motif est toujours obligatoire.
 *
 * Données : lines (ligne en vérification => libellé), rubrics, circuits.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class arbitration_form extends \moodleform {
    /** Types qui portent sur des lignes existantes. */
    const WITH_LINES = [vocabulary::ARBITRATION_SURCHARGE, vocabulary::ARBITRATION_CONVERT, vocabulary::ARBITRATION_REPLACE,
        vocabulary::ARBITRATION_RECLASS, vocabulary::ARBITRATION_FORCE];

    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata;

        $types = [];
        foreach (array_diff(vocabulary::ARBITRATIONS, vocabulary::ARBITRATIONS_RETIRED) as $type) {
            $types[$type] = get_string('arbitrationtype_' . $type, 'mod_ose');
        }
        // Jeton d'envoi : un formulaire renvoyé deux fois (double clic, retour du navigateur)
        // n'enregistre pas deux arbitrages.
        $mform->addElement('hidden', 'token');
        $mform->setType('token', PARAM_ALPHANUM);
        $mform->addElement('select', 'type', get_string('arbitrationtype', 'mod_ose'), $types);
        $mform->addHelpButton('type', 'arbitrationtype', 'mod_ose');

        $mform->addElement('header', 'lineshdr', get_string('arbitrationlines', 'mod_ose'));
        if ($custom['lines']) {
            foreach ($custom['lines'] as $verifid => $label) {
                $mform->addElement('advcheckbox', 'line_' . $verifid, '', $label);
            }
        } else {
            $mform->addElement('static', 'nolines', '', get_string('arbitrationnolines', 'mod_ose'));
        }

        $mform->addElement('header', 'valueshdr', get_string('arbitrationvalues', 'mod_ose'));
        $mform->setExpanded('valueshdr');
        $mform->addElement('select', 'rubric', get_string('verifrubric', 'mod_ose'), $custom['rubrics']);
        $mform->addElement('text', 'label', get_string('arbitrationlabel', 'mod_ose'), ['size' => 50]);
        $mform->setType('label', PARAM_TEXT);
        $mform->addElement('text', 'base', get_string('verifbase', 'mod_ose'), ['size' => 10]);
        $mform->setType('base', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('base', 'arbitrationbase', 'mod_ose');
        $mform->addElement('text', 'typevalue', get_string('veriftype', 'mod_ose'), ['size' => 40]);
        $mform->setType('typevalue', PARAM_TEXT);
        $mform->addHelpButton('typevalue', 'arbitrationtypevalue', 'mod_ose');
        $mform->addElement('select', 'forceaction', get_string('arbitrationforceaction', 'mod_ose'), [
            vocabulary::ACTION_VALIDATE => get_string('verifaction_' . vocabulary::ACTION_VALIDATE, 'mod_ose'),
            vocabulary::ACTION_REFUSE => get_string('verifaction_' . vocabulary::ACTION_REFUSE, 'mod_ose'),
        ]);
        $mform->addElement('select', 'circuit', get_string('verifcircuit', 'mod_ose'), $custom['circuits']);

        $mform->addElement('header', 'reasonhdr', get_string('verifreason', 'mod_ose'));
        $mform->setExpanded('reasonhdr');
        $mform->addElement('textarea', 'reason', get_string('verifreason', 'mod_ose'), ['rows' => 3, 'cols' => 70]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addRule('reason', null, 'required', null, 'client');
        $mform->addElement('advcheckbox', 'model', get_string('arbitrationmodel', 'mod_ose'));
        $mform->addHelpButton('model', 'arbitrationmodel', 'mod_ose');

        // Pièces justificatives : versées avec l'arbitrage, elles ne pourront plus être retirées.
        $mform->addElement('header', 'evidencehdr', get_string('arbitrationevidence', 'mod_ose'));
        $mform->setExpanded('evidencehdr');
        arbitration_evidence_form::add_fields($mform);

        $this->add_action_buttons(true, get_string('arbitrationrecord', 'mod_ose'));
    }

    /**
     * Lignes cochées.
     *
     * @param \stdClass|array $data Données.
     * @return int[]
     */
    public static function checked($data): array {
        $ids = [];
        foreach ((array) $data as $name => $value) {
            if (strpos((string) $name, 'line_') === 0 && $value) {
                $ids[] = (int) substr((string) $name, 5);
            }
        }
        return $ids;
    }

    /**
     * Contrôles propres à chaque type.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $type = (string) ($data['type'] ?? '');
        if (trim((string) ($data['reason'] ?? '')) === '') {
            $errors['reason'] = get_string('verifreasonrequired', 'mod_ose');
        }
        if (in_array($type, self::WITH_LINES, true) && !self::checked($data)) {
            $errors['type'] = get_string('arbitrationlinesrequired', 'mod_ose');
        }
        $base = trim((string) ($data['base'] ?? ''));
        $needsbase = [vocabulary::ARBITRATION_MANUAL, vocabulary::ARBITRATION_REPLACE, vocabulary::ARBITRATION_LEAVE,
            vocabulary::ARBITRATION_SURCHARGE];
        if (in_array($type, $needsbase, true) && ($base === '' || decimal::of($base) === null)) {
            $errors['base'] = get_string('verifbasenumber', 'mod_ose');
        }
        if ($type === vocabulary::ARBITRATION_CONVERT && trim((string) ($data['typevalue'] ?? '')) === '') {
            $errors['typevalue'] = get_string('required');
        }
        return $errors;
    }
}
