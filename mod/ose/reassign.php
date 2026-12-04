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
 * Réattribuer des lignes attribuées à tort : chercher (texte, personne, source, dates), cocher
 * une ou plusieurs lignes, choisir l'agent à qui elles reviennent, confirmer. Les décisions
 * prises se relisent et s'annulent en bas de page.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\config\config_manager;
use mod_ose\local\source\analyser;
use mod_ose\local\source\line_reassigner;
use mod_ose\local\source\source_type;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$q = optional_param('q', '', PARAM_TEXT);
$agentfilter = optional_param('agentid', 0, PARAM_INT);
$sourcedefid = optional_param('sourcedefid', 0, PARAM_INT);
$from = optional_param('from', '', PARAM_RAW_TRIMMED);
$to = optional_param('to', '', PARAM_RAW_TRIMMED);
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
if (!line_reassigner::can_use($context, $campaign, (int) $USER->id)) {
    throw new required_capability_exception($context, 'mod/ose:deposit', 'nopermissions', '');
}

$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$filters = ['q' => $q, 'agentid' => $agentfilter, 'sourcedefid' => $sourcedefid, 'from' => $from, 'to' => $to];
$pageurl = new moodle_url('/mod/ose/reassign.php', $params + array_filter($filters));
$title = get_string('reassigntitle', 'mod_ose');
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$agents = $DB->get_records(
    'ose_agent',
    ['campaignid' => $campaign->id],
    'lastname, firstname',
    'id, lastname, firstname, included'
);
$agentname = static function (int $agentid) use ($agents): string {
    return isset($agents[$agentid]) ? trim($agents[$agentid]->lastname . ' ' . $agents[$agentid]->firstname) : '';
};
$returnurl = ose_get_returnurl($pageurl);

