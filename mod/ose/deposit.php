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
 * Dépôt d'une source par fichier : gabarit à télécharger, dépôt, correspondance des colonnes si
 * un intitulé n'est pas reconnu, aperçu, confirmation. C'est le parcours d'import commun.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\deposit_form;
use mod_ose\form\import_mapping_form;
use mod_ose\local\import\importer;
use mod_ose\local\import\preview;
use mod_ose\local\import\table_reader;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\source_importer;
use mod_ose\local\source\sourcedef_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$sourcedefid = required_param('sourcedefid', PARAM_INT);
$batchid = optional_param('batchid', 0, PARAM_INT);
$importid = optional_param('importid', 0, PARAM_INT);
$template = optional_param('template', 0, PARAM_BOOL);
$remap = optional_param('remap', 0, PARAM_BOOL);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$cancel = optional_param('cancel', 0, PARAM_BOOL);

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
$pageurl = new moodle_url('/mod/ose/deposit.php', $params + ['sourcedefid' => $sourcedef->id]);
$listurl = new moodle_url($manages ? '/mod/ose/sources.php' : '/mod/ose/deposits.php', $params);
// Le retour se fait vers la page appelante, qui suit chaque formulaire de la page.
$listurl = ose_get_returnurl($listurl);
$pageurl->param('returnurl', $listurl->out_as_local_url(false));
$title = get_string('depositof', 'mod_ose', format_string($sourcedef->title));
$PAGE->set_url(new moodle_url($pageurl, $batchid ? ['batchid' => $batchid, 'importid' => $importid] : []));
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

if (sourcedef_manager::is_self($sourcedef)) {
    // Saisie par l'enseignant : seulement dans la grille, où l'agent est rempli d'office.
    redirect(new moodle_url('/mod/ose/deposit_grid.php', $params + ['sourcedefid' => $sourcedef->id]));
}

$importer = new source_importer($sourcedef);
$type = $importer->source_type();
if (!$type->accepts_file()) {
    throw new moodle_exception('error:sourcenofile', 'mod_ose');
}

if ($template) {
    // Le gabarit est généré de la description du type : il porte exactement les intitulés reconnus.
    $columns = [];
    foreach (array_keys($type->fields()) as $field) {
        $columns[$field] = $type->label($field);
    }
    \core\dataformat::download_data('ose_' . strtolower($type->code()), 'excel', $columns, new ArrayIterator([]));
    die();
}

if (!batch_manager::can_deposit($context, $campaign, $sourcedef, $USER->id)) {
    redirect(
        $listurl,
        get_string('depositsclosed', 'mod_ose', ose_state_label($campaign->state)),
        null,
        \core\output\notification::NOTIFY_WARNING
    );
}

