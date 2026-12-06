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
 * Validation en lot des agents prêts : page de confirmation qui dit combien d'agents seront
 * validés et lesquels, puis validation agent par agent, chacun sous son verrou. Un agent dont
 * les lignes ont changé depuis l'affichage, qui n'est plus prêt ou déjà validé est refusé et
 * nommé dans le compte rendu.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$selected = optional_param_array('agents', [], PARAM_RAW);
$all = optional_param('all', '', PARAM_RAW) !== '';
$search = trim(optional_param('search', '', PARAM_TEXT));
$deptid = optional_param('deptid', 0, PARAM_INT);
$list = optional_param('list', '', PARAM_RAW);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
verification_manager::require_writable($campaign);
require_sesskey();

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/verify_ready.php', $base));
$PAGE->set_url(new moodle_url('/mod/ose/verify_validate.php', $base));
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifvalidatebulk', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

// Agents visés et empreintes affichées : la sélection en porte une par case ; « tous les prêts
// du filtre » les lit maintenant, et la page de confirmation les transmet telles quelles.
$tokens = [];
if ($list !== '') {
    $selected = explode(',', $list);
} else if ($all) {
    [, $ready] = verification_view::ready_list((int) $campaign->id, ['search' => $search, 'deptid' => $deptid]);
    $selected = [];
    foreach (verification_manager::agent_tokens((int) $campaign->id, array_keys($ready)) as $agentid => $token) {
        $selected[] = $agentid . ':' . $token;
    }
}
foreach ($selected as $pair) {
    [$agentid, $token] = array_pad(explode(':', (string) $pair, 2), 2, '');
    if ((int) $agentid && preg_match('/^\d+-\d+-\d+$/', $token)) {
        $tokens[(int) $agentid] = $token;
    }
}
if (!$tokens) {
    redirect($returnurl, get_string('verifnoselection', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
}

if ($confirm) {
    $result = verification_manager::validate_ready($campaign, $tokens, (int) $USER->id);
    if ($result['refused']) {
        [$insql, $params] = $DB->get_in_or_equal(array_keys($result['refused']));
        $names = [];
        foreach ($DB->get_records_select('ose_agent', "id $insql", $params, 'lastname, firstname') as $agent) {
            $names[] = s(trim($agent->lastname . ' ' . $agent->firstname)) . ' (' . s($result['refused'][$agent->id]) . ')';
        }
        redirect($returnurl, get_string('verifvalidatepartial', 'mod_ose', ['validated' => count($result['validated']),
            'refused' => implode(' ; ', $names)]), null, \core\output\notification::NOTIFY_WARNING);
    }
    redirect(
        $returnurl,
        get_string('verifvalidatedone', 'mod_ose', count($result['validated'])),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

[$insql, $params] = $DB->get_in_or_equal(array_keys($tokens));
$agents = $DB->get_records_select(
    'ose_agent',
    "id $insql AND campaignid = ?",
    array_merge($params, [$campaign->id]),
    'lastname, firstname, id',
    'id, lastname, firstname'
);
$pairs = [];
foreach ($agents as $agent) {
    $pairs[] = $agent->id . ':' . $tokens[(int) $agent->id];
}

echo ose_page_header($cm, $context, get_string('verifvalidatebulk', 'mod_ose'));
echo $OUTPUT->confirm(
    get_string('verifvalidatebulkconfirm', 'mod_ose', count($agents)) . html_writer::alist(array_map(static function ($agent) {
        return s(trim($agent->lastname . ' ' . $agent->firstname));
    }, $agents)),
    new single_button(
        new moodle_url('/mod/ose/verify_validate.php', $base + ['list' => implode(',', $pairs), 'confirm' => 1,
        'sesskey' => sesskey(), 'returnurl' => $returnurl->out_as_local_url(false)]),
        get_string('verifvalidatebulk', 'mod_ose'),
        'post'
    ),
    new single_button($returnurl, get_string('cancel'), 'get')
);
echo $OUTPUT->footer();
