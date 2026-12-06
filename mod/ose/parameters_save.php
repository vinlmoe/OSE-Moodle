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
use mod_ose\local\calc\simulator;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\output\config_changes;
use mod_ose\output\simulation_report;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = new moodle_url('/mod/ose/parameters.php', $params);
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

$form = new config_save_form(null, ['reasonrequired' => $declaring]);
$form->set_data($params);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    try {
        $version = config_manager::save_version($campaign, $content, $baseversion, (string) $data->reason);
    } catch (moodle_exception $error) {
        redirect($PAGE->url, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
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
echo $OUTPUT->render(new config_changes(config_manager::describe_changes($current, $content)));

// Simulation à blanc : la version envisagée passe par le moteur du recalcul, sur les lignes et
// les résultats de chaque agent, sans rien écrire, et se compare à la version en vigueur.
echo $OUTPUT->heading(get_string('configsimulation', 'mod_ose'), 3);
$report = simulator::run((int) $campaign->id, $current, $content);
echo $OUTPUT->render(new simulation_report($report, [$current, $content]));
if ($declaring) {
    echo $OUTPUT->notification(get_string('configrecalculation', 'mod_ose'), 'warning');
}

$form->display();
echo $OUTPUT->footer();
