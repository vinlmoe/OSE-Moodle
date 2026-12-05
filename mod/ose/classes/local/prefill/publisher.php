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

namespace mod_ose\local\prefill;

use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\declaration\line_store;
use mod_ose\local\department_manager;
use mod_ose\local\journal;
use mod_ose\local\notification\mailer;

/**
 * Publication des initiales et compléments après publication.
 *
 * La publication fige l'instantané initial de chaque agent (ose_line_initial) et crée sa copie
 * de travail (ose_line). Seule cette classe écrit dans ose_line_initial, et seulement à la
 * publication : aucune méthode ne permet de modifier ou de supprimer une ligne initiale (la
 * suppression d'une instance et l'effacement des données personnelles mis à part).
 *
 * Un agent n'est publié qu'une fois : un verrou par agent et un index unique sur
 * (campagne, agent) garantissent qu'une publication lancée deux fois en même temps ne crée
 * qu'une initiale et qu'un envoi.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class publisher {
    /** Tous les agents. */
    const SCOPE_ALL = 'all';
    /** Un département. */
    const SCOPE_DEPT = 'dept';
    /** Un agent. */
    const SCOPE_AGENT = 'agent';
    /** Périmètres. */
    const SCOPES = [self::SCOPE_ALL, self::SCOPE_DEPT, self::SCOPE_AGENT];

    /** Origine d'une ligne de travail : préremplissage publié. */
    const ORIGIN_PREFILL = 'prefill';
    /** Origine d'une ligne de travail : ajoutée par l'établissement après publication. */
    const ORIGIN_ESTABLISHMENT = 'establishment';

    /** États de campagne où l'on publie. */
    const CAMPAIGN_STATES = [campaign_manager::STATE_CONTROLE, campaign_manager::STATE_DECLARATION];

    /**
     * Agents déjà publiés.
     *
     * @param int $campaignid Campagne.
     * @return array Agent => vrai.
     */
    public static function published_agents(int $campaignid): array {
        global $DB;

        return array_fill_keys(array_map('intval', $DB->get_fieldset_select(
            'ose_publication',
            'agentid',
            'campaignid = ?',
            [$campaignid]
        )), true);
    }

    /**
     * Agents à publier dans un périmètre : inclus et pas encore publiés.
     *
     * @param int $campaignid Campagne.
     * @param string $scope Périmètre.
     * @param int $targetid Département ou agent selon le périmètre.
     * @return \stdClass[]
     */
    public static function targets(int $campaignid, string $scope, int $targetid = 0): array {
        global $DB;

        $where = 'a.campaignid = :campaignid AND a.included = 1 AND p.id IS NULL';
        $params = ['campaignid' => $campaignid];
        if ($scope === self::SCOPE_DEPT) {
            $where .= ' AND a.deptid = :deptid';
            $params['deptid'] = $targetid;
        } else if ($scope === self::SCOPE_AGENT) {
            $where .= ' AND a.id = :agentid';
            $params['agentid'] = $targetid;
        } else if ($scope !== self::SCOPE_ALL) {
            throw new \coding_exception('Unknown scope: ' . $scope);
        }
        return $DB->get_records_sql("SELECT a.*
                                       FROM {ose_agent} a
                                  LEFT JOIN {ose_publication} p ON p.campaignid = a.campaignid AND p.agentid = a.id
                                      WHERE $where
                                   ORDER BY a.lastname, a.firstname, a.id", $params);
    }

    /**
     * Ce que publierait un périmètre : agents, lignes, contrôles bloquants et destinataires en anomalie.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $scope Périmètre.
     * @param int $targetid Département ou agent.
     * @return \stdClass agents (\stdClass[]), lines (int), blocking (contrôles), recipients (agents en anomalie), errors.
     */
    public static function preview(\stdClass $campaign, string $scope, int $targetid = 0): \stdClass {
        global $DB;

        $agents = self::targets((int) $campaign->id, $scope, $targetid);
        $lines = 0;
        if ($agents) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($agents), SQL_PARAMS_NAMED);
            $lines = $DB->count_records_select(
                'ose_prefill_line',
                "campaignid = :campaignid AND agentid $insql",
                $params + ['campaignid' => $campaign->id]
            );
        }
        $checks = new controls($campaign);
        $blocking = $agents ? $checks->blocking(array_keys($agents)) : [];
        $recipients = $agents ? $checks->recipient_problems(array_keys($agents)) : [];
        $errors = [];
        if (!in_array($campaign->state, self::CAMPAIGN_STATES, true)) {
            $errors[] = get_string('error:publishstate', 'mod_ose');
        }
        $run = generator::latest((int) $campaign->id);
        if (!$run || $run->state !== generator::STATE_DONE) {
            $errors[] = get_string('error:publishnorun', 'mod_ose');
        }
        if (!$agents) {
            $errors[] = get_string('error:publishnoagent', 'mod_ose');
        }
        foreach ($blocking as $control) {
            $errors[] = get_string('error:publishblocked', 'mod_ose', $control->label);
        }
        if ($recipients) {
            $errors[] = get_string('error:publishrecipients', 'mod_ose', count($recipients));
        }
        return (object) ['agents' => $agents, 'lines' => $lines, 'blocking' => $blocking, 'recipients' => $recipients,
            'errors' => $errors, 'run' => $run];
    }

    /**
     * Publie un périmètre.
     *
     * Refusé tant qu'un contrôle bloquant ou une anomalie de destinataire subsiste dans le périmètre.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $scope Périmètre.
     * @param int $targetid Département ou agent.
     * @return \stdClass published (int), skipped (int).
     */
    public static function publish(\stdClass $campaign, string $scope, int $targetid = 0): \stdClass {
        global $USER;

        campaign_manager::require_not_closed($campaign);
        $preview = self::preview($campaign, $scope, $targetid);
        if ($preview->errors) {
            throw new \moodle_exception('error:publishrefused', 'mod_ose', '', implode(' ', $preview->errors));
        }
        $result = (object) ['published' => 0, 'skipped' => 0];
        foreach ($preview->agents as $agent) {
            if (self::publish_agent($campaign, $agent, $scope, (int) $preview->run->id)) {
                $result->published++;
            } else {
                $result->skipped++;
            }
        }
        if ($result->published) {
            journal::add(
                $campaign->oseid,
                $campaign->id,
                'initials_published',
                'campaign',
                $campaign->id,
                ['scope' => $scope, 'target' => $targetid, 'agents' => $result->published]
            );
            \mod_ose\event\initial_published::create([
                'objectid' => $campaign->id,
                'context' => campaign_manager::context((int) $campaign->oseid),
                'userid' => $USER->id,
                'other' => ['label' => $campaign->label, 'agents' => $result->published, 'scope' => $scope],
            ])->trigger();
            mailer::send_pending((int) $campaign->id);
        }
        return $result;
    }

    /**
     * Publie un agent, une seule fois.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param string $scope Périmètre de la publication.
     * @param int $runid Génération publiée.
     * @return bool Vrai si l'agent vient d'être publié ; faux s'il l'était déjà ou l'est en ce moment.
     */
    private static function publish_agent(\stdClass $campaign, \stdClass $agent, string $scope, int $runid): bool {
        global $DB, $USER;

        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_prefill')->get_lock('ose_publish_' . $agent->id, 5);
        if (!$lock) {
            return false;
        }
        try {
            if ($DB->record_exists('ose_publication', ['campaignid' => $campaign->id, 'agentid' => $agent->id])) {
                return false;
            }
            $now = time();
            $transaction = $DB->start_delegated_transaction();
            try {
                $publicationid = $DB->insert_record('ose_publication', (object) ['campaignid' => $campaign->id,
                    'agentid' => $agent->id, 'runid' => $runid, 'scope' => $scope, 'linecount' => 0, 'userid' => $USER->id,
                    'timepublished' => $now]);
                $count = 0;
                $lines = $DB->get_recordset(
                    'ose_prefill_line',
                    ['campaignid' => $campaign->id, 'agentid' => $agent->id],
                    'rubric, ref'
                );
                $rules = new line_rules(new settings((int) $campaign->id));
                foreach ($lines as $line) {
                    $initialid = self::freeze($publicationid, $line, $now);
                    line_store::insert($rules, $agent, ['rubric' => $line->rubric, 'ref' => $line->ref,
                        'origin' => self::ORIGIN_PREFILL, 'initialid' => $initialid, 'runid' => $runid, 'data' => $line->data,
                        'flags' => $line->flags], (int) $USER->id, $now);
                    $count++;
                }
                $lines->close();
                $DB->set_field('ose_publication', 'linecount', $count, ['id' => $publicationid]);
                declaration_manager::create((int) $campaign->id, (int) $agent->id, (int) $USER->id, $now);
                self::queue_mails($campaign, $agent, mailer::TYPE_PUBLISHED, (int) $agent->id, true);
                // Les résultats initial et déclaré partent de l'instantané qui vient d'être figé.
                \mod_ose\local\calc\result_store::refresh_agent(
                    (int) $campaign->id,
                    (int) $agent->id,
                    [\mod_ose\local\calc\campaign_calculator::KIND_INITIAL, \mod_ose\local\calc\campaign_calculator::KIND_DECLARED]
                );
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                // Une autre publication du même agent passée entre-temps est arrêtée par l'index unique.
                $transaction->rollback($e);
            }
            return true;
        } catch (\dml_write_exception $e) {
            return false;
        } finally {
            $lock->release();
        }
    }

    /**
     * Fige une ligne de l'instantané initial. Seule écriture possible dans ose_line_initial.
     *
     * @param int $publicationid Publication.
     * @param \stdClass $line Ligne préremplie.
     * @param int $now Instant de la publication.
     * @return int Identifiant de la ligne initiale.
     */
    private static function freeze(int $publicationid, \stdClass $line, int $now): int {
        global $DB;

        return $DB->insert_record('ose_line_initial', (object) ['campaignid' => $line->campaignid,
            'agentid' => $line->agentid, 'publicationid' => $publicationid, 'rubric' => $line->rubric, 'ref' => $line->ref,
            'origin' => $line->origin, 'data' => $line->data, 'eqtd' => $line->eqtd, 'flags' => $line->flags,
            'timecreated' => $now]);
    }

    /**
     * Lignes initiales d'un agent, en lecture seule.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return \stdClass[]
     */
    public static function initial_lines(int $campaignid, int $agentid): array {
        global $DB;

        return $DB->get_records('ose_line_initial', ['campaignid' => $campaignid, 'agentid' => $agentid], 'rubric, ref');
    }

    /**
     * Met en file le courriel à l'agent et, pour une publication, la copie aux responsables de son département.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param string $type Type de courriel.
     * @param int $refkey Ce qui rend l'envoi unique.
     * @param bool $copy Vrai pour adresser une copie aux responsables.
     */
    private static function queue_mails(\stdClass $campaign, \stdClass $agent, string $type, int $refkey, bool $copy): void {
        if ($agent->userid) {
            mailer::queue($campaign, $type, 0, (int) $agent->userid, $refkey);
        }
        if ($copy && $agent->deptid) {
            foreach (department_manager::heads((int) $agent->deptid) as $userid) {
                if ($userid !== (int) $agent->userid) {
                    mailer::queue($campaign, mailer::TYPE_PUBLISHEDCOPY, 0, $userid, (int) $agent->id);
                }
            }
        }
    }

    /**
     * Complément après publication : les lignes nouvelles d'un agent publié rejoignent sa copie de
     * travail, marquées « ajoutées par l'établissement », sans toucher à ses autres lignes.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $run Génération.
     * @return int Nombre de lignes ajoutées.
     */
    public static function complement(\stdClass $campaign, \stdClass $run): int {
        global $DB, $USER;

        $rules = new line_rules(new settings((int) $campaign->id));
        // Un document réimporté ne réécrit ni ne double une ligne publiée : le changement est consigné pour l'agent.
        $absorbed = array_flip(source_changes::detect($campaign, $run, $rules));
        $records = $DB->get_recordset_sql("SELECT pl.*
                                             FROM {ose_prefill_line} pl
                                             JOIN {ose_publication} p ON p.campaignid = pl.campaignid AND p.agentid = pl.agentid
                                        LEFT JOIN {ose_line} l ON l.campaignid = pl.campaignid AND l.ref = pl.ref
                                            WHERE pl.campaignid = :campaignid AND l.id IS NULL
                                         ORDER BY pl.agentid, pl.id", ['campaignid' => $campaign->id]);
        $now = time();
        $added = [];
        $agents = [];
        foreach ($records as $line) {
            if (isset($absorbed[$line->ref])) {
                continue;
            }
            $agents[$line->agentid] = $agents[$line->agentid] ?? $DB->get_record('ose_agent', ['id' => $line->agentid]);
            if (!$agents[$line->agentid]) {
                continue;
            }
            $inserted = line_store::insert(
                $rules,
                $agents[$line->agentid],
                ['rubric' => $line->rubric, 'ref' => $line->ref,
                'origin' => self::ORIGIN_ESTABLISHMENT, 'runid' => $run->id, 'data' => $line->data, 'flags' => $line->flags],
                (int) $USER->id,
                $now
            );
            line_store::history(null, $inserted, 'add', (int) $USER->id, $now);
            $added[(int) $line->agentid] = ($added[(int) $line->agentid] ?? 0) + 1;
        }
        $records->close();
        foreach ($added as $agentid => $count) {
            $agent = $DB->get_record('ose_agent', ['id' => $agentid]);
            if (!$agent) {
                continue;
            }
            \mod_ose\local\calc\result_store::refresh_agent(
                (int) $campaign->id,
                (int) $agentid,
                [\mod_ose\local\calc\campaign_calculator::KIND_DECLARED]
            );
            self::queue_mails($campaign, $agent, mailer::TYPE_COMPLEMENT, (int) $run->id, false);
            journal::add($campaign->oseid, $campaign->id, 'complement_added', 'agent', $agentid, ['lines' => $count,
                'runid' => (int) $run->id]);
            \mod_ose\event\complement_added::create([
                'objectid' => $campaign->id,
                'context' => campaign_manager::context((int) $campaign->oseid),
                'other' => ['label' => $campaign->label, 'agentid' => $agentid, 'lines' => $count],
            ])->trigger();
        }
        return array_sum($added);
    }
}
