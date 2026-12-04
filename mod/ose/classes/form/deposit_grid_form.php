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

/**
 * Grille de saisie en ligne d'une source : un tableau, une ligne par élément. Le tableau
 * lui-même est rendu par le gabarit mod_ose/deposit_grid et lu par la page ; ce formulaire
 * porte la clé de session, les pièces jointes et les boutons. Sans JavaScript.
 *
 * Le premier bouton est « Enregistrer et vérifier » : la touche Entrée dans une cellule ne
 * dépose donc jamais rien.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deposit_grid_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata;

        $mform->addElement('html', $custom['table']);
        foreach (['gridstart', 'gridexisting', 'gridshown', 'extra'] as $name) {
            $mform->addElement('hidden', $name, $custom[$name] ?? 0);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'gridbase', $custom['gridbase'] ?? '');
        $mform->setType('gridbase', PARAM_ALPHANUM);

        $secondary = ['customclassoverride' => 'btn-secondary'];
        $buttons = [
            $mform->createElement('submit', 'savecheck', get_string('gridsavecheck', 'mod_ose')),
            $mform->createElement('submit', 'addrows', get_string('gridadd', 'mod_ose'), null, null, $secondary),
        ];
        $pages = (int) ($custom['pages'] ?? 1);
        if ($pages > 1) {
            // Changer de page enregistre d'abord ce qui a été saisi sur celle-ci.
            $page = (int) $custom['page'];
            $buttons[] = $mform->createElement('static', 'gridpage', '', get_string(
                'gridpageof',
                'mod_ose',
                (object) ['page' => $page + 1, 'pages' => $pages]
            ));
            if ($page > 0) {
                $buttons[] = $mform->createElement(
                    'submit',
                    'gotoprev',
                    get_string('gridprevious', 'mod_ose'),
                    null,
                    null,
                    $secondary
                );
            }
            if ($page < $pages - 1) {
                $buttons[] = $mform->createElement(
                    'submit',
                    'gotonext',
                    get_string('gridnext', 'mod_ose'),
                    null,
                    null,
                    $secondary
                );
            }
        }
        $mform->addGroup($buttons, 'gridactions', '', [' '], false);

        $label = get_string('depositattachments', 'mod_ose');
        $mform->addElement('filemanager', 'attachments', $label, null, deposit_form::attachment_options());
        $mform->addHelpButton('attachments', 'depositattachments', 'mod_ose');

        $buttons = [
            $mform->createElement('submit', 'submitbutton', get_string('gridsubmit', 'mod_ose')),
        ];
        if (!empty($custom['hasdraft'])) {
            $buttons[] = $mform->createElement(
                'submit',
                'discard',
                get_string('griddiscard', 'mod_ose'),
                null,
                null,
                $secondary
            );
        }
        $buttons[] = $mform->createElement('cancel');
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
    }
}
