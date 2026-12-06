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
 * Ajout ou modification d'une entrée du dossier permanent, à tout moment, quel que soit l'état
 * de la campagne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\record_form;
use mod_ose\local\prefill\settings;
use mod_ose\local\record\record_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$rubricid = required_param('rubric', PARAM_ALPHANUMEXT);
$recordid = optional_param('recordid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$access = record_manager::access($context, $campaign, $agentid, (int) $USER->id);
if (!$access->agent) {
    redirect(new moodle_url('/mod/ose/record.php', $params));
}
$agent = $access->agent;
$settings = new settings((int) $campaign->id);
if (!record_manager::is_permanent($settings, $rubricid)) {
    throw new moodle_exception('error:recordrubric', 'mod_ose');
}
$backurl = new moodle_url('/mod/ose/record.php', $params + ($access->own && !$agentid ? [] : ['agentid' => $agent->id]));
$record = null;
if ($recordid) {
    $record = $DB->get_record('ose_record', ['id' => $recordid, 'oseid' => $ose->id, 'rubric' => $rubricid], '*', MUST_EXIST);
    if (!isset(record_manager::for_person((int) $ose->id, $agent)[$record->id])) {
        throw new moodle_exception('error:recordlocked', 'mod_ose');
    }
    if (!record_manager::can_edit($record, $access->direction)) {
        // Entrée validée : seule la direction la met à jour.
        redirect($backurl, get_string('error:recordlocked', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
}

$pageurl = new moodle_url('/mod/ose/record_edit.php', $params + ['agentid' => $agentid, 'rubric' => $rubricid,
    'recordid' => $recordid]);
$rubric = $settings->rubric($rubricid);
$heading = get_string($record ? 'recordedit' : 'recordadd', 'mod_ose') . ' · ' . format_string($rubric['label']);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . $heading);

$form = new record_form($pageurl, ['settings' => $settings, 'rubric' => $rubricid]);
if ($form->is_cancelled()) {
    redirect($backurl);
}
if ($data = $form->get_data()) {
    [$values, $start, $end] = record_manager::check(
        $settings,
        $rubricid,
        record_form::values($data),
        (int) ($data->startdate ?? 0),
        (int) ($data->enddate ?? 0)
    );
    try {
        record_manager::save(
            $campaign,
            $agent,
            $rubricid,
            $values,
            $start,
            $end,
            (int) $USER->id,
            $access->direction,
            $record,
            $record ? (int) $data->stamp : null
        );
    } catch (moodle_exception $e) {
        redirect($pageurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($backurl, get_string('recordsaved', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$form->set_data($params + ['agentid' => $agentid, 'rubric' => $rubricid, 'recordid' => $recordid,
    'stamp' => $record ? (int) $record->timemodified : 0]
    + ($record ? record_form::defaults($record) : ['startdate' => time(), 'enddate' => 0]));

echo ose_page_header($cm, $context, $heading);
if (!$access->own) {
    echo $OUTPUT->heading(s($agent->lastname . ' ' . $agent->firstname), 3);
}
echo html_writer::tag('p', get_string('recordedit_help', 'mod_ose'));
$form->display();
echo $OUTPUT->footer();
