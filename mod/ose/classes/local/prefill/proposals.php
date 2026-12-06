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
use mod_ose\local\connector\hp_controls;
use mod_ose\local\journal;
use mod_ose\local\source\batch_manager;

/**
 * Propositions d'arbitrage du validateur (règles particulières P1 à P5).
 *
 * La génération n'applique aucune règle particulière : elle relève les situations concernées et
 * en fait des propositions, que le validateur accepte (éventuellement avec une autre valeur) ou
 * écarte, avec un motif. Une proposition acceptée crée ou modifie des lignes avec la mention
 * « arbitrage du validateur » ; elle est réappliquée à chaque nouvelle génération.
 *
 * - P1 : congé, repères d'eqTD (cours planifiés sur la période, forfait hebdomadaire) ;
 * - P2 : surcharge RH ; les heures relèvent du contexte de surcharge, quel que soit le service, et le
 *   repère clinique (écart des heures de l'agent à la moyenne de son service) n'est qu'une aide ;
 * - P3 : TC de la période d'été à convertir ;
 * - P4 : séances non décomptées signalées pour un statut (soutenances, examens blancs) ;
 * - P5 : agent à faible activité, à exclure ou à garder.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proposals {
    /** Congé. */
    const P1 = 'p1';
    /** Surcharge RH. */
    const P2 = 'p2';
    /** TC d'été. */
    const P3 = 'p3';
    /** Séances signalées pour un statut. */
    const P4 = 'p4';
    /** Faible activité. */
    const P5 = 'p5';
    /** Toutes les règles. */
    const KINDS = [self::P1, self::P2, self::P3, self::P4, self::P5];
    /** Règles pour lesquelles le validateur peut retenir une autre valeur. */
    const WITH_VALUE = [self::P1, self::P2];

    /** En attente. */
    const STATE_PENDING = 'pending';
    /** Acceptée. */
    const STATE_ACCEPTED = 'accepted';
    /** Écartée. */
    const STATE_DISMISSED = 'dismissed';

    /** Accepter. */
    const ACTION_ACCEPT = 'accept';
    /** Écarter. */
    const ACTION_DISMISS = 'dismiss';

    /**
     * Relève les propositions d'un paquet d'agents.
     *
     * @param run_context $context Génération en cours.
     * @param int[] $agentids Agents.
     */
    public static function refresh(run_context $context, array $agentids): void {
        global $DB;

        if (!$agentids) {
            return;
        }
        $settings = $context->settings;
        $campaignid = (int) $context->campaign->id;
        [$insql, $params] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
        $lines = [];
        $records = $DB->get_recordset_select(
            'ose_prefill_line',
            "campaignid = :campaignid AND runid = :runid
            AND agentid $insql AND rubric IN (:teaching, :continuing) AND origin <> :proposal",
            $params + [
            'campaignid' => $campaignid, 'runid' => $context->run->id, 'teaching' => line_builder::TEACHING,
            'continuing' => line_builder::CONTINUING, 'proposal' => generator::ORIGIN_PROPOSAL],
            'id ASC',
            'id, agentid, rubric, ref, data, eqtd'
        );
        foreach ($records as $record) {
            $record->data = (array) json_decode((string) $record->data, true);
            $lines[(int) $record->agentid][] = $record;
        }
        $records->close();
        $services = self::service_hours($context);
        $summer = [$settings->text('hp_type_ete'), hp_controls::month_day($settings->text('tc_ete_debut')),
            hp_controls::month_day($settings->text('tc_ete_fin'))];
        $signalled = self::signalled_sessions($context, $agentids);
        $threshold = $settings->number('seuil_activite_faible');

        foreach ($agentids as $agentid) {
            $agent = $context->agent($agentid);
            if (!$agent) {
                continue;
            }
            $mine = $lines[$agentid] ?? [];
            // P1 : congé.
            if ($agent->onleave && $agent->leavestart && $agent->leaveend >= $agent->leavestart) {
                $start = date('Y-m-d', (int) $agent->leavestart);
                $end = date('Y-m-d', (int) $agent->leaveend);
                $planned = 0.0;
                foreach ($mine as $line) {
                    $date = (string) ($line->data[$settings->field_id('date')] ?? '');
                    if ($line->rubric === line_builder::TEACHING && $date >= $start && $date <= $end) {
                        $planned += (float) $line->eqtd;
                    }
                }
                $days = intdiv((int) $agent->leaveend - (int) $agent->leavestart, DAYSECS) + 1;
                $weekly = round((float) $settings->number('conge_repere_semaine') * $days / 7, 4);
                self::upsert($context, $agent, self::P1, 'p1:' . $agentid, ['start' => $start, 'end' => $end,
                    'days' => $days, 'planned' => round($planned, 4), 'weekly' => $weekly], 0);
            }
            // P2 : repère de surcharge, par service clinique ; les lignes du contexte de surcharge
            // se tranchent, elles, dans l'arbitrage par règle quel que soit le service.
            $coef = $settings->number('surcharge_coef');
            foreach ($services as $service => $hours) {
                if (!isset($hours[$agentid]) || $coef === null) {
                    continue;
                }
                $mean = array_sum($hours) / count($hours);
                $excess = $hours[$agentid] - $mean;
                if ($excess > 0) {
                    self::upsert($context, $agent, self::P2, 'p2:' . $agentid . ':' . substr(sha1((string) $service), 0, 16), [
                        'service' => (string) $service, 'hours' => round($hours[$agentid], 4), 'mean' => round($mean, 4),
                        'excess' => round($excess, 4), 'benchmark' => round($excess * $coef, 4)], 0);
                }
            }
            // P3 : TC de la période d'été.
            if ($summer[0] !== '' && $settings->text('tc_ete_type') !== '') {
                $covered = self::covered($campaignid, $agentid, self::P3, 'refs');
                $refs = [];
                $hours = 0.0;
                foreach ($mine as $line) {
                    $date = (string) ($line->data[$settings->field_id('date')] ?? '');
                    if (
                        ($line->data[$settings->field_id('type_heure')] ?? '') === $summer[0]
                            && hp_controls::in_period($date, $summer[1], $summer[2])
                            && !isset($covered[$line->ref])
                    ) {
                        $refs[] = $line->ref;
                        $hours += (float) ($line->data[$settings->field_id('heures')] ?? 0);
                    }
                }
                if ($refs) {
                    self::upsert($context, $agent, self::P3, 'p3:' . $agentid . ':' . sha1(implode(',', $refs)), [
                        'refs' => $refs, 'hours' => round($hours, 4), 'from' => $summer[0],
                        'to' => $settings->text('tc_ete_type')], count($refs));
                }
            }
            // P4 : séances non décomptées signalées pour le statut de l'agent.
            if (!empty($signalled[$agentid])) {
                $covered = self::covered($campaignid, $agentid, self::P4, 'sessions');
                $sessions = array_values(array_filter($signalled[$agentid], static function (array $session) use ($covered): bool {
                    return !isset($covered[$session['key']]);
                }));
                if ($sessions) {
                    self::upsert($context, $agent, self::P4, 'p4:' . $agentid . ':' . sha1(implode(
                        ',',
                        array_column($sessions, 'key')
                    )), ['sessions' => $sessions], count($sessions));
                }
            }
            // P5 : faible activité.
            if ($threshold !== null) {
                $total = 0.0;
                foreach ($mine as $line) {
                    $total += (float) $line->eqtd;
                }
                if ($total < $threshold) {
                    self::upsert($context, $agent, self::P5, 'p5:' . $agentid, ['total' => round($total, 4),
                        'threshold' => $threshold], 0);
                }
            }
        }
    }

    /**
     * Heures de clinique (S2) par service et par agent.
     *
     * @param run_context $context Génération en cours.
     * @return array Service => [agent => heures].
     */
    private static function service_hours(run_context $context): array {
        global $DB;

        $services = [];
        $records = $DB->get_recordset('ose_prefill_line', ['campaignid' => $context->campaign->id, 'runid' => $context->run->id,
            'sourcetype' => 'S2'], 'id ASC', 'id, agentid, data');
        foreach ($records as $record) {
            $data = (array) json_decode((string) $record->data, true);
            $service = trim((string) ($data['_info']['service'] ?? ''));
            if ($service !== '') {
                $services[$service][(int) $record->agentid] = ($services[$service][(int) $record->agentid] ?? 0)
                    + (float) str_replace(',', '.', (string) ($data['heures'] ?? 0));
            }
        }
        $records->close();
        return $services;
    }

    /**
     * Séances d'emploi du temps non décomptées et signalées, des agents dont le statut est signalé.
     *
     * @param run_context $context Génération en cours.
     * @param int[] $agentids Agents.
     * @return array Agent => séances (key, date, subject, hours, hourtype, signal, cursus, context, slot).
     */
    private static function signalled_sessions(run_context $context, array $agentids): array {
        global $DB;

        $statuses = $context->settings->words('hp_statuts_signales');
        $concerned = array_values(array_filter($agentids, static function (int $agentid) use ($context, $statuses): bool {
            $agent = $context->agent($agentid);
            return $agent && in_array($agent->status, $statuses, true);
        }));
        if (!$concerned) {
            return [];
        }
        $sourcedefs = $DB->get_records('ose_source_def', ['campaignid' => $context->campaign->id, 'sourcetype' => 'C1'], '', 'id');
        $result = [];
        foreach (batch_manager::current_for(array_keys($sourcedefs)) as $sourcedefid => $batch) {
            if ($batch->state !== batch_manager::STATE_ACCEPTED) {
                continue;
            }
            [$insql, $params] = $DB->get_in_or_equal($concerned, SQL_PARAMS_NAMED);
            $lines = $DB->get_recordset_select(
                'ose_source_line',
                "batchid = :batchid AND agentid $insql",
                $params + ['batchid' => $batch->id],
                'id ASC'
            );
            foreach ($lines as $line) {
                $data = (array) json_decode((string) $line->data, true);
                $signal = trim((string) ($data['signal'] ?? ''));
                if (($data['retained'] ?? '1') === '0' || ($data['counted'] ?? '') === '1' || $signal === '') {
                    continue;
                }
                $result[(int) $line->agentid][] = [
                    'key' => line_builder::source_key($line, (int) $sourcedefid),
                    'date' => (string) ($data['date'] ?? ''),
                    'subject' => (string) ($data['subject'] ?? ''),
                    'hours' => (string) ($data['hours'] ?? ''),
                    'hourtype' => (string) ($data['hourtype'] ?? ''),
                    'signal' => (string) $data['signal'],
                    'cursus' => (string) ($data['cursus'] ?? ''),
                    'context' => (string) ($data['context'] ?? ''),
                    'slot' => (string) ($data['slot'] ?? ''),
                ];
            }
            $lines->close();
        }
        return $result;
    }

    /**
     * Éléments déjà couverts par les propositions acceptées d'un agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param string $kind Règle.
     * @param string $field « refs » (identifiants de ligne) ou « sessions » (séances).
     * @return array Clé => vrai.
     */
    private static function covered(int $campaignid, int $agentid, string $kind, string $field): array {
        global $DB;

        $covered = [];
        $records = $DB->get_records('ose_prefill_proposal', ['campaignid' => $campaignid, 'agentid' => $agentid, 'kind' => $kind,
            'state' => self::STATE_ACCEPTED], '', 'id, data');
        foreach ($records as $record) {
            $data = (array) json_decode((string) $record->data, true);
            foreach ((array) ($data[$field] ?? []) as $item) {
                $covered[is_array($item) ? $item['key'] : $item] = true;
            }
        }
        return $covered;
    }

    /**
     * Crée ou met à jour une proposition ; une proposition déjà décidée n'est pas modifiée.
     *
     * @param run_context $context Génération en cours.
     * @param \stdClass $agent Agent.
     * @param string $kind Règle.
     * @param string $key Clé de la proposition.
     * @param array $data Repères et changement proposé.
     * @param int $linecount Nombre de lignes concernées.
     */
    private static function upsert(
        run_context $context,
        \stdClass $agent,
        string $kind,
        string $key,
        array $data,
        int $linecount
    ): void {
        global $DB;

        $now = time();
        $existing = $DB->get_record('ose_prefill_proposal', ['campaignid' => $context->campaign->id, 'proposalkey' => $key]);
        if ($existing) {
            $update = (object) ['id' => $existing->id, 'runid' => $context->run->id, 'timemodified' => $now];
            if ($existing->state === self::STATE_PENDING) {
                $update->data = json_encode($data, JSON_UNESCAPED_UNICODE);
                $update->linecount = $linecount;
            }
            $DB->update_record('ose_prefill_proposal', $update);
            return;
        }
        $DB->insert_record('ose_prefill_proposal', (object) ['campaignid' => $context->campaign->id,
            'runid' => $context->run->id, 'agentid' => $agent->id, 'kind' => $kind, 'proposalkey' => $key,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'linecount' => $linecount, 'state' => self::STATE_PENDING,
            'value' => null, 'reason' => '', 'decidedby' => 0, 'timedecided' => 0, 'timecreated' => $now,
            'timemodified' => $now]);
    }

    /**
     * Réapplique les propositions acceptées d'un paquet d'agents aux lignes préremplies.
     *
     * @param run_context $context Génération en cours.
     * @param int[] $agentids Agents.
     */
    public static function apply_accepted(run_context $context, array $agentids): void {
        global $DB;

        if (!$agentids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
        [$kindsql, $kindparams] = $DB->get_in_or_equal([self::P2, self::P3, self::P4], SQL_PARAMS_NAMED, 'kind');
        $records = $DB->get_records_select('ose_prefill_proposal', "campaignid = :campaignid AND state = :accepted
            AND agentid $insql AND kind $kindsql", $params + $kindparams + ['campaignid' => $context->campaign->id,
            'accepted' => self::STATE_ACCEPTED], 'id ASC');
        foreach ($records as $proposal) {
            self::apply($context, $proposal);
        }
    }

    /**
     * Applique une proposition acceptée aux lignes préremplies.
     *
     * @param run_context $context Génération en cours ou dernière génération.
     * @param \stdClass $proposal Proposition.
     */
    private static function apply(run_context $context, \stdClass $proposal): void {
        global $DB;

        $agent = $context->agent((int) $proposal->agentid);
        if (!$agent) {
            return;
        }
        $settings = $context->settings;
        $data = (array) json_decode((string) $proposal->data, true);
        $mention = get_string_manager()->get_string('prefill:arbitrated', 'mod_ose', (string) $proposal->reason, $context->lang());
        $flags = [line_builder::FLAG_ARBITRATED];
        switch ($proposal->kind) {
            case self::P2:
                if ($proposal->value === null) {
                    // Proposition acceptée avant que la valeur ne soit exigée : rien n'est appliqué d'office.
                    return;
                }
                $hours = \mod_ose\local\calc\decimal::of((string) $proposal->value)->to_string();
                $context->store(
                    $agent,
                    line_builder::TEACHING,
                    'P2:' . $proposal->proposalkey,
                    'P2',
                    null,
                    generator::ORIGIN_PROPOSAL,
                    ['intitule' => $data['service'], 'heures' => $hours,
                    'type_heure' => $settings->text('s2_type_defaut'), 'contexte' => $settings->text('contexte_surcharge'),
                    'realise' => $settings->text('realise_defaut'), 'commentaire' => $mention],
                    $flags,
                    ['service' => $data['service']],
                    (int) $proposal->id
                );
                break;
            case self::P3:
                foreach ((array) $data['refs'] as $ref) {
                    $line = $DB->get_record('ose_prefill_line', ['campaignid' => $context->campaign->id, 'ref' => $ref]);
                    if (!$line) {
                        continue;
                    }
                    $fields = (array) json_decode((string) $line->data, true);
                    $fields['type_heure'] = (string) $data['to'];
                    $fields['commentaire'] = self::with_mention((string) ($fields['commentaire'] ?? ''), $mention);
                    $info = $fields['_info'] ?? [];
                    unset($fields['_info']);
                    $line->eqtd = $settings->eqtd($line->rubric, $fields, $agent);
                    if ($info) {
                        $fields['_info'] = $info;
                    }
                    $line->data = json_encode($fields, JSON_UNESCAPED_UNICODE);
                    $line->flags = implode(',', array_unique(array_merge(run_context::split_flags($line->flags), $flags)));
                    $line->proposalid = $proposal->id;
                    $line->timemodified = time();
                    $DB->update_record('ose_prefill_line', $line);
                }
                break;
            case self::P4:
                foreach ((array) $data['sessions'] as $session) {
                    $context->store(
                        $agent,
                        line_builder::TEACHING,
                        'P4:' . $session['key'],
                        'C1',
                        null,
                        generator::ORIGIN_PROPOSAL,
                        ['cursus' => $session['cursus'], 'intitule' => $session['subject'],
                        'date' => $session['date'], 'heures' => $session['hours'], 'type_heure' => $session['hourtype'],
                        'contexte' => $session['context'] !== '' ? $session['context'] : $settings->text('contexte_defaut'),
                        'realise' => $settings->text('realise_defaut'), 'commentaire' => $mention],
                        $flags,
                        ['slot' => $session['slot'], 'signal' => $session['signal']],
                        (int) $proposal->id
                    );
                }
                break;
        }
    }

    /**
     * Commentaire complété de la mention d'arbitrage, sans la répéter.
     *
     * @param string $comment Commentaire.
     * @param string $mention Mention.
     * @return string
     */
    private static function with_mention(string $comment, string $mention): string {
        if ($comment === '' || $comment === $mention) {
            return $mention;
        }
        return strpos($comment, $mention) !== false ? $comment : $comment . ' — ' . $mention;
    }

    /**
     * Décide d'une ou plusieurs propositions en attente.
     *
     * @param \stdClass $campaign Campagne.
     * @param int[] $ids Propositions.
     * @param string $action « accept » ou « dismiss ».
     * @param string $reason Motif, obligatoire.
     * @param float[] $values Valeur retenue par proposition (P1, P2) : obligatoire pour les accepter, le repère
     *                        n'étant qu'une aide (règles particulières jamais appliquées d'office).
     * @return int Nombre de propositions décidées.
     */
    public static function decide(\stdClass $campaign, array $ids, string $action, string $reason, array $values = []): int {
        global $DB, $USER;

        if (!in_array($action, [self::ACTION_ACCEPT, self::ACTION_DISMISS], true)) {
            throw new \coding_exception('Unknown action: ' . $action);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        campaign_manager::require_not_closed($campaign);
        if (!$ids) {
            return 0;
        }
        $run = generator::latest_done((int) $campaign->id) ?? generator::latest((int) $campaign->id);
        if (!$run) {
            return 0;
        }
        $context = new run_context($campaign, $run);
        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $ids), SQL_PARAMS_NAMED);
        $records = $DB->get_records_select(
            'ose_prefill_proposal',
            "id $insql AND campaignid = :campaignid AND state = :pending",
            $params + ['campaignid' => $campaign->id, 'pending' => self::STATE_PENDING],
            'id ASC'
        );
        $published = publisher::published_agents((int) $campaign->id);
        if ($action === self::ACTION_ACCEPT) {
            foreach ($records as $proposal) {
                $value = $values[$proposal->id] ?? null;
                if (
                    in_array($proposal->kind, self::WITH_VALUE, true) && ($value === null || $value < 0
                        || ($proposal->kind === self::P2 && $value <= 0))
                ) {
                    // Le validateur fixe lui-même l'eqTD de congé ou les heures reconnues.
                    throw new \moodle_exception('error:prefillvaluerequired', 'mod_ose');
                }
            }
        }
        $decided = [];
        $transaction = $DB->start_delegated_transaction();
        foreach ($records as $proposal) {
            if (isset($published[$proposal->agentid])) {
                continue;
            }
            $now = time();
            $state = $action === self::ACTION_ACCEPT ? self::STATE_ACCEPTED : self::STATE_DISMISSED;
            $value = $action === self::ACTION_ACCEPT && in_array($proposal->kind, self::WITH_VALUE, true)
                ? (float) $values[$proposal->id] : null;
            // Mise à jour conditionnelle : une proposition tranchée entre-temps par un autre n'est pas reprise.
            $DB->execute("UPDATE {ose_prefill_proposal}
                             SET state = :state, reason = :reason, value = :value, decidedby = :userid,
                                 timedecided = :now1, timemodified = :now2
                           WHERE id = :id AND state = :pending", ['state' => $state, 'reason' => $reason, 'value' => $value,
                'userid' => $USER->id, 'now1' => $now, 'now2' => $now, 'id' => $proposal->id,
                'pending' => self::STATE_PENDING]);
            $current = $DB->get_record('ose_prefill_proposal', ['id' => $proposal->id], 'id, state, decidedby, timedecided');
            if (
                $current->state !== $state || (int) $current->decidedby !== (int) $USER->id
                    || (int) $current->timedecided !== $now
            ) {
                continue;
            }
            $proposal->state = $state;
            $proposal->reason = $reason;
            $proposal->value = $value;
            $proposal->decidedby = $USER->id;
            $proposal->timedecided = $now;
            $proposal->timemodified = $now;
            if ($proposal->state === self::STATE_ACCEPTED) {
                self::accept_effects($context, $proposal);
            }
            $decided[] = (int) $proposal->id;
        }
        if ($decided) {
            journal::add(
                $campaign->oseid,
                $campaign->id,
                'prefill_proposal_' . $action,
                'prefill_proposal',
                reset($decided),
                ['proposals' => $decided, 'reason' => $reason]
            );
        }
        $transaction->allow_commit();
        if ($decided) {
            \mod_ose\event\prefill_proposal_decided::create([
                'objectid' => $campaign->id,
                'context' => campaign_manager::context((int) $campaign->oseid),
                'other' => ['label' => $campaign->label, 'action' => $action, 'count' => count($decided)],
            ])->trigger();
        }
        return count($decided);
    }

    /**
     * Effets d'une proposition acceptée.
     *
     * @param run_context $context Dernière génération.
     * @param \stdClass $proposal Proposition.
     */
    private static function accept_effects(run_context $context, \stdClass $proposal): void {
        global $DB, $USER;

        $data = (array) json_decode((string) $proposal->data, true);
        switch ($proposal->kind) {
            case self::P1:
                if ($proposal->value === null) {
                    break;
                }
                $eqtd = (float) $proposal->value;
                $DB->update_record('ose_agent', (object) ['id' => $proposal->agentid, 'leaveeqtd' => $eqtd,
                    'timemodified' => time(), 'usermodified' => $USER->id]);
                // Le validateur a fixé ce congé : le jeu validé le retient aussi, comme un arbitrage P1.
                $record = \mod_ose\local\verification\verification_manager::agent_record(
                    (int) $proposal->campaignid,
                    (int) $proposal->agentid
                );
                $DB->update_record('ose_verif_agent', (object) ['id' => $record->id,
                    'leaveeqtd' => \mod_ose\local\calc\decimal::of((string) $proposal->value)->stored(), 'timemodified' => time()]);
                \mod_ose\local\calc\result_store::refresh_agent((int) $proposal->campaignid, (int) $proposal->agentid);
                break;
            case self::P5:
                $DB->update_record('ose_agent', (object) ['id' => $proposal->agentid, 'included' => 0,
                    'exclusionreason' => \core_text::substr((string) $proposal->reason, 0, 255), 'timemodified' => time(),
                    'usermodified' => $USER->id]);
                $DB->delete_records('ose_prefill_line', ['campaignid' => $proposal->campaignid, 'agentid' => $proposal->agentid]);
                break;
            default:
                self::apply($context, $proposal);
        }
    }

    /**
     * Propositions d'une campagne, filtrées.
     *
     * @param int $campaignid Campagne.
     * @param array $filters kind, state, agentid.
     * @param int $limitfrom Début.
     * @param int $limitnum Nombre.
     * @return array [propositions (avec lastname, firstname), total].
     */
    public static function get_list(int $campaignid, array $filters, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB;

        $where = 'p.campaignid = :campaignid';
        $params = ['campaignid' => $campaignid];
        foreach (['kind', 'state', 'agentid'] as $name) {
            if (!empty($filters[$name])) {
                $where .= " AND p.$name = :$name";
                $params[$name] = $filters[$name];
            }
        }
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {ose_prefill_proposal} p WHERE $where", $params);
        $records = $DB->get_records_sql("SELECT p.*, a.lastname, a.firstname
                                           FROM {ose_prefill_proposal} p
                                           JOIN {ose_agent} a ON a.id = p.agentid
                                          WHERE $where
                                       ORDER BY p.kind, a.lastname, a.firstname, p.id", $params, $limitfrom, $limitnum);
        return [$records, $total];
    }

    /**
     * Résumé lisible d'une proposition.
     *
     * @param \stdClass $proposal Proposition.
     * @return string
     */
    public static function describe(\stdClass $proposal): string {
        $data = (array) json_decode((string) $proposal->data, true);
        $a = [];
        foreach ($data as $name => $value) {
            if (is_scalar($value)) {
                $a[$name] = is_float($value) ? format_float($value, 2, true, true) : (string) $value;
            }
        }
        $a['count'] = (int) $proposal->linecount;
        if ($proposal->kind === self::P4) {
            $a['signals'] = implode(', ', array_unique(array_column((array) ($data['sessions'] ?? []), 'signal')));
        }
        return get_string('prefill:' . $proposal->kind . ':summary', 'mod_ose', (object) $a);
    }
}
