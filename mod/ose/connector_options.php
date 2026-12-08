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
 * Réglages de campagne des connecteurs qui lisent un autre module (« stage », « these ») :
 * activités à lire, état minimal des dossiers de thèse.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\activity_connector_form;
use mod_ose\local\connector\activity_connector;
use mod_ose\local\connector\sync_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$name = required_param('connector', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$connector = sync_manager::get($name);
if (!$connector instanceof activity_connector) {
    throw new moodle_exception('error:connectorunknown', 'mod_ose');
}
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/connectors.php', $params));
$pageurl = new moodle_url('/mod/ose/connector_options.php', $params + ['connector' => $name,
    'returnurl' => $returnurl->out_as_local_url(false)]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('connector:' . $name, 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$options = sync_manager::options((int) $campaign->id, $name);
$form = new activity_connector_form($pageurl, ['connector' => $connector]);
$form->set_data($params + ['connector' => $name, 'activities' => $options['activities'] ?? []]
    + (isset($options['minstatus']) ? ['minstatus' => $options['minstatus']] : []));
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    \mod_ose\local\campaign_manager::require_not_closed($campaign);
    $changes = ['activities' => array_values(array_map('intval', (array) ($data->activities ?? [])))];
    if (isset($data->minstatus)) {
        $changes['minstatus'] = (int) $data->minstatus;
    }
    sync_manager::set_options((int) $campaign->id, $name, $changes);
    redirect($returnurl, get_string('connectoroptionssaved', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, get_string('connectoroptionsof', 'mod_ose', get_string('connector:' . $name, 'mod_ose')));
if (!$connector->is_configured()) {
    echo $OUTPUT->notification(get_string('connectorerror:moduleabsent', 'mod_ose', $connector->component()), 'warning', false);
} else {
    echo html_writer::tag('p', get_string('connector:' . $name . '_desc', 'mod_ose'));
    $form->display();
}
echo $OUTPUT->footer();
