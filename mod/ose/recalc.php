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
 * Recalcul complet d'une campagne : lancement, avancement, rapport avant/après (lignes et agents
 * changés, écart total, plus forts écarts, indicateurs), puis confirmation ou abandon. Rien n'est
 * remplacé avant la confirmation quand la campagne est en « Déclaration » ou au-delà.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\recalc_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\prefill\settings;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/recalc.php', $base);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('recalc', 'mod_ose'));

$run = recalc_manager::latest((int) $campaign->id);
$closed = $campaign->state === campaign_manager::STATE_CLOTUREE;

// Lancer, confirmer, écarter : une page de confirmation, puis un envoi en POST.
$actions = [
    'start' => !$closed,
    'apply' => !$closed && $run && $run->status === recalc_manager::STATUS_READY,
    'discard' => $run && in_array($run->status, recalc_manager::OPEN, true),
];
if ($action !== '' && !empty($actions[$action])) {
    if ($confirm && confirm_sesskey()) {
        if ($action === 'start') {
            recalc_manager::start((int) $campaign->id, (int) $USER->id);
            $message = get_string('recalcstarted', 'mod_ose');
        } else if ($action === 'apply') {
            $message = get_string(recalc_manager::confirm($run, (int) $USER->id) ? 'recalcconfirmed' : 'recalcstale', 'mod_ose');
        } else {
            recalc_manager::discard($run);
            $message = get_string('recalcdiscarded', 'mod_ose');
        }
        redirect($pageurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, get_string('recalc', 'mod_ose'));
    $runreport = $run && $run->report ? json_decode($run->report, true) : [];
    if ($action === 'apply' && !empty($runreport['published'])) {
        // Des OSE individuels déjà mis à disposition ne correspondraient plus aux totaux validés.
        echo $OUTPUT->notification(get_string('recalcpublishedwarning', 'mod_ose', (int) $runreport['published']), 'warning');
    }
    echo $OUTPUT->confirm(
        get_string('recalc' . $action . 'confirm', 'mod_ose'),
        new single_button(
            new moodle_url($pageurl, ['action' => $action, 'confirm' => 1, 'sesskey' => sesskey()]),
            get_string('recalc' . $action, 'mod_ose'),
            'post'
        ),
        new single_button($pageurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, get_string('recalcof', 'mod_ose', format_string($campaign->label)));
$frozen = \mod_ose\local\prefill\settings::frozen_version((int) $campaign->id);
if ($frozen) {
    echo $OUTPUT->notification(get_string('configfrozennotice', 'mod_ose', $frozen), 'info', false);
}
echo html_writer::tag('p', get_string('recalc_desc', 'mod_ose'));
$buttons = [];
foreach (['start' => 'btn btn-secondary', 'apply' => 'btn btn-primary', 'discard' => 'btn btn-secondary'] as $name => $class) {
    if ($actions[$name]) {
        $buttons[] = html_writer::link(
            new moodle_url($pageurl, ['action' => $name]),
            get_string('recalc' . $name, 'mod_ose'),
            ['class' => $class . ' mr-1 mb-1']
        );
    }
}
echo html_writer::div(implode('', $buttons), 'mb-3');

if (!$run) {
    echo $OUTPUT->notification(get_string('recalcnone', 'mod_ose'), 'info', false);
    echo $OUTPUT->footer();
    die();
}

$badges = [recalc_manager::STATUS_QUEUED => 'badge-secondary', recalc_manager::STATUS_COMPUTING => 'badge-info',
    recalc_manager::STATUS_READY => 'badge-warning', recalc_manager::STATUS_APPLYING => 'badge-info',
    recalc_manager::STATUS_APPLIED => 'badge-success', recalc_manager::STATUS_DISCARDED => 'badge-secondary',
    recalc_manager::STATUS_FAILED => 'badge-danger'];
$facts = [
    get_string('recalcstatus', 'mod_ose') => ose_render_status_badge(
        get_string('recalcstatus_' . $run->status, 'mod_ose'),
        $badges[$run->status] ?? 'badge-secondary'
    ),
    get_string('recalcversion', 'mod_ose') => (int) $run->configversion,
    get_string('recalcprogress', 'mod_ose') => get_string(
        'recalcprogressvalue',
        'mod_ose',
        ['done' => (int) $run->done, 'total' => (int) $run->agents]
    ),
    get_string('recalcstarted_at', 'mod_ose') => userdate((int) $run->timecreated),
    get_string('recalcupdated_at', 'mod_ose') => userdate((int) $run->timemodified),
];
$list = '';
foreach ($facts as $label => $value) {
    $list .= html_writer::tag('dt', $label, ['class' => 'col-sm-4']) . html_writer::tag('dd', $value, ['class' => 'col-sm-8']);
}
echo html_writer::tag('dl', $list, ['class' => 'row']);
if ($run->status === recalc_manager::STATUS_READY) {
    echo $OUTPUT->notification(get_string('recalcwaiting', 'mod_ose'), 'warning', false);
}
if (!empty($run->message)) {
    echo $OUTPUT->notification(s($run->message), 'error', false);
}

$report = $run->report ? json_decode($run->report, true) : null;
if ($report) {
    echo $OUTPUT->heading(get_string('recalcreport', 'mod_ose'), 3);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable w-auto';
    foreach (['agents', 'agentschanged', 'lineschanged', 'resultschanged', 'published'] as $key) {
        $table->data[] = [get_string('recalcreport_' . $key, 'mod_ose'), (int) ($report[$key] ?? 0)];
    }
    $table->data[] = [get_string('recalcreport_totaldiff', 'mod_ose'), decimal::format($report['totaldiff'], 4)];
    echo html_writer::table($table);

    if ($report['top']) {
        echo $OUTPUT->heading(get_string('recalctop', 'mod_ose'), 4);
        $agents = $DB->get_records_list(
            'ose_agent',
            'id',
            array_column($report['top'], 'agentid'),
            '',
            'id, lastname, firstname'
        );
        $table = new html_table();
        $table->attributes['class'] = 'generaltable w-auto';
        $table->head = [get_string('agent', 'mod_ose'), get_string('recalclinediff', 'mod_ose')];
        foreach ($report['top'] as $row) {
            $agent = $agents[$row['agentid']] ?? null;
            $table->data[] = [$agent ? s(trim($agent->lastname . ' ' . $agent->firstname)) : '–',
                decimal::format($row['diff'], 4)];
        }
        echo html_writer::table($table);
    }

    if ($report['indicators']) {
        echo $OUTPUT->heading(get_string('recalcindicators', 'mod_ose'), 4);
        $labels = [];
        foreach ((new settings((int) $campaign->id))->content['synthesis'] ?? [] as $indicator) {
            $labels[$indicator['id']] = format_string($indicator['label']);
        }
        $table = new html_table();
        $table->attributes['class'] = 'generaltable w-auto';
        $table->head = [get_string('summaryindicator', 'mod_ose'), get_string('recalcperiod', 'mod_ose'),
            get_string('recalcindicatorcount', 'mod_ose'), get_string('recalcindicatordiff', 'mod_ose')];
        foreach ($report['indicators'] as $row) {
            $label = $labels[$row['item']] ?? s($row['item']);
            if (strpos($row['item'], campaign_calculator::CAP_PREFIX) === 0) {
                $label = get_string('recalccap', 'mod_ose', s(substr($row['item'], strlen(campaign_calculator::CAP_PREFIX))));
            }
            $table->data[] = [$label, get_string('summary' . $row['mode'], 'mod_ose'), (int) $row['count'],
                decimal::format($row['diff'], 4)];
        }
        echo html_writer::table($table);
    }
}
echo $OUTPUT->footer();
