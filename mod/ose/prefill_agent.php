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
 * Lignes préremplies d'un agent, par rubrique, avec leurs signalements et leur origine.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\prefill\run_context;
use mod_ose\local\prefill\settings;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = required_param('agentid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:prefill', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/prefill_agent.php', $params + ['agentid' => $agent->id]);
$PAGE->set_url($pageurl);
$name = trim($agent->lastname . ' ' . $agent->firstname);
$PAGE->set_title(format_string($ose->name) . ' - ' . $name);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, get_string('prefillagentof', 'mod_ose', s($name)));
echo html_writer::div(ose_render_actions([get_string('prefillback', 'mod_ose') => new moodle_url(
    '/mod/ose/prefill.php',
    $params
)], 'btn btn-secondary mr-1 mb-1'), 'mb-3');

$publication = $DB->get_record('ose_publication', ['campaignid' => $campaign->id, 'agentid' => $agent->id]);
if ($publication) {
    echo $OUTPUT->notification(get_string('prefillagentpublished', 'mod_ose', (object) [
        'date' => ose_format_date((int) $publication->timepublished), 'lines' => (int) $publication->linecount,
        'added' => $DB->count_records('ose_line', ['campaignid' => $campaign->id, 'agentid' => $agent->id,
            'origin' => \mod_ose\local\prefill\publisher::ORIGIN_ESTABLISHMENT]),
    ]), 'info');
}
if (!$agent->included) {
    echo $OUTPUT->notification(get_string('prefillagentexcluded', 'mod_ose', s((string) $agent->exclusionreason)), 'warning');
}

$settings = new settings((int) $campaign->id);
$lines = $DB->get_records('ose_prefill_line', ['campaignid' => $campaign->id, 'agentid' => $agent->id], 'rubric, ref');
if (!$lines) {
    echo $OUTPUT->notification(get_string('prefillagentnoline', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
$byrubric = [];
foreach ($lines as $line) {
    $byrubric[$line->rubric][] = $line;
}
foreach ($settings->rubrics() as $rubricid => $rubric) {
    if (empty($byrubric[$rubricid])) {
        continue;
    }
    echo $OUTPUT->heading(format_string($rubric['label']) . ' (' . count($byrubric[$rubricid]) . ')', 4);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-prefill-lines';
    $table->head = [get_string('prefillref', 'mod_ose')];
    foreach ($rubric['fields'] as $field) {
        $table->head[] = format_string($field['label']);
    }
    $table->head = array_merge($table->head, [get_string('prefilleqtd', 'mod_ose'), get_string('prefillflags', 'mod_ose')]);
    foreach ($byrubric[$rubricid] as $line) {
        $data = (array) json_decode((string) $line->data, true);
        $cells = [s($line->ref)];
        foreach ($rubric['fields'] as $field) {
            $cells[] = s((string) ($data[$field['id']] ?? ''));
        }
        $cells[] = $line->eqtd === null ? '–' : format_float((float) $line->eqtd, 2, true, true);
        $flags = [];
        foreach (run_context::split_flags($line->flags) as $flag) {
            $flags[] = ose_render_status_badge(get_string('prefillflag_' . $flag, 'mod_ose'), 'badge-warning');
        }
        $info = array_filter(array_map('strval', (array) ($data['_info'] ?? [])), 'strlen');
        if ($info) {
            $flags[] = html_writer::span(s(implode(' · ', $info)), 'small text-muted');
        }
        $cells[] = implode(' ', $flags);
        $table->data[] = $cells;
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}
echo $OUTPUT->footer();
