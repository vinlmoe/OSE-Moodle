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
 * Demandes de confirmation reçues : la liste de celles qui attendent ma réponse, puis le
 * formulaire de réponse (« Confirmé », « Refusé », « À modifier » + commentaire). La réponse
 * revient au validateur ; elle ne vaut pas décision.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\confirm_answer_form;
use mod_ose\local\verification\request_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$requestid = optional_param('requestid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$listurl = new moodle_url('/mod/ose/confirm_answer.php', $base);
$pageurl = new moodle_url($listurl, $requestid ? ['requestid' => $requestid] : []);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifmyrequests', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if (!$requestid) {
    echo ose_page_header($cm, $context, get_string('verifmyrequests', 'mod_ose'));
    $requests = request_manager::for_user((int) $campaign->id, (int) $USER->id);
    if (!$requests) {
        echo $OUTPUT->notification(get_string('verifmyrequestsnone', 'mod_ose'), 'info');
        echo $OUTPUT->footer();
        die();
    }
    $list = new data_list($listurl, [
        'agent' => get_string('verifagent', 'mod_ose'),
        'ref' => get_string('verifref', 'mod_ose'),
        'question' => get_string('verifquestion', 'mod_ose'),
        'asked' => get_string('verifasked', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], [
        'class' => 'ose-my-requests',
        'caption' => get_string('verifmyrequests', 'mod_ose'),
        'search' => get_string('verifsearch', 'mod_ose'),
    ]);
    foreach ($requests as $request) {
        $agent = $DB->get_record('ose_agent', ['id' => $request->agentid], 'id, lastname, firstname');
        $request->agentname = $agent ? trim($agent->lastname . ' ' . $agent->firstname) : '';
        $request->ref = (string) $DB->get_field('ose_verif_line', 'ref', ['id' => $request->verifid]);
        $list->add($request, [
            'agent' => $request->agentname,
            'ref' => $request->ref,
            'question' => (string) $request->question,
            'asked' => (int) $request->timecreated,
        ], implode(' ', [$request->agentname, $request->ref, $request->question]));
    }
    $listreturn = $list->returnurl();
    $list->cells(static function ($request) use ($listurl, $listreturn): array {
        return [
            'agent' => s($request->agentname),
            'ref' => s($request->ref),
            'question' => s($request->question),
            'asked' => userdate($request->timecreated),
            'actions' => html_writer::link(
                new moodle_url($listurl, ['requestid' => $request->id, 'returnurl' => $listreturn]),
                get_string('verifanswerit', 'mod_ose'),
                ['class' => 'btn btn-sm btn-primary']
            ),
        ];
    });
    echo $list->out($OUTPUT);
    echo $OUTPUT->footer();
    die();
}

$request = $DB->get_record('ose_confirm_request', ['id' => $requestid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
if ((int) $request->userid !== (int) $USER->id) {
    throw new required_capability_exception($context, 'mod/ose:view', 'nopermissions', '');
}
$row = $DB->get_record('ose_verif_line', ['id' => $request->verifid], '*', MUST_EXIST);
$agent = $DB->get_record('ose_agent', ['id' => $request->agentid], '*', MUST_EXIST);
$tools = verification_manager::tools((int) $campaign->id);

$returnurl = ose_get_returnurl($listurl);
$form = new confirm_answer_form(new moodle_url($pageurl, ['returnurl' => $returnurl->out_as_local_url(false)]));
$form->set_data(['requestid' => $request->id]);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($request->state === vocabulary::REQUEST_OPEN && ($data = $form->get_data())) {
    request_manager::answer($campaign, (int) $request->id, (string) $data->answer, (string) $data->comment, (int) $USER->id);
    redirect($returnurl, get_string('verifanswered', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('verifanswertitle', 'mod_ose', s($row->ref)));
$facts = [
    get_string('verifagent', 'mod_ose') => s(trim($agent->lastname . ' ' . $agent->firstname)),
    get_string('verifrubric', 'mod_ose') => verification_view::rubric_label($tools, (string) $row->rubric),
    get_string('verifquestion', 'mod_ose') => format_text($request->question, FORMAT_PLAIN),
];
$list = '';
foreach ($facts as $label => $value) {
    $list .= html_writer::tag('dt', $label, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
}
echo html_writer::tag('dl', $list, ['class' => 'row']);
echo html_writer::table(verification_view::comparison($tools, $row));
if ($request->state !== vocabulary::REQUEST_OPEN) {
    echo $OUTPUT->notification(get_string('verifalreadyanswered', 'mod_ose'), 'info');
} else {
    $form->display();
}
echo $OUTPUT->footer();
