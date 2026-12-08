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
 * Synthèse du prévisionnel : par agent (écart au service dû), par département, par cursus et
 * module, et activités à réattribuer ; à l'écran ou en classeur xlsx.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\forecast_summary;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\prefill\settings;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$format = optional_param('format', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:managecampaign', 'mod/ose:verify', 'mod/ose:viewdashboard'], $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$rules = new line_rules(new settings((int) $campaign->id));
$tables = forecast_summary::tables(forecast_summary::compute($campaign, $rules), $rules);

if ($format === 'xlsx') {
    require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
    $workbook = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $workbook->removeSheetByIndex(0);
    foreach ($tables as $title => $table) {
        $sheet = $workbook->createSheet();
        $sheet->setTitle(core_text::substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $title), 0, 31));
        // Cellule par cellule : fromArray() ferait une formule de tout texte commençant par « = ».
        foreach (array_merge([$table['headers']], $table['rows']) as $r => $values) {
            foreach (array_values($values) as $c => $value) {
                $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c + 1) . ($r + 1);
                if (is_string($value)) {
                    $sheet->setCellValueExplicit($coordinate, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($coordinate, $value);
                }
            }
        }
        $sheet->getStyle('1:1')->getFont()->setBold(true);
    }
    \mod_ose\local\declaration\declaration_xlsx::send($workbook, get_string(
        'forecastfilename',
        'mod_ose',
        $campaign->label
    ) . '.xlsx');
    die();
}

$pageurl = new moodle_url('/mod/ose/forecast.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('forecastsummary', 'mod_ose'));

echo ose_page_header($cm, $context, get_string('forecastsummaryof', 'mod_ose', format_string($campaign->label)));
echo html_writer::tag('p', ose_render_status_badge(ose_forecast_label($campaign->forecaststate), 'badge-info') . ' '
    . get_string('forecast_' . $campaign->forecaststate . '_desc', 'mod_ose'));
if (!in_array($campaign->forecaststate, [campaign_manager::FORECAST_CLOS, campaign_manager::FORECAST_REPRIS], true)) {
    echo $OUTPUT->notification(get_string('forecastnotclosed', 'mod_ose'), 'info', false);
}
echo html_writer::div(ose_render_actions([get_string('forecastexport', 'mod_ose') => new moodle_url(
    $pageurl,
    ['format' => 'xlsx']
)], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
// Quatre tableaux sur la page : chacun a son préfixe de paramètres de filtre, de tri et de page.
$index = 0;
foreach ($tables as $title => $table) {
    $index++;
    echo $OUTPUT->heading($title, 3);
    if (!$table['rows']) {
        echo html_writer::tag('p', get_string('forecastnothing', 'mod_ose'), ['class' => 'text-muted']);
        continue;
    }
    $columns = [];
    foreach (array_values($table['headers']) as $c => $header) {
        $columns['c' . $c] = $header;
    }
    $list = new data_list($pageurl, $columns, ['prefix' => 't' . $index, 'caption' => $title]);
    foreach ($table['rows'] as $row) {
        $row = array_values($row);
        $sort = [];
        $search = [];
        foreach ($row as $c => $value) {
            $sort['c' . $c] = is_float($value) || is_int($value) ? $value : (string) $value;
            if (is_string($value)) {
                $search[] = $value;
            }
        }
        $list->add($row, $sort, implode(' ', $search));
    }
    $list->cells(static function (array $row): array {
        $cells = [];
        foreach ($row as $c => $value) {
            $cells['c' . $c] = is_float($value) || is_int($value) ? format_float((float) $value, 2, true, true)
                : s((string) $value);
        }
        return $cells;
    });
    echo html_writer::div($list->out($OUTPUT), 'table-responsive');
}
echo $OUTPUT->footer();
