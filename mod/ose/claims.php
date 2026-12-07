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

use mod_ose\local\output\claim_manager;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$manages = has_capability('mod/ose:manageappeals', $context);
if (!$manages) {
    require_capability('mod/ose:verify', $context);
}
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$statuses = [claim_manager::STATUS_WINDOW, claim_manager::STATUS_APPEAL, claim_manager::STATUS_REOPENED,
    claim_manager::STATUS_FINAL];

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$baseurl = new moodle_url('/mod/ose/claims.php', $base);
$dateformat = get_string('strftimedate', 'langconfig');

// Deux listes sur la page : les délais d'appel (paramètres préfixés « d ») et les appels
// déposés (sans préfixe, pour que les liens « state=open » des autres pages restent valables).
$statusmenu = [];
foreach ($statuses as $value) {
    $statusmenu[$value] = get_string('appealstatus_' . $value, 'mod_ose');
}
$deadlinelist = new data_list($baseurl, [
    'agent' => get_string('verifagent', 'mod_ose'),
    'published' => get_string('appealpublished', 'mod_ose'),
    'due' => get_string('appealdue', 'mod_ose'),
    'status' => get_string('status'),
    'claim' => get_string('claim', 'mod_ose'),
    'actions' => ['label' => get_string('actions'), 'sortable' => false],
], [
    'prefix' => 'd',
    'class' => 'ose-appeal-deadlines',
    'caption' => get_string('appealdeadlines', 'mod_ose'),
    'search' => get_string('bilansearch', 'mod_ose'),
    'empty' => get_string('appealsnone', 'mod_ose'),
    'selects' => ['status' => ['label' => get_string('status'), 'options' => ['' => get_string('all')] + $statusmenu]],
]);
$states = [];
foreach (claim_manager::STATES as $value) {
    $states[$value] = get_string('claimstate_' . $value, 'mod_ose');
}
$claimlist = new data_list($baseurl, [
    'agent' => get_string('verifagent', 'mod_ose'),
    'date' => get_string('date'),
    'filedby' => get_string('appealfiledby', 'mod_ose'),
    'state' => get_string('status'),
    'decidedby' => get_string('appealdecidedby', 'mod_ose'),
    'actions' => ['label' => get_string('actions'), 'sortable' => false],
], [
    'class' => 'ose-claims',
    'caption' => get_string('appealslist', 'mod_ose'),
    'search' => get_string('bilansearch', 'mod_ose'),
    'empty' => get_string('claimsempty', 'mod_ose'),
    'selects' => ['state' => ['label' => get_string('status'), 'options' => ['' => get_string('all')] + $states]],
]);
$status = $deadlinelist->filter('status');

