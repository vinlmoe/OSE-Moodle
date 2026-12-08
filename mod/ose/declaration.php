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
 * « Ma déclaration » : synthèse, puis une grille par rubrique. L'agent y corrige et complète sa
 * déclaration ; le responsable d'un département et le gestionnaire la lisent.
 *
 * La grille s'enregistre par ses boutons (seules les lignes de la page affichée), et cellule
 * par cellule quand JavaScript est là (mod_ose/declaration_grid). Les deux passent par les mêmes
 * règles (line_editor).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\local\declaration\line_editor;
use mod_ose\local\declaration\line_presenter;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\declaration\line_store;
use mod_ose\output\data_list;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$tab = optional_param('tab', declaration_view::TAB_SUMMARY, PARAM_ALPHANUMEXT);
$filter = optional_param('filter', '', PARAM_ALPHA);
$search = trim(optional_param('search', '', PARAM_TEXT));
$page = optional_param('page', 0, PARAM_INT);
$sort = optional_param('tsort', 'ref', PARAM_ALPHANUMEXT);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$access = declaration_view::access($context, $campaign, (int) $USER->id, $agentid);
$agent = $access->agent;
$base = ['id' => $cm->id, 'campaignid' => $campaign->id] + ($access->own ? [] : ['agentid' => $agent->id]);
$settings = $access->settings;
if (
    $tab !== declaration_view::TAB_SUMMARY && $tab !== declaration_view::TAB_TODO
        && (!$settings->rubric($tab) || in_array($tab, $access->hidden, true))
) {
    $tab = declaration_view::TAB_SUMMARY;
}
if (!array_key_exists($filter, declaration_view::filters())) {
    $filter = '';
}
$listparams = $base + ['tab' => $tab, 'filter' => $filter, 'search' => $search, 'tsort' => $sort, 'tdir' => $dir];
$pageurl = new moodle_url('/mod/ose/declaration.php', $listparams + ['page' => $page]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$heading = $access->own ? get_string('mydeclarationfor', 'mod_ose', format_string($campaign->label))
    : get_string('declarationof', 'mod_ose', s(trim($agent->lastname . ' ' . $agent->firstname)));
$PAGE->set_title(format_string($ose->name) . ' - ' . $heading);

if (!$agent) {
    echo ose_page_header($cm, $context, $heading);
    echo $OUTPUT->notification(get_string('declarationnosheet', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}

$declaration = declaration_manager::get((int) $campaign->id, (int) $agent->id);
$mode = $access->own ? declaration_manager::mode($campaign, $declaration) : declaration_manager::MODE_READONLY;
$rules = $access->rules;
$editor = new line_editor($campaign, $rules);
$presenter = (new line_presenter($rules))->with_proofs((int) $context->id);

// Enregistrement de la grille : seules les lignes de la page affichée, seules celles qui ont changé.
$failed = [];
if ($access->own && $settings->rubric($tab) && optional_param('save', 0, PARAM_BOOL) && data_submitted() && confirm_sesskey()) {
    $posted = isset($_POST['line']) && is_array($_POST['line']) ? clean_param_array($_POST['line'], PARAM_RAW_TRIMMED, true) : [];
    $versions = optional_param_array('version', [], PARAM_INT);
    $saved = 0;
    foreach ($posted as $lineid => $values) {
        $line = $DB->get_record('ose_line', ['id' => (int) $lineid, 'campaignid' => $campaign->id, 'agentid' => $agent->id]);
        if (!$line || !is_array($values)) {
            continue;
        }
        $current = $settings->fields((string) $line->rubric, (array) json_decode((string) $line->data, true)) ?? [];
        $changed = false;
        foreach ($values as $fieldid => $value) {
            $field = $settings->field((string) $line->rubric, (string) $fieldid);
            if ($field && $rules->normalise($field, $value)[0] !== ($current[$fieldid] ?? '')) {
                $changed = true;
            }
        }
        if (!$changed) {
            continue;
        }
        $result = $editor->save((int) $line->id, (int) ($versions[$lineid] ?? 0), $values, (int) $USER->id);
        if ($result->saved) {
            $saved++;
        } else {
            // Une ligne modifiée ailleurs montre sa valeur actuelle ; les autres gardent ce qui a été saisi.
            $failed[(int) $line->id] = ['values' => $result->stale ? [] : $values, 'errors' => $result->errors];
        }
    }
    if (!$failed) {
        redirect($pageurl, get_string('gridsaved', 'mod_ose', $saved), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    \core\notification::error(get_string('gridsavefailed', 'mod_ose', (object) ['saved' => $saved, 'failed' => count($failed)]));
}

echo ose_page_header($cm, $context, $heading);
if (!$declaration) {
    echo $OUTPUT->notification(get_string(
        $access->own ? 'declarationnotpublished' : 'declarationnotpublishedreader',
        'mod_ose'
    ), 'info');
    echo $OUTPUT->footer();
    die();
}

if (!$access->own) {
    // La lecture de la déclaration d'autrui laisse une trace.
    \mod_ose\event\declaration_viewed::create([
        'objectid' => $declaration->id,
        'context' => $context,
        'relateduserid' => $agent->userid ?: null,
        'other' => ['label' => $campaign->label, 'agentid' => (int) $agent->id],
    ])->trigger();
}

$bystatus = line_store::counts_by_rubric((int) $campaign->id, (int) $agent->id);
$counts = [line_rules::STATUS_TOCONFIRM => 0, line_rules::STATUS_INCOMPLETE => 0];
foreach ($bystatus as $rubricid => $rubriccounts) {
    if (!in_array($rubricid, $access->hidden, true) && $settings->rubric($rubricid)) {
        foreach ($rubriccounts as $status => $count) {
            $counts[$status] += $count;
        }
    }
}
echo declaration_view::header($cm, $campaign, $access, $declaration, $counts, $pageurl);
// Un document réimporté après la publication n'a rien changé à la déclaration : l'agent décide.
$sourcechanges = \mod_ose\local\prefill\source_changes::pending_count((int) $campaign->id, (int) $agent->id);
if ($sourcechanges) {
    $changesurl = new moodle_url('/mod/ose/line_changes.php', ['id' => $cm->id, 'campaignid' => $campaign->id]
        + ($access->own ? [] : ['agentid' => $agent->id]) + ['returnurl' => $pageurl->out_as_local_url(false)]);
    $bannerkey = $access->own ? 'linechanges_banner' : 'linechanges_bannerreader';
    $openlink = html_writer::link($changesurl, get_string('linechanges_open', 'mod_ose'), ['class' => 'btn btn-sm btn-primary']);
    echo $OUTPUT->notification(get_string($bannerkey, 'mod_ose', $sourcechanges) . ' ' . $openlink, 'warning', false);
}
if ($access->hidden) {
    echo $OUTPUT->notification(get_string('declarationconfidential', 'mod_ose'), 'info', false);
}
echo declaration_view::tabs($cm, $campaign, $access, $bystatus, $tab === declaration_view::TAB_TODO ? '' : $tab);

if ($tab === declaration_view::TAB_SUMMARY) {
    $sensitive = agent_manager::can_view_sensitive($context, $agent, (int) $USER->id);
    $detail = new moodle_url('/mod/ose/declaration_calc.php', ['id' => $cm->id, 'campaignid' => $campaign->id]
        + ($access->own ? [] : ['agentid' => $agent->id]));
    echo $OUTPUT->render(new \mod_ose\output\declaration_summary($access, $sensitive, $detail));
    // Arbitrages du validateur, dans l'OSE individuel de l'agent.
    $arbitrations = array_filter(
        \mod_ose\local\verification\arbitration_manager::register((int) $campaign->id, (int) $agent->id),
        static function ($arbitration) {
            return !$arbitration->revoked;
        }
    );
    if ($arbitrations) {
        $vtools = \mod_ose\local\verification\verification_manager::tools((int) $campaign->id);
        $types = [];
        foreach ($arbitrations as $arbitration) {
            $types[$arbitration->type] = get_string('arbitrationtype_' . $arbitration->type, 'mod_ose');
        }
        // Préfixe propre : les paramètres sans préfixe sont ceux de la grille des rubriques.
        $list = new data_list(new moodle_url('/mod/ose/declaration.php', $base + ['tab' => $tab]), [
            'ref' => get_string('verifref', 'mod_ose'),
            'type' => get_string('arbitrationtype', 'mod_ose'),
            'module' => get_string('arbitrationmodule', 'mod_ose'),
            'title' => get_string('arbitrationtitle', 'mod_ose'),
            'eqtd' => get_string('verifeqtd', 'mod_ose'),
            'circuit' => get_string('verifcircuit', 'mod_ose'),
            'reason' => get_string('verifreason', 'mod_ose'),
            'date' => get_string('date'),
        ], [
            'prefix' => 'arb',
            'class' => 'ose-agent-arbitrations',
            'caption' => get_string('arbitrationsofagent', 'mod_ose'),
            'selects' => [
                'type' => ['label' => get_string('arbitrationtype', 'mod_ose'),
                    'options' => ['' => get_string('arbitrationtypeall', 'mod_ose')] + $types],
            ],
        ]);
        foreach ($arbitrations as $arbitration) {
            $circuit = \mod_ose\local\verification\verification_view::circuit_label($vtools, (string) $arbitration->circuit);
            $list->add($arbitration, [
                'ref' => (string) $arbitration->ref,
                'type' => $types[$arbitration->type],
                'module' => (string) $arbitration->module,
                'title' => (string) $arbitration->title,
                'eqtd' => $arbitration->eqtd !== null ? (float) $arbitration->eqtd : -INF,
                'circuit' => $circuit,
                'reason' => (string) $arbitration->reason,
                'date' => (int) $arbitration->timecreated,
            ], implode(' ', [$arbitration->ref, $arbitration->module, $arbitration->title, $arbitration->reason]), [
                'type' => $arbitration->type,
            ]);
        }
        $list->cells(static function ($arbitration) use ($vtools, $types): array {
            return [
                'ref' => s($arbitration->ref),
                'type' => $types[$arbitration->type],
                'module' => s($arbitration->module),
                'title' => s($arbitration->title),
                'eqtd' => \mod_ose\local\verification\verification_view::number($arbitration->eqtd),
                'circuit' => \mod_ose\local\verification\verification_view::circuit_label(
                    $vtools,
                    (string) $arbitration->circuit
                ),
                'reason' => s($arbitration->reason),
                'date' => userdate($arbitration->timecreated),
            ];
        });
        echo $list->out($OUTPUT);
    }
    echo $OUTPUT->footer();
    die();
}

$returnurl = $pageurl->out_as_local_url(false);

if ($tab === declaration_view::TAB_TODO) {
    // Reste à faire : les lignes à confirmer ou incomplètes de toutes les rubriques.
    $statuses = in_array($filter, [line_rules::STATUS_TOCONFIRM, line_rules::STATUS_INCOMPLETE], true) ? [$filter]
        : [line_rules::STATUS_TOCONFIRM, line_rules::STATUS_INCOMPLETE];
    echo $OUTPUT->heading(get_string('todo_' . ($statuses === [$filter] ? $filter : 'all') . '_title', 'mod_ose'), 3);
    [$insql, $inparams] = $DB->get_in_or_equal($statuses, SQL_PARAMS_NAMED);
    $lines = $DB->get_records_select(
        'ose_line',
        "campaignid = :campaignid AND agentid = :agentid AND status $insql",
        $inparams + ['campaignid' => $campaign->id, 'agentid' => $agent->id],
        'rubric, ref'
    );
    $todo = [];
    $rubrics = [];
    foreach ($lines as $line) {
        $rubric = $settings->rubric((string) $line->rubric);
        if (!$rubric || in_array($line->rubric, $access->hidden, true)) {
            continue;
        }
        // Texte brut : les libellés des listes déroulantes sont échappés par le gabarit.
        $rubrics[$line->rubric] = format_string($rubric['label'], true, ['escape' => false]);
        $todo[] = $line;
    }
    if (!$todo) {
        echo $OUTPUT->notification(get_string('todonone', 'mod_ose'), 'success');
        echo $OUTPUT->footer();
        die();
    }
    $list = new data_list(new moodle_url('/mod/ose/declaration.php', $base + ['tab' => $tab, 'filter' => $filter]), [
        'ref' => get_string('lineref', 'mod_ose'),
        'rubric' => get_string('rubric', 'mod_ose'),
        'state' => get_string('linestate', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], [
        'search' => get_string('gridsearch', 'mod_ose'),
        'selects' => [
            'rubric' => ['label' => get_string('rubric', 'mod_ose'), 'options' => ['' => get_string('all')] + $rubrics],
        ],
    ]);
    foreach ($todo as $line) {
        $list->add($line, [
            'ref' => (string) $line->ref,
            'rubric' => $rubrics[$line->rubric],
            'state' => get_string('gridfilter_' . $line->status, 'mod_ose'),
        ], $line->ref . ' ' . $rubrics[$line->rubric], ['rubric' => (string) $line->rubric]);
    }
    $listreturn = $list->returnurl();
    $list->cells(static function ($line) use ($base, $rubrics, $presenter, $agent, $listreturn, $OUTPUT): array {
        return [
            'ref' => s($line->ref),
            'rubric' => html_writer::link(new moodle_url('/mod/ose/declaration.php', $base + ['tab' => $line->rubric,
                'filter' => $line->status]), s($rubrics[$line->rubric])),
            'state' => $OUTPUT->render(new \mod_ose\output\declaration_line_state($presenter, $line, $agent)),
            'actions' => ose_render_actions([get_string('linedetails', 'mod_ose') => new moodle_url(
                '/mod/ose/declaration_line.php',
                $base + ['lineid' => $line->id, 'returnurl' => $listreturn]
            )]),
        ];
    });
    echo $list->out($OUTPUT);
    echo $OUTPUT->footer();
    die();
}

// Grille d'une rubrique.
$rubricid = $tab;
$rubric = $settings->rubric($rubricid);
if (!$rules->counts_for_service($rubricid)) {
    echo $OUTPUT->notification(get_string('rubricnoose', 'mod_ose'), 'info', false);
}
$permanent = \mod_ose\local\record\record_manager::is_permanent($settings, $rubricid);
if ($permanent) {
    // Dossier permanent : les entrées de l'année, déclarées à tout moment et gardées d'une année sur l'autre.
    echo \mod_ose\output\record_summary::html($cm, $campaign, $access, $rubricid);
}
if ($mode === declaration_manager::MODE_FORECAST && !$permanent) {
    echo $OUTPUT->notification(get_string('declarationforecastonly', 'mod_ose'), 'info', false);
}
if ($access->own && $mode !== declaration_manager::MODE_READONLY && !$permanent) {
    $links = [];
    $addurl = new moodle_url('/mod/ose/declaration_add.php', $base + ['rubric' => $rubricid, 'returnurl' => $returnurl]);
    if ($mode === declaration_manager::MODE_FULL) {
        $links[get_string('lineadd', 'mod_ose')] = $addurl;
    }
    if ($rules->forecast_fields($rubricid)) {
        $links[get_string('lineaddforecast', 'mod_ose')] = new moodle_url($addurl, ['forecastonly' => 1]);
    }
    if ($links) {
        echo html_writer::div(ose_render_actions($links, 'btn btn-secondary mr-1 mb-1', ''), 'mb-2');
    }
}

$filteroptions = array_map(static function (string $key): string {
    return get_string($key, 'mod_ose');
}, declaration_view::filters());
echo $OUTPUT->render(new list_filters(
    new moodle_url('/mod/ose/declaration.php', $listparams),
    ['filter', 'tsort', 'tdir'],
    $search,
    get_string('gridsearch', 'mod_ose'),
    [
        'filter' => ['label' => get_string('linestate', 'mod_ose'), 'options' => $filteroptions, 'selected' => $filter],
    ]
));

$all = $DB->get_records('ose_line', ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'rubric' => $rubricid]);
$columnids = array_column($rubric['fields'], 'id');
if (!in_array($sort, array_merge(['ref', 'eqtd'], $columnids), true)) {
    $sort = 'ref';
}
$lines = declaration_view::filter_lines($all, $filter, $search, $sort, $dir);
$inputs = 0;
foreach (array_unique(array_column($all, 'origin')) as $origin) {
    $inputs = max($inputs, count($rules->editable_fields($rubricid, (string) $origin, $mode)));
}
$perpage = declaration_view::per_page($inputs);
$total = count($lines);
$page = min($page, max(0, (int) ceil($total / $perpage) - 1));
$lines = array_slice($lines, $page * $perpage, $perpage);

$sorturl = new moodle_url('/mod/ose/declaration.php', $base + ['tab' => $tab, 'filter' => $filter, 'search' => $search]);
$columns = [];
foreach ($presenter->columns($rubricid) as $column) {
    $column['header'] = ose_sort_header($sorturl, $column['id'], $column['label'], $sort, $dir);
    $columns[] = $column;
}
$rows = [];
$editable = false;
foreach ($lines as $line) {
    $actions = [['label' => get_string('linedetails', 'mod_ose'), 'class' => 'btn btn-sm btn-secondary mr-1 mb-1',
        'url' => (new moodle_url('/mod/ose/declaration_line.php', $base + ['lineid' => $line->id,
            'returnurl' => $returnurl]))->out(false)]];
    if ($access->own && $mode === declaration_manager::MODE_FULL && !line_rules::is_prefilled($line)) {
        $actions[] = ['label' => get_string('delete'), 'class' => 'btn btn-sm btn-outline-danger mr-1 mb-1',
            'url' => (new moodle_url('/mod/ose/declaration_line.php', $base + ['lineid' => $line->id, 'action' => 'delete',
                'returnurl' => $returnurl]))->out(false)];
    }
    $row = $presenter->row(
        $line,
        $agent,
        $mode,
        $failed[$line->id]['values'] ?? [],
        $failed[$line->id]['errors'] ?? [],
        $actions
    );
    foreach ($row['cells'] as $cell) {
        $editable = $editable || $cell['editable'];
    }
    $rows[] = $row;
}

echo html_writer::tag('p', get_string('gridcount', 'mod_ose', (object) ['shown' => count($lines), 'total' => $total,
    'all' => count($all)]), ['class' => 'small text-muted']);
echo $OUTPUT->paging_bar($total, $page, $perpage, new moodle_url('/mod/ose/declaration.php', $listparams));
if ($rows) {
    echo $OUTPUT->render(new \mod_ose\output\declaration_grid(
        $listparams + ['page' => $page, 'sesskey' => sesskey()],
        $editable,
        ose_sort_header($sorturl, 'ref', get_string('lineref', 'mod_ose'), $sort, $dir),
        ose_sort_header($sorturl, 'eqtd', get_string('eqtd', 'mod_ose'), $sort, $dir),
        $columns,
        $rows,
        (int) $cm->id
    ));
    if ($editable) {
        $PAGE->requires->js_call_amd('mod_ose/declaration_grid', 'init', ['[data-ose-declaration-grid]']);
    }
} else {
    echo $OUTPUT->notification(get_string($all ? 'gridnomatch' : 'gridempty', 'mod_ose'), 'info');
}
echo $OUTPUT->paging_bar($total, $page, $perpage, new moodle_url('/mod/ose/declaration.php', $listparams));
echo $OUTPUT->footer();
