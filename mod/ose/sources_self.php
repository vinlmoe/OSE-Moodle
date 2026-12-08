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
 * Saisies par l'enseignant d'une source : un lot par enseignant, son état et son rapport.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\sourcedef_manager;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$sourcedefid = required_param('sourcedefid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$sourcedef = sourcedef_manager::get($sourcedefid, $campaign->id);
if (!sourcedef_manager::is_self($sourcedef)) {
    throw new moodle_exception('error:notselfsource', 'mod_ose');
}
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$title = get_string('selfbatchesof', 'mod_ose', format_string($sourcedef->title));
// États d'un lot en vigueur, tels que la liste des sources les nomme.
$stateoptions = ['' => get_string('all')];
foreach (
    [batch_manager::STATE_SUBMITTED, batch_manager::STATE_CHECKED, batch_manager::STATE_ACCEPTED,
        batch_manager::STATE_REJECTED] as $state
) {
    $stateoptions[$state] = get_string('sourcestatus_' . $state, 'mod_ose');
}
$pageurl = new moodle_url('/mod/ose/sources_self.php', $params + ['sourcedefid' => $sourcedef->id]);
$list = new data_list($pageurl, [
    'teacher' => get_string('selfteacher', 'mod_ose'),
    'status' => get_string('status'),
    'lines' => get_string('batchcount_lines', 'mod_ose'),
    'anomaly' => get_string('batchcount_anomaly', 'mod_ose'),
    'date' => get_string('date'),
    'actions' => ['label' => get_string('actions'), 'sortable' => false],
], [
    'empty' => get_string('selfnobatch', 'mod_ose'),
    'selects' => [
        'status' => ['label' => get_string('status'), 'options' => $stateoptions],
    ],
]);
$PAGE->set_url($list->url());
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$batches = batch_manager::current_batches([$sourcedef->id]);
$reports = $batches ? $DB->get_records_list('ose_source_batch', 'id', array_column($batches, 'id'), '', 'id, report') : [];
$users = $batches ? $DB->get_records_list('user', 'id', array_unique(array_map('intval', array_column($batches, 'userid')))) : [];
// À contrôler d'abord.
usort($batches, static function (stdClass $a, stdClass $b): int {
    return [$a->state !== batch_manager::STATE_CHECKED, $a->id] <=> [$b->state !== batch_manager::STATE_CHECKED, $b->id];
});

echo ose_page_header($cm, $context, $title);
$restrictions = sourcedef_manager::format_restrictions(sourcedef_manager::restrictions($sourcedef));
$restrictiontext = $restrictions ?: get_string('selfnorestriction', 'mod_ose');
echo html_writer::tag('p', get_string('selfrestrictionsare', 'mod_ose', s($restrictiontext)));
$listreturn = $list->returnurl();
foreach ($batches as $batch) {
    $summary = (array) json_decode((string) ($reports[$batch->id]->report ?? ''), true);
    $user = $users[$batch->userid] ?? null;
    $name = $user ? fullname($user) : '';
    $list->add((object) ['batch' => $batch, 'summary' => $summary, 'name' => $name], [
        'teacher' => $name,
        'status' => $stateoptions[$batch->state] ?? $batch->state,
        'lines' => (int) ($summary['lines'] ?? -1),
        'anomaly' => (int) ($summary[analyser::STATUS_ANOMALY] ?? -1),
        'date' => (int) $batch->timedecided,
    ], $name, ['status' => $batch->state]);
}
$list->cells(static function (stdClass $row) use ($params, $listreturn): array {
    $key = $row->batch->state === batch_manager::STATE_CHECKED ? 'batchcontrol' : 'depositreport';
    return [
        'teacher' => $row->name !== '' ? s($row->name) : '–',
        'status' => ose_source_status_badge($row->batch->state),
        'lines' => $row->summary['lines'] ?? '–',
        'anomaly' => $row->summary[analyser::STATUS_ANOMALY] ?? '–',
        'date' => $row->batch->timedecided ? ose_format_date((int) $row->batch->timedecided) : '–',
        'actions' => ose_render_actions([get_string($key, 'mod_ose') => new moodle_url('/mod/ose/batch.php', $params + [
            'batchid' => $row->batch->id, 'returnurl' => $listreturn])]),
    ];
});
echo $list->out($OUTPUT);
echo html_writer::div(ose_render_actions(
    [get_string('back') => new moodle_url('/mod/ose/sources.php', $params)],
    'btn btn-secondary'
), 'mt-3');
echo $OUTPUT->footer();
