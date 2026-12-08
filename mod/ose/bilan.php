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
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:export', 'mod/ose:verify'], $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$settings = new settings((int) $campaign->id);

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

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$columns = bilan::columns($settings);
// Les identifiants des résultats (« bilan:… », « pay:… ») ne passent pas dans le paramètre de
// tri : chaque colonne reçoit une clé neutre.
$keys = [];
foreach (array_keys($columns) as $index => $column) {
    $keys[$column] = 'col' . $index;
}
// Filtres, tri et pagination en mémoire : le bilan est calculé pour tous les agents retenus,
// et les totaux de pied portent sur tous ceux que les filtres retiennent, pas sur la seule page.
$list = new data_list(new moodle_url('/mod/ose/bilan.php', $base), array_merge([
    'agent' => get_string('verifagent', 'mod_ose'),
    'dept' => get_string('department', 'mod_ose'),
    'status' => get_string('agentstatus', 'mod_ose'),
], array_map(static function ($label) {
    return ['label' => $label, 'class' => 'text-nowrap'];
}, array_combine(array_values($keys), array_values($columns))), [
    'compare' => get_string('bilancompare', 'mod_ose'),
    'actions' => ['label' => get_string('actions'), 'sortable' => false],
]), [
    'class' => 'ose-bilan',
    'caption' => get_string('bilan', 'mod_ose'),
    'search' => get_string('bilansearch', 'mod_ose'),
    'empty' => get_string('bilanempty', 'mod_ose'),
    'selects' => [
        'deptid' => ['label' => get_string('department', 'mod_ose'), 'options' => ['' => get_string('all')] + $depts],
        'status' => ['label' => get_string('agentstatus', 'mod_ose'), 'options' => ['' => get_string('all')] + $statuses],
        'flagged' => ['label' => get_string('bilanflagged', 'mod_ose'), 'options' => ['' => get_string('all'),
            1 => get_string('bilanflaggedonly', 'mod_ose')]],
    ],
]);
$deptid = (int) $list->filter('deptid');
$pageurl = $list->url();
$title = get_string('bilan', 'mod_ose');
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));

echo ose_page_header($cm, $context, get_string('bilanof', 'mod_ose', format_string($campaign->label)));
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
        new moodle_url('/mod/ose/individual_publish.php', $base + ['deptid' => $deptid,
            'returnurl' => $list->returnurl()]),
        get_string('individualpublish', 'mod_ose'),
        'get'
    );
}
if (has_capability('mod/ose:verify', $context)) {
    $buttons[] = $OUTPUT->single_button(new moodle_url('/mod/ose/claims.php', $base), get_string('claims', 'mod_ose'), 'get');
}
echo html_writer::div(implode('', $buttons), 'd-flex flex-wrap mb-3');

$rows = bilan::rows($campaign, $settings);
foreach ($rows as $row) {
    $agent = $row->agent;
    $name = trim($agent->lastname . ' ' . $agent->firstname);
    $sort = ['agent' => $name, 'dept' => (string) $agent->deptname, 'status' => (string) $agent->status,
        'compare' => $row->flagged ? 2 : ($row->previous === null ? 1 : 0)];
    foreach (array_keys($columns) as $column) {
        $value = $row->values[$column] ?? null;
        $sort[$keys[$column]] = $value !== null ? (float) $value : -INF;
    }
    $list->add($row, $sort, $name, ['deptid' => (string) (int) $agent->deptid, 'status' => (string) $agent->status,
        'flagged' => $row->flagged ? '1' : '0']);
}
$matching = $list->matching();
if ($rows) {
    $threshold = (float) ($settings->number('seuil_ecart_bilan') ?? 0);
    echo html_writer::tag('p', get_string('bilancount', 'mod_ose', (object) ['count' => count($matching),
        'threshold' => format_float($threshold, 0)]), ['class' => 'text-muted']);
}

$returnurl = $list->returnurl();
$list->cells(static function ($row) use ($keys, $base, $returnurl): array {
    $agent = $row->agent;
    $cells = ['agent' => s(trim($agent->lastname . ' ' . $agent->firstname)), 'dept' => s((string) $agent->deptname),
        'status' => s((string) $agent->status)];
    foreach ($keys as $column => $key) {
        $cells[$key] = bilan::format($row->values[$column] ?? null);
    }
    if ($row->flagged) {
        $cells['compare'] = ose_render_status_badge(get_string('bilanflagged', 'mod_ose'), 'badge-warning');
    } else {
        $cells['compare'] = $row->previous === null ? get_string('bilannoprevious', 'mod_ose') : '';
    }
    $cells['actions'] = ose_render_actions([
        get_string('bilandetail', 'mod_ose') => new moodle_url('/mod/ose/bilan_agent.php', $base + ['agentid' => $agent->id,
            'returnurl' => $returnurl]),
    ]);
    return $cells;
});
if ($matching) {
    $totals = [];
    foreach ($matching as $row) {
        foreach (array_keys($columns) as $column) {
            $totals[$column] = ($totals[$column] ?? 0.0) + (float) ($row->values[$column] ?? 0);
        }
    }
    $footer = ['agent' => html_writer::tag('strong', get_string('bilantotal', 'mod_ose'))];
    foreach (array_keys($columns) as $column) {
        $footer[$keys[$column]] = html_writer::tag('strong', format_float($totals[$column] ?? 0, 2, true, true));
    }
    $list->footer($footer);
}
echo html_writer::div($list->out($OUTPUT), 'table-responsive');

echo $OUTPUT->footer();
