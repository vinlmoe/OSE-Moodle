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
 * Prolongation du délai d'appel d'un agent par le gestionnaire, motivée et tracée, tant que le
 * délai n'est pas échu : un OSE définitif ne se rouvre pas.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\output\claim_manager;
use mod_ose\local\output\individual;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = required_param('agentid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:manageappeals', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$backurl = ose_get_returnurl(new moodle_url('/mod/ose/claims.php', $base));
$pageurl = new moodle_url('/mod/ose/appeal_extend.php', $base + ['agentid' => $agent->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('appealextend', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

$published = individual::published((int) $campaign->id, (int) $agent->id);
if (!$published || claim_manager::status($agent) !== claim_manager::STATUS_WINDOW) {
    redirect($backurl, get_string('error:individualfinal', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
}
$current = max(time(), (int) $published->claimdue);
$form = new \mod_ose\form\appeal_extend_form(
    new moodle_url($pageurl, ['returnurl' => $backurl->out_as_local_url(false)]),
    ['current' => $current]
);
if ($form->is_cancelled()) {
    redirect($backurl);
}
if ($data = $form->get_data()) {
    claim_manager::extend($campaign, $agent, (int) $data->due, (string) $data->reason, (int) $USER->id);
    $done = (object) ['name' => trim($agent->lastname . ' ' . $agent->firstname),
        'date' => userdate((int) $data->due, get_string('strftimedate', 'langconfig'))];
    redirect($backurl, get_string('appealextended', 'mod_ose', $done), null, \core\output\notification::NOTIFY_SUCCESS);
}
$form->set_data(['due' => $current + 15 * DAYSECS]);

echo ose_page_header($cm, $context, get_string('appealextend', 'mod_ose'));
echo $OUTPUT->heading(s(trim($agent->lastname . ' ' . $agent->firstname)), 3);
echo html_writer::tag('p', get_string('appealextend_help', 'mod_ose', userdate(
    (int) $published->claimdue,
    get_string('strftimedate', 'langconfig')
)));
$form->display();
echo $OUTPUT->footer();
