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
 * « Mon département » : le responsable d'un département lit les fiches des agents de ce
 * département, et d'aucun autre. Lecture seule, sans les données d'absence.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\responsibility;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:viewdepartment', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$pageurl = new moodle_url('/mod/ose/department.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('navdepartment', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

// La capacité est donnée à tous les agents : c'est la désignation comme responsable qui ouvre la page.
$departments = responsibility::departments_headed($campaign->id, $USER->id);
if (!$departments) {
    throw new required_capability_exception($context, 'mod/ose:viewdepartment', 'nopermissions', '');
}

echo ose_page_header($cm, $context, get_string('mydepartmentof', 'mod_ose', format_string($campaign->label)));
echo html_writer::tag('p', get_string('mydepartment_help', 'mod_ose'));

foreach ($departments as $department) {
    echo $OUTPUT->heading(format_string($department->name), 3);
    $agents = agent_manager::get_list($campaign->id, ['deptid' => $department->id]);
    if (!$agents) {
        echo $OUTPUT->notification(get_string('mydepartmentempty', 'mod_ose'), 'info');
        continue;
    }
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('agent', 'mod_ose'), get_string('agentstatus', 'mod_ose'), get_string('agentcorps', 'mod_ose'),
        get_string('agentdiscipline', 'mod_ose'), get_string('agentquota', 'mod_ose'), get_string('agentincluded', 'mod_ose')];
    foreach ($agents as $agent) {
        if (!agent_manager::can_view($context, $agent, $USER->id)) {
            continue;
        }
        $agent = agent_manager::for_reader($context, $agent, $USER->id);
        $table->data[] = [
            s($agent->lastname . ' ' . $agent->firstname),
            s($agent->status),
            s($agent->corps),
            s($agent->discipline),
            format_float($agent->quota, 2, true, true) . ' %',
            $agent->included ? ose_render_status_badge(get_string('includedyes', 'mod_ose'), 'badge-success')
                : ose_render_status_badge(get_string('includedno', 'mod_ose'), 'badge-secondary'),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
