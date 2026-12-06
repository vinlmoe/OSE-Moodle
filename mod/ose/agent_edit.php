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
 * Fiche d'un agent : création ou modification. Les données d'absence ne sont proposées qu'à la
 * RH et au validateur ; l'eqTD de congé n'est saisi que par le validateur.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\agent_form;
use mod_ose\local\agent_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\department_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:managehr', 'mod/ose:managecampaign'], $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = $agentid ? $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST) : null;
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/agents.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
$title = get_string($agent ? 'agentedit' : 'agentadd', 'mod_ose');
$PAGE->set_url('/mod/ose/agent_edit.php', ['id' => $cm->id, 'campaignid' => $campaign->id, 'agentid' => $agentid]);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

campaign_manager::require_not_closed($campaign);

$sensitive = has_any_capability(['mod/ose:managehr', 'mod/ose:verify'], $context);
$form = new agent_form(null, [
    'users' => ose_user_menu($context),
    'departments' => department_manager::menu($campaign->id),
    'sensitive' => $sensitive,
    'leaveeqtd' => has_capability('mod/ose:verify', $context),
    'lists' => agent_manager::allowed_values($campaign->id),
    'agent' => $agent,
]);
$defaults = $agent ? (array) agent_manager::for_reader($context, $agent, $USER->id) : ['quota' => 100, 'included' => 1];
unset($defaults['id']);
$form->set_data($defaults + ['id' => $cm->id, 'campaignid' => $campaign->id, 'agentid' => $agentid,
    'returnurl' => $returnurl->out_as_local_url(false)]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $record = new stdClass();
    foreach (agent_manager::FIELDS as $field) {
        if (property_exists($data, $field)) {
            $record->$field = $data->$field;
        }
    }
    // Les cases décochées n'arrivent pas dans les données : on les lit comme des « non ».
    foreach (['parttime', 'januaryentry', 'included'] as $field) {
        $record->$field = empty($data->$field) ? 0 : 1;
    }
    if ($sensitive) {
        $record->onleave = empty($data->onleave) ? 0 : 1;
    }
    $record->id = $agentid;
    agent_manager::save($campaign, $record);
    redirect($returnurl, get_string('agentsaved', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, $title);
$form->display();
echo $OUTPUT->footer();
