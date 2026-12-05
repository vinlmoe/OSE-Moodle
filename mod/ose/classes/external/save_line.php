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

namespace mod_ose\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_ose\local\declaration\line_editor;
use mod_ose\local\declaration\line_presenter;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\declaration\line_store;

/**
 * mod_ose_save_line : enregistre une ligne de sa déclaration depuis la grille, cellule par
 * cellule. Mêmes règles que la page (line_editor) ; rend de quoi réafficher la ligne et les
 * compteurs sans recharger la page.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_line extends external_api {
    /**
     * Paramètres.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Module de cours'),
            'lineid' => new external_value(PARAM_INT, 'Ligne'),
            'version' => new external_value(PARAM_INT, 'Version de la ligne lue à l\'affichage'),
            'values' => new external_multiple_structure(new external_single_structure([
                'field' => new external_value(PARAM_ALPHANUMEXT, 'Champ'),
                'value' => new external_value(PARAM_RAW, 'Valeur saisie'),
            ])),
        ]);
    }

    /**
     * Enregistre la ligne.
     *
     * @param int $cmid Module de cours.
     * @param int $lineid Ligne.
     * @param int $version Version lue à l'affichage.
     * @param array $values [{field, value}].
     * @return array
     */
    public static function execute(int $cmid, int $lineid, int $version, array $values): array {
        global $DB, $USER, $CFG;

        require_once($CFG->dirroot . '/mod/ose/locallib.php');
        ['cmid' => $cmid, 'lineid' => $lineid, 'version' => $version, 'values' => $values] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'lineid' => $lineid, 'version' => $version, 'values' => $values]
        );
        $cm = get_coursemodule_from_id('ose', $cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/ose:view', $context);
        require_capability('mod/ose:declare', $context);

        $line = $DB->get_record('ose_line', ['id' => $lineid], 'id, campaignid');
        $campaign = $line ? $DB->get_record('ose_campaign', ['id' => $line->campaignid, 'oseid' => $cm->instance]) : null;
        if (!$campaign) {
            throw new \moodle_exception('error:linenotyours', 'mod_ose');
        }
        $editor = new line_editor($campaign);
        $proposed = [];
        foreach ($values as $value) {
            $proposed[$value['field']] = $value['value'];
        }
        $result = $editor->save($lineid, $version, $proposed, (int) $USER->id);
        [, $agent] = $editor->own_line($lineid, (int) $USER->id);

        $line = $result->line;
        $rules = $editor->rules;
        $presenter = new line_presenter($rules);
        $errors = [];
        foreach ($result->errors as $field => $message) {
            $errors[] = ['field' => (string) $field, 'message' => $message];
        }
        $current = [];
        $stored = $rules->settings->fields((string) $line->rubric, (array) json_decode((string) $line->data, true)) ?? [];
        foreach ($stored as $field => $value) {
            $current[] = ['field' => (string) $field, 'value' => (string) $value];
        }
        $counts = [];
        $totals = [line_rules::STATUS_TOCONFIRM => 0, line_rules::STATUS_INCOMPLETE => 0];
        foreach (line_store::counts_by_rubric((int) $campaign->id, (int) $agent->id) as $rubric => $bystatus) {
            if (!$rules->settings->rubric((string) $rubric)) {
                continue;
            }
            $counts[] = ['rubric' => (string) $rubric, 'toconfirm' => $bystatus[line_rules::STATUS_TOCONFIRM],
                'incomplete' => $bystatus[line_rules::STATUS_INCOMPLETE]];
            $totals[line_rules::STATUS_TOCONFIRM] += $bystatus[line_rules::STATUS_TOCONFIRM];
            $totals[line_rules::STATUS_INCOMPLETE] += $bystatus[line_rules::STATUS_INCOMPLETE];
        }
        $state = $presenter->state($line, $agent);
        return [
            'saved' => (bool) $result->saved,
            'stale' => (bool) $result->stale,
            'version' => (int) $line->version,
            'eqtd' => line_presenter::eqtd($line->eqtd),
            'status' => (string) $line->status,
            'errors' => $errors,
            'values' => $current,
            'state' => [
                'badges' => $state['badges'],
                'hasbadges' => $state['hasbadges'],
                'messages' => $state['messages'],
                'hasmessages' => $state['hasmessages'],
            ],
            'counts' => $counts,
            'toconfirm' => $totals[line_rules::STATUS_TOCONFIRM],
            'incomplete' => $totals[line_rules::STATUS_INCOMPLETE],
        ];
    }

    /**
     * Résultat.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'Ligne enregistrée'),
            'stale' => new external_value(PARAM_BOOL, 'Ligne modifiée ailleurs depuis l\'affichage : rien n\'est écrit'),
            'version' => new external_value(PARAM_INT, 'Version de la ligne'),
            'eqtd' => new external_value(PARAM_TEXT, 'eqTD affiché'),
            'status' => new external_value(PARAM_ALPHA, 'État de la ligne'),
            'errors' => new external_multiple_structure(new external_single_structure([
                'field' => new external_value(PARAM_RAW, 'Champ, ou _line pour la ligne'),
                'message' => new external_value(PARAM_RAW, 'Raison du refus'),
            ])),
            'values' => new external_multiple_structure(new external_single_structure([
                'field' => new external_value(PARAM_ALPHANUMEXT, 'Champ'),
                'value' => new external_value(PARAM_RAW, 'Valeur enregistrée'),
            ])),
            'state' => new external_single_structure([
                'badges' => new external_multiple_structure(new external_single_structure([
                    'label' => new external_value(PARAM_TEXT, 'Libellé'),
                    'class' => new external_value(PARAM_ALPHANUMEXT, 'Classe'),
                ])),
                'hasbadges' => new external_value(PARAM_BOOL, 'Des badges'),
                'messages' => new external_multiple_structure(new external_value(PARAM_RAW, 'Ce qui manque')),
                'hasmessages' => new external_value(PARAM_BOOL, 'Des manques'),
            ]),
            'counts' => new external_multiple_structure(new external_single_structure([
                'rubric' => new external_value(PARAM_ALPHANUMEXT, 'Rubrique'),
                'toconfirm' => new external_value(PARAM_INT, 'Lignes à confirmer'),
                'incomplete' => new external_value(PARAM_INT, 'Lignes incomplètes'),
            ])),
            'toconfirm' => new external_value(PARAM_INT, 'Lignes à confirmer, en tout'),
            'incomplete' => new external_value(PARAM_INT, 'Lignes incomplètes, en tout'),
        ]);
    }
}
