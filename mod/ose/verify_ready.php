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
 * Agents prêts à valider (aucune ligne en attente) : liste filtrée par nom et département,
 * triable et paginée, avec cases à cocher pour valider la sélection, ou tous les agents prêts du
 * filtre ; la validation se confirme sur verify_validate.php.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\department_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$deptid = optional_param('deptid', 0, PARAM_INT);
$sort = optional_param('tsort', 'name', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);

$depts = department_manager::menu((int) $campaign->id);
$deptid = isset($depts[$deptid]) ? $deptid : 0;
$sort = array_key_exists($sort, verification_view::READY_SORTS) ? $sort : 'name';
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$filters = ['search' => $search, 'deptid' => $deptid];
$listurl = new moodle_url('/mod/ose/verify_ready.php', $base + array_filter($filters));
$pageurl = new moodle_url($listurl, ['tsort' => $sort, 'tdir' => $dir, 'page' => $page]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifreadyagents', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

echo ose_page_header($cm, $context, get_string('verifreadyagents', 'mod_ose'));
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/ose/verification.php', $base),
    get_string('verifbacktohome', 'mod_ose')
), 'mb-2');
echo $OUTPUT->render(new list_filters(
    $listurl,
    ['deptid', 'tsort', 'tdir'],
    $search,
    get_string('agentsearch', 'mod_ose'),
    ['deptid' => ['label' => get_string('department', 'mod_ose'), 'options' => [0 => get_string('all')] + $depts,
        'selected' => $deptid]]
));

[$total, $agents] = verification_view::ready_list((int) $campaign->id, $filters, $sort, $dir, $page, OSE_LIST_PERPAGE);
if (!$agents) {
    echo $OUTPUT->notification(get_string('verifreadynone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}

$writable = verification_manager::writable($campaign);
$returnurl = $pageurl->out_as_local_url(false);
$tokens = verification_manager::agent_tokens((int) $campaign->id, array_keys($agents));
$header = static function (string $column, string $label) use ($listurl, $sort, $dir): string {
    return ose_sort_header($listurl, $column, $label, $sort, $dir);
};
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-verif-ready';
$table->head = [
    get_string('select'),
    $header('name', get_string('verifagent', 'mod_ose')),
    $header('department', get_string('department', 'mod_ose')),
    get_string('verifinitial', 'mod_ose'),
    $header('declared', get_string('verifdeclared', 'mod_ose')),
    get_string('actions'),
];
foreach ($agents as $agent) {
    $name = trim($agent->lastname . ' ' . $agent->firstname);
    $agenturl = new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $agent->id, 'returnurl' => $returnurl]);
    $table->data[] = [
        $writable ? html_writer::checkbox('agents[]', $agent->id . ':' . $tokens[(int) $agent->id], false, html_writer::span(
            get_string('verifselectagent', 'mod_ose', s($name)),
            'sr-only'
        )) : '',
        html_writer::link($agenturl, s($name)),
        s((string) $agent->deptname),
        verification_view::number($agent->initialeqtd),
        verification_view::number($agent->declaredeqtd),
        ose_render_actions([get_string('verifagentpage', 'mod_ose') => $agenturl]),
    ];
}

echo html_writer::tag('p', get_string('verifreadycount', 'mod_ose', $total));
if ($writable) {
    echo html_writer::start_tag('form', ['method' => 'post',
        'action' => (new moodle_url('/mod/ose/verify_validate.php'))->out(false)]);
    echo html_writer::input_hidden_params(new moodle_url('', $base + ['sesskey' => sesskey(), 'returnurl' => $returnurl,
        'search' => $search, 'deptid' => $deptid]));
}
echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
if ($writable) {
    echo html_writer::start_div('mb-3');
    echo html_writer::empty_tag('input', ['type' => 'submit', 'name' => 'selection', 'class' => 'btn btn-primary mr-1 mb-1',
        'value' => get_string('verifvalidateselection', 'mod_ose')]);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'name' => 'all', 'class' => 'btn btn-secondary mr-1 mb-1',
        'value' => get_string('verifvalidateallready', 'mod_ose', $total)]);
    echo html_writer::end_div();
    echo html_writer::end_tag('form');
}
echo $OUTPUT->footer();
