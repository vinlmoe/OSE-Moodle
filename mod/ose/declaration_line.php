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
 * Détail d'une ligne de la déclaration : valeurs initiales et déclarées côte à côte, trace du
 * calcul de l'eqTD, historique ; l'agent peut la corriger ici, ou supprimer une ligne qu'il a ajoutée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\declaration_line_form;
use mod_ose\form\line_proof_form;
use mod_ose\local\activity\proof;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\local\declaration\line_editor;
use mod_ose\local\declaration\line_presenter;
use mod_ose\local\declaration\line_rules;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$lineid = required_param('lineid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$access = declaration_view::access($context, $campaign, (int) $USER->id, $agentid);
$agent = $access->agent;
$line = $agent ? $DB->get_record('ose_line', ['id' => $lineid, 'campaignid' => $campaign->id, 'agentid' => $agent->id]) : null;
if (!$line || in_array($line->rubric, $access->hidden, true)) {
    throw new moodle_exception('error:linenotyours', 'mod_ose');
}
$settings = $access->settings;
$rules = $access->rules;
$rubric = $settings->rubric((string) $line->rubric);
if (!$rubric) {
    throw new moodle_exception('error:rubricclosed', 'mod_ose');
}
$base = ['id' => $cm->id, 'campaignid' => $campaign->id] + ($access->own ? [] : ['agentid' => $agent->id]);
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/declaration.php', $base + ['tab' => $line->rubric]));
$pageurl = new moodle_url('/mod/ose/declaration_line.php', $base + ['lineid' => $line->id,
    'returnurl' => $returnurl->out_as_local_url(false)]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . s($line->ref));

$declaration = declaration_manager::get((int) $campaign->id, (int) $agent->id);
$mode = $access->own ? declaration_manager::mode($campaign, $declaration) : declaration_manager::MODE_READONLY;
$editor = new line_editor($campaign, $rules);

// Suppression d'une ligne ajoutée par l'agent : page de confirmation, puis envoi en POST.
if ($action === 'delete') {
    if (!$access->own || line_rules::is_prefilled($line)) {
        throw new moodle_exception('error:lineprefilleddelete', 'mod_ose');
    }
    if ($mode !== declaration_manager::MODE_FULL) {
        // Refus annoncé avant la confirmation, et non après l'envoi.
        redirect($returnurl, get_string('error:declarationnotopen', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
    }
    if ($confirm && confirm_sesskey()) {
        try {
            $editor->delete((int) $line->id, required_param('version', PARAM_INT), (int) $USER->id);
        } catch (moodle_exception $e) {
            redirect($returnurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect(
            $returnurl,
            get_string('linedeleted', 'mod_ose', s($line->ref)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo ose_page_header($cm, $context, get_string('linedeletetitle', 'mod_ose', s($line->ref)));
    $proofcount = count(proof::files((int) $context->id, (int) $line->id));
    echo $OUTPUT->confirm(
        get_string('linedeleteconfirm', 'mod_ose', s($line->ref))
            . ($proofcount ? ' ' . get_string('linedeleteproofs', 'mod_ose', $proofcount) : ''),
        new single_button(new moodle_url($pageurl, ['action' => 'delete', 'confirm' => 1, 'version' => $line->version,
            'sesskey' => sesskey()]), get_string('delete'), 'post'),
        new single_button($returnurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    die();
}

// Preuve de formation ou justificatif de mission versé par l'agent : enregistré à part des valeurs
// de la ligne, qui restent celles de la déclaration.
$proofform = null;
$prooffrozen = proof::frozen($campaign, $line);
if (proof::expected($settings, $line) && proof::can_manage($context, $agent, (int) $USER->id) && !$prooffrozen) {
    [$acceptfiles, $acceptnote] = proof::accepts($settings, $line);
    $ismission = proof::mission_mode($line) !== proof::MISSION_NONE;
    $proofform = new line_proof_form($pageurl, ['files' => $acceptfiles, 'note' => $acceptnote, 'mission' => $ismission]);
    $proofdefaults = ['id' => $cm->id, 'campaignid' => $campaign->id, 'agentid' => $access->own ? 0 : $agent->id,
        'lineid' => $line->id, 'returnurl' => $returnurl->out_as_local_url(false), 'proofnote' => (string) $line->proofnote,
        'stamp' => proof::stamp((int) $context->id, $line)];
    if ($acceptfiles) {
        $draftid = file_get_submitted_draft_itemid('proof_filemanager');
        file_prepare_draft_area($draftid, $context->id, 'mod_ose', proof::AREA, $line->id, proof::options());
        $proofdefaults['proof_filemanager'] = $draftid;
    }
    $proofform->set_data($proofdefaults);
    if (optional_param('proofsave', 0, PARAM_INT) && ($proofdata = $proofform->get_data())) {
        try {
            proof::save(
                $context,
                $campaign,
                $agent,
                (int) $line->id,
                $acceptfiles ? (int) $proofdata->proof_filemanager : null,
                $acceptnote ? (string) ($proofdata->proofnote ?? '') : null,
                (string) $proofdata->stamp,
                (int) $USER->id
            );
        } catch (moodle_exception $e) {
            redirect($pageurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect($pageurl, get_string('proofsaved', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$editable = $rules->editable_fields((string) $line->rubric, (string) $line->origin, $mode);
$current = $settings->fields((string) $line->rubric, (array) json_decode((string) $line->data, true));
$form = null;
if ($editable) {
    $form = new declaration_line_form($pageurl, ['rules' => $rules, 'line' => $line, 'editable' => $editable,
        'mode' => $mode]);
    $form->set_data(['id' => $cm->id, 'campaignid' => $campaign->id, 'lineid' => $line->id, 'version' => $line->version,
        'rubric' => $line->rubric, 'returnurl' => $returnurl->out_as_local_url(false)]
        + declaration_line_form::defaults($current));
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $result = $editor->save(
            (int) $line->id,
            (int) $data->version,
            declaration_line_form::values($data, $editable),
            (int) $USER->id
        );
        if ($result->saved) {
            redirect(
                $returnurl,
                get_string('linesaved', 'mod_ose', s($line->ref)),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }
        if ($result->stale) {
            redirect($pageurl, get_string('error:linestale', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
        }
        // Chaque erreur sous le champ fautif, comme celles du contrôle du formulaire.
        $form->set_errors($result->errors);
    }
}

echo ose_page_header($cm, $context, get_string('linetitle', 'mod_ose', (object) ['ref' => s($line->ref),
    'rubric' => format_string($rubric['label'])]));
echo html_writer::div(ose_render_actions([get_string('back') => $returnurl], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
$pendingchange = ['lineid' => $line->id, 'state' => \mod_ose\local\prefill\source_changes::STATE_PENDING];
if ($DB->record_exists('ose_line_change', $pendingchange)) {
    // La source a changé depuis la publication : la ligne garde les valeurs de l'agent tant qu'il n'a pas décidé.
    echo $OUTPUT->notification(get_string('linechange_online', 'mod_ose') . ' ' . html_writer::link(
        new moodle_url('/mod/ose/line_changes.php', $base),
        get_string('linechanges_open', 'mod_ose')
    ), 'warning', false);
}
$presenter = (new line_presenter($rules))->with_proofs((int) $context->id);
echo $OUTPUT->render_from_template('mod_ose/declaration_line_state', $presenter->state($line, $agent));
if (!$rules->counts_for_service((string) $line->rubric)) {
    echo $OUTPUT->notification(get_string('rubricnoose', 'mod_ose'), 'info', false);
}

// Valeurs initiales et déclarées côte à côte.
$initial = $settings->fields((string) $line->rubric, (array) json_decode((string) $line->origdata, true));
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-line-compare';
$table->head = [get_string('linefield', 'mod_ose'), get_string('lineinitial', 'mod_ose'), get_string('linedeclared', 'mod_ose')];
foreach ($rubric['fields'] as $field) {
    $old = line_rules::is_prefilled($line) ? (string) $initial[$field['id']] : '';
    $new = (string) $current[$field['id']];
    $row = new html_table_row([format_string($field['label']), s($old), s($new)]);
    if (line_rules::is_prefilled($line) && $old !== $new) {
        $row->attributes['class'] = 'table-info';
        $row->cells[2]->text .= ' ' . ose_render_status_badge(get_string('linechanged', 'mod_ose'), 'badge-info');
    }
    $table->data[] = $row;
}
$table->data[] = [html_writer::tag('strong', get_string('eqtd', 'mod_ose')), '', line_presenter::eqtd($line->eqtd)];
echo html_writer::div(html_writer::table($table), 'table-responsive');

// Trace du calcul.
echo $OUTPUT->heading(get_string('linetrace', 'mod_ose'), 3);
$trace = $settings->trace((string) $line->rubric, $current, $agent);
echo $trace ? $OUTPUT->render(new \mod_ose\output\calc_trace($trace))
    : html_writer::tag('p', get_string('linenotrace', 'mod_ose'), ['class' => 'text-muted']);

if ($form) {
    echo $OUTPUT->heading(get_string('lineedit', 'mod_ose'), 3);
    $form->display();
}

// Preuve de formation (versée par l'agent, ou réputée versée par une attestation déposée) ou
// justificatif de mission.
$withfiles = proof::lines_with_files((int) $context->id);
$proofhtml = proof::html($context, $settings, $line, $withfiles, proof::can_view($context, $agent, (int) $USER->id));
if ($proofhtml !== '') {
    $missionproof = proof::mission_mode($line) !== proof::MISSION_NONE;
    echo $OUTPUT->heading(get_string($missionproof ? 'proofheadingmission' : 'proofheading', 'mod_ose'), 3);
    if ($missionproof) {
        echo $OUTPUT->notification(get_string('proofmission_' . proof::mission_mode($line), 'mod_ose'), 'info', false);
    }
    echo html_writer::div($proofhtml, 'mb-2');
    if ($prooffrozen && proof::can_manage($context, $agent, (int) $USER->id)) {
        echo $OUTPUT->notification(get_string('prooffrozen', 'mod_ose'), 'info', false);
    }
    if ($proofform) {
        $proofform->display();
    }
}

// Historique de la ligne : chaque geste, son auteur, et avant/après pour chaque champ touché.
// Un changement venu de la source s'y lit comme une correction de l'agent : valeurs avant et après.
$history = $DB->get_records('ose_line_history', ['lineid' => $line->id], 'timecreated DESC, id DESC');
if ($history) {
    echo $OUTPUT->heading(get_string('linehistory', 'mod_ose'), 3);
    $authorids = array_unique(array_filter(array_map('intval', array_column($history, 'userid'))));
    $authors = $authorids ? $DB->get_records_list('user', 'id', $authorids, '', 'id, '
        . implode(', ', \core_user\fields::get_name_fields())) : [];
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('date'), get_string('linehistoryaction', 'mod_ose'), get_string('linehistoryby', 'mod_ose'),
        get_string('linehistorychanges', 'mod_ose'), get_string('eqtd', 'mod_ose')];
    foreach ($history as $entry) {
        $before = (array) json_decode((string) $entry->olddata, true);
        $after = (array) json_decode((string) $entry->newdata, true);
        $changes = [];
        if ($entry->action === 'proof') {
            // La preuve n'est pas une valeur de la ligne : description et fichiers, avant et après.
            $prooflabels = ['proofnote' => get_string('proofnote', 'mod_ose'), 'files' => get_string('prooffiles', 'mod_ose')];
            foreach ($prooflabels as $key => $label) {
                $old = implode(', ', (array) ($before[$key] ?? ''));
                $new = implode(', ', (array) ($after[$key] ?? ''));
                if ($old !== $new) {
                    $changes[] = get_string('linehistorychange', 'mod_ose', (object) ['field' => $label,
                        'old' => s($old === '' ? '–' : $old), 'new' => s($new === '' ? '–' : $new)]);
                }
            }
        }
        foreach ($entry->action === 'proof' ? [] : $rubric['fields'] as $field) {
            $old = (string) ($before[$field['id']] ?? '');
            $new = (string) ($after[$field['id']] ?? '');
            if ($old === $new) {
                continue;
            }
            $label = format_string($field['label']);
            if ($entry->action === 'add') {
                $changes[] = get_string('linehistoryvalue', 'mod_ose', (object) ['field' => $label, 'value' => s($new)]);
            } else if ($entry->action === 'delete') {
                $changes[] = get_string('linehistoryvalue', 'mod_ose', (object) ['field' => $label, 'value' => s($old)]);
            } else {
                $changes[] = get_string('linehistorychange', 'mod_ose', (object) ['field' => $label,
                    'old' => s($old === '' ? '–' : $old), 'new' => s($new === '' ? '–' : $new)]);
            }
        }
        // Un ajout de l'établissement (préremplissage ou complément) n'est pas un ajout de l'agent.
        $action = $entry->action === 'add' && line_rules::is_prefilled($line) ? 'add_' . (string) $line->origin : $entry->action;
        if (!get_string_manager()->string_exists('linehistory_' . $action, 'mod_ose')) {
            $action = $entry->action;
        }
        $author = $authors[$entry->userid] ?? null;
        $oldeqtd = $entry->oldeqtd === null ? '–' : line_presenter::eqtd($entry->oldeqtd);
        $neweqtd = $entry->neweqtd === null ? '–' : line_presenter::eqtd($entry->neweqtd);
        $table->data[] = [
            userdate((int) $entry->timecreated),
            get_string('linehistory_' . $action, 'mod_ose'),
            $author ? fullname($author) : get_string('linehistorysystem', 'mod_ose'),
            $changes ? html_writer::alist($changes) : '–',
            in_array($entry->action, ['update', 'source'], true) && $oldeqtd !== $neweqtd ? $oldeqtd . ' → ' . $neweqtd
                : ($entry->action === 'delete' ? $oldeqtd : $neweqtd),
        ];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}
echo $OUTPUT->footer();
