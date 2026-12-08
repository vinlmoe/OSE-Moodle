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
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\formula_test_form;
use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\calc\scope;
use mod_ose\local\config\config_manager;
use mod_ose\local\config\item_codec;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$section = optional_param('section', 'rubrics', PARAM_ALPHA);
$itemid = optional_param('item', '', PARAM_ALPHANUMEXT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$section = in_array($section, config_manager::SECTIONS, true) ? $section : 'rubrics';
$params = ['id' => $cm->id, 'campaignid' => $campaign->id, 'section' => $section];
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/parameters.php', $params));
$PAGE->set_url('/mod/ose/parameters_test.php', $params + ['item' => $itemid]);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('formulatest', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

[$content] = config_manager::working($campaign->id, $USER->id);
$item = $itemid !== '' ? config_manager::get_item($content, $section, $itemid) : null;

// La page d'origine voyage dans l'adresse du formulaire : après un essai, « Retour » y ramène encore.
$form = new formula_test_form(new moodle_url('/mod/ose/parameters_test.php', ['returnurl' => $returnurl->out_as_local_url(false)]));
$form->set_data($params + ['item' => $itemid, 'formula' => $item['formula'] ?? '']);
if ($form->is_cancelled()) {
    redirect($returnurl);
}

$trace = null;
if ($data = $form->get_data()) {
    // Valeurs d'exemple : « identifiant = valeur », une par ligne. Les variables du paramétrage
    // sont connues d'office ; une valeur d'exemple du même nom l'emporte, pour essayer.
    $values = agent_calculator::variables($content);
    foreach (preg_split('/\R/u', (string) $data->examples) as $line) {
        if (strpos($line, '=') !== false) {
            [$name, $value] = array_map('trim', explode('=', $line, 2));
            $values[$name] = config_manager::scalar($value);
        }
    }
    $trace = (new formula_evaluator())->trace((string) $data->formula, new scope($values, agent_calculator::tables($content)));
}

echo ose_page_header($cm, $context, get_string('formulatest', 'mod_ose'));
echo html_writer::tag('p', get_string('formulatest_help', 'mod_ose'));
if ($trace) {
    echo $OUTPUT->render(new \mod_ose\output\calc_trace($trace));
}
echo $OUTPUT->render(new \mod_ose\output\formula_help(item_codec::available($content, $section, $item)));
$form->display();
echo html_writer::div(
    ose_render_actions([get_string('configback', 'mod_ose') => $returnurl], 'btn btn-secondary mr-1 mb-1'),
    'mt-3'
);
echo $OUTPUT->footer();
