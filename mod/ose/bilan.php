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
 * Bilan de paiement : un agent par ligne, colonnes déduites du paramétrage, filtres par
 * département, statut et écarts à regarder ; le détail d'un agent est une page à part.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\department_manager;
use mod_ose\local\output\bilan;
use mod_ose\local\output\export_manager;
use mod_ose\local\output\individual;
use mod_ose\local\prefill\settings;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$deptid = optional_param('deptid', 0, PARAM_INT);
$status = optional_param('status', '', PARAM_TEXT);
$flagged = optional_param('flagged', 0, PARAM_BOOL);
$search = trim(optional_param('search', '', PARAM_TEXT));
$sort = optional_param('tsort', 'name', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:export', 'mod/ose:verify'], $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$settings = settings::of_record((int) $campaign->id);

$depts = department_manager::menu((int) $campaign->id);
$statuses = [];
foreach (
    $DB->get_fieldset_select(
        'ose_agent',
        'DISTINCT status',
        'campaignid = :campaignid AND status <> :empty',
        ['campaignid' => $campaign->id, 'empty' => '']
    ) as $value
) {
    $statuses[$value] = $value;
}
ksort($statuses);
$deptid = isset($depts[$deptid]) ? $deptid : 0;
$status = isset($statuses[$status]) ? $status : '';

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$filters = ['search' => $search, 'deptid' => $deptid, 'status' => $status, 'flagged' => (int) $flagged];
$sort = array_key_exists($sort, bilan::SORTS) ? $sort : 'name';
$listurl = new moodle_url('/mod/ose/bilan.php', $base + array_filter($filters));
$pageurl = new moodle_url($listurl, ['tsort' => $sort, 'tdir' => $dir, 'page' => $page]);
$title = get_string('bilan', 'mod_ose');
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));

echo ose_page_header($cm, $context, get_string('bilanof', 'mod_ose', format_string($campaign->label)));
echo ose_render_stale_results($cm, $context, $campaign);
if (!in_array($campaign->state, individual::STATES, true)) {
    echo $OUTPUT->notification(get_string('bilannotfinal', 'mod_ose', ose_state_label($campaign->state)), 'info');
}

// Actions : export, mise à disposition des OSE individuels, réclamations.
$buttons = [];
if (has_capability('mod/ose:export', $context)) {
    $exporturl = new moodle_url('/mod/ose/exports.php', $base + ['kind' => export_manager::KIND_BILAN, 'deptid' => $deptid,
        'create' => 1]);
    $primary = ['type' => single_button::BUTTON_PRIMARY];
    $buttons[] = $OUTPUT->single_button($exporturl, get_string('bilanexport', 'mod_ose'), 'post', $primary);
    $buttons[] = $OUTPUT->single_button(new moodle_url('/mod/ose/exports.php', $base), get_string('exports', 'mod_ose'), 'get');
}
if (has_capability('mod/ose:verify', $context) && in_array($campaign->state, individual::STATES, true)) {
    $buttons[] = $OUTPUT->single_button(
        new moodle_url('/mod/ose/individual_publish.php', $base + ['deptid' => $deptid]),
        get_string('individualpublish', 'mod_ose'),
        'get'
    );
}
if (has_capability('mod/ose:verify', $context)) {
    $buttons[] = $OUTPUT->single_button(new moodle_url('/mod/ose/claims.php', $base), get_string('claims', 'mod_ose'), 'get');
}
echo html_writer::div(implode('', $buttons), 'd-flex flex-wrap mb-3');

echo $OUTPUT->render(new list_filters(
    $listurl,
    ['deptid', 'status', 'flagged', 'tsort', 'tdir'],
    $search,
    get_string('bilansearch', 'mod_ose'),
    [
        'deptid' => ['label' => get_string('department', 'mod_ose'), 'options' => [0 => get_string('all')] + $depts,
            'selected' => $deptid],
        'status' => ['label' => get_string('agentstatus', 'mod_ose'), 'options' => ['' => get_string('all')] + $statuses,
            'selected' => $status],
        'flagged' => ['label' => get_string('bilanflagged', 'mod_ose'), 'options' => [0 => get_string('all'),
            1 => get_string('bilanflaggedonly', 'mod_ose')], 'selected' => (int) $flagged],
    ]
));

$columns = bilan::columns($settings);
$agents = bilan::agents((int) $campaign->id, $filters, $sort, $dir);
if ($flagged) {
    // Les écarts à regarder se calculent agent par agent : tout le filtre est évalué, puis paginé.
    $all = bilan::rows($campaign, $settings, $filters, $agents);
    $count = count($all);
    $rows = array_slice($all, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE);
    $totals = [];
    foreach ($all as $row) {
        foreach ($row->values as $item => $value) {
            $decimal = \mod_ose\local\calc\decimal::of((string) $value);
            if ($decimal) {
                $totals[$item] = ($totals[$item] ?? \mod_ose\local\calc\decimal::zero())->add($decimal);
            }
        }
    }
} else {
    // Seule la page affichée est calculée ; les totaux du filtre sont lus en flux.
    $count = count($agents);
    $rows = bilan::rows($campaign, $settings, $filters, array_slice(
        $agents,
        $page * OSE_LIST_PERPAGE,
        OSE_LIST_PERPAGE,
        true
    ));
    $totals = bilan::totals((int) $campaign->id, array_keys($agents));
}
if (!$rows) {
    echo $OUTPUT->notification(get_string('bilanempty', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
$threshold = (float) ($settings->number('seuil_ecart_bilan') ?? 0);
echo html_writer::tag('p', get_string('bilancount', 'mod_ose', (object) ['count' => $count,
    'threshold' => format_float($threshold, 0)]), ['class' => 'text-muted']);

$returnurl = $pageurl->out_as_local_url(false);
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-bilan';
$table->head = array_merge([
    ose_sort_header($listurl, 'name', get_string('verifagent', 'mod_ose'), $sort, $dir),
    ose_sort_header($listurl, 'department', get_string('department', 'mod_ose'), $sort, $dir),
    ose_sort_header($listurl, 'status', get_string('agentstatus', 'mod_ose'), $sort, $dir),
], array_values($columns), [get_string('bilancompare', 'mod_ose'), get_string('actions')]);
foreach ($rows as $row) {
    $agent = $row->agent;
    $cells = [s(trim($agent->lastname . ' ' . $agent->firstname)), s((string) $agent->deptname), s((string) $agent->status)];
    foreach (array_keys($columns) as $column) {
        $value = $row->values[$column] ?? null;
        $cells[] = html_writer::span(bilan::format($value), 'text-nowrap');
    }
    if ($row->flagged) {
        $cells[] = ose_render_status_badge(get_string('bilanflagged', 'mod_ose'), 'badge-warning');
    } else {
        $cells[] = $row->previous === null ? get_string('bilannoprevious', 'mod_ose') : '';
    }
    $cells[] = ose_render_actions([
        get_string('bilandetail', 'mod_ose') => new moodle_url('/mod/ose/bilan_agent.php', $base + ['agentid' => $agent->id,
            'returnurl' => $returnurl]),
    ]);
    $table->data[] = $cells;
}
$footer = [html_writer::tag('strong', get_string('bilantotal', 'mod_ose')), '', ''];
foreach (array_keys($columns) as $column) {
    $footer[] = html_writer::tag('strong', bilan::format($totals[$column] ?? \mod_ose\local\calc\decimal::zero()));
}
$footer[] = '';
$footer[] = '';
$table->data[] = $footer;
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo $OUTPUT->paging_bar($count, $page, OSE_LIST_PERPAGE, $pageurl);

echo $OUTPUT->footer();
