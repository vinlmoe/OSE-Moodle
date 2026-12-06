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
 * Rapport d'analyse d'un dépôt : les compteurs d'abord, puis la liste des anomalies avec leur
 * numéro de ligne et leur raison. Le déposant y corrige, le gestionnaire y décide.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\sourcedef_manager;

$id = required_param('id', PARAM_INT);
$batchid = required_param('batchid', PARAM_INT);
$show = optional_param('show', 'issues', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$sql = "SELECT b.*
          FROM {ose_source_batch} b
          JOIN {ose_campaign} c ON c.id = b.campaignid
         WHERE b.id = :id AND c.oseid = :oseid";
$batch = $DB->get_record_sql($sql, ['id' => $batchid, 'oseid' => $ose->id], MUST_EXIST);
// Un déposant ne lit que les lots des sources qui lui sont confiées.
if (!batch_manager::can_view($context, $batch, $USER->id)) {
    throw new required_capability_exception($context, 'mod/ose:deposit', 'nopermissions', '');
}
$campaign = ose_require_campaign($ose, $cm, (int) $batch->campaignid);
$sourcedef = sourcedef_manager::get((int) $batch->sourcedefid, $campaign->id);
$manages = has_capability('mod/ose:managesources', $context);

$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
// La page d'où l'on vient (liste des sources, Mes actions, dépôts) reste la destination du
// retour, d'un dépôt contrôlé au suivant.
$returnurl = ose_get_returnurl(new moodle_url($manages ? '/mod/ose/sources.php' : '/mod/ose/deposits.php', $params));
$pageurl = new moodle_url('/mod/ose/batch.php', ['id' => $cm->id, 'batchid' => $batch->id, 'show' => $show,
    'returnurl' => $returnurl->out_as_local_url(false)]);
$title = get_string('batchreportof', 'mod_ose', format_string($sourcedef->title));
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, $title);

$users = ose_user_menu($context);
$depositor = $users[$batch->userid] ?? fullname(core_user::get_user($batch->userid));
echo html_writer::tag('p', ose_source_status_badge($batch->state) . ' ' . get_string('batchdepositedby', 'mod_ose', (object) [
    'user' => s($depositor),
    'date' => userdate($batch->timesubmitted ?: $batch->timecreated),
    'origin' => get_string('batchorigin_' . $batch->origin, 'mod_ose'),
]));

if ($batch->state === batch_manager::STATE_REJECTED) {
    echo $OUTPUT->notification(get_string('batchrejectedbecause', 'mod_ose', s($batch->rejectreason)), 'error');
} else if ($batch->state === batch_manager::STATE_REPLACED && $batch->replacedby) {
    echo $OUTPUT->notification(html_writer::link(
        new moodle_url($pageurl, ['batchid' => $batch->replacedby]),
        get_string('batchreplacedby', 'mod_ose')
    ), 'info');
} else if ($batch->state === batch_manager::STATE_SUBMITTED) {
    echo $OUTPUT->notification(get_string('batchanalysispending', 'mod_ose'), 'info');
} else if ($batch->state === batch_manager::STATE_DRAFT) {
    echo $OUTPUT->notification(get_string('batchisdraft', 'mod_ose'), 'info');
}

// Fichier déposé et pièces jointes.
$files = ose_batch_file_links($context, (int) $batch->id, batch_manager::AREA_FILE);
$attachments = ose_batch_file_links($context, (int) $batch->id, batch_manager::AREA_ATTACHMENT);
if ($files) {
    echo html_writer::tag('p', get_string('batchfile', 'mod_ose', implode(', ', $files)));
}
if ($attachments) {
    echo html_writer::tag('p', get_string('batchattachments', 'mod_ose', implode(', ', $attachments)));
}

// Actions : une principale selon le rôle et l'état.
$actions = [];
$decideurl = new moodle_url('/mod/ose/batch_decide.php', ['id' => $cm->id, 'batchid' => $batch->id,
    'returnurl' => $returnurl->out_as_local_url(false)]);
