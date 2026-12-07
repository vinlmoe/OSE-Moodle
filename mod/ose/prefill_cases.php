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
 * Cas d'un contrôle du préremplissage, page par page.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\prefill\controls;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$control = required_param('control', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$sort = optional_param('tsort', '', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:prefill', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
if (!in_array($control, controls::IDS, true)) {
    throw new moodle_exception('invalidparameter', 'debug');
}
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$baseurl = new moodle_url('/mod/ose/prefill_cases.php', $params + ['control' => $control]);
// Tri sur les seules colonnes que controls sait trier en SQL ; sans tri, l'ordre par défaut du contrôle.
$family = controls::case_family($control);
$sort = isset(controls::CASE_SORTS[$family][$sort]) ? $sort : '';
$dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
$sorturl = new moodle_url($baseurl, $search !== '' ? ['search' => $search] : []);
$pageurl = new moodle_url($sorturl, $sort !== '' ? ['tsort' => $sort, 'tdir' => $dir] : []);
$PAGE->set_url($pageurl);
$label = get_string('prefillcontrol:' . $control, 'mod_ose');
$PAGE->set_title(format_string($ose->name) . ' - ' . $label);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, $label);
$links = [get_string('prefillback', 'mod_ose') => new moodle_url('/mod/ose/prefill.php', $params)];
if ($control === 'unmatched') {
    $links[get_string('names', 'mod_ose')] = new moodle_url('/mod/ose/names.php', $params);
} else if (in_array($control, ['lowactivity', 'proposals'], true)) {
    $links[get_string('prefillproposals', 'mod_ose')] = new moodle_url('/mod/ose/prefill_proposals.php', $params);
} else if (in_array($control, ['nodept', 'noemail', 'nostatus'], true)) {
    $links[get_string('agents', 'mod_ose')] = new moodle_url('/mod/ose/agents.php', $params);
}
echo html_writer::div(ose_render_actions($links, 'btn btn-secondary mr-1 mb-1'), 'mb-3');
echo html_writer::tag('p', get_string('prefillcontrol:' . $control . '_help', 'mod_ose'));

$checks = new controls($campaign);
[$count, $rows] = $checks->cases($control, null, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE, false, $search, $sort, $dir);
if (!$count && $search === '') {
    echo $OUTPUT->notification(get_string('prefillnocase', 'mod_ose'), 'success');
    echo $OUTPUT->footer();
    die();
}
$filters = new list_filters($pageurl, [], $search, get_string('listsearch', 'mod_ose'));
echo $OUTPUT->render($filters);
if (!$count) {
    echo $OUTPUT->notification(get_string('listnomatch', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$columns = controls::CASE_COLUMNS[$family];
foreach ($columns as $column) {
    $label = get_string('prefillcolumn_' . $column, 'mod_ose');
    $table->head[] = isset(controls::CASE_SORTS[$family][$column])
        ? ose_sort_header($sorturl, $column, $label, $sort, $dir) : $label;
}
foreach ($rows as $row) {
    $cells = [];
    foreach ($columns as $column) {
        $cell = s((string) $row[$column]);
        if ($column === 'agent' && !empty($row['agentid'])) {
            $cell = html_writer::link(
                new moodle_url('/mod/ose/prefill_agent.php', $params + ['agentid' => $row['agentid']]),
                $cell
            );
        }
        $cells[] = $cell;
    }
    $table->data[] = $cells;
}
echo html_writer::table($table);
echo $OUTPUT->paging_bar($count, $page, OSE_LIST_PERPAGE, $pageurl);
echo $OUTPUT->footer();
