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

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$control = required_param('control', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);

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
$pageurl = new moodle_url('/mod/ose/prefill_cases.php', $params + ['control' => $control]);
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

[$count, $rows] = (new controls($campaign))->cases($control, null, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE);
if (!$count) {
    echo $OUTPUT->notification(get_string('prefillnocase', 'mod_ose'), 'success');
    echo $OUTPUT->footer();
    die();
}
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$columns = array_values(array_diff(array_keys(reset($rows)), ['agentid']));
foreach ($columns as $column) {
    $table->head[] = get_string('prefillcolumn_' . $column, 'mod_ose');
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
