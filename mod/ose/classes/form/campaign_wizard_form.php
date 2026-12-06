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
use mod_ose\local\campaign_seeder;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Assistant de création d'une campagne : une page par étape, avec retour en arrière sans perte.
 *
 * Étape 1 : libellé et dates. Étape 2 : campagne reprise, barèmes et listes. Étape 3 :
 * référentiels. Étape 4 : données d'amorçage. Étape 5 : récapitulatif, puis création.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_wizard_form extends \moodleform {
    /** Nombre d'étapes de l'assistant. */
    const STEPS = 5;

    /** Étape du récapitulatif : ce qui va être créé et repris, avant la création. */
    const STEP_RECAP = 5;

    /**
     * Champs de l'étape courante.
     */
    protected function definition() {
        $mform = $this->_form;
        $step = $this->_customdata['step'];

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'step');
        $mform->setType('step', PARAM_INT);

        $mform->addElement('header', 'stepheader', get_string('wizardstep' . $step, 'mod_ose'));
        $mform->addElement('static', 'stepintro', '', get_string('wizardstep' . $step . '_desc', 'mod_ose'));

        if ($step === 1) {
            campaign_form::add_campaign_fields($mform);
        } else if ($step === self::STEP_RECAP) {
            // Le récapitulatif est affiché au-dessus du formulaire : ici, seulement la confirmation.
            $mform->addElement('hidden', 'previousid');
            $mform->setType('previousid', PARAM_INT);
        } else {
            if ($step === campaign_seeder::STEP_SETTINGS) {
                $previous = $this->_customdata['previous'];
                $mform->addElement('select', 'previousid', get_string('previouscampaign', 'mod_ose'), $previous);
                $mform->addHelpButton('previousid', 'previouscampaign', 'mod_ose');
            } else {
                // Les reprises des étapes suivantes se grisent sans campagne reprise : le choix
                // fait à l'étape 2 doit être connu de la page.
                $mform->addElement('hidden', 'previousid');
                $mform->setType('previousid', PARAM_INT);
            }
            $this->add_seed_options($step);
        }

        $buttons = [];
        if ($step > 1) {
            $buttons[] = $mform->createElement('submit', 'previousstep', get_string('wizardprevious', 'mod_ose'));
            // Revenir en arrière ne doit pas buter sur un champ obligatoire de l'étape quittée.
            $mform->registerNoSubmitButton('previousstep');
        }
        $label = $step < self::STEPS ? get_string('wizardnext', 'mod_ose') : get_string('wizardcreate', 'mod_ose');
        $buttons[] = $mform->createElement('submit', 'submitbutton', $label);
        $buttons[] = $mform->createElement('cancel');
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Cases à cocher des reprises d'une étape. Une reprise dont les données n'existent pas encore
     * dans le module n'est pas proposée : une case figée n'apprend rien à qui crée la campagne.
     *
     * @param int $step Étape.
     */
    private function add_seed_options(int $step): void {
        $mform = $this->_form;
        $shown = 0;
        foreach (campaign_seeder::options_for_step($step) as $key => $option) {
            if (!$option['available']) {
                continue;
            }
            $name = 'seed_' . $key;
            $mform->addElement('advcheckbox', $name, '', get_string('seed_' . $key, 'mod_ose'));
            $mform->setDefault($name, $option['default'] ? 1 : 0);
            $mform->disabledIf($name, 'previousid', 'eq', 0);
            $shown++;
        }
        if (!$shown && $step !== campaign_seeder::STEP_SETTINGS) {
            $mform->addElement('static', 'noseed', '', get_string('wizardnooption', 'mod_ose'));
        }
    }

    /**
     * Contrôle de l'étape courante.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ($this->_customdata['step'] === 1) {
            $errors += campaign_manager::validate($this->_customdata['oseid'], (object) $data);
        }
        return $errors;
    }
}
