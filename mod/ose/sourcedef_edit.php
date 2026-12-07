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
 * Création ou modification d'une source attendue.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\sourcedef_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\department_manager;
use mod_ose\local\source\source_type;
use mod_ose\local\source\sourcedef_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$sourcedefid = optional_param('sourcedefid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$sourcedef = $sourcedefid ? sourcedef_manager::get($sourcedefid, $campaign->id) : null;
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/source_definitions.php', $params));
$title = get_string($sourcedef ? 'sourcedefedit' : 'sourcedefadd', 'mod_ose');
$pageurl = new moodle_url('/mod/ose/sourcedef_edit.php', $params + ['sourcedefid' => $sourcedefid,
    'returnurl' => $returnurl->out_as_local_url(false)]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

campaign_manager::require_not_closed($campaign);

// Une source alimentée par un connecteur garde son type : il n'est pas proposé pour les autres.
$types = source_type::menu();
$fromconnector = $sourcedef && !isset($types[$sourcedef->sourcetype]);
if ($fromconnector) {
    $types = [$sourcedef->sourcetype => $sourcedef->sourcetype . ' - '
        . get_string('sourcetype:' . strtolower($sourcedef->sourcetype), 'mod_ose')];
}
$users = \mod_ose\local\responsibility::user_menu($context);
$form = new sourcedef_form($pageurl, ['types' => $types, 'connector' => $fromconnector, 'users' => $users,
    'depts' => department_manager::menu($campaign->id)]);
if ($sourcedef) {
    $form->set_data(['sourcetype' => $sourcedef->sourcetype, 'title' => $sourcedef->title,
        'depositorid' => (int) $sourcedef->depositorid, 'deptid' => (int) $sourcedef->deptid, 'duedate' => $sourcedef->duedate,
        'mandatory' => $sourcedef->mandatory, 'sortorder' => $sourcedef->sortorder,
        'selfdeposit' => (int) $sourcedef->selfdeposit,
        'restrictions' => sourcedef_manager::format_restrictions(sourcedef_manager::restrictions($sourcedef)),
        'instructions' => (string) ($sourcedef->instructions ?? '')]);
} else {
    $form->set_data(['duedate' => $campaign->sourcesdue]);
}

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $data->id = $sourcedefid;
    try {
        sourcedef_manager::save($campaign, $data);
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect(
        $returnurl,
        get_string('sourcedefsaved', 'mod_ose', s($data->title)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, $title);
$form->display();
echo $OUTPUT->footer();
