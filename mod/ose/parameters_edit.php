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
 * Saisie d'un élément du paramétrage. L'élément n'est gardé dans le brouillon que si le
 * paramétrage entier reste valide : formule, identifiants, références circulaires.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\parameter_item_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\config\config_usage;
use mod_ose\local\config\item_codec;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$section = required_param('section', PARAM_ALPHA);
$itemid = optional_param('item', '', PARAM_ALPHANUMEXT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
if (!in_array($section, config_manager::SECTIONS, true)) {
    throw new moodle_exception('error:configsection', 'mod_ose');
}
$params = ['id' => $cm->id, 'campaignid' => $campaign->id, 'section' => $section];
$returnurl = new moodle_url('/mod/ose/parameters.php', $params);
$title = get_string($itemid !== '' ? 'configitemedit' : 'configitemadd', 'mod_ose');
$PAGE->set_url('/mod/ose/parameters_edit.php', $params + ['item' => $itemid]);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

campaign_manager::require_not_closed($campaign);

[$content] = config_manager::working($campaign->id, $USER->id);
$item = $itemid !== '' ? config_manager::get_item($content, $section, $itemid) : null;
if ($itemid !== '' && !$item) {
    redirect($returnurl, get_string('error:configitemgone', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
}

$form = new parameter_item_form(null, ['section' => $section, 'content' => $content, 'item' => $itemid,
    'campaignid' => $campaign->id]);
$defaults = $item ? item_codec::to_form($section, $item) : [];
if ($item && (in_array($section, config_manager::FORMULA_SECTIONS, true) || in_array($section, ['rules', 'referential'], true))) {
    $defaults['position'] = array_search($itemid, array_column($content[$section], 'id'), true) + 1;
}
$form->set_data($defaults + $params + ['item' => $itemid]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    config_manager::save_draft($campaign, $USER->id, $form->content_with((array) $data));
    redirect(
        $returnurl,
        get_string('configitemsaved', 'mod_ose', s($data->itemid)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('configsection_' . $section . '_desc', 'mod_ose'));
if ($item) {
    // Ce qui emploie l'élément, avant de le modifier ou de le renommer.
    $usage = config_usage::count_references($content, $itemid, $section);
    $usage['lines'] = config_usage::count_lines($campaign->id, $content, $section, $itemid);
    $usage['id'] = $itemid;
    echo $OUTPUT->notification(get_string('configusage', 'mod_ose', (object) $usage), 'info');
    if ($section === 'lists') {
        $values = config_usage::list_value_lines($campaign->id, $content, $itemid);
        if ($values) {
            $parts = [];
            foreach ($values as $value => $count) {
                $parts[] = get_string('configusagevalue', 'mod_ose', (object) ['value' => s($value), 'lines' => $count]);
            }
            echo html_writer::tag(
                'p',
                get_string('configusagevalues', 'mod_ose') . ' ' . implode(' ; ', $parts),
                ['class' => 'text-muted']
            );
        }
    }
}
if ($section === 'rubrics' || in_array($section, config_manager::FORMULA_SECTIONS, true)) {
    echo $OUTPUT->render(new \mod_ose\output\formula_help(item_codec::available($content, $section, $item)));
}
$form->display();
echo $OUTPUT->footer();
