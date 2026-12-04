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
 * Agents de la campagne : liste filtrée et triée, accès à la fiche, aux imports et au
 * rapprochement avec l'extraction RH.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\department_manager;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$deptid = optional_param('deptid', 0, PARAM_INT);
$status = optional_param('status', '', PARAM_TEXT);
$included = optional_param('included', '', PARAM_ALPHANUM);
$sort = optional_param('tsort', 'lastname', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:managehr', 'mod/ose:managecampaign', 'mod/ose:verify'], $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$canedit = has_any_capability(['mod/ose:managehr', 'mod/ose:managecampaign'], $context);
$canimport = has_capability('mod/ose:managehr', $context);
$sensitive = has_any_capability(['mod/ose:managehr', 'mod/ose:verify'], $context);

$baseurl = new moodle_url('/mod/ose/agents.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$filters = ['search' => $search, 'deptid' => $deptid, 'status' => $status, 'included' => $included];
$listurl = new moodle_url($baseurl, array_filter($filters, static function ($value): bool {
    return $value !== '' && $value !== 0;
}));
$sorturl = new moodle_url($listurl);
$listurl->params(['tsort' => $sort, 'tdir' => $dir]);
$PAGE->set_url($listurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('agents', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, get_string('agentsof', 'mod_ose', format_string($campaign->label)));

$returnurl = $listurl->out_as_local_url(false);
$actions = [];
if ($canedit) {
    $actions[get_string('agentadd', 'mod_ose')] = new moodle_url('/mod/ose/agent_edit.php', ['id' => $cm->id,
        'campaignid' => $campaign->id, 'returnurl' => $returnurl]);
}
if ($canimport) {
    foreach (['teachers', 'sle'] as $type) {
        $actions[get_string('import:' . $type, 'mod_ose')] = new moodle_url('/mod/ose/agents_import.php', ['id' => $cm->id,
            'campaignid' => $campaign->id, 'type' => $type]);
    }
    $actions[get_string('reconciliation', 'mod_ose')] = new moodle_url('/mod/ose/agents_reconcile.php', ['id' => $cm->id,
        'campaignid' => $campaign->id]);
}
echo html_writer::div(ose_render_actions($actions, 'btn btn-secondary mr-1 mb-1', ''), 'mb-3');

// Un agent sans département bloquera la publication du préremplissage : autant le voir tôt.
$orphans = agent_manager::count($campaign->id, ['deptid' => agent_manager::NO_DEPARTMENT, 'included' => '1']);
if ($orphans) {
    $orphanurl = new moodle_url($baseurl, ['deptid' => agent_manager::NO_DEPARTMENT, 'included' => 1]);
    echo $OUTPUT->notification(get_string('agentsnodept', 'mod_ose', $orphans) . ' '
        . html_writer::link($orphanurl, get_string('agentsnodeptshow', 'mod_ose')), 'warning');
}

$depts = department_manager::menu($campaign->id);
$statuses = agent_manager::statuses($campaign->id);
$selects = [
    'deptid' => ['label' => get_string('department', 'mod_ose'), 'selected' => $deptid, 'options' => [
        0 => get_string('alldepartments', 'mod_ose'),
        agent_manager::NO_DEPARTMENT => get_string('nodepartment', 'mod_ose')] + $depts],
    'status' => ['label' => get_string('agentstatus', 'mod_ose'), 'selected' => $status,
        'options' => ['' => get_string('allstatuses', 'mod_ose')] + array_combine($statuses, $statuses)],
    'included' => ['label' => get_string('agentincluded', 'mod_ose'), 'selected' => $included, 'options' => [
        '' => get_string('includedall', 'mod_ose'), '1' => get_string('includedyes', 'mod_ose'),
        '0' => get_string('includedno', 'mod_ose')]],
];
$form = new list_filters($baseurl, ['deptid', 'status', 'included'], $search, get_string('agentsearch', 'mod_ose'), $selects);
echo $OUTPUT->render_from_template('mod_ose/list_filters', $form->export_for_template($OUTPUT));

$total = agent_manager::count($campaign->id, $filters);
$agents = agent_manager::get_list($campaign->id, $filters, $sort, $dir, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE);

if (!$agents) {
    echo $OUTPUT->notification(get_string('agentsnone', 'mod_ose'), 'info');
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        ose_sort_header($sorturl, 'lastname', get_string('agent', 'mod_ose'), $sort, $dir),
        ose_sort_header($sorturl, 'status', get_string('agentstatus', 'mod_ose'), $sort, $dir),
        ose_sort_header($sorturl, 'campus', get_string('campus', 'mod_ose'), $sort, $dir),
        get_string('department', 'mod_ose'),
        ose_sort_header($sorturl, 'quota', get_string('agentquota', 'mod_ose'), $sort, $dir),
    ];
    if ($sensitive) {
        $table->head[] = get_string('agentleave', 'mod_ose');
    }
    $table->head[] = ose_sort_header($sorturl, 'included', get_string('agentincluded', 'mod_ose'), $sort, $dir);
    $table->head[] = get_string('agentaccount', 'mod_ose');
    $table->head[] = get_string('actions');
    foreach ($agents as $agent) {
        $row = [
            s($agent->lastname . ' ' . $agent->firstname),
            s($agent->status),
            s($agent->campus),
            $agent->deptid && isset($depts[$agent->deptid]) ? $depts[$agent->deptid]
                : ose_render_status_badge(get_string('nodepartment', 'mod_ose'), 'badge-warning'),
            format_float($agent->quota, 2, true, true) . ' %',
        ];
        if ($sensitive) {
            $row[] = $agent->onleave ? get_string('agentleaveperiod', 'mod_ose', ['from' => ose_format_date($agent->leavestart),
                'to' => ose_format_date($agent->leaveend)]) : '–';
        }
        $row[] = $agent->included ? ose_render_status_badge(get_string('includedyes', 'mod_ose'), 'badge-success')
            : ose_render_status_badge(get_string('includedno', 'mod_ose'), 'badge-secondary') . ' ' . s($agent->exclusionreason);
        $row[] = $agent->userid ? ose_render_status_badge(get_string('agentlinked', 'mod_ose'), 'badge-success')
            : ose_render_status_badge(get_string('agentnotlinked', 'mod_ose'), 'badge-warning');
        $row[] = ose_render_actions($canedit ? [get_string('edit') => new moodle_url('/mod/ose/agent_edit.php', ['id' => $cm->id,
            'campaignid' => $campaign->id, 'agentid' => $agent->id, 'returnurl' => $returnurl])] : []);
        $table->data[] = $row;
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $listurl);
}

echo $OUTPUT->footer();
