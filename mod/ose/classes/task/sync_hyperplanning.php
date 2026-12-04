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

use mod_ose\local\connector\sync_manager;

/**
 * Synchronisation planifiée du connecteur « hyperplanning » pour les campagnes en cours de collecte ou
 * de contrôle. La tâche se désactive dans l'administration du site ; elle ne fait rien tant
 * que le connecteur n'est pas réglé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_hyperplanning extends \core\task\scheduled_task {
    /**
     * Nom de la tâche.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:synchyperplanning', 'mod_ose');
    }

    /**
     * Exécution : une réponse déjà traduite en lot ne crée pas de second lot.
     */
    public function execute() {
        foreach (sync_manager::run_scheduled('hyperplanning') as $line) {
            mtrace('mod_ose: ' . $line);
        }
    }
}
