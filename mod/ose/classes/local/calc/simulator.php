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

namespace mod_ose\local\calc;

use mod_ose\local\declaration\line_store;
use mod_ose\local\prefill\settings;

/**
 * Simulation « à blanc » d'une version du paramétrage sur une campagne, avant de l'enregistrer.
 *
 * Elle passe par le même moteur que le recalcul (line_store::derive pour chaque ligne de
 * déclaration, result_store::compute pour les résultats des trois jeux), une fois avec la version
 * en vigueur et une fois avec la version envisagée, et compare les deux : ce qui change est ce que
 * la version, et elle seule, déplace. Rien n'est écrit.
 *
 * Les agents et leurs lignes sont lus un à un (recordsets) : la mémoire ne dépend que du nombre
 * d'agents touchés, dont on ne garde qu'un résumé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class simulator {
    /** @var string Jeu de comparaison d'un agent qui n'a encore aucune ligne. */
    const KIND_SITUATION = 'situation';

    /** Nombre d'agents montrés parmi les plus forts écarts. */
    const TOP = 10;

    /**
     * Simule une version du paramétrage.
     *
     * @param int $campaignid Campagne.
     * @param array $old Paramétrage en vigueur.
     * @param array $new Paramétrage envisagé.
     * @param string[] $kinds Jeux de résultats comparés.
     * @return array agents, agentschanged, lineschanged, resultschanged, linediff (texte décimal : écart
     *      total des eqTD de lignes, seule somme qui ait un sens), indicators (par jeu, période et indicateur :
     *      kind, mode, item, count, diff, maxdiff, maxagentid), top (agentid, lines, linediff, results,
     *      maxitem, maxdiff).
     */
    public static function run(int $campaignid, array $old, array $new, array $kinds = campaign_calculator::KINDS): array {
        global $DB;

        $before = new campaign_calculator(new settings($campaignid, $old));
        $after = new campaign_calculator(new settings($campaignid, $new));
        $report = ['agents' => 0, 'agentschanged' => 0, 'lineschanged' => 0, 'resultschanged' => 0, 'linediff' => '0',
            'indicators' => [], 'top' => []];
        $total = decimal::zero();
        $indicators = [];
        $touched = [];

        $agents = $DB->get_recordset('ose_agent', ['campaignid' => $campaignid, 'included' => 1], 'id');
        foreach ($agents as $agent) {
            $report['agents']++;
            [$lines, $linediff] = self::lines($before, $after, $agent);
            $results = 0;
            $max = null;
            $computedbefore = result_store::compute($before, $agent, $kinds);
            $computedafter = result_store::compute($after, $agent, $kinds);
            $compared = $kinds;
            if (!$computedbefore && !$computedafter) {
                // Avant toute publication, l'agent n'a aucun jeu de lignes : ses indicateurs propres
                // (obligation, plafonds…) se calculent pourtant, et un changement de barème les déplace.
                $computedbefore = [self::KIND_SITUATION => self::situation($before, $agent)];
                $computedafter = [self::KIND_SITUATION => self::situation($after, $agent)];
                $compared = [self::KIND_SITUATION];
            }
            foreach ($compared as $kind) {
                $modes = array_keys(($computedbefore[$kind] ?? []) + ($computedafter[$kind] ?? []));
                foreach ($modes as $mode) {
                    $items = ($computedbefore[$kind][$mode] ?? []) + ($computedafter[$kind][$mode] ?? []);
                    foreach (array_keys($items) as $item) {
                        $from = $computedbefore[$kind][$mode][$item] ?? null;
                        $to = $computedafter[$kind][$mode][$item] ?? null;
                        if (
                            $from && $to && result_store::same($from['value'], $to['value'])
                            && (string) $from['error'] === (string) $to['error']
                        ) {
                            continue;
                        }
                        $results++;
                        $diff = self::number($to['value'] ?? null)->sub(self::number($from['value'] ?? null));
                        $key = $kind . '|' . $mode . '|' . $item;
                        $indicator = $indicators[$key] ?? ['kind' => $kind, 'mode' => $mode, 'item' => (string) $item,
                            'count' => 0, 'diff' => decimal::zero(), 'maxdiff' => decimal::zero(), 'maxagentid' => 0];
                        $indicator['count']++;
                        $indicator['diff'] = $indicator['diff']->add($diff);
                        if ($diff->abs()->cmp($indicator['maxdiff']->abs()) > 0) {
                            $indicator['maxdiff'] = $diff;
                            $indicator['maxagentid'] = (int) $agent->id;
                        }
                        $indicators[$key] = $indicator;
                        $larger = $max === null || $diff->abs()->cmp($max[1]->abs()) > 0;
                        if (($kind === campaign_calculator::KIND_DECLARED || $kind === self::KIND_SITUATION) && $larger) {
                            $max = [$mode . '|' . $item, $diff];
                        }
                    }
                }
            }
            unset($computedbefore, $computedafter);
            if (!$lines && !$results) {
                continue;
            }
            $report['agentschanged']++;
            $report['lineschanged'] += $lines;
            $report['resultschanged'] += $results;
            $total = $total->add($linediff);
            $touched[] = ['agentid' => (int) $agent->id, 'lines' => $lines, 'linediff' => $linediff, 'results' => $results,
                'maxitem' => $max ? $max[0] : '', 'maxdiff' => $max ? $max[1] : decimal::zero()];
        }
        $agents->close();

        // Plus forts écarts : d'abord l'écart des eqTD de lignes, puis le plus fort écart d'indicateur
        // du jeu déclaré, chacun comparé à lui-même et jamais additionné à un autre.
        usort($touched, static function (array $a, array $b): int {
            return $b['linediff']->abs()->cmp($a['linediff']->abs())
                ?: $b['maxdiff']->abs()->cmp($a['maxdiff']->abs())
                ?: $a['agentid'] <=> $b['agentid'];
        });
        foreach (array_slice($touched, 0, self::TOP) as $row) {
            $row['linediff'] = $row['linediff']->stored();
            $row['maxdiff'] = $row['maxdiff']->stored();
            $report['top'][] = $row;
        }
        foreach ($indicators as $indicator) {
            $indicator['diff'] = $indicator['diff']->stored();
            $indicator['maxdiff'] = $indicator['maxdiff']->stored();
            $report['indicators'][] = $indicator;
        }
        $report['linediff'] = $total->stored();
        return $report;
    }

    /**
     * Résultats d'un agent calculés sans aucune ligne : sa situation seule.
     *
     * @param campaign_calculator $calculator Calculateur.
     * @param \stdClass $agent Agent.
     * @return array Période => identifiant => résultat.
     */
    private static function situation(campaign_calculator $calculator, \stdClass $agent): array {
        return campaign_calculator::results($calculator->agent($agent, $calculator->prepare([], $agent)));
    }

    /**
     * Lignes de déclaration d'un agent dont l'eqTD ou l'état changerait.
     *
     * @param campaign_calculator $before Calcul avec la version en vigueur.
     * @param campaign_calculator $after Calcul avec la version envisagée.
     * @param \stdClass $agent Agent.
     * @return array [nombre de lignes changées, écart de leurs eqTD (decimal)].
     */
    private static function lines(campaign_calculator $before, campaign_calculator $after, \stdClass $agent): array {
        global $DB;

        $count = 0;
        $diff = decimal::zero();
        $lines = $DB->get_recordset('ose_line', ['campaignid' => $agent->campaignid, 'agentid' => $agent->id], 'id');
        foreach ($lines as $line) {
            if ($line->origdata === null) {
                $line->origdata = $line->data;
            }
            [$eqtdbefore, $statusbefore, $changedbefore, $flagsbefore] = line_store::derive($before->rules, $line, $agent);
            [$eqtdafter, $statusafter, $changedafter, $flagsafter] = line_store::derive($after->rules, $line, $agent);
            if (
                result_store::same($eqtdbefore, $eqtdafter) && $statusbefore === $statusafter
                && $changedbefore === $changedafter && $flagsbefore === $flagsafter
            ) {
                continue;
            }
            $count++;
            $diff = $diff->add(self::number($eqtdafter)->sub(self::number($eqtdbefore)));
        }
        $lines->close();
        return [$count, $diff];
    }

    /**
     * Valeur numérique d'un résultat, zéro s'il est vide ou n'est pas un nombre.
     *
     * @param mixed $value Valeur.
     * @return decimal
     */
    private static function number($value): decimal {
        if ($value === null || $value === '' || is_bool($value)) {
            return decimal::zero();
        }
        if (is_string($value) && !is_numeric(str_replace(',', '.', $value))) {
            return decimal::zero();
        }
        return decimal::of($value) ?? decimal::zero();
    }
}
