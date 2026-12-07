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
 * Journal du module : qui a fait quoi, et quand. Liste filtrable par campagne et par action, la
 * ligne la plus récente en tête.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\journal;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$page = optional_param('page', 0, PARAM_INT);
$sort = optional_param('tsort', 'date', PARAM_ALPHA);
$dir = optional_param('tdir', 'DESC', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaigns = campaign_manager::get_all($ose->id);
if ($campaignid && !isset($campaigns[$campaignid])) {
    $campaignid = 0;
}

$listurl = new moodle_url('/mod/ose/journal.php', ['id' => $cm->id]);
if ($campaignid) {
    $listurl->param('campaignid', $campaignid);
}
if ($search !== '') {
    $listurl->param('search', $search);
}
// Tri sur une liste blanche ; par défaut, la ligne la plus récente en tête.
$sort = array_key_exists($sort, journal::SORTS) ? $sort : 'date';
$dir = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
$sorturl = new moodle_url($listurl);
$listurl->params(['tsort' => $sort, 'tdir' => $dir]);
$PAGE->set_url($listurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('journal', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, get_string('journal', 'mod_ose'));

$options = [0 => get_string('allcampaigns', 'mod_ose')];
foreach ($campaigns as $campaign) {
    $options[$campaign->id] = format_string($campaign->label);
}
$filters = new list_filters($listurl, ['campaignid'], $search, get_string('journalaction', 'mod_ose'), [
    'campaignid' => ['label' => get_string('campaign', 'mod_ose'), 'options' => $options, 'selected' => $campaignid],
]);
echo $OUTPUT->render($filters);

$total = journal::count($ose->id, $campaignid, $search);
$lines = journal::get($ose->id, $campaignid, $search, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE, $sort, $dir);

if (!$lines) {
    echo $OUTPUT->notification(get_string('journalempty', 'mod_ose'), 'info');
} else {
    $users = $DB->get_records_list('user', 'id', array_unique(array_column($lines, 'userid')));
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        ose_sort_header($sorturl, 'date', get_string('date'), $sort, $dir),
        ose_sort_header($sorturl, 'actor', get_string('journalactor', 'mod_ose'), $sort, $dir),
        ose_sort_header($sorturl, 'campaign', get_string('campaign', 'mod_ose'), $sort, $dir),
        ose_sort_header($sorturl, 'action', get_string('journalaction', 'mod_ose'), $sort, $dir),
        get_string('journaldetail', 'mod_ose'),
    ];
    foreach ($lines as $line) {
        $table->data[] = [
            userdate($line->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            isset($users[$line->userid]) ? fullname($users[$line->userid]) : '–',
            isset($campaigns[$line->campaignid]) ? format_string($campaigns[$line->campaignid]->label) : '–',
            get_string_manager()->string_exists('action_' . $line->action, 'mod_ose')
                ? get_string('action_' . $line->action, 'mod_ose') : s($line->action),
            html_writer::tag('code', s($line->detail)),
        ];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $listurl);
}

echo $OUTPUT->footer();
