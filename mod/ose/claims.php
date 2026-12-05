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
 * Réclamations de la campagne, pour le validateur : état en badge, lien vers le fil.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\output\claim_manager;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$state = optional_param('state', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$state = in_array($state, claim_manager::STATES, true) ? $state : '';

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/claims.php', $base + ($state !== '' ? ['state' => $state] : []));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('claims', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

echo ose_page_header($cm, $context, get_string('claims', 'mod_ose'));
$states = [];
foreach (claim_manager::STATES as $value) {
    $states[$value] = get_string('claimstate_' . $value, 'mod_ose');
}
echo $OUTPUT->render(new list_filters($pageurl, ['state'], '', get_string('bilansearch', 'mod_ose'), [
    'state' => ['label' => get_string('status'), 'options' => ['' => get_string('all')] + $states, 'selected' => $state],
]));
$claims = claim_manager::list((int) $campaign->id, $state);
if (!$claims) {
    echo $OUTPUT->notification(get_string('claimsempty', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-claims';
$table->head = [get_string('verifagent', 'mod_ose'), get_string('date'), get_string('status'), get_string('actions')];
foreach ($claims as $claim) {
    $table->data[] = [
        s(trim($claim->lastname . ' ' . $claim->firstname)),
        userdate($claim->timecreated, get_string('strftimedatetimeshort')),
        ose_render_status_badge(get_string('claimstate_' . $claim->state, 'mod_ose'), claim_manager::BADGES[$claim->state]),
        ose_render_actions([get_string('claimthread', 'mod_ose') => new moodle_url(
            '/mod/ose/claim.php',
            $base + ['claimid' => $claim->id]
        )]),
    ];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo $OUTPUT->footer();
