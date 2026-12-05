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
 * Comparatif du prévisionnel amont et du préremplissage : par agent, les lignes prévues
 * retrouvées dans une source, les lignes prévues non retrouvées (préremplies d'origine
 * « prévisionnel »), les lignes de source des mêmes rubriques qui n'étaient pas prévues.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\declaration\line_rules;
use mod_ose\local\plan\plan_manager;
use mod_ose\local\plan\plan_matcher;
use mod_ose\local\prefill\generator;
use mod_ose\local\prefill\settings;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:prefill', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/plan_compare.php', $params);
$title = get_string('plancompare', 'mod_ose');
$PAGE->set_url(new moodle_url($pageurl, array_filter(['agentid' => $agentid])));
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$settings = new settings((int) $campaign->id);
$rules = new line_rules($settings);
$matcher = new plan_matcher($rules);

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('plancompare_help', 'mod_ose'));
$run = generator::latest_done((int) $campaign->id);
if (!plan_manager::in_force($campaign) || !$run) {
    echo $OUTPUT->notification(get_string('plancomparenone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}

$planlines = plan_manager::retained((int) $campaign->id, $agentid ? [$agentid] : null);
$byagent = [];
$rubrics = [];
foreach ($planlines as $line) {
    $byagent[$line->agentid][] = $line;
    $rubrics[$line->rubric] = true;
}
$prefilled = [];
if ($byagent && $rubrics) {
    [$agentsql, $agentparams] = $DB->get_in_or_equal(array_keys($byagent), SQL_PARAMS_NAMED, 'a');
    [$rubricsql, $rubricparams] = $DB->get_in_or_equal(array_keys($rubrics), SQL_PARAMS_NAMED, 'r');
    $rs = $DB->get_recordset_select(
        'ose_prefill_line',
        "campaignid = :campaignid AND runid = :runid AND origin = :origin AND agentid $agentsql AND rubric $rubricsql",
        $agentparams + $rubricparams + ['campaignid' => $campaign->id, 'runid' => $run->id, 'origin' => generator::ORIGIN_SOURCE],
        'id',
        'id, agentid, rubric, ref, data'
    );
    foreach ($rs as $line) {
        $prefilled[$line->agentid][] = $line;
    }
    $rs->close();
}
$agents = [];
if ($byagent) {
    $agents = $DB->get_records_list('ose_agent', 'id', array_keys($byagent), 'lastname, firstname', 'id, lastname, firstname');
}

if (!$agentid) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('agent', 'mod_ose'), get_string('planfound', 'mod_ose'), get_string('plannotfound', 'mod_ose'),
        get_string('planunplanned', 'mod_ose'), get_string('actions')];
    foreach ($agents as $agent) {
        $result = $matcher->compare($byagent[$agent->id], $prefilled[$agent->id] ?? []);
        $found = count(array_filter($result['planned'], static function (array $item): bool {
            return (bool) $item['matches'];
        }));
        $table->data[] = [
            s($agent->lastname . ' ' . $agent->firstname),
            $found,
            count($result['planned']) - $found,
            count($result['unplanned']),
            ose_render_actions([get_string('plancomparedetail', 'mod_ose') => new moodle_url($pageurl, ['agentid' => $agent->id])]),
        ];
    }
    echo $table->data ? html_writer::table($table) : $OUTPUT->notification(get_string('planempty', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}

$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
echo $OUTPUT->heading(s($agent->lastname . ' ' . $agent->firstname), 3);
$result = $matcher->compare($byagent[$agentid] ?? [], $prefilled[$agentid] ?? []);
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('rubric', 'mod_ose'), get_string('planplannedline', 'mod_ose'), get_string('planvolume', 'mod_ose'),
    get_string('planprefilledvolume', 'mod_ose'), get_string('status')];
foreach ($result['planned'] as $item) {
    $rubricid = (string) $item['line']->rubric;
    $matched = array_map(static function (stdClass $line): array {
        return (array) json_decode((string) $line->data, true);
    }, $item['matches']);
    $planned = $matcher->volume($rubricid, [$item['data']]);
    $volume = $item['matches'] ? $matcher->volume($rubricid, $matched) : null;
    $table->data[] = [
        format_string($settings->rubric($rubricid)['label'] ?? $rubricid),
        s(plan_compare_summary($matcher, $rubricid, $item['data'])),
        $planned === null ? '–' : format_float($planned, 2),
        $volume === null ? '–' : format_float($volume, 2) . ' (' . count($item['matches']) . ')',
        $item['matches'] ? ose_render_status_badge(get_string('planfound', 'mod_ose'), 'badge-success')
            : ose_render_status_badge(get_string('plannotfound', 'mod_ose'), 'badge-warning'),
    ];
}
foreach ($result['unplanned'] as $line) {
    $data = (array) json_decode((string) $line->data, true);
    $volume = $matcher->volume((string) $line->rubric, [$data]);
    $table->data[] = [
        format_string($settings->rubric($line->rubric)['label'] ?? $line->rubric),
        s($line->ref . ' · ' . plan_compare_summary($matcher, (string) $line->rubric, $data)),
        '–',
        $volume === null ? '–' : format_float($volume, 2),
        ose_render_status_badge(get_string('planunplanned', 'mod_ose'), 'badge-info'),
    ];
}
echo html_writer::div(html_writer::table($table), 'table-responsive', ['tabindex' => 0, 'role' => 'region',
    'aria-label' => get_string('plancompare', 'mod_ose')]);
echo html_writer::div(ose_render_actions([get_string('back') => $pageurl], 'btn btn-secondary'), 'mt-3');
echo $OUTPUT->footer();

/**
 * Résumé d'une ligne : ses champs d'identification renseignés.
 *
 * @param plan_matcher $matcher Appariement.
 * @param string $rubricid Rubrique.
 * @param array $data Champs.
 * @return string
 */
function plan_compare_summary(plan_matcher $matcher, string $rubricid, array $data): string {
    $parts = [];
    foreach ($matcher->idfields($rubricid) as $fieldid) {
        if (trim((string) ($data[$fieldid] ?? '')) !== '') {
            $parts[] = trim((string) $data[$fieldid]);
        }
    }
    return implode(' · ', $parts);
}
