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

namespace mod_ose\local\activity;

use mod_ose\local\campaign_manager;
use mod_ose\local\prefill\run_context;

/**
 * Missions d'une campagne : catalogue (libellé, eqTD par défaut, description) et affectations
 * aux agents (eqTD accordés, commentaire). Le connecteur interne « missions » en tire un lot de
 * source C5 ; rien n'est écrit dans les déclarations.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mission_manager {
    /**
     * Missions d'une campagne, dans l'ordre.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function missions(int $campaignid): array {
        global $DB;
        return $DB->get_records('ose_mission', ['campaignid' => $campaignid], 'sortorder ASC, id ASC');
    }

    /**
     * Enregistre une mission (ajout si id est vide).
     *
     * @param \stdClass $campaign Campagne.
     * @param array $data label, eqtd (texte ou nombre, vide pour aucun), description, id.
     * @param int $userid Auteur.
     * @return int Identifiant.
     */
    public static function save_mission(\stdClass $campaign, array $data, int $userid): int {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $label = trim((string) ($data['label'] ?? ''));
        if ($label === '') {
            throw new \moodle_exception('error:missionlabel', 'mod_ose');
        }
        $now = time();
        $record = (object) ['campaignid' => $campaign->id, 'label' => \core_text::substr($label, 0, 255),
            'eqtd' => self::number($data['eqtd'] ?? ''), 'description' => trim((string) ($data['description'] ?? '')),
            'usermodified' => $userid, 'timemodified' => $now];
        if (!empty($data['id'])) {
            $record->id = (int) $DB->get_field(
                'ose_mission',
                'id',
                ['id' => $data['id'], 'campaignid' => $campaign->id],
                MUST_EXIST
            );
            $DB->update_record('ose_mission', $record);
            return (int) $record->id;
        }
        $record->sortorder = (int) $DB->get_field('ose_mission', 'COALESCE(MAX(sortorder), 0)', ['campaignid' => $campaign->id])
            + 1;
        $record->timecreated = $now;
        return (int) $DB->insert_record('ose_mission', $record);
    }

    /**
     * Supprime une mission et ses affectations.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $missionid Mission.
     */
    public static function delete_mission(\stdClass $campaign, int $missionid): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $DB->delete_records('ose_mission_agent', ['campaignid' => $campaign->id, 'missionid' => $missionid]);
        $DB->delete_records('ose_mission', ['campaignid' => $campaign->id, 'id' => $missionid]);
    }

    /**
     * Affectations d'une campagne, avec la mission et l'agent.
     *
     * @param int $campaignid Campagne.
     * @param int $missionid Mission, 0 pour toutes.
     * @return \stdClass[] id, missionid, agentid, eqtd (accordés, nul : ceux de la mission), comment, label,
     *                     missioneqtd, lastname, firstname, userid.
     */
    public static function assignments(int $campaignid, int $missionid = 0): array {
        global $DB;

        $params = ['campaignid' => $campaignid];
        $where = 'ma.campaignid = :campaignid';
        if ($missionid) {
            $where .= ' AND ma.missionid = :missionid';
            $params['missionid'] = $missionid;
        }
        $sql = "SELECT ma.id, ma.missionid, ma.agentid, ma.eqtd, ma.comment, m.label, m.eqtd AS missioneqtd, m.sortorder,
                       a.lastname, a.firstname, a.userid
                  FROM {ose_mission_agent} ma
                  JOIN {ose_mission} m ON m.id = ma.missionid
                  JOIN {ose_agent} a ON a.id = ma.agentid
                 WHERE $where
              ORDER BY m.sortorder, m.id, a.lastname, a.firstname, ma.id";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * eqTD accordés par une affectation : les siens, sinon ceux de la mission.
     *
     * @param \stdClass $assignment Affectation (assignments()).
     * @return string Vide si ni l'une ni l'autre n'en donne.
     */
    public static function eqtd(\stdClass $assignment): string {
        $value = $assignment->eqtd ?? $assignment->missioneqtd;
        return $value === null ? '' : format_float((float) $value, -1, false);
    }

    /**
     * Affecte une mission à un agent, ou met l'affectation à jour.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $missionid Mission.
     * @param int $agentid Agent.
     * @param string $eqtd eqTD accordés, vide pour ceux de la mission.
     * @param string $comment Commentaire.
     * @param int $userid Auteur.
     * @return int Identifiant de l'affectation.
     */
    public static function assign(
        \stdClass $campaign,
        int $missionid,
        int $agentid,
        string $eqtd,
        string $comment,
        int $userid
    ): int {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $DB->get_record('ose_mission', ['id' => $missionid, 'campaignid' => $campaign->id], 'id', MUST_EXIST);
        $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], 'id', MUST_EXIST);
        $now = time();
        $record = (object) ['campaignid' => $campaign->id, 'missionid' => $missionid, 'agentid' => $agentid,
            'eqtd' => self::number($eqtd), 'comment' => trim($comment), 'usermodified' => $userid, 'timemodified' => $now];
        $existing = $DB->get_record('ose_mission_agent', ['missionid' => $missionid, 'agentid' => $agentid], 'id');
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('ose_mission_agent', $record);
            return (int) $existing->id;
        }
        $record->timecreated = $now;
        return (int) $DB->insert_record('ose_mission_agent', $record);
    }

    /**
     * Retire une affectation.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $assignmentid Affectation.
     */
    public static function unassign(\stdClass $campaign, int $assignmentid): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $DB->delete_records('ose_mission_agent', ['id' => $assignmentid, 'campaignid' => $campaign->id]);
    }

    /**
     * Reprend le catalogue et les affectations de la campagne précédente ; les agents sont
     * rapprochés par matricule, compte puis nom. Une mission de même libellé n'est pas dupliquée.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Auteur.
     * @return array [missions copiées, affectations copiées, affectations sans agent retrouvé]
     */
    public static function copy_from_previous(\stdClass $campaign, int $userid): array {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        if (empty($campaign->previousid) || !($previous = $DB->get_record('ose_campaign', ['id' => $campaign->previousid]))) {
            throw new \moodle_exception('error:missionnoprevious', 'mod_ose');
        }
        $keys = [];
        foreach ($DB->get_records('ose_agent', ['campaignid' => $campaign->id], 'id') as $agent) {
            foreach (run_context::identity_keys($agent) as $key) {
                $keys[$key] = $keys[$key] ?? (int) $agent->id;
            }
        }
        $existing = [];
        foreach (self::missions((int) $campaign->id) as $mission) {
            $existing[\core_text::strtolower($mission->label)] = (int) $mission->id;
        }
        $copied = 0;
        $assigned = 0;
        $lost = 0;
        $transaction = $DB->start_delegated_transaction();
        $map = [];
        foreach (self::missions((int) $previous->id) as $mission) {
            $key = \core_text::strtolower($mission->label);
            if (!isset($existing[$key])) {
                $existing[$key] = self::save_mission($campaign, ['label' => $mission->label, 'eqtd' => $mission->eqtd ?? '',
                    'description' => $mission->description], $userid);
                $copied++;
            }
            $map[(int) $mission->id] = $existing[$key];
        }
        foreach (self::assignments((int) $previous->id) as $old) {
            $agent = $DB->get_record('ose_agent', ['id' => $old->agentid], 'id, hrid, userid, lastname, firstname');
            $agentid = 0;
            foreach ($agent ? run_context::identity_keys($agent) : [] as $key) {
                if (isset($keys[$key])) {
                    $agentid = $keys[$key];
                    break;
                }
            }
            if (!$agentid) {
                $lost++;
                continue;
            }
            self::assign(
                $campaign,
                $map[(int) $old->missionid],
                $agentid,
                $old->eqtd === null ? '' : (string) $old->eqtd,
                (string) $old->comment,
                $userid
            );
            $assigned++;
        }
        $transaction->allow_commit();
        return [$copied, $assigned, $lost];
    }

    /**
     * Supprime les missions d'une campagne.
     *
     * @param int $campaignid Campagne.
     */
    public static function delete_campaign(int $campaignid): void {
        global $DB;
        $DB->delete_records('ose_mission_agent', ['campaignid' => $campaignid]);
        $DB->delete_records('ose_mission', ['campaignid' => $campaignid]);
    }

    /**
     * Nombre saisi (virgule admise) ; nul pour une saisie vide.
     *
     * @param mixed $value Valeur.
     * @return float|null
     */
    private static function number($value): ?float {
        $text = str_replace([',', ' '], ['.', ''], trim((string) $value));
        if ($text === '') {
            return null;
        }
        if (!is_numeric($text) || (float) $text < 0) {
            throw new \moodle_exception('error:missioneqtd', 'mod_ose');
        }
        return (float) $text;
    }
}
