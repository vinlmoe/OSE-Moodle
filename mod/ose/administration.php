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
 * Page sommaire de l'administration du module : elle mène aux écrans de réglage. Un écran qui
 * n'est pas encore livré n'y figure pas.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

$id = required_param('id', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
if (!has_capability('mod/ose:managehr', $context)) {
    require_capability('mod/ose:managecampaign', $context);
}

$PAGE->set_url('/mod/ose/administration.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('administration', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, get_string('administration', 'mod_ose'));

// Écran : [page, capacité requise]. L'ordre est celui de la mise en place d'une campagne.
$screens = [
    'admincampaigns' => ['campaign.php', 'mod/ose:managecampaign'],
    'newcampaign' => ['campaign_new.php', 'mod/ose:managecampaign'],
    'adminagents' => ['agents.php', 'mod/ose:managehr'],
    'admindepartments' => ['departments.php', 'mod/ose:managecampaign'],
    'adminsettings' => ['parameters.php', 'mod/ose:managecampaign'],
    'adminnames' => ['names.php', 'mod/ose:managesources'],
    'adminsourcedefs' => ['source_definitions.php', 'mod/ose:managesources'],
    'adminconnectors' => ['connectors.php', 'mod/ose:managesources'],
    'adminmissions' => ['missions.php', 'mod/ose:managesources'],
    'admincouncils' => ['councils.php', 'mod/ose:managesources'],
    'adminactivitytables' => ['activity_tables.php', 'mod/ose:managesources'],
    'adminemails' => ['notifications.php', 'mod/ose:managecampaign'],
    'journal' => ['journal.php', 'mod/ose:managecampaign'],
];

// Seul l'assistant de création est une page d'action : l'annuler ramène ici.
$returnurl = $PAGE->url->out_as_local_url(false);
$items = [];
foreach ($screens as $key => [$script, $capability]) {
    if (has_capability($capability, $context) && file_exists(__DIR__ . '/' . $script)) {
        $params = ['id' => $cm->id] + ($script === 'campaign_new.php' ? ['returnurl' => $returnurl] : []);
        $items[] = html_writer::link(new moodle_url('/mod/ose/' . $script, $params), get_string($key, 'mod_ose'))
            . html_writer::tag('span', ' — ' . get_string($key . '_desc', 'mod_ose'), ['class' => 'text-muted']);
    }
}
echo html_writer::alist($items);

echo $OUTPUT->footer();
