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

use mod_ose\local\campaign_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Libellé, dates et échéances d'une campagne existante.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'campaignid');
        $mform->setType('campaignid', PARAM_INT);
        $mform->addElement('hidden', 'returnurl');
        $mform->setType('returnurl', PARAM_LOCALURL);

        self::add_campaign_fields($mform);

        $this->add_action_buttons();
    }

    /**
     * Champs communs à la modification d'une campagne et à la première étape de l'assistant.
     *
     * @param \MoodleQuickForm $mform Formulaire.
     */
    public static function add_campaign_fields(\MoodleQuickForm $mform): void {
        $mform->addElement('text', 'label', get_string('campaignlabel', 'mod_ose'), ['size' => 20]);
        $mform->setType('label', PARAM_TEXT);
        $mform->addRule('label', null, 'required', null, 'client');
        $mform->addRule('label', get_string('maximumchars', '', 100), 'maxlength', 100, 'client');
        $mform->addHelpButton('label', 'campaignlabel', 'mod_ose');

        $mform->addElement('date_selector', 'startdate', get_string('campaignstartdate', 'mod_ose'));
        $mform->addElement('date_selector', 'enddate', get_string('campaignenddate', 'mod_ose'));

        foreach (['sourcesdue', 'declarationsdue', 'verificationdue'] as $field) {
            $mform->addElement('date_selector', $field, get_string($field, 'mod_ose'), ['optional' => true]);
        }
    }

    /**
     * Contrôle du libellé et des dates.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $oseid = $this->_customdata['oseid'];
        return $errors + campaign_manager::validate($oseid, (object) $data, (int) ($data['campaignid'] ?? 0));
    }
}