$live = !in_array($batch->state, [batch_manager::STATE_REPLACED, batch_manager::STATE_DRAFT], true);
if ($manages && $batch->state === batch_manager::STATE_CHECKED) {
    $actions[get_string('batchaccept', 'mod_ose')] = new moodle_url($decideurl, ['action' => 'accept']);
    $actions[get_string('batchreject', 'mod_ose')] = new moodle_url($decideurl, ['action' => 'reject']);
    $actions[get_string('batchreanalyse', 'mod_ose')] = new moodle_url($decideurl, ['action' => 'reanalyse']);
}
$fromconnector = in_array($sourcedef->sourcetype, \mod_ose\local\source\source_type::connector_codes(), true);
if ($live && !$fromconnector && batch_manager::can_deposit($context, $campaign, $sourcedef, $USER->id)) {
    // Corriger ou compléter en ligne reprend les lignes de ce dépôt ; un nouveau fichier les remplace toutes.
    $actions[get_string('depositeditgrid', 'mod_ose')] = new moodle_url('/mod/ose/deposit_grid.php', $params + [
        'sourcedefid' => $sourcedef->id]);
    $key = $batch->state === batch_manager::STATE_REJECTED ? 'depositfixfile' : 'depositagain';
    $actions[get_string($key, 'mod_ose')] = new moodle_url('/mod/ose/deposit.php', $params + ['sourcedefid' => $sourcedef->id]);
}
if ($live && \mod_ose\local\source\line_reassigner::can_use($context, $campaign, (int) $USER->id)) {
    $actions[get_string('reassigntitle', 'mod_ose')] = new moodle_url('/mod/ose/reassign.php', $params + [
        'sourcedefid' => $sourcedef->id]);
}
if ($fromconnector && $manages) {
    $actions[get_string('adminconnectors', 'mod_ose')] = new moodle_url('/mod/ose/connectors.php', $params);
}
$nextid = $manages ? batch_manager::next_to_check((int) $campaign->id, (int) $batch->id) : null;
if ($nextid) {
    $actions[get_string('batchnexttocheck', 'mod_ose')] = new moodle_url($pageurl, ['batchid' => $nextid, 'show' => 'issues',
        'page' => 0]);
}
$actions[get_string('back')] = $returnurl;
echo html_writer::div(ose_render_actions($actions, 'btn btn-secondary mr-1 mb-1'), 'mb-3');

// Compteurs.
$summary = (array) json_decode((string) $batch->report, true);
if ($summary) {
    $items = [];
    foreach ($summary as $key => $value) {
        // Les propositions à vérifier ne concernent que les lots d'un connecteur.
        if ($key === analyser::STATUS_TOCHECK && !$value) {
            continue;
        }
        $items[] = ['label' => get_string('batchcount_' . $key, 'mod_ose'), 'value' => $value];
    }
    echo $OUTPUT->render_from_template('mod_ose/counters', ['caption' => get_string('batchcounters', 'mod_ose'),
        'items' => $items]);
    if ($manages && !empty($summary[analyser::STATUS_UNMATCHED])) {
        echo html_writer::tag('p', html_writer::link(
            new moodle_url('/mod/ose/names.php', $params),
            get_string('batchunmatchedhint', 'mod_ose', $summary[analyser::STATUS_UNMATCHED])
        ));
    }
}

// Lignes : par défaut celles qui demandent l'attention.
$where = 'batchid = :batchid';
$sqlparams = ['batchid' => $batch->id];
if ($show !== 'all') {
    $where .= ' AND (status IN (:anomaly, :unmatched) OR outofperiod = 1)';
    $sqlparams += ['anomaly' => analyser::STATUS_ANOMALY, 'unmatched' => analyser::STATUS_UNMATCHED];
}
$total = $DB->count_records_select('ose_source_line', $where, $sqlparams);
$lines = $DB->get_records_select(
    'ose_source_line',
    $where,
    $sqlparams,
    'linenum ASC, id ASC',
    '*',
    $page * OSE_LIST_PERPAGE,
    OSE_LIST_PERPAGE
);

