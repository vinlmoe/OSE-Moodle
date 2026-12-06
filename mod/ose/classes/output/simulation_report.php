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

namespace mod_ose\output;

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Rapport de la simulation d'une version du paramétrage (gabarit mod_ose/simulation_report) :
 * chiffres d'ensemble, agents aux plus forts écarts, puis un écart par indicateur. Deux
 * indicateurs de nature différente ne sont jamais additionnés.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class simulation_report implements renderable, templatable {
    /** @var array Rapport (simulator::run()). */
    private $report;

    /** @var array Paramétrages qui nomment les indicateurs. */
    private $contents;

    /**
     * Constructeur.
     *
     * @param array $report Rapport de la simulation.
     * @param array[] $contents Paramétrages où chercher le libellé des indicateurs, le plus récent en dernier.
     */
    public function __construct(array $report, array $contents) {
        $this->report = $report;
        $this->contents = $contents;
    }

    /**
     * Libellé d'un résultat : indicateur de synthèse, de paiement, case CNECA ou plafond.
     *
     * @param string $item Identifiant du résultat.
     * @return string
     */
    private function label(string $item): string {
        if (strpos($item, campaign_calculator::CAP_PREFIX) === 0) {
            return get_string('recalccap', 'mod_ose', substr($item, strlen(campaign_calculator::CAP_PREFIX)));
        }
        $label = $item;
        foreach ($this->contents as $content) {
            foreach (['synthesis', 'payment', 'cneca'] as $section) {
                foreach ($content[$section] ?? [] as $indicator) {
                    if ($indicator['id'] === $item && $indicator['label'] !== '') {
                        $label = format_string($indicator['label']);
                    }
                }
            }
        }
        return $label;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        global $DB;

        $report = $this->report;
        $ids = array_column($report['top'], 'agentid');
        $ids = array_unique(array_merge($ids, array_column($report['indicators'], 'maxagentid')));
        $agents = $ids ? $DB->get_records_list('ose_agent', 'id', $ids, '', 'id, lastname, firstname') : [];
        $name = static function (int $agentid) use ($agents): string {
            return isset($agents[$agentid]) ? trim($agents[$agentid]->lastname . ' ' . $agents[$agentid]->firstname) : '–';
        };

        $summary = [];
        foreach (['agents', 'agentschanged', 'lineschanged', 'resultschanged'] as $key) {
            $summary[] = ['label' => get_string('configsim_' . $key, 'mod_ose'), 'value' => (string) (int) $report[$key]];
        }
        $summary[] = ['label' => get_string('configsim_linediff', 'mod_ose'), 'value' => decimal::format($report['linediff'], 4)];

        $top = [];
        foreach ($report['top'] as $row) {
            $max = '–';
            if ($row['maxitem'] !== '') {
                [$mode, $item] = explode('|', $row['maxitem'], 2);
                $max = get_string('configsim_maxvalue', 'mod_ose', (object) ['indicator' => $this->label($item),
                    'period' => get_string('summary' . $mode, 'mod_ose'), 'diff' => decimal::format($row['maxdiff'], 4)]);
            }
            $top[] = ['name' => $name((int) $row['agentid']), 'lines' => (int) $row['lines'],
                'linediff' => decimal::format($row['linediff'], 4), 'results' => (int) $row['results'], 'max' => $max];
        }

        $indicators = [];
        foreach ($report['indicators'] as $row) {
            $indicators[] = ['kind' => get_string('configsim_kind_' . $row['kind'], 'mod_ose'),
                'period' => get_string('summary' . $row['mode'], 'mod_ose'), 'indicator' => $this->label($row['item']),
                'count' => (int) $row['count'], 'diff' => decimal::format($row['diff'], 4),
                'max' => decimal::format($row['maxdiff'], 4), 'maxname' => $name((int) $row['maxagentid'])];
        }
        return (object) ['summary' => $summary, 'nothing' => !$report['agentschanged'], 'top' => $top, 'hastop' => (bool) $top,
            'indicators' => $indicators, 'hasindicators' => (bool) $indicators];
    }
}
