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

use mod_ose\local\output\export_manager;

/**
 * Nettoyage des exports : un export resté en attente ou en cours au-delà du délai réglé est
 * déclaré échoué (sa tâche s'est arrêtée sans le terminer), puis les exports anciens sont
 * supprimés avec leur fichier. Rejouée après une panne, la tâche ne fait que ce qui reste.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purge_exports extends \core\task\scheduled_task {
    /**
     * Nom de la tâche.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:purgeexports', 'mod_ose');
    }

    /**
     * Exécution.
     */
    public function execute() {
        $now = time();
        $failed = export_manager::fail_stale($now);
        $purged = export_manager::purge($now);
        mtrace("mod_ose: {$failed} stale export(s) marked as failed, {$purged} old export(s) purged.");
    }
}
