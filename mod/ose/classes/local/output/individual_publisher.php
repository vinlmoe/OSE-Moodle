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

namespace mod_ose\local\output;

use mod_ose\local\journal;

/**
 * Mise à disposition des OSE individuels en tâche de fond : le calcul et la notification de
 * chaque agent ne tiennent pas dans le délai d'une requête HTTP pour tout un établissement.
 *
 * Chaque mise à disposition est enregistrée (ose_publish_run) avec son avancement : l'agent
 * traité en dernier, le nombre d'OSE mis à disposition. Chaque agent est traité dans sa propre
 * transaction, qui fait aussi avancer la position : après une panne, la tâche reprend à l'agent
 * suivant. Rejouer un agent ne republie rien (individual::publish() ignore une version des
 * chiffres déjà mise à disposition) : ni mise à disposition ni courriel en double.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class individual_publisher {
    /** En attente de la tâche. */
    const STATE_QUEUED = 'queued';
    /** En cours. */
    const STATE_RUNNING = 'running';
    /** Terminée. */
    const STATE_DONE = 'done';
    /** En échec : la tâche sera rejouée. */
    const STATE_FAILED = 'failed';

    /** @var int Agents traités par passage avant d'enregistrer l'avancement. */
    public static $chunksize = 50;

    /**
     * Dernière mise à disposition d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass|null
     */
    public static function latest(int $campaignid): ?\stdClass {
        global $DB;

        $runs = $DB->get_records('ose_publish_run', ['campaignid' => $campaignid], 'id DESC', '*', 0, 1);
        return $runs ? reset($runs) : null;
    }

    /**
     * Une mise à disposition attend-elle ou tourne-t-elle ?
     *
     * @param int $campaignid Campagne.
     * @return bool
     */
    public static function is_active(int $campaignid): bool {
        $run = self::latest($campaignid);
        return $run && in_array($run->state, [self::STATE_QUEUED, self::STATE_RUNNING, self::STATE_FAILED], true);
    }

    /**
     * Met en file la mise à disposition des OSE d'un département ou de l'établissement. Une mise
     * à disposition qui n'a pas abouti est relancée plutôt que doublée.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour tous.
     * @param int $userid Qui la lance.
     * @return \stdClass La mise à disposition.
     */
    public static function queue(\stdClass $campaign, int $deptid, int $userid): \stdClass {
        global $DB;

        if (!in_array($campaign->state, individual::STATES, true)) {
            throw new \moodle_exception('error:individualstate', 'mod_ose');
        }
        $run = self::latest((int) $campaign->id);
        if (!$run || $run->state === self::STATE_DONE) {
            $now = time();
            $run = (object) ['campaignid' => $campaign->id, 'deptid' => $deptid, 'state' => self::STATE_QUEUED,
                'total' => count(individual::publishable((int) $campaign->id, $deptid)), 'position' => 0, 'published' => 0,
                'message' => '', 'timecreated' => $now, 'timestarted' => 0, 'timefinished' => 0, 'timemodified' => $now];
            $run->id = $DB->insert_record('ose_publish_run', $run);
            journal::add(
                $campaign->oseid,
                $campaign->id,
                'individual_publish_queued',
                'publish_run',
                $run->id,
                ['deptid' => $deptid]
            );
        }
        $task = new \mod_ose\task\publish_individuals();
        $task->set_custom_data(['runid' => (int) $run->id, 'userid' => $userid]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task, true);
        return $run;
    }

    /**
     * Traite une mise à disposition jusqu'au bout, par paquets d'agents.
     *
     * @param int $runid Mise à disposition.
     * @param int $userid Auteur, inscrit sur chaque OSE mis à disposition.
     * @return bool Faux si une autre exécution la tient déjà.
     */
    public static function process(int $runid, int $userid): bool {
        global $DB;

        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_publish')->get_lock('ose_publish_' . $runid, 0);
        if (!$lock) {
            return false;
        }
        try {
            $run = $DB->get_record('ose_publish_run', ['id' => $runid], '*', MUST_EXIST);
            if ($run->state === self::STATE_DONE) {
                return true;
            }
            $campaign = $DB->get_record('ose_campaign', ['id' => $run->campaignid], '*', MUST_EXIST);
            $DB->update_record('ose_publish_run', (object) ['id' => $run->id, 'state' => self::STATE_RUNNING,
                'timestarted' => $run->timestarted ?: time(), 'message' => '', 'timemodified' => time()]);
            while (true) {
                $run = $DB->get_record('ose_publish_run', ['id' => $runid], '*', MUST_EXIST);
                $agents = array_filter(
                    individual::publishable((int) $campaign->id, (int) $run->deptid),
                    static function (\stdClass $agent) use ($run): bool {
                        return (int) $agent->id > (int) $run->position;
                    }
                );
                if (!$agents) {
                    break;
                }
                uasort($agents, static function (\stdClass $a, \stdClass $b): int {
                    return (int) $a->id <=> (int) $b->id;
                });
                foreach (array_slice($agents, 0, self::$chunksize, true) as $agent) {
                    // L'OSE de l'agent et l'avancement sont écrits ensemble : une panne entre
                    // deux agents ne fait ni perdre ni rejouer une mise à disposition.
                    $transaction = $DB->start_delegated_transaction();
                    $count = individual::publish($campaign, [$agent], $userid);
                    $DB->execute(
                        'UPDATE {ose_publish_run} SET position = :position, published = published + :count,
                                timemodified = :now WHERE id = :id',
                        ['position' => $agent->id, 'count' => $count, 'now' => time(), 'id' => $runid]
                    );
                    $transaction->allow_commit();
                }
            }
            $DB->update_record('ose_publish_run', (object) ['id' => $runid, 'state' => self::STATE_DONE,
                'timefinished' => time(), 'timemodified' => time()]);
            // Les courriels mis en file partent maintenant ; un échec reste à renvoyer.
            \mod_ose\local\notification\mailer::send_pending((int) $campaign->id);
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Note l'échec d'une mise à disposition ; la tâche sera rejouée par Moodle.
     *
     * @param int $runid Mise à disposition.
     * @param string $message Message.
     */
    public static function failed(int $runid, string $message): void {
        global $DB;

        $DB->update_record('ose_publish_run', (object) ['id' => $runid, 'state' => self::STATE_FAILED,
            'message' => \core_text::substr($message, 0, 1000), 'timemodified' => time()]);
    }
}
