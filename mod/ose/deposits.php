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
 * « Mes dépôts » : les sources que la personne doit déposer, la plus proche échéance en tête,
 * chacune avec son état et une seule action principale.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\responsibility;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\sourcedef_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:deposit', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
// La capacité ne suffit pas : il faut avoir été désigné déposant d'une source de la campagne.
$sourcedefs = responsibility::sources_to_deposit($campaign->id, $USER->id);
if (!$sourcedefs) {
    throw new required_capability_exception($context, 'mod/ose:deposit', 'nopermissions', '');
}

$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$PAGE->set_url('/mod/ose/deposits.php', $params);
// Chaque action revient sur cette liste.
$back = ['returnurl' => (new moodle_url('/mod/ose/deposits.php', $params))->out_as_local_url(false)];
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('navdeposits', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, get_string('mydepositsfor', 'mod_ose', format_string($campaign->label)));

$open = $campaign->state === campaign_manager::STATE_COLLECTE;
if (!$open) {
    echo $OUTPUT->notification(get_string('depositsclosed', 'mod_ose', ose_state_label($campaign->state)), 'info');
}

if (\mod_ose\local\source\line_reassigner::can_use($context, $campaign, (int) $USER->id)) {
    echo html_writer::div(ose_render_actions([
        get_string('reassigntitle', 'mod_ose') => new moodle_url('/mod/ose/reassign.php', $params + $back),
    ], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
}

// La plus proche échéance en tête ; les sources sans échéance ferment la liste.
uasort($sourcedefs, static function (stdClass $a, stdClass $b): int {
    return [$a->duedate ? 0 : 1, $a->duedate, $a->sortorder, $a->id] <=> [$b->duedate ? 0 : 1, $b->duedate, $b->sortorder, $b->id];
});
$current = batch_manager::current_for(array_keys($sourcedefs));

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('source', 'mod_ose'), get_string('sourceduedate', 'mod_ose'), get_string('status'),
    get_string('actions')];
foreach ($sourcedefs as $sourcedef) {
    $self = sourcedef_manager::is_self($sourcedef);
    $batch = $self ? batch_manager::current_own((int) $sourcedef->id, (int) $USER->id) : ($current[$sourcedef->id] ?? null);
    $status = sourcedef_manager::status($sourcedef, $batch);
    $depositurl = new moodle_url($self ? '/mod/ose/deposit_grid.php' : '/mod/ose/deposit.php', $params + $back + [
        'sourcedefid' => $sourcedef->id]);
    $reporturl = $batch ? new moodle_url('/mod/ose/batch.php', $params + $back + ['batchid' => $batch->id]) : null;
    // Une seule action principale par ligne, selon l'état.
    $actions = [];
    $more = [];
    if (!$batch && $open) {
        $actions[get_string('depositaction', 'mod_ose')] = $depositurl;
    } else if ($batch && $batch->state === batch_manager::STATE_REJECTED && $open) {
        $actions[get_string('depositfix', 'mod_ose')] = $reporturl;
    } else if ($batch) {
        $actions[get_string('depositreport', 'mod_ose')] = $reporturl;
        if ($open && !in_array($sourcedef->sourcetype, \mod_ose\local\source\source_type::connector_codes(), true)) {
            $more[get_string('depositeditgrid', 'mod_ose')] = new moodle_url('/mod/ose/deposit_grid.php', $params + $back + [
                'sourcedefid' => $sourcedef->id]);
        }
    }
    $table->data[] = [
        format_string($sourcedef->title) . html_writer::empty_tag('br')
            . html_writer::span(
                s($sourcedef->sourcetype) . ($sourcedef->mandatory ? '' : ' - ' . get_string('sourceoptional', 'mod_ose'))
                    . ($self ? ' - ' . get_string('sourceselfdeposit', 'mod_ose') : ''),
                'text-muted small'
            ),
        $sourcedef->duedate ? ose_format_date($sourcedef->duedate) : '–',
        ose_source_status_badge($status),
        ose_render_actions($actions, 'btn btn-sm btn-primary mr-1 mb-1')
            . ($more ? ose_render_actions($more, 'btn btn-sm btn-secondary mr-1 mb-1') : ''),
    ];
}
echo html_writer::table($table);

echo $OUTPUT->footer();
