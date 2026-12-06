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
 * Confirmation d'une transition d'une campagne (réalisé ou prévisionnel) : la page dit ce qui va
 * changer, demande le motif d'un retour en arrière, puis applique la transition. Celle-ci est
 * refusée si la campagne a changé d'état depuis l'affichage du bouton.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\transition_form;
use mod_ose\local\campaign_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$machine = required_param('machine', PARAM_ALPHA);
$from = required_param('from', PARAM_ALPHA);
$to = required_param('to', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_get_campaign($ose, $campaignid);
$isstate = $machine === 'state';
if (!$isstate && $machine !== 'forecast') {
    throw new moodle_exception('error:transitionnotallowed', 'mod_ose');
}

$campaignurl = new moodle_url('/mod/ose/campaign.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$returnurl = ose_get_returnurl($campaignurl);
$PAGE->set_url('/mod/ose/campaign_transition.php', [
    'id' => $cm->id,
    'campaignid' => $campaign->id,
    'machine' => $machine,
    'from' => $from,
    'to' => $to,
]);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('transitionconfirm', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$allowed = $isstate ? campaign_manager::allowed_transitions($from) : campaign_manager::allowed_forecast_transitions($from);
$current = $isstate ? $campaign->state : $campaign->forecaststate;
// Bouton périmé (la campagne a avancé dans un autre onglet, ou par un autre gestionnaire) : on
// le dit sur la page de la campagne, sans proposer de confirmer.
if ($current !== $from || !array_key_exists($to, $allowed)) {
    redirect($returnurl, get_string('error:statechanged', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
}
$backward = $allowed[$to];

$blockers = $isstate ? campaign_manager::blockers($campaign, $to) : [];
$impacts = $isstate ? campaign_manager::impacts($campaign, $to) : ['notsubmitted' => 0, 'notvalidated' => 0];
$form = new transition_form(null, ['backward' => $backward, 'acknowledge' => $impacts['notvalidated']]);
$form->set_data([
    'id' => $cm->id,
    'campaignid' => $campaign->id,
    'machine' => $machine,
    'from' => $from,
    'to' => $to,
    'returnurl' => $returnurl->out_as_local_url(false),
]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
$error = '';
if (!$blockers && ($data = $form->get_data())) {
    try {
        if ($isstate) {
            campaign_manager::transition($campaign->id, $from, $to, $data->reason);
        } else {
            campaign_manager::forecast_transition($campaign->id, $from, $to, $data->reason);
        }
    } catch (moodle_exception $e) {
        // Le refus s'affiche sur cette page : le formulaire garde le motif saisi.
        $error = $e->getMessage();
    }
}
if (!empty($data) && $error === '') {
    $label = $isstate ? ose_state_label($to) : ose_forecast_label($to);
    redirect(
        $returnurl,
        get_string($isstate ? 'transitiondone' : 'forecasttransitiondone', 'mod_ose', $label),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('transitionconfirm', 'mod_ose'));

$labels = [
    'campaign' => format_string($campaign->label),
    'from' => $isstate ? ose_state_label($from) : ose_forecast_label($from),
    'to' => $isstate ? ose_state_label($to) : ose_forecast_label($to),
];
echo html_writer::tag('p', get_string($isstate ? 'transitionsummary' : 'forecasttransitionsummary', 'mod_ose', $labels));
echo html_writer::tag('p', get_string(($isstate ? 'state_' : 'forecast_') . $to . '_desc', 'mod_ose'));
if ($error !== '') {
    echo $OUTPUT->notification($error, 'error');
}
if ($blockers) {
    // Rappel des entraves : la transition ne peut pas être confirmée tant qu'elles demeurent.
    echo $OUTPUT->notification(get_string('transitionblockedby', 'mod_ose') . html_writer::alist(array_map(
        static function (array $blocker): string {
            return s($blocker['message']);
        },
        $blockers
    )), 'error', false);
}
if ($impacts['notsubmitted']) {
    echo $OUTPUT->notification(get_string('transitionnotsubmitted', 'mod_ose', $impacts['notsubmitted']), 'warning', false);
}
if ($impacts['notvalidated']) {
    echo $OUTPUT->notification(get_string('transitionnotvalidated', 'mod_ose', $impacts['notvalidated']), 'warning', false);
}
if ($isstate && $to === campaign_manager::STATE_VALIDEE && !(int) $campaign->frozenversion) {
    // La validation fige le barème des sorties : il faut le savoir avant de valider.
    echo $OUTPUT->notification(get_string(
        'transitionfreezes',
        'mod_ose',
        \mod_ose\local\config\config_manager::current_version((int) $campaign->id)
    ), 'info', false);
}
if ($backward) {
    echo $OUTPUT->notification(get_string('transitionbackwarning', 'mod_ose'), 'warning');
}
if ($isstate && $to === campaign_manager::STATE_CLOTUREE) {
    echo $OUTPUT->notification(get_string('transitioncloturewarning', 'mod_ose'), 'warning');
}

if (!$blockers) {
    $form->display();
} else {
    echo html_writer::link($returnurl, get_string('back'), ['class' => 'btn btn-secondary']);
}

echo $OUTPUT->footer();
