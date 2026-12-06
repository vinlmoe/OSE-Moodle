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
use mod_ose\local\source\grid;
use mod_ose\local\source\source_type;
use mod_ose\local\source\sourcedef_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$sourcedefid = required_param('sourcedefid', PARAM_INT);
$gridpage = optional_param('gridpage', 0, PARAM_INT);
$extra = max(0, optional_param('extra', grid::STEP, PARAM_INT));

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
// Le retour se fait vers la page appelante, qui suit chaque formulaire de la page.
$listurl = ose_get_returnurl($listurl);
$pageurl->param('returnurl', $listurl->out_as_local_url(false));
$title = get_string('depositgridof', 'mod_ose', format_string($sourcedef->title));
$PAGE->set_url(new moodle_url($pageurl, ['gridpage' => $gridpage, 'extra' => $extra]));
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

// Lignes en cours : le brouillon de grille, sinon le dépôt en vigueur, qu'il vienne d'un fichier ou de la grille.
// Saisie par l'enseignant : son propre lot, l'agent rempli d'office, les seules valeurs permises.
$self = sourcedef_manager::is_self($sourcedef);
$fixed = [];
$allowed = [];
if ($self) {
    $selfagent = sourcedef_manager::self_agent((int) $campaign->id, (int) $USER->id);
    if (!$selfagent) {
        throw new moodle_exception('selfnoagent', 'mod_ose');
    }
    $fixed = ['agent' => $selfagent->lastname . ' ' . $selfagent->firstname];
    $allowed = sourcedef_manager::restrictions($sourcedef);
}
$draft = batch_manager::grid_draft($sourcedef->id, $USER->id);
$current = $self ? batch_manager::current_own($sourcedef->id, (int) $USER->id) : batch_manager::current($sourcedef->id);
if ($draft) {
    $rows = (array) json_decode((string) $draft->content, true);
    $base = 'd' . $draft->id;
} else if ($current) {
    $rows = (array) json_decode((string) $DB->get_field('ose_source_batch', 'content', ['id' => $current->id]), true);
    $base = 'c' . $current->id;
} else {
    // Continuité : la première saisie reprend les lignes du prévisionnel validé qui entrent dans les restrictions.
    $rows = $self ? \mod_ose\local\plan\plan_manager::grid_rows($campaign, $sourcedef, $selfagent) : [];
    $base = 'n';
}
$rows = array_values($rows);

// Pages : les lignes vides à remplir suivent les lignes en cours, sur la dernière page.
$perpage = grid::perpage($type);
$total = count($rows);
$pages = max(1, (int) ceil(($total + $extra) / $perpage));
$gridpage = min(max(0, $gridpage), $pages - 1);
$start = $gridpage * $perpage;
$count = max(0, min($perpage, $total - $start));
$blank = max(0, min($perpage - $count, $total + $extra - $start - $count));

$messages = grid::check($campaign, $type, $rows);
// Listes filtrées au clavier dans les cellules ; sans JavaScript, les listes de données suffisent.
$PAGE->requires->js_call_amd('mod_ose/grid_fill', 'init', [get_string('gridcopied', 'mod_ose')]);
$PAGE->requires->js_call_amd('mod_ose/combobox', 'init', [[
    'count' => get_string('gridsuggestions', 'mod_ose'),
    'none' => get_string('gridnosuggestion', 'mod_ose'),
]]);
$table = $OUTPUT->render_from_template('mod_ose/deposit_grid', grid::context(
    $type,
    $rows,
    $start,
    $count,
    $blank,
    $messages,
    $self ? [] : grid::agent_names((int) $campaign->id),
    $fixed,
    $allowed
));
$form = new deposit_grid_form(new moodle_url($pageurl, ['gridpage' => $gridpage, 'extra' => $extra]), [
    'table' => $table,
    'gridstart' => $start,
    'gridexisting' => $count,
    'gridshown' => $count + $blank,
    'gridbase' => $base,
    'extra' => $extra,
    'hasdraft' => (bool) $draft,
    'page' => $gridpage,
    'pages' => $pages,
]);
$draftitemid = file_get_submitted_draft_itemid('attachments');
file_prepare_draft_area(
    $draftitemid,
    $context->id,
    'mod_ose',
    batch_manager::AREA_ATTACHMENT,
    $draft->id ?? ($current->id ?? null),
    deposit_form::attachment_options()
);
$form->set_data(['attachments' => $draftitemid]);

