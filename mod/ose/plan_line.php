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
 * Ajout ou modification d'une ligne du prévisionnel amont par l'enseignant.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\plan_line_form;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\plan\plan_manager;
use mod_ose\local\prefill\settings;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$lineid = optional_param('lineid', 0, PARAM_INT);
$rubricid = optional_param('rubric', '', PARAM_ALPHANUMEXT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:declare', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = \mod_ose\local\agent_manager::get_for_user((int) $campaign->id, (int) $USER->id);
if (!$agent) {
    throw new moodle_exception('error:noagent', 'mod_ose');
}
$line = null;
if ($lineid) {
    $line = $DB->get_record(
        'ose_plan_line',
        ['id' => $lineid, 'campaignid' => $campaign->id, 'agentid' => $agent->id],
        '*',
        MUST_EXIST
    );
    $rubricid = (string) $line->rubric;
}
$settings = new settings((int) $campaign->id);
$rules = new line_rules($settings);
$rubric = $settings->rubric($rubricid);
if (!$rubric || !plan_manager::editable($campaign, plan_manager::plan((int) $campaign->id, (int) $agent->id, false))) {
    throw new moodle_exception('error:plannotopen', 'mod_ose');
}
if (!plan_manager::allowed($campaign, $line ? 'edit' : 'add', $rubricid, $line)) {
    throw new moodle_exception('error:plannotallowed', 'mod_ose');
}

$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = new moodle_url('/mod/ose/plan.php', $params);
$pageurl = new moodle_url('/mod/ose/plan_line.php', $params + ($line ? ['lineid' => $line->id] : ['rubric' => $rubricid]));
$title = get_string($line ? 'planedittitle' : 'planaddtitle', 'mod_ose', format_string($rubric['label']));
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$form = new plan_line_form($pageurl, ['rules' => $rules, 'rubric' => $rubricid]);
$form->set_data($params + ['lineid' => $lineid, 'rubric' => $rubricid, 'stamp' => $line ? plan_manager::stamp($line) : '']
    + ($line ? plan_line_form::defaults((array) json_decode((string) $line->data, true)) : []));
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $values = plan_line_form::values($data);
    try {
        [$saved, $errors] = $line ? plan_manager::update($campaign, $line, $rules, $values, (string) $data->stamp)
            : plan_manager::add($campaign, $agent, $rules, $rubricid, $values);
    } catch (moodle_exception $e) {
        redirect($returnurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    if ($saved) {
        redirect($returnurl, get_string('planlinesaved', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    \core\notification::error(implode(' ', $errors));
}

echo ose_page_header($cm, $context, $title);
if ($line && $line->origin === plan_manager::ORIGIN_ADMIN) {
    echo $OUTPUT->notification(get_string('planeditadmin_help', 'mod_ose'), 'info', false);
}
$form->display();
echo $OUTPUT->footer();
