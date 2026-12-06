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

namespace mod_ose\local\verification;

use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\journal;

/**
 * Décisions du validateur, sur une ligne, une sélection ou un groupe (agent + rubrique).
 *
 * Chaque décision porte la version de la ligne affichée : si la ligne a changé depuis, la
 * décision est refusée pour cette ligne, sans rien écraser, avec l'auteur et la date du
 * changement concurrent. Une décision n'est jamais modifiée : elle est annulée au besoin, tant
 * que la campagne n'est pas clôturée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class decision_manager {
    /**
     * Vérifie une décision avant de l'enregistrer.
     *
     * @param \stdClass $tools Outils.
     * @param string $action Action.
     * @param string $circuit Circuit.
     * @param array $data Données (destination, base, type, demande).
     * @param string $reason Motif.
     * @param bool $group Décision de groupe.
     */
    public static function check(
        \stdClass $tools,
        string $action,
        string $circuit,
        array $data,
        string $reason,
        bool $group
    ): void {
        $allowed = $group ? vocabulary::GROUP_ACTIONS : vocabulary::ACTIONS;
        if (!in_array($action, $allowed, true)) {
            throw new \moodle_exception('error:verifaction', 'mod_ose');
        }
        if ($action !== vocabulary::ACTION_VALIDATE && trim($reason) === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        if ($action === vocabulary::ACTION_VALIDATE && !isset($tools->circuits[$circuit])) {
            throw new \moodle_exception('error:verifcircuit', 'mod_ose');
        }
        if ($circuit !== '' && !isset($tools->circuits[$circuit])) {
            throw new \moodle_exception('error:verifcircuit', 'mod_ose');
        }
        if ($action === vocabulary::ACTION_MOVE) {
            $rubric = (string) ($data['rubric'] ?? '');
            if ($rubric === '' && $circuit === '') {
                throw new \moodle_exception('error:verifdestination', 'mod_ose');
            }
            if ($rubric !== '' && !in_array($rubric, $tools->settings->list('rubriques_destination'), true)) {
                throw new \moodle_exception('error:verifdestination', 'mod_ose');
            }
            if ($rubric !== '' && \mod_ose\local\calc\decimal::of((string) ($data['base'] ?? '')) === null) {
                throw new \moodle_exception('error:verifbase', 'mod_ose');
            }
        }
        if ($action === vocabulary::ACTION_CORRECT) {
            $base = (string) ($data['base'] ?? '');
            if (($base === '' || \mod_ose\local\calc\decimal::of($base) === null) && (string) ($data['type'] ?? '') === '') {
                throw new \moodle_exception('error:verifbase', 'mod_ose');
            }
        }
        if ($action === vocabulary::ACTION_CONFIRM) {
            request_manager::check($data);
        }
    }

    /**
     * Décide d'une ou de plusieurs lignes, dans une transaction.
     *
     * @param \stdClass $campaign Campagne.
     * @param int[] $versions Ligne en vérification => version affichée.
     * @param string $action Action.
     * @param string $circuit Circuit.
     * @param array $data Données.
     * @param string $reason Motif.
     * @param int $userid Validateur.
     * @param int $arbitrationid Arbitrage qui porte la décision.
     * @return array ['applied' => int[] décisions, 'refused' => [verifid => ['userid', 'time', 'ref']]]
     */
    public static function decide(
        \stdClass $campaign,
        array $versions,
        string $action,
        string $circuit,
        array $data,
        string $reason,
        int $userid,
        int $arbitrationid = 0
    ): array {
        global $DB;

        verification_manager::require_writable($campaign);
        $tools = verification_manager::tools((int) $campaign->id);
        self::check($tools, $action, $circuit, $data, $reason, false);
        if (in_array($action, [vocabulary::ACTION_MOVE, vocabulary::ACTION_CORRECT], true) && count($versions) > 1) {
            throw new \moodle_exception('error:verifsingle', 'mod_ose');
        }
        $rows = [];
        foreach (array_keys($versions) as $verifid) {
            $row = $DB->get_record('ose_verif_line', ['id' => $verifid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
            $rows[(int) $row->agentid][] = $row;
        }
        self::require_justified($campaign, array_merge(...array_values($rows)), $action);
        $applied = [];
        $refused = [];
        $created = [];
        // Tous les agents visés sont verrouillés avant la transaction et ne sont rendus qu'après
        // sa validation : une décision concurrente lit toujours l'état validé, jamais un état en
        // cours d'écriture (le verrou de chaque agent, repris dans la boucle, est réentrant).
        declaration_manager::locked_many(array_keys($rows), function () use (
            $campaign,
            $rows,
            $versions,
            $action,
            $circuit,
            $data,
            $reason,
            $userid,
            $arbitrationid,
            &$applied,
            &$refused,
            &$created,
            $DB
        ): void {
            $transaction = $DB->start_delegated_transaction();
            foreach ($rows as $agentid => $agentrows) {
                declaration_manager::locked($agentid, function () use (
                    $campaign,
                    $agentid,
                    $agentrows,
                    $versions,
                    $action,
                    $circuit,
                    $data,
                    $reason,
                    $userid,
                    $arbitrationid,
                    &$applied,
                    &$refused,
                    &$created,
                    $DB
                ): void {
                    self::require_pending_agent($campaign, $agentid);
                    $now = time();
                    foreach ($agentrows as $row) {
                        $current = $DB->get_record('ose_verif_line', ['id' => $row->id], '*', MUST_EXIST);
                        if ((int) $current->version !== (int) $versions[$row->id]) {
                            $refused[(int) $row->id] = self::competitor($current);
                            continue;
                        }
                        if ($current->replacedby) {
                            $refused[(int) $row->id] = self::competitor($current);
                            continue;
                        }
                        $decision = (object) [
                            'campaignid' => $campaign->id,
                            'agentid' => $agentid,
                            'verifid' => $row->id,
                            'rubric' => $current->rubric,
                            'scope' => vocabulary::DECISION_LINE,
                            'action' => $action,
                            'circuit' => $circuit,
                            'data' => json_encode($data),
                            'reason' => trim($reason),
                            'previous' => self::snapshot($current),
                            'version' => (int) $current->version,
                            'arbitrationid' => $arbitrationid,
                            'userid' => $userid,
                            'timecreated' => $now,
                            'revoked' => 0,
                            'revokedby' => 0,
                            'timerevoked' => 0,
                            'revokereason' => '',
                        ];
                        $decision->id = $DB->insert_record('ose_verif_decision', $decision);
                        self::touch((int) $row->id, $userid, $now);
                        if ($action === vocabulary::ACTION_CONFIRM) {
                            request_manager::open($campaign, $current, $decision, $data, $userid);
                        } else {
                            request_manager::close_for((int) $row->id);
                        }
                        $applied[] = (int) $decision->id;
                        $created[] = $decision;
                    }
                    verification_manager::apply_agent((int) $campaign->id, $agentid, null, $userid);
                });
            }
            $transaction->allow_commit();
        });
        foreach ($created as $decision) {
            journal::add($campaign->oseid, $campaign->id, 'verif_line_decided', 'agent', $decision->agentid, [
                'verifid' => (int) $decision->verifid, 'action' => $action, 'circuit' => $circuit,
            ]);
            verification_manager::trigger(
                '\mod_ose\event\verif_line_decided',
                $campaign,
                (int) $decision->agentid,
                (int) $decision->id,
                ['action' => $action, 'scope' => vocabulary::DECISION_LINE]
            );
        }
        return ['applied' => $applied, 'refused' => $refused];
    }

    /**
     * Décide d'un groupe (agent + rubrique) : s'applique à ses lignes qui n'ont pas de décision
     * propre. Refusée si une de ces lignes a changé depuis l'affichage.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @param string $rubric Rubrique.
     * @param int[] $versions Lignes du groupe affichées => version.
     * @param string $action Action.
     * @param string $circuit Circuit.
     * @param string $reason Motif.
     * @param int $userid Validateur.
     * @return array ['applied' => int[] décisions, 'refused' => [verifid => ...]]
     */
    public static function decide_group(
        \stdClass $campaign,
        int $agentid,
        string $rubric,
        array $versions,
        string $action,
        string $circuit,
        string $reason,
        int $userid
    ): array {
        global $DB;

        verification_manager::require_writable($campaign);
        $tools = verification_manager::tools((int) $campaign->id);
        self::check($tools, $action, $circuit, [], $reason, true);
        $result = ['applied' => [], 'refused' => []];
        $decision = null;
        declaration_manager::locked($agentid, function () use (
            $campaign,
            $agentid,
            $rubric,
            $versions,
            $action,
            $circuit,
            $reason,
            $userid,
            &$result,
            &$decision,
            $DB
        ): void {
            self::require_pending_agent($campaign, $agentid);
            // Les lignes remplacées par un arbitrage ne sont plus décidées ; une ligne apparue depuis
            // l'affichage (absente des versions transmises) fait refuser la décision groupée.
            $rows = $DB->get_records('ose_verif_line', ['campaignid' => $campaign->id, 'agentid' => $agentid,
                'rubric' => $rubric, 'arbitrationid' => 0, 'replacedby' => 0]);
            $active = verification_manager::active_decisions((int) $campaign->id, $agentid)['line'];
            self::require_justified($campaign, array_filter($rows, static function ($row) use ($active): bool {
                return !isset($active[$row->id]);
            }), $action);
            foreach ($rows as $row) {
                $unseen = $versions && !isset($versions[$row->id]);
                if ($unseen || (isset($versions[$row->id]) && (int) $versions[$row->id] !== (int) $row->version)) {
                    $result['refused'][(int) $row->id] = self::competitor($row);
                }
            }
            if ($result['refused']) {
                return;
            }
            $now = time();
            $transaction = $DB->start_delegated_transaction();
            $decision = (object) [
                'campaignid' => $campaign->id,
                'agentid' => $agentid,
                'verifid' => 0,
                'rubric' => $rubric,
                'scope' => vocabulary::DECISION_GROUP,
                'action' => $action,
                'circuit' => $circuit,
                'data' => json_encode([]),
                'reason' => trim($reason),
                'previous' => json_encode(array_map(static function ($row) {
                    return json_decode(self::snapshot($row), true);
                }, array_values($rows))),
                'version' => 0,
                'arbitrationid' => 0,
                'userid' => $userid,
                'timecreated' => $now,
                'revoked' => 0,
                'revokedby' => 0,
                'timerevoked' => 0,
                'revokereason' => '',
            ];
            $decision->id = $DB->insert_record('ose_verif_decision', $decision);
            $active = verification_manager::active_decisions((int) $campaign->id, $agentid)['line'];
            foreach ($rows as $row) {
                if (!isset($active[$row->id])) {
                    self::touch((int) $row->id, $userid, $now);
                }
            }
            verification_manager::apply_agent((int) $campaign->id, $agentid, null, $userid);
            $transaction->allow_commit();
            $result['applied'][] = (int) $decision->id;
        });
        if ($decision) {
            journal::add($campaign->oseid, $campaign->id, 'verif_group_decided', 'agent', $agentid, [
                'rubric' => $rubric, 'action' => $action, 'circuit' => $circuit,
            ]);
            verification_manager::trigger(
                '\mod_ose\event\verif_line_decided',
                $campaign,
                $agentid,
                (int) $decision->id,
                ['action' => $action, 'scope' => vocabulary::DECISION_GROUP]
            );
        }
        return $result;
    }

    /**
     * Lignes en vérification dont la mission n'est pas justifiée, qu'elles viennent de la déclaration
     * ou, pour une déclaration traitée sur la base de l'initiale, de l'initiale.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $rows Lignes en vérification (lineid, initialid).
     * @return string[] Identifiant de ligne en vérification => référence.
     */
    public static function unjustified(\stdClass $campaign, array $rows): array {
        $declared = \mod_ose\local\activity\proof::missions_missing((int) $campaign->id, array_map(static function ($row): int {
            return (int) $row->lineid;
        }, $rows));
        $initial = \mod_ose\local\activity\proof::initial_missions_missing((int) $campaign->id, array_map(
            static function ($row): int {
                return (int) $row->lineid ? 0 : (int) $row->initialid;
            },
            $rows
        ));
        $missing = [];
        foreach ($rows as $key => $row) {
            $ref = (int) $row->lineid ? ($declared[(int) $row->lineid] ?? null) : ($initial[(int) $row->initialid] ?? null);
            if ($ref !== null) {
                $missing[$key] = $ref;
            }
        }
        return $missing;
    }

    /**
     * Refuse une décision qui validerait une mission dont le justificatif manque : le validateur le
     * verse lui-même sur la ligne, ou la refuse, ou demande une confirmation à l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $rows Lignes en vérification visées.
     * @param string $action Action.
     */
    private static function require_justified(\stdClass $campaign, array $rows, string $action): void {
        if (in_array($action, [vocabulary::ACTION_REFUSE, vocabulary::ACTION_CONFIRM], true)) {
            return;
        }
        $missing = self::unjustified($campaign, $rows);
        if ($missing) {
            throw new \moodle_exception('error:missionproofmissing', 'mod_ose', '', implode(', ', $missing));
        }
    }

    /**
     * Annule une décision : la ligne revient à la décision précédente en vigueur, ou à la
     * validation d'office.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $decisionid Décision.
     * @param string $reason Motif.
     * @param int $userid Validateur.
     */
    public static function revoke(\stdClass $campaign, int $decisionid, string $reason, int $userid): void {
        global $DB;

        verification_manager::require_writable($campaign);
        if (trim($reason) === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $decision = $DB->get_record('ose_verif_decision', ['id' => $decisionid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        if ($decision->revoked) {
            throw new \moodle_exception('error:statechanged', 'mod_ose');
        }
        $agentid = (int) $decision->agentid;
        declaration_manager::locked($agentid, function () use ($campaign, $decision, $reason, $userid, $agentid, $DB): void {
            self::require_pending_agent($campaign, $agentid);
            $now = time();
            $transaction = $DB->start_delegated_transaction();
            $DB->update_record('ose_verif_decision', (object) ['id' => $decision->id, 'revoked' => 1, 'revokedby' => $userid,
                'timerevoked' => $now, 'revokereason' => trim($reason)]);
            if ($decision->verifid) {
                self::touch((int) $decision->verifid, $userid, $now);
                if ($decision->action === vocabulary::ACTION_CONFIRM) {
                    request_manager::close_for((int) $decision->verifid);
                }
            } else {
                foreach (
                    $DB->get_records('ose_verif_line', ['campaignid' => $campaign->id, 'agentid' => $agentid,
                        'rubric' => $decision->rubric], '', 'id') as $row
                ) {
                    self::touch((int) $row->id, $userid, $now);
                }
            }
            verification_manager::apply_agent((int) $campaign->id, $agentid, null, $userid);
            $transaction->allow_commit();
        });
        journal::add($campaign->oseid, $campaign->id, 'verif_decision_revoked', 'agent', $agentid, [
            'decisionid' => $decisionid, 'reason' => trim($reason),
        ]);
        verification_manager::trigger('\mod_ose\event\verif_decision_revoked', $campaign, $agentid, $decisionid);
    }

    /**
     * Refuse une décision sur un agent validé : il faut d'abord le rouvrir.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     */
    public static function require_pending_agent(\stdClass $campaign, int $agentid): void {
        if (verification_manager::agent_record((int) $campaign->id, $agentid)->state === vocabulary::AGENT_VALIDATED) {
            throw new \moodle_exception('error:verifagentvalidated', 'mod_ose');
        }
    }

    /**
     * Fait avancer la version d'une ligne : une décision affichée sur l'ancienne version sera
     * refusée.
     *
     * @param int $verifid Ligne.
     * @param int $userid Auteur.
     * @param int $now Instant.
     */
    private static function touch(int $verifid, int $userid, int $now): void {
        global $DB;

        $DB->execute(
            'UPDATE {ose_verif_line} SET version = version + 1, usermodified = :userid, timemodified = :now WHERE id = :id',
            ['userid' => $userid, 'now' => $now, 'id' => $verifid]
        );
    }

    /**
     * Auteur et date du changement concurrent.
     *
     * @param \stdClass $row Ligne telle qu'elle est.
     * @return array
     */
    private static function competitor(\stdClass $row): array {
        return ['userid' => (int) $row->usermodified, 'time' => (int) $row->timemodified, 'ref' => (string) $row->ref];
    }

    /**
     * État d'une ligne, gardé avec la décision qui le change.
     *
     * @param \stdClass $row Ligne.
     * @return string JSON.
     */
    private static function snapshot(\stdClass $row): string {
        return json_encode(['status' => $row->status, 'circuit' => $row->circuit, 'eqtd' => $row->eqtd,
            'source' => $row->source, 'version' => (int) $row->version]);
    }

    /**
     * Effet d'une décision de groupe ou en lot, pour la page de confirmation : lignes touchées,
     * eqTD avant et après, lignes qui gardent leur décision propre.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $rows Lignes visées.
     * @param string $action Action.
     * @param string $circuit Circuit.
     * @param bool $group Décision de groupe.
     * @return array ['count', 'before', 'after', 'kept' => \stdClass[]]
     */
    public static function preview(\stdClass $campaign, array $rows, string $action, string $circuit, bool $group): array {
        global $DB;

        $tools = verification_manager::tools((int) $campaign->id);
        $before = \mod_ose\local\calc\decimal::zero();
        $after = \mod_ose\local\calc\decimal::zero();
        $kept = [];
        $count = 0;
        $agents = [];
        $active = [];
        foreach ($rows as $row) {
            if (!isset($active[$row->agentid])) {
                $active[$row->agentid] = verification_manager::active_decisions((int) $campaign->id, (int) $row->agentid)['line'];
                $agents[$row->agentid] = $DB->get_record('ose_agent', ['id' => $row->agentid]);
            }
            if ($group && isset($active[$row->agentid][$row->id])) {
                $kept[] = $row;
                continue;
            }
            if ($group && verification_manager::uncountable($row)) {
                continue;
            }
            $count++;
            $counted = in_array($row->status, [vocabulary::STATUS_VALIDATED], true) && $row->eqtd !== null
                && verification_manager::role($tools, (string) $row->circuit) !== vocabulary::ROLE_INFO;
            if ($counted) {
                $before = $before->add(\mod_ose\local\calc\decimal::of((string) $row->eqtd));
            }
            $declared = $row->declaredeqtd !== null ? \mod_ose\local\calc\decimal::of((string) $row->declaredeqtd) : null;
            $initial = $row->initialeqtd !== null ? \mod_ose\local\calc\decimal::of((string) $row->initialeqtd) : null;
            $value = null;
            switch ($action) {
                case vocabulary::ACTION_VALIDATE:
                    $value = verification_manager::uncountable($row)
                        || verification_manager::role($tools, $circuit) === vocabulary::ROLE_INFO ? null : $declared;
                    break;
                case vocabulary::ACTION_INITIAL:
                    $value = verification_manager::uncountable($row) ? null : $initial;
                    break;
            }
            if ($value) {
                $after = $after->add($value);
            }
        }
        return ['count' => $count, 'before' => $before->round(), 'after' => $after->round(), 'kept' => $kept];
    }
}
