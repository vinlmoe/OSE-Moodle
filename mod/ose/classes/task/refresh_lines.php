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

use mod_ose\local\declaration\line_store;

/**
 * Recalcule l'eqTD et l'état des lignes de déclaration d'une campagne quand ce qui les détermine
 * change (paramétrage enregistré, mise à niveau du module). Sans effet de bord : rejouée, elle
 * ne change rien de plus.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refresh_lines extends \core\task\adhoc_task {
    /**
     * Nom de la tâche.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:refreshlines', 'mod_ose');
    }

    /**
     * Exécution.
     */
    public function execute() {
        global $DB;

        $campaignid = (int) $this->get_custom_data()->campaignid;
        if (!$DB->record_exists('ose_campaign', ['id' => $campaignid])) {
            return;
        }
        $changed = line_store::refresh_campaign($campaignid);
        mtrace('mod_ose: ' . $changed . ' declaration line(s) recalculated in campaign ' . $campaignid . '.');
    }

    /**
     * Inscrit le recalcul d'une campagne qui a des lignes de déclaration.
     *
     * @param int $campaignid Campagne.
     */
    public static function queue(int $campaignid): void {
        global $DB;

        if (!$DB->record_exists('ose_line', ['campaignid' => $campaignid])) {
            return;
        }
        $task = new self();
        $task->set_custom_data(['campaignid' => $campaignid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }
}
