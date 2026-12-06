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
 * File de travail du validateur : lignes en vérification filtrées par agent, département,
 * rubrique, nature d'écart et état ; sélection pour une décision en lot.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\department_manager;
use mod_ose\local\verification\classifier;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$deptid = optional_param('deptid', 0, PARAM_INT);
$rubric = optional_param('rubric', '', PARAM_ALPHANUMEXT);
$nature = optional_param('nature', '', PARAM_ALPHA);
$status = optional_param('status', '', PARAM_ALPHA);
$alert = optional_param('alert', 0, PARAM_BOOL);
$pending = optional_param('pending', 0, PARAM_BOOL);
$sort = optional_param('tsort', 'priority', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$tools = verification_manager::tools((int) $campaign->id);

$depts = department_manager::menu((int) $campaign->id);
$rubrics = verification_view::rubric_menu($tools);
$natures = [];
foreach (classifier::NATURES as $value) {
    $natures[$value] = get_string('verifnature_' . $value, 'mod_ose');
}
$statuses = [];
foreach (vocabulary::STATUSES as $value) {
    $statuses[$value] = get_string('verifstatus_' . $value, 'mod_ose');
}
$deptid = isset($depts[$deptid]) ? $deptid : 0;
$rubric = isset($rubrics[$rubric]) ? $rubric : '';
$nature = isset($natures[$nature]) ? $nature : '';
$status = isset($statuses[$status]) ? $status : '';
$sort = array_key_exists($sort, verification_view::SORTS) ? $sort : 'priority';

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$filters = ['search' => $search, 'deptid' => $deptid, 'rubric' => $rubric, 'nature' => $nature, 'status' => $status,
    'alert' => (int) $alert, 'pending' => (int) $pending];
$listurl = new moodle_url('/mod/ose/verify_queue.php', $base + array_filter($filters));
$pageurl = new moodle_url($listurl, ['tsort' => $sort, 'tdir' => $dir, 'page' => $page]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifqueue', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

echo ose_page_header($cm, $context, get_string('verifqueue', 'mod_ose'));
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/ose/verification.php', $base),
    get_string('verifbacktohome', 'mod_ose')
), 'mb-2');
echo $OUTPUT->render(new list_filters(
    $listurl,
    ['deptid', 'rubric', 'nature', 'status', 'tsort', 'tdir'],
    $search,
    get_string('verifsearch', 'mod_ose'),
    [
        'deptid' => ['label' => get_string('department', 'mod_ose'), 'options' => [0 => get_string('all')] + $depts,
            'selected' => $deptid],
        'rubric' => ['label' => get_string('verifrubric', 'mod_ose'), 'options' => ['' => get_string('all')] + $rubrics,
            'selected' => $rubric],
        'nature' => ['label' => get_string('verifnature', 'mod_ose'), 'options' => ['' => get_string('all')] + $natures,
            'selected' => $nature],
        'status' => ['label' => get_string('verifstatus', 'mod_ose'), 'options' => ['' => get_string('all')] + $statuses,
            'selected' => $status],
    ]
));
if ($alert) {
    echo $OUTPUT->notification(get_string('verifalertfilter', 'mod_ose'), 'info', false);
}

