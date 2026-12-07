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
use mod_ose\output\data_list;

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
$sourcedefs = sourcedef_manager::get_all($campaign->id);
$current = batch_manager::current_for(array_keys($sourcedefs));

$types = [];
foreach ($sourcedefs as $sourcedef) {
    $types[$sourcedef->sourcetype] = $sourcedef->sourcetype;
}
ksort($types);
// Pas de tri par défaut : la liste garde l'ordre des sources défini par le gestionnaire.
$list = new data_list($pageurl, [
    'type' => get_string('sourcetype', 'mod_ose'),
    'title' => get_string('sourcetitle', 'mod_ose'),
    'depositor' => get_string('sourcedepositor', 'mod_ose'),
    'duedate' => get_string('sourceduedate', 'mod_ose'),
    'mandatory' => get_string('sourcemandatory', 'mod_ose'),
    'actions' => ['label' => get_string('actions'), 'sortable' => false],
], [
    'empty' => get_string('sourcenone', 'mod_ose'),
    'selects' => [
        'sourcetype' => ['label' => get_string('sourcetype', 'mod_ose'), 'options' => ['' => get_string('all')] + $types],
        'mandatory' => ['label' => get_string('sourcemandatory', 'mod_ose'), 'options' => ['' => get_string('all'),
            '1' => get_string('yes'), '0' => get_string('no')]],
    ],
]);
$returnurl = ose_get_returnurl($list->url());
$PAGE->set_url($list->url());
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('adminsourcedefs', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

if ($delete && isset($sourcedefs[$delete])) {
    $name = format_string($sourcedefs[$delete]->title);
    if ($confirm && confirm_sesskey()) {
        try {
            sourcedef_manager::delete($campaign, $sourcedefs[$delete]);
        } catch (moodle_exception $error) {
            redirect($returnurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect($returnurl, get_string('sourcedefdeleted', 'mod_ose', $name), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->confirm(
        get_string('sourcedefdeleteconfirm', 'mod_ose', $name),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1, 'returnurl' => $returnurl->out_as_local_url(false)]),
        $returnurl
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('sourcedefs_help', 'mod_ose'));

$listreturn = $list->returnurl();
$editurl = new moodle_url('/mod/ose/sourcedef_edit.php', $params + ['returnurl' => $listreturn]);
echo html_writer::div(ose_render_actions([
    get_string('sourcedefadd', 'mod_ose') => $editurl,
    get_string('navsources', 'mod_ose') => new moodle_url('/mod/ose/sources.php', $params),
], 'btn btn-secondary mr-1 mb-1'), 'mb-3');

$users = \mod_ose\local\responsibility::user_menu($context);
$depts = department_manager::menu($campaign->id);
foreach ($sourcedefs as $sourcedef) {
    $who = [];
    if ($sourcedef->depositorid) {
        $who[] = $users[$sourcedef->depositorid] ?? get_string('deptheadgone', 'mod_ose');
    }
    if ($sourcedef->deptid) {
        $who[] = get_string('sourcedeptheads', 'mod_ose', $depts[$sourcedef->deptid] ?? '?');
    }
    if (sourcedef_manager::is_self($sourcedef)) {
        $restrictions = sourcedef_manager::format_restrictions(sourcedef_manager::restrictions($sourcedef));
        $who[] = get_string('selfdepositors', 'mod_ose') . ($restrictions !== '' ? ' (' . $restrictions . ')' : '');
    }
    $list->add((object) ['sourcedef' => $sourcedef, 'who' => $who], [
        'type' => $sourcedef->sourcetype,
        'title' => format_string($sourcedef->title),
        'depositor' => implode(', ', $who),
        // Les sources sans échéance viennent après les autres.
        'duedate' => $sourcedef->duedate ? (int) $sourcedef->duedate : PHP_INT_MAX,
        'mandatory' => $sourcedef->mandatory ? 1 : 0,
    ], implode(' ', [$sourcedef->sourcetype, $sourcedef->title, implode(' ', $who)]), [
        'sourcetype' => $sourcedef->sourcetype,
        'mandatory' => $sourcedef->mandatory ? '1' : '0',
    ]);
}
$list->cells(static function (stdClass $row) use ($editurl, $pageurl, $current, $listreturn): array {
    $sourcedef = $row->sourcedef;
    $fromconnector = in_array($sourcedef->sourcetype, \mod_ose\local\source\source_type::connector_codes(), true);
    $actions = [get_string('edit') => new moodle_url($editurl, ['sourcedefid' => $sourcedef->id])];
    if (!isset($current[$sourcedef->id])) {
        $actions[get_string('delete')] = new moodle_url($pageurl, ['delete' => $sourcedef->id, 'returnurl' => $listreturn]);
    }
    return [
        'type' => s($sourcedef->sourcetype),
        'title' => format_string($sourcedef->title),
        'depositor' => $row->who ? s(implode(', ', $row->who)) : ose_render_status_badge(
            get_string($fromconnector ? 'batchorigin_connector' : 'sourcenodepositor', 'mod_ose'),
            $fromconnector ? 'badge-info' : 'badge-warning'
        ),
        'duedate' => $sourcedef->duedate ? ose_format_date($sourcedef->duedate) : '–',
        'mandatory' => get_string($sourcedef->mandatory ? 'yes' : 'no'),
        'actions' => ose_render_actions($actions),
    ];
});
echo $list->out($OUTPUT);

echo $OUTPUT->footer();
