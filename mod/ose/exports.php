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
 * Exports des sorties : bilan de paiement, extrait CNECA et archive des tableaux, pour un
 * département ou l'établissement. Chaque export est horodaté, conservé, jamais écrasé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\department_manager;
use mod_ose\local\output\export_manager;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$create = optional_param('create', 0, PARAM_BOOL);
$kind = optional_param('kind', export_manager::KIND_BILAN, PARAM_ALPHA);
$deptid = optional_param('deptid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:export', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$depts = department_manager::menu((int) $campaign->id);
$deptid = isset($depts[$deptid]) ? $deptid : 0;

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/exports.php', $base);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('exports', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if ($create && confirm_sesskey()) {
    $export = export_manager::request($campaign, in_array($kind, export_manager::KINDS, true) ? $kind
        : export_manager::KIND_BILAN, $deptid, (int) $USER->id);
    $message = get_string('exportstate_' . $export->state . '_notice', 'mod_ose');
    $type = $export->state === export_manager::STATE_FAILED ? \core\output\notification::NOTIFY_ERROR
        : \core\output\notification::NOTIFY_SUCCESS;
    redirect($pageurl, $message, null, $type);
}

echo ose_page_header($cm, $context, get_string('exportsof', 'mod_ose', format_string($campaign->label)));

// Nouvel export : sorte et périmètre.
$kinds = [];
foreach (export_manager::KINDS as $value) {
    $kinds[$value] = get_string('exportkind_' . $value, 'mod_ose');
}
$form = html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out_omit_querystring(),
    'class' => 'form-inline mb-3']);
foreach ($base + ['create' => 1, 'sesskey' => sesskey()] as $name => $value) {
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
$form .= html_writer::label(get_string('exportkind', 'mod_ose'), 'ose-export-kind', false, ['class' => 'mr-2']);
$form .= html_writer::select($kinds, 'kind', $kind, false, ['id' => 'ose-export-kind', 'class' => 'custom-select mr-2']);
$form .= html_writer::label(get_string('department', 'mod_ose'), 'ose-export-dept', false, ['class' => 'mr-2']);
$form .= html_writer::select(
    [0 => get_string('exportwhole', 'mod_ose')] + $depts,
    'deptid',
    $deptid,
    false,
    ['id' => 'ose-export-dept', 'class' => 'custom-select mr-2']
);
$form .= html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
    'value' => get_string('exportcreate', 'mod_ose')]);
$form .= html_writer::end_tag('form');
echo $form;

$exports = export_manager::list((int) $campaign->id);
$classes = [export_manager::STATE_PENDING => 'badge-info', export_manager::STATE_RUNNING => 'badge-info',
    export_manager::STATE_DONE => 'badge-success', export_manager::STATE_FAILED => 'badge-danger'];
$states = [];
foreach (array_keys($classes) as $value) {
    $states[$value] = get_string('exportstate_' . $value, 'mod_ose');
}
// Paramètres préfixés « x » : « kind » et « deptid » sont déjà ceux du formulaire de création.
$list = new data_list($pageurl, [
    'date' => get_string('date'),
    'kind' => get_string('exportkind', 'mod_ose'),
    'dept' => get_string('department', 'mod_ose'),
    'author' => get_string('bilanauthor', 'mod_ose'),
    'agents' => get_string('exportagents', 'mod_ose'),
    'state' => get_string('status'),
    'file' => get_string('exportfile', 'mod_ose'),
], [
    'prefix' => 'x',
    'class' => 'ose-exports',
    'caption' => get_string('exports', 'mod_ose'),
    'empty' => get_string('exportsempty', 'mod_ose'),
    'selects' => [
        // Libellé distinct de celui du formulaire de création : deux champs « Export » se confondraient.
        'kind' => ['label' => get_string('exportkindfilter', 'mod_ose'), 'options' => ['' => get_string('all')] + $kinds],
        'dept' => ['label' => get_string('department', 'mod_ose'), 'options' => ['' => get_string('all'),
            0 => get_string('exportwhole', 'mod_ose')] + $depts],
        'state' => ['label' => get_string('status'), 'options' => ['' => get_string('all')] + $states],
    ],
]);
$users = [];
foreach ($exports as $export) {
    if (!isset($users[$export->userid])) {
        $user = core_user::get_user($export->userid);
        $users[$export->userid] = $user ? fullname($user) : '';
    }
    $export->author = $users[$export->userid];
    $export->deptname = $export->deptid ? (string) ($depts[$export->deptid] ?? '') : get_string('exportwhole', 'mod_ose');
    $list->add($export, [
        'date' => (int) $export->timecreated,
        'kind' => get_string('exportkind_' . $export->kind, 'mod_ose'),
        'dept' => $export->deptname,
        'author' => $export->author,
        'agents' => (int) $export->agents,
        'state' => get_string('exportstate_' . $export->state, 'mod_ose'),
        'file' => (string) $export->filename,
    ], implode(' ', [$export->author, $export->deptname, $export->filename]), [
        'kind' => (string) $export->kind,
        'dept' => (string) (int) $export->deptid,
        'state' => (string) $export->state,
    ]);
}
$list->cells(static function ($export) use ($context, $classes): array {
    $url = export_manager::url($context, $export);
    $state = ose_render_status_badge(get_string('exportstate_' . $export->state, 'mod_ose'), $classes[$export->state]);
    if ($export->state === export_manager::STATE_FAILED && $export->error) {
        $state .= html_writer::div(s($export->error), 'small text-danger');
    }
    return [
        'date' => userdate($export->timecreated, get_string('strftimedatetimeshort')),
        'kind' => get_string('exportkind_' . $export->kind, 'mod_ose'),
        'dept' => s($export->deptname),
        'author' => s($export->author),
        'agents' => (int) $export->agents,
        'state' => $state,
        'file' => $url ? html_writer::link($url, s($export->filename)) . ' ' . html_writer::span(
            display_size((int) $export->filesize),
            'text-muted small'
        ) : '–',
    ];
});
echo html_writer::div($list->out($OUTPUT), 'table-responsive');
echo $OUTPUT->footer();
