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
 * Contenu de l'OSE individuel d'un agent, déjà mis en forme : la page et le PDF le lisent tous
 * deux, de sorte qu'ils disent la même chose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class individual_view {
    /**
     * Construit le contenu. Les rubriques masquées au lecteur (individual::hidden()) en sont
     * retirées : leurs lignes, et les sections formations, expertises et publications qu'elles
     * alimentent ; hidden dit quelles sections manquent, pour que la page, le PDF et l'extrait
     * le signalent au lieu d'afficher « aucun ».
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param string[] $hidden Rubriques masquées au lecteur.
     * @param bool $sensitive Le lecteur lit-il les arbitrages de congé et de surcharge ?
     * @return \stdClass
     */
    public static function build(\stdClass $campaign, \stdClass $agent, array $hidden = [], bool $sensitive = true): \stdClass {
        global $DB;

        $settings = settings::of_record((int) $campaign->id);
        $output = agent_output::compute(new campaign_calculator($settings), $agent);
        $f = static function (?decimal $value): string {
            return bilan::format($value, 2);
        };
        $view = new \stdClass();
        $view->output = $output;
        $view->campaign = $campaign;
        $view->agent = $agent;
        $view->name = trim($agent->firstname . ' ' . $agent->lastname);
        $view->department = $agent->deptid ? (string) $DB->get_field('ose_dept', 'name', ['id' => $agent->deptid]) : '';
        $view->status = (string) $agent->status;
        $view->januaryentry = !empty($agent->januaryentry);
        $view->published = individual::published((int) $campaign->id, (int) $agent->id);
        $view->hidden = [
            'trainings' => in_array($settings->text('rubrique_formations'), $hidden, true),
            'expertises' => in_array($settings->text('rubrique_expertises'), $hidden, true),
            'publications' => in_array($settings->text('rubrique_publications'), $hidden, true),
        ];
        $view->masked = (bool) $hidden;

        // Indicateurs en tête.
        $view->cards = [
            'retained' => [get_string('individualretained', 'mod_ose'), $f($output->base[vocabulary::BILAN_RETAINED] ?? null),
                get_string('individualretaineddetail', 'mod_ose', $f($output->base[vocabulary::BILAN_INFO] ?? null))],
            'obligation' => [get_string('individualobligation', 'mod_ose'), $f($output->pay(vocabulary::PAY_SERVICE)),
                get_string('individualceiling', 'mod_ose', $f($output->pay(vocabulary::PAY_CEILING)))],
            'balance' => [get_string('individualbalance', 'mod_ose'), $f($output->pay(vocabulary::PAY_BALANCE)), ''],
            'topay' => [get_string('individualtopay', 'mod_ose'), $f($output->pay(vocabulary::PAY_TOTAL)), ''],
        ];

        // Du réalisé au paiement.
        $view->bar = [];
        foreach (individual::bar($output) as $key => $value) {
            $view->bar[$key] = [get_string('individualbar_' . $key, 'mod_ose'), $value, $f($value)];
        }
        $view->calculation = [];
        foreach ($output->payment as $id => $trace) {
            $value = $trace->error ? null : decimal::of($trace->exact ?? $trace->value);
            $view->calculation[$id] = [$trace->label, $f($value)];
        }

        // Répartitions.
        $view->breakdowns = individual::breakdowns($output, $campaign);

        // Lignes retenues par activité, déclarations non comptées.
        $view->activities = [];
        foreach ($output->retained() as $line) {
            if (in_array((string) $line->rubric, $hidden, true)) {
                continue;
            }
            [$label, $badge] = $output->status_label($line);
            $view->activities[individual::nature($settings, $line)][] = [$line->ref, self::describe($settings, $line), $label,
                $badge, $f($line->eqtd), $line->paid];
        }
        ksort($view->activities);
        $view->notcounted = [];
        foreach ($output->not_counted() as $line) {
            if (in_array((string) $line->rubric, $hidden, true)) {
                continue;
            }
            $view->notcounted[] = [$line->ref, self::describe($settings, $line), $output->not_counted_reason($line),
                $line->reason, $f($line->lineeqtd ?? $line->declaredeqtd)];
        }

        // Arbitrages.
        $view->arbitrations = [];
        foreach (
            $DB->get_records(
                'ose_arbitration',
                ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'revoked' => 0],
                'timecreated'
            ) as $arbitration
        ) {
            $sensitivetypes = \mod_ose\local\verification\vocabulary::ARBITRATIONS_SENSITIVE;
            if (!$sensitive && in_array((string) $arbitration->type, $sensitivetypes, true)) {
                continue;
            }
            $view->arbitrations[] = [$arbitration->ref, get_string('arbitrationtype_' . $arbitration->type, 'mod_ose'),
                $f($arbitration->eqtd !== null ? decimal::of((string) $arbitration->eqtd) : null),
                (string) $arbitration->reason, userdate($arbitration->timecreated, get_string('strftimedate', 'langconfig'))];
        }
        foreach (
            $DB->get_records(
                'ose_cneca_fix',
                ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'revoked' => 0],
                'timecreated'
            ) as $fix
        ) {
            $view->arbitrations[] = [$fix->ref, get_string('cnecafixtype', 'mod_ose'), '', (string) $fix->reason,
                userdate($fix->timecreated, get_string('strftimedate', 'langconfig'))];
        }

        // Thèses et jurys, formations, expertises, publications.
        $view->theses = [];
        foreach (individual::theses($campaign, $agent, $settings) as $these) {
            $view->theses[] = [$these->campaign, $these->role, $these->student, $these->title, $f($these->eqtd)];
        }
        $none = ['head' => [], 'rows' => []];
        $view->trainings = $view->hidden['trainings'] ? $none
            : self::rows($settings, $agent, $settings->text('rubrique_formations'));
        $view->mandatory = $view->hidden['trainings'] ? [] : individual::mandatory($agent, $settings);
        $view->expertises = $view->hidden['expertises'] ? $none
            : self::rows($settings, $agent, $settings->text('rubrique_expertises'));
        $view->publications = $view->hidden['publications'] ? ['declared' => [], 'hal' => [], 'all' => []]
            : individual::publications($campaign, $agent, $settings);

        // Tableau CNECA.
        $view->cneca = cneca::applies($settings, $agent) ? cneca::table($output) : null;
        return $view;
    }

    /**
     * Description courte d'une ligne : ses premières valeurs de texte ou de liste, hors
     * réalisation et commentaire.
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $line Ligne.
     * @return string
     */
    public static function describe(settings $settings, \stdClass $line): string {
        $rubric = $settings->rubric($line->rubric);
        $skip = array_merge(
            $settings->words('champs_realisation'),
            $settings->words('champs_previsionnel'),
            [$settings->text('champ_commentaire')]
        );
        $parts = [];
        foreach ($rubric['fields'] ?? [] as $field) {
            $value = trim((string) ($line->data[$field['id']] ?? ''));
            if ($value === '' || in_array($field['id'], $skip, true) || !in_array($field['type'], ['text', 'list'], true)) {
                continue;
            }
            $parts[] = $value;
            if (count($parts) === 3) {
                break;
            }
        }
        $label = $rubric && $rubric['label'] !== '' ? (string) $rubric['label'] : $line->rubric;
        return $label . ($parts ? ' — ' . implode(' · ', $parts) : '');
    }

    /**
     * Lignes déclarées d'une rubrique hors OSE, en colonnes (libellés des champs).
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $agent Agent.
     * @param string $rubricid Rubrique.
     * @return array head (libellés), rows.
     */
    private static function rows(settings $settings, \stdClass $agent, string $rubricid): array {
        $rubric = $settings->rubric($rubricid);
        if (!$rubric) {
            return ['head' => [], 'rows' => []];
        }
        $head = [];
        foreach ($rubric['fields'] as $field) {
            $head[$field['id']] = $field['label'] !== '' ? (string) $field['label'] : (string) $field['id'];
        }
        $rows = [];
        foreach (individual::declared($agent, $rubricid) as $values) {
            $row = [];
            foreach (array_keys($head) as $id) {
                $row[] = (string) ($values[$id] ?? '');
            }
            $rows[] = $row;
        }
        return ['head' => array_values($head), 'rows' => $rows];
    }

    /**
     * Chiffres que la page et le PDF impriment : indicateurs, barre et calcul.
     *
     * @param \stdClass $view Contenu.
     * @return string[] Clé => valeur imprimée.
     */
    public static function figures(\stdClass $view): array {
        $figures = [];
        foreach ($view->cards as $key => [$label, $value]) {
            $figures['card:' . $key] = $value;
        }
        foreach ($view->bar as $key => [$label, $decimal, $value]) {
            $figures['bar:' . $key] = $value;
        }
        foreach ($view->calculation as $key => [$label, $value]) {
            $figures['calc:' . $key] = $value;
        }
        return $figures;
    }
}
