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
 * Ajout d'une ligne à sa déclaration : activité oubliée par l'établissement, ou activité du
 * seul prévisionnel. La ligne est marquée « ajoutée par l'agent » et son commentaire est exigé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\declaration_line_form;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\local\declaration\line_editor;
use mod_ose\local\declaration\line_rules;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$rubricid = required_param('rubric', PARAM_ALPHANUMEXT);
$forecastonly = optional_param('forecastonly', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$access = declaration_view::access($context, $campaign, (int) $USER->id, 0);
$agent = $access->agent;
$rules = $access->rules;
$rubric = $access->settings->rubric($rubricid);
if (!$agent || !$rubric) {
    throw new moodle_exception('error:rubricclosed', 'mod_ose');
}
if (\mod_ose\local\record\record_manager::is_permanent($access->settings, $rubricid)) {
    // Rubrique du dossier permanent : déclarée à tout moment, hors campagne.
    // La page appelante suit, pour que l'enregistrement y ramène.
    $back = optional_param('returnurl', '', PARAM_LOCALURL);
    redirect(new moodle_url('/mod/ose/record_edit.php', ['id' => $cm->id, 'campaignid' => $campaign->id,
        'rubric' => $rubricid] + ($back !== '' ? ['returnurl' => $back] : [])));
}
$declaration = declaration_manager::get((int) $campaign->id, (int) $agent->id);
$mode = declaration_manager::mode($campaign, $declaration);
// Quand seul le prévisionnel est ouvert, on n'ajoute que des lignes du prévisionnel.
if (
    $mode === declaration_manager::MODE_READONLY || ($mode === declaration_manager::MODE_FORECAST && !$forecastonly)
        || ($forecastonly && !$rules->forecast_fields($rubricid))
) {
    throw new moodle_exception('error:declarationnotopen', 'mod_ose');
}
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/declaration.php', $base + ['tab' => $rubricid]));
$pageurl = new moodle_url('/mod/ose/declaration_add.php', $base + ['rubric' => $rubricid, 'forecastonly' => (int) $forecastonly,
    'returnurl' => $returnurl->out_as_local_url(false)]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$title = get_string($forecastonly ? 'lineaddforecasttitle' : 'lineaddtitle', 'mod_ose', format_string($rubric['label']));
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);

$stub = (object) ['rubric' => $rubricid, 'origin' => line_rules::ORIGIN_AGENT, 'data' => '', 'origdata' => ''];
$forced = $forecastonly ? $rules->forecast_only_values($rubricid) : [];
$editable = array_values(array_diff($rules->editable_fields(
    $rubricid,
    line_rules::ORIGIN_AGENT,
    declaration_manager::MODE_FULL
), array_keys($forced)));
$form = new declaration_line_form($pageurl, ['rules' => $rules, 'line' => $stub, 'editable' => $editable,
    'mode' => declaration_manager::MODE_FULL, 'forced' => $forced, 'submitlabel' => 'lineaddsubmit']);
$form->set_data($base + ['rubric' => $rubricid, 'forecastonly' => (int) $forecastonly,
    'returnurl' => $returnurl->out_as_local_url(false)] + declaration_line_form::defaults($forced));
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $editor = new line_editor($campaign, $rules);
    $result = $editor->add((int) $USER->id, $rubricid, declaration_line_form::values($data, $editable), (bool) $forecastonly);
    if ($result->saved) {
        $incomplete = $result->line->status === line_rules::STATUS_INCOMPLETE;
        redirect(
            $returnurl,
            get_string($incomplete ? 'lineaddedincomplete' : 'lineadded', 'mod_ose', s($result->line->ref)),
            null,
            $incomplete ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS
        );
    }
    \core\notification::error(implode(' ', $result->errors));
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string($forecastonly ? 'lineaddforecast_help' : 'lineadd_help', 'mod_ose'));
if (!$rules->counts_for_service($rubricid)) {
    echo $OUTPUT->notification(get_string('rubricnoose', 'mod_ose'), 'info', false);
}
$form->display();
echo $OUTPUT->footer();
