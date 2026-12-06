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
use mod_ose\local\agent_manager;
use mod_ose\local\verification\request_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;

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
// Le retour mène à la page appelante (page d'arrivée, déclaration) ; la liste des demandes à défaut.
$returnurl = ose_get_returnurl($listurl);
$back = ['returnurl' => $returnurl->out_as_local_url(false)];
$pageurl = new moodle_url($listurl, ($requestid ? ['requestid' => $requestid] : []) + $back);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifmyrequests', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if (!$requestid) {
    echo ose_page_header($cm, $context, get_string('verifmyrequests', 'mod_ose'));
    $open = request_manager::for_user((int) $campaign->id, (int) $USER->id);
    // Les réponses déjà données restent consultables : le destinataire retrouve ce qu'il a répondu.
    $answered = request_manager::for_user(
        (int) $campaign->id,
        (int) $USER->id,
        [vocabulary::REQUEST_ANSWERED, vocabulary::REQUEST_CLOSED]
    );
    $all = $open + $answered;
    $agents = $all ? $DB->get_records_list(
        'ose_agent',
        'id',
        array_unique(array_column($all, 'agentid')),
        '',
        'id, lastname, firstname'
    ) : [];
    $refs = $all ? $DB->get_records_list('ose_verif_line', 'id', array_unique(array_column($all, 'verifid')), '', 'id, ref') : [];
    $name = static function (stdClass $request) use ($agents): string {
        $agent = $agents[$request->agentid] ?? null;

        return $agent ? s(trim($agent->lastname . ' ' . $agent->firstname)) : '';
    };
    $ref = static function (stdClass $request) use ($refs): string {
        return s(isset($refs[$request->verifid]) ? $refs[$request->verifid]->ref : '');
    };
    $selfback = ['returnurl' => $listurl->out_as_local_url(false)];
    if (!$open) {
        echo $OUTPUT->notification(get_string('verifmyrequestsnone', 'mod_ose'), 'info');
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable ose-my-requests';
        $table->head = [get_string('verifagent', 'mod_ose'), get_string('verifref', 'mod_ose'),
            get_string('verifquestion', 'mod_ose'), get_string('verifasked', 'mod_ose'), get_string('actions')];
        foreach ($open as $request) {
            $table->data[] = [
                $name($request),
                $ref($request),
                s($request->question),
                userdate($request->timecreated),
                html_writer::link(
                    new moodle_url($listurl, ['requestid' => $request->id] + $selfback),
                    get_string('verifanswerit', 'mod_ose'),
                    ['class' => 'btn btn-sm btn-primary']
                ),
            ];
        }
        echo html_writer::table($table);
    }
    if ($answered) {
        echo $OUTPUT->heading(get_string('verifmyanswers', 'mod_ose'), 3);
        $table = new html_table();
        $table->attributes['class'] = 'generaltable ose-my-answers';
        $table->head = [get_string('verifagent', 'mod_ose'), get_string('verifref', 'mod_ose'),
            get_string('verifquestion', 'mod_ose'), get_string('verifanswer', 'mod_ose'),
            get_string('verifanswercomment', 'mod_ose'),
            get_string('verifansweredon', 'mod_ose'), get_string('actions')];
        foreach (array_reverse($answered, true) as $request) {
            $table->data[] = [
                $name($request),
                $ref($request),
                s($request->question),
                in_array($request->answer, vocabulary::ANSWERS, true)
                    ? get_string('verifanswer_' . $request->answer, 'mod_ose') : '–',
                s((string) $request->comment),
                $request->timeanswered ? userdate($request->timeanswered) : '–',
                html_writer::link(
                    new moodle_url($listurl, ['requestid' => $request->id] + $selfback),
                    get_string('view'),
                    ['class' => 'btn btn-sm btn-secondary mr-1 mb-1']
                ),
            ];
        }
        echo html_writer::table($table);
    }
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

$form = new confirm_answer_form($pageurl);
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
// Le lien vers la ligne n'est donné qu'à qui peut la lire : l'agent lui-même, son responsable.
if (
    $row->lineid && agent_manager::can_view($context, $agent, (int) $USER->id)
        && $DB->record_exists('ose_line', ['id' => $row->lineid])
) {
    $facts[get_string('verifref', 'mod_ose')] = html_writer::link(new moodle_url('/mod/ose/declaration_line.php', $base
        + ((int) $agent->userid === (int) $USER->id ? [] : ['agentid' => $agent->id]) + [
        'lineid' => $row->lineid, 'returnurl' => $pageurl->out_as_local_url(false)]), s($row->ref));
}
if ($request->state !== vocabulary::REQUEST_OPEN) {
    $facts[get_string('verifanswer', 'mod_ose')] = in_array($request->answer, vocabulary::ANSWERS, true)
        ? get_string('verifanswer_' . $request->answer, 'mod_ose') : '–';
    $facts[get_string('verifanswercomment', 'mod_ose')] = format_text((string) $request->comment, FORMAT_PLAIN);
}
$list = '';
foreach ($facts as $label => $value) {
    $list .= html_writer::tag('dt', $label, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
}
echo html_writer::tag('dl', $list, ['class' => 'row']);
echo html_writer::table(verification_view::comparison($tools, $row));
if ($request->state !== vocabulary::REQUEST_OPEN) {
    echo $OUTPUT->notification(get_string('verifalreadyanswered', 'mod_ose'), 'info');
    echo $OUTPUT->single_button($returnurl, get_string('back'), 'get');
} else {
    $form->display();
}
echo $OUTPUT->footer();
