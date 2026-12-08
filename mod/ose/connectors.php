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
 * Connecteurs : état de chaque prise d'information par service web, test de la connexion et
 * synchronisation à la demande. Une synchronisation crée un lot de source, contrôlé puis accepté
 * ou rejeté comme un dépôt ; elle n'écrit jamais dans les déclarations.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use core\output\notification;
use mod_ose\local\connector\sync_manager;
use mod_ose\local\source\batch_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$test = optional_param('test', '', PARAM_ALPHA);
$sync = optional_param('sync', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/connectors.php', $params);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('adminconnectors', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

if ($test !== '' && confirm_sesskey()) {
    try {
        $message = sync_manager::get($test)->test_connection();
        redirect($pageurl, $message, null, notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, notification::NOTIFY_ERROR);
    }
}

if ($sync !== '' && confirm_sesskey()) {
    try {
        $result = sync_manager::run($sync, $campaign, (int) $USER->id);
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, notification::NOTIFY_ERROR);
    }
    if ($result->result === sync_manager::RESULT_FAILED) {
        redirect($pageurl, get_string('connectorsync:failed', 'mod_ose', $result->message), null, notification::NOTIFY_ERROR);
    }
    // Le recours au cache se dit à l'écran, pas seulement dans le journal.
    $key = 'connectorsync:' . $result->result . ($result->usedcache ? 'cache' : '');
    $snapshot = $result->snapshot ? ' ' . get_string('connectorsnapshot', 'mod_ose', (object) $result->snapshot) : '';
    redirect(
        $pageurl,
        get_string($key, 'mod_ose', $result->message) . $snapshot,
        null,
        $result->usedcache ? notification::NOTIFY_WARNING : notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('connectorsof', 'mod_ose', format_string($campaign->label)));
echo html_writer::tag('p', get_string('connectors_help', 'mod_ose'));

$badges = ['notconfigured' => 'badge-secondary', 'never' => 'badge-info', 'ok' => 'badge-success', 'cache' => 'badge-warning',
    'failed' => 'badge-danger'];
// Écrans propres à chaque connecteur.
$screens = [
    'hyperplanning' => ['hprules' => 'hp_rules.php', 'hpcontrols' => 'hp_controls.php'],
    'hal' => ['halreview' => 'hal_review.php'],
    'directory' => ['importsle' => 'agents_import.php?type=sle'],
    'stage' => ['options' => 'connector_options.php?connector=stage', 'referents' => 'activity_tables.php?table=referents'],
    'these' => ['options' => 'connector_options.php?connector=these', 'theses' => 'activity_tables.php?table=theses'],
    'missions' => ['missions' => 'missions.php'],
    'councils' => ['councils' => 'councils.php'],
];
$closed = $campaign->state === \mod_ose\local\campaign_manager::STATE_CLOTUREE;

foreach (array_keys(sync_manager::CONNECTORS) as $name) {
    $connector = sync_manager::get($name);
    $state = sync_manager::state((int) $campaign->id, $name);
    $status = sync_manager::status($connector, $state);

    $facts = [];
    if ($connector->source_type() !== null) {
        $facts[] = ['label' => get_string('connectorlastsuccess', 'mod_ose'),
            'value' => $state->timesuccess ? userdate($state->timesuccess) : get_string('never')];
        if ($state->timefailure) {
            $facts[] = ['label' => get_string('connectorlastfailure', 'mod_ose'),
                'value' => userdate($state->timefailure) . ' — ' . $state->failuremessage];
        }
        $facts[] = ['label' => get_string('connectorcacheage', 'mod_ose'),
            'value' => $state->timecached ? format_time(time() - $state->timecached) : get_string('connectornocache', 'mod_ose')];
    }

    $buttons = '';
    $links = [];
    if ($connector->is_configured()) {
        $buttons .= $OUTPUT->single_button(
            new moodle_url($pageurl, ['test' => $name, 'sesskey' => sesskey()]),
            get_string('connectortest', 'mod_ose', get_string('connector:' . $name, 'mod_ose')),
            'post'
        );
        $ready = !($connector instanceof \mod_ose\local\connector\activity_connector)
            || $connector->has_activities((int) $campaign->id);
        if (!$ready) {
            $facts[] = ['label' => get_string('connectorlink:options', 'mod_ose'),
                'value' => get_string('connectorerror:noactivity', 'mod_ose')];
        }
        if ($connector->source_type() !== null && !$closed && $ready) {
            $buttons .= $OUTPUT->single_button(
                new moodle_url($pageurl, ['sync' => $name, 'sesskey' => sesskey()]),
                get_string('connectorsync', 'mod_ose', get_string('connector:' . $name, 'mod_ose')),
                'post'
            );
        }
    }
    foreach ($screens[$name] ?? [] as $key => $script) {
        // Les réglages d'un connecteur sont une page d'action : elle revient ici une fois enregistrée.
        $back = $key === 'options' ? ['returnurl' => $pageurl->out_as_local_url(false)] : [];
        $links[get_string('connectorlink:' . $key, 'mod_ose')] = new moodle_url('/mod/ose/' . $script, $params + $back);
    }
    if ($connector->source_type() !== null) {
        $sourcedef = $DB->get_record('ose_source_def', ['campaignid' => $campaign->id,
            'sourcetype' => $connector->source_type()], 'id', IGNORE_MULTIPLE);
        $batch = $sourcedef ? batch_manager::current((int) $sourcedef->id) : null;
        if ($batch) {
            $links[get_string('connectorlink:batch', 'mod_ose')] = new moodle_url('/mod/ose/batch.php', ['id' => $cm->id,
                'batchid' => $batch->id, 'returnurl' => $pageurl->out_as_local_url(false)]);
        }
    }
    if ($name === 'hyperplanning' && !$closed) {
        // Voie de repli : le fichier d'extraction se dépose par le parcours d'import commun.
        $buttons .= $OUTPUT->single_button(
            new moodle_url('/mod/ose/hp_file.php', $params + ['sesskey' => sesskey(),
                'returnurl' => $pageurl->out_as_local_url(false)]),
            get_string('connectorlink:hpfile', 'mod_ose'),
            'post'
        );
    }

    echo $OUTPUT->render(new \mod_ose\output\connector_card(
        get_string('connector:' . $name, 'mod_ose'),
        get_string('connector:' . $name . '_desc', 'mod_ose'),
        new \mod_ose\output\status_badge(get_string('connectorstatus_' . $status, 'mod_ose'), $badges[$status]),
        $facts,
        $status === 'cache' ? get_string('connectorcachewarning', 'mod_ose', (object) [
            'age' => format_time(time() - $state->timecached), 'message' => $state->failuremessage]) : '',
        $buttons,
        $links
    ));
}

echo $OUTPUT->footer();
