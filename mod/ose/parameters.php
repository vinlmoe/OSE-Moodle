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
 * Paramétrage des calculs d'une campagne : une page par section (listes, variables, tables,
 * rubriques, synthèse, circuits, règles, CNECA, repères), reliées par des onglets.
 *
 * Les modifications vont dans un brouillon propre au gestionnaire ; elles ne s'appliquent à la
 * campagne qu'après simulation et enregistrement d'une version.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\verification\vocabulary;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$section = optional_param('section', 'lists', PARAM_ALPHA);
$version = optional_param('version', 0, PARAM_INT);
$delete = optional_param('delete', '', PARAM_ALPHANUMEXT);
$discard = optional_param('discard', 0, PARAM_BOOL);
$preset = optional_param('preset', '', PARAM_FILE);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$section = in_array($section, config_manager::SECTIONS, true) ? $section : 'lists';
$params = ['id' => $cm->id, 'campaignid' => $campaign->id, 'section' => $section];
$pageurl = new moodle_url('/mod/ose/parameters.php', $params);
$PAGE->set_url(new moodle_url($pageurl, $version ? ['version' => $version] : []));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('parameters', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$closed = $campaign->state === campaign_manager::STATE_CLOTUREE;
if ($version) {
    $content = config_manager::content($campaign->id, $version);
    $baseversion = $version;
    $isdraft = false;
} else {
    [$content, $baseversion, $isdraft] = config_manager::working($campaign->id, $USER->id);
}
$readonly = $closed || $version;
$heading = get_string('parametersof', 'mod_ose', format_string($campaign->label));

// Chargement d'un jeu livré, dans une campagne qui n'a encore aucun paramétrage.
if ($preset !== '' && !$readonly && confirm_sesskey()) {
    config_manager::apply_preset($campaign, $preset);
    redirect($pageurl, get_string('configpresetloaded', 'mod_ose', $preset), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Abandon du brouillon.
if ($discard && $isdraft) {
    if ($confirm && confirm_sesskey()) {
        config_manager::discard_draft($campaign->id, $USER->id);
        redirect($pageurl, get_string('configdraftdiscarded', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $heading);
    echo $OUTPUT->confirm(
        get_string('configdraftdiscardconfirm', 'mod_ose'),
        new moodle_url($pageurl, ['discard' => 1, 'confirm' => 1]),
        $pageurl
    );
    echo $OUTPUT->footer();
    die();
}

// Suppression d'un élément : elle va dans le brouillon, après contrôle de ce qui en dépend. On
// revient ensuite à la liste telle qu'elle était affichée (filtres, tri, page).
if ($delete !== '' && !$readonly && config_manager::get_item($content, $section, $delete)) {
    $returnurl = ose_get_returnurl($pageurl);
    if ($confirm && confirm_sesskey()) {
        $new = config_manager::delete_item($content, $section, $delete);
        $errors = (new \mod_ose\local\config\config_validator(new \mod_ose\local\calc\formula_evaluator()))->validate($new);
        if ($errors) {
            redirect(
                $returnurl,
                get_string('error:configdeleteused', 'mod_ose', implode(' ', $errors)),
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
        config_manager::save_draft($campaign, $USER->id, $new);
        redirect($returnurl, get_string('configitemdeleted', 'mod_ose', $delete), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $heading);
    echo $OUTPUT->confirm(
        get_string('configitemdeleteconfirm', 'mod_ose', $delete),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1, 'returnurl' => $returnurl->out_as_local_url(false)]),
        $returnurl
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, $heading);
echo ose_parameter_tabs($cm, $campaign, $section, $version);

$current = config_manager::current_version($campaign->id);
if ($version) {
    echo $OUTPUT->notification(get_string('configviewingversion', 'mod_ose', $version) . ' '
        . html_writer::link($pageurl, get_string('configbacktocurrent', 'mod_ose')), 'info');
} else if ($closed) {
    echo $OUTPUT->notification(get_string('configclosed', 'mod_ose', $current), 'info');
} else if ($isdraft) {
    $changes = count(config_manager::diff(config_manager::content($campaign->id), $content));
    echo $OUTPUT->notification(get_string('configdraftnotice', 'mod_ose', $changes), 'warning');
    echo html_writer::div(ose_render_actions([
        get_string('configsimulate', 'mod_ose') => new moodle_url('/mod/ose/parameters_save.php', ['id' => $cm->id,
            'campaignid' => $campaign->id, 'returnurl' => $PAGE->url->out_as_local_url(false)]),
        get_string('configdraftdiscard', 'mod_ose') => new moodle_url($pageurl, ['discard' => 1]),
    ], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
} else if (!$current) {
    echo $OUTPUT->notification(get_string('confignone', 'mod_ose'), 'info');
    foreach (array_keys(config_manager::presets()) as $name) {
        echo $OUTPUT->single_button(
            new moodle_url($pageurl, ['preset' => $name]),
            get_string('configpresetload', 'mod_ose', $name),
            'post',
            ['type' => single_button::BUTTON_PRIMARY]
        );
    }
} else {
    echo html_writer::tag('p', get_string('configcurrentversion', 'mod_ose', $current), ['class' => 'text-muted']);
}

echo html_writer::tag('p', get_string('configsection_' . $section . '_desc', 'mod_ose'));

$editurl = new moodle_url('/mod/ose/parameters_edit.php', $params);
$testurl = new moodle_url('/mod/ose/parameters_test.php', $params);
if (!$readonly) {
    echo html_writer::div(ose_render_actions([
        get_string('configitemadd', 'mod_ose') => new moodle_url($editurl, ['returnurl' => $PAGE->url->out_as_local_url(false)]),
        get_string('formulatest', 'mod_ose') => new moodle_url($testurl, ['returnurl' => $PAGE->url->out_as_local_url(false)]),
    ], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
}

$items = $content[$section];
if (!$items) {
    echo $OUTPUT->notification(get_string('configsectionempty', 'mod_ose'), 'info');
} else {
    $code = static function (string $text): string {
        return $text === '' ? '–' : html_writer::tag('code', s($text));
    };
    $badge = static function (bool $on): string {
        return $on ? ose_render_status_badge(get_string('configrubricon', 'mod_ose'), 'badge-success')
            : ose_render_status_badge(get_string('configrubricoff', 'mod_ose'), 'badge-secondary');
    };
    // Colonnes propres à chaque section, après l'identifiant et le libellé communs à toutes.
    $sectioncolumns = [
        'lists' => ['values' => 'configlistvalues', 'realised' => 'configrealised'],
        'trainings' => ['count' => 'configtrainingcount', 'proof' => 'configtrainingproof',
            'description' => 'configdescription'],
        'variables' => ['value' => 'configvalue', 'unit' => 'configunit', 'description' => 'configdescription'],
        'tables' => ['keys' => 'configkeys', 'rows' => 'configrows'],
        'rubrics' => ['enabled' => 'configenabled', 'formula' => 'configformula', 'fields' => 'configfields'],
        'circuits' => ['formula' => 'configformula', 'column' => 'configcolumn', 'role' => 'configrole'],
        'payment' => ['formula' => 'configformula', 'role' => 'configpayrole', 'description' => 'configdescription'],
        'cneca' => ['axis' => 'configaxis', 'formula' => 'configformula', 'description' => 'configdescription'],
        'rules' => ['rubric' => 'configrulerubric', 'category' => 'configrulecategory', 'scope' => 'configrulescope',
            'circuit' => 'configrulecircuit', 'enabled' => 'configruleenabled'],
    ];
    $columns = ['id' => get_string('configid', 'mod_ose'), 'label' => get_string('configlabel', 'mod_ose')];
    foreach ($sectioncolumns[$section] ?? ['formula' => 'configformula', 'description' => 'configdescription'] as $key => $string) {
        $columns[$key] = get_string($string, 'mod_ose');
    }
    // Le contenu d'une table de correspondance se lit, il ne se trie pas.
    if ($section === 'tables') {
        $columns['rows'] = ['label' => $columns['rows'], 'sortable' => false];
    }
    $columns['actions'] = ['label' => get_string('actions'), 'sortable' => false];

    // Chaque élément : cellules affichées (HTML) et valeurs de tri (texte brut). Sans tri demandé,
    // les éléments restent dans l'ordre du paramétrage, qui est l'ordre d'évaluation des formules.
    $describe = static function (array $item) use ($section, $code, $badge): array {
        $cells = [];
        $sort = [];
        switch ($section) {
            case 'lists':
                $sort['values'] = implode(' · ', $item['values']);
                $sort['realised'] = implode(' · ', $item['realised']);
                $cells = ['values' => s($sort['values']), 'realised' => s($sort['realised'])];
                break;
            case 'trainings':
                $sort['count'] = get_string('configtrainingcount_' . $item['count'], 'mod_ose');
                $sort['proof'] = get_string('configtrainingproof_' . $item['proof'], 'mod_ose');
                $sort['description'] = (string) $item['description'];
                $cells = ['count' => $sort['count'], 'proof' => $sort['proof'], 'description' => s($item['description'])];
                break;
            case 'variables':
                $value = config_manager::format_scalar($item['value']);
                $sort['value'] = is_int($item['value']) || is_float($item['value']) ? $item['value'] : $value;
                $sort['unit'] = (string) $item['unit'];
                $sort['description'] = (string) $item['description'];
                $cells = ['value' => s($value), 'unit' => s($item['unit']), 'description' => s($item['description'])];
                break;
            case 'tables':
                $sort['keys'] = implode(' ; ', $item['keys']);
                $cells = ['keys' => s($sort['keys']), 'rows' => html_writer::tag(
                    'pre',
                    s(config_manager::format_rows($item['rows'])),
                    ['class' => 'mb-0']
                )];
                break;
            case 'rubrics':
                $direct = $item['direct'] && $item['formula'] === '';
                $sort['enabled'] = $item['enabled'] ? 0 : 1;
                $sort['formula'] = $direct ? get_string('configdirectshort', 'mod_ose') : (string) $item['formula'];
                $sort['fields'] = implode(', ', array_column($item['fields'], 'id'));
                $cells = [
                    'enabled' => $badge((bool) $item['enabled']),
                    'formula' => $direct ? $sort['formula'] : $code($item['formula']),
                    'fields' => s($sort['fields']),
                ];
                break;
            case 'circuits':
                $sort['formula'] = (string) $item['formula'];
                $sort['column'] = (string) $item['column'];
                $sort['role'] = get_string('configrole_' . $item['role'], 'mod_ose');
                $cells = ['formula' => $code($item['formula']), 'column' => s($item['column']), 'role' => $sort['role']];
                break;
            case 'payment':
                $sort['formula'] = (string) $item['formula'];
                $sort['role'] = get_string('configpayrole_' . $item['role'], 'mod_ose');
                $sort['description'] = (string) $item['description'];
                $cells = ['formula' => $code($item['formula']), 'role' => $sort['role'],
                    'description' => s($item['description'])];
                break;
            case 'cneca':
                $sort['axis'] = get_string('configaxis_' . $item['axis'], 'mod_ose');
                $sort['formula'] = (string) $item['formula'];
                $sort['description'] = (string) $item['description'];
                $cells = ['axis' => $sort['axis'], 'formula' => $code($item['formula']),
                    'description' => s($item['description'])];
                break;
            case 'rules':
                $scope = get_string('configscope_' . $item['scope'], 'mod_ose');
                if ($item['groupby']) {
                    $scope .= ' (' . implode(', ', $item['groupby']) . ')';
                }
                $circuitofline = $item['circuit'] === vocabulary::CIRCUIT_OF_LINE;
                $sort['rubric'] = (string) $item['rubric'];
                $sort['category'] = $item['category'] === '' ? get_string('configcategory_any', 'mod_ose')
                    : get_string('verifcategory_' . $item['category'], 'mod_ose');
                $sort['scope'] = $scope;
                $sort['circuit'] = $circuitofline ? get_string('configcircuit_line', 'mod_ose') : (string) $item['circuit'];
                $sort['enabled'] = $item['enabled'] ? 0 : 1;
                $cells = [
                    'rubric' => html_writer::tag('code', s($item['rubric'])),
                    'category' => $sort['category'],
                    'scope' => s($scope),
                    'circuit' => $circuitofline ? $sort['circuit'] : $code($item['circuit']),
                    'enabled' => $badge((bool) $item['enabled']),
                ];
                break;
            default:
                $sort['formula'] = (string) $item['formula'];
                $sort['description'] = (string) $item['description'];
                $cells = ['formula' => $code($item['formula']), 'description' => s($item['description'])];
        }
        $sort += ['id' => (string) $item['id'], 'label' => (string) $item['label']];
        $cells += ['id' => html_writer::tag('code', s($item['id'])), 'label' => s($item['label'])];
        return [$cells, $sort];
    };

    $list = new data_list($PAGE->url, $columns, [
        'caption' => get_string('configsection_' . $section, 'mod_ose'),
    ]);
    foreach ($items as $item) {
        [, $sort] = $describe($item);
        $list->add($item, $sort, implode(' ', array_filter($sort, 'is_string')));
    }
    $listreturn = $list->returnurl();
    $list->cells(static function (array $item) use ($describe, $readonly, $editurl, $testurl, $pageurl, $listreturn): array {
        [$cells] = $describe($item);
        $actions = [];
        if (!$readonly) {
            $actions[get_string('edit')] = new moodle_url($editurl, ['item' => $item['id'], 'returnurl' => $listreturn]);
            if (isset($item['formula']) && $item['formula'] !== '') {
                $actions[get_string('formulatest', 'mod_ose')] = new moodle_url($testurl, ['item' => $item['id'],
                    'returnurl' => $listreturn]);
            }
            $actions[get_string('delete')] = new moodle_url($pageurl, ['delete' => $item['id'], 'returnurl' => $listreturn]);
        }
        $cells['actions'] = ose_render_actions($actions);
        return $cells;
    });
    // Tableau défilant au clavier : la zone qui défile prend le focus et porte le nom de la section.
    echo html_writer::div($list->out($OUTPUT), 'table-responsive', ['tabindex' => 0, 'role' => 'region',
        'aria-label' => get_string('configsection_' . $section, 'mod_ose')]);
}

echo $OUTPUT->footer();
