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
 * Création ou modification d'un département et désignation de ses responsables.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\department_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\department_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$deptid = optional_param('deptid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$dept = $deptid ? $DB->get_record('ose_dept', ['id' => $deptid, 'campaignid' => $campaign->id], '*', MUST_EXIST) : null;
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/departments.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
$title = get_string($dept ? 'deptedit' : 'deptadd', 'mod_ose');
$PAGE->set_url('/mod/ose/department_edit.php', ['id' => $cm->id, 'campaignid' => $campaign->id, 'deptid' => $deptid]);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

campaign_manager::require_not_closed($campaign);

$form = new department_form(null, ['users' => \mod_ose\local\responsibility::user_menu($context)]);
$heads = $dept ? department_manager::heads($dept->id) : [];
$form->set_data([
    'id' => $cm->id,
    'campaignid' => $campaign->id,
    'deptid' => $deptid,
    'returnurl' => $returnurl->out_as_local_url(false),
    'name' => $dept->name ?? '',
    'campus' => $dept->campus ?? '',
    'sortorder' => $dept->sortorder ?? 0,
    'head1' => $heads[0] ?? 0,
    'head2' => $heads[1] ?? 0,
]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $record = (object) ['id' => $deptid, 'name' => $data->name, 'campus' => $data->campus, 'sortorder' => $data->sortorder];
    try {
        department_manager::save($campaign, $record, [$data->head1, $data->head2]);
    } catch (moodle_exception $error) {
        // Retour au formulaire en gardant la page d'origine, pour que l'annulation y ramène encore.
        redirect(
            new moodle_url($PAGE->url, ['returnurl' => $returnurl->out_as_local_url(false)]),
            $error->getMessage(),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    redirect($returnurl, get_string('deptsaved', 'mod_ose', s($data->name)), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, $title);
$form->display();
echo $OUTPUT->footer();
