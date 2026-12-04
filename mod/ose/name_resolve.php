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
 * Décision sur un nom à rapprocher : désigner un agent, déclarer un intervenant extérieur, ou
 * ignorer. La décision crée un alias que toutes les sources réutiliseront.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\name_resolve_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\journal;
use mod_ose\local\matching\name_matcher;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$entryid = required_param('entryid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$entry = $DB->get_record('ose_unmatched', ['id' => $entryid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/names.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
$PAGE->set_url('/mod/ose/name_resolve.php', ['id' => $cm->id, 'campaignid' => $campaign->id, 'entryid' => $entry->id]);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('nameresolve', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

campaign_manager::require_not_closed($campaign);
if ($entry->status !== name_matcher::STATUS_PENDING) {
    redirect($returnurl, get_string('error:namealreadyresolved', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
}

// Les propositions viennent en tête de la liste, puis tous les agents de la campagne.
$matcher = new name_matcher($campaign->id);
$agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id], 'lastname, firstname', 'id, lastname, firstname');
$options = [0 => get_string('choosedots')];
foreach (array_keys($matcher->proposals($entry->rawname)) as $agentid) {
    $options[$agentid] = get_string('nameproposed', 'mod_ose', $agents[$agentid]->lastname . ' ' . $agents[$agentid]->firstname);
}
foreach ($agents as $agent) {
    $options += [$agent->id => $agent->lastname . ' ' . $agent->firstname];
}

$form = new name_resolve_form(null, ['agents' => $options]);
$form->set_data(['id' => $cm->id, 'campaignid' => $campaign->id, 'entryid' => $entry->id,
    'returnurl' => $returnurl->out_as_local_url(false)]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $matcher->resolve($entry->id, $data->outcome, (int) $data->agentid);
    journal::add($ose->id, $campaign->id, 'name_resolved', 'unmatched', $entry->id, ['name' => $entry->rawname,
        'outcome' => $data->outcome, 'agentid' => (int) $data->agentid]);
    \mod_ose\event\name_resolved::create([
        'objectid' => $entry->id,
        'context' => $context,
        'other' => ['label' => $campaign->label, 'outcome' => $data->outcome],
    ])->trigger();
    redirect(
        $returnurl,
        get_string('nameresolved', 'mod_ose', s($entry->rawname)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('nameresolve', 'mod_ose'));
echo html_writer::tag('p', get_string('nameresolve_help', 'mod_ose', ['name' => s($entry->rawname),
    'source' => s($entry->source)]));
$form->display();
echo $OUTPUT->footer();
