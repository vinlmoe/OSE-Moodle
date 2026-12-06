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
 * Import de la liste des enseignants ou de l'extraction RH (SLE) : dépôt, correspondance des
 * colonnes, aperçu de ce qui sera créé ou modifié, confirmation. Rien n'est écrit avant.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\import_mapping_form;
use mod_ose\form\import_upload_form;
use mod_ose\local\agent_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\department_manager;
use mod_ose\local\import\importer;
use mod_ose\local\import\preview;
use mod_ose\local\import\table_reader;
use mod_ose\output\import_changes;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$type = required_param('type', PARAM_ALPHA);
$importid = optional_param('importid', 0, PARAM_INT);
$template = optional_param('template', 0, PARAM_BOOL);
$remap = optional_param('remap', 0, PARAM_BOOL);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$importer = importer::create($type);
require_capability($importer->capability(), $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id, 'type' => $type];
$pageurl = new moodle_url('/mod/ose/agents_import.php', $params);
$listurl = new moodle_url('/mod/ose/agents.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$title = get_string('import:' . $type, 'mod_ose');
$PAGE->set_url(new moodle_url($pageurl, $importid ? ['importid' => $importid] : []));
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

campaign_manager::require_not_closed($campaign);

if ($template) {
    // Le gabarit porte exactement les intitulés que l'import reconnaît.
    $columns = [];
    foreach (array_keys($importer->fields()) as $field) {
        $columns[$field] = $importer->label($field);
    }
    \core\dataformat::download_data('ose_' . $type, 'excel', $columns, new ArrayIterator([]));
    die();
}

// Étape 1 : dépôt du fichier, ou contenu collé.
if (!$importid) {
    $form = new import_upload_form($pageurl);
    if ($form->is_cancelled()) {
        redirect($listurl);
    }
    if ($data = $form->get_data()) {
        $filename = (string) $form->get_new_filename('importfile');
        // Le formulaire a déjà lu le fichier ; une lecture qui échoue encore ramène au formulaire
        // avec le message, jamais à une page d'erreur.
        try {
            if ($filename !== '') {
                $path = $form->save_temp_file('importfile');
                try {
                    $table = table_reader::read_file($path, $filename);
                } finally {
                    @unlink($path);
                }
            } else {
                $table = table_reader::read_text((string) $data->pasted);
            }
            $record = preview::start($campaign, $importer, $filename, $table);
        } catch (moodle_exception $error) {
            redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect(new moodle_url($pageurl, ['importid' => $record->id]));
    }
    echo ose_page_header($cm, $context, $title);
    echo html_writer::tag('p', get_string('import:' . $type . '_help', 'mod_ose'));
    echo html_writer::div(ose_render_actions(
        [get_string('importtemplate', 'mod_ose') => new moodle_url($pageurl, ['template' => 1])],
        'btn btn-secondary mr-1 mb-1'
    ), 'mb-3');
    $form->display();
    echo $OUTPUT->footer();
    die();
}

$record = preview::load($importid, $campaign);
$importurl = new moodle_url($pageurl, ['importid' => $record->id]);
if ($record->status !== preview::STATUS_UPLOADED) {
    redirect($listurl, get_string('error:importalreadydone', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
}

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
    echo html_writer::tag('p', get_string('importmapping_help', 'mod_ose'));
    $form->display();
    echo $OUTPUT->footer();
    die();
}

// Étape 4 : confirmation.
if ($confirm && confirm_sesskey()) {
    $report = preview::confirm($record, $importer, $campaign);
    $next = $type === 'sle' ? new moodle_url('/mod/ose/agents_reconcile.php', ['id' => $cm->id, 'campaignid' => $campaign->id])
        : $listurl;
    redirect(
        $next,
        get_string('importdone', 'mod_ose', (object) $report['summary']),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Étape 3 : aperçu.
$lines = preview::lines($record, $importer, $campaign);
$summary = preview::summary($lines);
$classes = [importer::ACTION_CREATE => 'badge-success', importer::ACTION_UPDATE => 'badge-info',
    importer::ACTION_UNCHANGED => 'badge-secondary', importer::ACTION_UNMATCHED => 'badge-warning',
    importer::ACTION_ERROR => 'badge-danger'];

echo ose_page_header($cm, $context, $title);
echo $OUTPUT->heading(get_string('importpreview', 'mod_ose'), 3);
echo html_writer::tag('p', get_string('importpreview_help', 'mod_ose', (object) $summary));

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('importline', 'mod_ose'), get_string('importsubject', 'mod_ose'), get_string('importaction', 'mod_ose'),
    get_string('importchanges', 'mod_ose'), get_string('importmessages', 'mod_ose')];
// Fiches que l'import modifiera, telles que la personne peut les lire : l'aperçu montre la valeur
// actuelle à côté de la valeur importée.
$targets = array_filter(array_column($lines, 'targetid'));
$current = $targets ? $DB->get_records_list('ose_agent', 'id', array_unique($targets)) : [];
$departments = department_manager::menu($campaign->id);
foreach ($lines as $line) {
    // Les lignes sans effet ne sont que comptées : l'aperçu montre ce qui va changer.
    if ($line['action'] === importer::ACTION_UNCHANGED) {
        continue;
    }
    $agent = isset($current[$line['targetid']]) ? agent_manager::for_reader($context, $current[$line['targetid']], $USER->id)
        : null;
    $table->data[] = [
        $line['line'],
        s($line['label']),
        ose_render_status_badge(get_string('importaction_' . $line['action'], 'mod_ose'), $classes[$line['action']]),
        $OUTPUT->render(new import_changes($line['data'], $agent, $departments)),
        s(implode(' ', $line['messages'])),
    ];
}
if ($table->data) {
    echo html_writer::table($table);
}

$willwrite = $summary[importer::ACTION_CREATE] + $summary[importer::ACTION_UPDATE] + $summary[importer::ACTION_UNMATCHED];
if ($willwrite) {
    echo $OUTPUT->single_button(
        new moodle_url($importurl, ['confirm' => 1]),
        get_string('importconfirm', 'mod_ose'),
        'post',
        ['type' => single_button::BUTTON_PRIMARY]
    );
} else {
    echo $OUTPUT->notification(get_string('importnothing', 'mod_ose'), 'info');
}
echo html_writer::div(ose_render_actions([
    get_string('importremap', 'mod_ose') => new moodle_url($importurl, ['remap' => 1]),
    get_string('cancel') => $listurl,
], 'btn btn-secondary mr-1 mb-1'), 'mt-3');

echo $OUTPUT->footer();
