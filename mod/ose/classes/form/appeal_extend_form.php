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
 * Prolongation d'un délai d'appel : nouvelle date, postérieure à la fin actuelle, et motif.
 *
 * Données attendues : current (fin actuelle du délai, ou maintenant si elle est passée).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class appeal_extend_form extends \moodleform {
    /**
     * Champs.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('date_time_selector', 'due', get_string('appealnewdue', 'mod_ose'));
        $mform->addElement('textarea', 'reason', get_string('reason', 'mod_ose'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addRule('reason', get_string('required'), 'required', null, 'client');
        $this->add_action_buttons(true, get_string('appealextend', 'mod_ose'));
    }

    /**
     * Contrôle : date postérieure à la fin actuelle, motif non vide.
     *
     * @param array $data Données.
     * @param array $files Fichiers.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ((int) ($data['due'] ?? 0) <= (int) $this->_customdata['current']) {
            $errors['due'] = get_string('error:appealextend', 'mod_ose');
        }
        if (trim((string) ($data['reason'] ?? '')) === '') {
            $errors['reason'] = get_string('required');
        }
        return $errors;
    }
}
