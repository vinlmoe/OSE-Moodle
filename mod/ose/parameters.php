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
use mod_ose\local\config\config_usage;
use mod_ose\local\verification\vocabulary;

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
// La page de confirmation dit ce qui va être créé : la première version et, s'il n'y en a pas,
// les départements du jeu.
if ($preset !== '' && !$readonly && isset(config_manager::presets()[$preset])) {
    if ($confirm && confirm_sesskey()) {
        try {
            config_manager::apply_preset($campaign, $preset);
        } catch (moodle_exception $e) {
            redirect($pageurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect(
            $pageurl,
            get_string('configpresetloaded', 'mod_ose', $preset),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $summary = config_manager::preset_summary($campaign, $preset);
    echo ose_page_header($cm, $context, $heading);
    echo $OUTPUT->confirm(
        get_string('configpresetconfirm', 'mod_ose', (object) $summary),
        new moodle_url($pageurl, ['preset' => $preset, 'confirm' => 1]),
        $pageurl
    );
    echo $OUTPUT->footer();
    die();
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

// Suppression d'un élément : elle va dans le brouillon, après contrôle de ce qui en dépend.
if ($delete !== '' && !$readonly && config_manager::get_item($content, $section, $delete)) {
    if ($confirm && confirm_sesskey()) {
        $new = config_manager::delete_item($content, $section, $delete);
        $errors = (new \mod_ose\local\config\config_validator(new \mod_ose\local\calc\formula_evaluator()))->validate($new);
        if ($errors) {
            redirect(
                $pageurl,
                get_string('error:configdeleteused', 'mod_ose', implode(' ', $errors)),
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
        config_manager::save_draft($campaign, $USER->id, $new);
        redirect($pageurl, get_string('configitemdeleted', 'mod_ose', $delete), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    // L'administrateur sait ce qu'il touche avant de confirmer : formules et réglages qui nomment
    // l'élément, lignes de déclaration qui en dépendent.
    $usage = config_usage::count_references($content, $delete, $section);
    $usage['lines'] = config_usage::count_lines($campaign->id, $content, $section, $delete);
    $usage['id'] = $delete;
    echo ose_page_header($cm, $context, $heading);
    echo $OUTPUT->confirm(
        get_string('configitemdeleteconfirm', 'mod_ose', $delete) . ' ' . get_string('configusage', 'mod_ose', (object) $usage),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1]),
        $pageurl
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
            'campaignid' => $campaign->id]),
        get_string('configdraftdiscard', 'mod_ose') => new moodle_url($pageurl, ['discard' => 1]),
    ], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
} else if (!$current) {
    echo $OUTPUT->notification(get_string('confignone', 'mod_ose'), 'info');
    foreach (array_keys(config_manager::presets()) as $name) {
        echo $OUTPUT->single_button(
            new moodle_url($pageurl, ['preset' => $name]),
            get_string('configpresetload', 'mod_ose', $name),
            'get',
            ['type' => single_button::BUTTON_PRIMARY]
        );
    }
} else {
    echo html_writer::tag('p', get_string('configcurrentversion', 'mod_ose', $current), ['class' => 'text-muted']);
    $frozen = \mod_ose\local\prefill\settings::frozen_version((int) $campaign->id);
    if ($frozen) {
        echo $OUTPUT->notification(get_string('configfrozennotice', 'mod_ose', $frozen), 'info', false);
    }
}

echo html_writer::tag('p', get_string('configsection_' . $section . '_desc', 'mod_ose'));

$editurl = new moodle_url('/mod/ose/parameters_edit.php', $params);
$testurl = new moodle_url('/mod/ose/parameters_test.php', $params);
if (!$readonly) {
    echo html_writer::div(ose_render_actions([
        get_string('configitemadd', 'mod_ose') => $editurl,
        get_string('formulatest', 'mod_ose') => $testurl,
    ], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
}

$items = $content[$section];
if (!$items) {
    echo $OUTPUT->notification(get_string('configsectionempty', 'mod_ose'), 'info');
} else {
    $code = static function (string $text): string {
        return $text === '' ? '–' : html_writer::tag('code', s($text));
    };
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('configid', 'mod_ose'), get_string('configlabel', 'mod_ose')];
    switch ($section) {
        case 'lists':
            array_push($table->head, get_string('configlistvalues', 'mod_ose'), get_string('configrealised', 'mod_ose'));
            break;
        case 'trainings':
            array_push(
                $table->head,
                get_string('configtrainingcount', 'mod_ose'),
                get_string('configtrainingproof', 'mod_ose'),
                get_string('configdescription', 'mod_ose')
            );
            break;
        case 'variables':
            array_push(
                $table->head,
                get_string('configvalue', 'mod_ose'),
                get_string('configunit', 'mod_ose'),
                get_string('configdescription', 'mod_ose')
            );
            break;
        case 'tables':
            array_push($table->head, get_string('configkeys', 'mod_ose'), get_string('configrows', 'mod_ose'));
            break;
        case 'referential':
            array_push(
                $table->head,
                get_string('configrulerubric', 'mod_ose'),
                get_string('configtext', 'mod_ose'),
                get_string('configref', 'mod_ose'),
                get_string('configcounted', 'mod_ose')
            );
            break;
        case 'rubrics':
            array_push(
                $table->head,
                get_string('configenabled', 'mod_ose'),
                get_string('configformula', 'mod_ose'),
                get_string('configfields', 'mod_ose')
            );
            break;
        case 'circuits':
            array_push(
                $table->head,
                get_string('configformula', 'mod_ose'),
                get_string('configcolumn', 'mod_ose'),
                get_string('configrole', 'mod_ose')
            );
            break;
        case 'payment':
            array_push(
                $table->head,
                get_string('configformula', 'mod_ose'),
                get_string('configpayrole', 'mod_ose'),
                get_string('configdescription', 'mod_ose')
            );
            break;
        case 'cneca':
            array_push(
                $table->head,
                get_string('configaxis', 'mod_ose'),
                get_string('configformula', 'mod_ose'),
                get_string('configdescription', 'mod_ose')
            );
            break;
        case 'rules':
            array_push(
                $table->head,
                get_string('configrulerubric', 'mod_ose'),
                get_string('configrulecategory', 'mod_ose'),
                get_string('configrulescope', 'mod_ose'),
                get_string('configrulecircuit', 'mod_ose'),
                get_string('configruleenabled', 'mod_ose')
            );
            break;
        default:
            array_push($table->head, get_string('configformula', 'mod_ose'), get_string('configdescription', 'mod_ose'));
    }
    $table->head[] = get_string('actions');
    foreach ($items as $item) {
        $row = [html_writer::tag('code', s($item['id'])), s($item['label'])];
        switch ($section) {
            case 'lists':
                array_push($row, s(implode(' · ', $item['values'])), s(implode(' · ', $item['realised'])));
                break;
            case 'trainings':
                array_push(
                    $row,
                    get_string('configtrainingcount_' . $item['count'], 'mod_ose'),
                    get_string('configtrainingproof_' . $item['proof'], 'mod_ose'),
                    s($item['description'])
                );
                break;
            case 'variables':
                array_push($row, s(config_manager::format_scalar($item['value'])), s($item['unit']), s($item['description']));
                break;
            case 'tables':
                array_push($row, s(implode(' ; ', $item['keys'])), html_writer::tag(
                    'pre',
                    s(config_manager::format_rows($item['rows'])),
                    ['class' => 'mb-0']
                ));
                break;
            case 'referential':
                $value = \mod_ose\local\config\referential::value($content, $item);
                array_push(
                    $row,
                    $item['rubric'] === '' ? get_string('referentialgeneral', 'mod_ose')
                        : html_writer::tag('code', s($item['rubric'])),
                    s($item['text']),
                    $item['ref'] === '' ? '–' : html_writer::tag('code', s($item['ref']))
                        . ($value === null ? '' : ' = ' . s(config_manager::format_scalar($value))),
                    ose_render_status_badge(...\mod_ose\output\referential_table::counted_badge($item))
                );
                break;
            case 'rubrics':
                array_push(
                    $row,
                    $item['enabled'] ? ose_render_status_badge(get_string('configrubricon', 'mod_ose'), 'badge-success')
                        : ose_render_status_badge(get_string('configrubricoff', 'mod_ose'), 'badge-secondary'),
                    $item['direct'] && $item['formula'] === '' ? get_string('configdirectshort', 'mod_ose')
                        : $code($item['formula']),
                    s(implode(', ', array_column($item['fields'], 'id')))
                );
                break;
            case 'circuits':
                array_push($row, $code($item['formula']), s($item['column']), get_string('configrole_' . $item['role'], 'mod_ose'));
                break;
            case 'payment':
                $role = get_string('configpayrole_' . $item['role'], 'mod_ose');
                array_push($row, $code($item['formula']), $role, s($item['description']));
                break;
            case 'cneca':
                $axis = get_string('configaxis_' . $item['axis'], 'mod_ose');
                array_push($row, $axis, $code($item['formula']), s($item['description']));
                break;
            case 'rules':
                $scope = get_string('configscope_' . $item['scope'], 'mod_ose');
                if ($item['groupby']) {
                    $scope .= ' (' . s(implode(', ', $item['groupby'])) . ')';
                }
                array_push(
                    $row,
                    html_writer::tag('code', s($item['rubric'])),
                    $item['category'] === '' ? get_string('configcategory_any', 'mod_ose')
                        : get_string('verifcategory_' . $item['category'], 'mod_ose'),
                    $scope,
                    $item['circuit'] === vocabulary::CIRCUIT_OF_LINE ? get_string('configcircuit_line', 'mod_ose')
                        : $code($item['circuit']),
                    $item['enabled'] ? ose_render_status_badge(get_string('configrubricon', 'mod_ose'), 'badge-success')
                        : ose_render_status_badge(get_string('configrubricoff', 'mod_ose'), 'badge-secondary')
                );
                break;
            default:
                array_push($row, $code($item['formula']), s($item['description']));
        }
        $actions = [];
        if (!$readonly) {
            $actions[get_string('edit')] = new moodle_url($editurl, ['item' => $item['id']]);
            if (isset($item['formula']) && $item['formula'] !== '') {
                $actions[get_string('formulatest', 'mod_ose')] = new moodle_url($testurl, ['item' => $item['id']]);
            }
            $actions[get_string('delete')] = new moodle_url($pageurl, ['delete' => $item['id']]);
        }
        $row[] = ose_render_actions($actions);
        $table->data[] = $row;
    }
    // Tableau défilant au clavier : la zone qui défile prend le focus et porte le nom de la section.
    $table->responsive = false;
    echo html_writer::div(html_writer::table($table), 'table-responsive', ['tabindex' => 0, 'role' => 'region',
        'aria-label' => get_string('configsection_' . $section, 'mod_ose')]);
}

echo $OUTPUT->footer();
