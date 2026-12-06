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

namespace mod_ose\local\calc;

use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\line_store;
use mod_ose\local\prefill\settings;

/**
 * Recalcul complet d'une campagne : eqTD et état de chaque ligne de déclaration, résultats des
 * agents dans les trois jeux.
 *
 * Il se fait en tâche ad hoc, par lots d'agents ; chaque lot est enregistré avec sa position, si
 * bien qu'après une panne le recalcul reprend où il s'était arrêté. Les écarts sont d'abord
 * consignés (ose_recalc_item) et résumés dans un rapport avant/après. Quand la campagne est en
 * « Déclaration » ou au-delà, rien n'est remplacé avant que le gestionnaire confirme le rapport ;
 * avant, les écarts s'appliquent d'eux-mêmes.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recalc_manager {
    /** En attente de la tâche. */
    const STATUS_QUEUED = 'queued';

    /** Calcul des écarts en cours. */
    const STATUS_COMPUTING = 'computing';

    /** Rapport prêt, en attente de confirmation. */
    const STATUS_READY = 'ready';

    /** Écarts en cours d'application. */
    const STATUS_APPLYING = 'applying';

    /** Écarts appliqués. */
    const STATUS_APPLIED = 'applied';

    /** Écarté, ou remplacé par un recalcul plus récent. */
    const STATUS_DISCARDED = 'discarded';

    /** Échec. */
    const STATUS_FAILED = 'failed';

    /** États d'un recalcul qui n'est pas terminé. */
    const OPEN = [self::STATUS_QUEUED, self::STATUS_COMPUTING, self::STATUS_READY, self::STATUS_APPLYING];

    /** Agents calculés par lot. */
    const AGENT_BATCH = 25;

    /** Écarts appliqués par lot. */
    const APPLY_BATCH = 1000;

    /** Nombre d'agents montrés parmi les plus forts écarts. */
    const TOP = 10;

    /**
     * Lance un recalcul complet ; un recalcul précédent non appliqué est écarté.
     *
     * @param int $campaignid Campagne.
     * @param int $userid Personne qui le lance (0 : le système).
     * @param bool|null $confirm Confirmation exigée ; nul pour la déduire de l'état de la campagne.
     * @return \stdClass|null Le recalcul, ou nul pour une campagne clôturée.
     */
    public static function start(int $campaignid, int $userid, ?bool $confirm = null): ?\stdClass {
        global $DB;

        $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid], 'id, state');
        if (!$campaign || $campaign->state === campaign_manager::STATE_CLOTUREE) {
            return null;
        }
        $transaction = $DB->start_delegated_transaction();
        foreach (self::open_runs($campaignid) as $previous) {
            self::close($previous, self::STATUS_DISCARDED);
        }
        $now = time();
        $run = (object) ['campaignid' => $campaignid, 'configversion' => \mod_ose\local\config\config_manager::current_version(
            $campaignid
        ), 'status' => self::STATUS_QUEUED, 'needsconfirm' => (int) ($confirm ?? self::needs_confirm($campaign)),
            'position' => 0, 'agents' => $DB->count_records('ose_agent', ['campaignid' => $campaignid]), 'done' => 0,
            'userid' => $userid, 'confirmedby' => 0, 'timecreated' => $now, 'timemodified' => $now];
        $run->id = $DB->insert_record('ose_recalc_run', $run);
        $transaction->allow_commit();
        self::queue($run);
        return $run;
    }

    /**
     * La campagne exige-t-elle une confirmation avant de remplacer des résultats ?
     *
     * @param \stdClass $campaign Campagne.
     * @return bool
     */
    public static function needs_confirm(\stdClass $campaign): bool {
        $states = campaign_manager::STATES;
        return array_search($campaign->state, $states, true) >= array_search(campaign_manager::STATE_DECLARATION, $states, true);
    }

    /**
     * Inscrit la tâche d'un recalcul.
     *
     * @param \stdClass $run Recalcul.
     */
    private static function queue(\stdClass $run): void {
        $task = new \mod_ose\task\recalculate();
        $task->set_custom_data(['runid' => (int) $run->id]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Recalculs non terminés d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function open_runs(int $campaignid): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(self::OPEN, SQL_PARAMS_NAMED);
        return $DB->get_records_select(
            'ose_recalc_run',
            "campaignid = :campaignid AND status $insql",
            $params + ['campaignid' => $campaignid],
            'id'
        );
    }

    /**
     * Les résultats enregistrés sont-ils en retard sur le paramétrage en vigueur ? Oui quand une
     * partie a été calculée sur une version antérieure et qu'aucun recalcul n'a été appliqué depuis
     * sur la version en vigueur : tableaux, bilans et exports le disent et mènent au recalcul.
     *
     * @param int $campaignid Campagne.
     * @return bool
     */
    public static function stale(int $campaignid): bool {
        global $DB;

        $current = \mod_ose\local\config\config_manager::current_version($campaignid);
        // Une fois la campagne validée, les jeux validé et initial restent sur la version figée :
        // seul le jeu déclaré peut être en retard.
        $select = 'campaignid = :campaignid AND configversion < :version';
        $params = ['campaignid' => $campaignid, 'version' => $current];
        if (settings::frozen_version($campaignid)) {
            [$notin, $kindparams] = $DB->get_in_or_equal(campaign_calculator::FROZEN_KINDS, SQL_PARAMS_NAMED, 'kind', false);
            $select .= " AND kind $notin";
            $params += $kindparams;
        }
        $older = $DB->record_exists_select('ose_result', $select, $params);
        return $older && !$DB->record_exists('ose_recalc_run', ['campaignid' => $campaignid, 'configversion' => $current,
            'status' => self::STATUS_APPLIED]);
    }

    /**
     * Dernier recalcul d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass|null
     */
    public static function latest(int $campaignid): ?\stdClass {
        global $DB;

        $runs = $DB->get_records('ose_recalc_run', ['campaignid' => $campaignid], 'id DESC', '*', 0, 1);
        return $runs ? reset($runs) : null;
    }

    /**
     * Termine un recalcul et efface ses écarts.
     *
     * @param \stdClass $run Recalcul.
     * @param string $status État final.
     * @param string $message Message.
     */
    private static function close(\stdClass $run, string $status, string $message = ''): void {
        global $DB;

        $DB->delete_records('ose_recalc_item', ['runid' => $run->id]);
        $DB->update_record('ose_recalc_run', (object) ['id' => $run->id, 'status' => $status,
            'message' => $message !== '' ? $message : $run->message ?? null, 'timemodified' => time()]);
    }

    /**
     * Exécute un recalcul autant qu'il peut l'être sans confirmation : calcule les écarts par
     * lots, écrit le rapport, puis applique s'il n'y a rien à confirmer (ou si c'est confirmé).
     *
     * @param int $runid Recalcul.
     */
    public static function execute(int $runid): void {
        global $DB;

        $run = $DB->get_record('ose_recalc_run', ['id' => $runid]);
        if (!$run || !in_array($run->status, [self::STATUS_QUEUED, self::STATUS_COMPUTING, self::STATUS_APPLYING], true)) {
            return;
        }
        if (self::closed((int) $run->campaignid)) {
            self::close($run, self::STATUS_DISCARDED);
            return;
        }
        if ($run->status !== self::STATUS_APPLYING) {
            if ($run->status === self::STATUS_QUEUED) {
                $DB->set_field('ose_recalc_run', 'status', self::STATUS_COMPUTING, ['id' => $run->id]);
                $run->status = self::STATUS_COMPUTING;
            }
            $calculator = new campaign_calculator(new settings((int) $run->campaignid));
            while (self::compute_batch($run, $calculator)) {
                $run = $DB->get_record('ose_recalc_run', ['id' => $runid]);
                if ($run->status !== self::STATUS_COMPUTING) {
                    return;
                }
            }
            $report = self::report($run);
            $status = $run->needsconfirm ? self::STATUS_READY : self::STATUS_APPLYING;
            $DB->update_record('ose_recalc_run', (object) ['id' => $run->id, 'status' => $status, 'position' => 0,
                'report' => json_encode($report), 'timemodified' => time()]);
            if ($status === self::STATUS_READY) {
                return;
            }
            $run = $DB->get_record('ose_recalc_run', ['id' => $runid]);
        }
        while (self::apply_batch($run)) {
            $run = $DB->get_record('ose_recalc_run', ['id' => $runid]);
        }
        self::close($run, self::STATUS_APPLIED);
    }

    /**
     * Calcule un lot d'agents et consigne leurs écarts.
     *
     * @param \stdClass $run Recalcul.
     * @param campaign_calculator $calculator Calculateur.
     * @return bool Vrai s'il reste des agents.
     */
    private static function compute_batch(\stdClass $run, campaign_calculator $calculator): bool {
        global $DB;

        $agents = $DB->get_records_select(
            'ose_agent',
            'campaignid = :campaignid AND id > :position',
            ['campaignid' => $run->campaignid, 'position' => $run->position],
            'id',
            '*',
            0,
            self::AGENT_BATCH
        );
        if (!$agents) {
            return false;
        }
        $transaction = $DB->start_delegated_transaction();
        // Un lot rejoué après une panne recommence proprement.
        [$insql, $params] = $DB->get_in_or_equal(array_keys($agents), SQL_PARAMS_NAMED);
        $DB->delete_records_select('ose_recalc_item', "runid = :runid AND agentid $insql", $params + ['runid' => $run->id]);
        $items = [];
        foreach ($agents as $agent) {
            foreach (self::agent_items($run, $calculator, $agent) as $item) {
                $items[] = $item;
            }
        }
        if ($items) {
            $DB->insert_records('ose_recalc_item', $items);
        }
        $last = end($agents);
        $DB->update_record('ose_recalc_run', (object) ['id' => $run->id, 'position' => $last->id,
            'done' => $run->done + count($agents), 'timemodified' => time()]);
        $transaction->allow_commit();
        $run->position = $last->id;
        $run->done += count($agents);
        return count($agents) === self::AGENT_BATCH;
    }

    /**
     * Écarts d'un agent : ses lignes de déclaration, puis ses résultats.
     *
     * @param \stdClass $run Recalcul.
     * @param campaign_calculator $calculator Calculateur.
     * @param \stdClass $agent Agent.
     * @return array[] Enregistrements de ose_recalc_item.
     */
    private static function agent_items(\stdClass $run, campaign_calculator $calculator, \stdClass $agent): array {
        global $DB;

        $items = [];
        $lines = $DB->get_recordset('ose_line', ['campaignid' => $agent->campaignid, 'agentid' => $agent->id], 'id');
        foreach ($lines as $line) {
            if ($line->origdata === null) {
                $line->origdata = $line->data;
            }
            [$eqtd, $status, $changed, $flags] = line_store::derive($calculator->rules, $line, $agent);
            $sameeqtd = result_store::same($line->eqtd, $eqtd);
            if ($sameeqtd && $status === $line->status && (int) $changed === (int) $line->changed && $flags === $line->flags) {
                continue;
            }
            $items[] = ['runid' => $run->id, 'agentid' => $agent->id, 'lineid' => $line->id, 'kind' => 'line', 'mode' => '',
                'item' => $line->ref, 'oldvalue' => $line->eqtd, 'newvalue' => $eqtd,
                'payload' => json_encode(['eqtd' => $eqtd, 'status' => $status, 'changed' => $changed, 'flags' => $flags,
                    'origdata' => $line->origdata, 'version' => (int) $line->version])];
        }
        $lines->close();
        $kinds = self::kinds((int) $agent->campaignid);
        $computed = result_store::compute($calculator, $agent, $kinds);
        $stored = result_store::stored((int) $agent->campaignid, (int) $agent->id, $kinds);
        foreach (result_store::diff($computed, $stored, $kinds) as $change) {
            $items[] = ['runid' => $run->id, 'agentid' => $agent->id, 'lineid' => 0, 'kind' => $change['kind'],
                'mode' => $change['mode'], 'item' => $change['item'], 'oldvalue' => $change['old']->value ?? null,
                'newvalue' => $change['new']['value'] ?? null, 'payload' => json_encode($change['new'])];
        }
        return $items;
    }

    /**
     * Rapport avant/après : lignes et agents changés, écart total, plus forts écarts.
     *
     * @param \stdClass $run Recalcul.
     * @return array
     */
    public static function report(\stdClass $run): array {
        global $DB;

        $params = ['runid' => $run->id, 'line' => 'line'];
        $lines = $DB->count_records('ose_recalc_item', ['runid' => $run->id, 'kind' => 'line']);
        $results = $DB->count_records_select('ose_recalc_item', 'runid = :runid AND kind <> :line', $params);
        $agents = (int) $DB->get_field_sql(
            'SELECT COUNT(DISTINCT agentid) FROM {ose_recalc_item} WHERE runid = :runid',
            ['runid' => $run->id]
        );
        // OSE déjà mis à disposition dont le jeu validé changerait : annoncés avant la confirmation.
        $published = (int) $DB->get_field_sql(
            'SELECT COUNT(DISTINCT i.agentid)
               FROM {ose_recalc_item} i
               JOIN {ose_individual} p ON p.agentid = i.agentid AND p.campaignid = :campaignid
              WHERE i.runid = :runid AND i.kind = :validated',
            ['runid' => $run->id, 'campaignid' => $run->campaignid, 'validated' => campaign_calculator::KIND_VALIDATED]
        );
        $total = decimal::zero();
        $byagent = [];
        $items = $DB->get_recordset(
            'ose_recalc_item',
            ['runid' => $run->id, 'kind' => 'line'],
            'id',
            'id, agentid, oldvalue, newvalue'
        );
        foreach ($items as $item) {
            $diff = (decimal::of($item->newvalue) ?? decimal::zero())->sub(decimal::of($item->oldvalue) ?? decimal::zero());
            $total = $total->add($diff);
            $byagent[$item->agentid] = ($byagent[$item->agentid] ?? decimal::zero())->add($diff);
        }
        $items->close();
        uasort($byagent, static function (decimal $a, decimal $b): int {
            return $b->abs()->cmp($a->abs());
        });
        $top = [];
        foreach (array_slice($byagent, 0, self::TOP, true) as $agentid => $diff) {
            if (!$diff->is_zero()) {
                $top[] = ['agentid' => (int) $agentid, 'diff' => $diff->stored()];
            }
        }
        // Indicateurs du jeu déclaré : combien changent, et de combien en tout.
        $indicators = [];
        $items = $DB->get_recordset_select(
            'ose_recalc_item',
            'runid = :runid AND kind = :kind',
            ['runid' => $run->id, 'kind' => campaign_calculator::KIND_DECLARED],
            'id',
            'id, mode, item, oldvalue, newvalue'
        );
        foreach ($items as $item) {
            $key = $item->mode . '|' . $item->item;
            $diff = (decimal::of($item->newvalue) ?? decimal::zero())->sub(decimal::of($item->oldvalue) ?? decimal::zero());
            $indicators[$key] = $indicators[$key] ?? ['mode' => $item->mode, 'item' => $item->item, 'count' => 0,
                'diff' => decimal::zero()];
            $indicators[$key]['count']++;
            $indicators[$key]['diff'] = $indicators[$key]['diff']->add($diff);
        }
        $items->close();
        foreach ($indicators as &$indicator) {
            $indicator['diff'] = $indicator['diff']->stored();
        }
        unset($indicator);
        return ['agents' => (int) $run->agents, 'agentschanged' => $agents, 'lineschanged' => $lines,
            'resultschanged' => $results, 'published' => $published, 'totaldiff' => $total->stored(), 'top' => $top,
            'indicators' => array_values($indicators)];
    }

    /**
     * Confirme le rapport d'un recalcul : ses écarts seront appliqués par la tâche.
     *
     * @param \stdClass $run Recalcul prêt.
     * @param int $userid Personne qui confirme.
     * @return bool Faux si le recalcul n'attendait plus de confirmation.
     */
    public static function confirm(\stdClass $run, int $userid): bool {
        global $DB;

        if ($DB->get_field('ose_recalc_run', 'status', ['id' => $run->id]) !== self::STATUS_READY) {
            return false;
        }
        if (self::closed((int) $run->campaignid)) {
            // Une campagne clôturée est en lecture seule, barèmes et totaux compris.
            self::close($run, self::STATUS_DISCARDED);
            throw new \moodle_exception('error:campaignclosed', 'mod_ose');
        }
        $updated = $DB->execute('UPDATE {ose_recalc_run} SET status = :applying, confirmedby = :userid, position = 0,
                timemodified = :now WHERE id = :id AND status = :ready', ['applying' => self::STATUS_APPLYING,
            'userid' => $userid, 'now' => time(), 'id' => $run->id, 'ready' => self::STATUS_READY]);
        $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
        if (!$updated || $run->status !== self::STATUS_APPLYING || (int) $run->confirmedby !== $userid) {
            return false;
        }
        self::queue($run);
        return true;
    }

    /**
     * Écarte le rapport d'un recalcul : rien n'est remplacé.
     *
     * @param \stdClass $run Recalcul.
     */
    public static function discard(\stdClass $run): void {
        if (in_array($run->status, self::OPEN, true)) {
            self::close($run, self::STATUS_DISCARDED);
        }
    }

    /**
     * Applique un lot d'écarts. Une ligne modifiée depuis le calcul n'est pas touchée : son
     * enregistrement l'a déjà recalculée.
     *
     * @param \stdClass $run Recalcul en cours d'application.
     * @return bool Vrai s'il reste des écarts.
     */
    private static function apply_batch(\stdClass $run): bool {
        global $DB;

        $items = $DB->get_records_select(
            'ose_recalc_item',
            'runid = :runid AND id > :position',
            ['runid' => $run->id, 'position' => $run->position],
            'id',
            '*',
            0,
            self::APPLY_BATCH
        );
        if (!$items) {
            return false;
        }
        if (self::closed((int) $run->campaignid)) {
            throw new \moodle_exception('error:campaignclosed', 'mod_ose');
        }
        $transaction = $DB->start_delegated_transaction();
        $now = time();
        $refresh = [];
        foreach ($items as $item) {
            $payload = json_decode((string) $item->payload, true);
            if ($item->kind === 'line') {
                $DB->execute('UPDATE {ose_line} SET eqtd = :eqtd, status = :status, changed = :changed, flags = :flags,
                        origdata = :origdata WHERE id = :id AND version = :version', ['eqtd' => $payload['eqtd'],
                    'status' => $payload['status'], 'changed' => $payload['changed'], 'flags' => $payload['flags'],
                    'origdata' => $payload['origdata'], 'id' => $item->lineid, 'version' => $payload['version']]);
                continue;
            }
            // Les totaux ne sont pas recopiés de l'instantané du calcul : une ligne enregistrée depuis a
            // déjà recalculé ceux de son agent, et l'instantané les écraserait. Ils sont recalculés.
            $refresh[(int) $item->agentid] = true;
        }
        if ($refresh) {
            $calculator = new campaign_calculator(new settings((int) $run->campaignid));
            foreach (array_keys($refresh) as $agentid) {
                result_store::refresh_agent((int) $run->campaignid, $agentid, self::kinds((int) $run->campaignid), $calculator);
            }
        }
        $last = end($items);
        $DB->update_record('ose_recalc_run', (object) ['id' => $run->id, 'position' => $last->id, 'timemodified' => $now]);
        $transaction->allow_commit();
        return count($items) === self::APPLY_BATCH;
    }

    /**
     * Jeux qu'un recalcul touche : les trois tant que la campagne n'est pas validée, le seul jeu
     * déclaré ensuite. Les OSE mis à disposition, les tableaux CNECA certifiés et le bilan transmis à
     * la paie reposent sur les jeux validé et initial, figés à la validation (audit R5, option A) ;
     * une erreur à corriger après la validation passe par la réouverture de l'agent.
     *
     * @param int $campaignid Campagne.
     * @return string[]
     */
    public static function kinds(int $campaignid): array {
        if (!settings::frozen_version($campaignid)) {
            return campaign_calculator::KINDS;
        }
        return array_values(array_diff(campaign_calculator::KINDS, campaign_calculator::FROZEN_KINDS));
    }

    /**
     * La campagne est-elle clôturée ?
     *
     * @param int $campaignid Campagne.
     * @return bool
     */
    private static function closed(int $campaignid): bool {
        global $DB;
        return $DB->get_field('ose_campaign', 'state', ['id' => $campaignid]) === campaign_manager::STATE_CLOTUREE;
    }

    /**
     * Note l'échec d'un recalcul.
     *
     * @param int $runid Recalcul.
     * @param string $message Message.
     */
    public static function fail(int $runid, string $message): void {
        global $DB;

        $DB->update_record('ose_recalc_run', (object) ['id' => $runid, 'message' => $message, 'timemodified' => time()]);
    }
}
