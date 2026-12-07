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
 * Enregistrement d'une version du paramétrage : différences avec la version en vigueur,
 * simulation sur la campagne, motif, puis enregistrement. La simulation s'affiche avant le
 * bouton : on sait ce que la version déplace avant de la poser.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\config_save_form;
use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/parameters.php', $params));
$PAGE->set_url('/mod/ose/parameters_save.php', $params);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('configsimulate', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

campaign_manager::require_not_closed($campaign);

[$content, $baseversion, $isdraft] = config_manager::working($campaign->id, $USER->id);
if (!$isdraft) {
    redirect($returnurl, get_string('error:confignochange', 'mod_ose'), null, \core\output\notification::NOTIFY_INFO);
}
$current = config_manager::content($campaign->id);
$changes = config_manager::diff($current, $content);
$states = campaign_manager::STATES;
$declaring = array_search($campaign->state, $states, true) >= array_search(campaign_manager::STATE_DECLARATION, $states, true);

// La page d'origine voyage dans l'adresse du formulaire ; après l'enregistrement, on va
// volontairement à l'historique des versions, qui montre la version créée.
$actionurl = new moodle_url('/mod/ose/parameters_save.php', ['returnurl' => $returnurl->out_as_local_url(false)]);
$form = new config_save_form($actionurl, ['reasonrequired' => $declaring]);
$form->set_data($params);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    try {
        $version = config_manager::save_version($campaign, $content, $baseversion, (string) $data->reason);
    } catch (moodle_exception $error) {
        redirect(
            new moodle_url($PAGE->url, ['returnurl' => $returnurl->out_as_local_url(false)]),
            $error->getMessage(),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    redirect(
        new moodle_url('/mod/ose/parameters_versions.php', $params),
        get_string('configversionsaved', 'mod_ose', $version->version),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('configsimulate', 'mod_ose'));

if (config_manager::current_version($campaign->id) !== $baseversion) {
    // Une autre version a paru depuis le début du brouillon : l'enregistrement serait refusé.
    echo $OUTPUT->notification(get_string('error:configstale', 'mod_ose'), 'error');
}

echo $OUTPUT->heading(get_string('configchanges', 'mod_ose', count($changes)), 3);
if ($changes) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('configsection', 'mod_ose'), get_string('configid', 'mod_ose'),
        get_string('configchange', 'mod_ose')];
    foreach ($changes as $change) {
        $sectionname = in_array($change['section'], config_manager::SECTIONS, true)
            ? get_string('configsection_' . $change['section'], 'mod_ose') : s($change['section']);
        $table->data[] = [$sectionname, html_writer::tag('code', s($change['id'])),
            get_string('configchange_' . $change['change'], 'mod_ose')];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->heading(get_string('configsimulation', 'mod_ose'), 3);
$report = agent_calculator::simulate(new formula_evaluator(), $campaign->id, $current, $content);
$report->totaldiff = format_float($report->totaldiff, 4, true, true);
echo html_writer::tag('p', get_string('configsimulationresult', 'mod_ose', $report));
if ($declaring) {
    echo $OUTPUT->notification(get_string('configrecalculation', 'mod_ose'), 'warning');
}

$form->display();
echo $OUTPUT->footer();
