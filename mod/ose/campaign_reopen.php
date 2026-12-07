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
 * Réouverture de la déclaration d'un seul agent pendant la vérification, avec une date limite
 * propre, et liste des réouvertures de la campagne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\reopen_form;
use mod_ose\local\campaign_manager;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_get_campaign($ose, $campaignid);
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/campaign.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
$PAGE->set_url('/mod/ose/campaign_reopen.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('reopendeclaration', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

if ($campaign->state !== campaign_manager::STATE_VERIFICATION) {
    redirect($returnurl, get_string('error:reopenwrongstate', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
}

// Les agents sont ceux qui déclarent dans cette activité.
$agents = [0 => get_string('choosedots')];
$fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
foreach (get_enrolled_users($context, 'mod/ose:declare', 0, 'u.id, ' . $fields, 'u.lastname, u.firstname') as $user) {
    $agents[$user->id] = fullname($user);
}

$form = new reopen_form(null, ['agents' => $agents]);
$form->set_data(['id' => $cm->id, 'campaignid' => $campaign->id, 'returnurl' => $returnurl->out_as_local_url(false),
    'agentid' => $userid]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    campaign_manager::reopen_declaration($campaign->id, (int) $data->agentid, (int) $data->deadline, $data->reason);
    redirect(
        $returnurl,
        get_string('declarationreopened', 'mod_ose', $agents[$data->agentid]),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('reopendeclaration', 'mod_ose'));
echo html_writer::tag('p', get_string('reopendeclaration_desc', 'mod_ose', format_string($campaign->label)));
$form->display();

$reopenings = $DB->get_records('ose_reopening', ['campaignid' => $campaign->id], 'deadline DESC');
if ($reopenings) {
    echo $OUTPUT->heading(get_string('reopenings', 'mod_ose'), 3);
    $users = $DB->get_records_list('user', 'id', array_column($reopenings, 'userid'));
    $now = time();
    $list = new data_list(new moodle_url($PAGE->url, ['returnurl' => $returnurl->out_as_local_url(false)]), [
        'agent' => get_string('agent', 'mod_ose'),
        'deadline' => get_string('reopendeadline', 'mod_ose'),
        'state' => get_string('state', 'mod_ose'),
        'reason' => get_string('reason', 'mod_ose'),
    ], [
        'sort' => 'deadline',
        'dir' => 'DESC',
        'caption' => get_string('reopenings', 'mod_ose'),
        'selects' => ['state' => ['label' => get_string('state', 'mod_ose'), 'options' => [
            '' => get_string('arbitrationstateall', 'mod_ose'),
            'open' => get_string('reopeningopen', 'mod_ose'),
            'expired' => get_string('reopeningexpired', 'mod_ose'),
        ]]],
    ]);
    foreach ($reopenings as $reopening) {
        $name = isset($users[$reopening->userid]) ? fullname($users[$reopening->userid]) : '';
        $open = $reopening->deadline > $now;
        $list->add($reopening, [
            'agent' => $name,
            'deadline' => (int) $reopening->deadline,
            'state' => $open ? 0 : 1,
            'reason' => (string) $reopening->reason,
        ], $name . ' ' . $reopening->reason, ['state' => $open ? 'open' : 'expired']);
    }
    $list->cells(static function ($reopening) use ($users, $now): array {
        $open = $reopening->deadline > $now;
        return [
            'agent' => isset($users[$reopening->userid]) ? fullname($users[$reopening->userid]) : '–',
            'deadline' => userdate($reopening->deadline),
            'state' => ose_render_status_badge(
                get_string($open ? 'reopeningopen' : 'reopeningexpired', 'mod_ose'),
                $open ? 'badge-warning' : 'badge-secondary'
            ),
            'reason' => s($reopening->reason),
        ];
    });
    echo $list->out($OUTPUT);
}

echo $OUTPUT->footer();