// Étape 1 : dépôt du fichier, ou contenu collé.
if (!$batchid) {
    $form = new deposit_form($pageurl);
    if ($form->is_cancelled()) {
        redirect($listurl);
    }
    if ($data = $form->get_data()) {
        $filename = (string) $form->get_new_filename('importfile');
        $batch = batch_manager::create_draft($sourcedef, $USER->id, batch_manager::ORIGIN_FILE, $filename);
        try {
            if ($filename !== '') {
                $path = $form->save_temp_file('importfile');
                try {
                    $table = table_reader::read_file($path, $filename, $type->all_sheets());
                } finally {
                    @unlink($path);
                }
                // Le fichier déposé est gardé tel quel avec le lot.
                file_save_draft_area_files($data->importfile, $context->id, 'mod_ose', batch_manager::AREA_FILE, $batch->id);
            } else {
                $table = table_reader::read_text((string) $data->pasted);
            }
        } catch (moodle_exception $error) {
            batch_manager::delete_draft($batch, $context);
            redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        file_save_draft_area_files(
            $data->attachments,
            $context->id,
            'mod_ose',
            batch_manager::AREA_ATTACHMENT,
            $batch->id,
            deposit_form::attachment_options()
        );
        $record = preview::start($campaign, $importer, $filename, $table);
        redirect(new moodle_url($pageurl, ['batchid' => $batch->id, 'importid' => $record->id]));
    }
    echo ose_page_header($cm, $context, $title);
    echo html_writer::tag('p', $type->code() . ' - ' . $type->title());
    echo html_writer::tag('p', $type->help());
    $columns = array_map(static function (string $field, array $spec) use ($type): string {
        return s($type->label($field)) . ($spec['required'] ? ' *' : '');
    }, array_keys($type->fields()), $type->fields());
    echo html_writer::tag('p', get_string('depositcolumns', 'mod_ose', implode(', ', $columns)));
    echo html_writer::div(ose_render_actions([
        get_string('importtemplate', 'mod_ose') => new moodle_url($pageurl, ['template' => 1]),
        get_string('depositgrid', 'mod_ose') => new moodle_url('/mod/ose/deposit_grid.php', $params + [
            'sourcedefid' => $sourcedef->id]),
    ], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
    $form->display();
    echo $OUTPUT->footer();
    die();
}

// Le brouillon et sa lecture appartiennent à celui qui a déposé le fichier.
$batch = $DB->get_record(
    'ose_source_batch',
    ['id' => $batchid, 'sourcedefid' => $sourcedef->id, 'userid' => $USER->id],
    '*',
    MUST_EXIST
);
$record = preview::load($importid, $campaign);
$reporturl = new moodle_url('/mod/ose/batch.php', $params + ['batchid' => $batch->id]);
if (
    $batch->state !== batch_manager::STATE_DRAFT || $record->status !== preview::STATUS_UPLOADED
        || $record->importtype !== $importer->type()
) {
    redirect($reporturl);
}
$importer = new source_importer($sourcedef, $batch);
$importurl = new moodle_url($pageurl, ['batchid' => $batch->id, 'importid' => $record->id]);

// Étape 2 : correspondance des colonnes, si un intitulé obligatoire n'a pas été reconnu.
$headers = (array) json_decode($record->headers, true);
$missing = preview::missing_required($importer, $record);
if ($missing || $remap) {
    $form = new import_mapping_form(new moodle_url($importurl, ['remap' => 1]), ['importer' => $importer, 'headers' => $headers]);
    $defaults = [];
    foreach ((array) json_decode($record->mapping, true) as $field => $index) {
        $defaults['map_' . $field] = $index;
    }
    $form->set_data($defaults);
    if ($form->is_cancelled()) {
        batch_manager::delete_draft($batch, $context);
        redirect($listurl);
    }
    if ($data = $form->get_data()) {
        $mapping = [];
        foreach (array_keys($importer->fields()) as $field) {
            $mapping[$field] = $data->{'map_' . $field} ?? -1;
        }
        preview::set_mapping($record, $importer, $mapping);
        redirect($importurl);
    }
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->heading(get_string('importmapping', 'mod_ose'), 3);
    if ($missing) {
        // Le message nomme ce qui manque : le déposant sait quoi associer, ou quel fichier refaire.
        echo $OUTPUT->notification(get_string('depositmissingcolumns', 'mod_ose', implode(', ', array_map(
            [$importer, 'label'],
            $missing
        ))), 'error');
    }
    echo html_writer::tag('p', get_string('importmapping_help', 'mod_ose'));
    $form->display();
    echo $OUTPUT->footer();
    die();
}

// Annuler à l'aperçu : le brouillon, son fichier et sa lecture sont effacés. Sans cela, le fichier
// déposé mais jamais confirmé resterait stocké sans que personne ne le voie.
if ($cancel && data_submitted() && confirm_sesskey()) {
    batch_manager::delete_draft($batch, $context);
    $DB->delete_records('ose_import', ['id' => $record->id, 'status' => preview::STATUS_UPLOADED]);
    redirect($listurl, get_string('depositcancelled', 'mod_ose'), null, \core\output\notification::NOTIFY_INFO);
}

// Étape 4 : confirmation. Le lot est déposé et analysé ; son rapport est la page suivante.
if ($confirm && data_submitted() && confirm_sesskey()) {
    preview::confirm($record, $importer, $campaign);
    redirect($reporturl, get_string('depositdone', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Étape 3 : aperçu.
$lines = preview::lines($record, $importer, $campaign);
$summary = preview::summary($lines);
$classes = [importer::ACTION_CREATE => 'badge-success', importer::ACTION_UNCHANGED => 'badge-secondary',
    importer::ACTION_UNMATCHED => 'badge-warning', importer::ACTION_ERROR => 'badge-danger'];

echo ose_page_header($cm, $context, $title);
echo $OUTPUT->heading(get_string('importpreview', 'mod_ose'), 3);
echo html_writer::tag('p', get_string('depositpreview_help', 'mod_ose', (object) $summary));

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('importline', 'mod_ose'), get_string('importsubject', 'mod_ose'), get_string('status'),
    get_string('importmessages', 'mod_ose')];
foreach ($lines as $line) {
    // L'aperçu montre ce qui demande l'attention : les lignes sans remarque ne sont que comptées.
    if ($line['action'] === importer::ACTION_CREATE && !$line['messages']) {
        continue;
    }
    $table->data[] = [
        $line['line'],
        s($line['label']),
        ose_render_status_badge(get_string('depositline_' . $line['action'], 'mod_ose'), $classes[$line['action']]),
        s(implode(' ', $line['messages'])),
    ];
}
if ($table->data) {
    echo html_writer::table($table);
}

if ($lines) {
    echo $OUTPUT->single_button(
        new moodle_url($importurl, ['confirm' => 1]),
        get_string('depositconfirm', 'mod_ose'),
        'post',
        ['type' => single_button::BUTTON_PRIMARY]
    );
} else {
    echo $OUTPUT->notification(get_string('importnothing', 'mod_ose'), 'info');
}
echo html_writer::start_div('mt-3');
echo ose_render_actions(
    [get_string('importremap', 'mod_ose') => new moodle_url($importurl, ['remap' => 1])],
    'btn btn-secondary mr-1 mb-1'
);
echo $OUTPUT->single_button(new moodle_url($importurl, ['cancel' => 1]), get_string('depositcancel', 'mod_ose'), 'post');
echo html_writer::end_div();

echo $OUTPUT->footer();
