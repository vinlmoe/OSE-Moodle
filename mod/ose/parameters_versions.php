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
 * Versions du paramétrage d'une campagne : qui a enregistré quoi, quand et pourquoi ;
 * consultation d'une version passée, export JSON, import JSON.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\config_import_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$export = optional_param('export', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/parameters_versions.php', $params);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('configversions', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

if ($export) {
    $json = config_manager::export_json(config_manager::content($campaign->id, $export));
    send_file($json, clean_filename('ose-' . $campaign->label . '-v' . $export . '.json'), 0, 0, true, true, 'application/json');
}

$closed = $campaign->state === campaign_manager::STATE_CLOTUREE;
$form = new config_import_form($pageurl);
if (!$closed && ($data = $form->get_data())) {
    $json = (string) $form->get_file_content('importfile');
    if ($json === '') {
        $json = (string) $data->pasted;
    }
    // L'import ne remplace rien : il devient le brouillon, qui passe par la simulation.
    config_manager::save_draft($campaign, $USER->id, config_manager::import_json($json));
    redirect(
        new moodle_url('/mod/ose/parameters_save.php', $params),
        get_string('configimported', 'mod_ose'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('parametersof', 'mod_ose', format_string($campaign->label)));
echo ose_parameter_tabs($cm, $campaign, 'versions');

// Les versions d'une campagne se comptent par dizaines et ne portent pas ici leur contenu : la
// liste les lit toutes, puis filtre, trie et pagine en mémoire.
$versions = config_manager::versions($campaign->id);
if (!$versions) {
    echo $OUTPUT->notification(get_string('confignone', 'mod_ose'), 'info');
} else {
    $current = config_manager::current_version($campaign->id);
    $users = $DB->get_records_list('user', 'id', array_unique(array_column($versions, 'usermodified')));
    $list = new data_list($pageurl, [
        'version' => get_string('configversion', 'mod_ose'),
        'date' => get_string('date'),
        'actor' => get_string('journalactor', 'mod_ose'),
        'reason' => get_string('reason', 'mod_ose'),
        'changes' => get_string('configdifferences', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], ['sort' => 'version', 'dir' => 'DESC', 'caption' => get_string('configversions', 'mod_ose')]);
    foreach ($versions as $version) {
        $changes = [];
        foreach ((array) json_decode((string) $version->changes, true) as $change) {
            $changes[] = $change['id'] . ' (' . get_string('configchange_' . $change['change'], 'mod_ose') . ')';
        }
        $version->changelist = implode(', ', $changes);
        $version->actor = isset($users[$version->usermodified]) ? fullname($users[$version->usermodified]) : '';
        $list->add($version, [
            'version' => (int) $version->version,
            'date' => (int) $version->timecreated,
            'actor' => $version->actor,
            'reason' => (string) $version->reason,
            'changes' => $version->changelist,
        ], implode(' ', [$version->actor, $version->reason, $version->changelist]));
    }
    $list->cells(static function ($version) use ($current, $params, $pageurl): array {
        $number = get_string('configversionnumber', 'mod_ose', $version->version);
        if ((int) $version->version === $current) {
            $number .= ' ' . ose_render_status_badge(get_string('configversioncurrent', 'mod_ose'), 'badge-success');
        }
        return [
            'version' => $number,
            'date' => userdate($version->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'actor' => $version->actor !== '' ? $version->actor : '–',
            'reason' => s($version->reason),
            'changes' => $version->changelist !== '' ? s(shorten_text($version->changelist, 200)) : '–',
            'actions' => ose_render_actions([
                get_string('configversionview', 'mod_ose') => new moodle_url('/mod/ose/parameters.php', $params
                    + ['version' => $version->version]),
                get_string('configexport', 'mod_ose') => new moodle_url($pageurl, ['export' => $version->version]),
            ]),
        ];
    });
    echo $list->out($OUTPUT);
}

if (!$closed) {
    echo $OUTPUT->heading(get_string('configimport', 'mod_ose'), 3);
    echo html_writer::tag('p', get_string('configimport_help', 'mod_ose'));
    $form->display();
}

echo $OUTPUT->footer();