$pageurl = new moodle_url($baseurl, array_filter(['state' => $claimlist->filter('state'), 'dstatus' => $status]));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('claims', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

echo ose_page_header($cm, $context, get_string('claims', 'mod_ose'));
echo html_writer::tag('p', get_string('appealshelp', 'mod_ose'));

$now = time();
$deadlines = claim_manager::deadlines((int) $campaign->id, $now);

// Compteurs : où en est chaque OSE mis à disposition.
$counts = array_fill_keys($statuses, 0);
foreach ($deadlines as $row) {
    $counts[$row->status]++;
}
$tiles = '';
foreach ($counts as $key => $count) {
    $tiles .= html_writer::link(
        new moodle_url($baseurl, ['dstatus' => $key]),
        html_writer::div((string) $count, 'h3 mb-0') . html_writer::div(get_string('appealstatus_' . $key, 'mod_ose'), 'small'),
        ['class' => 'card card-body text-center mr-2 mb-2 ose-appeal-tile' . ($status === $key ? ' border-primary' : ''),
            'style' => 'min-width: 10rem']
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

// Délais d'appel, agent par agent ; ordre par défaut : celui du calcul des délais.
echo $OUTPUT->heading(get_string('appealdeadlines', 'mod_ose'), 3, 'mt-3');
if ($status !== '') {
    echo html_writer::div(html_writer::link($baseurl, get_string('appealsshowall', 'mod_ose')), 'mb-2');
}
foreach ($deadlines as $row) {
    $agent = $row->agent;
    $deadlinelist->add($row, [
        'agent' => trim($agent->lastname . ' ' . $agent->firstname),
        'published' => (int) $row->published->timepublished,
        'due' => (int) $row->published->claimdue,
        'status' => get_string('appealstatus_' . $row->status, 'mod_ose'),
        'claim' => $row->claim ? get_string('claimstate_' . $row->claim->state, 'mod_ose') : '',
    ], trim($agent->lastname . ' ' . $agent->firstname), ['status' => $row->status]);
}
$deadlinereturn = $deadlinelist->returnurl();
$deadlinelist->cells(static function ($row) use ($base, $manages, $now, $dateformat, $deadlinereturn): array {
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
            + ['claimid' => $row->claim->id, 'returnurl' => $deadlinereturn]);
    }
    if ($manages && claim_manager::can_open($agent, $now)) {
        $actions[get_string('appealfileonbehalf', 'mod_ose')] = new moodle_url('/mod/ose/claim.php', $base
            + ['agentid' => $agent->id, 'returnurl' => $deadlinereturn]);
    }
    if ($manages && $row->status === claim_manager::STATUS_WINDOW) {
        $actions[get_string('appealextend', 'mod_ose')] = new moodle_url('/mod/ose/appeal_extend.php', $base
            + ['agentid' => $agent->id, 'returnurl' => $deadlinereturn]);
    }
    $actions[get_string('individual', 'mod_ose')] = new moodle_url('/mod/ose/individual.php', $base + ['agentid' => $agent->id]);
    return [
        'agent' => s(trim($agent->lastname . ' ' . $agent->firstname)),
        'published' => userdate((int) $row->published->timepublished, $dateformat),
        'due' => $duetext,
        'status' => ose_render_status_badge(
            get_string('appealstatus_' . $row->status, 'mod_ose'),
            claim_manager::STATUS_BADGES[$row->status]
        ),
        'claim' => $row->claim ? ose_render_status_badge(
            get_string('claimstate_' . $row->claim->state, 'mod_ose'),
            claim_manager::BADGES[$row->claim->state]
        ) : '–',
        'actions' => ose_render_actions($actions, 'btn btn-sm btn-secondary mr-1 mb-1'),
    ];
});
echo html_writer::div($deadlinelist->out($OUTPUT), 'table-responsive');

// Appels déposés ; ordre par défaut : celui de la requête (état, puis date décroissante).
echo $OUTPUT->heading(get_string('appealslist', 'mod_ose'), 3, 'mt-4');
$claims = claim_manager::list((int) $campaign->id);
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
foreach ($claims as $claim) {
    $claim->filer = !empty($claim->filedby) && isset($users[$claim->filedby]) ? fullname($users[$claim->filedby])
        : get_string('appealfiledbyagent', 'mod_ose');
    $claim->decider = $claim->decidedby && isset($users[$claim->decidedby]) ? fullname($users[$claim->decidedby]) : '';
    $claimlist->add($claim, [
        'agent' => trim($claim->lastname . ' ' . $claim->firstname),
        'date' => (int) $claim->timecreated,
        'filedby' => $claim->filer,
        'state' => get_string('claimstate_' . $claim->state, 'mod_ose'),
        'decidedby' => $claim->decider,
    ], implode(' ', [$claim->lastname, $claim->firstname, $claim->filer, $claim->decider]), ['state' => $claim->state]);
}
$claimreturn = $claimlist->returnurl();
$claimlist->cells(static function ($claim) use ($base, $manages, $dateformat, $claimreturn): array {
    return [
        'agent' => s(trim($claim->lastname . ' ' . $claim->firstname)),
        'date' => userdate($claim->timecreated, get_string('strftimedatetimeshort')),
        'filedby' => s($claim->filer),
        'state' => ose_render_status_badge(
            get_string('claimstate_' . $claim->state, 'mod_ose'),
            claim_manager::BADGES[$claim->state]
        ),
        'decidedby' => $claim->decider !== '' ? s($claim->decider) . ' · ' . userdate((int) $claim->timedecided, $dateformat) : '–',
        'actions' => ose_render_actions([get_string(
            $claim->state === claim_manager::STATE_OPEN && $manages ? 'appealdecide' : 'claimthread',
            'mod_ose'
        ) => new moodle_url('/mod/ose/claim.php', $base + ['claimid' => $claim->id, 'returnurl' => $claimreturn])]),
    ];
});
echo html_writer::div($claimlist->out($OUTPUT), 'table-responsive');
echo $OUTPUT->footer();
