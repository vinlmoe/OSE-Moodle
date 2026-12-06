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
 * Tableaux partagés : enseignants référents de stage (instantané lu dans mod_stage) et rôles
 * de thèse (instantané lu dans mod_these). Lien stable pour les autres modules :
 * /mod/ose/activity_tables.php?id=<cmid>&table=referents|theses. Qui a mod/ose:viewall ou gère
 * les sources voit tout ; un enseignant ne voit que ses propres lignes.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\api\activity_tables;

$id = required_param('id', PARAM_INT);
$table = optional_param('table', activity_tables::REFERENTS, PARAM_ALPHA);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$activityid = optional_param('activity', 0, PARAM_INT);
$role = optional_param('role', '', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
if (!isset(activity_tables::TABLES[$table])) {
    $table = activity_tables::REFERENTS;
}
$all = has_any_capability(['mod/ose:viewall', 'mod/ose:managesources'], $context);

// Campagne : celle demandée, sinon celle du dernier instantané de cette activité.
$campaignid = $campaignid ?: activity_tables::latest_campaignid($table, (int) $ose->id);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id, 'table' => $table];
$filters = array_filter(['search' => $search, 'activity' => $activityid, 'role' => $role]);
$pageurl = new moodle_url('/mod/ose/activity_tables.php', $params + $filters);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('activitytable_' . $table, 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$rows = activity_tables::rows($table, (int) $campaign->id, ['search' => $search, 'activityid' => $activityid, 'role' => $role]
    + ($all ? [] : ['teacherid' => (int) $USER->id]));

if ($table === activity_tables::REFERENTS) {
    $columns = ['promotion' => get_string('activitypromotion', 'mod_ose'), 'student' => get_string('activitystudent', 'mod_ose'),
        'teacher' => get_string('activityteacher', 'mod_ose'), 'agent' => get_string('activityagent', 'mod_ose')];
    $export = static function ($row): array {
        return ['promotion' => $row->stagename, 'student' => $row->studentname, 'teacher' => $row->teachername,
            'agent' => $row->agentid ? get_string('yes') : get_string('activitynoagent', 'mod_ose')];
    };
} else {
    $columns = ['date' => get_string('activitydefense', 'mod_ose'), 'student' => get_string('activitystudent', 'mod_ose'),
        'title' => get_string('activitythesistitle', 'mod_ose'), 'role' => get_string('activityrole', 'mod_ose'),
        'teacher' => get_string('activityteacher', 'mod_ose'), 'agent' => get_string('activityagent', 'mod_ose')];
    $export = static function ($row): array {
        return ['date' => $row->defensedate ? userdate($row->defensedate, get_string('strftimedate', 'langconfig')) : '',
            'student' => $row->studentname,
            'title' => $row->confidential ? get_string('activityconfidential', 'mod_ose') : $row->title,
            'role' => get_string('activityrole_' . $row->role, 'mod_ose'), 'teacher' => $row->teachername,
            'agent' => $row->agentid ? get_string('yes') : get_string('activitynoagent', 'mod_ose')];
    };
}
if ($download !== '') {
    \core\dataformat::download_data(
        clean_filename(get_string('activitytable_' . $table, 'mod_ose') . ' ' . format_string($campaign->label)),
        $download,
        $columns,
        new ArrayIterator($rows),
        // Textes libres neutralisés : ils ne s'exécutent pas comme des formules dans le tableur.
        static function ($record, $html = false) use ($export) {
            return \mod_ose\local\output\spreadsheet_text::row($export($record, $html));
        }
    );
    die();
}

echo ose_page_header($cm, $context, get_string('activitytable_' . $table, 'mod_ose'));
$tabs = [];
foreach (array_keys(activity_tables::TABLES) as $name) {
    $tabs[] = new tabobject($name, new moodle_url('/mod/ose/activity_tables.php', ['id' => $cm->id,
        'campaignid' => $campaign->id, 'table' => $name]), get_string('activitytable_' . $name, 'mod_ose'));
}
echo $OUTPUT->tabtree($tabs, $table);

$latest = 0;
foreach ($rows as $row) {
    $latest = max($latest, (int) $row->timesnapshot);
}
echo html_writer::tag('p', get_string('activitytable_' . $table . '_help', 'mod_ose') . ' '
    . ($latest ? get_string('activitysnapshotof', 'mod_ose', userdate($latest)) : ''));
if (!$all) {
    echo $OUTPUT->notification(get_string('activityownonly', 'mod_ose'), 'info', false);
}

// Filtres, envoyés en GET.
$activitymenu = [];
foreach (activity_tables::rows($table, (int) $campaign->id, $all ? [] : ['teacherid' => (int) $USER->id]) as $row) {
    $key = $table === activity_tables::REFERENTS ? (int) $row->stageid : (int) $row->theseid;
    $activitymenu[$key] = $table === activity_tables::REFERENTS ? $row->stagename : (string) $key;
}
$filterform = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cm->id])
    . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'campaignid', 'value' => $campaign->id])
    . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'table', 'value' => $table])
    . html_writer::label(get_string('search'), 'id_activitysearch', true, ['class' => 'sr-only'])
    . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'search', 'id' => 'id_activitysearch', 'value' => $search,
        'class' => 'form-control mr-2', 'placeholder' => get_string('activitysearch', 'mod_ose')]);
if ($table === activity_tables::REFERENTS && $activitymenu) {
    $all = ['' => get_string('activityallpromotions', 'mod_ose')];
    $filterform .= html_writer::label(get_string('activitypromotion', 'mod_ose'), 'menuactivity', false, ['class' => 'sr-only']);
    $filterform .= html_writer::select($activitymenu, 'activity', $activityid ?: '', $all, ['class' => 'custom-select mr-2']);
}
if ($table === activity_tables::THESES) {
    $roles = [];
    foreach (\mod_ose\local\connector\these_connector::ROLES as $name) {
        $roles[$name] = get_string('activityrole_' . $name, 'mod_ose');
    }
    $all = ['' => get_string('activityallroles', 'mod_ose')];
    $filterform .= html_writer::label(get_string('activityrole', 'mod_ose'), 'menurole', false, ['class' => 'sr-only']);
    $filterform .= html_writer::select($roles, 'role', $role, $all, ['class' => 'custom-select mr-2']);
}
$filterform .= html_writer::tag('button', get_string('filter'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::tag('form', $filterform, ['method' => 'get', 'action' => (new moodle_url('/mod/ose/activity_tables.php'))
    ->out(false), 'class' => 'form-inline mb-3']);

if (!$rows) {
    echo $OUTPUT->notification(get_string('activitytableempty', 'mod_ose'), 'info', false);
    echo $OUTPUT->footer();
    die();
}
echo $OUTPUT->download_dataformat_selector(
    get_string('activitytableexport', 'mod_ose'),
    new moodle_url('/mod/ose/activity_tables.php'),
    'download',
    $params + $filters
);
$html = new html_table();
$html->attributes['class'] = 'generaltable ose-activity-table';
$html->head = array_values($columns);
foreach ($rows as $row) {
    $cells = array_map('s', $export($row));
    $cells['agent'] = $row->agentid ? ose_render_status_badge(get_string('yes'), 'badge-success')
        : ose_render_status_badge(get_string('activitynoagent', 'mod_ose'), 'badge-warning');
    $html->data[] = array_values($cells);
}
echo html_writer::table($html);
echo html_writer::tag('p', get_string('activityrowcount', 'mod_ose', count($rows)), ['class' => 'text-muted']);
echo $OUTPUT->footer();
