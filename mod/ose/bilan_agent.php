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
 * Détail du bilan de paiement d'un agent : colonnes de l'année et de l'année précédente, calcul
 * du paiement, lignes retenues et déclarations non comptées ; export PDF.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\output\agent_output;
use mod_ose\local\output\bilan;
use mod_ose\local\output\individual_view;
use mod_ose\local\prefill\settings;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = required_param('agentid', PARAM_INT);
$format = optional_param('format', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:export', 'mod/ose:verify'], $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$settings = new settings((int) $campaign->id);
$rows = bilan::rows($campaign, $settings, ['agentid' => $agentid]);
if (!$rows) {
    throw new moodle_exception('error:bilannoagent', 'mod_ose');
}
$row = reset($rows);
$agent = $row->agent;
$columns = bilan::columns($settings);
$output = agent_output::compute(new campaign_calculator($settings), $agent);

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/bilan.php', $base));
if ($format === 'pdf') {
    $pdf = new \mod_ose\pdf\bilan_pdf($campaign, $row, $columns, $output);
    $pdf->send(clean_filename(get_string('exportfile_bilan', 'mod_ose') . '-' . $agent->lastname . '.pdf'));
    die();
}

$name = trim($agent->lastname . ' ' . $agent->firstname);
$pageurl = new moodle_url('/mod/ose/bilan_agent.php', $base + ['agentid' => $agentid]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('bilan', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

echo ose_page_header($cm, $context, get_string('bilanagent', 'mod_ose', s($name)));
echo html_writer::div(html_writer::link($returnurl, get_string('bilanback', 'mod_ose')), 'mb-2');
echo html_writer::div(implode('', [
    $OUTPUT->single_button(new moodle_url($pageurl, ['format' => 'pdf']), get_string('bilanpdf', 'mod_ose'), 'get'),
    $OUTPUT->single_button(
        new moodle_url('/mod/ose/individual.php', $base + ['agentid' => $agentid]),
        get_string('individual', 'mod_ose'),
        'get'
    ),
    $OUTPUT->single_button(
        new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $agentid]),
        get_string('bilanverification', 'mod_ose'),
        'get'
    ),
]), 'd-flex flex-wrap mb-3');

// Colonnes du bilan et comparaison.
$threshold = (float) ($settings->number('seuil_ecart_bilan') ?? 0);
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-bilan-agent';
$table->head = [get_string('bilancolumn', 'mod_ose'), get_string('bilancurrent', 'mod_ose'),
    get_string('bilanprevious', 'mod_ose'), get_string('bilandiff', 'mod_ose')];
foreach ($columns as $key => $label) {
    $diff = $row->diffs[$key] ?? null;
    $diffcell = bilan::format($diff);
    if ($diff !== null && $threshold > 0 && abs($diff->to_float()) > $threshold) {
        $diffcell .= ' ' . ose_render_status_badge(get_string('bilanflagged', 'mod_ose'), 'badge-warning');
    }
    $table->data[] = [s($label), bilan::format($row->values[$key] ?? null),
        $row->previous !== null ? bilan::format($row->previous[$key] ?? null) : '–', $diffcell];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');

// Calcul du paiement.
echo $OUTPUT->heading(get_string('individualcalculation', 'mod_ose'), 3);
foreach ($output->payment as $trace) {
    echo $OUTPUT->render(new \mod_ose\output\calc_trace($trace));
}

// Deux listes de lignes : retenues (paramètres préfixés « r ») et non comptées (« n »). La
// page appelante reste dans leur URL, pour que le lien de retour survive au tri et aux filtres.
$listurl = new moodle_url($pageurl, ['returnurl' => $returnurl->out_as_local_url(false)]);

// Lignes retenues.
echo $OUTPUT->heading(get_string('individuallines', 'mod_ose'), 3);
$retained = [];
$columnmenu = [];
foreach ($output->retained() as $line) {
    [$label, $badge] = $output->status_label($line);
    $retained[] = (object) ['line' => $line, 'description' => individual_view::describe($settings, $line),
        'status' => $label, 'badge' => $badge, 'column' => get_string('bilancol_' . $line->column, 'mod_ose')];
    $columnmenu[(string) $line->column] = get_string('bilancol_' . $line->column, 'mod_ose');
}
$list = new data_list($listurl, [
    'ref' => get_string('verifref', 'mod_ose'),
    'line' => get_string('individualline', 'mod_ose'),
    'status' => get_string('status'),
    'column' => get_string('bilancolumn', 'mod_ose'),
    'eqtd' => get_string('bilaneqtd', 'mod_ose'),
    'paid' => get_string('individualpaid', 'mod_ose'),
], [
    'prefix' => 'r',
    'caption' => get_string('individuallines', 'mod_ose'),
    'empty' => get_string('none'),
    'selects' => ['column' => ['label' => get_string('bilancolumn', 'mod_ose'),
        'options' => ['' => get_string('all')] + $columnmenu]],
]);
foreach ($retained as $item) {
    $line = $item->line;
    $list->add($item, [
        'ref' => (string) $line->ref,
        'line' => $item->description,
        'status' => $item->status,
        'column' => $item->column,
        'eqtd' => $line->eqtd !== null ? (float) $line->eqtd : -INF,
        'paid' => $line->paid ? 1 : 0,
    ], implode(' ', [$line->ref, $item->description]), ['column' => (string) $line->column]);
}
$list->cells(static function ($item): array {
    $line = $item->line;
    return [
        'ref' => s($line->ref),
        'line' => s($item->description),
        'status' => ose_render_status_badge($item->status, $item->badge),
        'column' => $item->column,
        'eqtd' => bilan::format($line->eqtd),
        'paid' => $line->paid ? get_string('yes') : get_string('no'),
    ];
});
echo html_writer::div($list->out($OUTPUT), 'table-responsive');

// Déclarations non comptées.
echo $OUTPUT->heading(get_string('individualnotcounted', 'mod_ose'), 3);
$list = new data_list($listurl, [
    'ref' => get_string('verifref', 'mod_ose'),
    'line' => get_string('individualline', 'mod_ose'),
    'reason' => get_string('individualreason', 'mod_ose'),
    'comment' => get_string('individualvalidatorcomment', 'mod_ose'),
    'eqtd' => get_string('bilaneqtd', 'mod_ose'),
], [
    'prefix' => 'n',
    'caption' => get_string('individualnotcounted', 'mod_ose'),
    'empty' => get_string('none'),
]);
foreach ($output->not_counted() as $line) {
    $item = (object) ['line' => $line, 'description' => individual_view::describe($settings, $line),
        'reason' => $output->not_counted_reason($line), 'eqtd' => $line->lineeqtd ?? $line->declaredeqtd];
    $list->add($item, [
        'ref' => (string) $line->ref,
        'line' => $item->description,
        'reason' => $item->reason,
        'comment' => (string) $line->reason,
        'eqtd' => $item->eqtd !== null ? (float) $item->eqtd : -INF,
    ], implode(' ', [$line->ref, $item->description, $item->reason, $line->reason]));
}
$list->cells(static function ($item): array {
    return [
        'ref' => s($item->line->ref),
        'line' => s($item->description),
        'reason' => ose_render_status_badge($item->reason, 'badge-secondary'),
        'comment' => s($item->line->reason),
        'eqtd' => bilan::format($item->eqtd),
    ];
});
echo html_writer::div($list->out($OUTPUT), 'table-responsive');

echo $OUTPUT->footer();
