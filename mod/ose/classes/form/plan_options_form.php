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

use mod_ose\local\plan\plan_options;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Paramètres du prévisionnel amont : ce que voient les enseignants, ce qu'ils peuvent faire,
 * ce que valide la direction, d'où vient la proposition, à quoi il sert en fin d'année.
 *
 * Données attendues : rubrics (rubrique => libellé).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_options_form extends \moodleform {
    /**
     * Définition du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'campaignid');
        $mform->setType('campaignid', PARAM_INT);

        $mform->addElement('header', 'hdrshown', get_string('planopt_hdrshown', 'mod_ose'));
        $mform->setExpanded('hdrshown');
        $mform->addElement('textarea', 'instructions', get_string('planopt_instructions', 'mod_ose'), ['rows' => 5, 'cols' => 70]);
        $mform->setType('instructions', PARAM_TEXT);
        $mform->addHelpButton('instructions', 'planopt_instructions', 'mod_ose');
        $mform->addElement('date_time_selector', 'deadline', get_string('planopt_deadline', 'mod_ose'), ['optional' => true]);
        $mform->addHelpButton('deadline', 'planopt_deadline', 'mod_ose');
        $mform->addElement('advcheckbox', 'lockafterdeadline', get_string('planopt_lockafterdeadline', 'mod_ose'));
        $mform->disabledIf('lockafterdeadline', 'deadline[enabled]');
        $mform->addElement('advcheckbox', 'showeqtd', get_string('planopt_showeqtd', 'mod_ose'));

        $mform->addElement('header', 'hdrrights', get_string('planopt_hdrrights', 'mod_ose'));
        $mform->setExpanded('hdrrights');
        $rubrics = $mform->addElement(
            'autocomplete',
            'rubrics',
            get_string('planopt_rubrics', 'mod_ose'),
            $this->_customdata['rubrics'],
            ['multiple' => true, 'noselectionstring' => get_string('planopt_allrubrics', 'mod_ose')]
        );
        $mform->addHelpButton('rubrics', 'planopt_rubrics', 'mod_ose');
        $mform->addElement('advcheckbox', 'canadd', get_string('planopt_canadd', 'mod_ose'));
        $mform->addElement('advcheckbox', 'canedit', get_string('planopt_canedit', 'mod_ose'));
        $mform->addElement('advcheckbox', 'candelete', get_string('planopt_candelete', 'mod_ose'));

        $mform->addElement('header', 'hdrvalidation', get_string('planopt_hdrvalidation', 'mod_ose'));
        $mform->setExpanded('hdrvalidation');
        $mform->addElement('select', 'validation', get_string('planopt_validation', 'mod_ose'), [
            plan_options::VALIDATION_CHANGES => get_string('planopt_validation_changes', 'mod_ose'),
            plan_options::VALIDATION_ALL => get_string('planopt_validation_all', 'mod_ose'),
            plan_options::VALIDATION_NONE => get_string('planopt_validation_none', 'mod_ose'),
        ]);
        $mform->addHelpButton('validation', 'planopt_validation', 'mod_ose');

        $mform->addElement('header', 'hdrprefill', get_string('planopt_hdrprefill', 'mod_ose'));
        $mform->addElement('advcheckbox', 'prefillforecast', get_string('planopt_prefillforecast', 'mod_ose'));
        $mform->addElement('advcheckbox', 'prefillrecurring', get_string('planopt_prefillrecurring', 'mod_ose'));

        $mform->addElement('header', 'hdryearend', get_string('planopt_hdryearend', 'mod_ose'));
        $mform->addElement('advcheckbox', 'useinprefill', get_string('planopt_useinprefill', 'mod_ose'));
        $mform->addHelpButton('useinprefill', 'planopt_useinprefill', 'mod_ose');
        $mform->addElement('advcheckbox', 'flagmissing', get_string('planopt_flagmissing', 'mod_ose'));
        $mform->hideIf('flagmissing', 'useinprefill');

        $this->add_action_buttons();
    }
}
