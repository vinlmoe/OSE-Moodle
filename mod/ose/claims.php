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
 * Appels de la campagne, pour le gestionnaire : délai de chaque agent depuis la mise à
 * disposition de son OSE individuel (fichier définitif), situation (en délai, appel en cours,
 * rouvert, définitif), appels à décider, dépôt pour le compte d'un agent, prolongation d'un délai
 * encore ouvert. Le validateur lit la page et répond dans les fils.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\department_manager;
use mod_ose\local\output\claim_manager;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$state = optional_param('state', '', PARAM_ALPHA);
$status = optional_param('status', '', PARAM_ALPHA);
$search = trim(optional_param('search', '', PARAM_TEXT));
$deptid = optional_param('deptid', 0, PARAM_INT);
$sort = optional_param('tsort', 'name', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';
$page = optional_param('page', 0, PARAM_INT);
$cpage = optional_param('cpage', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$manages = has_capability('mod/ose:manageappeals', $context);
if (!$manages) {
    require_capability('mod/ose:verify', $context);
}
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$state = in_array($state, claim_manager::STATES, true) ? $state : '';
$statuses = [claim_manager::STATUS_WINDOW, claim_manager::STATUS_APPEAL, claim_manager::STATUS_REOPENED,
    claim_manager::STATUS_FINAL];
$status = in_array($status, $statuses, true) ? $status : '';

$depts = department_manager::menu((int) $campaign->id);
$deptid = isset($depts[$deptid]) ? $deptid : 0;
$sort = in_array($sort, ['name', 'published', 'due'], true) ? $sort : 'name';

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$listurl = new moodle_url('/mod/ose/claims.php', $base + array_filter(['state' => $state, 'status' => $status,
    'search' => $search, 'deptid' => $deptid]));
$pageurl = new moodle_url($listurl, ['tsort' => $sort, 'tdir' => $dir, 'page' => $page, 'cpage' => $cpage]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('claims', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

echo ose_page_header($cm, $context, get_string('claims', 'mod_ose'));
echo html_writer::tag('p', get_string('appealshelp', 'mod_ose'));

$now = time();
$deadlines = claim_manager::deadlines((int) $campaign->id, $now);
$dateformat = get_string('strftimedate', 'langconfig');

// Compteurs : où en est chaque OSE mis à disposition.
$counts = array_fill_keys($statuses, 0);
foreach ($deadlines as $row) {
    $counts[$row->status]++;
}
$tiles = '';
foreach ($counts as $key => $count) {
    $tiles .= html_writer::link(
        new moodle_url('/mod/ose/claims.php', $base + ['status' => $key]),
        html_writer::div((string) $count, 'h3 mb-0') . html_writer::div(get_string('appealstatus_' . $key, 'mod_ose'), 'small'),
        ['class' => 'card card-body text-center mr-2 mb-2 ose-appeal-tile' . ($status === $key ? ' border-primary' : '')]
    );
}
echo html_writer::div($tiles, 'd-flex flex-wrap mb-2');
$pending = claim_manager::pending((int) $campaign->id, $now);
echo $OUTPUT->notification(
    $pending ? get_string('appealsnotclosable', 'mod_ose', (object) ['window' => $pending['window'] ?? 0,
        'appeal' => $pending['appeal'] ?? 0, 'reopened' => $pending['reopened'] ?? 0])
        : ($deadlines ? get_string('appealsallfinal', 'mod_ose') : get_string('appealsnone', 'mod_ose')),
    $pending ? 'info' : 'success',
    false
);

// Filtres communs aux deux tableaux : nom de l'agent, département, situation, état de l'appel.
$statusmenu = ['' => get_string('all')];
foreach ($statuses as $value) {
    $statusmenu[$value] = get_string('appealstatus_' . $value, 'mod_ose');
}
$states = [];
foreach (claim_manager::STATES as $value) {
    $states[$value] = get_string('claimstate_' . $value, 'mod_ose');
}
echo $OUTPUT->render(new list_filters(
    $listurl,
    ['state', 'status', 'deptid', 'tsort', 'tdir', 'cpage'],
    $search,
    get_string('bilansearch', 'mod_ose'),
    [
        'deptid' => ['label' => get_string('department', 'mod_ose'), 'options' => [0 => get_string('all')] + $depts,
            'selected' => $deptid],
        'status' => ['label' => get_string('appealsituation', 'mod_ose'), 'options' => $statusmenu, 'selected' => $status],
        'state' => ['label' => get_string('status'), 'options' => ['' => get_string('all')] + $states, 'selected' => $state],
    ]
));
$matches = static function (stdClass $agent) use ($search, $deptid): bool {
    if ($deptid && (int) $agent->deptid !== $deptid) {
        return false;
    }
    return $search === '' || core_text::strpos(
        core_text::strtolower($agent->lastname . ' ' . $agent->firstname),
        core_text::strtolower($search)
    ) !== false;
};

// Délais d'appel, agent par agent : filtrés, triés, paginés.
echo $OUTPUT->heading(get_string('appealdeadlines', 'mod_ose'), 3, 'mt-3');
$rows = array_values(array_filter($deadlines, static function (stdClass $row) use ($status, $matches): bool {
    return ($status === '' || $row->status === $status) && $matches($row->agent);
}));
usort($rows, static function (stdClass $a, stdClass $b) use ($sort, $dir): int {
    $key = static function (stdClass $row) use ($sort): array {
        $name = [core_text::strtolower($row->agent->lastname), core_text::strtolower($row->agent->firstname),
            (int) $row->agent->id];
        if ($sort === 'published') {
            return array_merge([(int) $row->published->timepublished], $name);
        }
        if ($sort === 'due') {
            return array_merge([(int) $row->published->claimdue], $name);
        }
        return $name;
    };
    return $dir === 'DESC' ? $key($b) <=> $key($a) : $key($a) <=> $key($b);
});
$totaldeadlines = count($rows);
$rows = array_slice($rows, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE);
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-appeal-deadlines';
$table->head = [ose_sort_header($listurl, 'name', get_string('verifagent', 'mod_ose'), $sort, $dir),
    ose_sort_header($listurl, 'published', get_string('appealpublished', 'mod_ose'), $sort, $dir),
    ose_sort_header($listurl, 'due', get_string('appealdue', 'mod_ose'), $sort, $dir),
    get_string('status'), get_string('claim', 'mod_ose'), get_string('actions')];
foreach ($rows as $row) {
    $agent = $row->agent;
    $due = (int) $row->published->claimdue;
    $duetext = $due ? userdate($due, $dateformat) : get_string('appealnodue', 'mod_ose');
    if ($row->status === claim_manager::STATUS_WINDOW && $due) {
        $duetext .= ' ' . html_writer::span(
            get_string('appealdaysleft', 'mod_ose', max(0, (int) ceil(($due - $now) / DAYSECS))),
            'small text-muted'
        );
    }
    $actions = [];
    if ($row->claim) {
        $actions[get_string('claimthread', 'mod_ose')] = new moodle_url('/mod/ose/claim.php', $base
            + ['claimid' => $row->claim->id]);
    }
    if ($manages && claim_manager::can_open($agent, $now)) {
        $actions[get_string('appealfileonbehalf', 'mod_ose')] = new moodle_url('/mod/ose/claim.php', $base
            + ['agentid' => $agent->id]);
    }
    if ($manages && $row->status === claim_manager::STATUS_WINDOW) {
        $actions[get_string('appealextend', 'mod_ose')] = new moodle_url('/mod/ose/appeal_extend.php', $base
            + ['agentid' => $agent->id]);
    }
    $actions[get_string('individual', 'mod_ose')] = new moodle_url('/mod/ose/individual.php', $base + ['agentid' => $agent->id]);
    $table->data[] = [
        s(trim($agent->lastname . ' ' . $agent->firstname)),
        userdate((int) $row->published->timepublished, $dateformat),
        $duetext,
        ose_render_status_badge(get_string('appealstatus_' . $row->status, 'mod_ose'), claim_manager::STATUS_BADGES[$row->status]),
        $row->claim ? ose_render_status_badge(
            get_string('claimstate_' . $row->claim->state, 'mod_ose'),
            claim_manager::BADGES[$row->claim->state]
        ) : '–',
        ose_render_actions($actions, 'btn btn-sm btn-secondary mr-1 mb-1'),
    ];
}
echo $table->data ? html_writer::div(html_writer::table($table), 'table-responsive')
    . $OUTPUT->paging_bar($totaldeadlines, $page, OSE_LIST_PERPAGE, $pageurl)
    : $OUTPUT->notification(get_string('appealsnone', 'mod_ose'), 'info', false);

// Appels déposés, avec les mêmes filtres ; pagination propre (cpage).
echo $OUTPUT->heading(get_string('appealslist', 'mod_ose'), 3, 'mt-4');
$claims = array_filter(claim_manager::list((int) $campaign->id, $state), static function (stdClass $claim) use ($matches): bool {
    return $matches($claim);
});
$totalclaims = count($claims);
$claims = array_slice($claims, $cpage * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE, true);
if (!$claims) {
    echo $OUTPUT->notification(get_string('claimsempty', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
$users = [];
foreach ($claims as $claim) {
    foreach (['filedby', 'decidedby'] as $field) {
        if (!empty($claim->$field)) {
            $users[(int) $claim->$field] = true;
        }
    }
}
$users = $users ? $DB->get_records_list('user', 'id', array_keys($users), '', 'id, '
    . implode(', ', \core_user\fields::get_name_fields())) : [];
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-claims';
$table->head = [get_string('verifagent', 'mod_ose'), get_string('date'), get_string('appealfiledby', 'mod_ose'),
    get_string('status'), get_string('appealdecidedby', 'mod_ose'), get_string('actions')];
foreach ($claims as $claim) {
    $filer = !empty($claim->filedby) && isset($users[$claim->filedby]) ? fullname($users[$claim->filedby])
        : get_string('appealfiledbyagent', 'mod_ose');
    $decider = $claim->decidedby && isset($users[$claim->decidedby]) ? fullname($users[$claim->decidedby]) . ' · '
        . userdate((int) $claim->timedecided, $dateformat) : '–';
    $table->data[] = [
        s(trim($claim->lastname . ' ' . $claim->firstname)),
        userdate($claim->timecreated, get_string('strftimedatetimeshort')),
        s($filer),
        ose_render_status_badge(get_string('claimstate_' . $claim->state, 'mod_ose'), claim_manager::BADGES[$claim->state]),
        s($decider),
        ose_render_actions([get_string(
            $claim->state === claim_manager::STATE_OPEN && $manages ? 'appealdecide' : 'claimthread',
            'mod_ose'
        ) => new moodle_url('/mod/ose/claim.php', $base + ['claimid' => $claim->id])]),
    ];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo $OUTPUT->paging_bar($totalclaims, $cpage, OSE_LIST_PERPAGE, $pageurl, 'cpage');
echo $OUTPUT->footer();
