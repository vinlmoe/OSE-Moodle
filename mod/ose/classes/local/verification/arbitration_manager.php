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

use mod_ose\local\calc\decimal;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\journal;

/**
 * Arbitrages manuels du validateur (règles particulières P1 à P5) : tout ce qui sort du barème
 * général. Chaque arbitrage exige un motif et entre dans le registre, jamais modifié ; il peut
 * être annulé. Un modèle d'arbitrage est proposé l'année suivante, jamais rejoué
 * automatiquement.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class arbitration_manager {
    /**
     * Enregistre un arbitrage.
     *
     * Paramètres selon le type :
     * - manual : rubric, values, circuit ;
     * - leave : eqtd ;
     * - surcharge : lines, hours ;
     * - convert : lines, type ;
     * - replace : lines, rubric, values, circuit ;
     * - reclass : lines, circuit ;
     * - force : lines, action (validate ou refuse), circuit.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @param string $type Type d'arbitrage.
     * @param array $params Paramètres.
     * @param string $reason Motif.
     * @param int $userid Validateur.
     * @param bool $model Proposer comme modèle l'année suivante.
     * @param array $aids Aides que le validateur avait sous les yeux (arbitration_aid::snapshot), figées
     *      et scellées avec l'arbitrage.
     * @return \stdClass L'arbitrage.
     */
    public static function record(
        \stdClass $campaign,
        int $agentid,
        string $type,
        array $params,
        string $reason,
        int $userid,
        bool $model = false,
        array $aids = []
    ): \stdClass {
        global $DB;

        verification_manager::require_writable($campaign);
        if (!in_array($type, vocabulary::ARBITRATIONS, true) || in_array($type, vocabulary::ARBITRATIONS_RETIRED, true)) {
            throw new \moodle_exception('error:verifarbitration', 'mod_ose');
        }
        if (trim($reason) === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $tools = verification_manager::tools((int) $campaign->id);
        $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        decision_manager::require_pending_agent($campaign, $agentid);
        $lines = self::lines($campaign, $agentid, $type, $params);

        $arbitration = (object) [
            'campaignid' => $campaign->id,
            'agentid' => $agentid,
            'type' => $type,
            'ref' => '',
            'verifids' => json_encode(array_map('intval', array_keys($lines))),
            'rubric' => '',
            'data' => null,
            'eqtd' => null,
            'circuit' => '',
            'reason' => trim($reason),
            'model' => $model ? 1 : 0,
            'previous' => null,
            'userid' => $userid,
            'timecreated' => time(),
            'revoked' => 0,
            'revokedby' => 0,
            'timerevoked' => 0,
            'revokereason' => '',
            'aids' => json_encode($aids, JSON_UNESCAPED_UNICODE),
            'seal' => '',
            'sealversion' => 2,
            'revokeseal' => '',
        ];
        $first = $lines ? reset($lines) : null;
        $firstdata = $first && $first->data ? (array) (json_decode((string) $first->data, true)['values'] ?? []) : [];
        $firstrubric = $first && $first->data ? (string) (json_decode((string) $first->data, true)['rubric'] ?? $first->rubric)
            : '';

        switch ($type) {
            case vocabulary::ARBITRATION_MANUAL:
            case vocabulary::ARBITRATION_REPLACE:
                $arbitration->rubric = (string) ($params['rubric'] ?? '');
                $arbitration->data = json_encode((array) ($params['values'] ?? []));
                $arbitration->circuit = self::circuit($tools, (string) ($params['circuit'] ?? ''));
                break;
            case vocabulary::ARBITRATION_SURCHARGE:
                $hours = decimal::of((string) ($params['hours'] ?? ''));
                if (!$hours || !$first) {
                    throw new \moodle_exception('error:verifbase', 'mod_ose');
                }
                $line = verification_manager::corrected(
                    $tools,
                    ['rubric' => $firstrubric, 'data' => $firstdata],
                    ['base' => $hours->to_string()]
                );
                $arbitration->rubric = $line['rubric'];
                $arbitration->data = json_encode($line['data']);
                $arbitration->circuit = self::circuit($tools, $tools->settings->text('circuit_surcharge'));
                break;
            case vocabulary::ARBITRATION_LEAVE:
                $value = decimal::of((string) ($params['eqtd'] ?? ''));
                if (!$value || $value->cmp(decimal::zero()) < 0) {
                    throw new \moodle_exception('error:verifbase', 'mod_ose');
                }
                $record = verification_manager::agent_record((int) $campaign->id, $agentid);
                $arbitration->eqtd = $value->stored();
                $arbitration->previous = json_encode(['leaveeqtd' => $record->leaveeqtd]);
                break;
            case vocabulary::ARBITRATION_CONVERT:
                $target = (string) ($params['type'] ?? '');
                if ($target === '') {
                    throw new \moodle_exception('error:verifbase', 'mod_ose');
                }
                $arbitration->data = json_encode(['type' => $target]);
                $arbitration->circuit = self::circuit($tools, $target === $tools->settings->text('tc_ete_type')
                    ? $tools->settings->text('circuit_tc_ete') : $tools->default);
                break;
            case vocabulary::ARBITRATION_RECLASS:
                $arbitration->circuit = self::circuit($tools, (string) ($params['circuit'] ?? ''));
                break;
            case vocabulary::ARBITRATION_FORCE:
                $action = (string) ($params['action'] ?? '');
                if (!in_array($action, [vocabulary::ACTION_VALIDATE, vocabulary::ACTION_REFUSE], true)) {
                    throw new \moodle_exception('error:verifaction', 'mod_ose');
                }
                $arbitration->data = json_encode(['action' => $action]);
                $arbitration->circuit = $action === vocabulary::ACTION_REFUSE ? $tools->refuse
                    : self::circuit($tools, (string) ($params['circuit'] ?? ''));
                break;
        }
        if (in_array($type, vocabulary::ARBITRATIONS_WITH_LINE, true)) {
            if (!$tools->settings->rubric($arbitration->rubric)) {
                throw new \moodle_exception('error:verifdestination', 'mod_ose');
            }
            $prepared = verification_manager::prepare(
                $tools,
                $arbitration->rubric,
                (array) json_decode($arbitration->data, true),
                $agent
            );
            $arbitration->data = json_encode($prepared['data']);
            $arbitration->eqtd = $prepared['eqtd'] instanceof decimal ? $prepared['eqtd']->stored() : null;
        }

        // La chaîne des sceaux de la campagne est tenue sous verrou jusqu'à la validation de la
        // transaction : deux arbitrages simultanés ne se chaînent pas au même prédécesseur.
        arbitration_evidence::locked((int) $campaign->id, function () use (
            $campaign,
            $agentid,
            $type,
            $arbitration,
            $lines,
            $userid,
            $tools
): void {
            self::write($campaign, $agentid, $type, $arbitration, $lines, $userid, $tools);
        });

        journal::add($campaign->oseid, $campaign->id, 'verif_arbitration', 'agent', $agentid, [
            'arbitrationid' => (int) $arbitration->id, 'type' => $type,
        ]);
        verification_manager::trigger('\mod_ose\event\arbitration_recorded', $campaign, $agentid, (int) $arbitration->id, [
            'type' => $type,
        ]);
        return $DB->get_record('ose_arbitration', ['id' => $arbitration->id]);
    }

    /**
     * Écritures d'un arbitrage, dans une transaction : l'arbitrage et son sceau, sa ligne manuelle ou
     * les décisions sur les lignes qu'il désigne, l'état de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @param string $type Type d'arbitrage.
     * @param \stdClass $arbitration Arbitrage à enregistrer ; reçoit son identifiant.
     * @param \stdClass[] $lines Lignes en vérification désignées.
     * @param int $userid Validateur.
     * @param \stdClass $tools Outils de la vérification.
     */
    private static function write(
        \stdClass $campaign,
        int $agentid,
        string $type,
        \stdClass $arbitration,
        array $lines,
        int $userid,
        \stdClass $tools
    ): void {
        global $DB;

        declaration_manager::locked($agentid, function () use (
            $campaign,
            $agentid,
            $type,
            $arbitration,
            $lines,
            $userid,
            $tools,
            $DB
        ): void {
            if (
                $type === vocabulary::ARBITRATION_LEAVE && $DB->record_exists_select(
                    'ose_arbitration',
                    'campaignid = :campaignid AND agentid = :agentid AND type = :type AND revoked = 0',
                    ['campaignid' => $campaign->id, 'agentid' => $agentid, 'type' => $type]
                )
            ) {
                // Un seul eqTD de congé en vigueur : le précédent est annulé avant (ce que fait l'arbitrage
                // par règle), sinon son annulation rétablirait une valeur dépassée. Contrôlé sous le verrou de
                // l'agent, avant toute écriture ; le verrou reste tenu jusqu'à la validation qui suit.
                throw new \moodle_exception('error:leaveactive', 'mod_ose');
            }
            self::write_locked($campaign, $agentid, $type, $arbitration, $lines, $userid, $tools);
        });
    }

    /**
     * Écritures d'un arbitrage sous le verrou de l'agent, dans une transaction.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @param string $type Type d'arbitrage.
     * @param \stdClass $arbitration Arbitrage à enregistrer ; reçoit son identifiant.
     * @param \stdClass[] $lines Lignes en vérification désignées.
     * @param int $userid Validateur.
     * @param \stdClass $tools Outils de la vérification.
     */
    private static function write_locked(
        \stdClass $campaign,
        int $agentid,
        string $type,
        \stdClass $arbitration,
        array $lines,
        int $userid,
        \stdClass $tools
    ): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            declaration_manager::locked($agentid, function () use (
                $campaign,
                $agentid,
                $type,
                $arbitration,
                $lines,
                $userid,
                $tools,
                $DB
            ): void {
                $now = time();
                $arbitration->id = $DB->insert_record('ose_arbitration', $arbitration);
                if (in_array($type, vocabulary::ARBITRATIONS_WITH_LINE, true)) {
                    $arbitration->ref = vocabulary::MANUAL_PREFIX . $arbitration->id;
                    $verifid = $DB->insert_record('ose_verif_line', (object) [
                        'campaignid' => $campaign->id,
                        'agentid' => $agentid,
                        'lineid' => 0,
                        'initialid' => 0,
                        'arbitrationid' => $arbitration->id,
                        'ref' => $arbitration->ref,
                        'rubric' => $arbitration->rubric,
                        'nature' => classifier::NATURE_MANUAL,
                        'category' => $tools->classifier->category(
                            $arbitration->rubric,
                            (array) json_decode($arbitration->data, true)
                        ),
                        'uncertain' => 0,
                        'declaredeqtd' => $arbitration->eqtd,
                        'initialeqtd' => null,
                        'autostatus' => vocabulary::STATUS_VALIDATED,
                        'autocircuit' => $arbitration->circuit,
                        'autorule' => '',
                        'status' => '',
                        'circuit' => '',
                        'source' => vocabulary::SOURCE_ARBITRATION,
                        'decisionid' => 0,
                        'data' => null,
                        'eqtd' => null,
                        'replacedby' => 0,
                        'excluded' => 0,
                        'version' => 1,
                        'timemodified' => $now,
                        'usermodified' => $userid,
                    ]);
                    foreach ($lines as $line) {
                        $DB->update_record('ose_verif_line', (object) ['id' => $line->id, 'replacedby' => $verifid,
                            'version' => (int) $line->version + 1, 'timemodified' => $now, 'usermodified' => $userid]);
                        request_manager::close_for((int) $line->id);
                    }
                } else {
                    $arbitration->ref = implode(', ', array_map(static function ($line) {
                        return $line->ref;
                    }, $lines));
                }
                $DB->set_field('ose_arbitration', 'ref', \core_text::substr($arbitration->ref, 0, 30), ['id' => $arbitration->id]);
                if ($type === vocabulary::ARBITRATION_LEAVE) {
                    $record = verification_manager::agent_record((int) $campaign->id, $agentid);
                    $DB->update_record('ose_verif_agent', (object) ['id' => $record->id, 'leaveeqtd' => $arbitration->eqtd,
                        'timemodified' => $now]);
                }
            });
            if ($lines && !in_array($type, vocabulary::ARBITRATIONS_WITH_LINE, true)) {
                $versions = [];
                foreach ($lines as $line) {
                    $versions[(int) $line->id] = (int) $line->version;
                }
                $data = (array) json_decode((string) $arbitration->data, true);
                if ($type === vocabulary::ARBITRATION_CONVERT) {
                    foreach ($versions as $verifid => $version) {
                        $result = decision_manager::decide(
                            $campaign,
                            [$verifid => $version],
                            vocabulary::ACTION_CORRECT,
                            $arbitration->circuit,
                            ['type' => $data['type']],
                            $arbitration->reason,
                            $userid,
                            (int) $arbitration->id
                        );
                        if ($result['refused']) {
                            // Ligne changée entre l'affichage et l'envoi : rien n'est scellé, tout est défait.
                            throw new \moodle_exception('error:verifconcurrent', 'mod_ose');
                        }
                    }
                } else {
                    $action = $type === vocabulary::ARBITRATION_FORCE ? $data['action'] : vocabulary::ACTION_VALIDATE;
                    $circuit = $action === vocabulary::ACTION_REFUSE ? '' : $arbitration->circuit;
                    $result = decision_manager::decide(
                        $campaign,
                        $versions,
                        $action,
                        $circuit,
                        [],
                        $arbitration->reason,
                        $userid,
                        (int) $arbitration->id
                    );
                    if ($result['refused']) {
                        throw new \moodle_exception('error:verifconcurrent', 'mod_ose');
                    }
                }
            }
            verification_manager::apply_agent((int) $campaign->id, $agentid, $tools, $userid);
            arbitration_evidence::seal((int) $arbitration->id);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // Rien n'est écrit, et la transaction englobante (lot par règle) reste utilisable.
            $transaction->rollback($e);
        }
    }

    /**
     * Circuit connu, ou erreur.
     *
     * @param \stdClass $tools Outils.
     * @param string $circuit Circuit.
     * @return string
     */
    private static function circuit(\stdClass $tools, string $circuit): string {
        if (!isset($tools->circuits[$circuit])) {
            throw new \moodle_exception('error:verifcircuit', 'mod_ose');
        }
        return $circuit;
    }

    /**
     * Lignes visées par un arbitrage, toutes de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @param string $type Type.
     * @param array $params Paramètres.
     * @return \stdClass[]
     */
    private static function lines(\stdClass $campaign, int $agentid, string $type, array $params): array {
        global $DB;

        $needed = [vocabulary::ARBITRATION_SURCHARGE, vocabulary::ARBITRATION_CONVERT, vocabulary::ARBITRATION_REPLACE,
            vocabulary::ARBITRATION_RECLASS, vocabulary::ARBITRATION_FORCE];
        $ids = array_values(array_unique(array_map('intval', (array) ($params['lines'] ?? []))));
        if (!in_array($type, $needed, true)) {
            return [];
        }
        if (!$ids) {
            throw new \moodle_exception('error:verifnolines', 'mod_ose');
        }
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $lines = $DB->get_records_select(
            'ose_verif_line',
            "id $insql AND campaignid = :campaignid AND agentid = :agentid AND replacedby = 0",
            $inparams + ['campaignid' => $campaign->id, 'agentid' => $agentid],
            'id'
        );
        if (count($lines) !== count($ids)) {
            throw new \moodle_exception('error:verifnolines', 'mod_ose');
        }
        return $lines;
    }

    /**
     * Annule un arbitrage : ses lignes manuelles disparaissent, les lignes remplacées
     * reviennent, ses décisions sont annulées, le congé reprend sa valeur précédente.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $arbitrationid Arbitrage.
     * @param string $reason Motif.
     * @param int $userid Validateur.
     */
    public static function revoke(\stdClass $campaign, int $arbitrationid, string $reason, int $userid): void {
        global $DB;

        verification_manager::require_writable($campaign);
        if (trim($reason) === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $arbitration = $DB->get_record('ose_arbitration', ['id' => $arbitrationid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        if ($arbitration->revoked) {
            throw new \moodle_exception('error:statechanged', 'mod_ose');
        }
        $agentid = (int) $arbitration->agentid;
        decision_manager::require_pending_agent($campaign, $agentid);
        declaration_manager::locked($agentid, function () use ($campaign, $arbitration, $reason, $userid, $agentid, $DB): void {
            // Relu sous le verrou de l'agent : deux annulations simultanées n'en font qu'une, la seconde
            // est refusée au lieu de rejouer les retours en arrière.
            if ($DB->get_field('ose_arbitration', 'revoked', ['id' => $arbitration->id])) {
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            }
            $now = time();
            $transaction = $DB->start_delegated_transaction();
            try {
                $DB->update_record('ose_arbitration', (object) ['id' => $arbitration->id, 'revoked' => 1, 'revokedby' => $userid,
                    'timerevoked' => $now, 'revokereason' => trim($reason)]);
                $decisions = $DB->get_records('ose_verif_decision', ['arbitrationid' => $arbitration->id, 'revoked' => 0]);
                foreach ($decisions as $decision) {
                    $DB->update_record('ose_verif_decision', (object) ['id' => $decision->id, 'revoked' => 1,
                        'revokedby' => $userid, 'timerevoked' => $now, 'revokereason' => trim($reason)]);
                    $DB->execute('UPDATE {ose_verif_line} SET version = version + 1, usermodified = :userid, timemodified = :now
                                   WHERE id = :id', ['userid' => $userid, 'now' => $now, 'id' => $decision->verifid]);
                }
                foreach ($DB->get_records('ose_verif_line', ['arbitrationid' => $arbitration->id]) as $manual) {
                    foreach ($DB->get_records('ose_verif_line', ['replacedby' => $manual->id]) as $replaced) {
                        $DB->update_record('ose_verif_line', (object) ['id' => $replaced->id, 'replacedby' => 0,
                            'version' => (int) $replaced->version + 1, 'timemodified' => $now, 'usermodified' => $userid]);
                    }
                    $DB->delete_records('ose_verif_decision', ['verifid' => $manual->id]);
                    $DB->delete_records('ose_confirm_request', ['verifid' => $manual->id]);
                    $DB->delete_records('ose_verif_line', ['id' => $manual->id]);
                }
                if ($arbitration->type === vocabulary::ARBITRATION_LEAVE) {
                    $previous = (array) json_decode((string) $arbitration->previous, true);
                    $record = verification_manager::agent_record((int) $campaign->id, $agentid);
                    $DB->update_record('ose_verif_agent', (object) ['id' => $record->id,
                        'leaveeqtd' => $previous['leaveeqtd'] ?? null, 'timemodified' => $now]);
                }
                verification_manager::apply_agent((int) $campaign->id, $agentid, null, $userid);
                arbitration_evidence::seal_revocation((int) $arbitration->id);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        });
        journal::add($campaign->oseid, $campaign->id, 'verif_arbitration_revoked', 'agent', $agentid, [
            'arbitrationid' => $arbitrationid, 'reason' => trim($reason),
        ]);
        verification_manager::trigger('\mod_ose\event\verif_decision_revoked', $campaign, $agentid, $arbitrationid, [
            'arbitration' => 1,
        ]);
    }

    /** Colonnes triables du registre. */
    const SORTS = ['date' => 'r.timecreated, r.id', 'agent' => 'a.lastname, a.firstname, r.id', 'ref' => 'r.ref, r.id',
        'type' => 'r.type, r.id'];

    /**
     * Registre des arbitrages d'une campagne, ou d'un agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent, 0 pour tous.
     * @param array $filters search (agent ou identifiant), deptid, type, revoked (« 0 » actifs, « 1 » annulés).
     * @param string $sort Colonne de tri (SORTS).
     * @param string $dir Sens.
     * @param int $page Page.
     * @param int $perpage Lignes par page (0 : toutes).
     * @return \stdClass[] Avec agent, auteur, module et intitulé.
     */
    public static function register(
        int $campaignid,
        int $agentid = 0,
        array $filters = [],
        string $sort = 'date',
        string $dir = 'ASC',
        int $page = 0,
        int $perpage = 0
    ): array {
        global $DB;

        [$where, $params] = self::register_where($campaignid, $agentid, $filters);
        $order = self::SORTS[$sort] ?? self::SORTS['date'];
        if ($dir === 'DESC') {
            $order = implode(', ', array_map(static function (string $column): string {
                return trim($column) . ' DESC';
            }, explode(',', $order)));
        }
        $sql = "SELECT r.*, a.lastname AS agentlastname, a.firstname AS agentfirstname,
                       u.lastname AS userlastname, u.firstname AS userfirstname
                  FROM {ose_arbitration} r
                  JOIN {ose_agent} a ON a.id = r.agentid
             LEFT JOIN {user} u ON u.id = r.userid
                 WHERE $where
              ORDER BY $order";
        $rows = $DB->get_records_sql($sql, $params, $perpage ? $page * $perpage : 0, $perpage);
        // Un arbitrage sur des lignes existantes tire son module et son intitulé de la première
        // d'entre elles : toutes ces lignes sont lues en une requête.
        $firsts = [];
        foreach ($rows as $row) {
            $values = (array) json_decode((string) $row->data, true);
            if (!$values || isset($values['type']) || isset($values['action'])) {
                $ids = (array) json_decode((string) $row->verifids, true);
                if ($ids) {
                    $firsts[(int) $row->id] = (int) reset($ids);
                }
            }
        }
        $lines = $firsts ? $DB->get_records_list('ose_verif_line', 'id', array_unique(array_values($firsts)), '', 'id, data') : [];
        $settings = new \mod_ose\local\prefill\settings($campaignid);
        $modulefield = $settings->field_id('module');
        $titlefields = [$settings->field_id('intitule'), $settings->field_id('titre'), 'mission'];
        foreach ($rows as $row) {
            $values = (array) json_decode((string) $row->data, true);
            if (!$values || isset($values['type']) || isset($values['action'])) {
                $first = $lines[$firsts[(int) $row->id] ?? 0] ?? null;
                $values = $first && $first->data ? (array) (json_decode((string) $first->data, true)['values'] ?? []) : [];
            }
            $row->module = (string) ($values[$modulefield] ?? ($values[$settings->field_id('formation')]
                ?? ($values['instance'] ?? '')));
            $row->title = '';
            foreach ($titlefields as $field) {
                if (isset($values[$field])) {
                    $row->title = (string) $values[$field];
                    break;
                }
            }
        }
        return $rows;
    }

    /**
     * Registre filtré lu par paquets, pour l'export : il n'est jamais chargé en entier en mémoire.
     * L'ordre se termine toujours par l'identifiant, ce qui rend la lecture par pages stable.
     *
     * @param int $campaignid Campagne.
     * @param array $filters Filtres (voir register()).
     * @param string $sort Colonne de tri (SORTS).
     * @param string $dir Sens.
     * @param int $chunk Taille d'un paquet.
     * @return \Generator Arbitrages, comme register().
     */
    public static function register_stream(
        int $campaignid,
        array $filters = [],
        string $sort = 'date',
        string $dir = 'ASC',
        int $chunk = 500
    ): \Generator {
        for ($page = 0;; $page++) {
            $rows = self::register($campaignid, 0, $filters, $sort, $dir, $page, $chunk);
            foreach ($rows as $row) {
                yield $row;
            }
            if (count($rows) < $chunk) {
                return;
            }
        }
    }

    /**
     * Nombre d'arbitrages du registre filtré.
     *
     * @param int $campaignid Campagne.
     * @param array $filters Filtres (voir register()).
     * @return int
     */
    public static function register_count(int $campaignid, array $filters = []): int {
        global $DB;

        [$where, $params] = self::register_where($campaignid, 0, $filters);
        return $DB->count_records_sql("SELECT COUNT(1)
                                         FROM {ose_arbitration} r
                                         JOIN {ose_agent} a ON a.id = r.agentid
                                        WHERE $where", $params);
    }

    /**
     * Conditions du registre.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent, 0 pour tous.
     * @param array $filters Filtres.
     * @return array [SQL, paramètres]
     */
    private static function register_where(int $campaignid, int $agentid, array $filters): array {
        global $DB;

        $params = ['campaignid' => $campaignid];
        $where = ['r.campaignid = :campaignid'];
        if ($agentid) {
            $where[] = 'r.agentid = :agentid';
            $params['agentid'] = $agentid;
        }
        if (($filters['search'] ?? '') !== '') {
            $like = '%' . $DB->sql_like_escape((string) $filters['search']) . '%';
            $where[] = '(' . $DB->sql_like('a.lastname', ':s1', false, false) . ' OR '
                . $DB->sql_like('a.firstname', ':s2', false, false) . ' OR ' . $DB->sql_like('r.ref', ':s3', false, false) . ')';
            $params += ['s1' => $like, 's2' => $like, 's3' => $like];
        }
        if (!empty($filters['deptid'])) {
            $where[] = 'a.deptid = :deptid';
            $params['deptid'] = (int) $filters['deptid'];
        }
        if (($filters['type'] ?? '') !== '') {
            $where[] = 'r.type = :type';
            $params['type'] = (string) $filters['type'];
        }
        if (($filters['revoked'] ?? '') !== '') {
            $where[] = 'r.revoked = :revoked';
            $params['revoked'] = (int) $filters['revoked'];
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Modèles d'arbitrage de la campagne précédente pour un agent, retrouvé par son compte ou son
     * identifiant RH : proposés, jamais rejoués.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return \stdClass[]
     */
    public static function models(\stdClass $campaign, \stdClass $agent): array {
        global $DB;

        if (empty($campaign->previousid)) {
            return [];
        }
        $conditions = [];
        $params = ['previousid' => $campaign->previousid];
        if ($agent->userid) {
            $conditions[] = 'a.userid = :userid';
            $params['userid'] = $agent->userid;
        }
        if ((string) $agent->hrid !== '') {
            $conditions[] = 'a.hrid = :hrid';
            $params['hrid'] = $agent->hrid;
        }
        if (!$conditions) {
            return [];
        }
        // Un type retiré (ligne d'ajustement) ne se propose plus comme modèle : il ne s'enregistrerait pas.
        [$retiredsql, $retiredparams] = $DB->get_in_or_equal(
            vocabulary::ARBITRATIONS_RETIRED,
            SQL_PARAMS_NAMED,
            'retired',
            false
        );
        $sql = "SELECT r.*
                  FROM {ose_arbitration} r
                  JOIN {ose_agent} a ON a.id = r.agentid
                 WHERE r.campaignid = :previousid AND r.model = 1 AND r.revoked = 0 AND r.type $retiredsql
                   AND (" . implode(' OR ', $conditions) . ")
              ORDER BY r.timecreated, r.id";
        return $DB->get_records_sql($sql, $params + $retiredparams);
    }
}
