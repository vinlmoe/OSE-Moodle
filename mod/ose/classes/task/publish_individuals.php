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

use mod_ose\local\campaign_manager;
use mod_ose\local\output\individual;

/**
 * Mise à disposition des OSE individuels en tâche de fond, quand l'établissement compte plus
 * d'agents que le seuil des traitements différés (« seuil_export_differe ») : chaque agent
 * demande le calcul de son jeu validé, trop long pour une requête web.
 *
 * La tâche est reprenable : une mise à disposition est unique par agent et par version des
 * chiffres, et s'écrit avec ses courriels sous le verrou de l'agent (individual::publish()).
 * Relancée après une panne, elle ne fait que les agents qui restent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class publish_individuals extends \core\task\adhoc_task {
    /**
     * Nom de la tâche.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:publishindividuals', 'mod_ose');
    }

    /**
     * Exécution.
     */
    public function execute() {
        global $DB;

        $data = $this->get_custom_data();
        $campaign = $DB->get_record('ose_campaign', ['id' => (int) $data->campaignid]);
        // Campagne supprimée, revenue en arrière ou clôturée depuis la demande : il n'y a plus
        // rien à mettre à disposition, et réessayer n'y changerait rien.
        if (
            !$campaign || !in_array($campaign->state, individual::STATES, true)
                || $campaign->state === campaign_manager::STATE_CLOTUREE
        ) {
            return;
        }
        $agents = individual::publishable((int) $campaign->id, (int) $data->deptid);
        $count = individual::publish($campaign, $agents, (int) $data->userid);
        mtrace(get_string('individualpublished', 'mod_ose', $count));
        \mod_ose\local\notification\mailer::send_pending((int) $campaign->id);
    }

    /**
     * Demande la mise à disposition en tâche de fond ; une demande identique encore en attente
     * n'est pas dupliquée.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour l'établissement.
     * @param int $userid Auteur.
     */
    public static function queue(\stdClass $campaign, int $deptid, int $userid): void {
        $task = new self();
        $task->set_custom_data(['campaignid' => (int) $campaign->id, 'deptid' => $deptid, 'userid' => $userid]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task, true);
    }
}
