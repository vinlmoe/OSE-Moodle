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
use mod_ose\local\prefill\proposals;

/**
 * Arbitrage par règle : le validateur tranche une règle particulière (P1 à P4) pour tous les agents
 * concernés sur une seule page, au lieu d'ouvrir chaque agent.
 *
 * Le lot ne change rien au principe : rien n'est appliqué d'office. Chaque agent coché reçoit la
 * valeur et le motif que le validateur a saisis pour lui (ou le motif commun), et devient un
 * arbitrage ordinaire, enregistré, figé avec ses aides et scellé séparément ; un échec sur un agent
 * n'empêche pas les autres. P5 (exclusion d'un agent) se décide sur la page de l'agent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_arbitration {
    /** Règles tranchées en lot. */
    const BATCH_KINDS = [proposals::P1, proposals::P2, proposals::P3, proposals::P4];

    /** Règles qui demandent une valeur saisie. */
    const WITH_VALUE = [proposals::P1, proposals::P2, proposals::P4];

    /** Règles qui portent sur des lignes en vérification. */
    const WITH_LINES = [proposals::P2, proposals::P3];

    /**
     * Nombre de repères par règle, pour les onglets.
     *
     * @param int $campaignid Campagne.
     * @return int[] Règle => nombre de repères.
     */
    public static function counts(int $campaignid): array {
        global $DB;

        $counts = array_fill_keys(proposals::KINDS, 0);
        $rows = $DB->get_records_sql('SELECT kind, COUNT(1) AS n FROM {ose_prefill_proposal} WHERE campaignid = :campaignid
                                      GROUP BY kind', ['campaignid' => $campaignid]);
        foreach ($rows as $row) {
            $counts[$row->kind] = (int) $row->n;
        }
        return $counts;
    }

    /**
     * Repères d'une règle, un par agent concerné, avec ce qu'il faut pour trancher.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $kind Règle.
     * @param int $deptid Département ; 0 pour tous.
     * @return \stdClass[] Proposition => repère (proposal, agent, summary, actionable, blocked, lines, target,
     *      arbitrations, seen).
     */
    public static function rows(\stdClass $campaign, string $kind, int $deptid = 0): array {
        global $DB;

        $params = ['campaignid' => $campaign->id, 'kind' => $kind];
        $where = 'p.campaignid = :campaignid AND p.kind = :kind';
        if ($deptid) {
            $where .= ' AND a.deptid = :deptid';
            $params['deptid'] = $deptid;
        }
        $records = $DB->get_records_sql("SELECT p.*
                                           FROM {ose_prefill_proposal} p
                                           JOIN {ose_agent} a ON a.id = p.agentid
                                          WHERE $where
                                       ORDER BY a.lastname, a.firstname, p.id", $params);
        if (!$records) {
            return [];
        }
        $agentids = array_values(array_unique(array_map(static function ($record): int {
            return (int) $record->agentid;
        }, $records)));
        [$insql, $inparams] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
        $agents = $DB->get_records_select('ose_agent', "id $insql", $inparams);
        $states = $DB->get_records_select_menu(
            'ose_verif_agent',
            "campaignid = :campaignid AND agentid $insql",
            $inparams + ['campaignid' => $campaign->id],
            '',
            'agentid, state'
        );
        $type = arbitration_aid::TYPE_FOR[$kind] ?? '';
        $rows = [];
        foreach ($records as $proposal) {
            $agentid = (int) $proposal->agentid;
            $row = (object) [
                'proposal' => $proposal,
                'agent' => $agents[$agentid],
                'summary' => proposals::describe($proposal),
                'type' => $type,
                'blocked' => '',
                'lines' => [],
                'target' => '',
                'arbitrations' => $type !== '' ? self::arbitrations((int) $campaign->id, $agentid, $type) : [],
            ];
            $row->seen = $row->arbitrations ? max(array_keys($row->arbitrations)) : 0;
            $data = (array) json_decode((string) $proposal->data, true);
            if ($type === '') {
                $row->blocked = 'exclusion';
            } else if (($states[$agentid] ?? vocabulary::AGENT_PENDING) === vocabulary::AGENT_VALIDATED) {
                $row->blocked = 'validated';
            } else if ($proposal->state === proposals::STATE_ACCEPTED && $kind !== proposals::P1) {
                // Accepté au préremplissage, le repère a déjà été appliqué aux lignes publiées.
                $row->blocked = 'applied';
            }
            if ($kind === proposals::P3) {
                $row->target = (string) ($data['to'] ?? '');
                $row->lines = self::line_labels(arbitration_aid::proposal_lines((int) $campaign->id, $agentid, $proposal));
            } else if ($kind === proposals::P2) {
                $row->lines = self::line_labels(self::service_lines((int) $campaign->id, $agentid, (string) ($data['service']
                    ?? '')));
            }
            if ($row->blocked === '' && in_array($kind, self::WITH_LINES, true) && !$row->lines) {
                $row->blocked = 'nolines';
            }
            $rows[(int) $proposal->id] = $row;
        }
        return $rows;
    }

    /**
     * Contrôle la saisie d'un lot : seuls les agents cochés comptent ; chacun doit avoir sa valeur,
     * ses lignes et un motif (le sien ou le motif commun).
     *
     * @param \stdClass[] $rows Repères (rows()).
     * @param string $kind Règle.
     * @param array $input selected, value, reason, lines (proposition => lignes), seen (proposition =>
     *      dernier arbitrage connu à l'affichage).
     * @param string $commonreason Motif commun.
     * @return array [arbitrages à enregistrer, erreurs par proposition].
     */
    public static function prepare(array $rows, string $kind, array $input, string $commonreason): array {
        $entries = [];
        $errors = [];
        foreach (array_keys(array_filter((array) ($input['selected'] ?? []))) as $proposalid) {
            $proposalid = (int) $proposalid;
            $row = $rows[$proposalid] ?? null;
            if (!$row || $row->blocked !== '') {
                $errors[$proposalid] = get_string('rulebatcherror:blocked', 'mod_ose');
                continue;
            }
            if ((int) ($input['seen'][$proposalid] ?? 0) !== $row->seen) {
                $errors[$proposalid] = get_string('rulebatcherror:changed', 'mod_ose');
                continue;
            }
            $reason = trim((string) ($input['reason'][$proposalid] ?? ''));
            $reason = $reason !== '' ? $reason : trim($commonreason);
            if ($reason === '') {
                $errors[$proposalid] = get_string('error:reasonrequired', 'mod_ose');
                continue;
            }
            $entry = (object) ['proposalid' => $proposalid, 'agentid' => (int) $row->agent->id, 'type' => $row->type,
                'reason' => $reason, 'value' => '', 'lines' => [], 'params' => []];
            if (in_array($kind, self::WITH_VALUE, true)) {
                $value = decimal::of(str_replace(',', '.', trim((string) ($input['value'][$proposalid] ?? ''))));
                $invalid = !$value || ($kind === proposals::P1 && $value->cmp(decimal::zero()) < 0)
                    || ($kind !== proposals::P1 && $value->is_zero());
                if ($invalid) {
                    $errors[$proposalid] = get_string('error:verifbase', 'mod_ose');
                    continue;
                }
                $entry->value = $value->to_string();
            }
            if (in_array($kind, self::WITH_LINES, true)) {
                $chosen = array_map('intval', array_keys(array_filter((array) ($input['lines'][$proposalid] ?? []))));
                $entry->lines = array_values(array_intersect($chosen, array_keys($row->lines)));
                if (!$entry->lines) {
                    $errors[$proposalid] = get_string('arbitrationlinesrequired', 'mod_ose');
                    continue;
                }
            }
            switch ($kind) {
                case proposals::P1:
                    $entry->params = ['eqtd' => $entry->value];
                    break;
                case proposals::P2:
                    $entry->params = ['lines' => $entry->lines, 'hours' => $entry->value];
                    break;
                case proposals::P3:
                    $entry->params = ['lines' => $entry->lines, 'type' => $row->target];
                    break;
                case proposals::P4:
                    $entry->params = ['eqtd' => $entry->value, 'label' => get_string('rulebatchlabel_p4', 'mod_ose')];
                    break;
            }
            $entries[$proposalid] = $entry;
        }
        return [$entries, $errors];
    }

    /**
     * Enregistre les arbitrages d'un lot, un par agent, chacun figé avec ses aides et scellé. Un agent
     * en échec (validé entre-temps, ligne changée…) n'empêche pas les autres.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $kind Règle.
     * @param \stdClass[] $entries Arbitrages contrôlés (prepare()).
     * @param string $commonreason Motif commun, figé avec chaque arbitrage du lot.
     * @param int $userid Validateur.
     * @return array [arbitrages enregistrés, erreurs par proposition].
     */
    public static function record(\stdClass $campaign, string $kind, array $entries, string $commonreason, int $userid): array {
        global $DB;

        verification_manager::require_writable($campaign);
        $tools = verification_manager::tools((int) $campaign->id);
        $batch = ['kind' => $kind, 'count' => count($entries), 'commonreason' => trim($commonreason)];
        $recorded = [];
        $errors = [];
        foreach ($entries as $proposalid => $entry) {
            try {
                $agent = $DB->get_record('ose_agent', ['id' => $entry->agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
                $params = $entry->params + ['circuit' => $tools->default];
                $aids = arbitration_aid::snapshot($tools, $campaign, $agent) + ['batch' => $batch];
                $recorded[$proposalid] = arbitration_manager::record(
                    $campaign,
                    (int) $agent->id,
                    $entry->type,
                    $params,
                    $entry->reason,
                    $userid,
                    false,
                    $aids
                );
            } catch (\moodle_exception $e) {
                $errors[$proposalid] = $e->getMessage();
            }
        }
        return [$recorded, $errors];
    }

    /**
     * Arbitrages en vigueur d'un type pour un agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param string $type Type d'arbitrage.
     * @return \stdClass[] Identifiant => arbitrage (id, ref, eqtd).
     */
    private static function arbitrations(int $campaignid, int $agentid, string $type): array {
        global $DB;

        return $DB->get_records(
            'ose_arbitration',
            ['campaignid' => $campaignid, 'agentid' => $agentid, 'type' => $type, 'revoked' => 0],
            'id',
            'id, ref, eqtd'
        );
    }

    /**
     * Lignes en vérification d'un agent dont l'intitulé ou le module nomme le service clinique d'un
     * repère P2 : ce sont des candidates, le validateur coche celles que l'arbitrage remplace.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param string $service Service clinique.
     * @return int[] Lignes.
     */
    private static function service_lines(int $campaignid, int $agentid, string $service): array {
        global $DB;

        $service = \core_text::strtolower(trim($service));
        if ($service === '') {
            return [];
        }
        $ids = [];
        $records = $DB->get_records(
            'ose_verif_line',
            ['campaignid' => $campaignid, 'agentid' => $agentid, 'replacedby' => 0],
            'id',
            'id, data'
        );
        foreach ($records as $record) {
            $values = (array) (json_decode((string) $record->data, true)['values'] ?? []);
            foreach (['intitule', 'module'] as $field) {
                $text = \core_text::strtolower((string) ($values[$field] ?? ''));
                if ($text !== '' && strpos($text, $service) !== false) {
                    $ids[] = (int) $record->id;
                    break;
                }
            }
        }
        return $ids;
    }

    /**
     * Libellés de lignes en vérification : identifiant, intitulé, eqTD déclaré.
     *
     * @param int[] $ids Lignes.
     * @return string[] Ligne => libellé.
     */
    private static function line_labels(array $ids): array {
        global $DB;

        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $labels = [];
        foreach ($DB->get_records_select('ose_verif_line', "id $insql", $params, 'id', 'id, ref, data, declaredeqtd') as $line) {
            $values = (array) (json_decode((string) $line->data, true)['values'] ?? []);
            $title = trim((string) ($values['intitule'] ?? ''));
            $labels[(int) $line->id] = $line->ref . ($title !== '' ? ' — ' . $title : '') . ' — '
                . get_string('verifeqtd', 'mod_ose') . ' ' . verification_view::number($line->declaredeqtd);
        }
        return $labels;
    }
}
