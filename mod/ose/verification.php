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
 * Page d'arrivée du validateur : ses actions en attente classées par priorité, chacune avec son
 * compteur et son bouton, puis les agents au-delà du seuil d'alerte (graphique et tableau).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$rerun = optional_param('rerun', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/verification.php', $base);
$title = get_string('verification', 'mod_ose');
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));

if ($rerun && confirm_sesskey()) {
    verification_manager::require_writable($campaign);
    verification_manager::queue((int) $campaign->id);
    redirect($pageurl, get_string('verifrerunqueued', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('verificationof', 'mod_ose', format_string($campaign->label)));

if (!verification_manager::writable($campaign)) {
    echo $OUTPUT->notification(get_string('verifnotopen', 'mod_ose', ose_state_label($campaign->state)), 'info');
}

// Actions en attente, par priorité.
$counters = verification_view::counters((int) $campaign->id);
$queueurl = new moodle_url('/mod/ose/verify_queue.php', $base);
$priorities = [
    'alert' => new moodle_url($queueurl, ['alert' => 1, 'pending' => 1]),
    'answers' => new moodle_url('/mod/ose/verify_requests.php', $base + ['state' => vocabulary::REQUEST_ANSWERED]),
    'claims' => new moodle_url('/mod/ose/claims.php', $base + ['state' => \mod_ose\local\output\claim_manager::STATE_OPEN]),
    'tocheck' => new moodle_url($queueurl, ['status' => vocabulary::STATUS_TOCHECK]),
    'incomplete' => new moodle_url($queueurl, ['status' => vocabulary::STATUS_INCOMPLETE]),
    'ready' => new moodle_url('/mod/ose/verify_ready.php', $base),
];
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-priorities';
$table->head = [get_string('verifpriority', 'mod_ose'), get_string('verifcount', 'mod_ose'), get_string('actions')];
foreach ($priorities as $key => $url) {
    $table->data[] = [
        get_string('verifpriority_' . $key, 'mod_ose'),
        html_writer::span((string) $counters[$key], 'badge ' . ($counters[$key] ? 'badge-warning' : 'badge-light')),
        $counters[$key] ? html_writer::link(
            $url,
            get_string('verifpriorityopen_' . $key, 'mod_ose'),
            ['class' => 'btn btn-sm btn-primary']
        ) : '–',
    ];
}
echo $OUTPUT->heading(get_string('verifmyactions', 'mod_ose'), 3);
echo html_writer::table($table);

// Tableaux d'ensemble, à un clic.
echo html_writer::div(ose_render_actions([
    get_string('verifqueue', 'mod_ose') => $queueurl,
    get_string('verifrequests', 'mod_ose') => new moodle_url('/mod/ose/verify_requests.php', $base),
    get_string('rulebatch', 'mod_ose') => new moodle_url('/mod/ose/arbitrate_rule.php', $base),
    get_string('arbitrations', 'mod_ose') => new moodle_url('/mod/ose/arbitrations.php', $base),
    get_string('verifhistory', 'mod_ose') => new moodle_url('/mod/ose/verify_history.php', $base),
]), 'mb-3');
if (verification_manager::writable($campaign)) {
    echo $OUTPUT->single_button(
        new moodle_url($pageurl, ['rerun' => 1, 'sesskey' => sesskey()]),
        get_string('verifrerun', 'mod_ose'),
        'post'
    );
}

// Agents au-delà du seuil d'alerte.
$alerts = verification_view::alert_agents((int) $campaign->id);
if ($alerts) {
    echo $OUTPUT->heading(get_string('verifalertagents', 'mod_ose'), 3);
    $points = [];
    foreach ($alerts as $agent) {
        $points[trim($agent->lastname . ' ' . $agent->firstname)] = [$agent->initialeqtd, $agent->declaredeqtd, null];
    }
    echo verification_view::chart($points, get_string('verifalertcaption', 'mod_ose'));
    echo html_writer::alist(array_map(static function ($agent) use ($base) {
        return html_writer::link(
            new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $agent->id]),
            s(trim($agent->lastname . ' ' . $agent->firstname))
        );
    }, $alerts));
}

// Agents prêts à valider : leur liste, triable et paginée, permet la validation en lot.
echo html_writer::tag('h3', get_string('verifreadyagents', 'mod_ose'), ['id' => 'ready']);
if ($counters['ready']) {
    echo html_writer::tag('p', get_string('verifreadycount', 'mod_ose', $counters['ready']));
    echo html_writer::div(ose_render_actions([
        get_string('verifpriorityopen_ready', 'mod_ose') => new moodle_url('/mod/ose/verify_ready.php', $base),
    ], 'btn btn-primary mr-1 mb-1'), 'mb-3');
} else {
    echo $OUTPUT->notification(get_string('verifreadynone', 'mod_ose'), 'info', false);
}

echo $OUTPUT->footer();
