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
 * Clôture de la vérification d'un agent : validation (forcée s'il reste des lignes en attente,
 * qui sont alors exclues du paiement et listées), ou réouverture avec un motif.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\verif_reason_form;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = required_param('agentid', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$deptid = optional_param('deptid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
verification_manager::require_writable($campaign);
if (!in_array($action, ['validate', 'reopen'], true)) {
    throw new moodle_exception('invalidparameter', 'debug');
}
$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$agenturl = ose_get_returnurl(new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $agent->id]));
$pageurl = new moodle_url('/mod/ose/verify_agent_state.php', $base + ['agentid' => $agent->id, 'action' => $action,
    'deptid' => $deptid, 'returnurl' => $agenturl->out_as_local_url(false)]);
$name = s(trim($agent->lastname . ' ' . $agent->firstname));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . $name);
$PAGE->set_heading(format_string($course->fullname));

$pending = verification_manager::pending((int) $campaign->id, (int) $agent->id);
$form = new verif_reason_form($pageurl, [
    'hidden' => ['lines' => PARAM_RAW, 'token' => PARAM_RAW],
    'required' => $action === 'reopen',
    'force' => $action === 'validate' && $pending,
    'submit' => get_string($action === 'validate' ? 'verifvalidateagent' : 'verifreopenagent', 'mod_ose'),
]);
// Ce que le validateur voit au moment de valider : les lignes en attente et leur version, et
// l'empreinte de toutes les lignes de l'agent. La validation est refusée si l'un a changé.
$shown = [];
foreach (verification_manager::versions($pending) as $verifid => $version) {
    $shown[] = $verifid . ':' . $version;
}
$form->set_data(['lines' => implode(',', $shown),
    'token' => verification_manager::agent_token((int) $campaign->id, (int) $agent->id)]);
if ($form->is_cancelled()) {
    redirect($agenturl);
}
if ($data = $form->get_data()) {
    if ($action === 'validate') {
        if ($pending && empty($data->force)) {
            redirect($pageurl, get_string('verifforceneeded', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
        }
        $expected = [];
        foreach (array_filter(explode(',', (string) $data->lines)) as $pair) {
            [$verifid, $version] = array_pad(array_map('intval', explode(':', $pair, 2)), 2, 0);
            $expected[$verifid] = $version;
        }
        try {
            $excluded = verification_manager::validate_agent(
                $campaign,
                (int) $agent->id,
                (bool) ($data->force ?? false),
                (int) $USER->id,
                $expected,
                (string) $data->token
            );
        } catch (moodle_exception $e) {
            redirect($agenturl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        $message = $excluded ? get_string('verifagentvalidatedexcluded', 'mod_ose', count($excluded))
            : get_string('verifagentvalidated', 'mod_ose', $name);
        // Enchaînement : l'agent prêt suivant, avec le même retour vers la file.
        $nextid = verification_view::next_ready((int) $campaign->id, $agent, $deptid);
        if ($nextid) {
            $next = new moodle_url($agenturl, ['agentid' => $nextid]);
            redirect(
                $next,
                $message . ' ' . get_string('verifnextready', 'mod_ose'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }
    } else {
        verification_manager::reopen_agent($campaign, (int) $agent->id, (string) $data->reason, (int) $USER->id);
        $message = get_string('verifagentreopened', 'mod_ose', $name);
    }
    redirect($agenturl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string(
    $action === 'validate' ? 'verifvalidateagentof' : 'verifreopenagentof',
    'mod_ose',
    $name
));
if ($action === 'validate' && $pending) {
    $tools = verification_manager::tools((int) $campaign->id);
    echo $OUTPUT->notification(get_string('verifpendinglines', 'mod_ose', count($pending)), 'warning', false);
    echo html_writer::alist(array_map(static function ($row) use ($tools) {
        return s($row->ref) . ' — ' . verification_view::rubric_label($tools, (string) $row->rubric) . ' — '
            . verification_view::status_badge((string) $row->status);
    }, $pending));
} else if ($action === 'validate') {
    echo html_writer::tag('p', get_string('verifnopending', 'mod_ose'));
}
$form->display();
echo $OUTPUT->footer();