[$total, $rows] = verification_view::queue((int) $campaign->id, $filters, $sort, $dir, $page, OSE_LIST_PERPAGE);
if (!$rows) {
    echo $OUTPUT->notification(get_string('verifqueueempty', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}

$writable = verification_manager::writable($campaign);
$returnurl = $pageurl->out_as_local_url(false);
$sorturl = new moodle_url($listurl, ['tdir' => $dir]);
$header = static function (string $column, string $label) use ($listurl, $sort, $dir): string {
    return ose_sort_header($listurl, $column, $label, $sort, $dir);
};
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-verif-queue';
$table->head = [
    get_string('select'),
    $header('agent', get_string('verifagent', 'mod_ose')),
    $header('ref', get_string('verifref', 'mod_ose')),
    $header('rubric', get_string('verifrubric', 'mod_ose')),
    $header('nature', get_string('verifnature', 'mod_ose')),
    get_string('verifinitial', 'mod_ose'),
    $header('declared', get_string('verifdeclared', 'mod_ose')),
    get_string('verifgap', 'mod_ose'),
    $header('status', get_string('verifstatus', 'mod_ose')),
    get_string('verifcircuit', 'mod_ose'),
    get_string('actions'),
];
foreach ($rows as $row) {
    $name = trim($row->lastname . ' ' . $row->firstname);
    $agenturl = new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $row->agentid, 'returnurl' => $returnurl]
        + ($deptid ? ['deptid' => $deptid] : []));
    $checkbox = $writable && !$row->replacedby && $row->agentstate !== vocabulary::AGENT_VALIDATED
        ? html_writer::checkbox('sel[]', $row->id . ':' . $row->version, false, html_writer::span(
            get_string('verifselectline', 'mod_ose', s($row->ref)),
            'sr-only'
        )) : '';
    $actions = [get_string('verifagentpage', 'mod_ose') => $agenturl];
    if ($checkbox !== '') {
        $actions[get_string('verifdecide', 'mod_ose')] = new moodle_url('/mod/ose/verify_decide.php', $base
            + ['verifid' => $row->id, 'returnurl' => $returnurl]);
    }
    $table->data[] = [
        $checkbox,
        html_writer::link($agenturl, s($name)) . ($row->alert ? ' ' . verification_view::badge(
            get_string('verifalert', 'mod_ose'),
            'badge-danger'
        ) : ''),
        s($row->ref),
        verification_view::rubric_label($tools, (string) $row->rubric),
        verification_view::nature_badge($row),
        verification_view::number($row->initialeqtd),
        verification_view::number($row->declaredeqtd),
        verification_view::gap($row),
        verification_view::status_badge((string) $row->status),
        verification_view::circuit_label($tools, (string) $row->circuit),
        ose_render_actions($actions),
    ];
}

echo html_writer::tag('p', get_string('verifqueuecount', 'mod_ose', $total));
if ($writable) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => (new moodle_url('/mod/ose/verify_bulk.php'))->out(false)]);
    // Les filtres accompagnent le formulaire : « toutes les lignes du filtre » les relit.
    echo html_writer::input_hidden_params(new moodle_url('', $base + ['sesskey' => sesskey(), 'returnurl' => $returnurl]
        + array_filter($filters)));
}
echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
if ($writable) {
    $menu = [];
    foreach (vocabulary::GROUP_ACTIONS as $action) {
        if ($action !== vocabulary::ACTION_CONFIRM) {
            $menu[$action] = get_string('verifaction_' . $action, 'mod_ose');
        }
    }
    echo html_writer::start_div('form-inline mb-3');
    echo html_writer::label(get_string('verifbulkaction', 'mod_ose'), 'id_bulkaction', false, ['class' => 'mr-1']);
    echo html_writer::select($menu, 'bulkaction', vocabulary::ACTION_VALIDATE, false, ['id' => 'id_bulkaction',
        'class' => 'custom-select mr-2']);
    echo html_writer::label(get_string('verifcircuit', 'mod_ose'), 'id_bulkcircuit', false, ['class' => 'mr-1']);
    echo html_writer::select(
        verification_view::circuit_menu($tools),
        'bulkcircuit',
        $tools->default,
        false,
        ['id' => 'id_bulkcircuit', 'class' => 'custom-select mr-2']
    );
    echo html_writer::empty_tag('input', ['type' => 'submit', 'name' => 'selection', 'class' => 'btn btn-primary mr-1',
        'value' => get_string('verifbulkdecide', 'mod_ose')]);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'name' => 'allfilter', 'class' => 'btn btn-secondary',
        'value' => get_string('verifbulkallfilter', 'mod_ose', $total)]);
    echo html_writer::end_div();
    echo html_writer::end_tag('form');
}
echo $OUTPUT->footer();
