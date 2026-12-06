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
 * Décision du gestionnaire sur un dépôt contrôlé : accepter, rejeter avec un motif, ou refaire
 * l'analyse. Chaque décision passe par une confirmation.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\batch_reject_form;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\sourcedef_manager;

$id = required_param('id', PARAM_INT);
$batchid = required_param('batchid', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$sql = "SELECT b.*
          FROM {ose_source_batch} b
          JOIN {ose_campaign} c ON c.id = b.campaignid
         WHERE b.id = :id AND c.oseid = :oseid";
$batch = $DB->get_record_sql($sql, ['id' => $batchid, 'oseid' => $ose->id], MUST_EXIST);
$campaign = ose_require_campaign($ose, $cm, (int) $batch->campaignid);
$sourcedef = sourcedef_manager::get((int) $batch->sourcedefid, $campaign->id);
if (!in_array($action, ['accept', 'reject', 'reanalyse'], true)) {
    throw new moodle_exception('invalidparameter', 'debug');
}

// Le retour mène au rapport du lot, qui garde la page d'où le gestionnaire est parti.
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/sources.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
$back = ['returnurl' => $returnurl->out_as_local_url(false)];
$pageurl = new moodle_url('/mod/ose/batch_decide.php', ['id' => $cm->id, 'batchid' => $batch->id, 'action' => $action] + $back);
$reporturl = new moodle_url('/mod/ose/batch.php', ['id' => $cm->id, 'batchid' => $batch->id] + $back);
$title = get_string('batch' . $action, 'mod_ose');
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

// La décision porte sur un lot contrôlé : s'il a changé d'état entre-temps, on le dit.
if ($batch->state !== batch_manager::STATE_CHECKED) {
    redirect($reporturl, get_string('error:batchstatechanged', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
}
$name = format_string($sourcedef->title);

if ($action === 'reject') {
    $form = new batch_reject_form($pageurl);
    if ($form->is_cancelled()) {
        redirect($reporturl);
    }
    if ($data = $form->get_data()) {
        try {
            batch_manager::reject((int) $batch->id, $data->reason);
        } catch (moodle_exception $error) {
            redirect($reporturl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect($reporturl, get_string('batchrejected', 'mod_ose', $name), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $title);
    echo html_writer::tag('p', get_string('batchreject_help', 'mod_ose', $name));
    $form->display();
    echo $OUTPUT->footer();
    die();
}

if ($confirm && confirm_sesskey()) {
    try {
        if ($action === 'accept') {
            batch_manager::accept((int) $batch->id);
        } else {
            batch_manager::reanalyse((int) $batch->id);
        }
    } catch (moodle_exception $error) {
        redirect($reporturl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    $done = $action === 'accept' ? 'batchaccepted' : 'batchreanalysed';
    redirect($reporturl, get_string($done, 'mod_ose', $name), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, $title);
echo $OUTPUT->confirm(
    get_string('batch' . $action . 'confirm', 'mod_ose', $name),
    new moodle_url($pageurl, ['confirm' => 1]),
    $reporturl
);
echo $OUTPUT->footer();
