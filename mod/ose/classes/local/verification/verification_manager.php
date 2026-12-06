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

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\line_attributes;
use mod_ose\local\calc\result_store;
use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\journal;
use mod_ose\local\prefill\settings;

/**
 * Vérification des déclarations : rapprochement initial / déclaré, validation d'office, état en
 * vigueur de chaque ligne (décision de ligne, puis de groupe, puis validation d'office), jeu
 * validé et clôture de la vérification d'un agent.
 *
 * L'état en vigueur est recalculé à chaque passe à partir des décisions non annulées : rejouer la
 * validation d'office ne revalide pas une ligne décidée et ne laisse pas validée une ligne qu'une
 * nouvelle passe ne valide plus. La version d'une ligne n'augmente que si son état change.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verification_manager {
    /** États de déclaration que la vérification traite. */
    const DECLARATION_STATES = [declaration_manager::STATE_SUBMITTED, declaration_manager::STATE_INREVIEW,
        declaration_manager::STATE_AWAITING, declaration_manager::STATE_VALIDATED];

    /** États de campagne où les décisions s'écrivent et s'annulent. */
    const WRITABLE_STATES = [campaign_manager::STATE_VERIFICATION, campaign_manager::STATE_VALIDEE];

    /**
     * Les décisions s'écrivent-elles dans cette campagne ?
     *
     * @param \stdClass $campaign Campagne.
     * @return bool
     */
    public static function writable(\stdClass $campaign): bool {
        return in_array($campaign->state, self::WRITABLE_STATES, true);
    }

    /**
     * Refuse d'écrire hors de la vérification.
     *
     * @param \stdClass $campaign Campagne.
     */
    public static function require_writable(\stdClass $campaign): void {
        if (!self::writable($campaign)) {
            throw new \moodle_exception('error:verificationclosed', 'mod_ose');
        }
    }

    /**
     * Met en file la validation d'office d'une campagne, ou d'un seul agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent, 0 pour toute la campagne.
     */
    public static function queue(int $campaignid, int $agentid = 0): void {
        $task = new \mod_ose\task\auto_validate();
        $task->set_custom_data(['campaignid' => $campaignid, 'agentid' => $agentid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Outils de la vérification d'une campagne : paramétrage, calculateur, classement, règles.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass
     */
    public static function tools(int $campaignid): \stdClass {
        $settings = settings::of_record($campaignid);
        $calculator = new campaign_calculator($settings);
        $classifier = new classifier($settings, $calculator->rules);
        $circuits = [];
        foreach ($settings->content['circuits'] ?? [] as $circuit) {
            $circuits[(string) $circuit['id']] = $circuit;
        }
        $validator = new auto_validator(
            $settings->content['rules'] ?? [],
            array_keys($circuits),
            [$classifier, 'base_field']
        );
        return (object) [
            'settings' => $settings,
            'calculator' => $calculator,
            'classifier' => $classifier,
            'validator' => $validator,
            'circuits' => $circuits,
            'default' => $settings->text('circuit_defaut'),
            'refuse' => $settings->text('circuit_refus'),
            // Lignes qui portent une preuve, lues une fois pour toute la campagne au premier besoin.
            'withfiles' => null,
        ];
    }

    /**
     * Rôle d'un circuit.
     *
     * @param \stdClass $tools Outils.
     * @param string $circuit Circuit.
     * @return string Vide si le circuit est inconnu.
     */
    public static function role(\stdClass $tools, string $circuit): string {
        return (string) ($tools->circuits[$circuit]['role'] ?? '');
    }

    /**
     * Agents que la vérification traite : déclaration soumise, en vérification ou validée.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[] Identifiant d'agent => déclaration.
     */
    public static function declarations(int $campaignid): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(self::DECLARATION_STATES, SQL_PARAMS_NAMED);
        $params['campaignid'] = $campaignid;
        $declarations = [];
        $select = "campaignid = :campaignid AND state $insql";
        foreach ($DB->get_records_select('ose_declaration', $select, $params, 'agentid') as $d) {
            $declarations[(int) $d->agentid] = $d;
        }
        return $declarations;
    }

    /**
     * Validation d'office de toute une campagne.
     *
     * @param int $campaignid Campagne.
     * @return int Nombre d'agents traités.
     */
    public static function run_campaign(int $campaignid): int {
        $tools = self::tools($campaignid);
        $count = 0;
        foreach (array_keys(self::declarations($campaignid)) as $agentid) {
            if (self::refresh_agent($campaignid, $agentid, $tools)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Fiche de vérification d'un agent, créée au besoin.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return \stdClass
     */
    public static function agent_record(int $campaignid, int $agentid): \stdClass {
        global $DB;

        $record = $DB->get_record('ose_verif_agent', ['campaignid' => $campaignid, 'agentid' => $agentid]);
        if ($record) {
            return $record;
        }
        $record = (object) ['campaignid' => $campaignid, 'agentid' => $agentid, 'state' => vocabulary::AGENT_PENDING,
            'alert' => 0, 'initialeqtd' => null, 'declaredeqtd' => null, 'leaveeqtd' => null, 'excluded' => 0, 'userid' => 0,
            'timevalidated' => 0, 'reopenreason' => '', 'reopenedby' => 0, 'timereopened' => 0, 'timemodified' => time()];
        $record->id = $DB->insert_record('ose_verif_agent', $record);
        return $record;
    }

    /**
     * Ligne préparée : valeurs normalisées et eqTD de la ligne.
     *
     * @param \stdClass $tools Outils.
     * @param string $rubric Rubrique.
     * @param array $data Valeurs.
     * @param \stdClass $agent Agent.
     * @return array [rubric, data, eqtd (decimal|null)] ; nul si la rubrique n'existe plus.
     */
    public static function prepare(\stdClass $tools, string $rubric, array $data, \stdClass $agent): ?array {
        $prepared = $tools->calculator->prepare([['rubric' => $rubric, 'data' => $data]], $agent);
        return $prepared ? $prepared[0] : null;
    }

    /**
     * Champs de la clé de secours d'une rubrique.
     *
     * @param settings $settings Paramétrage.
     * @param string $rubric Rubrique.
     * @return string[]
     */
    private static function key_fields(settings $settings, string $rubric): array {
        $value = $settings->table_value('cle_appariement', $rubric);
        if ($value === '') {
            $value = $settings->table_value('cle_appariement', '*');
        }
        return array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
    }

    /**
     * Lignes d'un jeu, préparées, avec leur eqTD retenu (plafonné) et leur circuit.
     *
     * @param \stdClass $tools Outils.
     * @param array $records Lignes : id, initialid, ref, rubric, data.
     * @param \stdClass $agent Agent.
     * @return array[] id, initialid, ref, rubric, data, eqtd, capped, circuit, category.
     */
    private static function lines(\stdClass $tools, array $records, \stdClass $agent): array {
        $lines = [];
        foreach ($records as $record) {
            $data = (array) json_decode((string) $record->data, true);
            $prepared = self::prepare($tools, (string) $record->rubric, $data, $agent);
            if (!$prepared) {
                continue;
            }
            $prepared['id'] = (int) $record->id;
            $prepared['initialid'] = (int) ($record->initialid ?? 0);
            $prepared['ref'] = (string) $record->ref;
            $lines[] = $prepared;
        }
        $rows = $tools->calculator->agent($agent, $lines)[campaign_calculator::MODE_REALISED]['lines'];
        foreach ($lines as $index => $line) {
            $lines[$index]['capped'] = $rows[$index][line_attributes::EQTD] ?? null;
            $lines[$index]['circuit'] = (string) ($rows[$index][line_attributes::CIRCUIT] ?? '');
            $lines[$index]['category'] = $tools->classifier->category($line['rubric'], $line['data']);
        }
        return $lines;
    }

    /**
     * Rapproche, classe et valide d'office les lignes d'un agent, puis recalcule l'état en
     * vigueur. Un agent validé n'est pas repris.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param \stdClass|null $tools Outils, s'ils sont déjà construits.
     * @return bool Vrai si l'agent a été traité.
     */
    public static function refresh_agent(int $campaignid, int $agentid, ?\stdClass $tools = null): bool {
        // La validation d'office tourne en tâche de fond pendant que les validateurs décident :
        // elle prend le même verrou qu'eux et écrit dans une seule transaction, pour ne jamais
        // effacer une décision qui vient d'être prise ni laisser une vérification à moitié réécrite.
        return declaration_manager::locked($agentid, function () use ($campaignid, $agentid, $tools): bool {
            global $DB;

            $transaction = $DB->start_delegated_transaction();
            $done = self::refresh_agent_locked($campaignid, $agentid, $tools);
            $transaction->allow_commit();
            return $done;
        });
    }

    /**
     * Corps de refresh_agent(), sous le verrou de l'agent et dans sa transaction.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param \stdClass|null $tools Outils.
     * @return bool Vrai si l'agent a été traité.
     */
    private static function refresh_agent_locked(int $campaignid, int $agentid, ?\stdClass $tools): bool {
        global $DB;

        $declaration = declaration_manager::get($campaignid, $agentid);
        $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaignid]);
        if (!$agent || !$declaration || !in_array($declaration->state, self::DECLARATION_STATES, true)) {
            return false;
        }
        $state = self::agent_record($campaignid, $agentid);
        if ($state->state === vocabulary::AGENT_VALIDATED) {
            return false;
        }
        $tools = $tools ?? self::tools($campaignid);

        $params = ['campaignid' => $campaignid, 'agentid' => $agentid];
        $initialrecords = $DB->get_records('ose_line_initial', $params, 'id', 'id, ref, rubric, data');
        if ($declaration->treatment === declaration_manager::TREATMENT_INITIAL) {
            // Déclaration non déposée traitée sur la base de l'initiale : l'initiale tient lieu de déclaration.
            $declaredrecords = [];
            foreach ($initialrecords as $record) {
                $declaredrecords[] = (object) ['id' => 0, 'initialid' => $record->id, 'ref' => $record->ref,
                    'rubric' => $record->rubric, 'data' => $record->data];
            }
        } else {
            $declaredrecords = $DB->get_records('ose_line', $params, 'id', 'id, initialid, ref, rubric, data');
        }
        $declared = self::lines($tools, array_values($declaredrecords), $agent);
        $initial = self::lines($tools, array_values($initialrecords), $agent);
        $settings = $tools->settings;
        $pairs = line_matcher::pair($declared, $initial, function (string $rubric) use ($settings): array {
            return self::key_fields($settings, $rubric);
        });

        $items = [];
        foreach ($pairs as [$d, $i, $uncertain]) {
            $items[] = ['declared' => $d, 'initial' => $i, 'uncertain' => $uncertain,
                'nature' => $tools->classifier->nature($d, $i)];
        }
        $proposals = $tools->validator->propose($items);
        // Une mission dont le justificatif (lettre ou description de l'activité) manque n'est
        // jamais validée d'office : il fonde les eqTD saisis directement dans cette rubrique.
        // Une déclaration traitée sur la base de l'initiale n'a pas de ligne déclarée : c'est alors la
        // mission initiale qui doit être justifiée.
        $tools->withfiles = $tools->withfiles ?? \mod_ose\local\activity\proof::campaign_files($campaignid);
        $unjustified = \mod_ose\local\activity\proof::missions_missing($campaignid, array_map(static function (array $item): int {
            return $item['declared'] ? (int) $item['declared']['id'] : 0;
        }, $items), $tools->withfiles);
        $unjustifiedinitial = \mod_ose\local\activity\proof::initial_missions_missing(
            $campaignid,
            array_map(static function (array $item): int {
                return !$item['declared'] && $item['initial'] ? (int) $item['initial']['id'] : 0;
            }, $items),
            $tools->withfiles
        );
        foreach ($items as $index => $item) {
            $missing = $item['declared'] ? isset($unjustified[(int) $item['declared']['id']])
                : ($item['initial'] && isset($unjustifiedinitial[(int) $item['initial']['id']]));
            if ($missing && $proposals[$index][0] === vocabulary::STATUS_VALIDATED) {
                $proposals[$index] = [vocabulary::STATUS_TOCHECK, '', $proposals[$index][2]];
            }
        }

        $existing = [];
        foreach ($DB->get_records('ose_verif_line', $params + ['arbitrationid' => 0]) as $row) {
            $existing[self::key((int) $row->lineid, (int) $row->initialid, (string) $row->ref)] = $row;
        }
        $now = time();
        $seen = [];
        foreach ($items as $index => $item) {
            [$status, $circuit, $rule] = $proposals[$index];
            $d = $item['declared'];
            $i = $item['initial'];
            $line = $d ?? $i;
            $lineid = $d ? (int) $d['id'] : 0;
            $initialid = $i ? (int) $i['id'] : 0;
            $key = self::key($lineid, $initialid, (string) $line['ref']);
            $seen[$key] = true;
            $values = [
                'ref' => (string) $line['ref'],
                'rubric' => (string) $line['rubric'],
                'nature' => $item['nature'],
                'category' => (string) $line['category'],
                'uncertain' => $item['uncertain'] ? 1 : 0,
                'declaredeqtd' => $d && $d['eqtd'] instanceof decimal ? $d['eqtd']->stored() : null,
                'initialeqtd' => $i && $i['eqtd'] instanceof decimal ? $i['eqtd']->stored() : null,
                'autostatus' => $status,
                'autocircuit' => $circuit,
                'autorule' => $rule,
                'lineid' => $lineid,
                'initialid' => $initialid,
            ];
            if (isset($existing[$key])) {
                $row = $existing[$key];
                $changed = false;
                foreach ($values as $field => $value) {
                    if (self::differs($row->$field, $value)) {
                        $changed = true;
                        break;
                    }
                }
                if ($changed) {
                    $DB->update_record('ose_verif_line', (object) (['id' => $row->id] + $values));
                }
            } else {
                $DB->insert_record('ose_verif_line', (object) ($values + [
                    'campaignid' => $campaignid,
                    'agentid' => $agentid,
                    'arbitrationid' => 0,
                    'status' => '',
                    'circuit' => '',
                    'source' => vocabulary::SOURCE_AUTO,
                    'decisionid' => 0,
                    'data' => null,
                    'eqtd' => null,
                    'replacedby' => 0,
                    'excluded' => 0,
                    'version' => 1,
                    'timemodified' => $now,
                    'usermodified' => 0,
                ]));
            }
        }
        foreach ($existing as $key => $row) {
            if (!isset($seen[$key])) {
                // Une ligne qui a disparu de la déclaration emporte ses décisions et ses demandes.
                $DB->delete_records('ose_verif_decision', ['verifid' => $row->id]);
                $DB->delete_records('ose_confirm_request', ['verifid' => $row->id]);
                $DB->delete_records('ose_verif_line', ['id' => $row->id]);
            }
        }

        if ($declaration->state === declaration_manager::STATE_SUBMITTED) {
            // Mise à jour conditionnelle : une déclaration que l'on vient de valider ou de rouvrir
            // ne repasse pas « en vérification ».
            $DB->set_field_select(
                'ose_declaration',
                'state',
                declaration_manager::STATE_INREVIEW,
                'id = :id AND state = :state',
                ['id' => $declaration->id, 'state' => declaration_manager::STATE_SUBMITTED]
            );
        }
        self::apply_agent($campaignid, $agentid, $tools);
        return true;
    }

    /**
     * Deux valeurs enregistrées diffèrent-elles (les nombres au dix-millième) ?
     *
     * @param mixed $a Valeur.
     * @param mixed $b Valeur.
     * @return bool
     */
    private static function differs($a, $b): bool {
        if ($a === null || $b === null) {
            return ($a === null) !== ($b === null);
        }
        if (is_numeric($a) && is_numeric($b)) {
            return !result_store::same($a, $b);
        }
        return (string) $a !== (string) $b;
    }

    /**
     * Clé d'une ligne en vérification.
     *
     * @param int $lineid Ligne déclarée.
     * @param int $initialid Ligne initiale.
     * @param string $ref Identifiant.
     * @return string
     */
    private static function key(int $lineid, int $initialid, string $ref): string {
        if ($lineid) {
            return 'l' . $lineid;
        }
        return $initialid ? 'i' . $initialid : 'r' . $ref;
    }

    /**
     * Décisions en vigueur d'un agent : la dernière non annulée de chaque ligne et de chaque
     * groupe.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return array ['line' => [verifid => décision], 'group' => [rubrique => décision]]
     */
    public static function active_decisions(int $campaignid, int $agentid): array {
        global $DB;

        $active = ['line' => [], 'group' => []];
        $decisions = $DB->get_records('ose_verif_decision', ['campaignid' => $campaignid, 'agentid' => $agentid,
            'revoked' => 0], 'id');
        foreach ($decisions as $decision) {
            if ($decision->scope === vocabulary::DECISION_GROUP) {
                $active['group'][$decision->rubric] = $decision;
            } else {
                $active['line'][(int) $decision->verifid] = $decision;
            }
        }
        return $active;
    }

    /**
     * Recalcule l'état en vigueur des lignes d'un agent, puis son jeu validé et ses totaux.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param \stdClass|null $tools Outils.
     * @param int $userid Auteur du changement.
     * @return \stdClass[] Lignes en vérification.
     */
    public static function apply_agent(int $campaignid, int $agentid, ?\stdClass $tools = null, int $userid = 0): array {
        global $DB;

        $tools = $tools ?? self::tools($campaignid);
        $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaignid], '*', MUST_EXIST);
        $params = ['campaignid' => $campaignid, 'agentid' => $agentid];
        $rows = $DB->get_records('ose_verif_line', $params, 'id');
        $declared = $DB->get_records('ose_line', $params, '', 'id, rubric, data');
        $initial = $DB->get_records('ose_line_initial', $params, '', 'id, rubric, data');
        $arbitrations = $DB->get_records('ose_arbitration', $params, '', 'id, rubric, data, circuit');
        $active = self::active_decisions($campaignid, $agentid);
        $now = time();

        foreach ($rows as $row) {
            $sources = self::sources($row, $declared, $initial, $arbitrations);
            $decision = $active['line'][(int) $row->id] ?? null;
            if (!$decision && isset($active['group'][$row->rubric]) && !self::uncountable($row)) {
                $decision = $active['group'][$row->rubric];
            }
            $effective = self::effective($tools, $agent, $row, $decision, $sources[0], $sources[1]);
            $changed = false;
            foreach ($effective as $field => $value) {
                if (self::differs($row->$field, $value)) {
                    $changed = true;
                    break;
                }
            }
            if ($changed) {
                $update = (object) (['id' => $row->id, 'version' => (int) $row->version + 1, 'timemodified' => $now,
                    'usermodified' => $userid] + $effective);
                $DB->update_record('ose_verif_line', $update);
                foreach ($update as $field => $value) {
                    $row->$field = $value;
                }
            }
        }
        self::totals($campaignid, $agentid, $rows, $tools);
        result_store::refresh_agent($campaignid, $agentid, [campaign_calculator::KIND_VALIDATED], $tools->calculator);
        return $rows;
    }

    /**
     * Valeurs de départ d'une ligne : déclarée (ou arbitrée) et initiale.
     *
     * @param \stdClass $row Ligne en vérification.
     * @param \stdClass[] $declared Lignes déclarées de l'agent.
     * @param \stdClass[] $initial Lignes initiales de l'agent.
     * @param \stdClass[] $arbitrations Arbitrages de l'agent.
     * @return array [declared|null, initial|null], chacune [rubric, data].
     */
    private static function sources(\stdClass $row, array $declared, array $initial, array $arbitrations): array {
        $read = static function (?\stdClass $record): ?array {
            return $record ? ['rubric' => (string) $record->rubric, 'data' => (array) json_decode((string) $record->data, true)]
                : null;
        };
        $i = $row->initialid ? $read($initial[$row->initialid] ?? null) : null;
        if ($row->arbitrationid) {
            $d = $read($arbitrations[$row->arbitrationid] ?? null);
        } else if ($row->lineid) {
            $d = $read($declared[$row->lineid] ?? null);
        } else {
            // Déclaration traitée sur la base de l'initiale.
            $d = $row->nature === classifier::NATURE_DELETED ? null : $i;
        }
        return [$d, $i];
    }

    /**
     * La ligne ne peut-elle jamais compter (non réalisée, ou absente de la déclaration) ?
     *
     * @param \stdClass $row Ligne en vérification.
     * @return bool
     */
    public static function uncountable(\stdClass $row): bool {
        return in_array($row->nature, [classifier::NATURE_NOTREALISED, classifier::NATURE_DELETED], true);
    }

    /**
     * État en vigueur d'une ligne.
     *
     * @param \stdClass $tools Outils.
     * @param \stdClass $agent Agent.
     * @param \stdClass $row Ligne en vérification.
     * @param \stdClass|null $decision Décision en vigueur (de ligne ou de groupe).
     * @param array|null $declared Ligne déclarée [rubric, data].
     * @param array|null $initial Ligne initiale [rubric, data].
     * @return array status, circuit, source, decisionid, data, eqtd.
     */
    public static function effective(
        \stdClass $tools,
        \stdClass $agent,
        \stdClass $row,
        ?\stdClass $decision,
        ?array $declared,
        ?array $initial
    ): array {
        $result = static function (string $status, string $circuit, ?array $line, ?string $eqtd = null) use ($row, $decision) {
            $source = $row->arbitrationid ? vocabulary::SOURCE_ARBITRATION : vocabulary::SOURCE_AUTO;
            if ($decision) {
                $source = $decision->arbitrationid ? vocabulary::SOURCE_ARBITRATION
                    : ($decision->scope === vocabulary::DECISION_GROUP ? vocabulary::SOURCE_GROUP : vocabulary::SOURCE_LINE);
            }
            return [
                'status' => $status,
                'circuit' => $circuit,
                'source' => $source,
                'decisionid' => $decision ? (int) $decision->id : 0,
                'data' => $line ? json_encode(['rubric' => $line['rubric'], 'values' => $line['data']]) : null,
                'eqtd' => $eqtd,
            ];
        };
        if ($row->replacedby) {
            return $result(vocabulary::STATUS_REPLACED, '', $declared, null);
        }
        $compute = function (?array $line) use ($tools, $agent): array {
            if (!$line) {
                return [null, null];
            }
            $prepared = self::prepare($tools, $line['rubric'], $line['data'], $agent);
            if (!$prepared) {
                return [$line, null];
            }
            return [['rubric' => $prepared['rubric'], 'data' => $prepared['data']],
                $prepared['eqtd'] instanceof decimal ? $prepared['eqtd']->stored() : null];
        };

        if (!$decision) {
            if ($row->arbitrationid) {
                [$line, $eqtd] = $compute($declared);
                if ($eqtd === null) {
                    return $result(vocabulary::STATUS_INCOMPLETE, '', $line);
                }
                return $result((string) $row->autostatus, (string) $row->autocircuit, $line, $eqtd);
            }
            [$line, $eqtd] = $compute($declared);
            $circuit = $row->autostatus === vocabulary::STATUS_VALIDATED ? (string) $row->autocircuit : '';
            return $result((string) $row->autostatus, $circuit, $line ?? $initial, $eqtd);
        }

        $data = (array) json_decode((string) $decision->data, true);
        $action = (string) $decision->action;
        if ($action === vocabulary::ACTION_CONFIRM) {
            [$line, $eqtd] = $compute($declared);
            return $result(vocabulary::STATUS_WAITING, '', $line ?? $initial, $eqtd);
        }
        if ($action === vocabulary::ACTION_REFUSE) {
            [$line, $eqtd] = $compute($declared ?? $initial);
            return $result(vocabulary::STATUS_REFUSED, $tools->refuse, $line, $eqtd);
        }
        if (self::uncountable($row)) {
            // Une ligne non réalisée ou absente n'est jamais comptée, quelle que soit la décision.
            [$line, $eqtd] = $compute($declared ?? $initial);
            return $result(vocabulary::STATUS_NOTCOUNTED, '', $line, $eqtd);
        }
        $circuit = (string) $decision->circuit;
        if ($circuit === '') {
            $circuit = $row->autocircuit !== '' ? (string) $row->autocircuit : $tools->default;
        }
        switch ($action) {
            case vocabulary::ACTION_INITIAL:
                if (!$initial) {
                    // Une ligne ajoutée ramenée à l'initiale est refusée.
                    [$line, $eqtd] = $compute($declared);
                    return $result(vocabulary::STATUS_REFUSED, $tools->refuse, $line, $eqtd);
                }
                $source = $initial;
                break;
            case vocabulary::ACTION_MOVE:
                $source = $declared;
                if (!empty($data['rubric'])) {
                    $source = self::moved($tools, $declared, (string) $data['rubric'], $data);
                }
                break;
            case vocabulary::ACTION_CORRECT:
                $source = self::corrected($tools, $declared, $data);
                break;
            default:
                $source = $declared;
        }
        [$line, $eqtd] = $compute($source);
        if ($eqtd === null) {
            // Une ligne dont l'eqTD n'est pas calculable n'est jamais validée.
            return $result(vocabulary::STATUS_INCOMPLETE, '', $line);
        }
        return $result(vocabulary::STATUS_VALIDATED, $circuit, $line, $eqtd);
    }

    /**
     * Ligne corrigée : valeur de base et type remplacés.
     *
     * @param \stdClass $tools Outils.
     * @param array|null $line Ligne [rubric, data].
     * @param array $data base, type.
     * @return array|null
     */
    public static function corrected(\stdClass $tools, ?array $line, array $data): ?array {
        if (!$line) {
            return null;
        }
        $base = $tools->classifier->base_field($line['rubric']);
        $type = $tools->classifier->type_field($line['rubric']);
        if ($base !== '' && isset($data['base']) && $data['base'] !== '') {
            $line['data'][$base] = (string) $data['base'];
        }
        if ($type !== '' && isset($data['type']) && $data['type'] !== '') {
            $line['data'][$type] = (string) $data['type'];
        }
        return $line;
    }

    /**
     * Ligne déplacée vers une rubrique d'activité : les champs communs sont repris, la valeur de
     * base et le type saisis, la ligne marquée réalisée.
     *
     * @param \stdClass $tools Outils.
     * @param array|null $line Ligne d'origine [rubric, data].
     * @param string $rubric Rubrique de destination.
     * @param array $data base, type.
     * @return array|null
     */
    public static function moved(\stdClass $tools, ?array $line, string $rubric, array $data): ?array {
        $definition = $tools->settings->rubric($rubric);
        if (!$line || !$definition) {
            return null;
        }
        $values = [];
        foreach ($definition['fields'] ?? [] as $field) {
            $id = (string) $field['id'];
            if (array_key_exists($id, $line['data'])) {
                $values[$id] = $line['data'][$id];
            }
        }
        $rules = $tools->calculator->rules;
        foreach ($rules->realisation_fields($rubric) as $field) {
            $counted = $rules->counted_values($rubric, $field);
            if ($counted && !in_array((string) ($values[$field] ?? ''), $counted, true)) {
                $values[$field] = $tools->settings->text('realise_defaut') !== ''
                    && in_array($tools->settings->text('realise_defaut'), $counted, true)
                    ? $tools->settings->text('realise_defaut') : reset($counted);
            }
        }
        return self::corrected($tools, ['rubric' => $rubric, 'data' => $values], $data);
    }

    /**
     * Totaux de l'agent et drapeau d'alerte : déclaré au-delà de l'initial plus le seuil.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param \stdClass[] $rows Lignes en vérification.
     * @param \stdClass $tools Outils.
     */
    private static function totals(int $campaignid, int $agentid, array $rows, \stdClass $tools): void {
        global $DB;

        $initial = decimal::zero();
        $declared = decimal::zero();
        foreach ($rows as $row) {
            if ($row->arbitrationid) {
                continue;
            }
            if ($row->initialeqtd !== null && $row->initialid) {
                $initial = $initial->add(decimal::of((string) $row->initialeqtd) ?? decimal::zero());
            }
            if ($row->declaredeqtd !== null && $row->nature !== classifier::NATURE_NOTREALISED) {
                $declared = $declared->add(decimal::of((string) $row->declaredeqtd) ?? decimal::zero());
            }
        }
        $threshold = decimal::of((string) ($tools->settings->number('seuil_alerte_verification') ?? 0)) ?? decimal::zero();
        $limit = $initial->add($initial->mul($threshold)->div(decimal::of(100)));
        $alert = $declared->cmp($limit) > 0 ? 1 : 0;
        $record = self::agent_record($campaignid, $agentid);
        $update = ['initialeqtd' => $initial->stored(), 'declaredeqtd' => $declared->stored(), 'alert' => $alert];
        $changed = false;
        foreach ($update as $field => $value) {
            if (self::differs($record->$field, $value)) {
                $changed = true;
            }
        }
        if ($changed) {
            $DB->update_record('ose_verif_agent', (object) (['id' => $record->id, 'timemodified' => time()] + $update));
        }
    }

    /**
     * Lignes du jeu validé d'un agent, pour le calcul : les lignes validées et refusées, avec
     * leur circuit ; une ligne refusée, exclue ou d'un circuit pour information ne compte pas.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return array[]|null Nul si l'agent n'est pas en vérification.
     */
    public static function validated_lines(int $campaignid, int $agentid): ?array {
        global $DB;

        $rows = $DB->get_records('ose_verif_line', ['campaignid' => $campaignid, 'agentid' => $agentid], 'id');
        if (!$rows) {
            return null;
        }
        $settings = settings::of_record($campaignid);
        $roles = [];
        foreach ($settings->content['circuits'] ?? [] as $circuit) {
            $roles[(string) $circuit['id']] = (string) $circuit['role'];
        }
        $lines = [];
        foreach ($rows as $row) {
            if (!in_array($row->status, [vocabulary::STATUS_VALIDATED, vocabulary::STATUS_REFUSED], true) || !$row->data) {
                continue;
            }
            $data = (array) json_decode((string) $row->data, true);
            $retained = $row->status === vocabulary::STATUS_VALIDATED && !$row->excluded;
            $counted = $retained && ($roles[$row->circuit] ?? '') !== vocabulary::ROLE_INFO;
            $lines[] = ['id' => (int) $row->id, 'ref' => (string) $row->ref, 'rubric' => (string) ($data['rubric'] ?? ''),
                'data' => (array) ($data['values'] ?? []), 'circuit' => (string) $row->circuit, 'counted' => $counted,
                'retained' => $retained];
        }
        return $lines;
    }

    /**
     * Agent tel que le jeu validé le voit : l'eqTD de congé est celui que le validateur a fixé
     * (P1), et aucun sinon.
     *
     * @param \stdClass $agent Agent.
     * @return \stdClass
     */
    public static function validated_agent(\stdClass $agent): \stdClass {
        global $DB;

        $copy = clone $agent;
        $copy->leaveeqtd = $DB->get_field(
            'ose_verif_agent',
            'leaveeqtd',
            ['campaignid' => $agent->campaignid, 'agentid' => $agent->id]
        ) ?: null;
        return $copy;
    }

    /**
     * Lignes en attente d'un agent (hors lignes exclues et remplacées).
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return \stdClass[]
     */
    public static function pending(int $campaignid, int $agentid): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(vocabulary::PENDING, SQL_PARAMS_NAMED);
        $params += ['campaignid' => $campaignid, 'agentid' => $agentid];
        return $DB->get_records_select(
            'ose_verif_line',
            "campaignid = :campaignid AND agentid = :agentid AND status $insql AND replacedby = 0",
            $params,
            'id'
        );
    }

    /**
     * Empreinte de l'état des lignes d'un agent : elle change dès qu'une ligne change (sa version
     * avance), apparaît ou disparaît. La page qui propose une validation la transmet ; la
     * validation est refusée si elle ne correspond plus.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return string
     */
    public static function agent_token(int $campaignid, int $agentid): string {
        global $DB;

        $row = $DB->get_record_sql(
            'SELECT COUNT(1) AS n, COALESCE(SUM(version), 0) AS versions, COALESCE(MAX(id), 0) AS lastid
               FROM {ose_verif_line}
              WHERE campaignid = :campaignid AND agentid = :agentid',
            ['campaignid' => $campaignid, 'agentid' => $agentid]
        );
        return (int) $row->n . '-' . (int) $row->versions . '-' . (int) $row->lastid;
    }

    /**
     * Empreintes de plusieurs agents en une requête (voir agent_token()).
     *
     * @param int $campaignid Campagne.
     * @param int[] $agentids Agents.
     * @return string[] Agent => empreinte.
     */
    public static function agent_tokens(int $campaignid, array $agentids): array {
        global $DB;

        $tokens = [];
        foreach ($agentids as $agentid) {
            $tokens[(int) $agentid] = '0-0-0';
        }
        if (!$tokens) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($tokens), SQL_PARAMS_NAMED);
        $rs = $DB->get_recordset_sql(
            "SELECT agentid, COUNT(1) AS n, COALESCE(SUM(version), 0) AS versions, COALESCE(MAX(id), 0) AS lastid
               FROM {ose_verif_line}
              WHERE campaignid = :campaignid AND agentid $insql
           GROUP BY agentid",
            $params + ['campaignid' => $campaignid]
        );
        foreach ($rs as $row) {
            $tokens[(int) $row->agentid] = (int) $row->n . '-' . (int) $row->versions . '-' . (int) $row->lastid;
        }
        $rs->close();
        return $tokens;
    }

    /**
     * Lignes en attente sous la forme « identifiant => version », telles qu'une page les affiche.
     *
     * @param \stdClass[] $pending Lignes en attente.
     * @return int[]
     */
    public static function versions(array $pending): array {
        $versions = [];
        foreach ($pending as $row) {
            $versions[(int) $row->id] = (int) $row->version;
        }
        ksort($versions);
        return $versions;
    }

    /**
     * Valide la vérification d'un agent. Avec des lignes en attente, seulement si le validateur
     * le force : elles sont exclues du paiement et listées.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @param bool $force Valider malgré les lignes en attente.
     * @param int $userid Validateur.
     * @param int[]|null $expected Lignes en attente affichées au validateur (identifiant => version) :
     *     la validation est refusée si elles ont changé depuis. Nul : pas de contrôle.
     * @param string $token Empreinte des lignes affichées (agent_token()), vide : pas de contrôle.
     * @return \stdClass[] Lignes exclues.
     */
    public static function validate_agent(
        \stdClass $campaign,
        int $agentid,
        bool $force,
        int $userid,
        ?array $expected = null,
        string $token = ''
    ): array {
        global $DB;

        self::require_writable($campaign);
        return declaration_manager::locked($agentid, function () use (
            $campaign,
            $agentid,
            $force,
            $userid,
            $expected,
            $token,
            $DB
        ): array {
            $record = self::agent_record((int) $campaign->id, $agentid);
            if ($record->state === vocabulary::AGENT_VALIDATED) {
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            }
            $pending = self::pending((int) $campaign->id, $agentid);
            if ($expected !== null) {
                // Validation forcée : ce qui est exclu doit être exactement ce que le validateur a vu.
                ksort($expected);
                if (self::versions($pending) !== array_map('intval', $expected)) {
                    throw new \moodle_exception('error:statechanged', 'mod_ose');
                }
            }
            if ($token !== '' && $token !== self::agent_token((int) $campaign->id, $agentid)) {
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            }
            if ($pending && !$force) {
                throw new \moodle_exception('error:verifpending', 'mod_ose', '', count($pending));
            }
            $transaction = $DB->start_delegated_transaction();
            foreach ($pending as $row) {
                $DB->set_field('ose_verif_line', 'excluded', 1, ['id' => $row->id]);
            }
            $DB->update_record('ose_verif_agent', (object) ['id' => $record->id, 'state' => vocabulary::AGENT_VALIDATED,
                'excluded' => count($pending), 'userid' => $userid, 'timevalidated' => time(), 'timemodified' => time()]);
            $declaration = declaration_manager::get((int) $campaign->id, $agentid);
            if ($declaration) {
                $DB->update_record('ose_declaration', (object) ['id' => $declaration->id,
                    'state' => declaration_manager::STATE_VALIDATED, 'timemodified' => time(), 'usermodified' => $userid]);
            }
            journal::add($campaign->oseid, $campaign->id, 'verif_agent_validated', 'agent', $agentid, [
                'excluded' => array_values(array_map(static function ($row) {
                    return $row->ref;
                }, $pending)),
            ]);
            $transaction->allow_commit();
            self::apply_agent((int) $campaign->id, $agentid, null, $userid);
            self::trigger('\mod_ose\event\verif_agent_validated', $campaign, $agentid, (int) $record->id, [
                'excluded' => count($pending),
            ]);
            return $pending;
        });
    }

    /**
     * Valide en lot des agents prêts (aucune ligne en attente). Chaque agent est validé sous son
     * propre verrou ; celui dont les lignes ont changé depuis l'affichage, qui n'est plus prêt
     * ou qu'un autre validateur vient de valider est refusé, les autres sont validés.
     *
     * @param \stdClass $campaign Campagne.
     * @param string[] $tokens Agent => empreinte affichée (agent_token()).
     * @param int $userid Validateur.
     * @return array ['validated' => int[] agents, 'refused' => [agent => message]]
     */
    public static function validate_ready(\stdClass $campaign, array $tokens, int $userid): array {
        self::require_writable($campaign);
        $result = ['validated' => [], 'refused' => []];
        foreach ($tokens as $agentid => $token) {
            try {
                self::validate_agent($campaign, (int) $agentid, false, $userid, [], (string) $token);
                $result['validated'][] = (int) $agentid;
            } catch (\moodle_exception $e) {
                $result['refused'][(int) $agentid] = $e->getMessage();
            }
        }
        return $result;
    }

    /**
     * Rouvre la vérification d'un agent validé, avec un motif.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @param string $reason Motif.
     * @param int $userid Validateur.
     */
    public static function reopen_agent(\stdClass $campaign, int $agentid, string $reason, int $userid): void {
        global $DB;

        self::require_writable($campaign);
        // OSE définitif : le délai d'appel est échu, aucun retour possible.
        \mod_ose\local\output\claim_manager::require_not_final((int) $campaign->id, $agentid);
        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        declaration_manager::locked($agentid, function () use ($campaign, $agentid, $reason, $userid, $DB): void {
            $record = self::agent_record((int) $campaign->id, $agentid);
            if ($record->state !== vocabulary::AGENT_VALIDATED) {
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            }
            $transaction = $DB->start_delegated_transaction();
            $DB->set_field('ose_verif_line', 'excluded', 0, ['campaignid' => $campaign->id, 'agentid' => $agentid]);
            $DB->update_record('ose_verif_agent', (object) ['id' => $record->id, 'state' => vocabulary::AGENT_PENDING,
                'excluded' => 0, 'reopenreason' => $reason, 'reopenedby' => $userid, 'timereopened' => time(),
                'timemodified' => time()]);
            $declaration = declaration_manager::get((int) $campaign->id, $agentid);
            if ($declaration) {
                $DB->update_record('ose_declaration', (object) ['id' => $declaration->id,
                    'state' => declaration_manager::STATE_INREVIEW, 'timemodified' => time(), 'usermodified' => $userid]);
            }
            journal::add($campaign->oseid, $campaign->id, 'verif_agent_reopened', 'agent', $agentid, ['reason' => $reason]);
            $transaction->allow_commit();
        });
        self::refresh_agent((int) $campaign->id, $agentid);
        self::trigger('\mod_ose\event\verif_agent_reopened', $campaign, $agentid, (int) self::agent_record(
            (int) $campaign->id,
            $agentid
        )->id, ['reason' => $reason]);
    }

    /**
     * Déclenche un événement de la vérification.
     *
     * @param string $class Classe.
     * @param \stdClass $campaign Campagne.
     * @param int $agentid Agent.
     * @param int $objectid Objet.
     * @param array $other Données en plus.
     */
    public static function trigger(string $class, \stdClass $campaign, int $agentid, int $objectid, array $other = []): void {
        global $DB;

        $params = [
            'objectid' => $objectid,
            'context' => campaign_manager::context((int) $campaign->oseid),
            'other' => ['label' => $campaign->label, 'agentid' => $agentid] + $other,
        ];
        $userid = (int) $DB->get_field('ose_agent', 'userid', ['id' => $agentid]);
        if ($userid) {
            $params['relateduserid'] = $userid;
        }
        $class::create($params)->trigger();
    }
}
