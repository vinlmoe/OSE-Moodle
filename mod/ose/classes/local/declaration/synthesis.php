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

namespace mod_ose\local\declaration;

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\result_store;

/**
 * Synthèse d'une déclaration : indicateurs du paramétrage (obligation de service, plafond…),
 * puis heures et eqTD par rubrique et par contexte, pour l'année et pour le prévisionnel.
 *
 * Le regroupement est mécanique : les colonnes sont les valeurs de la liste du type d'heure,
 * les lignes les contextes rencontrés ; tout montant vient de l'eqTD déjà calculé de chaque
 * ligne. Les lignes « A confirmer » sont totalisées à part et n'entrent dans aucun total.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class synthesis {
    /**
     * Calcule la synthèse d'un agent.
     *
     * @param line_rules $rules Règles de la campagne.
     * @param \stdClass $agent Agent.
     * @param string[] $hidden Rubriques à ne pas montrer.
     * @return \stdClass indicators ([id, label, value (réalisé), forecast]), types (valeurs du type d'heure présentes),
     *      realised et forecast (rows : [rubric, rubriclabel, context, hours (type => h), toconfirm,
     *      eqtd] ; total), lines (nombre).
     */
    public static function compute(line_rules $rules, \stdClass $agent, array $hidden = []): \stdClass {
        global $DB;

        $settings = $rules->settings;
        $typefield = $settings->text('champ_type_heure');
        $contextfield = $settings->text('champ_contexte');
        $blocks = ['realised' => [], 'forecast' => []];
        $types = [];
        $count = 0;
        $lines = $DB->get_recordset(
            'ose_line',
            ['campaignid' => $agent->campaignid, 'agentid' => $agent->id],
            'rubric, ref',
            'id, rubric, data, eqtd, status'
        );
        foreach ($lines as $line) {
            $rubric = $settings->rubric((string) $line->rubric);
            if (!$rubric || in_array($line->rubric, $hidden, true)) {
                continue;
            }
            $count++;
            $data = (array) json_decode((string) $line->data, true);
            $type = $typefield !== '' && $settings->field($line->rubric, $typefield) ? (string) ($data[$typefield] ?? '') : '';
            $context = $contextfield !== '' && $settings->field($line->rubric, $contextfield)
                ? (string) ($data[$contextfield] ?? '') : '';
            $base = (string) $rubric['base'];
            $hours = $base !== '' && is_numeric(str_replace(',', '.', (string) ($data[$base] ?? '')))
                ? (float) str_replace(',', '.', (string) $data[$base]) : 0.0;
            $eqtd = $line->eqtd === null ? 0.0 : (float) $line->eqtd;
            $key = $line->rubric . '|' . $context;
            if ($rules->to_confirm($line->rubric, $data)) {
                self::add($blocks['realised'], $key, $line->rubric, $context, '', 0.0, $eqtd, 0.0);
            } else if ($rules->realised($line->rubric, $data)) {
                self::add($blocks['realised'], $key, $line->rubric, $context, $type, $hours, 0.0, $eqtd);
                $types[$type] = true;
            }
            if ($rules->forecast($line->rubric, $data)) {
                self::add($blocks['forecast'], $key, $line->rubric, $context, $type, $hours, 0.0, $eqtd);
                $types[$type] = true;
            }
        }
        $lines->close();

        // Colonnes : les types d'heure rencontrés, dans l'ordre de leur liste.
        $ordered = [];
        foreach ($settings->rubrics() as $rubric) {
            $field = $typefield !== '' ? $settings->field($rubric['id'], $typefield) : null;
            if ($field && $field['type'] === 'list') {
                $ordered = array_merge($ordered, $settings->list((string) $field['list']));
            }
        }
        $columns = array_values(array_filter(array_unique($ordered), static function (string $type) use ($types): bool {
            return isset($types[$type]);
        }));

        $result = (object) ['indicators' => [], 'types' => $columns, 'lines' => $count];
        foreach (['realised', 'forecast'] as $name) {
            $rows = array_values($blocks[$name]);
            $order = array_flip(array_keys($settings->rubrics()));
            usort($rows, static function (array $a, array $b) use ($order): int {
                return [$order[$a['rubric']] ?? 0, $a['context']] <=> [$order[$b['rubric']] ?? 0, $b['context']];
            });
            $total = ['hours' => [], 'toconfirm' => 0.0, 'eqtd' => 0.0];
            foreach ($rows as &$row) {
                $row['rubriclabel'] = format_string($settings->rubric($row['rubric'])['label']);
                foreach ($row['hours'] as $type => $value) {
                    $total['hours'][$type] = ($total['hours'][$type] ?? 0.0) + $value;
                }
                $total['toconfirm'] += $row['toconfirm'];
                // Les rubriques sans OSE ne comptent dans aucun total du service.
                if ($rules->counts_for_service($row['rubric'])) {
                    $total['eqtd'] += $row['eqtd'];
                }
            }
            unset($row);
            $result->$name = (object) ['rows' => $rows, 'total' => $total];
        }

        // Indicateurs : ceux du paramétrage, dans son ordre, sur le réalisé et sur le prévisionnel.
        $calculator = new campaign_calculator($settings);
        $records = result_store::lines(campaign_calculator::KIND_DECLARED, (int) $agent->campaignid, (int) $agent->id) ?? [];
        $computed = $calculator->agent($agent, $calculator->prepare($records, $agent));
        foreach ($settings->content['synthesis'] ?? [] as $indicator) {
            $values = [];
            foreach (campaign_calculator::MODES as $mode) {
                $trace = $computed[$mode]['indicators'][$indicator['id']] ?? null;
                $values[$mode] = $trace && !$trace->error ? ($trace->exact ?? $trace->value) : null;
            }
            $result->indicators[] = ['id' => $indicator['id'], 'label' => format_string($indicator['label']),
                'value' => $values[campaign_calculator::MODE_REALISED], 'forecast' => $values[campaign_calculator::MODE_FORECAST]];
        }
        return $result;
    }

    /**
     * Ajoute une ligne à un regroupement.
     *
     * @param array $block Regroupement.
     * @param string $key Clé rubrique|contexte.
     * @param string $rubric Rubrique.
     * @param string $context Contexte.
     * @param string $type Type d'heure.
     * @param float $hours Heures.
     * @param float $toconfirm eqTD à confirmer.
     * @param float $eqtd eqTD réalisé ou prévu.
     */
    private static function add(
        array &$block,
        string $key,
        string $rubric,
        string $context,
        string $type,
        float $hours,
        float $toconfirm,
        float $eqtd
    ): void {
        if (!isset($block[$key])) {
            $block[$key] = ['rubric' => $rubric, 'context' => $context, 'hours' => [], 'toconfirm' => 0.0, 'eqtd' => 0.0];
        }
        if ($type !== '') {
            $block[$key]['hours'][$type] = ($block[$key]['hours'][$type] ?? 0.0) + $hours;
        }
        $block[$key]['toconfirm'] += $toconfirm;
        $block[$key]['eqtd'] += $eqtd;
    }
}
