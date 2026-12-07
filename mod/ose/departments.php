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
 * Départements de la campagne : liste, responsables, nombre d'agents, suppression.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\department_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$pageurl = new moodle_url('/mod/ose/departments.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('departments', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$depts = department_manager::get_all($campaign->id);

if ($delete && isset($depts[$delete])) {
    if ($confirm && confirm_sesskey()) {
        department_manager::delete($campaign, $delete);
        redirect(
            $pageurl,
            get_string('deptdeleted', 'mod_ose', format_string($depts[$delete]->name)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo ose_page_header($cm, $context, get_string('departments', 'mod_ose'));
    echo $OUTPUT->confirm(
        get_string('deptdeleteconfirm', 'mod_ose', format_string($depts[$delete]->name)),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1]),
        $pageurl
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, get_string('departmentsof', 'mod_ose', format_string($campaign->label)));

$returnurl = $pageurl->out_as_local_url(false);
$editurl = new moodle_url('/mod/ose/department_edit.php', ['id' => $cm->id, 'campaignid' => $campaign->id,
    'returnurl' => $returnurl]);
echo html_writer::div(ose_render_actions([get_string('deptadd', 'mod_ose') => $editurl], 'btn btn-secondary mr-1 mb-1'), 'mb-3');

if (!$depts) {
    echo $OUTPUT->notification(get_string('deptnone', 'mod_ose'), 'info');
} else {
    $users = \mod_ose\local\responsibility::user_menu($context);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('department', 'mod_ose'), get_string('campus', 'mod_ose'), get_string('deptheads', 'mod_ose'),
        get_string('agents', 'mod_ose'), get_string('actions')];
    foreach ($depts as $dept) {
        $heads = array_map(static function (int $userid) use ($users): string {
            return $users[$userid] ?? get_string('deptheadgone', 'mod_ose');
        }, department_manager::heads($dept->id));
        $count = agent_manager::count($campaign->id, ['deptid' => $dept->id]);
        $actions = [get_string('edit') => new moodle_url($editurl, ['deptid' => $dept->id])];
        if (!$count) {
            $actions[get_string('delete')] = new moodle_url($pageurl, ['delete' => $dept->id]);
        }
        $table->data[] = [
            format_string($dept->name),
            s($dept->campus),
            $heads ? s(implode(', ', $heads)) : ose_render_status_badge(get_string('deptnohead', 'mod_ose'), 'badge-warning'),
            html_writer::link(new moodle_url('/mod/ose/agents.php', ['id' => $cm->id, 'campaignid' => $campaign->id,
                'deptid' => $dept->id]), $count),
            ose_render_actions($actions),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
