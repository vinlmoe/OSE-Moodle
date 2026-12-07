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
use mod_ose\output\data_list;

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
$returnurl = ose_get_returnurl($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('departments', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$depts = department_manager::get_all($campaign->id);

if ($delete && isset($depts[$delete])) {
    if ($confirm && confirm_sesskey()) {
        department_manager::delete($campaign, $delete);
        redirect(
            $returnurl,
            get_string('deptdeleted', 'mod_ose', format_string($depts[$delete]->name)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo ose_page_header($cm, $context, get_string('departments', 'mod_ose'));
    echo $OUTPUT->confirm(
        get_string('deptdeleteconfirm', 'mod_ose', format_string($depts[$delete]->name)),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1, 'returnurl' => $returnurl->out_as_local_url(false)]),
        $returnurl
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, get_string('departmentsof', 'mod_ose', format_string($campaign->label)));

$editurl = new moodle_url('/mod/ose/department_edit.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$addurl = new moodle_url($editurl, ['returnurl' => $pageurl->out_as_local_url(false)]);
echo html_writer::div(ose_render_actions([get_string('deptadd', 'mod_ose') => $addurl], 'btn btn-secondary mr-1 mb-1'), 'mb-3');

if (!$depts) {
    echo $OUTPUT->notification(get_string('deptnone', 'mod_ose'), 'info');
} else {
    $users = \mod_ose\local\responsibility::user_menu($context);
    $campuses = [];
    foreach ($depts as $dept) {
        if ((string) $dept->campus !== '') {
            $campuses[$dept->campus] = s($dept->campus);
        }
    }
    \core_collator::asort($campuses);
    // Sans tri demandé, les départements restent dans l'ordre de department_manager (ordre de tri saisi).
    $list = new data_list($pageurl, [
        'department' => get_string('department', 'mod_ose'),
        'campus' => get_string('campus', 'mod_ose'),
        'heads' => get_string('deptheads', 'mod_ose'),
        'agents' => get_string('agents', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], [
        'caption' => get_string('departmentsof', 'mod_ose', format_string($campaign->label)),
        'selects' => ['campus' => ['label' => get_string('campus', 'mod_ose'),
            'options' => ['' => get_string('allcampuses', 'mod_ose')] + $campuses]],
    ]);
    foreach ($depts as $dept) {
        $heads = array_map(static function (int $userid) use ($users): string {
            return $users[$userid] ?? get_string('deptheadgone', 'mod_ose');
        }, department_manager::heads($dept->id));
        $item = (object) ['dept' => $dept, 'heads' => $heads,
            'count' => agent_manager::count($campaign->id, ['deptid' => $dept->id])];
        $name = format_string($dept->name);
        $list->add($item, [
            'department' => $name,
            'campus' => (string) $dept->campus,
            'heads' => implode(', ', $heads),
            'agents' => $item->count,
        ], $name . ' ' . $dept->campus . ' ' . implode(' ', $heads), ['campus' => (string) $dept->campus]);
    }
    $listreturn = $list->returnurl();
    $list->cells(static function ($item) use ($cm, $campaign, $editurl, $pageurl, $listreturn): array {
        $dept = $item->dept;
        $actions = [get_string('edit') => new moodle_url($editurl, ['deptid' => $dept->id, 'returnurl' => $listreturn])];
        if (!$item->count) {
            $actions[get_string('delete')] = new moodle_url($pageurl, ['delete' => $dept->id, 'returnurl' => $listreturn]);
        }
        return [
            'department' => format_string($dept->name),
            'campus' => s($dept->campus),
            'heads' => $item->heads ? s(implode(', ', $item->heads))
                : ose_render_status_badge(get_string('deptnohead', 'mod_ose'), 'badge-warning'),
            'agents' => html_writer::link(new moodle_url('/mod/ose/agents.php', ['id' => $cm->id,
                'campaignid' => $campaign->id, 'deptid' => $dept->id]), $item->count),
            'actions' => ose_render_actions($actions),
        ];
    });
    echo $list->out($OUTPUT);
}

echo $OUTPUT->footer();
