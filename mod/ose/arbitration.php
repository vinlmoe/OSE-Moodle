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
 * Dossier d'un arbitrage : intégrité de son sceau, contenu, aides figées à la décision, pièces
 * justificatives ; ajout de pièces (jamais de retrait) et téléchargement du dossier de preuve.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\arbitration_evidence_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\verification\arbitration_evidence;
use mod_ose\local\verification\verification_manager;
use mod_ose\output\arbitration_aids;
use mod_ose\output\arbitration_dossier;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$arbitrationid = required_param('arbitrationid', PARAM_INT);
$download = optional_param('download', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
// Le dossier est lu par le validateur et par la direction ; seul le validateur y ajoute des pièces.
if (!has_capability('mod/ose:verify', $context)) {
    require_capability('mod/ose:viewall', $context);
}
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$arbitration = $DB->get_record('ose_arbitration', ['id' => $arbitrationid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$agent = $DB->get_record('ose_agent', ['id' => $arbitration->agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$tools = verification_manager::tools((int) $campaign->id);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/arbitration.php', $base + ['arbitrationid' => $arbitration->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('evidencedossier', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$aids = (array) json_decode((string) $arbitration->aids, true);

if ($download) {
    // Récapitulatif autonome : rien n'y dépend de Moodle, les pièces sont désignées dans l'archive.
    $summary = '<!DOCTYPE html><html lang="' . current_language() . '"><head><meta charset="utf-8"><title>'
        . s(get_string('evidencedossierof', 'mod_ose', $arbitration->ref)) . '</title></head><body><h1>'
        . s(get_string('evidencedossierof', 'mod_ose', $arbitration->ref)) . '</h1>'
        . $OUTPUT->render(new arbitration_dossier($context, $arbitration, $agent, $tools, true))
        . ($aids ? $OUTPUT->render(new arbitration_aids($aids, true)) : '') . '</body></html>';
    $path = arbitration_evidence::dossier($context, $campaign, $arbitration, $summary);
    send_temp_file($path, clean_filename(get_string('evidencedossierfile', 'mod_ose', $arbitration->ref)) . '.zip');
}

$canadd = has_capability('mod/ose:verify', $context) && $campaign->state !== campaign_manager::STATE_CLOTUREE;
$form = null;
if ($canadd) {
    $form = new arbitration_evidence_form($pageurl, ['arbitrationid' => $arbitration->id]);
    $draftid = file_get_submitted_draft_itemid('evidence');
    $options = arbitration_evidence_form::options();
    file_prepare_draft_area($draftid, $context->id, 'mod_ose', arbitration_evidence::AREA, null, $options);
    $form->set_data(['evidence' => $draftid]);
    if ($data = $form->get_data()) {
        $count = arbitration_evidence::attach(
            $context,
            $campaign,
            $arbitration,
            (int) $data->evidence,
            (string) ($data->evidencenote ?? ''),
            (int) $USER->id
        );
        redirect(
            $pageurl,
            get_string('arbitrationevidenceadded', 'mod_ose', $count),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

$name = trim($agent->lastname . ' ' . $agent->firstname);
echo ose_page_header($cm, $context, get_string('evidencedossierof', 'mod_ose', $arbitration->ref));
$links = [get_string('arbitrations', 'mod_ose') => new moodle_url('/mod/ose/arbitrations.php', $base)];
if (has_capability('mod/ose:verify', $context)) {
    $links[get_string('evidenceagent', 'mod_ose', $name)] = new moodle_url('/mod/ose/verify_agent.php', $base
        + ['agentid' => $agent->id]);
}
$links[get_string('evidencedownload', 'mod_ose')] = new moodle_url($pageurl, ['download' => 1]);
echo html_writer::div(ose_render_actions($links, 'btn btn-secondary mr-1 mb-1'), 'mb-3');

echo $OUTPUT->render(new arbitration_dossier($context, $arbitration, $agent, $tools));

echo $OUTPUT->heading(get_string('aidfrozenheading', 'mod_ose'), 3);
if ($aids) {
    echo $OUTPUT->render(new arbitration_aids($aids, true));
} else {
    echo $OUTPUT->notification(get_string('aidnone', 'mod_ose'), 'info', false);
}

if ($form) {
    echo $OUTPUT->heading(get_string('arbitrationevidenceadd', 'mod_ose'), 3);
    $form->display();
}
echo $OUTPUT->footer();
