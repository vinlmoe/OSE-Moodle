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
 * Correction de la ventilation CNECA d'une ligne par le validateur (arbitrage tracé au journal ;
 * la correction précédente de la même ligne est annulée).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\output\bilan;
use mod_ose\local\output\cneca;
use mod_ose\local\output\individual_view;
use mod_ose\local\output\vocabulary;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$agentid = required_param('agentid', PARAM_INT);
$verifid = required_param('verifid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);

$base = ['id' => $cm->id, 'campaignid' => $campaign->id, 'agentid' => $agent->id];
$PAGE->set_url(new moodle_url('/mod/ose/cneca_fix.php', $base + ['verifid' => $verifid]));
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('cnecafix', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/cneca.php', $base));
if ($campaign->state === 'cloturee') {
    throw new moodle_exception('error:cnecaclosed', 'mod_ose', $returnurl);
}

$table = cneca::for_agent($agent);
if (!isset($table['lines'][$verifid])) {
    throw new moodle_exception('error:cnecaplace', 'mod_ose', $returnurl);
}
[$row, $column] = $table['lines'][$verifid];
$line = null;
foreach ($table['output']->retained() as $candidate) {
    if ((int) $candidate->id === $verifid) {
        $line = $candidate;
    }
}
$rows = [];
foreach ($table['rows'] as $key => [$label, $axis]) {
    if ($axis === vocabulary::AXIS_ROW) {
        $rows[$key] = $label;
    }
}
$columns = $table['columns'];
unset($columns[vocabulary::CNECA_TOTAL]);

$form = new \mod_ose\form\cneca_fix_form(null, ['rows' => $rows, 'columns' => $columns]);
$form->set_data($base + ['id' => $cm->id, 'verifid' => $verifid, 'rowid' => $row, 'colid' => $column,
    'returnurl' => $returnurl->out_as_local_url(false)]);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    cneca::fix($campaign, $agent, $verifid, (string) $data->rowid, (string) $data->colid, (string) $data->reason, (int) $USER->id);
    redirect($returnurl, get_string('cnecafixed_notice', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('cnecafixof', 'mod_ose', s(trim($agent->lastname . ' ' . $agent->firstname))));
echo html_writer::div(html_writer::link($returnurl, get_string('back')), 'mb-2');
$summary = new html_table();
$summary->attributes['class'] = 'generaltable';
$summary->data = [
    [get_string('verifref', 'mod_ose'), s($line->ref)],
    [get_string('individualline', 'mod_ose'), s(individual_view::describe($table['output']->settings, $line))],
    [get_string('bilaneqtd', 'mod_ose'), bilan::format($line->eqtd)],
    [get_string('cnecacurrent', 'mod_ose'), s($table['rows'][$row][0] . ' / ' . ($table['columns'][$column] ?? $column))],
];
echo html_writer::div(html_writer::table($summary), 'table-responsive');
$form->display();
echo $OUTPUT->footer();
