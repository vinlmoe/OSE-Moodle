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
 * Tableaux de bord, page d'arrivée de la direction. Les tableaux agrégés seront livrés avec les
 * sorties du module ; d'ici là, la page montre l'état des campagnes.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;

$id = required_param('id', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:viewdashboard', $context);

$PAGE->set_url('/mod/ose/dashboard.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('dashboards', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, get_string('dashboards', 'mod_ose'));
echo $OUTPUT->notification(get_string('dashboardscoming', 'mod_ose'), 'info');

$campaigns = campaign_manager::get_all($ose->id);
if ($campaigns) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('campaign', 'mod_ose'),
        get_string('period', 'mod_ose'),
        get_string('realised', 'mod_ose'),
        get_string('forecast', 'mod_ose'),
    ];
    foreach ($campaigns as $campaign) {
        $table->data[] = [
            format_string($campaign->label),
            get_string('periodfromto', 'mod_ose', ['from' => ose_format_date($campaign->startdate),
                'to' => ose_format_date($campaign->enddate)]),
            ose_render_status_badge(ose_state_label($campaign->state)),
            ose_render_status_badge(ose_forecast_label($campaign->forecaststate)),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
