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
 * Saisie d'une source dans une grille en ligne, pour quelques lignes : le brouillon se garde, le
 * dépôt mène au rapport d'analyse.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\deposit_form;
use mod_ose\form\deposit_grid_form;
use mod_ose\local\config\config_manager;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\source_type;
use mod_ose\local\source\sourcedef_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$sourcedefid = required_param('sourcedefid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:deposit', 'mod/ose:managesources'], $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$sourcedef = sourcedef_manager::get($sourcedefid, $campaign->id);
$manages = has_capability('mod/ose:managesources', $context);
if (!$manages && !\mod_ose\local\responsibility::can_deposit($context, $sourcedef, $USER->id)) {
    throw new required_capability_exception($context, 'mod/ose:deposit', 'nopermissions', '');
}

$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/deposit_grid.php', $params + ['sourcedefid' => $sourcedef->id]);
$listurl = new moodle_url($manages ? '/mod/ose/sources.php' : '/mod/ose/deposits.php', $params);
$title = get_string('depositgridof', 'mod_ose', format_string($sourcedef->title));
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

if (!batch_manager::can_deposit($context, $campaign, $sourcedef, $USER->id)) {
    redirect(
        $listurl,
        get_string('depositsclosed', 'mod_ose', ose_state_label($campaign->state)),
        null,
        \core\output\notification::NOTIFY_WARNING
    );
}

$type = source_type::create($sourcedef->sourcetype, config_manager::content($campaign->id), (int) $campaign->id);
if ($type->from_connector()) {
    throw new moodle_exception('error:sourcenofile', 'mod_ose');
}

// La grille reprend le brouillon en cours, sinon le dernier dépôt saisi en ligne, pour le corriger.
$draft = batch_manager::grid_draft($sourcedef->id, $USER->id);
$rows = $draft ? (array) json_decode((string) $draft->content, true) : [];
if (!$draft) {
    $current = batch_manager::current($sourcedef->id);
    if ($current && $current->origin === batch_manager::ORIGIN_GRID) {
        $rows = (array) json_decode((string) $DB->get_field('ose_source_batch', 'content', ['id' => $current->id]), true);
    }
}

$form = new deposit_grid_form($pageurl, ['type' => $type, 'rows' => count($rows)]);
$defaults = ['gridrows' => max(deposit_grid_form::STEP, count($rows))];
foreach (array_values($rows) as $index => $row) {
    foreach ($row['data'] as $field => $value) {
        $defaults['f_' . $field][$index] = $value;
    }
}
$draftitemid = file_get_submitted_draft_itemid('attachments');
file_prepare_draft_area(
    $draftitemid,
    $context->id,
    'mod_ose',
    batch_manager::AREA_ATTACHMENT,
    $draft->id ?? null,
    deposit_form::attachment_options()
);
$defaults['attachments'] = $draftitemid;
$form->set_data($defaults);

if ($form->is_cancelled()) {
    redirect($listurl);
}
if ($data = $form->get_data()) {
    $entered = $form->rows($data);
    $draft = $draft ?: batch_manager::create_draft($sourcedef, $USER->id, batch_manager::ORIGIN_GRID);
    file_save_draft_area_files(
        $data->attachments,
        $context->id,
        'mod_ose',
        batch_manager::AREA_ATTACHMENT,
        $draft->id,
        deposit_form::attachment_options()
    );
    if (!empty($data->savedraft)) {
        batch_manager::save_rows($draft, $entered);
        redirect($pageurl, get_string('griddraftsaved', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    batch_manager::submit((int) $draft->id, $entered);
    redirect(
        new moodle_url('/mod/ose/batch.php', $params + ['batchid' => $draft->id]),
        get_string('depositdone', 'mod_ose'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', $type->code() . ' - ' . $type->title());
echo html_writer::tag('p', $type->help());
echo html_writer::tag('p', get_string('depositgrid_help', 'mod_ose'));
$form->display();
echo $OUTPUT->footer();
