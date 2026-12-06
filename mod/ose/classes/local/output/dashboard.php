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
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\department_manager;
use mod_ose\local\prefill\settings;
use mod_ose\local\verification\vocabulary as verification_vocabulary;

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
     * @param string $status Statut des agents, vide pour tous.
     * @return array agents (name, deptid, dept, status, retained, obligation, topay, charges, natures, previous),
     *      natures (libellés, triés), previous (libellé de la campagne N-1, vide sans elle),
     *      totals (mêmes clés).
     */
    public static function department(\stdClass $campaign, int $deptid, string $status = ''): array {
        $settings = settings::of_record((int) $campaign->id);
        $calculator = new campaign_calculator($settings);
        $agents = bilan::agents((int) $campaign->id, ['deptid' => $deptid, 'status' => $status]);
        $values = bilan::values((int) $campaign->id, array_keys($agents));
        $stored = self::stored_charges((int) $campaign->id, array_keys($agents));
        $previous = self::previous_retained($campaign, $agents);
        $rows = [];
        $natures = [];
        $totals = ['retained' => decimal::zero(), 'obligation' => decimal::zero(), 'topay' => decimal::zero(),
            'charges' => array_fill_keys(self::CHARGES, decimal::zero()), 'natures' => [],
            'previous' => $previous['campaignid'] ? decimal::zero() : null];
        foreach ($agents as $agent) {
            $row = (object) (['name' => trim($agent->lastname . ' ' . $agent->firstname),
                'deptid' => (int) $agent->deptid, 'dept' => (string) ($agent->deptname ?? ''),
                'status' => (string) $agent->status, 'charges' => array_fill_keys(self::CHARGES, decimal::zero()), 'natures' => [],
                'previous' => $previous['values'][(int) $agent->id] ?? null]
                + self::amounts($settings->content, $values[(int) $agent->id] ?? []));
            if ($row->previous !== null) {
                $totals['previous'] = $totals['previous']->add($row->previous);
            }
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
                        $natures[$nature] = true;
                        $row->natures[$nature] = $value;
                    }
                }
            } else {
                // Résultats enregistrés avant que les charges ne le soient : calcul de l'agent.
                $output = agent_output::compute($calculator, $agent);
                foreach ($output->retained() as $line) {
                    if ($line->eqtd === null) {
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
        // Tri selon la langue, accents compris : l'ordre de la base dépend de sa collation.
        \core_collator::asort_objects_by_property($rows, 'name', \core_collator::SORT_NATURAL);
        $natures = array_keys($natures);
        \core_collator::asort($natures, \core_collator::SORT_NATURAL);
        return ['agents' => array_values($rows), 'natures' => array_values($natures), 'totals' => $totals,
            'previous' => $previous['label']];
    }

    /**
     * Heures retenues de la campagne précédente pour les mêmes agents (même compte, sinon même
     * identifiant RH), pour la comparaison N-1.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $agents Agents de la campagne.
     * @return array campaignid (0 sans campagne précédente), label, values (agent => decimal).
     */
    public static function previous_retained(\stdClass $campaign, array $agents): array {
        global $DB;

        [$previousid, $map] = bilan::previous($campaign, $agents);
        if (!$previousid) {
            return ['campaignid' => 0, 'label' => '', 'values' => []];
        }
        $previous = bilan::values($previousid, array_values(array_unique($map)));
        $item = vocabulary::RESULT_BILAN . vocabulary::BILAN_RETAINED;
        $values = [];
        foreach ($map as $agentid => $oldid) {
            if (isset($previous[$oldid]) && array_key_exists($item, $previous[$oldid])) {
                $values[$agentid] = self::value($previous[$oldid], $item);
            }
        }
        return ['campaignid' => $previousid, 'label' => (string) $DB->get_field('ose_campaign', 'label', ['id' => $previousid]),
            'values' => $values];
    }

    /**
     * Statuts des agents inclus d'une campagne, pour le filtre des tableaux de bord.
     *
     * @param int $campaignid Campagne.
     * @return string[] Statut => statut, triés selon la langue.
     */
    public static function statuses(int $campaignid): array {
        global $DB;

        $statuses = $DB->get_fieldset_select(
            'ose_agent',
            'DISTINCT status',
            "campaignid = ? AND included = 1 AND status <> ''",
            [$campaignid]
        );
        \core_collator::asort($statuses);
        return array_combine($statuses, $statuses) ?: [];
    }

    /**
     * Avancement de la campagne, par département : déclarations publiées, déposées, vérifiées et
     * validées, et eqTD des lignes initiales et déclarées. Visible avant la validation : c'est le
     * suivi du circuit, pas encore son résultat.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $status Statut des agents, vide pour tous.
     * @return array rows (deptid, dept, agents, published, submitted, verified, validated, initial, declared),
     *      totals (mêmes clés).
     */
    public static function progress(\stdClass $campaign, string $status = ''): array {
        global $DB;

        $where = 'a.campaignid = :campaignid AND a.included = 1';
        $params = ['campaignid' => $campaign->id, 'unpublished' => declaration_manager::STATE_UNPUBLISHED,
            'validated' => declaration_manager::STATE_VALIDATED,
            'verified' => verification_vocabulary::AGENT_VALIDATED];
        if ($status !== '') {
            $where .= ' AND a.status = :status';
            $params['status'] = $status;
        }
        $sql = "SELECT COALESCE(a.deptid, 0) AS deptid, COUNT(a.id) AS agents,
                       SUM(CASE WHEN p.id IS NOT NULL THEN 1 ELSE 0 END) AS published,
                       SUM(CASE WHEN d.timesubmitted > 0 THEN 1 ELSE 0 END) AS submitted,
                       SUM(CASE WHEN v.state = :verified THEN 1 ELSE 0 END) AS verified,
                       SUM(CASE WHEN d.state = :validated THEN 1 ELSE 0 END) AS validated
                  FROM {ose_agent} a
             LEFT JOIN {ose_publication} p ON p.campaignid = a.campaignid AND p.agentid = a.id
             LEFT JOIN {ose_declaration} d ON d.campaignid = a.campaignid AND d.agentid = a.id AND d.state <> :unpublished
             LEFT JOIN {ose_verif_agent} v ON v.campaignid = a.campaignid AND v.agentid = a.id
                 WHERE $where
              GROUP BY COALESCE(a.deptid, 0)";
        $counts = $DB->get_records_sql($sql, $params);
        // eqTD de l'initiale et de la déclaration : l'indicateur de synthèse « total réalisé » que
        // le paramétrage désigne, pas la somme brute des lignes (prévisionnel, lignes « A confirmer » ou
        // non décomptées n'y entrent pas). Sans indicateur désigné, les colonnes restent vides.
        $sums = ['initial' => [], 'declared' => []];
        $item = \mod_ose\local\prefill\settings::of_record((int) $campaign->id)->text('indicateur_total_realise');
        if ($item !== '') {
            $kinds = ['initial' => campaign_calculator::KIND_INITIAL, 'declared' => campaign_calculator::KIND_DECLARED];
            foreach ($kinds as $key => $kind) {
                $sql = "SELECT COALESCE(a.deptid, 0) AS deptid, SUM(r.value) AS total
                          FROM {ose_result} r
                          JOIN {ose_agent} a ON a.id = r.agentid AND a.campaignid = r.campaignid
                         WHERE $where AND r.kind = :kind AND r.mode = :mode AND r.item = :item
                      GROUP BY COALESCE(a.deptid, 0)";
                $sums[$key] = $DB->get_records_sql_menu($sql, $params + ['kind' => $kind,
                    'mode' => campaign_calculator::MODE_REALISED, 'item' => $item]);
            }
        }
        $measured = $item !== '';

        $names = department_manager::menu((int) $campaign->id);
        $keys = ['agents', 'published', 'submitted', 'verified', 'validated'];
        $totals = array_fill_keys($keys, 0) + ['initial' => decimal::zero(), 'declared' => decimal::zero()];
        $rows = [];
        foreach ($counts as $deptid => $count) {
            $row = (object) ['deptid' => (int) $deptid, 'dept' => $names[(int) $deptid] ?? ''];
            foreach ($keys as $key) {
                $row->$key = (int) $count->$key;
                $totals[$key] += $row->$key;
            }
            foreach (['initial', 'declared'] as $key) {
                $value = $sums[$key][$deptid] ?? null;
                $row->$key = $value === null ? decimal::zero() : decimal::of((string) $value);
                $totals[$key] = $totals[$key]->add($row->$key);
                if (!$measured) {
                    $row->$key = null;
                }
            }
            $rows[] = $row;
        }
        if (!$measured) {
            $totals['initial'] = $totals['declared'] = null;
        }
        return ['rows' => self::sort_departments($rows), 'totals' => (object) $totals];
    }

    /**
     * Lignes par département triées par nom selon la langue, les agents sans département en dernier.
     *
     * @param \stdClass[] $rows Lignes : dept (nom, vide sans département).
     * @return \stdClass[]
     */
    public static function sort_departments(array $rows): array {
        $named = array_filter($rows, static function ($row): bool {
            return $row->dept !== '';
        });
        $none = array_filter($rows, static function ($row): bool {
            return $row->dept === '';
        });
        \core_collator::asort_objects_by_property($named, 'dept', \core_collator::SORT_NATURAL);
        return array_values(array_merge(array_values($named), array_values($none)));
    }

    /**
     * Agrège par département des lignes par agent : la vue de l'établissement montre un total par
     * département plutôt qu'une barre par enseignant.
     *
     * @param \stdClass[] $agents Lignes par agent (department()).
     * @param string $key Répartition agrégée : charges ou natures.
     * @return \stdClass[] Lignes : dept, retained, values (élément => decimal), triées par département.
     */
    public static function by_department(array $agents, string $key): array {
        $rows = [];
        foreach ($agents as $agent) {
            $id = (int) $agent->deptid;
            if (!isset($rows[$id])) {
                $rows[$id] = (object) ['dept' => $agent->dept, 'retained' => decimal::zero(), 'values' => []];
            }
            $rows[$id]->retained = $rows[$id]->retained->add($agent->retained);
            foreach ($agent->$key as $item => $value) {
                $rows[$id]->values[$item] = ($rows[$id]->values[$item] ?? decimal::zero())->add($value);
            }
        }
        return self::sort_departments($rows);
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
     * @param string $status Statut des agents, vide pour tous.
     * @return \stdClass[] Une ligne par département (« – » pour les agents sans département), avec
     *      previous : heures retenues N-1 des mêmes agents (nul sans campagne précédente).
     */
    public static function direction(\stdClass $campaign, string $status = ''): array {
        $settings = settings::of_record((int) $campaign->id);
        $agents = bilan::agents((int) $campaign->id, ['status' => $status]);
        $values = bilan::values((int) $campaign->id, array_keys($agents));
        $director = $settings->text('these_role_director');
        $previous = self::previous_retained($campaign, $agents);
        $rows = [];
        individual::preload($campaign, $agents, $settings);
        try {
            $rows = self::direction_rows($campaign, $settings, $agents, $values, $director);
        } finally {
            individual::release();
        }
        foreach ($rows as $row) {
            $row->average = $row->ec ? $row->ecretained->div(decimal::of((string) $row->ec)) : null;
            $row->previous = $previous['campaignid'] ? decimal::zero() : null;
        }
        foreach ($agents as $agent) {
            if (isset($previous['values'][(int) $agent->id])) {
                $row = $rows[(int) $agent->deptid];
                $row->previous = $row->previous->add($previous['values'][(int) $agent->id]);
            }
        }
        return self::sort_departments($rows);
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
     * @param string $status Statut des agents, vide pour tous.
     * @return array agents (name, dept, declared, nothal, halonly, expertises), years (année => nombre),
     *      positions (libellé => nombre).
     */
    public static function research(\stdClass $campaign, int $deptid, string $status = ''): array {
        $settings = settings::of_record((int) $campaign->id);
        $agents = bilan::agents((int) $campaign->id, ['deptid' => $deptid, 'status' => $status]);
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
