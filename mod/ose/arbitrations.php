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
use mod_ose\local\department_manager;
use mod_ose\local\verification\arbitration_evidence;
use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;
use mod_ose\output\arbitration_dossier;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$revoke = optional_param('revoke', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$deptid = optional_param('deptid', 0, PARAM_INT);
$type = optional_param('type', '', PARAM_ALPHA);
$revoked = optional_param('revoked', '', PARAM_ALPHANUM);
$sort = optional_param('tsort', 'date', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
// La direction lit le registre et les dossiers ; seul le validateur révoque.
$canverify = has_capability('mod/ose:verify', $context);
if (!$canverify) {
    require_capability('mod/ose:viewall', $context);
}
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$tools = verification_manager::tools((int) $campaign->id);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$depts = department_manager::menu((int) $campaign->id);
$deptid = isset($depts[$deptid]) ? $deptid : 0;
$types = [];
foreach (vocabulary::ARBITRATIONS as $value) {
    $types[$value] = get_string('arbitrationtype_' . $value, 'mod_ose');
}
$type = isset($types[$type]) ? $type : '';
$revoked = in_array($revoked, ['0', '1'], true) ? $revoked : '';
$sort = array_key_exists($sort, arbitration_manager::SORTS) ? $sort : 'date';
$filters = ['search' => $search, 'deptid' => $deptid, 'type' => $type, 'revoked' => $revoked];
$listurl = new moodle_url('/mod/ose/arbitrations.php', $base + array_filter($filters, static function ($value): bool {
    return $value !== '' && $value !== 0;
}));
$pageurl = new moodle_url($listurl, ['tsort' => $sort, 'tdir' => $dir, 'page' => $page]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('arbitrations', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if ($revoke) {
    require_capability('mod/ose:verify', $context);
    verification_manager::require_writable($campaign);
    $arbitration = $DB->get_record(
        'ose_arbitration',
        ['id' => $revoke, 'campaignid' => $campaign->id, 'revoked' => 0],
        '*',
        MUST_EXIST
    );
    $form = new verif_reason_form(new moodle_url($pageurl, ['revoke' => $revoke]), ['required' => true,
        'submit' => get_string('arbitrationrevoke', 'mod_ose')]);
    if ($form->is_cancelled()) {
        redirect($pageurl);
    }
    if ($data = $form->get_data()) {
        arbitration_manager::revoke($campaign, (int) $arbitration->id, (string) $data->reason, (int) $USER->id);
        redirect(
            $pageurl,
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
if ($download !== '') {
    // L'export reprend tout le registre filtré, sans pagination.
    \core\dataformat::download_data(
        clean_filename(get_string('arbitrationsfile', 'mod_ose', format_string($campaign->label))),
        $download,
        $columns,
        new ArrayIterator(array_values(arbitration_manager::register((int) $campaign->id, 0, $filters, $sort, $dir))),
        $export
    );
    die();
}

echo ose_page_header($cm, $context, get_string('arbitrations', 'mod_ose'));
if ($canverify) {
    echo html_writer::div(html_writer::link(
        new moodle_url('/mod/ose/verification.php', $base),
        get_string('verifbacktohome', 'mod_ose')
    ), 'mb-2');
}
echo $OUTPUT->render(new list_filters(
    $listurl,
    ['deptid', 'type', 'revoked', 'tsort', 'tdir'],
    $search,
    get_string('verifsearch', 'mod_ose'),
    [
        'deptid' => ['label' => get_string('department', 'mod_ose'), 'options' => [0 => get_string('all')] + $depts,
            'selected' => $deptid],
        'type' => ['label' => get_string('arbitrationtype', 'mod_ose'), 'options' => ['' => get_string('all')] + $types,
            'selected' => $type],
        'revoked' => ['label' => get_string('arbitrationstate', 'mod_ose'), 'options' => ['' => get_string('all'),
            '0' => get_string('arbitrationactive', 'mod_ose'), '1' => get_string('verifrevoked', 'mod_ose')],
            'selected' => $revoked],
    ]
));
$total = arbitration_manager::register_count((int) $campaign->id, $filters);
$register = arbitration_manager::register((int) $campaign->id, 0, $filters, $sort, $dir, $page, OSE_LIST_PERPAGE);
if (!$register) {
    echo $OUTPUT->notification(get_string('arbitrationsnone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
echo $OUTPUT->download_dataformat_selector(get_string('arbitrationsexport', 'mod_ose'), new moodle_url(
    '/mod/ose/arbitrations.php'
), 'download', $base + $filters + ['tsort' => $sort, 'tdir' => $dir]);
$writable = $canverify && verification_manager::writable($campaign);
$returnurl = $pageurl->out_as_local_url(false);
$sortable = ['agent' => 'agent', 'ref' => 'ref', 'type' => 'type', 'date' => 'date'];
$head = [];
foreach ($columns as $key => $label) {
    $head[] = isset($sortable[$key]) ? ose_sort_header($listurl, $sortable[$key], $label, $sort, $dir) : $label;
}
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-arbitrations';
$table->head = array_merge($head, [get_string('evidenceintegrity', 'mod_ose'), get_string('actions')]);
// Intégrité : toute la chaîne des sceaux de la campagne est relue, un arbitrage réécrit se voit au suivant.
$integrity = arbitration_evidence::check_campaign((int) $campaign->id);
foreach ($register as $row) {
    $values = array_map('s', $export($row));
    if ($canverify) {
        $values['agent'] = html_writer::link(
            new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $row->agentid, 'returnurl' => $returnurl]),
            $values['agent']
        );
    }
    $actions = [get_string('evidencedossier', 'mod_ose') => new moodle_url(
        '/mod/ose/arbitration.php',
        $base + ['arbitrationid' => $row->id]
    )];
    if ($writable && !$row->revoked) {
        $actions[get_string('arbitrationrevoke', 'mod_ose')] = new moodle_url($pageurl, ['revoke' => $row->id]);
    }
    $state = $integrity[(int) $row->id] ?? arbitration_evidence::UNSEALED;
    $badge = ose_render_status_badge(get_string('evidencestate_' . $state, 'mod_ose'), arbitration_dossier::BADGES[$state]);
    $table->data[] = array_merge(array_values($values), [$badge, ose_render_actions($actions)]);
}
echo html_writer::tag('p', get_string('arbitrationscount', 'mod_ose', $total));
echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
echo $OUTPUT->footer();
