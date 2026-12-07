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
 * Déclaration au format xlsx du formulaire historique : export, et import en trois temps
 * (dépôt, aperçu des écarts, confirmation). L'import passe par les mêmes règles que la grille.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\declaration_import_form;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\local\declaration\declaration_xlsx;
use mod_ose\local\declaration\line_editor;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$importid = optional_param('importid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$access = declaration_view::access($context, $campaign, (int) $USER->id, $agentid);
$agent = $access->agent;
if (!$agent || !declaration_manager::get((int) $campaign->id, (int) $agent->id)) {
    throw new moodle_exception('declarationnotpublished', 'mod_ose');
}
$xlsx = new declaration_xlsx($access->rules);

if ($action === '') {
    // Export, écrit au fil de l'envoi.
    if (!$access->own) {
        \mod_ose\event\declaration_viewed::create(['objectid' => declaration_manager::get(
            (int) $campaign->id,
            (int) $agent->id
        )->id, 'context' => $context, 'relateduserid' => $agent->userid ?: null,
            'other' => ['label' => $campaign->label, 'agentid' => (int) $agent->id]])->trigger();
    }
    $filename = clean_filename(get_string('declarationfilename', 'mod_ose', (object) ['campaign' => $campaign->label,
        'agent' => trim($agent->lastname . ' ' . $agent->firstname)]) . '.xlsx');
    declaration_xlsx::send($xlsx->build($agent, $access->hidden), $filename);
    die();
}

// Import : sa propre déclaration seulement, et tant qu'elle est ouverte.
if (!$access->own) {
    throw new required_capability_exception($context, 'mod/ose:declare', 'nopermissions', '');
}
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
// Retour à la page appelante, la déclaration par défaut ; transmis dans l'URL pour survivre aux POST.
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/declaration.php', $base));
$pageurl = new moodle_url('/mod/ose/declaration_xlsx.php', $base + ['action' => 'import',
    'returnurl' => $returnurl->out_as_local_url(false)]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('declarationimport', 'mod_ose'));
$mode = declaration_manager::mode($campaign, declaration_manager::get((int) $campaign->id, (int) $agent->id));
if ($mode === declaration_manager::MODE_READONLY) {
    redirect($returnurl, get_string('error:declarationnotopen', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
}

// Confirmation de l'aperçu : les écarts passent un à un par l'éditeur, avec la version lue à l'aperçu.
if ($importid) {
    $import = $DB->get_record('ose_import', ['id' => $importid, 'campaignid' => $campaign->id, 'userid' => $USER->id,
        'importtype' => 'declaration', 'status' => 'uploaded'], '*', MUST_EXIST);
    require_sesskey();
    if (optional_param('cancel', '', PARAM_RAW) !== '') {
        $DB->delete_records('ose_import', ['id' => $import->id]);
        redirect($returnurl);
    }
    // Sous verrou, l'état de l'import est relu, et tout s'écrit dans une transaction : un double
    // envoi de la confirmation n'ajoute pas deux fois les lignes nouvelles.
    [$ok, $report] = \mod_ose\local\atomic::locked('mod_ose_import', 'ose_import_' . $import->id, function () use (
        $import,
        $campaign,
        $access,
        $USER
    ): array {
        global $DB;

        if ($DB->get_field('ose_import', 'status', ['id' => $import->id]) !== 'uploaded') {
            throw new moodle_exception('error:importalreadydone', 'mod_ose');
        }
        $parsed = json_decode($import->content, true);
        $editor = new line_editor($campaign, $access->rules);
        $report = [];
        $ok = 0;
        foreach ($parsed['changes'] as $change) {
            $result = $editor->save((int) $change['lineid'], (int) $change['version'], $change['values'], (int) $USER->id);
            if ($result->saved) {
                $ok++;
            } else {
                $report[] = s($change['ref']) . ' : ' . implode(' ', $result->errors);
            }
        }
        foreach ($parsed['added'] as $added) {
            $result = $editor->add((int) $USER->id, $added['rubric'], $added['values'], false);
            if ($result->saved) {
                $ok++;
            } else {
                $report[] = get_string('xlsxrow', 'mod_ose', (object) $added['sheetrow']) . ' : ' . implode(' ', $result->errors);
            }
        }
        $DB->update_record('ose_import', (object) ['id' => $import->id, 'status' => 'applied',
            'report' => json_encode($report, JSON_UNESCAPED_UNICODE), 'timemodified' => time()]);
        return [$ok, $report];
    }, 'error:importalreadydone');
    if (!$report) {
        redirect($returnurl, get_string('xlsximported', 'mod_ose', $ok), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, get_string('declarationimport', 'mod_ose'));
    echo $OUTPUT->notification(get_string('xlsximportedpartly', 'mod_ose', (object) ['ok' => $ok, 'failed' => count($report)])
        . html_writer::alist($report), 'warning', false);
    echo html_writer::div(ose_render_actions([get_string('back') => $returnurl], 'btn btn-secondary mr-1 mb-1'));
    echo $OUTPUT->footer();
    die();
}

$form = new declaration_import_form($pageurl);
$form->set_data($base + ['action' => 'import']);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
$preview = null;
$filename = '';
if ($form->get_data()) {
    $filename = (string) $form->get_new_filename('importfile');
    $path = make_request_directory() . '/import.xlsx';
    $form->save_file('importfile', $path, true);
    $preview = $xlsx->parse($path, $filename, $agent, $access->hidden);
}

echo ose_page_header($cm, $context, get_string('declarationimport', 'mod_ose'));
if ($preview === null) {
    echo html_writer::tag('p', get_string('declarationimport_help', 'mod_ose'));
    $form->display();
    echo $OUTPUT->footer();
    die();
}

if ($preview['errors']) {
    echo $OUTPUT->notification(get_string('xlsxerrors', 'mod_ose') . html_writer::alist($preview['errors']), 'error', false);
}
if (!$preview['changes'] && !$preview['added']) {
    echo $OUTPUT->notification(get_string('xlsxnochange', 'mod_ose'), 'info');
    echo html_writer::div(ose_render_actions([get_string('back') => $returnurl], 'btn btn-secondary mr-1 mb-1'));
    echo $OUTPUT->footer();
    die();
}

// Aperçu des écarts, à confirmer.
$settings = $access->settings;
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('lineref', 'mod_ose'), get_string('rubric', 'mod_ose'), get_string('submitrecapchange', 'mod_ose')];
foreach ($preview['changes'] as $change) {
    $items = [];
    foreach ($change['diffs'] as $fieldid => [$old, $new]) {
        $items[] = get_string('linehistorychange', 'mod_ose', (object) ['field' => format_string(
            $settings->field($change['rubric'], $fieldid)['label']
        ), 'old' => s($old), 'new' => s($new)]);
    }
    $table->data[] = [s($change['ref']), format_string($settings->rubric($change['rubric'])['label']), html_writer::alist($items)];
}
foreach ($preview['added'] as $added) {
    $table->data[] = [get_string('xlsxrow', 'mod_ose', (object) $added['sheetrow']),
        format_string($settings->rubric($added['rubric'])['label']), get_string('xlsxnewline', 'mod_ose')];
}
echo $OUTPUT->heading(get_string('xlsxpreview', 'mod_ose', s($filename)), 3);
echo html_writer::table($table);
$importid = $DB->insert_record('ose_import', (object) ['oseid' => $ose->id, 'campaignid' => $campaign->id, 'userid' => $USER->id,
    'importtype' => 'declaration', 'filename' => $filename, 'content' => json_encode($preview, JSON_UNESCAPED_UNICODE),
    'status' => 'uploaded', 'timecreated' => time(), 'timemodified' => time()]);
$confirm = new moodle_url($pageurl, ['importid' => $importid, 'sesskey' => sesskey()]);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $confirm->out_omit_querystring()]);
foreach ($confirm->params() as $name => $value) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary mr-1', 'value' => get_string(
    'xlsxconfirm',
    'mod_ose'
)]);
echo html_writer::empty_tag('input', ['type' => 'submit', 'name' => 'cancel', 'class' => 'btn btn-secondary',
    'value' => get_string('cancel')]);
echo html_writer::end_tag('form');
echo $OUTPUT->footer();
