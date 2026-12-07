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
 * Collecte des sources, vue du gestionnaire : chaque source attendue avec son état, ses
 * déposants et son rapport ; relance d'un déposant ou de tous les retardataires.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\notification\mailer;
use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\source_type;
use mod_ose\local\source\sourcedef_manager;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$remind = optional_param('remind', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/sources.php', $params);
$title = get_string('sourcesof', 'mod_ose', format_string($campaign->label));

$statusoptions = ['' => get_string('all')];
foreach (['missing', 'late', 'submitted', 'checked', 'accepted', 'rejected'] as $option) {
    $statusoptions[$option] = get_string('sourcestatus_' . $option, 'mod_ose');
}
// Pas de tri par défaut : la liste garde l'ordre de priorité calculé plus bas.
$list = new data_list($pageurl, [
    'source' => get_string('source', 'mod_ose'),
    'depositors' => get_string('sourcedepositors', 'mod_ose'),
    'duedate' => get_string('sourceduedate', 'mod_ose'),
    'status' => get_string('status'),
    'lines' => get_string('batchcount_lines', 'mod_ose'),
    'anomaly' => get_string('batchcount_anomaly', 'mod_ose'),
    'unmatched' => get_string('batchcount_unmatched', 'mod_ose'),
    'actions' => ['label' => get_string('actions'), 'sortable' => false],
], [
    'search' => get_string('source', 'mod_ose'),
    'empty' => get_string('sourcenone', 'mod_ose'),
    'selects' => [
        'status' => ['label' => get_string('status'), 'options' => $statusoptions],
        'sourcetype' => ['label' => get_string('sourcetype', 'mod_ose'),
            'options' => ['' => get_string('all')] + source_type::menu()],
    ],
]);
$listurl = $list->url();
$returnurl = ose_get_returnurl($listurl);
$PAGE->set_url($listurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('navsources', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$sourcedefs = sourcedef_manager::get_all($campaign->id);
$current = batch_manager::current_for(array_keys($sourcedefs));
// Saisie par l'enseignant : un lot par enseignant ; la source est « à contrôler » tant qu'un lot l'est.
$selfbatches = [];
foreach (batch_manager::current_batches(array_keys(array_filter($sourcedefs, [sourcedef_manager::class, 'is_self']))) as $batch) {
    $selfbatches[$batch->sourcedefid][] = $batch;
}
$statuses = [];
foreach ($sourcedefs as $sourcedef) {
    if (sourcedef_manager::is_self($sourcedef)) {
        $states = array_column($selfbatches[$sourcedef->id] ?? [], 'state');
        $statuses[$sourcedef->id] = 'missing';
        foreach ([batch_manager::STATE_CHECKED, batch_manager::STATE_SUBMITTED, batch_manager::STATE_ACCEPTED] as $state) {
            if (in_array($state, $states, true)) {
                $statuses[$sourcedef->id] = $state;
                break;
            }
        }
        continue;
    }
    $statuses[$sourcedef->id] = sourcedef_manager::status($sourcedef, $current[$sourcedef->id] ?? null);
}
// Sont à relancer les sources sans dépôt, ou dont le dépôt a été rejeté. Pas de relance des
// saisies par l'enseignant : personne n'est tenu d'en déposer.
$waiting = array_filter($sourcedefs, static function (stdClass $sourcedef) use ($statuses): bool {
    return !sourcedef_manager::is_self($sourcedef)
        && in_array($statuses[$sourcedef->id], ['missing', 'late', batch_manager::STATE_REJECTED], true);
});

// Relance : d'un déposant (remind = la source) ou de tous les retardataires (remind = -1).
if ($remind) {
    $targets = $remind < 0 ? $waiting : array_intersect_key($waiting, [$remind => true]);
    if (!$targets || $campaign->state !== campaign_manager::STATE_COLLECTE) {
        redirect($returnurl, get_string('sourceremindnone', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
    if ($confirm && confirm_sesskey()) {
        $count = mailer::remind($campaign, $targets);
        redirect($returnurl, get_string('sourcereminded', 'mod_ose', $count), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->confirm(
        get_string('sourceremindconfirm', 'mod_ose', implode(', ', array_map(static function (stdClass $sourcedef): string {
            return format_string($sourcedef->title);
        }, $targets))),
        new moodle_url($pageurl, ['remind' => $remind, 'confirm' => 1, 'returnurl' => $returnurl->out_as_local_url(false)]),
        $returnurl
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, $title);

$actions = [
    get_string('adminsourcedefs', 'mod_ose') => new moodle_url('/mod/ose/source_definitions.php', $params),
    get_string('adminnames', 'mod_ose') => new moodle_url('/mod/ose/names.php', $params),
];
if (\mod_ose\local\source\line_reassigner::can_use($context, $campaign, (int) $USER->id)) {
    $actions[get_string('reassigntitle', 'mod_ose')] = new moodle_url('/mod/ose/reassign.php', $params);
}
if ($waiting && $campaign->state === campaign_manager::STATE_COLLECTE) {
    $actions[get_string('sourceremindall', 'mod_ose', count($waiting))] = new moodle_url($pageurl, ['remind' => -1,
        'returnurl' => $list->returnurl()]);
}
echo html_writer::div(ose_render_actions($actions, 'btn btn-secondary mr-1 mb-1'), 'mb-3');

// Les dépôts à contrôler d'abord, puis les retards, puis l'échéance la plus proche.
$priority = ['checked' => 0, 'late' => 1, 'rejected' => 2, 'submitted' => 3, 'missing' => 4, 'accepted' => 5];
uasort($sourcedefs, static function (stdClass $a, stdClass $b) use ($statuses, $priority): int {
    return [$priority[$statuses[$a->id]] ?? 9, $a->duedate ? 0 : 1, $a->duedate, $a->sortorder, $a->id]
        <=> [$priority[$statuses[$b->id]] ?? 9, $b->duedate ? 0 : 1, $b->duedate, $b->sortorder, $b->id];
});

$users = \mod_ose\local\responsibility::user_menu($context);
$listreturn = $list->returnurl();
foreach ($sourcedefs as $sourcedef) {
    $state = $statuses[$sourcedef->id];
    $self = sourcedef_manager::is_self($sourcedef);
    $batch = $self ? null : ($current[$sourcedef->id] ?? null);
    $summary = $batch ? (array) json_decode((string) $batch->report, true) : [];
    $depositors = array_map(static function (int $userid) use ($users): string {
        return $users[$userid] ?? get_string('deptheadgone', 'mod_ose');
    }, sourcedef_manager::depositors($sourcedef));
    $list->add((object) ['sourcedef' => $sourcedef, 'state' => $state, 'self' => $self, 'batch' => $batch,
        'summary' => $summary, 'depositors' => $depositors], [
        'source' => format_string($sourcedef->title),
        'depositors' => $self ? get_string('selfdepositors', 'mod_ose') : implode(', ', $depositors),
        // Les sources sans échéance ferment la liste, comme dans l'ordre par défaut.
        'duedate' => $sourcedef->duedate ? (int) $sourcedef->duedate : PHP_INT_MAX,
        'status' => $priority[$state] ?? 9,
        'lines' => (int) ($summary['lines'] ?? -1),
        'anomaly' => (int) ($summary[analyser::STATUS_ANOMALY] ?? -1),
        'unmatched' => (int) ($summary[analyser::STATUS_UNMATCHED] ?? -1),
    ], implode(' ', [$sourcedef->title, $sourcedef->sourcetype, implode(' ', $depositors)]), [
        'status' => $state,
        'sourcetype' => $sourcedef->sourcetype,
    ]);
}
$list->cells(static function (stdClass $row) use (
    $context,
    $campaign,
    $params,
    $pageurl,
    $waiting,
    $selfbatches,
    $listreturn
): array {
    global $USER;
    $sourcedef = $row->sourcedef;
    $rowactions = [];
    $fromconnector = in_array($sourcedef->sourcetype, source_type::connector_codes(), true);
    if ($row->batch) {
        $key = $row->batch->state === batch_manager::STATE_CHECKED ? 'batchcontrol' : 'depositreport';
        $rowactions[get_string($key, 'mod_ose')] = new moodle_url('/mod/ose/batch.php', $params + [
            'batchid' => $row->batch->id, 'returnurl' => $listreturn]);
    } else if ($fromconnector) {
        $rowactions[get_string('adminconnectors', 'mod_ose')] = new moodle_url('/mod/ose/connectors.php', $params);
    } else if ($row->self) {
        $rowactions[get_string('selfbatches', 'mod_ose', count($selfbatches[$sourcedef->id] ?? []))] = new moodle_url(
            '/mod/ose/sources_self.php',
            $params + ['sourcedefid' => $sourcedef->id]
        );
    } else if (batch_manager::can_deposit($context, $campaign, $sourcedef, $USER->id)) {
        $rowactions[get_string('depositaction', 'mod_ose')] = new moodle_url('/mod/ose/deposit.php', $params + [
            'sourcedefid' => $sourcedef->id, 'returnurl' => $listreturn]);
    }
    if (isset($waiting[$sourcedef->id]) && $row->depositors && $campaign->state === campaign_manager::STATE_COLLECTE) {
        $rowactions[get_string('sourceremind', 'mod_ose')] = new moodle_url($pageurl, ['remind' => $sourcedef->id,
            'returnurl' => $listreturn]);
    }
    return [
        'source' => format_string($sourcedef->title) . html_writer::empty_tag('br') . html_writer::span(s($sourcedef->sourcetype)
            . ($sourcedef->mandatory ? '' : ' - ' . get_string('sourceoptional', 'mod_ose')), 'text-muted small'),
        'depositors' => $row->self ? s(get_string('selfdepositors', 'mod_ose'))
            : ($row->depositors ? s(implode(', ', $row->depositors)) : ose_render_status_badge(
                get_string($fromconnector ? 'batchorigin_connector' : 'sourcenodepositor', 'mod_ose'),
                $fromconnector ? 'badge-info' : 'badge-warning'
            )),
        'duedate' => $sourcedef->duedate ? ose_format_date($sourcedef->duedate) : '–',
        'status' => ose_source_status_badge($row->state),
        'lines' => $row->summary['lines'] ?? '–',
        'anomaly' => $row->summary[analyser::STATUS_ANOMALY] ?? '–',
        'unmatched' => $row->summary[analyser::STATUS_UNMATCHED] ?? '–',
        'actions' => ose_render_actions($rowactions),
    ];
});
echo $list->out($OUTPUT);

echo $OUTPUT->footer();
