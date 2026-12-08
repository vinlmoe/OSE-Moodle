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
use mod_ose\local\prefill\settings;

/**
 * Tableaux de bord : par département, de la direction générale et de la direction de la
 * recherche. Tous partent du jeu validé ; les montants viennent des résultats enregistrés, les
 * répartitions du recalcul de chaque agent, un à la fois.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard {
    /** Types de charge, dans l'ordre d'affichage. */
    const CHARGES = ['service', 'leave', 'nonverif', 'fc', 'summer', 'surcharge', 'derog'];

    /**
     * Type de charge d'une ligne retenue.
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $line Ligne.
     * @return string Un des CHARGES.
     */
    public static function charge(settings $settings, \stdClass $line): string {
        switch ($line->column) {
            case vocabulary::BILAN_LEAVE:
                return 'leave';
            case vocabulary::BILAN_INFO:
                return 'nonverif';
            case vocabulary::BILAN_SUMMER:
                return 'summer';
            case vocabulary::BILAN_SERVICE:
                return 'service';
        }
        if ($line->circuit !== '' && $line->circuit === $settings->text('circuit_fc')) {
            return 'fc';
        }
        if ($line->circuit !== '' && $line->circuit === $settings->text('circuit_surcharge')) {
            return 'surcharge';
        }
        return 'derog';
    }

    /**
     * Valeur enregistrée d'un résultat.
     *
     * @param array $values Résultats de l'agent.
     * @param string $item Résultat.
     * @return decimal
     */
    private static function value(array $values, string $item): decimal {
        $value = $values[$item] ?? null;
        return $value === null || $value === '' ? decimal::zero() : decimal::of((string) $value);
    }

    /**
     * Montants d'un agent : heures retenues, obligation, heures à payer.
     *
     * @param array $content Paramétrage.
     * @param array $values Résultats de l'agent (bilan::values()).
     * @return decimal[] retained, obligation, topay.
     */
    public static function amounts(array $content, array $values): array {
        $service = payment::role_item($content, vocabulary::PAY_SERVICE);
        $total = payment::role_item($content, vocabulary::PAY_TOTAL);
        return [
            'retained' => self::value($values, vocabulary::RESULT_BILAN . vocabulary::BILAN_RETAINED),
            'obligation' => $service !== '' ? self::value($values, vocabulary::RESULT_PAY . $service) : decimal::zero(),
            'topay' => $total !== '' ? self::value($values, vocabulary::RESULT_PAY . $total) : decimal::zero(),
        ];
    }

    /**
     * Tableau d'un département (ou de l'établissement) : une ligne par enseignant, ses montants,
     * sa charge par type et par nature d'activité.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour tous.
     * @param bool $sensitive Le lecteur a droit aux congés et arrêts ; sinon la charge « congés »
     *      et la nature d'activité propre au circuit des congés sont omises.
     * @return array agents (name, dept, status, retained, obligation, topay, charges, natures), natures (libellés),
     *      totals (mêmes clés).
     */
    public static function department(\stdClass $campaign, int $deptid, bool $sensitive = true): array {
        $settings = new settings((int) $campaign->id);
        // Un responsable de département lit le tableau de ses collègues : leurs congés spéciaux et
        // arrêts n'y figurent pas sous leur nom.
        $charges = $sensitive ? self::CHARGES : array_values(array_diff(self::CHARGES, ['leave']));
        $hiddennature = '';
        if (!$sensitive && $settings->text('circuit_conge') !== '') {
            $hiddennature = \core_text::substr(
                agent_output::lookup($settings, 'nature_circuit', [$settings->text('circuit_conge')]),
                0,
                130
            );
        }
        $calculator = new campaign_calculator($settings);
        $agents = bilan::agents((int) $campaign->id, ['deptid' => $deptid]);
        $values = bilan::values((int) $campaign->id, array_keys($agents));
        $stored = self::stored_charges((int) $campaign->id, array_keys($agents));
        $rows = [];
        $natures = [];
        $totals = ['retained' => decimal::zero(), 'obligation' => decimal::zero(), 'topay' => decimal::zero(),
            'charges' => array_fill_keys($charges, decimal::zero()), 'natures' => []];
        foreach ($agents as $agent) {
            $row = (object) (['name' => trim($agent->lastname . ' ' . $agent->firstname),
                'dept' => (string) ($agent->deptname ?? ''),
                'status' => (string) $agent->status, 'charges' => array_fill_keys($charges, decimal::zero()), 'natures' => []]
                + self::amounts($settings->content, $values[(int) $agent->id] ?? []));
            if (isset($stored[(int) $agent->id])) {
                // Charges enregistrées avec le bilan : rien à recalculer.
                foreach ($stored[(int) $agent->id] as $item => $value) {
                    if (strpos($item, vocabulary::RESULT_DASH_CHARGE) === 0) {
                        $charge = substr($item, strlen(vocabulary::RESULT_DASH_CHARGE));
                        if (isset($row->charges[$charge])) {
                            $row->charges[$charge] = $value;
                        }
                    } else {
                        $nature = substr($item, strlen(vocabulary::RESULT_DASH_NATURE));
                        if ($hiddennature !== '' && $nature === $hiddennature) {
                            continue;
                        }
                        $natures[$nature] = true;
                        $row->natures[$nature] = $value;
                    }
                }
            } else {
                // Résultats enregistrés avant que les charges ne le soient : calcul de l'agent.
                $output = agent_output::compute($calculator, $agent);
                foreach ($output->retained() as $line) {
                    if ($line->eqtd === null || (!$sensitive && individual::is_leave($line))) {
                        continue;
                    }
                    $charge = self::charge($settings, $line);
                    $row->charges[$charge] = $row->charges[$charge]->add($line->eqtd);
                    $nature = \core_text::substr(individual::nature($settings, $line), 0, 130);
                    $natures[$nature] = true;
                    $row->natures[$nature] = ($row->natures[$nature] ?? decimal::zero())->add($line->eqtd);
                }
                unset($output);
            }
            foreach (['retained', 'obligation', 'topay'] as $key) {
                $totals[$key] = $totals[$key]->add($row->$key);
            }
            foreach ($row->charges as $key => $value) {
                $totals['charges'][$key] = $totals['charges'][$key]->add($value);
            }
            foreach ($row->natures as $key => $value) {
                $totals['natures'][$key] = ($totals['natures'][$key] ?? decimal::zero())->add($value);
            }
            $rows[] = $row;
        }
        return ['agents' => $rows, 'natures' => array_keys($natures), 'totals' => $totals];
    }

    /**
     * Charges enregistrées avec le bilan, par agent : seuls les agents dont les charges ont été
     * enregistrées (un résultat par type, même nul) sont rendus.
     *
     * @param int $campaignid Campagne.
     * @param int[] $agentids Agents.
     * @return array Agent => résultat (dash:…) => eqTD.
     */
    public static function stored_charges(int $campaignid, array $agentids): array {
        global $DB;

        if (!$agentids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
        $params += ['campaignid' => $campaignid, 'kind' => campaign_calculator::KIND_VALIDATED,
            'mode' => campaign_calculator::MODE_REALISED, 'dash' => $DB->sql_like_escape('dash:') . '%'];
        $select = "campaignid = :campaignid AND kind = :kind AND mode = :mode AND agentid $insql AND "
            . $DB->sql_like('item', ':dash');
        $values = [];
        $rs = $DB->get_recordset_select('ose_result', $select, $params, 'id', 'id, agentid, item, value');
        foreach ($rs as $row) {
            $values[(int) $row->agentid][$row->item] = $row->value === null ? decimal::zero() : decimal::of((string) $row->value);
        }
        $rs->close();
        // Un agent n'est complet que si ses charges par type sont toutes là.
        return array_filter($values, static function (array $items): bool {
            return isset($items[vocabulary::RESULT_DASH_CHARGE . self::CHARGES[0]]);
        });
    }

    /**
     * Synthèse de la direction générale, par département : enseignants, montants, charge
     * moyenne par enseignant-chercheur, formations obligatoires réalisées, thèses dirigées.
     *
     * @param \stdClass $campaign Campagne.
     * @return \stdClass[] Une ligne par département (« – » pour les agents sans département).
     */
    public static function direction(\stdClass $campaign): array {
        $settings = new settings((int) $campaign->id);
        $agents = bilan::agents((int) $campaign->id);
        $values = bilan::values((int) $campaign->id, array_keys($agents));
        $director = $settings->text('these_role_director');
        $rows = [];
        individual::preload($campaign, $agents, $settings);
        try {
            $rows = self::direction_rows($campaign, $settings, $agents, $values, $director);
        } finally {
            individual::release();
        }
        foreach ($rows as $row) {
            $row->average = $row->ec ? $row->ecretained->div(decimal::of((string) $row->ec)) : null;
        }
        uasort($rows, static function ($a, $b): int {
            return strcmp($a->dept, $b->dept);
        });
        return array_values($rows);
    }

    /**
     * Lignes de la synthèse de la direction générale, par département.
     *
     * @param \stdClass $campaign Campagne.
     * @param settings $settings Paramétrage.
     * @param \stdClass[] $agents Agents du bilan.
     * @param array $values Résultats du bilan par agent.
     * @param string $director Rôle de directeur de thèse.
     * @return \stdClass[] Département => ligne.
     */
    private static function direction_rows(
        \stdClass $campaign,
        settings $settings,
        array $agents,
        array $values,
        string $director
    ): array {
        $rows = [];
        foreach ($agents as $agent) {
            $key = (int) $agent->deptid;
            if (!isset($rows[$key])) {
                $rows[$key] = (object) ['dept' => (string) ($agent->deptname ?? ''), 'teachers' => 0, 'ec' => 0,
                    'retained' => decimal::zero(), 'obligation' => decimal::zero(), 'topay' => decimal::zero(),
                    'ecretained' => decimal::zero(), 'mandatory' => 0, 'mandatorydue' => 0, 'theses' => 0];
            }
            $row = $rows[$key];
            $amounts = self::amounts($settings->content, $values[(int) $agent->id] ?? []);
            $row->teachers++;
            foreach (['retained', 'obligation', 'topay'] as $name) {
                $row->$name = $row->$name->add($amounts[$name]);
            }
            if (cneca::applies($settings, $agent)) {
                $row->ec++;
                $row->ecretained = $row->ecretained->add($amounts['retained']);
            }
            foreach (individual::mandatory($agent, $settings) as $done) {
                $row->mandatorydue++;
                $row->mandatory += $done ? 1 : 0;
            }
            foreach (individual::theses($campaign, $agent, $settings) as $these) {
                $row->theses += $these->campaign === (string) $campaign->label && $these->role === $director ? 1 : 0;
            }
        }
        return $rows;
    }

    /**
     * Tableau de la direction de la recherche : par enseignant, publications déclarées,
     * absentes de HAL, HAL non déclarées, expertises ; production par année et place dans les
     * auteurs.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour tous.
     * @return array agents (name, dept, declared, nothal, halonly, expertises), years (année => nombre),
     *      positions (libellé => nombre).
     */
    public static function research(\stdClass $campaign, int $deptid): array {
        $settings = new settings((int) $campaign->id);
        $agents = bilan::agents((int) $campaign->id, ['deptid' => $deptid]);
        $rows = [];
        $years = [];
        $positions = [];
        individual::preload($campaign, $agents, $settings);
        try {
            foreach ($agents as $agent) {
                $publications = individual::publications($campaign, $agent, $settings);
                $nothal = count(array_filter($publications['declared'], static function ($publication): bool {
                    return $publication->hal === '';
                }));
                foreach ($publications['all'] as $doc) {
                    $year = $doc->year !== '' ? $doc->year : get_string('individualnodate', 'mod_ose');
                    $years[$year] = ($years[$year] ?? 0) + 1;
                    $position = $doc->position !== '' ? $doc->position : get_string('none');
                    $positions[$position] = ($positions[$position] ?? 0) + 1;
                }
                foreach ($publications['declared'] as $publication) {
                    if ($publication->hal === '') {
                        $year = $publication->year !== '' ? $publication->year : get_string('individualnodate', 'mod_ose');
                        $years[$year] = ($years[$year] ?? 0) + 1;
                    }
                }
                $rows[] = (object) ['name' => trim($agent->lastname . ' ' . $agent->firstname),
                    'dept' => (string) ($agent->deptname ?? ''), 'declared' => count($publications['declared']),
                    'nothal' => $nothal, 'halonly' => count($publications['hal']),
                    'expertises' => count(individual::declared($agent, $settings->text('rubrique_expertises')))];
            }
        } finally {
            individual::release();
        }
        ksort($years);
        arsort($positions);
        return ['agents' => $rows, 'years' => $years, 'positions' => $positions];
    }

    /**
     * Part d'une valeur dans un total, en pourcentage.
     *
     * @param decimal $value Valeur.
     * @param decimal $total Total.
     * @return decimal|null Nul si le total est nul.
     */
    public static function percent(decimal $value, decimal $total): ?decimal {
        return $total->is_zero() ? null : $value->mul(decimal::of('100'))->div($total);
    }
}