if ($form->is_cancelled()) {
    redirect($listurl);
}
if ($data = $form->get_data()) {
    if ($data->gridbase !== $base) {
        // Un dépôt ou un brouillon est arrivé entre l'affichage et l'envoi : rien n'est fusionné à l'aveugle.
        redirect($pageurl, get_string('gridchanged', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
    if (!empty($data->discard)) {
        if ($draft) {
            batch_manager::delete_draft($draft, $context);
        }
        redirect($pageurl, get_string('griddiscarded', 'mod_ose'), null, \core\output\notification::NOTIFY_INFO);
    }
    $cells = [];
    foreach (array_keys($type->fields()) as $field) {
        $cells[$field] = optional_param_array('f_' . $field, [], PARAM_TEXT);
    }
    // « Recopier » : les cellules vides de la ligne reçoivent la ligne du dessus.
    $copyabove = optional_param('copyabove', -1, PARAM_INT);
    if ($copyabove >= (int) $data->gridstart && $copyabove < (int) $data->gridstart + (int) $data->gridshown) {
        $cells = grid::copy_above($type, $cells, $rows, $copyabove, (int) $data->gridstart);
    }
    $posted = grid::posted(
        $type,
        $cells,
        optional_param_array('del', [], PARAM_BOOL),
        optional_param_array('sheet', [], PARAM_TEXT),
        (int) $data->gridstart,
        (int) $data->gridshown
    );
    $rows = grid::merge($rows, (int) $data->gridstart, (int) $data->gridexisting, $posted);
    foreach ($fixed as $field => $value) {
        foreach ($rows as &$row) {
            $row['data'][$field] = $value;
        }
        unset($row);
    }
    $draft = $draft ?: batch_manager::create_draft($sourcedef, $USER->id, batch_manager::ORIGIN_GRID);
    file_save_draft_area_files(
        $data->attachments,
        $context->id,
        'mod_ose',
        batch_manager::AREA_ATTACHMENT,
        $draft->id,
        deposit_form::attachment_options()
    );
    batch_manager::save_rows($draft, $rows);

    if (!empty($data->submitbutton)) {
        if (!$rows) {
            redirect($pageurl, get_string('error:gridempty', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
        }
        batch_manager::submit((int) $draft->id, $rows);
        redirect(
            new moodle_url('/mod/ose/batch.php', $params + ['batchid' => $draft->id]),
            get_string('depositdone', 'mod_ose'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $target = $gridpage;
    $newextra = grid::STEP;
    if ($copyabove >= 0) {
        // Même page, mêmes lignes vides : la saisie continue sous la ligne recopiée.
        $newextra = max(grid::STEP, (int) $data->extra);
    } else if (!empty($data->gotoprev)) {
        $target--;
    } else if (!empty($data->gotonext)) {
        $target++;
    } else if (!empty($data->addrows)) {
        // Les nouvelles lignes vides sont sur la dernière page : on y va.
        $newextra = (int) $data->extra + grid::STEP;
        $target = intdiv(count($rows) + $newextra - 1, $perpage);
    }
    $next = new moodle_url($pageurl, ['gridpage' => max(0, $target), 'extra' => $newextra]);
    if (!empty($data->savecheck)) {
        redirect($next, get_string('griddraftsaved', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($next);
}

echo ose_page_header($cm, $context, $title);
if ($self) {
    // L'enseignant n'a que faire des codes de source : les consignes, ce qu'il peut saisir, comment.
    if (trim((string) $sourcedef->instructions) !== '') {
        $instructions = format_text((string) $sourcedef->instructions, FORMAT_MOODLE, ['context' => $context]);
        echo $OUTPUT->box($instructions, 'generalbox ose-self-instructions');
    }
    echo $OUTPUT->notification(get_string('selfgrid_help', 'mod_ose', s(sourcedef_manager::format_restrictions($allowed)
        ?: get_string('selfnorestriction', 'mod_ose'))), 'info', false);
} else {
    echo html_writer::tag('p', s($type->code() . ' - ' . $type->title()));
    echo html_writer::tag('p', s($type->help()));
    echo html_writer::tag('p', get_string('depositgrid_help', 'mod_ose'));
}
if ($draft) {
    echo $OUTPUT->notification(get_string('griddraftfrom', 'mod_ose', userdate($draft->timemodified)), 'info');
} else if ($current) {
    echo $OUTPUT->notification(get_string('gridcurrentfrom', 'mod_ose', (object) [
        'date' => userdate($current->timesubmitted ?: $current->timecreated),
        'origin' => get_string('batchorigin_' . $current->origin, 'mod_ose'),
        'count' => $total,
    ]), 'info');
}
if ($messages) {
    echo $OUTPUT->notification(get_string('gridissues', 'mod_ose', count($messages)), 'warning');
}
$form->display();
echo $OUTPUT->footer();
