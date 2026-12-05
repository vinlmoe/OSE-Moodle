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

use mod_ose\local\connector\these_connector;

/**
 * Réglages de campagne d'un connecteur qui lit un autre module : activités lues et, pour les
 * thèses, état minimal du dossier.
 *
 * Données attendues : connector (activity_connector).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_connector_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        /** @var \mod_ose\local\connector\activity_connector $connector */
        $connector = $this->_customdata['connector'];

        foreach (['id', 'campaignid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        $mform->addElement('hidden', 'connector');
        $mform->setType('connector', PARAM_ALPHA);

        $activities = $connector->activities();
        $select = $mform->addElement(
            'select',
            'activities',
            get_string('connectoractivitieschoice', 'mod_ose'),
            $activities,
            ['size' => min(12, max(4, count($activities)))]
        );
        $select->setMultiple(true);
        $mform->addHelpButton('activities', 'connectoractivitieschoice', 'mod_ose');

        if ($connector->name() === 'these') {
            $statuses = [];
            foreach (these_connector::MINSTATUSES as $status) {
                $statuses[$status] = get_string('theseminstatus_' . $status, 'mod_ose');
            }
            $mform->addElement('select', 'minstatus', get_string('theseminstatus', 'mod_ose'), $statuses);
            $mform->setDefault('minstatus', these_connector::DEFAULT_MINSTATUS);
            $mform->addHelpButton('minstatus', 'theseminstatus', 'mod_ose');
        }
        $this->add_action_buttons(true, get_string('savechanges'));
    }
}
