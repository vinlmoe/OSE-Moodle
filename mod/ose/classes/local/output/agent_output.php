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

namespace mod_ose\local\output;

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\result_store;
use mod_ose\local\calc\trace;
use mod_ose\local\prefill\settings;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\vocabulary as verif;

/**
 * Jeu validé d'un agent, recalculé pour les sorties : ses lignes en vérification avec l'eqTD
 * qu'elles apportent au bilan, la colonne où elles entrent, et le calcul du paiement.
 *
 * Les listes et l'export du bilan lisent les résultats enregistrés ; le détail d'un agent,
 * l'OSE individuel et le tableau CNECA lisent ce recalcul, qui donne les mêmes chiffres.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class agent_output {
    /** @var \stdClass Agent (ose_agent). */
    public $agent;

    /** @var \stdClass Agent tel que le jeu validé le voit. */
    public $seen;

    /** @var settings Paramétrage. */
    public $settings;

    /** @var decimal[] Colonnes de base du bilan. */
    public $base = [];

    /** @var trace[] Indicateurs de synthèse du réalisé validé. */
    public $indicators = [];

    /** @var trace[] Indicateurs de paiement. */
    public $payment = [];

    /** @var \stdClass[] Lignes en vérification, enrichies (voir lines()). */
    public $lines = [];

    /** @var string[] Circuit => rôle. */
    public $roles = [];

    /**
     * Calcule le jeu validé d'un agent.
     *
     * @param campaign_calculator $calculator Calculateur de la campagne.
     * @param \stdClass $agent Agent.
     * @return self
     */
    public static function compute(campaign_calculator $calculator, \stdClass $agent): self {
        global $DB;

        $output = new self();
        $output->agent = $agent;
        $output->settings = $calculator->settings;
        $output->seen = verification_manager::validated_agent($agent);
        foreach ($calculator->settings->content['circuits'] ?? [] as $circuit) {
            $output->roles[(string) $circuit['id']] = (string) $circuit['role'];
        }
        $records = result_store::lines(campaign_calculator::KIND_VALIDATED, (int) $agent->campaignid, (int) $agent->id) ?? [];
        $prepared = $calculator->prepare($records, $output->seen);
        $period = $calculator->agent($output->seen, $prepared)[campaign_calculator::MODE_REALISED];
        $output->indicators = $period['indicators'];
        $output->base = payment::base($calculator->settings, $output->seen, $prepared, $period['lines']);
        $indicators = [];
        foreach ($period['indicators'] as $id => $trace) {
            $indicators[$id] = $trace->error ? null : ($trace->exact ?? $trace->value);
        }
        $output->payment = payment::traces(
            $calculator->settings->evaluator(),
            $calculator->settings->content,
            $output->seen,
            $output->base,
            $indicators
        );

        // L'eqTD retenu de chaque ligne validée, par identifiant de ligne en vérification.
        $retained = [];
        foreach ($prepared as $index => $line) {
            if (!empty($line['retained'])) {
                $retained[(int) $line['id']] = payment::line_eqtd($line, $period['lines'][$index] ?? [], $output->roles);
            }
        }
        $leave = $calculator->settings->text('circuit_conge');
        $summer = $calculator->settings->text('circuit_tc_ete');
        $refuse = $calculator->settings->text('circuit_refus');
        $rows = $DB->get_records(
            'ose_verif_line',
            ['campaignid' => $agent->campaignid, 'agentid' => $agent->id],
            'rubric, id'
        );
        $reasons = self::reasons((int) $agent->campaignid, (int) $agent->id);
        foreach ($rows as $row) {
            $data = (array) json_decode((string) $row->data, true);
            $line = (object) [
                'id' => (int) $row->id,
                'ref' => (string) $row->ref,
                'rubric' => (string) ($data['rubric'] ?? $row->rubric),
                'data' => (array) ($data['values'] ?? []),
                'status' => (string) $row->status,
                'circuit' => (string) $row->circuit,
                'category' => (string) $row->category,
                'nature' => (string) $row->nature,
                'excluded' => (bool) $row->excluded,
                'replaced' => (bool) $row->replacedby,
                'lineeqtd' => $row->eqtd !== null ? decimal::of((string) $row->eqtd) : null,
                'declaredeqtd' => $row->declaredeqtd !== null ? decimal::of((string) $row->declaredeqtd) : null,
                'eqtd' => $retained[(int) $row->id] ?? null,
                'column' => null,
                'paid' => false,
                'reason' => $reasons[(int) $row->id] ?? '',
            ];
            if ($line->eqtd !== null) {
                $line->column = payment::column($line->circuit, $output->roles[$line->circuit] ?? '', $leave, $summer, $refuse);
                $line->paid = $line->column !== null && $line->column !== vocabulary::BILAN_INFO;
            }
            $output->lines[] = $line;
        }
        return $output;
    }

    /**
     * Motif de la décision en vigueur de chaque ligne (commentaire du validateur).
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return string[] Ligne en vérification => motif.
     */
    private static function reasons(int $campaignid, int $agentid): array {
        global $DB;

        $reasons = [];
        $sql = "SELECT l.id, d.reason
                  FROM {ose_verif_line} l
                  JOIN {ose_verif_decision} d ON d.id = l.decisionid
                 WHERE l.campaignid = :campaignid AND l.agentid = :agentid";
        foreach ($DB->get_records_sql($sql, ['campaignid' => $campaignid, 'agentid' => $agentid]) as $row) {
            $reasons[(int) $row->id] = trim((string) $row->reason);
        }
        return $reasons;
    }

    /**
     * Lignes retenues (qui entrent dans le bilan).
     *
     * @return \stdClass[]
     */
    public function retained(): array {
        return array_values(array_filter($this->lines, static function (\stdClass $line): bool {
            return $line->eqtd !== null && $line->column !== null;
        }));
    }

    /**
     * Déclarations qui ne comptent pas : refusées, incomplètes, non réalisées, en attente ou
     * exclues ; les lignes remplacées par un arbitrage n'y figurent pas.
     *
     * @return \stdClass[]
     */
    public function not_counted(): array {
        return array_values(array_filter($this->lines, static function (\stdClass $line): bool {
            return !$line->replaced && ($line->eqtd === null || $line->column === null);
        }));
    }

    /**
     * Valeur d'un indicateur de paiement.
     *
     * @param string $role Rôle (vocabulary::PAY_*).
     * @return decimal|null
     */
    public function pay(string $role): ?decimal {
        $id = payment::role_item($this->settings->content, $role);
        if ($id === '' || !isset($this->payment[$id]) || $this->payment[$id]->error) {
            return null;
        }
        return decimal::of($this->payment[$id]->exact ?? $this->payment[$id]->value);
    }

    /**
     * Libellé lisible du statut d'une ligne retenue.
     *
     * @param \stdClass $line Ligne.
     * @return array [libellé, classe de badge].
     */
    public function status_label(\stdClass $line): array {
        $label = $this->circuit_label($line->circuit);
        if ($line->column === vocabulary::BILAN_LEAVE) {
            return [get_string('linestatus_leave', 'mod_ose', $label), 'badge-info'];
        }
        if ($line->column === vocabulary::BILAN_SUMMER) {
            return [get_string('linestatus_summer', 'mod_ose', $label), 'badge-primary'];
        }
        switch ($line->column) {
            case vocabulary::BILAN_SERVICE:
                return [get_string('linestatus_service', 'mod_ose', $label), 'badge-success'];
            case vocabulary::BILAN_DEROG:
                return [get_string('linestatus_derog', 'mod_ose', $label), 'badge-primary'];
            case vocabulary::BILAN_INFO:
                return [get_string('linestatus_info', 'mod_ose', $label), 'badge-secondary'];
        }
        return [get_string('verifstatus_' . $line->status, 'mod_ose'), 'badge-warning'];
    }

    /**
     * Motif lisible d'une déclaration non comptée.
     *
     * @param \stdClass $line Ligne.
     * @return string
     */
    public function not_counted_reason(\stdClass $line): string {
        if ($line->status === verif::STATUS_NOTCOUNTED || $line->nature === 'notrealised') {
            $rules = new \mod_ose\local\declaration\line_rules($this->settings);
            foreach ($rules->realisation_fields($line->rubric) as $field) {
                $value = (string) ($line->data[$field] ?? '');
                $label = self::lookup($this->settings, 'motifs_non_comptes', [$field, $value]);
                if ($label !== '') {
                    return $label;
                }
            }
            return get_string('notcounted_notrealised', 'mod_ose');
        }
        if ($line->excluded) {
            return get_string('notcounted_excluded', 'mod_ose');
        }
        return get_string('notcounted_' . $line->status, 'mod_ose');
    }

    /**
     * Libellé d'un circuit.
     *
     * @param string $circuit Circuit.
     * @return string
     */
    public function circuit_label(string $circuit): string {
        foreach ($this->settings->content['circuits'] ?? [] as $item) {
            if ($item['id'] === $circuit) {
                return $item['label'] !== '' ? (string) $item['label'] : $circuit;
            }
        }
        return $circuit;
    }

    /**
     * Valeur d'une table du paramétrage à plusieurs clés.
     *
     * @param settings $settings Paramétrage.
     * @param string $table Table.
     * @param string[] $keys Clés.
     * @return string Vide si la table ou la ligne manquent.
     */
    public static function lookup(settings $settings, string $table, array $keys): string {
        $definition = $settings->tables()[$table] ?? null;
        if (!$definition) {
            return '';
        }
        $wanted = array_map('mb_strtolower', array_map('strval', $keys));
        foreach ($definition['rows'] as $row) {
            if (array_map('mb_strtolower', array_map('strval', $row['keys'])) === $wanted) {
                return (string) $row['value'];
            }
        }
        return '';
    }
}
