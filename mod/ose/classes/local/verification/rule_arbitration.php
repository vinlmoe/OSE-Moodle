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
use mod_ose\local\import\table_reader;
use mod_ose\local\output\xlsx_stream;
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

    /** Colonnes du classeur, dans l'ordre ; les intitulés viennent des chaînes rulebatchcol_*. */
    const COLUMNS = ['proposal', 'agent', 'status', 'benchmark', 'prefill', 'inforce', 'select', 'value', 'target', 'label',
        'lines', 'reason'];

    /**
     * Intitulés reconnus à l'import, déjà normalisés, en plus de ceux de la langue courante : les
     * intitulés français et anglais du classeur exporté et leurs variantes courantes, quel que soit
     * le paquet de langue installé.
     */
    const ALIASES = [
        'proposal' => ['id', 'proposition', 'proposal', 'n', 'numero', 'numero du repere', 'benchmark number'],
        'agent' => ['agent', 'staff member', 'nom', 'name', 'enseignant'],
        'select' => ['arbitrer', 'arbitrate', 'x', 'arbitrer oui non', 'arbitrate yes no'],
        'value' => ['valeur', 'value', 'eqtd', 'heures', 'hours'],
        'target' => ['type cible', 'target', 'target type'],
        'label' => ['intitule', 'title', 'label', 'libelle'],
        'lines' => ['lignes', 'lines', 'refs', 'references'],
        'reason' => ['motif', 'reason', 'motif propre', 'own reason'],
    ];

    /** Réponses lues comme « oui » dans la colonne Arbitrer. */
    const YES = ['oui', 'yes', 'x', '1', 'vrai', 'true', 'o', 'y'];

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
                'linerefs' => [],
                'target' => '',
                'label' => $kind === proposals::P4 ? get_string('rulebatchlabel_p4', 'mod_ose') : '',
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
                $row->lines = self::line_labels(self::service_lines(
                    (int) $campaign->id,
                    $agentid,
                    (string) ($data['service'] ?? ''),
                    array_keys($row->arbitrations)
                ));
            }
            foreach ($row->lines as $lineid => $label) {
                $row->linerefs[$lineid] = explode(' — ', $label)[0];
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
     * @param array $input selected, value, reason, target (P3), label (P4), lines (proposition => lignes),
     *      seen (proposition => dernier arbitrage connu à l'affichage).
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
            // Un agent déjà arbitré pour cette règle : la nouvelle décision remplace l'ancienne, qui est
            // annulée avec le même motif ; rien ne s'efface, les deux restent au registre.
            $entry = (object) ['proposalid' => $proposalid, 'agentid' => (int) $row->agent->id, 'type' => $row->type,
                'reason' => $reason, 'value' => '', 'lines' => [], 'params' => [], 'target' => '', 'label' => '',
                'replace' => array_map('intval', array_keys($row->arbitrations))];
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
            if ($kind === proposals::P3) {
                $entry->target = trim((string) ($input['target'][$proposalid] ?? $row->target));
                if ($entry->target === '') {
                    $errors[$proposalid] = get_string('rulebatcherror:target', 'mod_ose');
                    continue;
                }
            }
            if ($kind === proposals::P4) {
                $entry->label = trim((string) ($input['label'][$proposalid] ?? $row->label));
            }
            switch ($kind) {
                case proposals::P1:
                    $entry->params = ['eqtd' => $entry->value];
                    break;
                case proposals::P2:
                    $entry->params = ['lines' => $entry->lines, 'hours' => $entry->value];
                    break;
                case proposals::P3:
                    $entry->params = ['lines' => $entry->lines, 'type' => $entry->target];
                    break;
                case proposals::P4:
                    $entry->params = ['eqtd' => $entry->value, 'label' => $entry->label];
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
            $revoked = false;
            try {
                $agent = $DB->get_record('ose_agent', ['id' => $entry->agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
                $params = $entry->params + ['circuit' => $tools->default];
                if ($entry->replace) {
                    // L'agent validé entre-temps est refusé avant toute annulation.
                    decision_manager::require_pending_agent($campaign, (int) $agent->id);
                    foreach ($entry->replace as $arbitrationid) {
                        arbitration_manager::revoke(
                            $campaign,
                            $arbitrationid,
                            get_string('rulebatchreplacedreason', 'mod_ose', $entry->reason),
                            $userid
                        );
                    }
                    $revoked = true;
                }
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
                $errors[$proposalid] = $e->getMessage() . ($revoked
                    ? ' ' . get_string('rulebatcherror:revokedonly', 'mod_ose') : '');
            }
        }
        return [$recorded, $errors];
    }

    /**
     * Écrit la grille d'une règle dans un classeur : une ligne par agent concerné, les colonnes à
     * remplir (Arbitrer, valeur, type cible, intitulé, lignes, motif) laissées telles qu'à l'écran.
     *
     * @param xlsx_stream $xlsx Classeur ouvert.
     * @param \stdClass[] $rows Repères (rows()).
     * @param string $kind Règle.
     */
    public static function export(xlsx_stream $xlsx, array $rows, string $kind): void {
        $xlsx->sheet(get_string('prefillkind_' . $kind, 'mod_ose'), array_map(static function (string $column): string {
            return get_string('rulebatchcol_' . $column, 'mod_ose');
        }, self::COLUMNS));
        foreach ($rows as $proposalid => $row) {
            $proposal = $row->proposal;
            $prefill = get_string('prefillproposalstate_' . $proposal->state, 'mod_ose');
            if ($row->blocked !== '') {
                $prefill .= ' — ' . get_string('rulebatchblocked_' . $row->blocked, 'mod_ose');
            }
            $xlsx->row([
                (int) $proposalid,
                trim($row->agent->lastname . ' ' . $row->agent->firstname),
                (string) $row->agent->status,
                $row->summary,
                $prefill,
                implode(', ', array_map(static function ($arbitration): string {
                    return $arbitration->ref . ($arbitration->eqtd !== null ? ' (' . verification_view::number($arbitration->eqtd)
                        . ')' : '');
                }, $row->arbitrations)),
                '',
                '',
                $row->target,
                $row->label,
                implode(', ', $row->linerefs),
                '',
            ]);
        }
    }

    /**
     * Relit un classeur rempli : il devient la saisie de la grille, à vérifier puis à confirmer.
     * Rien n'est écrit ici. Les colonnes sont reconnues dans n'importe quel ordre (accents, casse,
     * alias) ; une ligne vide est ignorée ; un repère inconnu ou une ligne introuvable est rapporté
     * avec son numéro de ligne.
     *
     * @param array $table Tableau lu (table_reader).
     * @param \stdClass[] $rows Repères (rows()).
     * @return array input (saisie de la grille), errors (par proposition), problems (textes), count (agents cochés).
     */
    public static function import(array $table, array $rows): array {
        $names = [];
        foreach (self::COLUMNS as $column) {
            $names[$column] = self::ALIASES[$column] ?? [];
            foreach (['en', 'fr'] as $lang) {
                $names[$column][] = table_reader::normalise_header(
                    get_string_manager()->get_string('rulebatchcol_' . $column, 'mod_ose', null, $lang)
                );
            }
        }
        $positions = [];
        foreach ($table['headers'] as $index => $header) {
            $normalised = table_reader::normalise_header((string) $header);
            foreach ($names as $column => $accepted) {
                if (!isset($positions[$column]) && in_array($normalised, $accepted, true)) {
                    $positions[$column] = $index;
                    break;
                }
            }
        }
        $result = ['input' => ['selected' => [], 'value' => [], 'reason' => [], 'target' => [], 'label' => [], 'lines' => [],
            'seen' => []], 'errors' => [], 'problems' => [], 'count' => 0];
        if (!isset($positions['proposal']) && !isset($positions['agent'])) {
            $column = get_string('rulebatchcol_proposal', 'mod_ose');
            $result['problems'][] = get_string('rulebatchimport:nocolumn', 'mod_ose', $column);
            return $result;
        }
        // Sans numéro de repère, l'agent est reconnu à son nom, s'il n'a qu'un repère pour la règle.
        $byname = [];
        foreach ($rows as $proposalid => $row) {
            $byname[table_reader::normalise_header($row->agent->lastname . ' ' . $row->agent->firstname)][] = $proposalid;
        }
        foreach ($rows as $proposalid => $row) {
            $result['input']['seen'][$proposalid] = $row->seen;
            $result['input']['lines'][$proposalid] = array_fill_keys(array_keys($row->lines), 1);
        }
        foreach ($table['rows'] as $line) {
            $cell = static function (string $column) use ($positions, $line): ?string {
                return isset($positions[$column]) ? trim((string) ($line['cells'][$positions[$column]] ?? '')) : null;
            };
            $proposalid = (int) $cell('proposal');
            if (!$proposalid && (string) $cell('agent') !== '') {
                $matches = $byname[table_reader::normalise_header((string) $cell('agent'))] ?? [];
                $proposalid = count($matches) === 1 ? (int) $matches[0] : 0;
            }
            if (!isset($rows[$proposalid])) {
                $result['problems'][] = get_string('rulebatchimport:unknown', 'mod_ose', (object) ['line' => $line['line'],
                    'value' => (string) ($cell('proposal') ?: $cell('agent'))]);
                continue;
            }
            $row = $rows[$proposalid];
            $selected = in_array(\core_text::strtolower((string) $cell('select')), self::YES, true);
            foreach (['value', 'reason', 'target', 'label'] as $column) {
                if ($cell($column) !== null) {
                    $result['input'][$column][$proposalid] = $cell($column);
                }
            }
            if ($cell('lines') !== null) {
                $chosen = [];
                foreach (preg_split('/[\s,;]+/', (string) $cell('lines'), -1, PREG_SPLIT_NO_EMPTY) as $ref) {
                    $lineid = array_search($ref, $row->linerefs, true);
                    if ($lineid === false) {
                        $result['errors'][$proposalid] = get_string('rulebatchimport:line', 'mod_ose', (object) [
                            'line' => $line['line'], 'ref' => $ref]);
                        continue;
                    }
                    $chosen[$lineid] = 1;
                }
                $result['input']['lines'][$proposalid] = $chosen;
            }
            if ($selected) {
                $result['input']['selected'][$proposalid] = 1;
                $result['count']++;
            }
        }
        return $result;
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
     * repère P2 : ce sont des candidates, le validateur coche celles que l'arbitrage remplace. Les
     * lignes remplacées par un arbitrage en vigueur en font partie : un nouvel arbitrage les reprend
     * après avoir annulé l'ancien.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param string $service Service clinique.
     * @param int[] $inforce Arbitrages en vigueur de l'agent pour la règle.
     * @return int[] Lignes.
     */
    private static function service_lines(int $campaignid, int $agentid, string $service, array $inforce): array {
        global $DB;

        $service = \core_text::strtolower(trim($service));
        if ($service === '') {
            return [];
        }
        $replacing = [];
        if ($inforce) {
            [$insql, $params] = $DB->get_in_or_equal($inforce, SQL_PARAMS_NAMED);
            $replacing = $DB->get_fieldset_select('ose_verif_line', 'id', "arbitrationid $insql", $params);
        }
        $ids = [];
        $records = $DB->get_records(
            'ose_verif_line',
            ['campaignid' => $campaignid, 'agentid' => $agentid, 'arbitrationid' => 0],
            'id',
            'id, data, replacedby'
        );
        foreach ($records as $record) {
            if ($record->replacedby && !in_array((int) $record->replacedby, array_map('intval', $replacing), true)) {
                continue;
            }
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
