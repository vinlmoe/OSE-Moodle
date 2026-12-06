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
 * Réclamation sur un OSE individuel : formulaire de l'agent, fil de réponses, décision du
 * validateur (acceptée : la vérification de l'agent est rouverte ; rejetée).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\output\claim_manager;
use mod_ose\local\output\individual;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$claimid = optional_param('claimid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
// Le gestionnaire décide des appels et en dépose pour le compte d'un agent ; le validateur répond.
$manager = has_capability('mod/ose:manageappeals', $context);

$claim = $claimid ? $DB->get_record('ose_claim', ['id' => $claimid, 'campaignid' => $campaign->id], '*', MUST_EXIST) : null;
if ($claim) {
    $agent = $DB->get_record('ose_agent', ['id' => $claim->agentid], '*', MUST_EXIST);
} else if ($agentid && $manager) {
    $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
} else {
    $agent = agent_manager::get_for_user((int) $campaign->id, (int) $USER->id);
}
// Un appel ne regarde que l'agent et ceux qui l'instruisent : le responsable du département de
// l'agent, qui lit pourtant son OSE, n'en lit ni n'en écrit le fil (il peut contenir des données
// personnelles, et l'appel est une affaire entre l'agent et l'établissement).
if (
    !$agent || !claim_manager::can_write($context, $agent, (int) $USER->id)
        || (!$manager && !individual::can_view($context, $agent, (int) $USER->id))
) {
    throw new required_capability_exception($context, 'mod/ose:manageappeals', 'nopermissions', '');
}
$own = individual::is_own($agent, (int) $USER->id);
$onbehalf = !$claim && !$own && $manager;
if (!$claim && !$own && !$onbehalf) {
    throw new required_capability_exception($context, 'mod/ose:manageappeals', 'nopermissions', '');
}

$pageurl = new moodle_url('/mod/ose/claim.php', $base + ($claim ? ['claimid' => $claim->id]
    : ($onbehalf ? ['agentid' => $agent->id] : [])));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('claim', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$backurl = $own ? new moodle_url('/mod/ose/individual.php', $base) : new moodle_url('/mod/ose/claims.php', $base);

$form = new \mod_ose\form\claim_form($pageurl, [
    'mode' => !$claim ? 'open' : ($manager && !$own ? 'decide' : 'reply'),
    'open' => !$claim || $claim->state === claim_manager::STATE_OPEN,
]);
if ($form->is_cancelled()) {
    redirect($backurl);
}
if ($data = $form->get_data()) {
    if (!$claim) {
        $claim = claim_manager::open($campaign, $agent, (string) $data->message, (int) $USER->id, $onbehalf);
        redirect(
            new moodle_url('/mod/ose/claim.php', $base + ['claimid' => $claim->id]),
            get_string('claimopened', 'mod_ose'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    if (!empty($data->decision) && $manager && !$own) {
        try {
            claim_manager::decide(
                $campaign,
                $claim,
                $data->decision === claim_manager::STATE_ACCEPTED,
                (string) $data->message,
                (int) $USER->id
            );
        } catch (moodle_exception $error) {
            redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect(
            $pageurl,
            get_string('claimdecided_' . $data->decision, 'mod_ose'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    try {
        claim_manager::reply($claim, (int) $USER->id, (string) $data->message);
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($pageurl, get_string('claimreplied', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$name = trim($agent->lastname . ' ' . $agent->firstname);
$heading = $claim ? get_string('claimof', 'mod_ose', s($name))
    : ($onbehalf ? get_string('appealfileonbehalfof', 'mod_ose', s($name)) : get_string('claimopen', 'mod_ose'));
echo ose_page_header($cm, $context, $heading);
echo html_writer::div(html_writer::link($backurl, get_string('back')), 'mb-2');
$published = individual::published((int) $campaign->id, (int) $agent->id);
if ($published && $published->claimdue) {
    echo html_writer::tag('p', get_string('appealduefor', 'mod_ose', userdate(
        (int) $published->claimdue,
        get_string('strftimedatetimeshort', 'langconfig')
    )), ['class' => 'text-muted']);
}
if (!$claim) {
    if (!claim_manager::can_open($agent)) {
        echo $OUTPUT->notification(get_string(claim_manager::is_final($agent) ? 'error:individualfinal'
            : 'error:claimclosed', 'mod_ose'), 'info');
        echo $OUTPUT->footer();
        die();
    }
    echo html_writer::tag('p', get_string($onbehalf ? 'appealonbehalfintro' : 'claimintro', 'mod_ose'));
} else {
    echo html_writer::tag('p', ose_render_status_badge(
        get_string('claimstate_' . $claim->state, 'mod_ose'),
        claim_manager::BADGES[$claim->state]
    ));
    if (!$own) {
        echo html_writer::div(html_writer::link(
            new moodle_url('/mod/ose/individual.php', $base + ['agentid' => $agent->id]),
            get_string('individual', 'mod_ose')
        ), 'mb-2');
    }
    foreach (claim_manager::messages((int) $claim->id) as $message) {
        $author = core_user::get_user($message->userid);
        echo html_writer::div(
            html_writer::div(s($author ? fullname($author) : '') . ' — ' . userdate(
                $message->timecreated,
                get_string('strftimedatetimeshort')
            ), 'small text-muted') .
            html_writer::div(format_text($message->message, FORMAT_PLAIN), ''),
            'card card-body mb-2 ose-claim-message'
        );
    }
}
if (!$claim || $claim->state === claim_manager::STATE_OPEN) {
    $form->display();
}
echo $OUTPUT->footer();
