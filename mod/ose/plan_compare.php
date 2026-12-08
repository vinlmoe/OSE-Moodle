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
use mod_ose\output\data_list;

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
    $list = new data_list($pageurl, [
        'agent' => get_string('agent', 'mod_ose'),
        'found' => get_string('planfound', 'mod_ose'),
        'notfound' => get_string('plannotfound', 'mod_ose'),
        'unplanned' => get_string('planunplanned', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], [
        'search' => get_string('agentsearch', 'mod_ose'),
        'empty' => get_string('planempty', 'mod_ose'),
        'caption' => get_string('plancompare', 'mod_ose'),
    ]);
    foreach ($agents as $agent) {
        $result = $matcher->compare($byagent[$agent->id], $prefilled[$agent->id] ?? []);
        $found = count(array_filter($result['planned'], static function (array $item): bool {
            return (bool) $item['matches'];
        }));
        $name = $agent->lastname . ' ' . $agent->firstname;
        $entry = (object) ['agent' => $agent, 'name' => $name, 'found' => $found,
            'notfound' => count($result['planned']) - $found, 'unplanned' => count($result['unplanned'])];
        $list->add($entry, ['agent' => $name, 'found' => $entry->found, 'notfound' => $entry->notfound,
            'unplanned' => $entry->unplanned], $name);
    }
    $listreturn = $list->returnurl();
    $list->cells(static function (stdClass $entry) use ($pageurl, $listreturn): array {
        return [
            'agent' => s($entry->name),
            'found' => (string) $entry->found,
            'notfound' => (string) $entry->notfound,
            'unplanned' => (string) $entry->unplanned,
            'actions' => ose_render_actions([get_string('plancomparedetail', 'mod_ose') => new moodle_url(
                $pageurl,
                ['agentid' => $entry->agent->id, 'returnurl' => $listreturn]
            )]),
        ];
    });
    echo $list->out($OUTPUT);
    echo $OUTPUT->footer();
    die();
}

$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
echo $OUTPUT->heading(s($agent->lastname . ' ' . $agent->firstname), 3);
$result = $matcher->compare($byagent[$agentid] ?? [], $prefilled[$agentid] ?? []);
$statuses = ['' => get_string('all'), 'found' => get_string('planfound', 'mod_ose'),
    'notfound' => get_string('plannotfound', 'mod_ose'), 'unplanned' => get_string('planunplanned', 'mod_ose')];
$rubriclabels = [];
foreach (array_merge(array_column($result['planned'], 'line'), $result['unplanned']) as $line) {
    // Texte brut : les libellés des listes déroulantes sont échappés par le gabarit.
    $rubriclabels[$line->rubric] = format_string(
        $settings->rubric($line->rubric)['label'] ?? $line->rubric,
        true,
        ['escape' => false]
    );
}
$list = new data_list(new moodle_url($pageurl, ['agentid' => $agentid]), [
    'rubric' => get_string('rubric', 'mod_ose'),
    'line' => get_string('planplannedline', 'mod_ose'),
    'planned' => get_string('planvolume', 'mod_ose'),
    'volume' => get_string('planprefilledvolume', 'mod_ose'),
    'status' => get_string('status'),
], [
    'caption' => get_string('plancompare', 'mod_ose'),
    'selects' => [
        'rubric' => ['label' => get_string('rubric', 'mod_ose'), 'options' => ['' => get_string('all')] + $rubriclabels],
        'status' => ['label' => get_string('status'), 'options' => $statuses],
    ],
]);
foreach ($result['planned'] as $item) {
    $rubricid = (string) $item['line']->rubric;
    $matched = array_map(static function (stdClass $line): array {
        return (array) json_decode((string) $line->data, true);
    }, $item['matches']);
    $summary = plan_compare_summary($matcher, $rubricid, $item['data']);
    $status = $item['matches'] ? 'found' : 'notfound';
    $entry = (object) ['rubric' => $rubricid, 'summary' => $summary, 'status' => $status,
        'planned' => $matcher->volume($rubricid, [$item['data']]),
        'volume' => $item['matches'] ? $matcher->volume($rubricid, $matched) : null, 'matches' => count($item['matches'])];
    $list->add($entry, ['rubric' => $rubriclabels[$rubricid], 'line' => $summary, 'planned' => $entry->planned ?? -INF,
        'volume' => $entry->volume ?? -INF, 'status' => $statuses[$status]], $summary, ['rubric' => $rubricid,
        'status' => $status]);
}
foreach ($result['unplanned'] as $line) {
    $data = (array) json_decode((string) $line->data, true);
    $rubricid = (string) $line->rubric;
    $summary = $line->ref . ' · ' . plan_compare_summary($matcher, $rubricid, $data);
    $entry = (object) ['rubric' => $rubricid, 'summary' => $summary, 'status' => 'unplanned', 'planned' => null,
        'volume' => $matcher->volume($rubricid, [$data]), 'matches' => 0];
    $list->add($entry, ['rubric' => $rubriclabels[$rubricid], 'line' => $summary, 'planned' => -INF,
        'volume' => $entry->volume ?? -INF, 'status' => $statuses['unplanned']], $summary, ['rubric' => $rubricid,
        'status' => 'unplanned']);
}
$list->cells(static function (stdClass $entry) use ($rubriclabels): array {
    $badges = ['found' => 'badge-success', 'notfound' => 'badge-warning', 'unplanned' => 'badge-info'];
    $volume = $entry->volume === null ? '–' : format_float($entry->volume, 2);
    if ($entry->status !== 'unplanned' && $entry->volume !== null) {
        $volume .= ' (' . $entry->matches . ')';
    }
    return [
        'rubric' => s($rubriclabels[$entry->rubric]),
        'line' => s($entry->summary),
        'planned' => $entry->planned === null ? '–' : format_float($entry->planned, 2),
        'volume' => $volume,
        'status' => ose_render_status_badge(get_string('plan' . $entry->status, 'mod_ose'), $badges[$entry->status]),
    ];
});
echo html_writer::div($list->out($OUTPUT), 'table-responsive', ['tabindex' => 0, 'role' => 'region',
    'aria-label' => get_string('plancompare', 'mod_ose')]);
// Retour à la liste des agents telle qu'elle était affichée.
echo html_writer::div(ose_render_actions([get_string('back') => ose_get_returnurl($pageurl)], 'btn btn-secondary'), 'mt-3');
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
