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
 * Décision du validateur sur une ligne : la ligne initiale et la ligne déclarée côte à côte,
 * l'écart, le commentaire de l'agent et les pièces du lot d'origine, puis le formulaire. Après
 * la décision, retour à la file au même endroit.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\verif_decision_form;
use mod_ose\local\verification\decision_manager;
use mod_ose\local\verification\request_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$verifid = required_param('verifid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
verification_manager::require_writable($campaign);

$row = $DB->get_record('ose_verif_line', ['id' => $verifid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$agent = $DB->get_record('ose_agent', ['id' => $row->agentid], '*', MUST_EXIST);
$tools = verification_manager::tools((int) $campaign->id);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$agenturl = new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $agent->id]);
$returnurl = ose_get_returnurl($agenturl);
$pageurl = new moodle_url('/mod/ose/verify_decide.php', $base + ['verifid' => $row->id,
    'returnurl' => $returnurl->out_as_local_url(false)]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifdecide', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

// Décisions possibles : une ligne non réalisée ou absente ne peut qu'être validée telle quelle
// (elle reste non comptée), mise en attente ou refusée.
$actions = [];
$allowed = verification_manager::uncountable($row)
    ? [vocabulary::ACTION_VALIDATE, vocabulary::ACTION_CONFIRM, vocabulary::ACTION_REFUSE] : vocabulary::ACTIONS;
foreach ($allowed as $action) {
    $actions[$action] = get_string('verifaction_' . $action, 'mod_ose');
}
$destinations = [];
foreach ($tools->settings->list('rubriques_destination') as $rubric) {
    if ($tools->settings->rubric($rubric)) {
        $destinations[$rubric] = verification_view::rubric_label($tools, $rubric);
    }
}
$recipients = [];
foreach (request_manager::recipients($campaign, $agent) as $recipient => $users) {
    foreach ($users as $userid => $name) {
        $recipients[$recipient . ':' . $userid] = get_string('verifrecipient_' . $recipient, 'mod_ose') . ' : ' . $name;
    }
}
$form = new verif_decision_form($pageurl, ['actions' => $actions, 'circuits' => verification_view::circuit_menu($tools),
    'destinations' => $destinations, 'recipients' => $recipients]);
$form->set_data(['verifid' => $row->id, 'version' => $row->version, 'returnurl' => $returnurl->out_as_local_url(false),
    'action' => vocabulary::ACTION_VALIDATE, 'circuit' => $row->circuit !== '' ? $row->circuit
        : ($row->autocircuit !== '' ? $row->autocircuit : $tools->default)]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $action = (string) $data->action;
    $payload = [];
    if (in_array($action, [vocabulary::ACTION_MOVE, vocabulary::ACTION_CORRECT], true)) {
        $payload = ['base' => trim((string) $data->base), 'type' => trim((string) $data->type)];
        if ($action === vocabulary::ACTION_MOVE && $data->destination !== '') {
            $payload['rubric'] = (string) $data->destination;
        }
    }
    if ($action === vocabulary::ACTION_CONFIRM) {
        [$recipient, $userid] = array_pad(explode(':', (string) $data->recipient, 2), 2, 0);
        $payload = ['recipient' => $recipient, 'userid' => (int) $userid, 'question' => trim((string) $data->question)];
    }
    $result = decision_manager::decide(
        $campaign,
        [(int) $row->id => (int) $data->version],
        $action,
        (string) $data->circuit,
        $payload,
        (string) $data->reason,
        (int) $USER->id
    );
    if ($result['refused']) {
        $competitor = reset($result['refused']);
        $user = $competitor['userid'] ? $DB->get_record('user', ['id' => $competitor['userid']]) : null;
        redirect($pageurl, get_string('verifconcurrent', 'mod_ose', [
            'user' => $user ? fullname($user) : get_string('verifautomatic', 'mod_ose'),
            'date' => userdate($competitor['time']),
        ]), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($returnurl, get_string('verifdecided', 'mod_ose', s($row->ref)), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('verifdecideline', 'mod_ose', s($row->ref)));
echo html_writer::div(html_writer::link($returnurl, get_string('back')), 'mb-2');

// La ligne : agent, nature, état en vigueur, règle d'office.
$facts = [
    get_string('verifagent', 'mod_ose') => html_writer::link($agenturl, s(trim($agent->lastname . ' ' . $agent->firstname))),
    get_string('verifnature', 'mod_ose') => verification_view::nature_badge($row),
    get_string('verifstatus', 'mod_ose') => verification_view::status_badge((string) $row->status) . ' '
        . verification_view::circuit_label($tools, (string) $row->circuit),
    get_string('verifautoproposal', 'mod_ose') => verification_view::status_badge((string) $row->autostatus) . ' '
        . verification_view::circuit_label($tools, (string) $row->autocircuit)
        . ($row->autorule !== '' ? ' (' . s($row->autorule) . ')' : ''),
    get_string('verifgap', 'mod_ose') => verification_view::gap($row),
];
[$initial, $declared] = verification_view::values($row);
$comment = verification_view::comment($tools, $declared);
if ($comment !== '') {
    $facts[get_string('verifcomment', 'mod_ose')] = s($comment);
}
$origin = verification_view::origin_links($context, $row);
if ($origin) {
    $facts[get_string('veriforigin', 'mod_ose')] = implode(', ', $origin);
}
$list = '';
foreach ($facts as $label => $value) {
    $list .= html_writer::tag('dt', $label, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
}
echo html_writer::tag('dl', $list, ['class' => 'row']);
echo html_writer::table(verification_view::comparison($tools, $row));
$correction = verification_view::correction($tools, $row);
if ($correction !== '') {
    echo html_writer::tag('p', $correction);
}

if (verification_manager::agent_record((int) $campaign->id, (int) $agent->id)->state === vocabulary::AGENT_VALIDATED) {
    echo $OUTPUT->notification(get_string('verifagentvalidatedreopen', 'mod_ose'), 'warning');
} else if ($row->replacedby) {
    echo $OUTPUT->notification(get_string('verifreplacedline', 'mod_ose'), 'info');
} else {
    $form->display();
}
echo $OUTPUT->footer();
