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
use mod_ose\output\data_list;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$batchid = required_param('batchid', PARAM_INT);
$show = optional_param('show', 'issues', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$status = optional_param('status', '', PARAM_ALPHA);
$sort = optional_param('tsort', 'linenum', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';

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
// La page appelante (liste des sources, mes dépôts…) reste celle du bouton « Retour » d'un lot à l'autre.
$returnurl = ose_get_returnurl(new moodle_url($manages ? '/mod/ose/sources.php' : '/mod/ose/deposits.php', $params));
$back = ['returnurl' => $returnurl->out_as_local_url(false)];
$pageurl = new moodle_url('/mod/ose/batch.php', ['id' => $cm->id, 'batchid' => $batch->id, 'show' => $show] + $back);
// Lignes : filtres en GET, tri sur une liste blanche de colonnes, pagination en SQL.
$statuses = [analyser::STATUS_OK, analyser::STATUS_ANOMALY, analyser::STATUS_UNMATCHED, analyser::STATUS_EXTERNAL,
    analyser::STATUS_IGNORED, analyser::STATUS_TOCHECK];
$status = in_array($status, $statuses, true) ? $status : '';
$sortcolumns = ['linenum' => 'linenum', 'sheet' => 'sheet', 'rawname' => 'rawname', 'status' => 'status'];
$sort = isset($sortcolumns[$sort]) ? $sort : 'linenum';
$filterurl = new moodle_url($pageurl, array_filter(['search' => $search, 'status' => $status]));
$listurl = new moodle_url($filterurl, ['tsort' => $sort, 'tdir' => $dir]);
$title = get_string('batchreportof', 'mod_ose', format_string($sourcedef->title));
$PAGE->set_url($listurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, $title);

$users = \mod_ose\local\responsibility::user_menu($context);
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
// La décision revient au rapport tel qu'il est affiché.
$decideurl = new moodle_url('/mod/ose/batch_decide.php', ['id' => $cm->id, 'batchid' => $batch->id,
    'returnurl' => $listurl->out_as_local_url(false)]);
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
        'sourcedefid' => $sourcedef->id] + $back);
    $key = $batch->state === batch_manager::STATE_REJECTED ? 'depositfixfile' : 'depositagain';
    $actions[get_string($key, 'mod_ose')] = new moodle_url('/mod/ose/deposit.php', $params + ['sourcedefid' => $sourcedef->id]
        + $back);
}
if ($live && \mod_ose\local\source\line_reassigner::can_use($context, $campaign, (int) $USER->id)) {
    $actions[get_string('reassigntitle', 'mod_ose')] = new moodle_url('/mod/ose/reassign.php', $params + [
        'sourcedefid' => $sourcedef->id]);
}
if ($fromconnector && $manages) {
    $actions[get_string('adminconnectors', 'mod_ose')] = new moodle_url('/mod/ose/connectors.php', $params);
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
        $items[get_string('batchcount_' . $key, 'mod_ose')] = $value;
    }
    echo $OUTPUT->render(new \mod_ose\output\counters(get_string('batchcounters', 'mod_ose'), $items));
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
if ($status !== '') {
    $where .= ' AND status = :status';
    $sqlparams['status'] = $status;
}
if ($search !== '') {
    $where .= ' AND (' . $DB->sql_like('rawname', ':search1', false, false) . ' OR '
        . $DB->sql_like('sheet', ':search2', false, false) . ' OR ' . $DB->sql_like('data', ':search3', false, false) . ')';
    $sqlparams['search1'] = $sqlparams['search2'] = $sqlparams['search3'] = '%' . $DB->sql_like_escape($search) . '%';
}
$total = $DB->count_records_select('ose_source_line', $where, $sqlparams);
$lines = $DB->get_records_select(
    'ose_source_line',
    $where,
    $sqlparams,
    $sortcolumns[$sort] . ' ' . $dir . ', linenum ' . $dir . ', id ' . $dir,
    '*',
    $page * OSE_LIST_PERPAGE,
    OSE_LIST_PERPAGE
);

echo $OUTPUT->heading(get_string($show === 'all' ? 'batchlinesall' : 'batchlinesissues', 'mod_ose'), 3);
echo html_writer::div(ose_render_actions([
    get_string($show === 'all' ? 'batchshowissues' : 'batchshowall', 'mod_ose')
        => new moodle_url($filterurl, ['show' => $show === 'all' ? 'issues' : 'all']),
]), 'mb-2');
$statusmenu = ['' => get_string('all')];
foreach ($statuses as $option) {
    $statusmenu[$option] = get_string('linestatus_' . $option, 'mod_ose');
}
$form = new list_filters($pageurl, ['status'], $search, get_string('listsearch', 'mod_ose'), [
    'status' => ['label' => get_string('status'), 'options' => $statusmenu, 'selected' => $status],
]);
// Sans aucune ligne à montrer ni filtre en cours, le formulaire n'aurait rien à filtrer.
if ($lines || $search !== '' || $status !== '') {
    echo $OUTPUT->render($form);
}
if (!$lines) {
    $empty = $search !== '' || $status !== '' ? get_string('listnomatch', 'mod_ose')
        : get_string($summary ? 'batchnoissue' : 'batchnolines', 'mod_ose');
    echo $OUTPUT->notification($empty, 'info');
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
    $table->head = [
        ose_sort_header($filterurl, 'linenum', get_string('importline', 'mod_ose'), $sort, $dir),
        ose_sort_header($filterurl, 'sheet', get_string('batchsheet', 'mod_ose'), $sort, $dir),
        ose_sort_header($filterurl, 'rawname', get_string('batchperson', 'mod_ose'), $sort, $dir),
        ose_sort_header($filterurl, 'status', get_string('status'), $sort, $dir),
        get_string('batchreason', 'mod_ose'),
        get_string('batchcontent', 'mod_ose'),
    ];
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
    echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $listurl);
}

// Dépôts successifs de cette source : rien n'est supprimé.
$history = batch_manager::history((int) $sourcedef->id);
if (count($history) > 1) {
    echo $OUTPUT->heading(get_string('batchhistory', 'mod_ose'), 3);
    // Seconde liste de la page : ses paramètres sont préfixés pour ne pas se mêler à ceux des lignes.
    $list = new data_list($listurl, [
        'deposited' => get_string('batchdeposited', 'mod_ose'),
        'depositor' => get_string('batchdepositor', 'mod_ose'),
        'state' => get_string('status'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], ['prefix' => 'h', 'search' => null, 'caption' => get_string('batchhistory', 'mod_ose')]);
    foreach ($history as $past) {
        $name = $users[$past->userid] ?? fullname(core_user::get_user($past->userid));
        $list->add((object) ['batch' => $past, 'name' => $name], [
            'deposited' => (int) $past->timesubmitted,
            'depositor' => $name,
            'state' => get_string('sourcestatus_' . $past->state, 'mod_ose'),
        ]);
    }
    $list->cells(static function (stdClass $row) use ($batch, $pageurl): array {
        $past = $row->batch;
        return [
            'deposited' => userdate($past->timesubmitted),
            'depositor' => s($row->name),
            'state' => ose_source_status_badge($past->state),
            'actions' => $past->id == $batch->id ? get_string('batchthisone', 'mod_ose') : ose_render_actions([
                get_string('depositreport', 'mod_ose') => new moodle_url($pageurl, ['batchid' => $past->id]),
            ]),
        ];
    });
    echo $list->out($OUTPUT);
}

echo $OUTPUT->footer();
