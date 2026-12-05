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

use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\evaluator;
use mod_ose\local\calc\line_attributes;
use mod_ose\local\calc\scope;
use mod_ose\local\calc\trace;
use mod_ose\local\prefill\settings;
use mod_ose\local\verification\vocabulary as verif;

/**
 * Bilan de paiement d'un agent : agrégation des eqTD validés par circuit, puis indicateurs de
 * paiement du paramétrage (section « Paiement »), évalués par l'interpréteur.
 *
 * Le code ne fait que ranger les eqTD dans les colonnes de base selon le rôle du circuit ;
 * toute la formule de paiement est dans le paramétrage.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class payment {
    /**
     * Colonnes de base du bilan d'un agent.
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass|array $agent Agent tel que le jeu validé le voit (eqTD de congé fixé).
     * @param array[] $lines Lignes préparées du jeu validé.
     * @param array[] $rows Lignes vues par les agrégats (même ordre), avec l'eqTD plafonné.
     * @return decimal[] Identifiant (vocabulary::bilan_identifiers) => eqTD.
     */
    public static function base(settings $settings, $agent, array $lines, array $rows): array {
        $roles = [];
        $values = [];
        foreach ($settings->content['circuits'] ?? [] as $circuit) {
            $roles[(string) $circuit['id']] = (string) $circuit['role'];
            $values[vocabulary::BILAN_CIRCUIT_PREFIX . $circuit['id']] = decimal::zero();
        }
        foreach (vocabulary::BILAN_BASE as $id) {
            $values[$id] = decimal::zero();
        }
        $leave = $settings->text('circuit_conge');
        $summer = $settings->text('circuit_tc_ete');
        $refuse = $settings->text('circuit_refus');
        foreach ($lines as $index => $line) {
            if (empty($line['retained'])) {
                continue;
            }
            $eqtd = self::line_eqtd($line, $rows[$index] ?? [], $roles);
            if ($eqtd === null) {
                continue;
            }
            $circuit = (string) $line['circuit'];
            $role = $roles[$circuit] ?? '';
            $column = self::column($circuit, $role, $leave, $summer, $refuse);
            if ($column === null) {
                continue;
            }
            $values[$column] = $values[$column]->add($eqtd);
            $key = vocabulary::BILAN_CIRCUIT_PREFIX . $circuit;
            $values[$key] = ($values[$key] ?? decimal::zero())->add($eqtd);
        }
        $leaveeqtd = ((array) $agent)['leaveeqtd'] ?? null;
        $agentleave = $leaveeqtd === null || $leaveeqtd === '' ? null : decimal::of((string) $leaveeqtd);
        if ($agentleave !== null) {
            $values[vocabulary::BILAN_LEAVE] = $values[vocabulary::BILAN_LEAVE]->add($agentleave);
        }
        $retained = decimal::zero();
        foreach (
            [vocabulary::BILAN_SERVICE, vocabulary::BILAN_LEAVE, vocabulary::BILAN_SUMMER, vocabulary::BILAN_DEROG,
                vocabulary::BILAN_INFO] as $id
        ) {
            $retained = $retained->add($values[$id]);
        }
        $values[vocabulary::BILAN_RETAINED] = $retained;
        return $values;
    }

    /**
     * eqTD qu'une ligne retenue apporte au bilan : l'eqTD plafonné si elle compte, son eqTD de
     * ligne si elle est d'un circuit pour information ; rien sinon.
     *
     * @param array $line Ligne préparée.
     * @param array $row Ligne vue par les agrégats.
     * @param string[] $roles Circuit => rôle.
     * @return decimal|null
     */
    public static function line_eqtd(array $line, array $row, array $roles): ?decimal {
        if (!empty($row[line_attributes::COUNTED]) && $row[line_attributes::EQTD] instanceof decimal) {
            return $row[line_attributes::EQTD];
        }
        if (($roles[(string) $line['circuit']] ?? '') === verif::ROLE_INFO && $line['eqtd'] instanceof decimal) {
            return $line['eqtd'];
        }
        return null;
    }

    /**
     * Colonne de base où une ligne validée entre.
     *
     * @param string $circuit Circuit.
     * @param string $role Rôle du circuit.
     * @param string $leave Circuit des congés.
     * @param string $summer Circuit du TC d'été.
     * @param string $refuse Circuit des refus.
     * @return string|null Nul pour une ligne qui n'entre pas dans le bilan.
     */
    public static function column(string $circuit, string $role, string $leave, string $summer, string $refuse): ?string {
        if ($circuit === '' || $circuit === $refuse) {
            return null;
        }
        if ($circuit === $leave) {
            return vocabulary::BILAN_LEAVE;
        }
        if ($circuit === $summer) {
            return vocabulary::BILAN_SUMMER;
        }
        switch ($role) {
            case verif::ROLE_SERVICE:
                return vocabulary::BILAN_SERVICE;
            case verif::ROLE_PAID:
                return vocabulary::BILAN_DEROG;
            case verif::ROLE_INFO:
                return vocabulary::BILAN_INFO;
        }
        return null;
    }

    /**
     * Indicateurs de paiement, chacun après ceux qu'il lit.
     *
     * @param evaluator $evaluator Interpréteur.
     * @param array $content Paramétrage.
     * @param \stdClass|array $agent Agent.
     * @param array $base Colonnes de base (decimal ou nombre).
     * @param array $indicators Indicateurs de synthèse : identifiant => valeur.
     * @return trace[] Identifiant => trace, dans l'ordre du paramétrage.
     */
    public static function traces(evaluator $evaluator, array $content, $agent, array $base, array $indicators): array {
        $values = $base + $indicators + agent_calculator::variables($content) + agent_calculator::attributes($agent);
        $tables = agent_calculator::tables($content);
        $lists = agent_calculator::lists($content);
        $traces = [];
        foreach (agent_calculator::ordered($content, 'payment') as $item) {
            $trace = $evaluator->trace((string) $item['formula'], new scope($values, $tables, $lists));
            $trace->label = (string) ($item['label'] ?? $item['id']);
            $traces[$item['id']] = $trace;
            $values[$item['id']] = $trace->error ? null : ($trace->exact ?? $trace->value);
        }
        $ordered = [];
        foreach ($content['payment'] ?? [] as $item) {
            $ordered[$item['id']] = $traces[$item['id']];
        }
        return $ordered;
    }

    /**
     * Résultats du bilan et du paiement d'un agent, à enregistrer avec ceux du jeu validé.
     *
     * @param campaign_calculator $calculator Calculateur.
     * @param \stdClass|array $agent Agent (jeu validé).
     * @param array[] $lines Lignes préparées.
     * @param array $period Période réalisée calculée (caps, indicators, lines).
     * @return array Identifiant (bilan:…, pay:…) => ['value', 'error'].
     */
    public static function results(campaign_calculator $calculator, $agent, array $lines, array $period): array {
        $settings = $calculator->settings;
        $base = self::base($settings, $agent, $lines, $period['lines']);
        $results = [];
        foreach ($base as $id => $value) {
            $results[vocabulary::RESULT_BILAN . $id] = ['value' => $value->stored(), 'error' => null];
        }
        $indicators = [];
        foreach ($period['indicators'] as $id => $trace) {
            $indicators[$id] = $trace->error ? null : ($trace->exact ?? $trace->value);
        }
        $traces = self::traces($settings->evaluator(), $settings->content, $agent, $base, $indicators);
        foreach ($traces as $id => $trace) {
            $results[vocabulary::RESULT_PAY . $id] = campaign_calculator::result($trace);
        }
        foreach (self::charges($settings, $lines, $period['lines']) as $item => $value) {
            $results[$item] = ['value' => $value->stored(), 'error' => null];
        }
        return $results;
    }

    /**
     * Charge retenue par type et par nature d'activité, enregistrée avec le bilan pour que les
     * tableaux de bord la lisent sans recalculer chaque agent. Les mêmes lignes que
     * agent_output::retained(), rangées par dashboard::charge() et individual::nature().
     *
     * @param settings $settings Paramétrage.
     * @param array $lines Lignes préparées du jeu validé.
     * @param array $rows Lignes calculées de la période.
     * @return decimal[] Résultat (dash:charge:…, dash:nature:…) => eqTD.
     */
    public static function charges(settings $settings, array $lines, array $rows): array {
        $roles = [];
        foreach ($settings->content['circuits'] ?? [] as $circuit) {
            $roles[(string) $circuit['id']] = (string) $circuit['role'];
        }
        $leave = $settings->text('circuit_conge');
        $summer = $settings->text('circuit_tc_ete');
        $refuse = $settings->text('circuit_refus');
        $charges = [];
        foreach (dashboard::CHARGES as $charge) {
            $charges[vocabulary::RESULT_DASH_CHARGE . $charge] = decimal::zero();
        }
        foreach ($lines as $index => $line) {
            if (empty($line['retained'])) {
                continue;
            }
            $eqtd = self::line_eqtd($line, $rows[$index] ?? [], $roles);
            $circuit = (string) ($line['circuit'] ?? '');
            $column = $eqtd === null ? null : self::column($circuit, $roles[$circuit] ?? '', $leave, $summer, $refuse);
            if ($column === null) {
                continue;
            }
            $item = (object) ['column' => $column, 'circuit' => $circuit, 'rubric' => (string) $line['rubric']];
            $charge = vocabulary::RESULT_DASH_CHARGE . dashboard::charge($settings, $item);
            $charges[$charge] = $charges[$charge]->add($eqtd);
            $nature = vocabulary::RESULT_DASH_NATURE . \core_text::substr(individual::nature($settings, $item), 0, 130);
            $charges[$nature] = ($charges[$nature] ?? decimal::zero())->add($eqtd);
        }
        return $charges;
    }

    /**
     * Identifiant de l'indicateur de paiement qui tient un rôle.
     *
     * @param array $content Paramétrage.
     * @param string $role Rôle.
     * @return string Vide si aucun ne le tient.
     */
    public static function role_item(array $content, string $role): string {
        foreach ($content['payment'] ?? [] as $item) {
            if ($item['role'] === $role) {
                return (string) $item['id'];
            }
        }
        return '';
    }
}
