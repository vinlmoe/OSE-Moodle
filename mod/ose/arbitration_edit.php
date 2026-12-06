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

/**
 * Arbitrage manuel d'un agent (règles particulières P1 à P5) : repères du paramétrage affichés
 * (congé, surcharge…), modèles de l'année précédente proposés, jamais rejoués.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\arbitration_evidence_form;
use mod_ose\form\arbitration_form;
use mod_ose\local\verification\arbitration_aid;
use mod_ose\local\verification\arbitration_evidence;
use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = required_param('agentid', PARAM_INT);
$modelid = optional_param('modelid', 0, PARAM_INT);
$proposalid = optional_param('proposalid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
verification_manager::require_writable($campaign);
$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$tools = verification_manager::tools((int) $campaign->id);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
// Retour à la page appelante (dossier de l'agent par défaut), transmis aussi par l'envoi du formulaire.
$agenturl = ose_get_returnurl(new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $agent->id]));
$pageurl = new moodle_url('/mod/ose/arbitration_edit.php', $base + ['agentid' => $agent->id,
    'returnurl' => $agenturl->out_as_local_url(false)]);
$name = s(trim($agent->lastname . ' ' . $agent->firstname));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('arbitrationnew', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

$lines = [];
foreach (
    $DB->get_records(
        'ose_verif_line',
        ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'replacedby' => 0],
        'rubric, id'
    ) as $row
) {
    $lines[(int) $row->id] = s($row->ref) . ' — ' . verification_view::rubric_label($tools, (string) $row->rubric) . ' — '
        . get_string('verifeqtd', 'mod_ose') . ' ' . verification_view::number($row->declaredeqtd) . ' — '
        . get_string('verifstatus_' . ($row->status !== '' ? $row->status : $row->autostatus), 'mod_ose');
}
$form = new arbitration_form($pageurl, ['lines' => $lines, 'rubrics' => verification_view::rubric_menu($tools),
    'circuits' => verification_view::circuit_menu($tools)]);
$draftid = file_get_submitted_draft_itemid('evidence');
file_prepare_draft_area($draftid, $context->id, 'mod_ose', arbitration_evidence::AREA, null, arbitration_evidence_form::options());
// Jeton d'envoi, consommé à l'enregistrement (gardé en session pour cet agent).
$SESSION->mod_ose_arbtokens = $SESSION->mod_ose_arbtokens ?? [];
$token = optional_param('token', '', PARAM_ALPHANUM);
if ($token === '' || !isset($SESSION->mod_ose_arbtokens[$token])) {
    $token = random_string(20);
    $SESSION->mod_ose_arbtokens[$token] = (int) $agent->id;
}
$form->set_data(['circuit' => $tools->default, 'evidence' => $draftid, 'token' => $token]);

// Repère P1 à P5 choisi : il oriente le type et, pour un TC d'été, coche les lignes ; la valeur
// reste à saisir par le validateur.
$proposals = arbitration_aid::proposals((int) $campaign->id, (int) $agent->id);
if ($proposalid && isset($proposals[$proposalid])) {
    $proposal = $proposals[$proposalid];
    if ($proposal->arbitrationtype === '') {
        redirect($agenturl, get_string('aidexclusion_help', 'mod_ose'), null, \core\output\notification::NOTIFY_INFO);
    }
    $preset = ['type' => $proposal->arbitrationtype];
    foreach (arbitration_aid::proposal_lines((int) $campaign->id, (int) $agent->id, $proposal) as $verifid) {
        $preset['line_' . $verifid] = 1;
    }
    $form->set_data($preset);
}

// Modèle de l'année précédente : il préremplit le formulaire, rien de plus.
$models = arbitration_manager::models($campaign, $agent);
if ($modelid && isset($models[$modelid])) {
    $model = $models[$modelid];
    $values = (array) json_decode((string) $model->data, true);
    $field = $model->rubric !== '' ? $tools->classifier->base_field($model->rubric) : '';
    $form->set_data([
        'type' => $model->type,
        'rubric' => $model->rubric,
        'base' => $field !== '' && isset($values[$field]) ? $values[$field] : $model->eqtd,
        'typevalue' => (string) ($values['type'] ?? ''),
        'circuit' => isset($tools->circuits[$model->circuit]) ? $model->circuit : $tools->default,
        'reason' => $model->reason,
    ]);
}

if ($form->is_cancelled()) {
    redirect($agenturl);
}
if ($data = $form->get_data()) {
    $type = (string) $data->type;
    $params = ['lines' => arbitration_form::checked($data), 'circuit' => (string) $data->circuit];
    switch ($type) {
        case vocabulary::ARBITRATION_MANUAL:
        case vocabulary::ARBITRATION_REPLACE:
            $rubric = (string) $data->rubric;
            $start = [];
            foreach ($tools->settings->rubric($rubric)['fields'] ?? [] as $field) {
                if ($field['type'] === 'text' && $field['id'] !== $tools->calculator->rules->comment_field($rubric)) {
                    $start[$field['id']] = trim((string) $data->label);
                    break;
                }
            }
            $line = verification_manager::moved(
                $tools,
                ['rubric' => $rubric, 'data' => $start],
                $rubric,
                ['base' => (string) $data->base, 'type' => trim((string) $data->typevalue)]
            );
            $params += ['rubric' => $rubric, 'values' => $line ? $line['data'] : []];
            break;
        case vocabulary::ARBITRATION_LEAVE:
            $params += ['eqtd' => (string) $data->base];
            break;
        case vocabulary::ARBITRATION_SURCHARGE:
            $params += ['hours' => (string) $data->base];
            break;
        case vocabulary::ARBITRATION_CONVERT:
            $params += ['type' => trim((string) $data->typevalue)];
            break;
        case vocabulary::ARBITRATION_FORCE:
            $params += ['action' => (string) $data->forceaction];
            break;
    }
    if (($SESSION->mod_ose_arbtokens[(string) $data->token] ?? 0) !== (int) $agent->id) {
        redirect($agenturl, get_string('arbitrationalreadysent', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
    unset($SESSION->mod_ose_arbtokens[(string) $data->token]);
    // Les aides affichées sont figées avec l'arbitrage, et scellées avec lui ; l'arbitrage et ses
    // pièces s'enregistrent ensemble ou pas du tout.
    try {
        [$arbitration, $pieces] = arbitration_evidence::locked((int) $campaign->id, function () use (
            $campaign,
            $agent,
            $type,
            $params,
            $data,
            $tools,
            $context,
            $DB,
            $USER
        ): array {
            $transaction = $DB->start_delegated_transaction();
            try {
                $arbitration = arbitration_manager::record(
                    $campaign,
                    (int) $agent->id,
                    $type,
                    $params,
                    (string) $data->reason,
                    (int) $USER->id,
                    !empty($data->model),
                    arbitration_aid::snapshot($tools, $campaign, $agent)
                );
                $pieces = arbitration_evidence::attach(
                    $context,
                    $campaign,
                    $arbitration,
                    (int) $data->evidence,
                    (string) ($data->evidencenote ?? ''),
                    (int) $USER->id
                );
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
            return [$arbitration, $pieces];
        });
    } catch (moodle_exception $e) {
        redirect($pageurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    // Retour à la page de l'agent, où le validateur poursuit ; le dossier est à un clic du tableau.
    $message = get_string('arbitrationrecorded', 'mod_ose', s($arbitration->ref));
    if ($pieces) {
        $message .= ' ' . get_string('arbitrationevidenceadded', 'mod_ose', $pieces);
    }
    redirect(
        $agenturl,
        $message,
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('arbitrationfor', 'mod_ose', $name));
echo html_writer::div(html_writer::link($agenturl, get_string('back')), 'mb-2');

// Aides : situation, repères P1 à P5, repères du paramétrage, arbitrages précédents. Affichées,
// jamais appliquées.
echo $OUTPUT->render(new \mod_ose\output\arbitration_aids(
    arbitration_aid::snapshot($tools, $campaign, $agent),
    false,
    arbitration_aid::precedents((int) $campaign->id, (int) $agent->id),
    $pageurl,
    array_keys($proposals)
));

if ($models) {
    echo $OUTPUT->heading(get_string('arbitrationmodels', 'mod_ose'), 4);
    echo html_writer::alist(array_map(static function ($model) use ($pageurl) {
        return get_string('arbitrationtype_' . $model->type, 'mod_ose') . ' — ' . s($model->reason) . ' '
            . html_writer::link(new moodle_url($pageurl, ['modelid' => $model->id]), get_string(
                'arbitrationusemodel',
                'mod_ose'
            ));
    }, $models));
}
$form->display();
echo $OUTPUT->footer();