// Annulation d'une décision : le bouton est un envoi POST.
if ($action === 'undo' && confirm_sesskey()) {
    line_reassigner::undo($context, $campaign, required_param('reassignid', PARAM_INT));
    redirect($returnurl, get_string('reassignundone', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Application après confirmation.
if ($action === 'apply' && confirm_sesskey()) {
    $lineids = array_map('intval', explode(',', required_param('lineids', PARAM_SEQUENCE)));
    $count = line_reassigner::reassign(
        $context,
        $campaign,
        $lineids,
        required_param('toagentid', PARAM_INT),
        (bool) optional_param('keepboth', 0, PARAM_BOOL),
        required_param('reason', PARAM_TEXT)
    );
    redirect($returnurl, get_string('reassigndone', 'mod_ose', (object) ['count' => $count,
        'agent' => $agentname(required_param('toagentid', PARAM_INT))]), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Confirmation : ce qui va changer, avant de rien écrire.
if ($action === 'confirm' && confirm_sesskey()) {
    $lineids = optional_param_array('lineids', [], PARAM_INT);
    $toagentid = optional_param('toagentid', 0, PARAM_INT);
    $reason = trim(optional_param('reason', '', PARAM_TEXT));
    $keepboth = optional_param('keepboth', 0, PARAM_BOOL);
    $error = !$lineids ? 'error:reassignnone' : (!isset($agents[$toagentid]) ? 'error:reassignnoagent'
        : ($reason === '' ? 'error:reasonrequired' : ''));
    if ($error) {
        redirect($returnurl, get_string($error, 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
    }
    echo ose_page_header($cm, $context, $title);
    $message = get_string($keepboth ? 'reassignconfirmboth' : 'reassignconfirm', 'mod_ose', (object) [
        'count' => count($lineids),
        'agent' => s($agentname($toagentid)),
        'reason' => s($reason),
    ]);
    $continue = new single_button(new moodle_url('/mod/ose/reassign.php', $params + [
        'action' => 'apply',
        'lineids' => implode(',', array_map('intval', $lineids)),
        'toagentid' => $toagentid,
        'keepboth' => (int) $keepboth,
        'reason' => $reason,
        'returnurl' => $returnurl->out_as_local_url(false),
    ]), get_string('continue'), 'post', single_button::BUTTON_PRIMARY);
    echo $OUTPUT->confirm($message, $continue, $returnurl);
    echo $OUTPUT->footer();
    die();
}

// Recherche.
$dates = [];
foreach (['from' => $from, 'to' => $to] as $key => $value) {
    $dates[$key] = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match)
        ? make_timestamp((int) $match[1], (int) $match[2], (int) $match[3]) : 0;
}
[$total, $lines] = line_reassigner::search($context, $campaign, (int) $USER->id, [
    'q' => $q,
    'agentid' => $agentfilter,
    'sourcedefid' => $sourcedefid,
    'from' => $dates['from'],
    'to' => $dates['to'],
], $page);

$classes = [analyser::STATUS_OK => 'badge-success', analyser::STATUS_ANOMALY => 'badge-danger',
    analyser::STATUS_UNMATCHED => 'badge-warning', analyser::STATUS_EXTERNAL => 'badge-secondary',
    analyser::STATUS_IGNORED => 'badge-secondary'];
$types = [];
$dateformat = get_string('strftimedatefullshort', 'langconfig');
$rows = [];
foreach ($lines as $line) {
    $types[$line->sourcetype] ??= source_type::create(
        $line->sourcetype,
        config_manager::content($campaign->id),
        (int) $campaign->id
    );
    $type = $types[$line->sourcetype];
    // Le nom et la date ont leur colonne : le résumé ne les répète pas.
    $skip = ['date'];
    foreach ($type->fields() as $field => $spec) {
        if ($spec['type'] === source_type::NAMES) {
            $skip[] = $field;
        }
    }
    $summary = $type->describe((array) json_decode((string) $line->data, true), $skip);
    $rows[] = [
        'id' => (int) $line->id,
        'selectlabel' => get_string('reassignselectline', 'mod_ose', $summary),
        'date' => $line->nodate || !$line->linedate ? '–' : userdate($line->linedate, $dateformat),
        'person' => $line->agentid ? $agentname((int) $line->agentid) : $line->rawname,
        'unmatched' => !$line->agentid && $line->rawname !== '',
        'source' => format_string($line->sourcetitle),
        'summary' => $summary,
        'statuslabel' => get_string('linestatus_' . $line->status, 'mod_ose'),
        'statusclass' => $classes[$line->status] ?? 'badge-secondary',
        'reassigned' => !empty($line->reassignid),
    ];
}

$hidden = [];
foreach ($params as $name => $value) {
    $hidden[] = ['name' => $name, 'value' => $value];
}
$agentoptions = [['value' => 0, 'label' => get_string('reassigneveryone', 'mod_ose'), 'selected' => $agentfilter === 0],
    ['value' => -1, 'label' => get_string('reassignnoagent', 'mod_ose'), 'selected' => $agentfilter === -1]];
$targets = [];
foreach ($agents as $agent) {
    $agentoptions[] = ['value' => $agent->id, 'label' => $agentname((int) $agent->id),
        'selected' => $agentfilter === (int) $agent->id];
    if ($agent->included) {
        $targets[] = ['value' => $agent->id, 'label' => $agentname((int) $agent->id)];
    }
}
$sourceoptions = [['value' => 0, 'label' => get_string('reassignallsources', 'mod_ose'), 'selected' => !$sourcedefid]];
foreach ($DB->get_records('ose_source_def', ['campaignid' => $campaign->id], 'sortorder, title', 'id, title') as $sourcedef) {
    $sourceoptions[] = ['value' => $sourcedef->id, 'label' => format_string($sourcedef->title),
        'selected' => $sourcedefid === (int) $sourcedef->id];
}

$PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('reassign_help', 'mod_ose'));
echo $OUTPUT->render_from_template('mod_ose/reassign_search', [
    'formurl' => (new moodle_url('/mod/ose/reassign.php'))->out(false),
    'hidden' => $hidden,
    'q' => $q,
    'from' => $from,
    'to' => $to,
    'agents' => $agentoptions,
    'sources' => $sourceoptions,
    'reseturl' => (new moodle_url('/mod/ose/reassign.php', $params))->out(false),
    'hasresults' => (bool) $rows,
    'total' => $total,
    'lines' => $rows,
    'targets' => $targets,
    'sesskey' => sesskey(),
    'returnurl' => (new moodle_url($pageurl, ['page' => $page]))->out_as_local_url(false),
]);
if (!$rows) {
    echo $OUTPUT->notification(get_string('reassignnothing', 'mod_ose'), 'info');
}
echo $OUTPUT->paging_bar($total, $page, line_reassigner::PERPAGE, $pageurl);

// Décisions déjà prises.
$decisions = line_reassigner::decisions($context, $campaign, (int) $USER->id);
if ($decisions) {
    echo $OUTPUT->heading(get_string('reassigndecisions', 'mod_ose'), 3);
    $users = ose_user_menu($context);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('date'), get_string('source', 'mod_ose'), get_string('reassignline', 'mod_ose'),
        get_string('reassignfromto', 'mod_ose'), get_string('reassignreason', 'mod_ose'), get_string('reassignby', 'mod_ose'),
        get_string('actions')];
    foreach ($decisions as $decision) {
        $fromname = $decision->fromagentid ? trim($decision->fromlastname . ' ' . $decision->fromfirstname) : $decision->rawname;
        $toname = trim($decision->tolastname . ' ' . $decision->tofirstname);
        $undo = new single_button(new moodle_url('/mod/ose/reassign.php', $params + [
            'action' => 'undo',
            'reassignid' => $decision->id,
            'returnurl' => $pageurl->out_as_local_url(false),
        ]), get_string('reassignundo', 'mod_ose'), 'post');
        $undo->class = 'd-inline-block';
        $table->data[] = [
            userdate($decision->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            format_string($decision->sourcetitle),
            s($decision->summary),
            s(get_string(
                $decision->keepboth ? 'reassignfromtoboth' : 'reassignfromtovalue',
                'mod_ose',
                (object) ['from' => $fromname ?: '–', 'to' => $toname]
            )),
            s($decision->reason),
            $decision->usermodified ? s($users[$decision->usermodified] ?? fullname(core_user::get_user($decision->usermodified)))
                : '–',
            $OUTPUT->render($undo),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
