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
 * Publication des initiales : choix du périmètre (tous, un département, un agent), puis page de
 * confirmation qui donne le nombre d'agents, le nombre de lignes et le courriel tel qu'il partira.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\department_manager;
use mod_ose\local\notification\mailer;
use mod_ose\local\prefill\publisher;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$scope = optional_param('scope', '', PARAM_ALPHA);
$deptid = optional_param('deptid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:prefill', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
// La page d'origine suit le choix du périmètre puis la confirmation : annuler ou publier y ramène.
$backurl = ose_get_returnurl(new moodle_url('/mod/ose/prefill.php', $params));
$pageurl = new moodle_url('/mod/ose/prefill_publish.php', $params + ['returnurl' => $backurl->out_as_local_url(false)]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('prefillpublish', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$scope = in_array($scope, publisher::SCOPES, true) ? $scope : '';
$targetid = $scope === publisher::SCOPE_DEPT ? $deptid : ($scope === publisher::SCOPE_AGENT ? $agentid : 0);

if ($scope !== '' && $confirm) {
    require_sesskey();
    $result = publisher::publish($campaign, $scope, $targetid);
    redirect($backurl, get_string('prefillpublished', 'mod_ose', $result), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('prefillpublishof', 'mod_ose', format_string($campaign->label)));

if ($scope === '') {
    // Choix du périmètre.
    $targets = publisher::targets((int) $campaign->id, publisher::SCOPE_ALL);
    $agents = [];
    foreach ($targets as $agent) {
        $agents[$agent->id] = trim($agent->lastname . ' ' . $agent->firstname);
    }
    $depts = department_manager::menu((int) $campaign->id);
    echo html_writer::tag('p', get_string('prefillpublish_help', 'mod_ose'));
    $radio = static function (string $value, string $label, string $extra = '') use ($scope): string {
        $input = html_writer::empty_tag('input', ['type' => 'radio', 'name' => 'scope', 'value' => $value,
            'id' => 'ose-scope-' . $value, 'class' => 'form-check-input'] + ($value === publisher::SCOPE_AGENT
            ? ['checked' => 'checked'] : []));
        return html_writer::div($input . html_writer::label(
            $label,
            'ose-scope-' . $value,
            true,
            ['class' => 'form-check-label mr-2']
        ) . $extra, 'form-check mb-2');
    };
    $form = html_writer::input_hidden_params($pageurl);
    $form .= $radio(
        publisher::SCOPE_AGENT,
        get_string('prefillscope_agent', 'mod_ose'),
        html_writer::select($agents, 'agentid', '', ['' => 'choosedots'], ['class' => 'custom-select',
        'aria-label' => get_string(
            'prefillscope_agent',
            'mod_ose'
        )])
    );
    $form .= $radio(
        publisher::SCOPE_DEPT,
        get_string('prefillscope_dept', 'mod_ose'),
        html_writer::select($depts, 'deptid', '', ['' => 'choosedots'], ['class' => 'custom-select',
        'aria-label' => get_string(
            'prefillscope_dept',
            'mod_ose'
        )])
    );
    $form .= $radio(publisher::SCOPE_ALL, get_string('prefillscope_all', 'mod_ose', count($agents)));
    $form .= html_writer::tag('button', get_string('continue'), ['type' => 'submit', 'class' => 'btn btn-primary mr-1']);
    $form .= html_writer::link($backurl, get_string('cancel'), ['class' => 'btn btn-secondary']);
    echo html_writer::tag('form', $form, ['method' => 'get', 'action' => $pageurl->out_omit_querystring()]);
    echo $OUTPUT->footer();
    die();
}

// Confirmation : périmètre, agents, lignes, courriel tel qu'il partira.
$preview = publisher::preview($campaign, $scope, $targetid);
if ($scope === publisher::SCOPE_DEPT) {
    $scopelabel = get_string('prefillscopeis_dept', 'mod_ose', s((string) $DB->get_field(
        'ose_dept',
        'name',
        ['id' => $deptid, 'campaignid' => $campaign->id]
    )));
} else if ($scope === publisher::SCOPE_AGENT) {
    $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], 'id, lastname, firstname');
    $scopelabel = get_string('prefillscopeis_agent', 'mod_ose', $agent ? s(trim($agent->lastname . ' ' . $agent->firstname)) : '');
} else {
    $scopelabel = get_string('prefillscopeis_all', 'mod_ose');
}
echo html_writer::tag('p', $scopelabel);
echo html_writer::tag('p', get_string('prefillpublishcount', 'mod_ose', (object) ['agents' => count($preview->agents),
    'lines' => $preview->lines]));
if ($preview->errors) {
    echo $OUTPUT->notification(get_string('prefillpublishrefused', 'mod_ose') . html_writer::alist(array_map(
        's',
        $preview->errors
    )), 'error');
    if ($preview->recipients) {
        echo html_writer::alist(array_map('s', array_values($preview->recipients)));
    }
    echo html_writer::link($backurl, get_string('prefillback', 'mod_ose'), ['class' => 'btn btn-secondary']);
    echo $OUTPUT->footer();
    die();
}

$first = reset($preview->agents);
$user = $first->userid ? $DB->get_record('user', ['id' => $first->userid]) : null;
if ($user) {
    $notification = (object) ['oseid' => $ose->id, 'campaignid' => $campaign->id, 'type' => mailer::TYPE_PUBLISHED,
        'sourcedefid' => 0, 'refkey' => $first->id, 'userid' => $user->id];
    [$subject, $body] = mailer::render($notification, $campaign, $user, $cm);
    echo $OUTPUT->heading(get_string('prefillmailpreview', 'mod_ose', s(fullname($user))), 4);
    echo html_writer::div(html_writer::tag('strong', s($subject)) . html_writer::tag(
        'pre',
        s($body),
        ['class' => 'ose-mail-preview mt-2']
    ), 'border rounded p-3 mb-3 bg-light');
}
echo $OUTPUT->confirm(
    get_string('prefillpublishconfirm', 'mod_ose', count($preview->agents)),
    new moodle_url($pageurl, ['scope' => $scope, 'deptid' => $deptid, 'agentid' => $agentid, 'confirm' => 1]),
    $backurl
);
echo $OUTPUT->footer();
