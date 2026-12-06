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
 * Banc d'essai d'une formule : on saisit la formule et des valeurs d'exemple, la page réaffiche
 * le résultat et le détail du calcul. Il travaille sur le brouillon du gestionnaire : une
 * variable ou une table modifiée s'y essaie avant d'être enregistrée.
 *
 * On peut aussi partir d'une ligne réelle : un agent et une de ses lignes choisis, leurs valeurs
 * sont recopiées dans les valeurs d'exemple et les agrégats lisent les lignes de l'agent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\formula_test_form;
use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\config\config_manager;
use mod_ose\local\config\formula_bench;
use mod_ose\local\config\item_codec;
use mod_ose\output\formula_help;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$section = optional_param('section', 'rubrics', PARAM_ALPHA);
$itemid = optional_param('item', '', PARAM_ALPHANUMEXT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$lineid = optional_param('lineid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$section = in_array($section, config_manager::SECTIONS, true) ? $section : 'rubrics';
$params = ['id' => $cm->id, 'campaignid' => $campaign->id, 'section' => $section];
$returnurl = new moodle_url('/mod/ose/parameters.php', $params);
$pageurl = new moodle_url('/mod/ose/parameters_test.php', $params + ['item' => $itemid, 'agentid' => $agentid,
    'lineid' => $lineid]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('formulatest', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

[$content] = config_manager::working($campaign->id, $USER->id);
$item = $itemid !== '' ? config_manager::get_item($content, $section, $itemid) : null;

// Agent et ligne d'essai : toujours lus dans la campagne de la page.
$agent = $agentid ? $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id]) : null;
$line = null;
$lines = [];
if ($agent) {
    $conditions = ['campaignid' => $campaign->id, 'agentid' => $agent->id];
    // Pour une formule de rubrique, seules les lignes de cette rubrique ont un sens.
    if ($section === 'rubrics' && $item) {
        $conditions['rubric'] = $item['id'];
    }
    $lines = $DB->get_records('ose_line', $conditions, 'id', 'id, ref, rubric, data, eqtd');
    $line = $lines[$lineid] ?? null;
}

$form = new formula_test_form($pageurl);
$defaults = $params + ['item' => $itemid, 'agentid' => $agent->id ?? 0, 'lineid' => $line->id ?? 0,
    'formula' => $item['formula'] ?? ''];
if ($agent) {
    $defaults['examples'] = formula_bench::examples($content, $agent, $line);
}
$form->set_data($defaults);
if ($form->is_cancelled()) {
    redirect($returnurl);
}

$trace = null;
if ($data = $form->get_data()) {
    // Valeurs d'exemple : « identifiant = valeur », une par ligne. Les variables du paramétrage
    // sont connues d'office ; une valeur d'exemple du même nom l'emporte, pour essayer.
    $scope = formula_bench::scope($content, formula_bench::parse_examples((string) $data->examples), $agent ?: null);
    $trace = (new formula_evaluator())->trace((string) $data->formula, $scope);
}

echo ose_page_header($cm, $context, get_string('formulatest', 'mod_ose'));
echo html_writer::tag('p', get_string('formulatest_help', 'mod_ose'));

// Choix d'une ligne réelle : un formulaire en GET, comme les filtres d'une liste.
$agents = [0 => get_string('formulatestnoagent', 'mod_ose')];
$names = $DB->get_records_menu(
    'ose_agent',
    ['campaignid' => $campaign->id, 'included' => 1],
    '',
    'id, ' . $DB->sql_concat_join("' '", ['lastname', 'firstname']) . ' AS fullname'
);
core_collator::asort($names);
$agents += array_map('format_string', $names);
$selects = ['agentid' => ['label' => get_string('formulatestagent', 'mod_ose'), 'options' => $agents,
    'selected' => $agent->id ?? 0]];
if ($agent) {
    $choices = [0 => get_string('formulatestnoline', 'mod_ose')];
    foreach ($lines as $candidate) {
        $choices[$candidate->id] = formula_bench::line_label($candidate);
    }
    $selects['lineid'] = ['label' => get_string('formulatestline', 'mod_ose'), 'options' => $choices,
        'selected' => $line->id ?? 0];
}
echo $OUTPUT->heading(get_string('formulatestchoose', 'mod_ose'), 3);
echo $OUTPUT->render(new list_filters($pageurl, ['agentid', 'lineid'], '', '', $selects));
if ($agent) {
    echo $OUTPUT->notification(
        get_string('formulatestreal', 'mod_ose', s(trim($agent->lastname . ' ' . $agent->firstname))),
        'info'
    );
}

if ($trace) {
    echo $OUTPUT->render(new \mod_ose\output\calc_trace($trace));
}
$form->display();
echo $OUTPUT->render(new formula_help(item_codec::available($content, $section, $item)));
echo html_writer::div(
    ose_render_actions([get_string('configback', 'mod_ose') => $returnurl], 'btn btn-secondary mr-1 mb-1'),
    'mt-3'
);
echo $OUTPUT->footer();
