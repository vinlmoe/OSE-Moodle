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
use mod_ose\local\journal;
use mod_ose\local\prefill\line_builder;
use mod_ose\local\prefill\run_context;
use mod_ose\local\prefill\settings;

/**
 * Conseils et instances d'une campagne, et leurs membres (élus, membres de groupe de travail…)
 * avec leur statut en réunion et leur mandat.
 *
 * Le statut en réunion fixe le diviseur du décompte d'une réunion (barème paramétré) : une
 * réunion déposée sans statut (relevé de présences, groupe de travail) le reçoit de cette liste
 * quand l'agent siège dans l'instance à la date de la réunion. Le connecteur interne « conseils »
 * en tire un lot de source C6 qui, croisé avec le calendrier des instances, prérempli les
 * réunions des membres. Rien n'est écrit dans les déclarations.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class council_manager {
    /**
     * Conseils d'une campagne, dans l'ordre.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function councils(int $campaignid): array {
        global $DB;
        return $DB->get_records('ose_council', ['campaignid' => $campaignid], 'sortorder ASC, id ASC');
    }

    /**
     * Enregistre un conseil (ajout si id est vide).
     *
     * @param \stdClass $campaign Campagne.
     * @param array $data name, aliases (un par ligne), description, id.
     * @param int $userid Auteur.
     * @return int Identifiant.
     */
    public static function save_council(\stdClass $campaign, array $data, int $userid): int {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new \moodle_exception('error:councilname', 'mod_ose');
        }
        $name = \core_text::substr($name, 0, 255);
        $id = (int) ($data['id'] ?? 0);
        // Deux conseils ne peuvent porter le même intitulé : la réunion ne saurait à qui se rattacher.
        $key = line_builder::normalise($name);
        foreach (self::councils((int) $campaign->id) as $council) {
            if ((int) $council->id !== $id && in_array($key, self::keys($council), true)) {
                throw new \moodle_exception('error:councilduplicate', 'mod_ose', '', $name);
            }
        }
        $now = time();
        $record = (object) ['campaignid' => $campaign->id, 'name' => $name,
            'aliases' => implode("\n", self::split((string) ($data['aliases'] ?? ''))),
            'description' => trim((string) ($data['description'] ?? '')), 'usermodified' => $userid, 'timemodified' => $now];
        if ($id) {
            $record->id = (int) $DB->get_field('ose_council', 'id', ['id' => $id, 'campaignid' => $campaign->id], MUST_EXIST);
            $DB->update_record('ose_council', $record);
            return (int) $record->id;
        }
        $record->sortorder = (int) $DB->get_field('ose_council', 'COALESCE(MAX(sortorder), 0)', ['campaignid' => $campaign->id])
            + 1;
        $record->timecreated = $now;
        return (int) $DB->insert_record('ose_council', $record);
    }

    /**
     * Supprime un conseil et ses membres.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $councilid Conseil.
     */
    public static function delete_council(\stdClass $campaign, int $councilid): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $council = $DB->get_record('ose_council', ['campaignid' => $campaign->id, 'id' => $councilid], '*', MUST_EXIST);
        $transaction = $DB->start_delegated_transaction();
        $members = $DB->count_records('ose_council_member', ['campaignid' => $campaign->id, 'councilid' => $councilid]);
        $DB->delete_records('ose_council_member', ['campaignid' => $campaign->id, 'councilid' => $councilid]);
        $DB->delete_records('ose_council', ['campaignid' => $campaign->id, 'id' => $councilid]);
        // Retirer un conseil change le décompte des réunions de ses membres : la suppression est tracée.
        journal::add($campaign->oseid, $campaign->id, 'council_deleted', 'council', $councilid, [
            'name' => (string) $council->name, 'members' => $members]);
        $transaction->allow_commit();
    }

    /**
     * Membres d'une campagne, avec le conseil et l'agent.
     *
     * @param int $campaignid Campagne.
     * @param int $councilid Conseil, 0 pour tous.
     * @return \stdClass[] id, councilid, agentid, meetingstatus, mandatestart, mandateend, comment, name,
     *                     aliases, sortorder, lastname, firstname, userid, hrid, campus.
     */
    public static function members(int $campaignid, int $councilid = 0): array {
        global $DB;

        $params = ['campaignid' => $campaignid];
        $where = 'cm.campaignid = :campaignid';
        if ($councilid) {
            $where .= ' AND cm.councilid = :councilid';
            $params['councilid'] = $councilid;
        }
        $sql = "SELECT cm.id, cm.councilid, cm.agentid, cm.meetingstatus, cm.mandatestart, cm.mandateend, cm.comment,
                       c.name, c.aliases, c.sortorder, a.lastname, a.firstname, a.userid, a.hrid, a.campus
                  FROM {ose_council_member} cm
                  JOIN {ose_council} c ON c.id = cm.councilid
                  JOIN {ose_agent} a ON a.id = cm.agentid
                 WHERE $where
              ORDER BY c.sortorder, c.id, a.lastname, a.firstname, cm.id";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Inscrit un agent dans un conseil, ou met son inscription à jour.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $councilid Conseil.
     * @param int $agentid Agent.
     * @param string $status Statut en réunion, pris dans la liste « statuts_reunion » du paramétrage.
     * @param int $start Début du mandat (horodatage), 0 si non renseigné.
     * @param int $end Fin du mandat (horodatage), 0 si non renseignée.
     * @param string $comment Commentaire.
     * @param int $userid Auteur.
     * @return int Identifiant de l'inscription.
     */
    public static function save_member(
        \stdClass $campaign,
        int $councilid,
        int $agentid,
        string $status,
        int $start,
        int $end,
        string $comment,
        int $userid
    ): int {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $DB->get_record('ose_council', ['id' => $councilid, 'campaignid' => $campaign->id], 'id', MUST_EXIST);
        $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], 'id', MUST_EXIST);
        // Le statut est celui que lit le barème : une valeur hors de la liste ne serait pas reconnue.
        if (!in_array($status, self::statuses((int) $campaign->id), true)) {
            throw new \moodle_exception('error:councilstatus', 'mod_ose');
        }
        if ($start && $end && $end < $start) {
            throw new \moodle_exception('error:councilmandate', 'mod_ose');
        }
        $now = time();
        $record = (object) ['campaignid' => $campaign->id, 'councilid' => $councilid, 'agentid' => $agentid,
            'meetingstatus' => $status, 'mandatestart' => max(0, $start), 'mandateend' => max(0, $end),
            'comment' => trim($comment), 'usermodified' => $userid, 'timemodified' => $now];
        $existing = $DB->get_record('ose_council_member', ['councilid' => $councilid, 'agentid' => $agentid], 'id');
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('ose_council_member', $record);
            return (int) $existing->id;
        }
        $record->timecreated = $now;
        return (int) $DB->insert_record('ose_council_member', $record);
    }

    /**
     * Retire un membre.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $memberid Inscription.
     */
    public static function remove_member(\stdClass $campaign, int $memberid): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $DB->delete_records('ose_council_member', ['id' => $memberid, 'campaignid' => $campaign->id]);
    }

    /**
     * Statuts en réunion admis par le paramétrage de la campagne.
     *
     * @param int $campaignid Campagne.
     * @return string[]
     */
    public static function statuses(int $campaignid): array {
        return (new settings($campaignid))->list('statuts_reunion');
    }

    /**
     * Reprend les conseils et les mandats de la campagne précédente encore en cours au début de
     * celle-ci ; les agents sont rapprochés par matricule, compte puis nom. Un conseil de même
     * intitulé n'est pas dupliqué.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Auteur.
     * @return array [conseils copiés, membres copiés, membres sans agent retrouvé]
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
        foreach (self::councils((int) $campaign->id) as $council) {
            $existing[line_builder::normalise($council->name)] = (int) $council->id;
        }
        $statuses = self::statuses((int) $campaign->id);
        $copied = 0;
        $members = 0;
        $lost = 0;
        $transaction = $DB->start_delegated_transaction();
        $map = [];
        foreach (self::councils((int) $previous->id) as $council) {
            $key = line_builder::normalise($council->name);
            if (!isset($existing[$key])) {
                $existing[$key] = self::save_council($campaign, ['name' => $council->name, 'aliases' => $council->aliases,
                    'description' => $council->description], $userid);
                $copied++;
            }
            $map[(int) $council->id] = $existing[$key];
        }
        $start = (int) $campaign->startdate;
        foreach (self::members((int) $previous->id) as $old) {
            // Un mandat échu avant l'ouverture de la campagne ne compte plus.
            if ($old->mandateend && $start && (int) $old->mandateend < $start) {
                continue;
            }
            $agent = $DB->get_record('ose_agent', ['id' => $old->agentid], 'id, hrid, userid, lastname, firstname');
            $agentid = 0;
            foreach ($agent ? run_context::identity_keys($agent) : [] as $key) {
                if (isset($keys[$key])) {
                    $agentid = $keys[$key];
                    break;
                }
            }
            if (!$agentid || !in_array($old->meetingstatus, $statuses, true)) {
                $lost++;
                continue;
            }
            self::save_member(
                $campaign,
                $map[(int) $old->councilid],
                $agentid,
                (string) $old->meetingstatus,
                (int) $old->mandatestart,
                (int) $old->mandateend,
                (string) $old->comment,
                $userid
            );
            $members++;
        }
        $transaction->allow_commit();
        return [$copied, $members, $lost];
    }

    /**
     * Index des mandats : intitulé normalisé (nom et autres intitulés) => agent => mandats.
     *
     * @param int $campaignid Campagne.
     * @return array Intitulé => [agentid => [['status' => string, 'start' => AAAA-MM-JJ, 'end' => AAAA-MM-JJ], …]].
     */
    public static function index(int $campaignid): array {
        $councils = self::councils($campaignid);
        $index = [];
        foreach (self::members($campaignid) as $member) {
            $council = $councils[$member->councilid] ?? null;
            if (!$council) {
                continue;
            }
            foreach (self::keys($council) as $key) {
                $index[$key][(int) $member->agentid][] = ['status' => (string) $member->meetingstatus,
                    'start' => self::day((int) $member->mandatestart), 'end' => self::day((int) $member->mandateend)];
            }
        }
        return $index;
    }

    /**
     * Statut en réunion d'un agent dans une instance à une date.
     *
     * @param array $index Index (index()).
     * @param string $instance Intitulé de l'instance, tel que la réunion le porte.
     * @param int $agentid Agent.
     * @param string $date Date de la réunion (AAAA-MM-JJ), vide si inconnue : tout mandat convient.
     * @return string Vide si l'agent n'y siège pas à cette date.
     */
    public static function status(array $index, string $instance, int $agentid, string $date): string {
        foreach ($index[line_builder::normalise($instance)][$agentid] ?? [] as $mandate) {
            if (self::covers($mandate['start'], $mandate['end'], $date)) {
                return $mandate['status'];
            }
        }
        return '';
    }

    /**
     * Vrai si un mandat couvre une date. Les bornes sont des jours, comprises toutes les deux.
     *
     * @param string $start Début (AAAA-MM-JJ), vide si non renseigné.
     * @param string $end Fin (AAAA-MM-JJ), vide si non renseignée.
     * @param string $date Date (AAAA-MM-JJ), vide si inconnue.
     * @return bool
     */
    public static function covers(string $start, string $end, string $date): bool {
        if ($date === '') {
            return true;
        }
        return ($start === '' || strcmp($date, $start) >= 0) && ($end === '' || strcmp($date, $end) <= 0);
    }

    /**
     * Jour d'une borne de mandat, au format des dates de réunion.
     *
     * @param int $time Horodatage, 0 si non renseigné.
     * @return string AAAA-MM-JJ, vide si non renseigné.
     */
    public static function day(int $time): string {
        return $time ? date('Y-m-d', $time) : '';
    }

    /**
     * Intitulés reconnus d'un conseil, normalisés.
     *
     * @param \stdClass $council Conseil.
     * @return string[]
     */
    public static function keys(\stdClass $council): array {
        $keys = [line_builder::normalise((string) $council->name)];
        foreach (self::split((string) ($council->aliases ?? '')) as $alias) {
            $keys[] = line_builder::normalise($alias);
        }
        return array_values(array_unique(array_filter($keys, 'strlen')));
    }

    /**
     * Autres intitulés saisis : un par ligne ou séparés par des points-virgules.
     *
     * @param string $text Saisie.
     * @return string[]
     */
    private static function split(string $text): array {
        $aliases = [];
        foreach (preg_split('/[\r\n;]+/', $text) as $alias) {
            $alias = trim($alias);
            if ($alias !== '' && !in_array($alias, $aliases, true)) {
                $aliases[] = $alias;
            }
        }
        return $aliases;
    }
}
