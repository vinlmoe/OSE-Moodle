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
 * Demandes de confirmation de la campagne, par destinataire : réponses reçues à trancher,
 * demandes en cours à relancer (une fois par 24 heures au plus) et export xlsx.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\verification\request_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$state = optional_param('state', '', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);
$remind = optional_param('remind', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$states = [vocabulary::REQUEST_OPEN, vocabulary::REQUEST_ANSWERED, vocabulary::REQUEST_CLOSED];
$selected = in_array($state, $states, true) ? [$state] : [vocabulary::REQUEST_OPEN, vocabulary::REQUEST_ANSWERED];
$pageurl = new moodle_url('/mod/ose/verify_requests.php', $base + ($state !== '' ? ['state' => $state] : []));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifrequests', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if ($remind && confirm_sesskey()) {
    // Retour à la liste telle qu'elle était affichée : mêmes filtres, même tri, même page.
    $returnurl = ose_get_returnurl($pageurl);
    try {
        request_manager::remind($campaign, $remind);
        \mod_ose\local\notification\mailer::send_pending((int) $campaign->id);
        redirect($returnurl, get_string('verifreminded', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        redirect($returnurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$requests = request_manager::list((int) $campaign->id, $selected);
$tools = verification_manager::tools((int) $campaign->id);
$columns = [
    'recipient' => get_string('verifrecipient', 'mod_ose'),
    'recipienttype' => get_string('verifrecipienttype', 'mod_ose'),
    'agent' => get_string('verifagent', 'mod_ose'),
    'ref' => get_string('verifref', 'mod_ose'),
    'rubric' => get_string('verifrubric', 'mod_ose'),
    'question' => get_string('verifquestion', 'mod_ose'),
    'state' => get_string('verifrequeststate', 'mod_ose'),
    'answer' => get_string('verifanswer', 'mod_ose'),
    'comment' => get_string('verifanswercomment', 'mod_ose'),
    'asked' => get_string('verifasked', 'mod_ose'),
];
$export = static function ($request) use ($tools): array {
    return [
        'recipient' => trim($request->userlastname . ' ' . $request->userfirstname),
        'recipienttype' => get_string('verifrecipient_' . $request->recipient, 'mod_ose'),
        'agent' => trim($request->agentlastname . ' ' . $request->agentfirstname),
        'ref' => $request->ref,
        'rubric' => strip_tags(verification_view::rubric_label($tools, (string) $request->rubric)),
        'question' => $request->question,
        'state' => get_string('verifrequeststate_' . $request->state, 'mod_ose'),
        'answer' => $request->answer !== '' ? get_string('verifanswer_' . $request->answer, 'mod_ose') : '',
        'comment' => $request->comment,
        'asked' => userdate($request->timecreated),
    ];
};
if ($download !== '') {
    // Export des demandes en cours, rangées par destinataire.
    $open = request_manager::list((int) $campaign->id, [vocabulary::REQUEST_OPEN]);
    \core\dataformat::download_data(
        clean_filename(get_string('verifrequestsfile', 'mod_ose', format_string($campaign->label))),
        $download,
        $columns,
        new ArrayIterator(array_values($open)),
        // Textes libres neutralisés : ils ne s'exécutent pas comme des formules dans le tableur.
        static function ($record, $html = false) use ($export) {
            return \mod_ose\local\output\spreadsheet_text::row($export($record, $html));
        }
    );
    die();
}

echo ose_page_header($cm, $context, get_string('verifrequests', 'mod_ose'));
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/ose/verification.php', $base),
    get_string('verifbacktohome', 'mod_ose')
), 'mb-2');
$tabs = [];
foreach (
    ['' => get_string('verifrequeststate_pending', 'mod_ose')] + array_combine($states, array_map(static function ($s) {
        return get_string('verifrequeststate_' . $s, 'mod_ose');
    }, $states)) as $value => $label
) {
    $tabs[] = new tabobject($value === '' ? 'pending' : $value, new moodle_url('/mod/ose/verify_requests.php', $base
        + ($value !== '' ? ['state' => $value] : [])), $label);
}
echo $OUTPUT->tabtree($tabs, $state === '' ? 'pending' : $state);
echo $OUTPUT->download_dataformat_selector(
    get_string('verifrequestsexport', 'mod_ose'),
    new moodle_url('/mod/ose/verify_requests.php'),
    'download',
    $base
);

if (!$requests) {
    echo $OUTPUT->notification(get_string('verifrequestsnone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
$writable = verification_manager::writable($campaign);
$recipients = [];
foreach (vocabulary::RECIPIENTS as $value) {
    $recipients[$value] = get_string('verifrecipient_' . $value, 'mod_ose');
}
// Ordre par défaut : celui de la requête (destinataire, puis date de la demande).
$list = new data_list($pageurl, $columns + ['actions' => ['label' => get_string('actions'), 'sortable' => false]], [
    'class' => 'ose-verif-requests',
    'caption' => get_string('verifrequests', 'mod_ose'),
    'search' => get_string('verifsearch', 'mod_ose'),
    'selects' => [
        'recipienttype' => ['label' => get_string('verifrecipienttype', 'mod_ose'),
            'options' => ['' => get_string('all')] + $recipients],
        'rubric' => ['label' => get_string('verifrubric', 'mod_ose'),
            'options' => ['' => get_string('all')] + verification_view::rubric_menu($tools)],
    ],
]);
foreach ($requests as $request) {
    $values = $export($request);
    $list->add($request, [
        'recipient' => $values['recipient'],
        'recipienttype' => $values['recipienttype'],
        'agent' => $values['agent'],
        'ref' => (string) $values['ref'],
        'rubric' => $values['rubric'],
        'question' => (string) $values['question'],
        'state' => $values['state'],
        'answer' => $values['answer'],
        'comment' => (string) $values['comment'],
        'asked' => (int) $request->timecreated,
    ], implode(' ', [$values['recipient'], $values['agent'], $values['ref'], $values['question'], $values['comment']]), [
        'recipienttype' => (string) $request->recipient,
        'rubric' => (string) $request->rubric,
    ]);
}
$listreturn = $list->returnurl();
$list->cells(static function ($request) use ($export, $writable, $base, $pageurl, $listreturn): array {
    global $OUTPUT;

    $values = array_map('s', $export($request));
    $actions = '';
    if ($writable && $request->state !== vocabulary::REQUEST_CLOSED) {
        $actions .= html_writer::link(new moodle_url('/mod/ose/verify_decide.php', $base + ['verifid' => $request->verifid,
            'returnurl' => $listreturn]), get_string('verifdecide', 'mod_ose'), ['class' => 'btn btn-sm btn-primary mr-1 mb-1']);
    }
    if ($writable && $request->state === vocabulary::REQUEST_OPEN) {
        $actions .= $OUTPUT->single_button(
            new moodle_url($pageurl, ['remind' => $request->id, 'sesskey' => sesskey(), 'returnurl' => $listreturn]),
            get_string('verifremind', 'mod_ose'),
            'post'
        );
    }
    $values['actions'] = $actions;
    return $values;
});
echo $list->out($OUTPUT);
echo $OUTPUT->footer();
