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
use mod_ose\local\declaration\declaration_view;
use mod_ose\output\data_list;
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

// Un responsable peut suivre plusieurs départements : chaque liste a son préfixe de paramètres,
// sauf la première, pour que le cas courant (un seul département) garde des adresses simples.
$first = true;
foreach ($departments as $department) {
    echo $OUTPUT->heading(format_string($department->name), 3);
    $agents = agent_manager::get_list($campaign->id, ['deptid' => $department->id]);
    $agents = array_filter($agents, static function (stdClass $agent) use ($context): bool {
        global $USER;

        return agent_manager::can_view($context, $agent, (int) $USER->id);
    });
    if (!$agents) {
        echo $OUTPUT->notification(get_string('mydepartmentempty', 'mod_ose'), 'info');
        continue;
    }
    $prefix = $first ? '' : 'd' . $department->id;
    $first = false;

    // Les déclarations du département, en lecture seule.
    echo $OUTPUT->heading(get_string('mydepartmentdeclarations', 'mod_ose'), 4);
    echo declaration_view::declarations_list($pageurl, $cm, $campaign, $agents, null, ['prefix' => $prefix])->out($OUTPUT);

    $statuses = [];
    foreach ($agents as $agent) {
        if ((string) $agent->status !== '') {
            $statuses[$agent->status] = $agent->status;
        }
    }
    ksort($statuses);
    $list = new data_list($pageurl, [
        'name' => get_string('agent', 'mod_ose'),
        'status' => get_string('agentstatus', 'mod_ose'),
        'corps' => get_string('agentcorps', 'mod_ose'),
        'discipline' => get_string('agentdiscipline', 'mod_ose'),
        'quota' => get_string('agentquota', 'mod_ose'),
        'included' => get_string('agentincluded', 'mod_ose'),
    ], [
        'prefix' => $prefix . 'a',
        'caption' => get_string('mydepartmentagents', 'mod_ose'),
        'search' => get_string('agentsearch', 'mod_ose'),
        'selects' => [
            'status' => ['label' => get_string('agentstatus', 'mod_ose'), 'options' => ['' => get_string('all')] + $statuses],
            'included' => ['label' => get_string('agentincluded', 'mod_ose'), 'options' => ['' => get_string('all'),
                '1' => get_string('includedyes', 'mod_ose'), '0' => get_string('includedno', 'mod_ose')]],
        ],
    ]);
    foreach ($agents as $agent) {
        $agent = agent_manager::for_reader($context, $agent, $USER->id);
        $name = $agent->lastname . ' ' . $agent->firstname;
        $list->add($agent, [
            'name' => $name,
            'status' => (string) $agent->status,
            'corps' => (string) $agent->corps,
            'discipline' => (string) $agent->discipline,
            'quota' => (float) $agent->quota,
            'included' => (int) $agent->included,
        ], implode(' ', [$name, $agent->status, $agent->corps, $agent->discipline]), [
            'status' => (string) $agent->status,
            'included' => $agent->included ? '1' : '0',
        ]);
    }
    $list->cells(static function (stdClass $agent): array {
        return [
            'name' => s($agent->lastname . ' ' . $agent->firstname),
            'status' => s($agent->status),
            'corps' => s($agent->corps),
            'discipline' => s($agent->discipline),
            'quota' => format_float($agent->quota, 2, true, true) . ' %',
            'included' => $agent->included ? ose_render_status_badge(get_string('includedyes', 'mod_ose'), 'badge-success')
                : ose_render_status_badge(get_string('includedno', 'mod_ose'), 'badge-secondary'),
        ];
    });
    echo $OUTPUT->heading(get_string('mydepartmentagents', 'mod_ose'), 4);
    echo $list->out($OUTPUT);
}

echo $OUTPUT->footer();
