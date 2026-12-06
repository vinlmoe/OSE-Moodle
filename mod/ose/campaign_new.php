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
 * Assistant de création d'une campagne, en cinq pages : libellé et dates ; campagne reprise,
 * barèmes et listes ; référentiels ; données d'amorçage ; récapitulatif. Les réponses de chaque étape sont gardées
 * en session : revenir en arrière ne perd rien, et rien n'est écrit avant la dernière page.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\campaign_wizard_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\campaign_seeder;

$id = required_param('id', PARAM_INT);
$step = optional_param('step', 1, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$step = min(max($step, 1), campaign_wizard_form::STEPS);
$campaignurl = new moodle_url('/mod/ose/campaign.php', ['id' => $cm->id]);
$PAGE->set_url('/mod/ose/campaign_new.php', ['id' => $cm->id, 'step' => $step]);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('newcampaign', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

// Réponses déjà données, par instance : deux assistants ouverts sur deux activités ne se mêlent pas.
if (!isset($SESSION->mod_ose_newcampaign)) {
    $SESSION->mod_ose_newcampaign = [];
}
$answers = $SESSION->mod_ose_newcampaign[$cm->id] ?? [];

// On n'arrive pas à une étape sans avoir répondu à la première.
if ($step > 1 && empty($answers['label'])) {
    redirect(new moodle_url('/mod/ose/campaign_new.php', ['id' => $cm->id]));
}

$campaigns = campaign_manager::get_all($ose->id);
$latest = $campaigns ? reset($campaigns) : null;

// Valeurs proposées à la première ouverture : l'année universitaire qui suit la dernière campagne.
if (!$answers) {
    $startyear = $latest ? (int) userdate($latest->enddate, '%Y') : (int) userdate(time(), '%Y');
    $answers = [
        'label' => $latest ? $startyear . '-' . ($startyear + 1) : '',
        'startdate' => make_timestamp($startyear, 9, 1),
        'enddate' => make_timestamp($startyear + 1, 8, 31),
        'previousid' => $latest ? $latest->id : 0,
    ];
}

$previous = [0 => get_string('noprevious', 'mod_ose')];
foreach ($campaigns as $campaign) {
    $previous[$campaign->id] = format_string($campaign->label);
}

$form = new campaign_wizard_form(null, ['step' => $step, 'oseid' => $ose->id, 'previous' => $previous]);
$form->set_data(['id' => $cm->id, 'step' => $step] + $answers);

if ($form->is_cancelled()) {
    unset($SESSION->mod_ose_newcampaign[$cm->id]);
    redirect($campaignurl);
}
if ($form->no_submit_button_pressed()) {
    // Retour à l'étape précédente : ce qui a été saisi ici est gardé tel quel, sans contrôle.
    ose_wizard_keep($cm->id, $answers, $form->get_submitted_data());
    redirect(new moodle_url('/mod/ose/campaign_new.php', ['id' => $cm->id, 'step' => $step - 1]));
}
// Reprises cochées : seulement avec une campagne reprise, et seulement celles qui existent.
$selected = [];
$previouscampaign = !empty($answers['previousid']) ? ($campaigns[$answers['previousid']] ?? null) : null;
if ($previouscampaign) {
    foreach (campaign_seeder::options() as $key => $option) {
        if ($option['available'] && !empty($answers['seed_' . $key])) {
            $selected[] = $key;
        }
    }
}

if ($data = $form->get_data()) {
    $answers = ose_wizard_keep($cm->id, $answers, $data);
    if ($step < campaign_wizard_form::STEPS) {
        redirect(new moodle_url('/mod/ose/campaign_new.php', ['id' => $cm->id, 'step' => $step + 1]));
    }
    $campaign = campaign_manager::create($ose, (object) $answers, $selected);
    unset($SESSION->mod_ose_newcampaign[$cm->id]);
    redirect(
        new moodle_url($campaignurl, ['campaignid' => $campaign->id]),
        get_string('campaigncreated', 'mod_ose', format_string($campaign->label)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('newcampaign', 'mod_ose'));
echo html_writer::tag('p', get_string('wizardprogress', 'mod_ose', ['step' => $step, 'total' => campaign_wizard_form::STEPS]));
if ($step === 1) {
    // Les dates saisies ici sont des jours : le rappel vaut tant que le fuseau du site n'est pas imposé.
    echo \mod_ose\local\timezone_check::warning();
}
if ($step === campaign_wizard_form::STEP_RECAP) {
    $counts = $previouscampaign ? campaign_seeder::preview($previouscampaign, $selected) : [];
    echo $OUTPUT->render(new \mod_ose\output\wizard_recap(
        $answers,
        $previouscampaign ? format_string($previouscampaign->label) : '',
        $counts
    ));
}
$form->display();
echo $OUTPUT->footer();

/**
 * Garde en session les réponses d'une étape.
 *
 * @param int $cmid Module de cours.
 * @param array $answers Réponses déjà gardées.
 * @param stdClass|null $data Données de l'étape.
 * @return array Réponses à jour.
 */
function ose_wizard_keep(int $cmid, array $answers, ?stdClass $data): array {
    global $SESSION;

    foreach ((array) $data as $name => $value) {
        if (!in_array($name, ['id', 'step', 'submitbutton', 'previousstep', 'sesskey'], true) && strpos($name, '_qf__') !== 0) {
            $answers[$name] = $value;
        }
    }
    $SESSION->mod_ose_newcampaign[$cmid] = $answers;
    return $answers;
}
