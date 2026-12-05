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

namespace mod_ose\task;

/**
 * Préparation d'un export volumineux (bilan, extrait ou archive CNECA) en tâche de fond.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_export extends \core\task\adhoc_task {
    /**
     * Nom de la tâche.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:generateexport', 'mod_ose');
    }

    /**
     * Exécution.
     */
    public function execute() {
        global $DB;

        $data = $this->get_custom_data();
        if ($DB->record_exists('ose_export', ['id' => (int) $data->exportid])) {
            \mod_ose\local\output\export_manager::run((int) $data->exportid);
        }
    }
}
