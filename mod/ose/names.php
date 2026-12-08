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
 * Noms à rapprocher : noms lus dans les sources et reconnus pour aucun agent. Le gestionnaire
 * choisit un agent, déclare un intervenant extérieur ou ignore ; sa décision devient un alias.
 * La page liste aussi les alias de la campagne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\matching\name_matcher;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$view = optional_param('view', 'queue', PARAM_ALPHA);
$search = trim(optional_param('search', '', PARAM_TEXT));
$status = optional_param('status', name_matcher::STATUS_PENDING, PARAM_ALPHA);
$deletealias = optional_param('deletealias', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$page = optional_param('page', 0, PARAM_INT);
$sort = optional_param('tsort', '', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$view = $view === 'aliases' ? 'aliases' : 'queue';
$baseurl = new moodle_url('/mod/ose/names.php', ['id' => $cm->id, 'campaignid' => $campaign->id, 'view' => $view]);
// Tri sur une liste blanche de colonnes ; l'identifiant départage les égalités. L'ordre par défaut
// reste celui d'avant : nom écrit pour la file, clé pour les alias.
$sortcolumns = $view === 'queue' ? ['rawname' => 'rawname', 'source' => 'source']
    : ['normkey' => 'normkey', 'outcome' => 'outcome'];
$sort = isset($sortcolumns[$sort]) ? $sort : array_key_first($sortcolumns);
$sorturl = new moodle_url($baseurl, array_filter(['search' => $search, 'status' => $view === 'queue' ? $status : '']));
$listurl = new moodle_url($sorturl, ['tsort' => $sort, 'tdir' => $dir]);
$order = $sortcolumns[$sort] . ' ' . $dir . ', id ' . $dir;
// Les actions reviennent à la page de la liste où elles ont été lancées.
$listreturn = (new moodle_url($listurl, ['page' => $page]))->out_as_local_url(false);
$returnurl = ose_get_returnurl($baseurl);
$PAGE->set_url($listurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('names', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

if ($deletealias) {
    $alias = $DB->get_record('ose_alias', ['id' => $deletealias, 'campaignid' => $campaign->id], '*', MUST_EXIST);
    if ($confirm && confirm_sesskey()) {
        \mod_ose\local\campaign_manager::require_not_closed($campaign);
        $DB->delete_records('ose_alias', ['id' => $alias->id]);
        \mod_ose\local\journal::add($ose->id, $campaign->id, 'alias_deleted', 'alias', $alias->id, ['key' => $alias->normkey]);
        redirect(
            $returnurl,
            get_string('aliasdeleted', 'mod_ose', s($alias->normkey)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo ose_page_header($cm, $context, get_string('names', 'mod_ose'));
    echo $OUTPUT->confirm(
        get_string('aliasdeleteconfirm', 'mod_ose', s($alias->normkey)),
        new moodle_url($baseurl, ['deletealias' => $alias->id, 'confirm' => 1,
            'returnurl' => $returnurl->out_as_local_url(false)]),
        $returnurl
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, get_string('names', 'mod_ose'));

$tabs = [];
foreach (['queue' => 'namesqueue', 'aliases' => 'aliases'] as $key => $string) {
    $tabs[] = new tabobject($key, new moodle_url($baseurl, ['view' => $key]), get_string($string, 'mod_ose'));
}
echo $OUTPUT->tabtree($tabs, $view);

$agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id], '', 'id, lastname, firstname');
$agentname = static function ($agentid) use ($agents): string {
    return isset($agents[$agentid]) ? s($agents[$agentid]->lastname . ' ' . $agents[$agentid]->firstname) : '–';
};
$like = '%' . $DB->sql_like_escape(name_matcher::normalise($search)) . '%';

if ($view === 'queue') {
    $selects = ['status' => ['label' => get_string('namestatus', 'mod_ose'), 'selected' => $status, 'options' => [
        name_matcher::STATUS_PENDING => get_string('namestatus_pending', 'mod_ose'),
        name_matcher::STATUS_RESOLVED => get_string('namestatus_resolved', 'mod_ose'),
    ]]];
    $form = new list_filters($baseurl, ['status'], $search, get_string('namesearch', 'mod_ose'), $selects);
    echo $OUTPUT->render($form);

    $where = 'campaignid = :campaignid AND status = :status AND ' . $DB->sql_like('normkey', ':search', false, false);
    $params = ['campaignid' => $campaign->id, 'status' => $status, 'search' => $like];
    $total = $DB->count_records_select('ose_unmatched', $where, $params);
    $entries = $DB->get_records_select(
        'ose_unmatched',
        $where,
        $params,
        $order,
        '*',
        $page * OSE_LIST_PERPAGE,
        OSE_LIST_PERPAGE
    );
    if (!$entries) {
        echo $OUTPUT->notification(get_string('namesnone', 'mod_ose'), 'info');
    } else {
        $matcher = new name_matcher($campaign->id);
        $table = new html_table();
        $table->attributes['class'] = 'generaltable';
        $table->head = [ose_sort_header($sorturl, 'rawname', get_string('namewritten', 'mod_ose'), $sort, $dir),
            ose_sort_header($sorturl, 'source', get_string('namesource', 'mod_ose'), $sort, $dir),
            get_string('namelines', 'mod_ose'), get_string('nameproposals', 'mod_ose'), get_string('namestatus', 'mod_ose'),
            get_string('actions')];
        foreach ($entries as $entry) {
            $pending = $entry->status === name_matcher::STATUS_PENDING;
            $proposals = $pending ? array_map($agentname, array_keys($matcher->proposals($entry->rawname))) : [];
            $refs = json_decode((string) $entry->linerefs, true) ?: [];
            $table->data[] = [
                s($entry->rawname),
                s($entry->source),
                s(implode(', ', $refs)),
                $proposals ? implode(', ', $proposals) : '–',
                ose_render_status_badge(
                    get_string('namestatus_' . $entry->status, 'mod_ose'),
                    $pending ? 'badge-warning' : 'badge-success'
                ),
                ose_render_actions($pending ? [get_string('nameresolve', 'mod_ose') => new moodle_url(
                    '/mod/ose/name_resolve.php',
                    ['id' => $cm->id, 'campaignid' => $campaign->id, 'entryid' => $entry->id,
                    'returnurl' => $listreturn]
                )] : []),
            ];
        }
        echo html_writer::table($table);
        echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $listurl);
    }
} else {
    $form = new list_filters($baseurl, [], $search, get_string('namesearch', 'mod_ose'), []);
    echo $OUTPUT->render($form);

    $where = 'campaignid = :campaignid AND ' . $DB->sql_like('normkey', ':search', false, false);
    $params = ['campaignid' => $campaign->id, 'search' => $like];
    $total = $DB->count_records_select('ose_alias', $where, $params);
    $aliases = $DB->get_records_select('ose_alias', $where, $params, $order, '*', $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE);
    if (!$aliases) {
        echo $OUTPUT->notification(get_string('aliasesnone', 'mod_ose'), 'info');
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable';
        $table->head = [ose_sort_header($sorturl, 'normkey', get_string('aliaskey', 'mod_ose'), $sort, $dir),
            ose_sort_header($sorturl, 'outcome', get_string('aliasoutcome', 'mod_ose'), $sort, $dir),
            get_string('agent', 'mod_ose'), get_string('actions')];
        foreach ($aliases as $alias) {
            $table->data[] = [
                s($alias->normkey),
                ose_render_status_badge(
                    get_string('nameoutcome_' . $alias->outcome, 'mod_ose'),
                    $alias->outcome === name_matcher::OUTCOME_AGENT ? 'badge-success' : 'badge-secondary'
                ),
                $agentname($alias->agentid),
                ose_render_actions([get_string('delete') => new moodle_url($baseurl, ['deletealias' => $alias->id,
                    'returnurl' => $listreturn])]),
            ];
        }
        echo html_writer::table($table);
        echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $listurl);
    }
}

echo $OUTPUT->footer();
