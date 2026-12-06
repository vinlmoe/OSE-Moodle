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

use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\declaration\line_store;
use mod_ose\local\journal;
use mod_ose\local\plan\plan_matcher;

/**
 * Réimport d'une source après la publication : la déclaration de l'agent n'est jamais réécrite.
 *
 * La clé d'une ligne de source est l'empreinte de toutes ses valeurs : un document réimporté
 * qui corrige une valeur (des heures, une date) donne une ligne nouvelle. Sans précaution, le
 * complément l'ajouterait à côté de celle que l'agent a peut-être déjà modifiée. Ici :
 *
 * - une ligne nouvelle qui reprend le même enseignement (mêmes champs d'identification) qu'une
 *   ligne publiée disparue des sources n'est pas ajoutée : le changement est consigné sur la
 *   ligne publiée (« changed »), avec les valeurs d'arrivée, les nouvelles et celles de l'agent ;
 * - une ligne publiée qu'aucune source ne porte plus est signalée (« removed »), pas supprimée ;
 * - l'agent reprend les valeurs de la source, sauf celles qu'il a lui-même modifiées, ou garde
 *   les siennes ; dans tous les cas l'historique de la ligne et le journal en gardent la trace.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source_changes {
    /** Même enseignement, autres valeurs dans la source. */
    const KIND_CHANGED = 'changed';
    /** Plus aucune source ne porte la ligne. */
    const KIND_REMOVED = 'removed';

    /** En attente de l'agent. */
    const STATE_PENDING = 'pending';
    /** L'agent a repris les valeurs de la source. */
    const STATE_APPLIED = 'applied';
    /** L'agent garde ses valeurs (ou a pris note d'une disparition). */
    const STATE_KEPT = 'kept';
    /** Dépassé : un changement plus récent le remplace, ou la ligne est revenue telle quelle. */
    const STATE_CLOSED = 'closed';

    /**
     * Constate les changements des sources sur les lignes publiées. Appelé par le complément,
     * avant d'ajouter quoi que ce soit.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $run Génération qui vient de finir.
     * @param line_rules $rules Règles.
     * @return array Références des lignes préremplies déjà portées par une ligne publiée :
     *     le complément ne doit pas les ajouter.
     */
    public static function detect(\stdClass $campaign, \stdClass $run, line_rules $rules): array {
        global $DB;

        $now = time();
        $params = ['campaignid' => $campaign->id];

        // Une ligne revenue telle quelle dans les sources : ses changements en attente sont dépassés.
        $back = $DB->get_fieldset_sql("SELECT c.id
                                         FROM {ose_line_change} c
                                         JOIN {ose_line} l ON l.id = c.lineid
                                         JOIN {ose_prefill_line} pl ON pl.campaignid = l.campaignid AND pl.ref = l.ref
                                        WHERE c.campaignid = :campaignid AND c.state = :pending", $params + [
            'pending' => self::STATE_PENDING]);
        self::close($back, $now);

        // Lignes publiées (préremplies ou ajoutées par l'établissement) qu'aucune ligne préremplie ne porte plus.
        $orphans = $DB->get_records_sql("SELECT l.id, l.agentid, l.rubric, l.ref, l.data, l.origdata
                                           FROM {ose_line} l
                                      LEFT JOIN {ose_prefill_line} pl ON pl.campaignid = l.campaignid AND pl.ref = l.ref
                                          WHERE l.campaignid = :campaignid AND l.origin <> :agent AND pl.id IS NULL
                                       ORDER BY l.agentid, l.ref", $params + ['agent' => line_rules::ORIGIN_AGENT]);
        if (!$orphans) {
            return [];
        }
        $current = [];
        foreach ($DB->get_records_select('ose_prefill_line', 'campaignid = :campaignid', $params, '', 'ref') as $record) {
            $current[$record->ref] = true;
        }
        $latest = self::latest(array_keys($orphans));
        $absorbed = [];
        $loose = [];
        foreach ($orphans as $line) {
            $last = $latest[$line->id] ?? null;
            if ($last && $last->kind === self::KIND_CHANGED && isset($current[$last->newref])) {
                // Les nouvelles valeurs sont déjà rattachées à cette ligne : rien de neuf.
                $absorbed[$last->newref] = true;
                continue;
            }
            $loose[$line->agentid][$line->rubric][$line->id] = $line;
        }
        if (!$loose) {
            return array_keys($absorbed);
        }

        // Lignes préremplies nouvelles des agents concernés : celles qui reprennent un enseignement disparu.
        [$insql, $inparams] = $DB->get_in_or_equal(array_keys($loose), SQL_PARAMS_NAMED);
        $candidates = $DB->get_records_sql("SELECT pl.id, pl.agentid, pl.rubric, pl.ref, pl.data
                                              FROM {ose_prefill_line} pl
                                         LEFT JOIN {ose_line} l ON l.campaignid = pl.campaignid AND l.ref = pl.ref
                                             WHERE pl.campaignid = :campaignid AND l.id IS NULL AND pl.agentid $insql
                                          ORDER BY pl.agentid, pl.ref", $params + $inparams);
        $matcher = new plan_matcher($rules);
        foreach ($candidates as $candidate) {
            if (isset($absorbed[$candidate->ref])) {
                continue;
            }
            $new = (array) json_decode((string) $candidate->data, true);
            foreach ($loose[$candidate->agentid][$candidate->rubric] ?? [] as $lineid => $line) {
                $base = (array) json_decode((string) ($line->origdata ?? $line->data), true);
                if (!$matcher->matches((string) $line->rubric, $base, $new)) {
                    continue;
                }
                unset($loose[$candidate->agentid][$candidate->rubric][$lineid]);
                $absorbed[$candidate->ref] = true;
                self::supersede($latest[$lineid] ?? null, $now);
                self::record($campaign, $run, $line, self::KIND_CHANGED, $candidate->ref, $candidate->data, $now);
                break;
            }
        }

        // Ce qui reste a disparu des sources : signalé une fois, jamais supprimé.
        foreach ($loose as $byrubric) {
            foreach ($byrubric as $lines) {
                foreach ($lines as $line) {
                    $last = $latest[$line->id] ?? null;
                    if ($last && $last->kind === self::KIND_REMOVED && $last->state !== self::STATE_CLOSED) {
                        continue;
                    }
                    self::supersede($last, $now);
                    self::record($campaign, $run, $line, self::KIND_REMOVED, null, null, $now);
                }
            }
        }
        return array_keys($absorbed);
    }

    /**
     * Dernier changement consigné de chaque ligne.
     *
     * @param int[] $lineids Lignes.
     * @return \stdClass[] Par ligne.
     */
    private static function latest(array $lineids): array {
        global $DB;

        $latest = [];
        foreach (array_chunk($lineids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            foreach ($DB->get_records_select('ose_line_change', "lineid $insql", $params, 'id') as $change) {
                $latest[$change->lineid] = $change;
            }
        }
        return $latest;
    }

    /**
     * Consigne un changement en attente de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $run Génération.
     * @param \stdClass $line Ligne publiée.
     * @param string $kind changed ou removed.
     * @param string|null $newref Ligne préremplie qui porte les nouvelles valeurs.
     * @param string|null $sourcedata Nouvelles valeurs, en JSON.
     * @param int $now Instant.
     */
    private static function record(
        \stdClass $campaign,
        \stdClass $run,
        \stdClass $line,
        string $kind,
        ?string $newref,
        ?string $sourcedata,
        int $now
    ): void {
        global $DB;

        $id = $DB->insert_record('ose_line_change', (object) ['campaignid' => $campaign->id, 'agentid' => $line->agentid,
            'lineid' => $line->id, 'ref' => $line->ref, 'kind' => $kind, 'newref' => $newref,
            'basedata' => $line->origdata ?? $line->data, 'sourcedata' => $sourcedata, 'linedata' => $line->data,
            'runid' => $run->id, 'state' => self::STATE_PENDING, 'timecreated' => $now, 'timemodified' => $now]);
        journal::add($campaign->oseid, $campaign->id, 'line_source_' . $kind, 'line_change', $id, [
            'agentid' => (int) $line->agentid, 'ref' => $line->ref, 'newref' => $newref, 'runid' => (int) $run->id]);
    }

    /**
     * Un changement dépassé par un plus récent est clos s'il attendait encore l'agent.
     *
     * @param \stdClass|null $change Changement.
     * @param int $now Instant.
     */
    private static function supersede(?\stdClass $change, int $now): void {
        if ($change && $change->state === self::STATE_PENDING) {
            self::close([(int) $change->id], $now);
        }
    }

    /**
     * Clôt des changements en attente.
     *
     * @param int[] $ids Changements.
     * @param int $now Instant.
     */
    private static function close(array $ids, int $now): void {
        global $DB;

        foreach ($ids as $id) {
            $DB->update_record('ose_line_change', (object) ['id' => $id, 'state' => self::STATE_CLOSED, 'timemodified' => $now]);
        }
    }

    /**
     * Changements d'un agent, les plus récents d'abord.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param bool $pendingonly Seulement ceux qui attendent l'agent.
     * @return \stdClass[]
     */
    public static function for_agent(int $campaignid, int $agentid, bool $pendingonly = false): array {
        global $DB;

        $conditions = ['campaignid' => $campaignid, 'agentid' => $agentid];
        if ($pendingonly) {
            $conditions['state'] = self::STATE_PENDING;
        }
        return $DB->get_records('ose_line_change', $conditions, 'id DESC');
    }

    /**
     * Nombre de changements qui attendent l'agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return int
     */
    public static function pending_count(int $campaignid, int $agentid): int {
        global $DB;

        return $DB->count_records('ose_line_change', ['campaignid' => $campaignid, 'agentid' => $agentid,
            'state' => self::STATE_PENDING]);
    }

    /**
     * Champs que l'agent a modifiés sur sa ligne : ceux dont la valeur diffère de l'arrivée.
     *
     * @param \stdClass $line Ligne (data, origdata).
     * @return string[]
     */
    public static function agent_fields(\stdClass $line): array {
        $data = (array) json_decode((string) $line->data, true);
        $orig = (array) json_decode((string) ($line->origdata ?? $line->data), true);
        $fields = [];
        foreach (array_unique(array_merge(array_keys($data), array_keys($orig))) as $field) {
            if ((string) ($data[$field] ?? '') !== (string) ($orig[$field] ?? '')) {
                $fields[] = $field;
            }
        }
        return $fields;
    }

    /**
     * Ce que donnerait la reprise : par champ qui change dans la source, la valeur de l'agent,
     * celle de la source, et si l'agent l'avait modifiée (elle est alors gardée).
     *
     * @param \stdClass $change Changement « changed ».
     * @param \stdClass $line Ligne actuelle.
     * @return array Champ => ['line' => ..., 'source' => ..., 'kept' => bool].
     */
    public static function preview(\stdClass $change, \stdClass $line): array {
        $data = (array) json_decode((string) $line->data, true);
        $base = (array) json_decode((string) $change->basedata, true);
        $source = (array) json_decode((string) $change->sourcedata, true);
        $mine = self::agent_fields($line);
        $rows = [];
        foreach ($source as $field => $value) {
            if ((string) ($base[$field] ?? '') === (string) $value) {
                continue;
            }
            $rows[$field] = ['line' => (string) ($data[$field] ?? ''), 'source' => (string) $value,
                'kept' => in_array($field, $mine, true)];
        }
        return $rows;
    }

    /**
     * L'agent décide : reprendre les valeurs de la source (sauf celles qu'il a modifiées) ou
     * garder les siennes. Une disparition se « garde » seulement : l'agent en a pris note.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $changeid Changement.
     * @param bool $apply Reprendre les valeurs de la source.
     * @param int $userid Compte de l'agent.
     * @return \stdClass Le changement à jour.
     */
    public static function decide(\stdClass $campaign, int $changeid, bool $apply, int $userid): \stdClass {
        global $DB;

        $change = $DB->get_record('ose_line_change', ['id' => $changeid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['id' => $change->agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        if (!$agent->userid || (int) $agent->userid !== $userid) {
            throw new \moodle_exception('error:linenotyours', 'mod_ose');
        }
        $apply = $apply && $change->kind === self::KIND_CHANGED;
        return declaration_manager::locked((int) $agent->id, function () use ($campaign, $change, $agent, $apply, $userid) {
            global $DB;

            // Relu sous le verrou : un second envoi (double clic, autre onglet) trouve le changement
            // déjà décidé et est refusé, au lieu de rejouer la reprise des valeurs.
            $change = $DB->get_record('ose_line_change', ['id' => $change->id], '*', MUST_EXIST);
            if ($change->state !== self::STATE_PENDING) {
                throw new \moodle_exception('error:changedecided', 'mod_ose');
            }
            if ($apply) {
                $declaration = declaration_manager::get((int) $campaign->id, (int) $agent->id);
                if (declaration_manager::mode($campaign, $declaration) !== declaration_manager::MODE_FULL) {
                    throw new \moodle_exception('error:declarationnotopen', 'mod_ose');
                }
            }
            $now = time();
            $transaction = $DB->start_delegated_transaction();
            if ($apply) {
                $line = $DB->get_record('ose_line', ['id' => $change->lineid], '*', MUST_EXIST);
                $data = (array) json_decode((string) $line->data, true);
                foreach (self::preview($change, $line) as $field => $row) {
                    if (!$row['kept']) {
                        $data[$field] = $row['source'];
                    }
                }
                $rules = new line_rules(new settings((int) $campaign->id));
                $after = clone $line;
                $after->data = json_encode($data, JSON_UNESCAPED_UNICODE);
                // Les valeurs d'arrivée deviennent celles de la source : seules restent « modifiées » celles de l'agent.
                $after->origdata = $change->sourcedata;
                [$after->eqtd, $after->status, $after->changed, $after->flags] = line_store::derive($rules, $after, $agent);
                $after->version = (int) $line->version + 1;
                $after->timemodified = $now;
                $after->usermodified = $userid;
                $DB->update_record('ose_line', $after);
                line_store::history($line, $after, 'source', $userid, $now);
                \mod_ose\local\calc\result_store::refresh_agent(
                    (int) $campaign->id,
                    (int) $agent->id,
                    [\mod_ose\local\calc\campaign_calculator::KIND_DECLARED]
                );
            }
            $state = $apply ? self::STATE_APPLIED : self::STATE_KEPT;
            $DB->update_record('ose_line_change', (object) ['id' => $change->id, 'state' => $state, 'decidedby' => $userid,
                'timedecided' => $now, 'timemodified' => $now]);
            journal::add($campaign->oseid, $campaign->id, 'line_source_' . $state, 'line_change', $change->id, [
                'agentid' => (int) $agent->id, 'ref' => $change->ref]);
            $transaction->allow_commit();
            $declaration = declaration_manager::get((int) $campaign->id, (int) $agent->id);
            if ($declaration) {
                // La décision de l'agent sur un changement de source se lit dans les journaux standard.
                declaration_manager::trigger(
                    \mod_ose\event\line_source_decided::class,
                    $campaign,
                    $agent,
                    $declaration,
                    ['ref' => $change->ref, 'decision' => $state]
                );
            }
            return $DB->get_record('ose_line_change', ['id' => $change->id], '*', MUST_EXIST);
        });
    }
}
