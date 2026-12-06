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
 * Détail du calcul d'un indicateur de la déclaration (réalisé ou prévisionnel) : formule,
 * valeurs lues, tables consultées, agrégats sur les lignes, version du paramétrage ; puis les
 * plafonds de rubrique de l'agent sur la même période.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\result_store;
use mod_ose\local\declaration\declaration_view;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$mode = optional_param('mode', campaign_calculator::MODE_REALISED, PARAM_ALPHA);
$item = required_param('item', PARAM_ALPHANUMEXT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$access = declaration_view::access($context, $campaign, (int) $USER->id, $agentid);
$agent = $access->agent;
if (!$agent) {
    // Sans fiche d'agent dans cette campagne, il n'y a rien à détailler.
    $PAGE->set_url(new moodle_url('/mod/ose/declaration_calc.php', ['id' => $cm->id, 'campaignid' => $campaign->id,
        'item' => $item]));
    $PAGE->set_context($context);
    $PAGE->set_heading(format_string($course->fullname));
    $PAGE->set_title(format_string($ose->name) . ' - ' . get_string('calctrace', 'mod_ose'));
    echo ose_page_header($cm, $context, get_string('calctrace', 'mod_ose'));
    echo $OUTPUT->notification(get_string('declarationnosheet', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
if (!in_array($mode, campaign_calculator::MODES, true)) {
    $mode = campaign_calculator::MODE_REALISED;
}
$base = ['id' => $cm->id, 'campaignid' => $campaign->id] + ($access->own ? [] : ['agentid' => $agent->id]);
$pageurl = new moodle_url('/mod/ose/declaration_calc.php', $base + ['mode' => $mode, 'item' => $item]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('calctrace', 'mod_ose'));

$calculator = new campaign_calculator($access->settings);
$records = result_store::lines(campaign_calculator::KIND_DECLARED, (int) $campaign->id, (int) $agent->id) ?? [];
$computed = $calculator->agent($agent, $calculator->prepare($records, $agent))[$mode];
$trace = $computed['indicators'][$item] ?? null;
if (!$trace) {
    throw new moodle_exception('error:indicatorunknown', 'mod_ose', '', s($item));
}
if (!$access->own) {
    // La lecture de la déclaration d'autrui laisse une trace.
    \mod_ose\event\declaration_viewed::create([
        'objectid' => \mod_ose\local\declaration\declaration_manager::get((int) $campaign->id, (int) $agent->id)?->id ?? 0,
        'context' => $context,
        'relateduserid' => $agent->userid ?: null,
        'other' => ['label' => $campaign->label, 'agentid' => (int) $agent->id],
    ])->trigger();
}

echo ose_page_header($cm, $context, get_string('calctraceof', 'mod_ose', (object) [
    'agent' => s(trim($agent->lastname . ' ' . $agent->firstname)),
    'period' => get_string('summary' . $mode, 'mod_ose'),
]));
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/ose/declaration.php', $base),
    get_string('backtodeclaration', 'mod_ose'),
    ['class' => 'btn btn-secondary']
), 'mb-3');
echo $OUTPUT->render(new \mod_ose\output\calc_trace($trace));
if ($computed['caps']) {
    echo $OUTPUT->heading(get_string('calccaps', 'mod_ose'), 3);
    foreach ($computed['caps'] as $cap) {
        echo $OUTPUT->render(new \mod_ose\output\calc_trace($cap));
    }
}
echo $OUTPUT->footer();
