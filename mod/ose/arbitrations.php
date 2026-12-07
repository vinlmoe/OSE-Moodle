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
 * Registre des arbitrages manuels : agent, identifiant, module, intitulé, eqTD, circuit, motif,
 * auteur, date. Consultable et exportable, jamais modifiable ; un arbitrage peut être annulé,
 * avec un motif, tant que la campagne n'est pas clôturée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\verif_reason_form;
use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$revoke = optional_param('revoke', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$tools = verification_manager::tools((int) $campaign->id);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/arbitrations.php', $base);
$PAGE->set_url($pageurl);
$returnurl = ose_get_returnurl($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('arbitrations', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if ($revoke) {
    verification_manager::require_writable($campaign);
    $arbitration = $DB->get_record(
        'ose_arbitration',
        ['id' => $revoke, 'campaignid' => $campaign->id, 'revoked' => 0],
        '*',
        MUST_EXIST
    );
    $form = new verif_reason_form(new moodle_url($pageurl, ['revoke' => $revoke,
        'returnurl' => $returnurl->out_as_local_url(false)]), ['required' => true,
        'submit' => get_string('arbitrationrevoke', 'mod_ose')]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        arbitration_manager::revoke($campaign, (int) $arbitration->id, (string) $data->reason, (int) $USER->id);
        redirect(
            $returnurl,
            get_string('arbitrationrevoked', 'mod_ose', s($arbitration->ref)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo ose_page_header($cm, $context, get_string('arbitrationrevokeof', 'mod_ose', s($arbitration->ref)));
    $form->display();
    echo $OUTPUT->footer();
    die();
}

$columns = [
    'agent' => get_string('verifagent', 'mod_ose'),
    'ref' => get_string('verifref', 'mod_ose'),
    'type' => get_string('arbitrationtype', 'mod_ose'),
    'module' => get_string('arbitrationmodule', 'mod_ose'),
    'title' => get_string('arbitrationtitle', 'mod_ose'),
    'eqtd' => get_string('verifeqtd', 'mod_ose'),
    'circuit' => get_string('verifcircuit', 'mod_ose'),
    'reason' => get_string('verifreason', 'mod_ose'),
    'author' => get_string('verifauthor', 'mod_ose'),
    'date' => get_string('date'),
    'state' => get_string('arbitrationstate', 'mod_ose'),
];
$export = static function ($row) use ($tools): array {
    return [
        'agent' => trim($row->agentlastname . ' ' . $row->agentfirstname),
        'ref' => $row->ref,
        'type' => get_string('arbitrationtype_' . $row->type, 'mod_ose'),
        'module' => $row->module,
        'title' => $row->title,
        'eqtd' => $row->eqtd !== null ? verification_view::number($row->eqtd) : '',
        'circuit' => strip_tags(verification_view::circuit_label($tools, (string) $row->circuit)),
        'reason' => $row->reason,
        'author' => trim($row->userlastname . ' ' . $row->userfirstname),
        'date' => userdate($row->timecreated),
        'state' => $row->revoked ? get_string('verifrevoked', 'mod_ose') : get_string('arbitrationactive', 'mod_ose'),
    ];
};
$register = arbitration_manager::register((int) $campaign->id);
if ($download !== '') {
    \core\dataformat::download_data(
        clean_filename(get_string('arbitrationsfile', 'mod_ose', format_string($campaign->label))),
        $download,
        $columns,
        new ArrayIterator(array_values($register)),
        // Textes libres neutralisés : ils ne s'exécutent pas comme des formules dans le tableur.
        static function ($record, $html = false) use ($export) {
            return \mod_ose\local\output\spreadsheet_text::row($export($record, $html));
        }
    );
    die();
}

echo ose_page_header($cm, $context, get_string('arbitrations', 'mod_ose'));
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/ose/verification.php', $base),
    get_string('verifbacktohome', 'mod_ose')
), 'mb-2');
if (!$register) {
    echo $OUTPUT->notification(get_string('arbitrationsnone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
echo $OUTPUT->download_dataformat_selector(get_string('arbitrationsexport', 'mod_ose'), new moodle_url(
    '/mod/ose/arbitrations.php'
), 'download', $base);
$writable = verification_manager::writable($campaign);
$types = [];
foreach ($register as $row) {
    $types[$row->type] = get_string('arbitrationtype_' . $row->type, 'mod_ose');
}
$list = new data_list($pageurl, $columns + ['actions' => ['label' => get_string('actions'), 'sortable' => false]], [
    'sort' => 'date',
    'dir' => 'DESC',
    'caption' => get_string('arbitrations', 'mod_ose'),
    'selects' => [
        'type' => ['label' => get_string('arbitrationtype', 'mod_ose'),
            'options' => ['' => get_string('arbitrationtypeall', 'mod_ose')] + $types],
        'state' => ['label' => get_string('arbitrationstate', 'mod_ose'), 'options' => [
            '' => get_string('arbitrationstateall', 'mod_ose'),
            'active' => get_string('arbitrationactive', 'mod_ose'),
            'revoked' => get_string('verifrevoked', 'mod_ose')]],
    ],
]);
foreach ($register as $row) {
    $values = $export($row);
    $list->add($row, [
        'agent' => $values['agent'],
        'ref' => $row->ref,
        'type' => $values['type'],
        'module' => (string) $row->module,
        'title' => (string) $row->title,
        'eqtd' => $row->eqtd !== null ? (float) $row->eqtd : -INF,
        'circuit' => $values['circuit'],
        'reason' => (string) $row->reason,
        'author' => $values['author'],
        'date' => (int) $row->timecreated,
        'state' => $values['state'],
    ], implode(' ', [$values['agent'], $row->ref, $row->module, $row->title, $row->reason]), [
        'type' => $row->type,
        'state' => $row->revoked ? 'revoked' : 'active',
    ]);
}
$listreturn = $list->returnurl();
$list->cells(static function ($row) use ($export, $base, $writable, $pageurl, $listreturn): array {
    $values = array_map('s', $export($row));
    $values['agent'] = html_writer::link(
        new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $row->agentid]),
        $values['agent']
    );
    $actions = $writable && !$row->revoked ? [get_string('arbitrationrevoke', 'mod_ose') => new moodle_url(
        $pageurl,
        ['revoke' => $row->id, 'returnurl' => $listreturn]
    )] : [];
    $values['actions'] = ose_render_actions($actions);
    return $values;
});
echo $list->out($OUTPUT);
echo $OUTPUT->footer();
