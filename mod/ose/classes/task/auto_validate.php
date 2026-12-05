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

use mod_ose\local\verification\verification_manager;

/**
 * Validation d'office d'une campagne, ou d'un agent : idempotente, elle peut être rejouée sans
 * revalider une ligne que le validateur a décidée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auto_validate extends \core\task\adhoc_task {
    /**
     * Nom de la tâche.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:autovalidate', 'mod_ose');
    }

    /**
     * Exécution.
     */
    public function execute() {
        global $DB;

        $data = $this->get_custom_data();
        $campaign = $DB->get_record('ose_campaign', ['id' => (int) $data->campaignid]);
        if (!$campaign || !verification_manager::writable($campaign)) {
            return;
        }
        if (!empty($data->agentid)) {
            verification_manager::refresh_agent((int) $campaign->id, (int) $data->agentid);
        } else {
            verification_manager::run_campaign((int) $campaign->id);
        }
    }
}
