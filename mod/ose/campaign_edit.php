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
 * Modification du libellé, des dates et des échéances d'une campagne qui n'est pas clôturée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\campaign_form;
use mod_ose\local\campaign_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_get_campaign($ose, $campaignid);
campaign_manager::require_not_closed($campaign);

$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/campaign.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
$PAGE->set_url('/mod/ose/campaign_edit.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('editcampaign', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$form = new campaign_form(null, ['oseid' => $ose->id]);
$form->set_data([
    'id' => $cm->id,
    'campaignid' => $campaign->id,
    'returnurl' => $returnurl->out_as_local_url(false),
    'label' => $campaign->label,
    'startdate' => $campaign->startdate,
    'enddate' => $campaign->enddate,
    'sourcesdue' => $campaign->sourcesdue,
    'declarationsdue' => $campaign->declarationsdue,
    'verificationdue' => $campaign->verificationdue,
]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    campaign_manager::update($campaign, $data);
    redirect($returnurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('editcampaignnamed', 'mod_ose', format_string($campaign->label)));
// Les dates saisies ici sont des jours : le rappel vaut tant que le fuseau du site n'est pas imposé.
echo \mod_ose\local\timezone_check::warning();
$form->display();
echo $OUTPUT->footer();
