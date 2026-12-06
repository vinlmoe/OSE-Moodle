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
use mod_ose\local\journal;
use mod_ose\local\notification\mailer;
use mod_ose\local\source\batch_manager;

/**
 * Génération du préremplissage : tâche ad hoc relançable et idempotente.
 *
 * La génération avance par étapes (une par lot accepté, puis la reprise de la campagne
 * précédente, la revue par agent, les propositions d'arbitrage et la fin) et, dans chaque étape,
 * par paquets de lignes lus en base. Chaque paquet est écrit avec la position atteinte dans la
 * même transaction : après une panne, la génération reprend au paquet suivant, et les lignes déjà
 * écrites sont réécrites à l'identique (clé d'origine unique), sans doublon.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generator {
    /** En attente de la tâche. */
    const STATE_QUEUED = 'queued';
    /** En cours. */
    const STATE_RUNNING = 'running';
    /** Terminée. */
    const STATE_DONE = 'done';
    /** En échec : la tâche sera rejouée. */
    const STATE_FAILED = 'failed';

    /** Origine : ligne de source. */
    const ORIGIN_SOURCE = 'source';
    /** Origine : reprise de la campagne précédente. */
    const ORIGIN_PREVIOUS = 'previous';
    /** Origine : proposition acceptée par le validateur. */
    const ORIGIN_PROPOSAL = 'proposal';

    /** Origine : prévisionnel amont validé. */
    const ORIGIN_PLAN = 'plan';

    /** États de campagne où la génération peut être lancée. */
    const CAMPAIGN_STATES = [campaign_manager::STATE_CONTROLE, campaign_manager::STATE_DECLARATION];

    /** @var int Nombre d'éléments lus par paquet. */
    public static $chunksize = 200;

    /**
     * Dernière génération d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass|null
     */
    public static function latest(int $campaignid): ?\stdClass {
        global $DB;

        $runs = $DB->get_records('ose_prefill_run', ['campaignid' => $campaignid], 'id DESC', '*', 0, 1);
        return $runs ? reset($runs) : null;
    }

    /**
     * Dernière génération terminée d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass|null
     */
    public static function latest_done(int $campaignid): ?\stdClass {
        global $DB;

        $runs = $DB->get_records(
            'ose_prefill_run',
            ['campaignid' => $campaignid, 'state' => self::STATE_DONE],
            'id DESC',
            '*',
            0,
            1
        );
        return $runs ? reset($runs) : null;
    }

    /**
     * Vrai si une génération attend ou tourne.
     *
     * @param int $campaignid Campagne.
     * @return bool
     */
    public static function is_active(int $campaignid): bool {
        $run = self::latest($campaignid);
        return $run && in_array($run->state, [self::STATE_QUEUED, self::STATE_RUNNING, self::STATE_FAILED], true);
    }

    /**
     * Lance une génération, ou relance celle qui n'a pas abouti.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Qui lance, zéro pour une relance automatique.
     * @return \stdClass La génération.
     */
    public static function queue(\stdClass $campaign, int $userid): \stdClass {
        global $DB;

        if (!in_array($campaign->state, self::CAMPAIGN_STATES, true)) {
            throw new \moodle_exception('error:prefillstate', 'mod_ose');
        }
        $run = self::latest((int) $campaign->id);
        if (!$run || $run->state === self::STATE_DONE) {
            $now = time();
            $run = (object) ['campaignid' => $campaign->id, 'userid' => $userid, 'state' => self::STATE_QUEUED,
                'stages' => json_encode(self::stages($campaign)), 'stage' => 0, 'position' => 0, 'linecount' => 0,
                'message' => '', 'timecreated' => $now, 'timestarted' => 0, 'timefinished' => 0, 'timemodified' => $now];
            $run->id = $DB->insert_record('ose_prefill_run', $run);
            journal::add($campaign->oseid, $campaign->id, 'prefill_queued', 'prefill_run', $run->id, []);
        }
        $task = new \mod_ose\task\generate_prefill();
        $task->set_custom_data(['runid' => (int) $run->id]);
        if ($userid) {
            $task->set_userid($userid);
        }
        \core\task\manager::queue_adhoc_task($task, true);
        return $run;
    }

    /**
     * Étapes d'une génération : un lot accepté par source, puis les étapes communes.
     *
     * @param \stdClass $campaign Campagne.
     * @return array
     */
    private static function stages(\stdClass $campaign): array {
        global $DB;

        $sourcedefs = $DB->get_records('ose_source_def', ['campaignid' => $campaign->id], 'id', 'id, sourcetype');
        $stages = [];
        // Une source saisie par l'enseignant a un lot en vigueur par enseignant : une étape chacun.
        foreach (batch_manager::current_batches(array_keys($sourcedefs)) as $batch) {
            $sourcedefid = (int) $batch->sourcedefid;
            $type = $sourcedefs[$sourcedefid]->sourcetype;
            if ($batch->state !== batch_manager::STATE_ACCEPTED || $type === 'S6') {
                // Le calendrier des instances n'est lu qu'avec leur composition.
                continue;
            }
            $stages[] = ['kind' => $type === 'S7' ? 'members' : 'source', 'sourcedefid' => (int) $sourcedefid,
                'sourcetype' => $type, 'batchid' => (int) $batch->id];
        }
        // Le prévisionnel amont vient après les sources, qui l'emportent, et avant la reprise.
        $kinds = \mod_ose\local\plan\plan_manager::in_force($campaign) ? ['plan'] : [];
        foreach (array_merge($kinds, ['previous', 'review', 'proposals', 'finish']) as $kind) {
            $stages[] = ['kind' => $kind];
        }
        return $stages;
    }

    /**
     * Fait avancer une génération jusqu'à son terme.
     *
     * @param int $runid Génération.
     * @param int|null $maxchunks Nombre de paquets à traiter avant de s'arrêter (essais) ; nul pour aller au bout.
     * @return bool Vrai si la génération est terminée.
     */
    public static function process(int $runid, ?int $maxchunks = null): bool {
        global $DB;

        $run = $DB->get_record('ose_prefill_run', ['id' => $runid]);
        if (!$run || $run->state === self::STATE_DONE) {
            return true;
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_prefill')->get_lock('ose_run_' . $run->campaignid, 0);
        if (!$lock) {
            return false;
        }
        try {
            $run = $DB->get_record('ose_prefill_run', ['id' => $runid], '*', MUST_EXIST);
            $campaign = $DB->get_record('ose_campaign', ['id' => $run->campaignid], '*', MUST_EXIST);
            $DB->update_record('ose_prefill_run', (object) ['id' => $run->id, 'state' => self::STATE_RUNNING,
                'message' => '', 'timestarted' => $run->timestarted ?: time(), 'timemodified' => time()]);
            $context = new run_context($campaign, $run);
            $stages = (array) json_decode((string) $run->stages, true);
            $chunks = 0;
            while ((int) $run->stage < count($stages)) {
                if ($maxchunks !== null && $chunks >= $maxchunks) {
                    return false;
                }
                $transaction = $DB->start_delegated_transaction();
                [$finished, $position] = self::step($context, $stages[(int) $run->stage], (int) $run->position);
                $run->stage = $finished ? (int) $run->stage + 1 : (int) $run->stage;
                $run->position = $finished ? 0 : $position;
                $DB->update_record('ose_prefill_run', (object) ['id' => $run->id, 'stage' => $run->stage,
                    'position' => $run->position, 'timemodified' => time()]);
                if ($context->skipped) {
                    // Écrit avec la tranche : une reprise après panne ne compte pas deux fois.
                    journal::add(
                        $campaign->oseid,
                        $campaign->id,
                        'prefill_lines_skipped',
                        'prefill_run',
                        $run->id,
                        $context->skipped
                    );
                    $context->skipped = [];
                }
                $transaction->allow_commit();
                $chunks++;
            }
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Lignes de source écartées par une génération faute de rubrique au paramétrage.
     *
     * @param \stdClass $run Génération.
     * @return int[] Rubrique => lignes.
     */
    public static function skipped(\stdClass $run): array {
        global $DB;

        $skipped = [];
        $entries = $DB->get_records('ose_log', ['campaignid' => $run->campaignid, 'action' => 'prefill_lines_skipped',
            'objecttype' => 'prefill_run', 'objectid' => $run->id], 'id', 'id, detail');
        foreach ($entries as $entry) {
            foreach ((array) json_decode((string) $entry->detail, true) as $rubric => $count) {
                $skipped[$rubric] = ($skipped[$rubric] ?? 0) + (int) $count;
            }
        }
        return $skipped;
    }

    /**
     * Note l'échec d'une génération : elle reprendra où elle s'est arrêtée.
     *
     * @param int $runid Génération.
     * @param string $message Message.
     */
    public static function failed(int $runid, string $message): void {
        global $DB;

        $DB->update_record('ose_prefill_run', (object) ['id' => $runid, 'state' => self::STATE_FAILED,
            'message' => \core_text::substr($message, 0, 1000), 'timemodified' => time()]);
    }

    /**
     * Un paquet d'une étape.
     *
     * @param run_context $context Génération en cours.
     * @param array $stage Étape.
     * @param int $position Dernier élément traité.
     * @return array [étape terminée, nouvelle position].
     */
    private static function step(run_context $context, array $stage, int $position): array {
        switch ($stage['kind']) {
            case 'source':
            case 'members':
                return self::source_step($context, $stage, $position);
            case 'plan':
                return $context->each_agents($position, static function (array $agentids) use ($context): void {
                    self::plan_step($context, $agentids);
                });
            case 'previous':
                return self::previous_step($context, $position);
            case 'review':
                return $context->each_agents($position, static function (array $agentids) use ($context): void {
                    self::review($context, $agentids);
                });
            case 'proposals':
                return $context->each_agents($position, static function (array $agentids) use ($context): void {
                    proposals::refresh($context, $agentids);
                    proposals::apply_accepted($context, $agentids);
                });
            case 'finish':
                self::finish($context);
                return [true, 0];
        }
        return [true, 0];
    }

    /**
     * Un paquet de lignes d'un lot accepté.
     *
     * @param run_context $context Génération en cours.
     * @param array $stage Étape : sourcedefid, sourcetype, batchid.
     * @param int $position Dernière ligne traitée.
     * @return array
     */
    private static function source_step(run_context $context, array $stage, int $position): array {
        global $DB;

        $lines = $DB->get_records_select(
            'ose_source_line',
            'batchid = :batchid AND id > :position AND agentid IS NOT NULL',
            ['batchid' => $stage['batchid'], 'position' => $position],
            'id ASC',
            '*',
            0,
            self::$chunksize
        );
        $sessions = $stage['kind'] === 'members' ? $context->calendar() : [];
        foreach ($lines as $line) {
            $position = (int) $line->id;
            $agent = $context->agent((int) $line->agentid);
            if (!$agent) {
                continue;
            }
            if ($stage['kind'] === 'members') {
                $data = (array) json_decode((string) $line->data, true);
                $instance = line_builder::normalise((string) ($data['instance'] ?? ''));
                $items = $context->builder->from_membership($line, (int) $stage['sourcedefid'], $sessions[$instance] ?? [], $agent);
            } else {
                $items = $context->builder->from_source($line, (int) $stage['sourcedefid'], $agent);
            }
            foreach ($items as [$rubric, $key, $data, $flags, $info]) {
                $context->store(
                    $agent,
                    $rubric,
                    $key,
                    $stage['sourcetype'],
                    (int) $line->id,
                    self::ORIGIN_SOURCE,
                    $data,
                    $flags,
                    $info
                );
            }
        }
        return [count($lines) < self::$chunksize, $position];
    }

    /**
     * Lignes du prévisionnel amont validé : une ligne prévue que retrouve une ligne d'une source
     * n'en donne pas d'autre ; non retrouvée, elle est préremplie, réalisation à confirmer.
     *
     * @param run_context $context Contexte.
     * @param int[] $agentids Agents.
     */
    private static function plan_step(run_context $context, array $agentids): void {
        global $DB;

        $planlines = \mod_ose\local\plan\plan_manager::retained((int) $context->campaign->id, $agentids);
        if (!$planlines) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
        $prefilled = $DB->get_records_select(
            'ose_prefill_line',
            "campaignid = :campaignid AND runid = :runid AND origin = :origin AND agentid $insql",
            $params + ['campaignid' => $context->campaign->id, 'runid' => $context->run->id, 'origin' => self::ORIGIN_SOURCE],
            'id',
            'id, agentid, rubric, data'
        );
        $rules = new \mod_ose\local\declaration\line_rules($context->settings);
        $matcher = new \mod_ose\local\plan\plan_matcher($rules);
        $fed = [];
        foreach ($prefilled as $line) {
            $fed[$line->agentid . '|' . $line->rubric] = true;
        }
        $toconfirm = $context->settings->text('realise_a_confirmer');
        $flagmissing = \mod_ose\local\plan\plan_options::get($context->campaign)['flagmissing'];
        foreach ($matcher->compare($planlines, $prefilled)['planned'] as $item) {
            $planline = $item['line'];
            $agent = $context->agent((int) $planline->agentid);
            if ($item['matches'] || !$agent) {
                continue;
            }
            $data = $item['data'];
            foreach ($rules->realisation_fields((string) $planline->rubric) as $fieldid) {
                $data[$fieldid] = $toconfirm;
            }
            $flags = [line_builder::FLAG_PLAN];
            if ($flagmissing && isset($fed[$planline->agentid . '|' . $planline->rubric])) {
                $flags[] = line_builder::FLAG_PLANMISSING;
            }
            $context->store(
                $agent,
                (string) $planline->rubric,
                'PLAN:' . $planline->id,
                'plan',
                null,
                self::ORIGIN_PLAN,
                $data,
                $flags,
                []
            );
        }
    }

    /**
     * Un paquet de lignes de la déclaration validée de la campagne précédente.
     *
     * Coordinations absentes de l'offre de formation de l'année (clé : agent et module
     * normalisé), visites réalisées (à confirmer), formations et expertises.
     *
     * @param run_context $context Génération en cours.
     * @param int $position Dernière ligne traitée.
     * @return array
     */
    private static function previous_step(run_context $context, int $position): array {
        global $DB;

        $previous = $context->previous_campaign();
        if (!$previous) {
            return [true, 0];
        }
        // Les rubriques du dossier permanent n'ont pas à être reprises : le dossier les garde.
        $rubrics = array_values(array_diff(
            line_builder::FROM_PREVIOUS,
            \mod_ose\local\record\record_manager::rubrics($context->settings)
        ));
        if (!$rubrics) {
            return [true, 0];
        }
        [$insql, $params] = $DB->get_in_or_equal($rubrics, SQL_PARAMS_NAMED);
        $lines = $DB->get_records_select(
            'ose_line',
            "campaignid = :campaignid AND id > :position AND rubric $insql",
            $params + ['campaignid' => $previous->id, 'position' => $position],
            'id ASC',
            '*',
            0,
            self::$chunksize
        );
        $settings = $context->settings;
        $comment = get_string_manager()->get_string('prefill:previouscomment', 'mod_ose', null, $context->lang());
        $modules = [];
        foreach ($lines as $line) {
            $position = (int) $line->id;
            $agent = $context->agent_from_previous((int) $line->agentid);
            if (!$agent || !$settings->rubric($line->rubric) || $context->planned((int) $agent->id, (string) $line->ref)) {
                // Une ligne reprise au prévisionnel amont y a déjà été gardée, modifiée ou écartée.
                continue;
            }
            $old = (array) json_decode((string) $line->data, true);
            $data = $settings->fields($line->rubric, $old);
            if ($line->rubric === line_builder::COORDINATION) {
                if (!isset($modules[$agent->id])) {
                    $modules[$agent->id] = $context->coordination_modules((int) $agent->id);
                }
                $module = line_builder::normalise((string) ($data['module'] ?? ''));
                if ($module === '' || isset($modules[$agent->id][$module])) {
                    continue;
                }
                $modules[$agent->id][$module] = true;
                $data['nb_enseignants'] = '';
                $data['charge_edt'] = '';
            } else if ($line->rubric === line_builder::VISITS) {
                if (($data['realise'] ?? '') !== $settings->text('realise_defaut')) {
                    continue;
                }
                $data['realise'] = $settings->text('realise_a_confirmer');
                $data['commentaire'] = $comment;
            }
            if (array_key_exists('previsionnel', $data)) {
                $data['previsionnel'] = '';
            }
            $context->store(
                $agent,
                $line->rubric,
                'PREV:' . $line->ref . ':' . $agent->id,
                'previous',
                null,
                self::ORIGIN_PREVIOUS,
                $data,
                [line_builder::FLAG_PREVIOUS],
                []
            );
        }
        return [count($lines) < self::$chunksize, $position];
    }

    /**
     * Revue par agent : chevauchements de séances et membres de groupe sans réunion.
     *
     * @param run_context $context Génération en cours.
     * @param int[] $agentids Agents.
     */
    private static function review(run_context $context, array $agentids): void {
        global $DB;

        if (!$agentids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
        $lines = $DB->get_records_select('ose_prefill_line', "campaignid = :campaignid AND runid = :runid AND agentid $insql
            AND rubric IN (:teaching, :continuing, :meetings)", $params + ['campaignid' => $context->campaign->id,
            'runid' => $context->run->id, 'teaching' => line_builder::TEACHING, 'continuing' => line_builder::CONTINUING,
            'meetings' => line_builder::MEETINGS], 'id');
        $slots = [];
        $instances = [];
        foreach ($lines as $line) {
            $data = (array) json_decode((string) $line->data, true);
            $slot = preg_replace('/\s+/', '', (string) ($data['_info']['slot'] ?? ''));
            if ($line->rubric !== line_builder::MEETINGS && $slot !== '' && ($data['date'] ?? '') !== '') {
                $slots[$line->agentid . '|' . $data['date'] . '|' . \core_text::strtolower($slot)][] = (int) $line->id;
            }
            if ($line->rubric === line_builder::MEETINGS && $line->sourcetype !== 'S12') {
                $instances[$line->agentid][line_builder::normalise((string) ($data['instance'] ?? ''))] = true;
            }
        }
        $overlaps = [];
        foreach ($slots as $ids) {
            if (count($ids) > 1) {
                $overlaps = array_merge($overlaps, $ids);
            }
        }
        foreach ($lines as $line) {
            $flags = run_context::split_flags($line->flags);
            $flags = array_diff($flags, [line_builder::FLAG_OVERLAP]);
            if (in_array((int) $line->id, $overlaps, true)) {
                $flags[] = line_builder::FLAG_OVERLAP;
            }
            if ($line->sourcetype === 'S12') {
                $data = (array) json_decode((string) $line->data, true);
                $flags = array_diff($flags, [line_builder::FLAG_NOMEETING]);
                if (!isset($instances[$line->agentid][line_builder::normalise((string) ($data['instance'] ?? ''))])) {
                    $flags[] = line_builder::FLAG_NOMEETING;
                }
            }
            $text = implode(',', array_values(array_unique($flags)));
            if ($text !== $line->flags) {
                $DB->set_field('ose_prefill_line', 'flags', $text, ['id' => $line->id]);
            }
        }
    }

    /**
     * Fin de la génération : lignes disparues retirées, compléments des déclarations publiées.
     *
     * @param run_context $context Génération en cours.
     */
    private static function finish(run_context $context): void {
        global $DB;

        $campaign = $context->campaign;
        $run = $context->run;
        $DB->delete_records_select(
            'ose_prefill_line',
            'campaignid = :campaignid AND runid <> :runid',
            ['campaignid' => $campaign->id, 'runid' => $run->id]
        );
        $DB->delete_records_select(
            'ose_prefill_proposal',
            'campaignid = :campaignid AND runid <> :runid AND state = :pending',
            ['campaignid' => $campaign->id, 'runid' => $run->id, 'pending' => proposals::STATE_PENDING]
        );
        $added = publisher::complement($campaign, $run);
        $count = $DB->count_records('ose_prefill_line', ['campaignid' => $campaign->id]);
        $DB->update_record('ose_prefill_run', (object) ['id' => $run->id, 'state' => self::STATE_DONE, 'linecount' => $count,
            'message' => '', 'timefinished' => time(), 'timemodified' => time()]);
        journal::add(
            $campaign->oseid,
            $campaign->id,
            'prefill_generated',
            'prefill_run',
            $run->id,
            ['lines' => $count, 'complement' => $added]
        );
        \mod_ose\event\prefill_generated::create([
            'objectid' => $campaign->id,
            'context' => campaign_manager::context((int) $campaign->oseid),
            'other' => ['label' => $campaign->label, 'lines' => $count],
        ])->trigger();
        // Un lot accepté pendant la génération n'y figurait pas : une nouvelle génération le prendra.
        self::requeue_if_needed($campaign, true);
    }

    /**
     * Relance la génération quand un lot est accepté après la dernière génération, pour que les
     * déclarations déjà publiées reçoivent le complément.
     *
     * @param \stdClass $campaign Campagne.
     * @param bool $strict Vrai pour ne retenir que les lots acceptés après la seconde où la
     *                     génération a été lancée (à la fin d'une génération, pour ne pas boucler).
     * @return bool Vrai si une génération a été lancée.
     */
    public static function requeue_if_needed(\stdClass $campaign, bool $strict = false): bool {
        global $DB;

        $run = self::latest((int) $campaign->id);
        if (!$run || !in_array($campaign->state, self::CAMPAIGN_STATES, true)) {
            return false;
        }
        if ($run->state !== self::STATE_DONE) {
            // La génération en cours vérifiera à sa fin si un lot lui a échappé.
            return false;
        }
        $newer = $DB->record_exists_select(
            'ose_source_batch',
            'campaignid = :campaignid AND state = :accepted AND timedecided ' . ($strict ? '>' : '>=') . ' :since',
            ['campaignid' => $campaign->id, 'accepted' => batch_manager::STATE_ACCEPTED, 'since' => $run->timecreated]
        );
        if (!$newer) {
            return false;
        }
        self::queue($campaign, 0);
        return true;
    }
}