echo $OUTPUT->heading(get_string($show === 'all' ? 'batchlinesall' : 'batchlinesissues', 'mod_ose'), 3);
echo html_writer::div(ose_render_actions([
    get_string($show === 'all' ? 'batchshowissues' : 'batchshowall', 'mod_ose')
        => new moodle_url($pageurl, ['show' => $show === 'all' ? 'issues' : 'all']),
]), 'mb-2');
if (!$lines) {
    echo $OUTPUT->notification(get_string($summary ? 'batchnoissue' : 'batchnolines', 'mod_ose'), 'info');
} else {
    $classes = [analyser::STATUS_OK => 'badge-success', analyser::STATUS_ANOMALY => 'badge-danger',
        analyser::STATUS_UNMATCHED => 'badge-warning', analyser::STATUS_EXTERNAL => 'badge-secondary',
        analyser::STATUS_IGNORED => 'badge-secondary', analyser::STATUS_TOCHECK => 'badge-info'];
    $type = \mod_ose\local\source\source_type::create(
        $sourcedef->sourcetype,
        \mod_ose\local\config\config_manager::content($campaign->id),
        (int) $campaign->id
    );
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('importline', 'mod_ose'), get_string('batchsheet', 'mod_ose'), get_string('batchperson', 'mod_ose'),
        get_string('status'), get_string('batchreason', 'mod_ose'), get_string('batchcontent', 'mod_ose')];
    foreach ($lines as $line) {
        $reasons = array_filter(explode("\n", (string) $line->messages), 'strlen');
        if ($line->outofperiod) {
            $reasons[] = get_string('sourceoutofperiod', 'mod_ose');
        }
        if ($line->status === analyser::STATUS_UNMATCHED) {
            $reasons[] = get_string('sourceunmatched', 'mod_ose');
        }
        if ($line->reassignid) {
            $reasons[] = get_string('linereassigned', 'mod_ose');
        }
        $badges = ose_render_status_badge(get_string('linestatus_' . $line->status, 'mod_ose'), $classes[$line->status]);
        if ($line->outofperiod) {
            $badges .= ' ' . ose_render_status_badge(get_string('lineoutofperiod', 'mod_ose'), 'badge-warning');
        }
        $table->data[] = [
            $line->linenum,
            s($line->sheet),
            s($line->rawname),
            $badges,
            s(implode(' ', $reasons)),
            s($type->describe((array) json_decode((string) $line->data, true))),
        ];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
}

// Dépôts successifs de cette source : rien n'est supprimé.
$history = batch_manager::history((int) $sourcedef->id);
if (count($history) > 1) {
    echo $OUTPUT->heading(get_string('batchhistory', 'mod_ose'), 3);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('batchdeposited', 'mod_ose'), get_string('batchdepositor', 'mod_ose'), get_string('status'),
        get_string('actions')];
    foreach ($history as $past) {
        $table->data[] = [
            userdate($past->timesubmitted),
            s($users[$past->userid] ?? fullname(core_user::get_user($past->userid))),
            ose_source_status_badge($past->state),
            $past->id == $batch->id ? get_string('batchthisone', 'mod_ose') : ose_render_actions([
                get_string('depositreport', 'mod_ose') => new moodle_url($pageurl, ['batchid' => $past->id]),
            ]),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();

/**
 * Liens vers les fichiers d'un lot de dépôt.
 *
 * @param context $context Contexte de l'activité.
 * @param int $batchid Lot.
 * @param string $area Zone de fichiers.
 * @return string[] Liens HTML.
 */
function ose_batch_file_links(context $context, int $batchid, string $area): array {
    $links = [];
    foreach (get_file_storage()->get_area_files($context->id, 'mod_ose', $area, $batchid, 'filename', false) as $file) {
        $url = moodle_url::make_pluginfile_url($context->id, 'mod_ose', $area, $batchid, '/', $file->get_filename(), true);
        $links[] = html_writer::link($url, s($file->get_filename()));
    }
    return $links;
}
