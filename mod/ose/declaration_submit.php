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
 * Soumission de sa déclaration (récapitulatif des écarts avec l'initiale, attestation,
 * confirmation), et rappel d'une déclaration soumise tant que l'échéance n'est pas passée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\declaration_submit_form;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\local\declaration\line_presenter;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\declaration\line_store;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$access = declaration_view::access($context, $campaign, (int) $USER->id, 0);
$agent = $access->agent;
if (!$agent) {
    throw new moodle_exception('error:declarationnotopen', 'mod_ose');
}
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$declarationurl = new moodle_url('/mod/ose/declaration.php', $base);
$pageurl = new moodle_url('/mod/ose/declaration_submit.php', $base + ($action === 'recall' ? ['action' => 'recall'] : []));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$declaration = declaration_manager::get((int) $campaign->id, (int) $agent->id);

if ($action === 'recall') {
    $title = get_string('recalldeclaration', 'mod_ose');
    $PAGE->set_title(format_string($ose->name) . ' - ' . $title);
    if (!declaration_manager::can_recall($campaign, $declaration)) {
        redirect(
            $declarationurl,
            get_string('error:declarationnotrecallable', 'mod_ose'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
    if ($confirm && confirm_sesskey()) {
        declaration_manager::recall($campaign, $agent, (int) $USER->id);
        redirect($declarationurl, get_string('declarationrecalled', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->confirm(
        get_string('recalldeclarationconfirm', 'mod_ose', ose_format_date(declaration_manager::due($campaign, $declaration))),
        new single_button(new moodle_url($pageurl, ['confirm' => 1, 'sesskey' => sesskey()]), $title, 'post'),
        new single_button($declarationurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    die();
}

$title = get_string('submitdeclaration', 'mod_ose');
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
if (declaration_manager::state($declaration) === declaration_manager::STATE_SUBMITTED) {
    // Un second envoi du formulaire n'est pas une seconde soumission.
    redirect($declarationurl, get_string('declarationalreadysubmitted', 'mod_ose'), null, \core\output\notification::NOTIFY_INFO);
}
if (declaration_manager::mode($campaign, $declaration) !== declaration_manager::MODE_FULL) {
    redirect($declarationurl, get_string('error:declarationnotopen', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
}

$counts = line_store::counts((int) $campaign->id, (int) $agent->id);
$form = new declaration_submit_form($pageurl);
$form->set_data($base);
if ($form->is_cancelled()) {
    redirect($declarationurl);
}
if (($data = $form->get_data()) && !$counts[line_rules::STATUS_TOCONFIRM] && !$counts[line_rules::STATUS_INCOMPLETE]) {
    try {
        $declaration = declaration_manager::submit($campaign, $agent, (bool) $data->attestation, (int) $USER->id);
    } catch (moodle_exception $e) {
        if (
            declaration_manager::state(declaration_manager::get((int) $campaign->id, (int) $agent->id))
                === declaration_manager::STATE_SUBMITTED
        ) {
            redirect(
                $declarationurl,
                get_string('declarationalreadysubmitted', 'mod_ose'),
                null,
                \core\output\notification::NOTIFY_INFO
            );
        }
        throw $e;
    }
    redirect(
        $declarationurl,
        get_string('declarationsubmitted', 'mod_ose', userdate((int) $declaration->timesubmitted)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, $title);
$missions = \mod_ose\local\activity\proof::agent_missions_missing((int) $campaign->id, (int) $agent->id);
if ($missions) {
    // La soumission reste possible ; la validation de ces missions attendra leur justificatif.
    echo $OUTPUT->notification(get_string('submitmissionproofs', 'mod_ose', s(implode(', ', $missions))), 'warning', false);
}
if ($counts[line_rules::STATUS_TOCONFIRM] || $counts[line_rules::STATUS_INCOMPLETE]) {
    $links = [];
    foreach ([line_rules::STATUS_TOCONFIRM, line_rules::STATUS_INCOMPLETE] as $status) {
        if ($counts[$status]) {
            $links[] = html_writer::link(new moodle_url($declarationurl, ['tab' => declaration_view::TAB_TODO,
                'filter' => $status]), get_string('todo_' . $status, 'mod_ose', $counts[$status]));
        }
    }
    echo $OUTPUT->notification(get_string('submitblocked', 'mod_ose') . ' ' . implode(' · ', $links), 'error', false);
    echo html_writer::div(ose_render_actions([get_string('back') => $declarationurl], 'btn btn-secondary mr-1 mb-1'));
    echo $OUTPUT->footer();
    die();
}

// Récapitulatif des écarts avec la déclaration initiale.
echo $OUTPUT->heading(get_string('submitrecap', 'mod_ose'), 3);
$settings = $access->settings;
$rules = $access->rules;
$lines = $DB->get_records_select(
    'ose_line',
    'campaignid = :campaignid AND agentid = :agentid AND (changed = 1 OR origin = :agent)',
    ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'agent' => line_rules::ORIGIN_AGENT],
    'rubric, ref'
);
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('lineref', 'mod_ose'), get_string('rubric', 'mod_ose'), get_string('submitrecapchange', 'mod_ose'),
    get_string('eqtd', 'mod_ose')];
foreach ($lines as $line) {
    $rubric = $settings->rubric((string) $line->rubric);
    if (!$rubric) {
        continue;
    }
    $changes = [];
    if (line_rules::is_prefilled($line)) {
        $initial = $settings->fields((string) $line->rubric, (array) json_decode((string) $line->origdata, true));
        $current = $settings->fields((string) $line->rubric, (array) json_decode((string) $line->data, true));
        foreach ($rubric['fields'] as $field) {
            if ($initial[$field['id']] !== $current[$field['id']]) {
                $changes[] = get_string('linehistorychange', 'mod_ose', (object) ['field' => format_string($field['label']),
                    'old' => s($initial[$field['id']]), 'new' => s($current[$field['id']])]);
            }
        }
    } else {
        $changes[] = get_string('lineorigin_agent', 'mod_ose');
    }
    $table->data[] = [s($line->ref), format_string($rubric['label']), html_writer::alist($changes),
        line_presenter::eqtd($line->eqtd)];
}
echo $table->data ? html_writer::table($table) : html_writer::tag('p', get_string('submitrecapnone', 'mod_ose'));
// Les totaux, au regard de l'obligation de service : l'agent atteste en connaissance de cause.
echo $OUTPUT->heading(get_string('submittotals', 'mod_ose'), 3);
echo $OUTPUT->render_from_template('mod_ose/declaration_summary', declaration_view::summary($access, true));
$form->display();
echo $OUTPUT->footer();
