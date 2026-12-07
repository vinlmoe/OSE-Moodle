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
 * Sources attendues d'une campagne : qui dépose quoi, pour quand.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\department_manager;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\sourcedef_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/source_definitions.php', $params);
$title = get_string('sourcedefsof', 'mod_ose', format_string($campaign->label));
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('adminsourcedefs', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$sourcedefs = sourcedef_manager::get_all($campaign->id);
$current = batch_manager::current_for(array_keys($sourcedefs));

if ($delete && isset($sourcedefs[$delete])) {
    $name = format_string($sourcedefs[$delete]->title);
    if ($confirm && confirm_sesskey()) {
        try {
            sourcedef_manager::delete($campaign, $sourcedefs[$delete]);
        } catch (moodle_exception $error) {
            redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect($pageurl, get_string('sourcedefdeleted', 'mod_ose', $name), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->confirm(
        get_string('sourcedefdeleteconfirm', 'mod_ose', $name),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1]),
        $pageurl
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('sourcedefs_help', 'mod_ose'));

$editurl = new moodle_url('/mod/ose/sourcedef_edit.php', $params + ['returnurl' => $pageurl->out_as_local_url(false)]);
echo html_writer::div(ose_render_actions([
    get_string('sourcedefadd', 'mod_ose') => $editurl,
    get_string('navsources', 'mod_ose') => new moodle_url('/mod/ose/sources.php', $params),
], 'btn btn-secondary mr-1 mb-1'), 'mb-3');

if (!$sourcedefs) {
    echo $OUTPUT->notification(get_string('sourcenone', 'mod_ose'), 'info');
} else {
    $users = \mod_ose\local\responsibility::user_menu($context);
    $depts = department_manager::menu($campaign->id);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('sourcetype', 'mod_ose'), get_string('sourcetitle', 'mod_ose'),
        get_string('sourcedepositor', 'mod_ose'), get_string('sourceduedate', 'mod_ose'), get_string('sourcemandatory', 'mod_ose'),
        get_string('actions')];
    foreach ($sourcedefs as $sourcedef) {
        $who = [];
        if ($sourcedef->depositorid) {
            $who[] = $users[$sourcedef->depositorid] ?? get_string('deptheadgone', 'mod_ose');
        }
        if ($sourcedef->deptid) {
            $who[] = get_string('sourcedeptheads', 'mod_ose', $depts[$sourcedef->deptid] ?? '?');
        }
        if (\mod_ose\local\source\sourcedef_manager::is_self($sourcedef)) {
            $restrictions = \mod_ose\local\source\sourcedef_manager::format_restrictions(
                \mod_ose\local\source\sourcedef_manager::restrictions($sourcedef)
            );
            $who[] = get_string('selfdepositors', 'mod_ose') . ($restrictions !== '' ? ' (' . $restrictions . ')' : '');
        }
        $fromconnector = in_array($sourcedef->sourcetype, \mod_ose\local\source\source_type::connector_codes(), true);
        $actions = [get_string('edit') => new moodle_url($editurl, ['sourcedefid' => $sourcedef->id])];
        if (!isset($current[$sourcedef->id])) {
            $actions[get_string('delete')] = new moodle_url($pageurl, ['delete' => $sourcedef->id]);
        }
        $table->data[] = [
            s($sourcedef->sourcetype),
            format_string($sourcedef->title),
            $who ? s(implode(', ', $who)) : ose_render_status_badge(
                get_string($fromconnector ? 'batchorigin_connector' : 'sourcenodepositor', 'mod_ose'),
                $fromconnector ? 'badge-info' : 'badge-warning'
            ),
            $sourcedef->duedate ? ose_format_date($sourcedef->duedate) : '–',
            get_string($sourcedef->mandatory ? 'yes' : 'no'),
            ose_render_actions($actions),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
