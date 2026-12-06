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
 * Déclarations d'une campagne : liste filtrée (nom, département, état), triée et paginée, avec
 * pour chaque agent l'état de sa déclaration et de sa vérification. Le gestionnaire y traite les
 * déclarations non déposées (sur la base de l'initiale, ou réouverture) ; la direction (viewall)
 * la lit sans ces actions.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_list;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\local\department_manager;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$state = optional_param('state', '', PARAM_ALPHA);
$deptid = optional_param('deptid', 0, PARAM_INT);
$sort = optional_param('tsort', 'name', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';
$page = optional_param('page', 0, PARAM_INT);
$treat = optional_param('treat', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:managecampaign', 'mod/ose:verify', 'mod/ose:viewall'], $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
if (!array_key_exists($state, declaration_view::state_menu())) {
    $state = '';
}
$depts = department_manager::menu((int) $campaign->id);
$deptid = isset($depts[$deptid]) ? $deptid : 0;
$sort = array_key_exists($sort, declaration_list::SORTS) ? $sort : 'name';
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$filters = ['search' => $search, 'deptid' => $deptid, 'state' => $state];
$listurl = new moodle_url('/mod/ose/declarations.php', $base + array_filter($filters));
$pageurl = new moodle_url($listurl, ['tsort' => $sort, 'tdir' => $dir, 'page' => $page]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('declarations', 'mod_ose'));

// Déclaration non déposée traitée sur la base de l'initiale : confirmation, puis POST.
if ($treat) {
    require_capability('mod/ose:managecampaign', $context);
    $agent = $DB->get_record('ose_agent', ['id' => $treat, 'campaignid' => $campaign->id], '*', MUST_EXIST);
    $name = s(trim($agent->lastname . ' ' . $agent->firstname));
    if ($confirm && confirm_sesskey()) {
        declaration_manager::treat_as_initial($campaign, $agent, (int) $USER->id);
        redirect($pageurl, get_string('declarationtreated', 'mod_ose', $name), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, get_string('declarationtreat', 'mod_ose'));
    echo $OUTPUT->confirm(
        get_string('declarationtreatconfirm', 'mod_ose', $name),
        new single_button(
            new moodle_url($pageurl, ['treat' => $agent->id, 'confirm' => 1, 'sesskey' => sesskey()]),
            get_string('declarationtreat', 'mod_ose'),
            'post'
        ),
        new single_button($pageurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, get_string('declarationsof', 'mod_ose', format_string($campaign->label)));
echo $OUTPUT->render(new list_filters(
    $listurl,
    ['state', 'deptid', 'tsort', 'tdir'],
    $search,
    get_string('agentsearch', 'mod_ose'),
    [
        'deptid' => ['label' => get_string('department', 'mod_ose'), 'options' => [0 => get_string('all')] + $depts,
            'selected' => $deptid],
        'state' => ['label' => get_string('declarationstate', 'mod_ose'), 'options' => declaration_view::state_menu(),
            'selected' => $state],
    ]
));

[$total, $rows] = declaration_list::page((int) $campaign->id, $filters, $sort, $dir, $page, OSE_LIST_PERPAGE);
if (!$rows) {
    echo $OUTPUT->notification(get_string('declarationsnone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}

$manages = has_capability('mod/ose:managecampaign', $context);
$verifies = has_capability('mod/ose:verify', $context);
$verification = $campaign->state === campaign_manager::STATE_VERIFICATION;
$returnurl = $pageurl->out_as_local_url(false);
$header = static function (string $column, string $label) use ($listurl, $sort, $dir): string {
    return ose_sort_header($listurl, $column, $label, $sort, $dir);
};
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-declarations';
$table->head = [
    $header('name', get_string('agent', 'mod_ose')),
    $header('department', get_string('department', 'mod_ose')),
    $header('state', get_string('declarationstate', 'mod_ose')),
    get_string('gridfilter_toconfirm', 'mod_ose'),
    get_string('gridfilter_incomplete', 'mod_ose'),
    get_string('verification', 'mod_ose'),
    get_string('actions'),
];
foreach ($rows as $row) {
    $links = [];
    if ($row->declarationid) {
        $links[get_string('declarationview', 'mod_ose')] = new moodle_url('/mod/ose/declaration.php', $base
            + ['agentid' => $row->id]);
    }
    if ($verifies && $row->verifstate !== null) {
        $links[get_string('verifagentpage', 'mod_ose')] = new moodle_url('/mod/ose/verify_agent.php', $base
            + ['agentid' => $row->id, 'returnurl' => $returnurl]);
    }
    if ($manages && $row->declstate === declaration_manager::STATE_NOTSUBMITTED) {
        $links[get_string('declarationtreat', 'mod_ose')] = new moodle_url($pageurl, ['treat' => $row->id]);
        if ($verification && $row->userid) {
            $links[get_string('reopendeclaration', 'mod_ose')] = new moodle_url(
                '/mod/ose/campaign_reopen.php',
                $base + ['userid' => $row->userid, 'returnurl' => $returnurl]
            );
        }
    }
    $table->data[] = [
        s(trim($row->lastname . ' ' . $row->firstname)),
        s((string) $row->deptname),
        declaration_view::state_badge((string) $row->declstate),
        (string) $row->toconfirm,
        (string) $row->incomplete,
        $row->verifstate !== null ? ose_render_status_badge(
            get_string('verifagentstate_' . $row->verifstate, 'mod_ose'),
            $row->verifstate === \mod_ose\local\verification\vocabulary::AGENT_VALIDATED ? 'badge-success' : 'badge-warning'
        ) : '–',
        ose_render_actions($links),
    ];
}
echo html_writer::tag('p', get_string('declarationscount', 'mod_ose', $total));
echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
echo $OUTPUT->footer();
