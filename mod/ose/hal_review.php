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
 * Publications : réglages du connecteur pour la campagne, et publications proposées « à
 * vérifier » par la requête par auteur. Le gestionnaire retient ou écarte chacune ; aucune
 * n'est ajoutée d'office, et sa décision est gardée pour les synchronisations suivantes.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use core\output\notification;
use mod_ose\form\hal_options_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\connector\hal_connector;
use mod_ose\local\connector\sync_manager;
use mod_ose\local\journal;
use mod_ose\local\source\analyser;
use mod_ose\local\source\c2;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$lineid = optional_param('lineid', 0, PARAM_INT);
$decision = optional_param('decision', '', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/hal_review.php', $params);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('halreview', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$closed = $campaign->state === campaign_manager::STATE_CLOTUREE;

if ($lineid && confirm_sesskey()) {
    try {
        hal_connector::decide($campaign, $lineid, $decision);
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, notification::NOTIFY_ERROR);
    }
    redirect($pageurl, get_string('haldecision_' . $decision, 'mod_ose'), null, notification::NOTIFY_SUCCESS);
}

$agents = [];
foreach ($DB->get_records('ose_agent', ['campaignid' => $campaign->id, 'included' => 1], 'lastname ASC, firstname ASC') as $agent) {
    $agents[$agent->id] = trim($agent->lastname . ' ' . $agent->firstname);
}
$options = sync_manager::options((int) $campaign->id, 'hal');
$form = new hal_options_form($pageurl, ['agents' => $agents]);
$form->set_data(['startdate' => (int) ($options['startdate'] ?? 0), 'alwaysagents' => (array) ($options['alwaysagents'] ?? [])]);
if (!$closed && ($data = $form->get_data())) {
    $changes = [
        'startdate' => (int) ($data->startdate ?? 0),
        'alwaysagents' => array_values(array_intersect(
            array_map('intval', (array) ($data->alwaysagents ?? [])),
            array_keys($agents)
        )),
    ];
    sync_manager::set_options((int) $campaign->id, 'hal', $changes);
    journal::add($ose->id, $campaign->id, 'hal_options_saved', 'campaign', $campaign->id, [
        'alwaysagents' => count($changes['alwaysagents'])]);
    redirect($pageurl, get_string('changessaved'), null, notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('halreviewof', 'mod_ose', format_string($campaign->label)));
echo html_writer::div(ose_render_actions([
    get_string('adminconnectors', 'mod_ose') => new moodle_url('/mod/ose/connectors.php', $params),
], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
echo html_writer::tag('p', get_string('halreview_help', 'mod_ose', userdate(
    hal_connector::start_date($campaign),
    get_string('strftimedate', 'langconfig'),
    'UTC'
)));

$where = 'campaignid = :campaignid AND sourcetype = :type AND status = :status AND batchid IN (
    SELECT b.id FROM {ose_source_batch} b WHERE b.campaignid = :campaignid2 AND b.state NOT IN (:draft, :replaced))';
$sqlparams = ['campaignid' => $campaign->id, 'campaignid2' => $campaign->id, 'type' => c2::CODE,
    'status' => analyser::STATUS_TOCHECK, 'draft' => 'draft', 'replaced' => 'replaced'];
$total = $DB->count_records_select('ose_source_line', $where, $sqlparams);

echo $OUTPUT->heading(get_string('haltocheck', 'mod_ose', $total), 3);
if (!$total) {
    echo $OUTPUT->notification(get_string('haltochecknone', 'mod_ose'), 'info');
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('agent', 'mod_ose'), get_string('sourcefield:title', 'mod_ose'),
        get_string('sourcefield:authors', 'mod_ose'), get_string('sourcefield:journal', 'mod_ose'),
        get_string('sourcefield:year', 'mod_ose'), get_string('sourcefield:halid', 'mod_ose'), get_string('actions')];
    $lines = $DB->get_records_select(
        'ose_source_line',
        $where,
        $sqlparams,
        'rawname ASC, id ASC',
        '*',
        $page * OSE_LIST_PERPAGE,
        OSE_LIST_PERPAGE
    );
    foreach ($lines as $line) {
        $data = (array) json_decode((string) $line->data, true);
        $actions = '';
        if (!$closed) {
            foreach ([hal_connector::DECISION_CONFIRMED, hal_connector::DECISION_DISMISSED] as $choice) {
                $label = get_string('halaction_' . $choice, 'mod_ose');
                $button = new single_button(new moodle_url($pageurl, ['lineid' => $line->id, 'decision' => $choice,
                    'sesskey' => sesskey()]), $label, 'post');
                $button->class = 'd-inline-block mr-1 mb-1';
                $button->set_attribute('aria-label', $label . ' : ' . ($data['halid'] ?? ''));
                $actions .= $OUTPUT->render($button);
            }
        }
        $table->data[] = [s($line->rawname), s($data['title'] ?? ''), s($data['authors'] ?? ''), s($data['journal'] ?? ''),
            s($data['year'] ?? ''), s($data['halid'] ?? ''), $actions !== '' ? $actions : '–'];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
}

if (!$closed) {
    $form->display();
}
echo $OUTPUT->footer();
