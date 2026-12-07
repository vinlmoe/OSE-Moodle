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
 * Règle de classement des séances : création ou modification, avec simulation avant
 * enregistrement. La simulation dit combien de séances du lot en cours changeraient de type ou
 * de cursus et en montre un échantillon ; elle n'écrit rien.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use core\output\notification;
use mod_ose\form\hp_rule_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\connector\hp_classifier;
use mod_ose\local\connector\hp_rules;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);
$ruleid = optional_param('ruleid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$listurl = ose_get_returnurl(new moodle_url('/mod/ose/hp_rules.php', $params));
$pageurl = new moodle_url('/mod/ose/hp_rule_edit.php', $params + ['ruleid' => $ruleid,
    'returnurl' => $listurl->out_as_local_url(false)]);
$rules = hp_rules::get_all((int) $campaign->id);
if ($ruleid && !isset($rules[$ruleid])) {
    throw new moodle_exception('error:hpruleunknown', 'mod_ose');
}
$title = get_string($ruleid ? 'hpruleedit' : 'hpruleadd', 'mod_ose');
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

campaign_manager::require_not_closed($campaign);

$form = new hp_rule_form($pageurl);
if ($ruleid) {
    $current = (array) $rules[$ruleid];
    $current['fields'] = array_fill_keys(array_filter(explode(',', $current['fields'])), 1);
    $form->set_data($current);
}

if ($form->is_cancelled()) {
    redirect($listurl);
}
$simulation = null;
if ($data = $form->get_data()) {
    $fields = (array) $data + ['id' => $ruleid];
    if (!empty($data->simulate)) {
        // La règle envisagée prend la place de l'ancienne, ou la dernière place si elle est nouvelle.
        $candidate = hp_rules::record($fields);
        $candidate->id = $ruleid ?: -1;
        $candidates = $rules;
        $candidates[$candidate->id] = $candidate;
        $simulation = hp_rules::simulate($campaign, array_values($candidates));
    } else {
        try {
            hp_rules::save($campaign, $fields);
            $applied = hp_rules::reclassify($campaign);
        } catch (moodle_exception $error) {
            redirect($pageurl, $error->getMessage(), null, notification::NOTIFY_ERROR);
        }
        redirect(
            $listurl,
            get_string($applied ? 'hprulesavedapplied' : 'hprulesaved', 'mod_ose', s($data->name)),
            null,
            notification::NOTIFY_SUCCESS
        );
    }
}

echo ose_page_header($cm, $context, $title);

if ($simulation !== null) {
    echo $OUTPUT->heading(get_string('hprulesimulation', 'mod_ose'), 3);
    if (!$simulation['total']) {
        echo $OUTPUT->notification(get_string('hprulesimulationempty', 'mod_ose'), 'info');
    } else {
        echo $OUTPUT->notification(get_string('hprulesimulationresult', 'mod_ose', (object) $simulation), 'info');
    }
    if ($simulation['sample']) {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable';
        $table->caption = get_string('hprulesimulationsample', 'mod_ose');
        $table->head = [get_string('date'), get_string('sourcefield:subject', 'mod_ose'),
            get_string('sourcefield:memo', 'mod_ose'), get_string('hprulebefore', 'mod_ose'),
            get_string('hpruleafter', 'mod_ose')];
        foreach ($simulation['sample'] as $session) {
            $table->data[] = [s($session['date']), s($session['subject']), s($session['memo']),
                s($session['before'] !== '' ? $session['before'] : '–'), s($session['after'] !== '' ? $session['after'] : '–')];
        }
        echo html_writer::table($table);
    }
}

$form->display();
echo $OUTPUT->footer();
