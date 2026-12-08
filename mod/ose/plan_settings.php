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
 * Paramètres du prévisionnel amont de la campagne, fixés par le gestionnaire.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\plan\plan_options;
use mod_ose\local\prefill\settings;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
// Retour à la page appelante, le suivi du prévisionnel par défaut ; transmis dans l'URL pour survivre au POST.
$backurl = ose_get_returnurl(new moodle_url('/mod/ose/plan_admin.php', $params));
$pageurl = new moodle_url('/mod/ose/plan_settings.php', $params + ['returnurl' => $backurl->out_as_local_url(false)]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('planoptions', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$rubrics = [];
foreach ((new settings((int) $campaign->id))->rubrics() as $rubricid => $rubric) {
    $rubrics[$rubricid] = format_string($rubric['label']);
}
$options = plan_options::get($campaign);
$form = new \mod_ose\form\plan_options_form($pageurl, ['rubrics' => $rubrics]);
if ($form->is_cancelled()) {
    redirect($backurl);
}
if ($data = $form->get_data()) {
    plan_options::save($campaign, (array) $data);
    redirect($backurl, get_string('planoptionssaved', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$form->set_data($params + $options);

echo ose_page_header($cm, $context, get_string('planoptions', 'mod_ose'));
echo html_writer::tag('p', get_string('planoptions_help', 'mod_ose'));
$form->display();
echo $OUTPUT->footer();
