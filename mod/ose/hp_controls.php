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
 * Contrôles de l'emploi du temps : ce que le développement des périodes a produit, les lignes
 * non retenues et leur motif, les séances à plusieurs enseignants, les chevauchements, les
 * enseignants non reconnus, et les signalements destinés au validateur. Lecture seule.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\connector\hp_controls;
use mod_ose\local\connector\hp_rules;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$control = optional_param('control', hp_controls::CONTROLS[0], PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
if (!in_array($control, hp_controls::CONTROLS, true)) {
    $control = hp_controls::CONTROLS[0];
}
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/hp_controls.php', $params + ['control' => $control]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('hpcontrols', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, get_string('hpcontrolsof', 'mod_ose', format_string($campaign->label)));
echo html_writer::div(ose_render_actions([
    get_string('hprules', 'mod_ose') => new moodle_url('/mod/ose/hp_rules.php', $params),
    get_string('adminconnectors', 'mod_ose') => new moodle_url('/mod/ose/connectors.php', $params),
], 'btn btn-secondary mr-1 mb-1'), 'mb-3');

$batch = hp_rules::current_batch((int) $campaign->id);
if (!$batch) {
    echo $OUTPUT->notification(get_string('hpcontrolsnone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}

$controls = hp_controls::build($campaign, (int) $batch->id);
$tabs = [];
foreach (hp_controls::CONTROLS as $name) {
    $tabs[] = new tabobject(
        $name,
        new moodle_url('/mod/ose/hp_controls.php', $params + ['control' => $name]),
        get_string('hpcontrol_' . $name, 'mod_ose') . ' (' . count($controls[$name]) . ')'
    );
}
echo $OUTPUT->tabtree($tabs, $control);
echo html_writer::tag('p', get_string('hpcontrol_' . $control . '_help', 'mod_ose'));

$rows = $controls[$control];
if (!$rows) {
    echo $OUTPUT->notification(get_string('hpcontrolempty', 'mod_ose'), 'success');
    echo $OUTPUT->footer();
    die();
}

// Les colonnes dépendent du contrôle ; pas de tri par défaut, la liste garde l'ordre du contrôle.
$columns = [];
foreach (array_keys(reset($rows)) as $column) {
    $columns[$column] = get_string('hpcolumn_' . $column, 'mod_ose');
}
$list = new data_list($pageurl, $columns);
foreach ($rows as $row) {
    $sortvalues = array_map(static function ($cell) {
        // Numéros de ligne et heures arrivent parfois en texte : ils se trient comme des nombres.
        return is_numeric($cell) ? (float) $cell : (string) $cell;
    }, $row);
    $list->add($row, $sortvalues, implode(' ', array_map('strval', $row)));
}
$list->cells(static function (array $row): array {
    return array_map(static function ($cell): string {
        return is_float($cell) ? format_float($cell, 2) : s((string) $cell);
    }, $row);
});
echo $list->out($OUTPUT);

echo $OUTPUT->footer();
