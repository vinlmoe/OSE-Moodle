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
 * Mise à disposition des OSE individuels validés, pour un département ou l'établissement : page
 * de confirmation, puis une tâche de fond qui met à disposition et notifie agent par agent (une
 * fois par version des chiffres) ; la page suit son avancement.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\department_manager;
use mod_ose\local\output\individual;
use mod_ose\local\output\individual_publisher;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$deptid = optional_param('deptid', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$depts = department_manager::menu((int) $campaign->id);
$deptid = isset($depts[$deptid]) ? $deptid : 0;

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/individual_publish.php', $base + ['deptid' => $deptid]);
$returnurl = new moodle_url('/mod/ose/bilan.php', $base + ($deptid ? ['deptid' => $deptid] : []));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('individualpublish', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if (!in_array($campaign->state, individual::STATES, true)) {
    redirect($returnurl, get_string('error:individualstate', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
}
if ($confirm && confirm_sesskey()) {
    if (individual_publisher::is_active((int) $campaign->id)) {
        redirect($pageurl, get_string('individualpublishbusy', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
    individual_publisher::queue($campaign, $deptid, (int) $USER->id);
    redirect($pageurl, get_string('individualpublishqueued', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('individualpublish', 'mod_ose'));

// Avancement de la dernière mise à disposition.
$run = individual_publisher::latest((int) $campaign->id);
if ($run) {
    $badges = [individual_publisher::STATE_QUEUED => 'badge-info', individual_publisher::STATE_RUNNING => 'badge-info',
        individual_publisher::STATE_DONE => 'badge-success', individual_publisher::STATE_FAILED => 'badge-danger'];
    $done = count(array_filter(
        individual::publishable((int) $campaign->id, (int) $run->deptid),
        static function (stdClass $agent) use ($run): bool {
            return (int) $agent->id <= (int) $run->position;
        }
    ));
    echo html_writer::tag('p', ose_render_status_badge(
        get_string('individualrun_' . $run->state, 'mod_ose'),
        $badges[$run->state]
    ) . ' ' . get_string('individualrundetail', 'mod_ose', (object) [
            'done' => min($done, (int) $run->total), 'total' => (int) $run->total, 'published' => (int) $run->published,
            'scope' => $run->deptid ? ($depts[$run->deptid] ?? '') : get_string('exportwhole', 'mod_ose'),
            'date' => userdate((int) ($run->timefinished ?: $run->timemodified)),
            'message' => s((string) $run->message)]));
    if (individual_publisher::is_active((int) $campaign->id)) {
        echo html_writer::tag('p', html_writer::link($pageurl, get_string('refresh')));
        echo html_writer::link($returnurl, get_string('back'), ['class' => 'btn btn-secondary']);
        echo $OUTPUT->footer();
        die();
    }
}
$agents = individual::publishable((int) $campaign->id, $deptid);
$message = get_string('individualpublishconfirm', 'mod_ose', (object) ['count' => count($agents),
    'scope' => $deptid ? $depts[$deptid] : get_string('exportwhole', 'mod_ose')]);
echo $OUTPUT->confirm(
    $message,
    new single_button(new moodle_url($pageurl, ['confirm' => 1]), get_string('individualpublish', 'mod_ose'), 'post'),
    new single_button($returnurl, get_string('cancel'), 'get')
);
echo $OUTPUT->footer();
