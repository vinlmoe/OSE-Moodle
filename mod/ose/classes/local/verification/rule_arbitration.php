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
    const WITH_VALUE = [proposals::P1, proposals::P2];

    /** Règles qui portent sur des lignes cochées : lignes en vérification (P2, P3), séances (P4). */
    const WITH_LINES = [proposals::P2, proposals::P3, proposals::P4];

    /** Colonnes du classeur, dans l'ordre ; les intitulés viennent des chaînes rulebatchcol_*. */
    const COLUMNS = ['proposal', 'agent', 'status', 'benchmark', 'prefill', 'inforce', 'select', 'value', 'target', 'lines',
        'reason', 'seen'];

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
        'lines' => ['lignes', 'lines', 'refs', 'references'],
        'reason' => ['motif', 'reason', 'motif propre', 'own reason'],
        'seen' => ['dernier arbitrage connu', 'last arbitration known', 'seen', 'dernier arbitrage'],
    ];

    /** Réponses lues comme « oui » dans la colonne Arbitrer. */
    const YES = ['oui', 'yes', 'x', '1', 'vrai', 'true', 'o', 'y'];

    /**
     * Nombre d'agents concernés par règle, pour les onglets.
     *
     * @param \stdClass $campaign Campagne.
     * @return int[] Règle => nombre de lignes de la grille.
     */
    public static function counts(\stdClass $campaign): array {
        global $DB;

        // Un repère par ligne de grille, sauf P2 (une ligne par agent) : compté en SQL, sans bâtir les grilles.
        $counts = array_fill_keys(proposals::KINDS, 0);
        $sql = "SELECT kind, COUNT(1) AS total
                  FROM {ose_prefill_proposal}
                 WHERE campaignid = :campaignid
              GROUP BY kind";
        foreach ($DB->get_records_sql_menu($sql, ['campaignid' => $campaign->id]) as $kind => $total) {
            if (isset($counts[$kind])) {
                $counts[$kind] = (int) $total;
            }
        }
        $agents = $DB->get_fieldset_select(
            'ose_prefill_proposal',
            'DISTINCT agentid',
            'campaignid = :campaignid AND kind = :kind',
            ['campaignid' => $campaign->id, 'kind' => proposals::P2]
        );
        $agents = array_merge($agents, $DB->get_fieldset_select(
            'ose_arbitration',
            'DISTINCT agentid',
            'campaignid = :campaignid AND type = :type AND revoked = 0',
            ['campaignid' => $campaign->id, 'type' => vocabulary::ARBITRATION_SURCHARGE]
        ));
        $tools = verification_manager::tools((int) $campaign->id);
        $agents = array_merge($agents, array_keys(self::surcharge_lines($tools, (int) $campaign->id, 0)));
        $counts[proposals::P2] = count(array_unique(array_map('intval', $agents)));
        return $counts;
    }

    /**
     * Lignes de la grille d'une règle, avec ce qu'il faut pour trancher. Une ligne est un repère du
     * préremplissage (clé « p » + numéro), sauf pour la surcharge RH (P2) : la surcharge est un
     * contexte de décompte et non la seule clinique, la grille a donc une ligne par agent (clé
     * « a » + agent) qui a des lignes dans ce contexte ou un repère P2.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $kind Règle.
     * @param int $deptid Département ; 0 pour tous.
     * @return \stdClass[] Clé => ligne (key, proposal, proposals, agent, summary, type, blocked, lines, linerefs,
     *      sessions, target, arbitrations, seen).
     */
    public static function rows(\stdClass $campaign, string $kind, int $deptid = 0): array {
        global $DB;

        $campaignid = (int) $campaign->id;
        $tools = verification_manager::tools($campaignid);
        $params = ['campaignid' => $campaignid, 'kind' => $kind];
        $deptsql = '';
        if ($deptid) {
            $deptsql = ' AND a.deptid = :deptid';
            $params['deptid'] = $deptid;
        }
        $records = $DB->get_records_sql("SELECT p.*
                                           FROM {ose_prefill_proposal} p
                                           JOIN {ose_agent} a ON a.id = p.agentid
                                          WHERE p.campaignid = :campaignid AND p.kind = :kind $deptsql
                                       ORDER BY a.lastname, a.firstname, p.id", $params);
        // Clé de ligne => [agent, propositions].
        $groups = [];
        foreach ($records as $proposal) {
            $key = $kind === proposals::P2 ? 'a' . $proposal->agentid : 'p' . $proposal->id;
            $groups[$key]['agentid'] = (int) $proposal->agentid;
            $groups[$key]['proposals'][] = $proposal;
        }
        $surcharge = [];
        if ($kind === proposals::P2) {
            $surcharge = self::surcharge_lines($tools, $campaignid, $deptid);
            // Un agent déjà arbitré reste dans la grille : sa décision se reprend.
            $arbitrated = $DB->get_fieldset_sql("SELECT DISTINCT r.agentid
                                                   FROM {ose_arbitration} r
                                                   JOIN {ose_agent} a ON a.id = r.agentid
                                                  WHERE r.campaignid = :campaignid AND r.type = :type AND r.revoked = 0
                                                        $deptsql", ['type' => vocabulary::ARBITRATION_SURCHARGE] + $params);
            foreach (array_unique(array_merge(array_keys($surcharge), array_map('intval', $arbitrated))) as $agentid) {
                $groups['a' . $agentid]['agentid'] = $agentid;
                $groups['a' . $agentid]['proposals'] = $groups['a' . $agentid]['proposals'] ?? [];
            }
        }
        if (!$groups) {
            return [];
        }
        $agentids = array_values(array_unique(array_column($groups, 'agentid')));
        [$insql, $inparams] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
        $agents = $DB->get_records_select('ose_agent', "id $insql", $inparams);
        $states = $DB->get_records_select_menu(
            'ose_verif_agent',
            "campaignid = :campaignid AND agentid $insql",
            $inparams + ['campaignid' => $campaignid],
            '',
            'agentid, state'
        );
        $type = arbitration_aid::TYPE_FOR[$kind] ?? '';
        $titlefield = $tools->settings->field_id('intitule');
        // Arbitrages en vigueur de la règle, lus en une fois pour toute la grille.
        $inforce = [];
        if ($type !== '') {
            $records = $DB->get_records_select(
                'ose_arbitration',
                "campaignid = :campaignid AND type = :type AND revoked = 0 AND agentid $insql",
                $inparams + ['campaignid' => $campaignid, 'type' => $type],
                'id',
                'id, agentid, ref, eqtd, aids'
            );
            foreach ($records as $record) {
                $inforce[(int) $record->agentid][(int) $record->id] = $record;
            }
        }
        $rows = [];
        foreach ($groups as $key => $group) {
            $agentid = $group['agentid'];
            $proposal = $group['proposals'][0] ?? null;
            $row = (object) [
                'key' => (string) $key,
                'proposal' => $proposal,
                'proposals' => $group['proposals'],
                'agent' => $agents[$agentid],
                'summary' => implode(' ', array_map([proposals::class, 'describe'], $group['proposals'])),
                'type' => $type,
                'blocked' => '',
                'lines' => [],
                'linerefs' => [],
                'sessions' => [],
                'target' => '',
                'arbitrations' => self::arbitrations($inforce[$agentid] ?? [], $kind, (string) $key),
            ];
            $row->seen = $row->arbitrations ? max(array_keys($row->arbitrations)) : 0;
            $data = $proposal ? (array) json_decode((string) $proposal->data, true) : [];
            if ($type === '') {
                $row->blocked = 'exclusion';
            } else if (($states[$agentid] ?? vocabulary::AGENT_PENDING) === vocabulary::AGENT_VALIDATED) {
                $row->blocked = 'validated';
            } else if ($proposal && $proposal->state === proposals::STATE_ACCEPTED && $kind !== proposals::P1) {
                // Accepté au préremplissage, le repère a déjà été appliqué aux lignes publiées.
                $row->blocked = 'applied';
            }
            if ($kind === proposals::P3) {
                $row->target = (string) ($data['to'] ?? '');
                $row->lines = self::line_labels(arbitration_aid::proposal_lines($campaignid, $agentid, $proposal), $titlefield);
            } else if ($kind === proposals::P2) {
                $ids = self::replaced_by($row->arbitrations);
                $row->lines = self::line_labels(array_merge($surcharge[$agentid] ?? [], $ids), $titlefield);
                if (!$group['proposals']) {
                    $row->summary = get_string('rulebatchsurchargelines', 'mod_ose', count($row->lines));
                }
            } else if ($kind === proposals::P4) {
                // Chaque séance signalée devient sa propre ligne d'enseignement : rien ne se règle par un total.
                foreach (array_values((array) ($data['sessions'] ?? [])) as $index => $session) {
                    // Une séance est désignée par sa clé, pas par sa place : un repère régénéré entre
                    // l'affichage et l'envoi ne fait pas arbitrer une autre séance.
                    $id = 's' . substr(sha1((string) ($session['key'] ?? $index)), 0, 12);
                    $ref = 'S' . ($index + 1);
                    $row->sessions[$id] = (array) $session;
                    $hours = trim(($session['hours'] ?? '') . ' h ' . ($session['hourtype'] ?? ''));
                    $row->lines[$id] = $ref . ' — ' . implode(' — ', array_filter([(string) ($session['date'] ?? ''),
                        (string) ($session['subject'] ?? ''), $hours]));
                }
            }
            foreach ($row->lines as $lineid => $label) {
                $row->linerefs[$lineid] = explode(' — ', $label)[0];
            }
            if ($row->blocked === '' && in_array($kind, self::WITH_LINES, true) && !$row->lines) {
                $row->blocked = 'nolines';
            }
            $rows[$key] = $row;
        }
        if ($kind === proposals::P2) {
            uasort($rows, static function ($a, $b): int {
                return strcmp(
                    \core_text::strtolower($a->agent->lastname . ' ' . $a->agent->firstname),
                    \core_text::strtolower($b->agent->lastname . ' ' . $b->agent->firstname)
                );
            });
        }
        return $rows;
    }

    /**
     * Contrôle la saisie d'un lot : seuls les agents cochés comptent ; chacun doit avoir sa valeur,
     * ses lignes et un motif (le sien ou le motif commun).
     *
     * @param \stdClass[] $rows Repères (rows()).
     * @param string $kind Règle.
     * @param array $input Par clé de ligne : selected, value, reason, target (P3), lines (lignes ou séances
     *      cochées), seen (dernier arbitrage connu à l'affichage).
     * @param string $commonreason Motif commun.
     * @return array [arbitrages à enregistrer, erreurs par clé de ligne].
     */
    public static function prepare(array $rows, string $kind, array $input, string $commonreason): array {
        $entries = [];
        $errors = [];
        foreach (array_keys(array_filter((array) ($input['selected'] ?? []))) as $proposalid) {
            $proposalid = (string) $proposalid;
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
            $entry = (object) ['key' => $proposalid, 'agentid' => (int) $row->agent->id, 'type' => $row->type,
                'reason' => $reason, 'value' => '', 'lines' => [], 'calls' => [], 'target' => '',
                'replace' => array_map('intval', array_keys($row->arbitrations))];
            if (in_array($kind, self::WITH_VALUE, true)) {
                $value = decimal::of(str_replace(',', '.', trim((string) ($input['value'][$proposalid] ?? ''))));
                // P1 : un congé peut valoir zéro ; P2 : des heures de surcharge sont strictement positives.
                $invalid = !$value || ($kind === proposals::P1 && $value->cmp(decimal::zero()) < 0)
                    || ($kind !== proposals::P1 && $value->cmp(decimal::zero()) <= 0);
                if ($invalid) {
                    $errors[$proposalid] = get_string('error:verifbase', 'mod_ose');
                    continue;
                }
                $entry->value = $value->to_string();
            }
            if (in_array($kind, self::WITH_LINES, true)) {
                $chosen = array_keys(array_filter((array) ($input['lines'][$proposalid] ?? [])));
                if ($kind !== proposals::P4) {
                    $chosen = array_map('intval', $chosen);
                }
                sort($chosen);
                $entry->lines = array_values(array_intersect($chosen, array_keys($row->lines)));
                if ($kind === proposals::P4 && count($entry->lines) !== count($chosen)) {
                    // Une séance cochée n'est plus dans le repère : il a été régénéré depuis l'affichage.
                    $errors[$proposalid] = get_string('rulebatcherror:stale', 'mod_ose');
                    continue;
                }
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
            switch ($kind) {
                case proposals::P1:
                    $entry->calls[] = ['eqtd' => $entry->value];
                    break;
                case proposals::P2:
                    $entry->calls[] = ['lines' => $entry->lines, 'hours' => $entry->value];
                    break;
                case proposals::P3:
                    $entry->calls[] = ['lines' => $entry->lines, 'type' => $entry->target];
                    break;
                case proposals::P4:
                    foreach ($entry->lines as $index) {
                        if (!isset($row->sessions[$index])) {
                            $errors[$proposalid] = get_string('rulebatcherror:stale', 'mod_ose');
                            continue 3;
                        }
                        $entry->calls[] = ['session' => $row->sessions[$index]];
                    }
                    break;
            }
            $entries[$proposalid] = $entry;
        }
        return [$entries, $errors];
    }

    /**
     * Enregistre les arbitrages d'un lot, chacun figé avec ses aides et scellé : un par agent, ou un
     * par séance pour P4. Un agent en échec (validé entre-temps, ligne changée…) n'empêche pas les
     * autres.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $kind Règle.
     * @param \stdClass[] $entries Arbitrages contrôlés (prepare()).
     * @param string $commonreason Motif commun, figé avec chaque arbitrage du lot.
     * @param int $userid Validateur.
     * @return array [arbitrages enregistrés par clé de ligne (listes), erreurs par clé de ligne].
     */
    public static function record(\stdClass $campaign, string $kind, array $entries, string $commonreason, int $userid): array {
        global $DB;

        verification_manager::require_writable($campaign);
        $tools = verification_manager::tools((int) $campaign->id);
        $recorded = [];
        $errors = [];
        foreach ($entries as $key => $entry) {
            $batch = ['kind' => $kind, 'count' => count($entries), 'commonreason' => trim($commonreason), 'row' => (string) $key];
            try {
                $agent = $DB->get_record('ose_agent', ['id' => $entry->agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
                // Annulation des arbitrages remplacés et enregistrement des nouveaux : tout ou rien, sous le
                // verrou des sceaux puis celui de l'agent (dans cet ordre, comme un arbitrage isolé).
                $recorded[$key] = arbitration_evidence::locked((int) $campaign->id, function () use (
                    $campaign,
                    $agent,
                    $entry,
                    $tools,
                    $batch,
                    $userid,
                    $DB
                ): array {
                    return declaration_manager::locked((int) $agent->id, function () use (
                        $campaign,
                        $agent,
                        $entry,
                        $tools,
                        $batch,
                        $userid,
                        $DB
                    ): array {
                        // L'agent validé entre-temps est refusé avant toute annulation.
                        decision_manager::require_pending_agent($campaign, (int) $agent->id);
                        $transaction = $DB->start_delegated_transaction();
                        try {
                            foreach ($entry->replace as $arbitrationid) {
                                arbitration_manager::revoke(
                                    $campaign,
                                    $arbitrationid,
                                    get_string('rulebatchreplacedreason', 'mod_ose', $entry->reason),
                                    $userid
                                );
                            }
                            $done = [];
                            foreach ($entry->calls as $params) {
                                if (isset($params['session'])) {
                                    $params = self::session_line($tools, $params['session']);
                                }
                                $aids = arbitration_aid::snapshot($tools, $campaign, $agent) + ['batch' => $batch];
                                $done[] = arbitration_manager::record(
                                    $campaign,
                                    (int) $agent->id,
                                    $entry->type,
                                    $params + ['circuit' => $tools->default],
                                    $entry->reason,
                                    $userid,
                                    false,
                                    $aids
                                );
                            }
                            $transaction->allow_commit();
                        } catch (\Throwable $e) {
                            $transaction->rollback($e);
                        }
                        return $done;
                    });
                });
            } catch (\moodle_exception $e) {
                // La transaction est défaite : les arbitrages remplacés restent en vigueur.
                $errors[$key] = $e->getMessage();
            }
        }
        return [$recorded, $errors];
    }

    /**
     * Ligne d'enseignement d'une séance signalée (P4), comme le préremplissage l'aurait écrite si le
     * repère avait été accepté : l'eqTD sera calculé par le barème de la rubrique, jamais saisi.
     *
     * @param \stdClass $tools Outils de la vérification.
     * @param array $session Séance (cursus, subject, date, hours, hourtype, context).
     * @return array Paramètres d'un arbitrage « ligne manuelle ».
     */
    private static function session_line(\stdClass $tools, array $session): array {
        $settings = $tools->settings;
        $context = (string) ($session['context'] ?? '');
        return [
            'rubric' => \mod_ose\local\prefill\line_builder::TEACHING,
            'values' => [
                $settings->field_id('cursus') => (string) ($session['cursus'] ?? ''),
                $settings->field_id('intitule') => (string) ($session['subject'] ?? ''),
                $settings->field_id('date') => (string) ($session['date'] ?? ''),
                $settings->field_id('heures') => (string) ($session['hours'] ?? ''),
                $settings->field_id('type_heure') => (string) ($session['hourtype'] ?? ''),
                $settings->field_id('contexte') => $context !== '' ? $context : $settings->text('contexte_defaut'),
                $settings->field_id('realise') => $settings->text('realise_defaut'),
            ],
        ];
    }

    /**
     * Écrit la grille d'une règle dans un classeur : une ligne par agent concerné, les colonnes à
     * remplir (Arbitrer, valeur, type cible, lignes, motif) laissées telles qu'à l'écran.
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
            $prefill = $proposal ? get_string('prefillproposalstate_' . $proposal->state, 'mod_ose') : '';
            if ($row->blocked !== '') {
                $prefill .= ' — ' . get_string('rulebatchblocked_' . $row->blocked, 'mod_ose');
            }
            $xlsx->row([
                (string) $proposalid,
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
                implode(', ', $row->linerefs),
                '',
                // Dernier arbitrage connu à l'export : l'import refuse la ligne si un autre a été enregistré
                // depuis, comme l'écran le fait entre l'affichage et l'envoi.
                (string) $row->seen,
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
        $result = ['input' => ['selected' => [], 'value' => [], 'reason' => [], 'target' => [], 'lines' => [],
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
        if (!isset($positions['seen'])) {
            $result['problems'][] = get_string('rulebatchimport:noseen', 'mod_ose', get_string('rulebatchcol_seen', 'mod_ose'));
            return $result;
        }
        foreach ($rows as $proposalid => $row) {
            // Sans colonne « Lignes », seules les lignes désignées par le repère (P3) sont retenues : les
            // lignes de surcharge (P2) et les séances (P4) se choisissent une à une.
            $result['input']['lines'][$proposalid] = $row->type !== '' && $row->proposal
                && $row->proposal->kind === proposals::P3 ? array_fill_keys(array_keys($row->lines), 1) : [];
        }
        foreach ($table['rows'] as $line) {
            $cell = static function (string $column) use ($positions, $line): ?string {
                return isset($positions[$column]) ? trim((string) ($line['cells'][$positions[$column]] ?? '')) : null;
            };
            $proposalid = \core_text::strtolower((string) $cell('proposal'));
            if ($proposalid !== '' && ctype_digit($proposalid)) {
                // Un numéro seul désigne un repère.
                $proposalid = 'p' . $proposalid;
            }
            if ($proposalid === '' && (string) $cell('agent') !== '') {
                $matches = $byname[table_reader::normalise_header((string) $cell('agent'))] ?? [];
                $proposalid = count($matches) === 1 ? (string) $matches[0] : '';
            }
            if (!isset($rows[$proposalid])) {
                $result['problems'][] = get_string('rulebatchimport:unknown', 'mod_ose', (object) ['line' => $line['line'],
                    'value' => (string) ($cell('proposal') ?: $cell('agent'))]);
                continue;
            }
            $row = $rows[$proposalid];
            $result['input']['seen'][$proposalid] = (int) $cell('seen');
            $selected = in_array(\core_text::strtolower((string) $cell('select')), self::YES, true);
            foreach (['value', 'reason', 'target'] as $column) {
                if ($cell($column) !== null) {
                    $result['input'][$column][$proposalid] = $cell($column);
                }
            }
            if ($cell('lines') !== null) {
                $chosen = [];
                foreach (preg_split('/[\s,;]+/', (string) $cell('lines'), -1, PREG_SPLIT_NO_EMPTY) as $ref) {
                    $lineid = array_search(\core_text::strtoupper($ref), array_map(
                        [\core_text::class, 'strtoupper'],
                        $row->linerefs
                    ), true);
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
     * Arbitrages en vigueur qu'une nouvelle décision de la grille remplacerait : ceux du type de la
     * règle pour l'agent ; pour P4, dont les lignes manuelles peuvent avoir d'autres raisons d'être,
     * seulement ceux enregistrés depuis la même ligne de la grille (lue dans les aides figées).
     *
     * @param \stdClass[] $records Arbitrages en vigueur de l'agent pour la règle.
     * @param string $kind Règle.
     * @param string $key Clé de la ligne de la grille.
     * @return \stdClass[] Identifiant => arbitrage (id, ref, eqtd).
     */
    private static function arbitrations(array $records, string $kind, string $key): array {
        if ($kind !== proposals::P4) {
            return $records;
        }
        return array_filter($records, static function ($record) use ($kind, $key): bool {
            $batch = (array) (json_decode((string) $record->aids, true)['batch'] ?? []);
            return (string) ($batch['kind'] ?? '') === $kind && (string) ($batch['row'] ?? '') === $key;
        });
    }

    /**
     * Lignes en vérification dans le contexte de décompte de la surcharge RH, par agent, quelle que
     * soit leur rubrique : la surcharge n'est pas propre à la clinique.
     *
     * @param \stdClass $tools Outils de la vérification.
     * @param int $campaignid Campagne.
     * @param int $deptid Département ; 0 pour tous.
     * @return int[][] Agent => lignes.
     */
    private static function surcharge_lines(\stdClass $tools, int $campaignid, int $deptid): array {
        global $DB;

        $context = $tools->settings->text('contexte_surcharge');
        $field = $tools->settings->text('champ_contexte');
        if ($context === '' || $field === '') {
            return [];
        }
        $params = ['campaignid' => $campaignid];
        $deptsql = '';
        if ($deptid) {
            $deptsql = ' AND a.deptid = :deptid';
            $params['deptid'] = $deptid;
        }
        $records = $DB->get_recordset_sql("SELECT l.id, l.agentid, l.data
                                             FROM {ose_verif_line} l
                                             JOIN {ose_agent} a ON a.id = l.agentid
                                            WHERE l.campaignid = :campaignid AND l.replacedby = 0 AND l.arbitrationid = 0
                                                  $deptsql
                                         ORDER BY l.id", $params);
        $lines = [];
        foreach ($records as $record) {
            $values = (array) (json_decode((string) $record->data, true)['values'] ?? []);
            if ((string) ($values[$field] ?? '') === $context) {
                $lines[(int) $record->agentid][] = (int) $record->id;
            }
        }
        $records->close();
        return $lines;
    }

    /**
     * Lignes remplacées par des arbitrages en vigueur : un nouvel arbitrage les reprend après avoir
     * annulé l'ancien.
     *
     * @param \stdClass[] $arbitrations Arbitrages en vigueur.
     * @return int[] Lignes.
     */
    private static function replaced_by(array $arbitrations): array {
        global $DB;

        if (!$arbitrations) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($arbitrations), SQL_PARAMS_NAMED);
        $sql = "SELECT l.id
                  FROM {ose_verif_line} l
                  JOIN {ose_verif_line} r ON r.id = l.replacedby
                 WHERE r.arbitrationid $insql";
        return array_map('intval', $DB->get_fieldset_sql($sql, $params));
    }

    /**
     * Libellés de lignes en vérification : identifiant, intitulé, eqTD déclaré.
     *
     * @param int[] $ids Lignes.
     * @param string $titlefield Champ de la ligne qui porte l'intitulé (variable champ_intitule).
     * @return string[] Ligne => libellé.
     */
    private static function line_labels(array $ids, string $titlefield = 'intitule'): array {
        global $DB;

        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $labels = [];
        foreach ($DB->get_records_select('ose_verif_line', "id $insql", $params, 'id', 'id, ref, data, declaredeqtd') as $line) {
            $values = (array) (json_decode((string) $line->data, true)['values'] ?? []);
            $title = trim((string) ($values[$titlefield] ?? ''));
            $labels[(int) $line->id] = $line->ref . ($title !== '' ? ' — ' . $title : '') . ' — '
                . get_string('verifeqtd', 'mod_ose') . ' ' . verification_view::number($line->declaredeqtd);
        }
        return $labels;
    }
}
