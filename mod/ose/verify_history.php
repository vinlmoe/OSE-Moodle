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
 * Historique des décisions du validateur : auteur, date, valeur précédente, motif. Consultable
 * et exportable, jamais modifiable ; une décision peut être annulée, avec un motif, tant que la
 * campagne n'est pas clôturée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\verif_reason_form;
use mod_ose\local\verification\decision_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$revoke = optional_param('revoke', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$tools = verification_manager::tools((int) $campaign->id);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/verify_history.php', $base + ($agentid ? ['agentid' => $agentid] : []));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifhistory', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if ($revoke) {
    verification_manager::require_writable($campaign);
    $decision = $DB->get_record(
        'ose_verif_decision',
        ['id' => $revoke, 'campaignid' => $campaign->id, 'revoked' => 0],
        '*',
        MUST_EXIST
    );
    $form = new verif_reason_form(new moodle_url($pageurl, ['revoke' => $revoke]), ['required' => true,
        'submit' => get_string('verifrevoke', 'mod_ose')]);
    if ($form->is_cancelled()) {
        redirect($pageurl);
    }
    if ($data = $form->get_data()) {
        decision_manager::revoke($campaign, (int) $decision->id, (string) $data->reason, (int) $USER->id);
        redirect($pageurl, get_string('verifdecisionrevoked', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, get_string('verifrevokedecision', 'mod_ose'));
    $form->display();
    echo $OUTPUT->footer();
    die();
}

$params = ['campaignid' => $campaign->id];
$where = 'd.campaignid = :campaignid';
if ($agentid) {
    $where .= ' AND d.agentid = :agentid';
    $params['agentid'] = $agentid;
}
$sql = "SELECT d.*, a.lastname AS agentlastname, a.firstname AS agentfirstname, v.ref,
               u.lastname AS userlastname, u.firstname AS userfirstname
          FROM {ose_verif_decision} d
          JOIN {ose_agent} a ON a.id = d.agentid
     LEFT JOIN {ose_verif_line} v ON v.id = d.verifid
     LEFT JOIN {user} u ON u.id = d.userid
         WHERE $where
      ORDER BY d.timecreated DESC, d.id DESC";
$columns = [
    'date' => get_string('date'),
    'agent' => get_string('verifagent', 'mod_ose'),
    'target' => get_string('verifdecisiontarget', 'mod_ose'),
    'action' => get_string('verifdecision', 'mod_ose'),
    'circuit' => get_string('verifcircuit', 'mod_ose'),
    'previous' => get_string('verifprevious', 'mod_ose'),
    'reason' => get_string('verifreason', 'mod_ose'),
    'author' => get_string('verifauthor', 'mod_ose'),
    'state' => get_string('arbitrationstate', 'mod_ose'),
];
$export = static function ($decision) use ($tools): array {
    $previous = (array) json_decode((string) $decision->previous, true);
    $before = isset($previous['status']) ? ($previous['status'] !== '' ? get_string(
        'verifstatus_' . $previous['status'],
        'mod_ose'
    ) : '') . ' ' . strip_tags(verification_view::circuit_label($tools, (string) ($previous['circuit'] ?? '')))
        . (isset($previous['eqtd']) && $previous['eqtd'] !== null ? ' (' . verification_view::number($previous['eqtd']) . ')' : '')
        : get_string('verifpreviousgroup', 'mod_ose', count($previous));
    return [
        'date' => userdate($decision->timecreated),
        'agent' => trim($decision->agentlastname . ' ' . $decision->agentfirstname),
        'target' => $decision->verifid ? (string) $decision->ref : get_string(
            'verifgroupof',
            'mod_ose',
            strip_tags(verification_view::rubric_label($tools, (string) $decision->rubric))
        ),
        'action' => get_string('verifaction_' . $decision->action, 'mod_ose'),
        'circuit' => strip_tags(verification_view::circuit_label($tools, (string) $decision->circuit)),
        'previous' => trim($before),
        'reason' => $decision->reason,
        'author' => trim($decision->userlastname . ' ' . $decision->userfirstname),
        'state' => $decision->revoked ? get_string('verifrevoked', 'mod_ose') . ' : ' . $decision->revokereason
            : get_string('arbitrationactive', 'mod_ose'),
    ];
};
if ($download !== '') {
    \core\dataformat::download_data(
        clean_filename(get_string('verifhistoryfile', 'mod_ose', format_string($campaign->label))),
        $download,
        $columns,
        $DB->get_recordset_sql($sql, $params),
        // Textes libres neutralisés : ils ne s'exécutent pas comme des formules dans le tableur.
        static function ($record, $html = false) use ($export) {
            return \mod_ose\local\output\spreadsheet_text::row($export($record, $html));
        }
    );
    die();
}

echo ose_page_header($cm, $context, get_string('verifhistory', 'mod_ose'));
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/ose/verification.php', $base),
    get_string('verifbacktohome', 'mod_ose')
), 'mb-2');
$total = $DB->count_records_select('ose_verif_decision', str_replace('d.', '', $where), $params);
if (!$total) {
    echo $OUTPUT->notification(get_string('verifhistorynone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
echo $OUTPUT->download_dataformat_selector(get_string('verifhistoryexport', 'mod_ose'), new moodle_url(
    '/mod/ose/verify_history.php'
), 'download', $base + ($agentid ? ['agentid' => $agentid] : []));
$writable = verification_manager::writable($campaign);
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-verif-history';
$table->head = array_merge(array_values($columns), [get_string('actions')]);
foreach ($DB->get_records_sql($sql, $params, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE) as $decision) {
    $actions = $writable && !$decision->revoked && !$decision->arbitrationid
        ? [get_string('verifrevoke', 'mod_ose') => new moodle_url($pageurl, ['revoke' => $decision->id])] : [];
    $table->data[] = array_merge(array_values(array_map('s', $export($decision))), [ose_render_actions($actions)]);
}
echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
echo $OUTPUT->footer();
