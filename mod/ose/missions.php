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
 * Missions de la campagne : catalogue (libellé, eqTD par défaut, description) et tableau
 * missions × agents (eqTD accordés, commentaire). « Verser au préremplissage » lance le
 * connecteur interne « missions », qui crée un lot de source C5 soumis au contrôle habituel.
 * Une mission tenue à plusieurs se partage par quotes-parts ; ses points RIPEC C2 suivent la
 * même quote-part, sont rapprochés des plafonds et s'exportent pour les ressources humaines.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use core\output\notification;
use mod_ose\local\activity\mission_manager;
use mod_ose\local\activity\ripec_c2;
use mod_ose\local\connector\sync_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$edit = optional_param('edit', 0, PARAM_INT);
$filtermission = optional_param('mission', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/missions.php', $params);
$PAGE->set_url(new moodle_url($pageurl, array_filter(['mission' => $filtermission])));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('missions', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$closed = $campaign->state === \mod_ose\local\campaign_manager::STATE_CLOTUREE;
$ripec = new ripec_c2((int) $campaign->id);

if ($download !== '') {
    // Export RH : une ligne par affectation qui donne des points RIPEC C2.
    \core\dataformat::download_data(
        clean_filename(get_string('ripecc2export', 'mod_ose') . ' ' . format_string($campaign->label)),
        $download,
        ripec_c2::export_columns(),
        new ArrayIterator($ripec->export_rows()),
        [\mod_ose\local\output\spreadsheet_text::class, 'row']
    );
    die();
}

if ($action !== '' && confirm_sesskey()) {
    $message = '';
    try {
        switch ($action) {
            case 'savemission':
                mission_manager::save_mission($campaign, [
                    'id' => optional_param('missionid', 0, PARAM_INT),
                    'label' => required_param('label', PARAM_TEXT),
                    'eqtd' => optional_param('eqtd', '', PARAM_RAW_TRIMMED),
                    'description' => optional_param('description', '', PARAM_TEXT),
                    'c2points' => optional_param('c2points', '', PARAM_RAW_TRIMMED),
                    'c2group' => optional_param('c2group', '', PARAM_TEXT),
                ], (int) $USER->id);
                $message = get_string('missionsaved', 'mod_ose');
                break;
            case 'deletemission':
                mission_manager::delete_mission($campaign, required_param('missionid', PARAM_INT));
                $message = get_string('missiondeleted', 'mod_ose');
                break;
            case 'assign':
                mission_manager::assign(
                    $campaign,
                    required_param('missionid', PARAM_INT),
                    required_param('agentid', PARAM_INT),
                    optional_param('eqtd', '', PARAM_RAW_TRIMMED),
                    optional_param('comment', '', PARAM_TEXT),
                    (int) $USER->id,
                    optional_param('share', '', PARAM_RAW_TRIMMED),
                    optional_param('c2points', '', PARAM_RAW_TRIMMED)
                );
                $message = get_string('missionassigned', 'mod_ose');
                break;
            case 'unassign':
                mission_manager::unassign($campaign, required_param('assignmentid', PARAM_INT));
                $message = get_string('missionunassigned', 'mod_ose');
                break;
            case 'copyprevious':
                [$missions, $assigned, $lost] = mission_manager::copy_from_previous($campaign, (int) $USER->id);
                $message = get_string('missioncopied', 'mod_ose', (object) ['missions' => $missions, 'assigned' => $assigned,
                    'lost' => $lost]);
                break;
            case 'sync':
                $result = sync_manager::run('missions', $campaign, (int) $USER->id);
                $message = get_string('connectorsync:' . $result->result, 'mod_ose', $result->message);
                break;
        }
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, notification::NOTIFY_ERROR);
    }
    redirect($pageurl, $message, null, notification::NOTIFY_SUCCESS);
}

$missions = mission_manager::missions((int) $campaign->id);
$hidden = static function (array $values): string {
    $html = '';
    foreach ($values as $name => $value) {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    return $html;
};
$base = $params + ['sesskey' => sesskey()];
$post = static function (
    array $values,
    string $label,
    string $class = 'btn btn-sm btn-secondary'
) use (
    $pageurl,
    $hidden,
    $base
): string {
    return html_writer::tag('form', $hidden($base + $values) . html_writer::tag('button', $label, ['type' => 'submit',
        'class' => $class]), ['method' => 'post', 'action' => $pageurl->out_omit_querystring(), 'class' => 'd-inline']);
};

echo ose_page_header($cm, $context, get_string('missionsof', 'mod_ose', format_string($campaign->label)));
echo html_writer::tag('p', get_string('missions_help', 'mod_ose'));

$buttons = '';
if (!$closed) {
    $buttons .= $post(['action' => 'sync'], get_string('missionsync', 'mod_ose'), 'btn btn-primary mr-1 mb-1');
    if (!empty($campaign->previousid)) {
        $buttons .= $post(
            ['action' => 'copyprevious'],
            get_string('missioncopyprevious', 'mod_ose'),
            'btn btn-secondary mr-1 mb-1'
        );
    }
}
$state = sync_manager::state((int) $campaign->id, 'missions');
if ($state->batchid) {
    $buttons .= html_writer::link(
        new moodle_url('/mod/ose/batch.php', ['id' => $cm->id, 'batchid' => $state->batchid]),
        get_string('connectorlink:batch', 'mod_ose'),
        ['class' => 'btn btn-secondary mr-1 mb-1']
    );
}
echo html_writer::div($buttons, 'mb-3');

// Catalogue.
echo $OUTPUT->heading(get_string('missioncatalogue', 'mod_ose'), 3);
$editing = $edit && isset($missions[$edit]) ? $missions[$edit] : null;
if ($missions) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-missions';
    $table->head = [get_string('missionlabel', 'mod_ose'), get_string('missioneqtd', 'mod_ose'),
        get_string('missionc2points', 'mod_ose'), get_string('missionc2group', 'mod_ose'),
        get_string('missiondescription', 'mod_ose'), get_string('missionagents', 'mod_ose'),
        get_string('missionshares', 'mod_ose'), get_string('actions')];
    $counts = [];
    foreach (mission_manager::assignments((int) $campaign->id) as $assignment) {
        $counts[$assignment->missionid] = ($counts[$assignment->missionid] ?? 0) + 1;
    }
    $shares = mission_manager::shares((int) $campaign->id);
    // Somme des quotes-parts d'une mission : signalée au-delà de 100 %.
    $sharecell = static function (?float $share): string {
        if ($share === null) {
            return '–';
        }
        $text = ripec_c2::format($share) . ' %';
        return $share > 100.00005 ? ose_render_status_badge(
            get_string('missionsharesover', 'mod_ose', ripec_c2::format($share)),
            'badge-warning'
        ) : $text;
    };
    foreach ($missions as $mission) {
        $actions = '';
        if (!$closed) {
            $actions = html_writer::link(
                new moodle_url($pageurl, ['edit' => $mission->id]),
                get_string('edit'),
                ['class' => 'btn btn-sm btn-secondary mr-1']
            ) . $post(
                ['action' => 'deletemission', 'missionid' => $mission->id],
                get_string('delete')
            );
        }
        $table->data[] = [
            html_writer::link(new moodle_url($pageurl, ['mission' => $mission->id]), format_string($mission->label)),
            $mission->eqtd === null ? '–' : format_float((float) $mission->eqtd, -1),
            $mission->c2points === null ? '–' : format_float((float) $mission->c2points, -1),
            s((string) $mission->c2group),
            s($mission->description),
            (int) ($counts[$mission->id] ?? 0),
            $sharecell($shares[$mission->id] ?? null),
            $actions,
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('missionnone', 'mod_ose'), 'info', false);
}
if (!$closed) {
    $form = $hidden($base + ['action' => 'savemission', 'missionid' => $editing ? $editing->id : 0])
        . html_writer::div(
            html_writer::label(get_string('missionlabel', 'mod_ose'), 'id_missionlabel', true, ['class' => 'mr-2'])
            . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'label', 'id' => 'id_missionlabel', 'size' => 40,
                'required' => 'required', 'class' => 'form-control d-inline-block w-auto mr-3',
                'value' => $editing ? $editing->label : ''])
            . html_writer::label(get_string('missioneqtd', 'mod_ose'), 'id_missioneqtd', true, ['class' => 'mr-2'])
            . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'eqtd', 'id' => 'id_missioneqtd', 'size' => 6,
                'class' => 'form-control d-inline-block w-auto mr-3',
                'value' => $editing && $editing->eqtd !== null ? format_float((float) $editing->eqtd, -1) : '']),
            'mb-2'
        )
        . html_writer::div(
            html_writer::label(get_string('missiondescription', 'mod_ose'), 'id_missiondescription', true, ['class' => 'mr-2'])
            . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'description', 'id' => 'id_missiondescription',
                'size' => 70, 'class' => 'form-control d-inline-block w-auto mr-3',
                'value' => $editing ? $editing->description : '']),
            'mb-2'
        )
        . html_writer::div(
            html_writer::label(get_string('missionc2points', 'mod_ose'), 'id_missionc2points', true, ['class' => 'mr-2'])
            . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'c2points', 'id' => 'id_missionc2points', 'size' => 6,
                'class' => 'form-control d-inline-block w-auto mr-3',
                'value' => $editing && $editing->c2points !== null ? format_float((float) $editing->c2points, -1) : ''])
            . html_writer::label(get_string('missionc2group', 'mod_ose'), 'id_missionc2group', true, ['class' => 'mr-2'])
            . html_writer::select(
                array_combine(array_keys($ripec->groups()), array_keys($ripec->groups())),
                'c2group',
                $editing ? (string) $editing->c2group : '',
                ['' => get_string('missionc2nogroup', 'mod_ose')],
                ['id' => 'id_missionc2group', 'class' => 'custom-select mr-3']
            ),
            'mb-2'
        )
        . html_writer::tag(
            'button',
            get_string($editing ? 'missionupdate' : 'missionadd', 'mod_ose'),
            ['type' => 'submit', 'class' => 'btn btn-primary']
        );
    echo html_writer::tag('form', $form, ['method' => 'post', 'action' => $pageurl->out_omit_querystring(),
        'class' => 'mb-4 ose-mission-form']);
}

// Tableau missions × agents.
echo $OUTPUT->heading(get_string('missionassignments', 'mod_ose'), 3);
$assignments = mission_manager::assignments((int) $campaign->id, $filtermission);
if ($filtermission && isset($missions[$filtermission])) {
    echo html_writer::tag('p', get_string('missionfiltered', 'mod_ose', format_string($missions[$filtermission]->label))
        . ' ' . html_writer::link($pageurl, get_string('missionshowall', 'mod_ose')));
}
if ($assignments) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-mission-agents';
    $table->head = [get_string('missionlabel', 'mod_ose'), get_string('agent', 'mod_ose'),
        get_string('missionshare', 'mod_ose'), get_string('missioneqtdgranted', 'mod_ose'),
        get_string('missionc2pointsgranted', 'mod_ose'), get_string('missioncomment', 'mod_ose'), get_string('actions')];
    $fromshare = static function ($own, $mission) {
        return $own === null && $mission !== null
            ? ' ' . html_writer::span(get_string('missiondefault', 'mod_ose'), 'text-muted small') : '';
    };
    foreach ($assignments as $assignment) {
        $points = mission_manager::granted($assignment, 'c2points');
        $table->data[] = [
            format_string($assignment->label),
            s(trim($assignment->lastname . ' ' . $assignment->firstname)),
            ripec_c2::format(mission_manager::share($assignment)) . ' %',
            s(mission_manager::eqtd($assignment)) . $fromshare($assignment->eqtd, $assignment->missioneqtd),
            ($points === null ? '' : ripec_c2::format($points)) . $fromshare($assignment->c2points, $assignment->missionc2points),
            s($assignment->comment),
            $closed ? '' : $post(['action' => 'unassign', 'assignmentid' => $assignment->id], get_string(
                'missionremove',
                'mod_ose'
            )),
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('missionnoassignment', 'mod_ose'), 'info', false);
}
if (!$closed && $missions) {
    $missionmenu = [];
    foreach ($missions as $mission) {
        $missionmenu[$mission->id] = format_string($mission->label);
    }
    $agentmenu = [];
    foreach (
        $DB->get_records(
            'ose_agent',
            ['campaignid' => $campaign->id],
            'lastname, firstname, id',
            'id, lastname, firstname'
        ) as $agent
    ) {
        $agentmenu[$agent->id] = trim($agent->lastname . ' ' . $agent->firstname);
    }
    $form = $hidden($base + ['action' => 'assign'])
        . html_writer::label(get_string('missionlabel', 'mod_ose'), 'id_assignmission', true, ['class' => 'mr-2'])
        . html_writer::select($missionmenu, 'missionid', $filtermission ?: '', false, ['id' => 'id_assignmission',
            'class' => 'custom-select mr-3'])
        . html_writer::label(get_string('agent', 'mod_ose'), 'id_assignagent', true, ['class' => 'mr-2'])
        . html_writer::select($agentmenu, 'agentid', '', ['' => 'choosedots'], ['id' => 'id_assignagent',
            'class' => 'custom-select mr-3', 'required' => 'required'])
        . html_writer::label(get_string('missionshare', 'mod_ose'), 'id_assignshare', true, ['class' => 'mr-2'])
        . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'share', 'id' => 'id_assignshare', 'size' => 5,
            'class' => 'form-control d-inline-block w-auto mr-3', 'placeholder' => '100'])
        . html_writer::label(get_string('missioneqtdgranted', 'mod_ose'), 'id_assigneqtd', true, ['class' => 'mr-2'])
        . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'eqtd', 'id' => 'id_assigneqtd', 'size' => 6,
            'class' => 'form-control d-inline-block w-auto mr-3', 'placeholder' => get_string('missiondefault', 'mod_ose')])
        . html_writer::label(get_string('missionc2pointsgranted', 'mod_ose'), 'id_assignc2points', true, ['class' => 'mr-2'])
        . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'c2points', 'id' => 'id_assignc2points', 'size' => 6,
            'class' => 'form-control d-inline-block w-auto mr-3', 'placeholder' => get_string('missiondefault', 'mod_ose')])
        . html_writer::label(get_string('missioncomment', 'mod_ose'), 'id_assigncomment', true, ['class' => 'mr-2'])
        . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'comment', 'id' => 'id_assigncomment', 'size' => 30,
            'class' => 'form-control d-inline-block w-auto mr-3'])
        . html_writer::tag('button', get_string('missionassign', 'mod_ose'), ['type' => 'submit', 'class' => 'btn btn-primary']);
    echo html_writer::tag('form', $form, ['method' => 'post', 'action' => $pageurl->out_omit_querystring(),
        'class' => 'form-inline mb-3 ose-assign-form']);
}

// RIPEC C2 : points par agent et par groupe, valeur du point, montant plafonné.
$distribution = $ripec->distribution();
$money = static function (float $value): string {
    return format_float($value, 2);
};
$mode = $distribution->budget > 0
    ? get_string('ripecc2modebudget', 'mod_ose', (object) ['budget' => $money($distribution->budget),
        'points' => ripec_c2::format($distribution->points), 'value' => format_float($distribution->pointvalue, 4),
        'distributed' => $money($distribution->distributed), 'leftover' => $money($distribution->leftover)])
    : get_string('ripecc2modefixed', 'mod_ose', (object) ['value' => $money($distribution->pointvalue)]);
$groupceilings = array_map(static function (string $group, float $ceiling) use ($money): string {
    return $group . ' : ' . ($ceiling > 0 ? $money($ceiling) . ' €' : get_string('ripecc2noceiling', 'mod_ose'));
}, array_keys($ripec->groups()), $ripec->groups());
echo $OUTPUT->heading(get_string('ripecc2', 'mod_ose'), 3);
if ($ripec->legacy()) {
    echo $OUTPUT->notification(get_string('ripecc2legacy', 'mod_ose'), 'warning', false);
}
echo html_writer::tag('p', get_string('ripecc2_help', 'mod_ose', (object) ['mode' => $mode,
    'groups' => implode(', ', $groupceilings) ?: '–']));
$summary = $ripec->summary();
if ($summary) {
    echo $OUTPUT->download_dataformat_selector(
        get_string('ripecc2export', 'mod_ose'),
        new moodle_url('/mod/ose/missions.php'),
        'download',
        $params
    );
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-ripec-c2';
    $groupnames = array_keys($ripec->groups());
    foreach ($summary as $agent) {
        foreach (array_keys($agent->groups) as $group) {
            if (!in_array($group, $groupnames, true)) {
                $groupnames[] = $group;
            }
        }
    }
    $table->head = array_merge([get_string('agent', 'mod_ose')], array_map(static function (string $group): string {
        return $group === '' ? get_string('missionc2nogroup', 'mod_ose') : $group;
    }, $groupnames), [get_string('ripecc2total', 'mod_ose'), get_string('ripecc2rawamount', 'mod_ose'),
        get_string('ripecc2alerts', 'mod_ose'), get_string('ripecc2amount', 'mod_ose')]);
    foreach ($summary as $agent) {
        $row = [s($agent->name)];
        foreach ($groupnames as $group) {
            $row[] = isset($agent->groups[$group]) ? ripec_c2::format($agent->groups[$group]) : '';
        }
        $row[] = ripec_c2::format($agent->total);
        $row[] = $money($agent->rawamount);
        $ceiling = $agent->ceiling > 0 ? $money($agent->ceiling) . ' (' . s($agent->ceilinggroup) . ') ' : '';
        $row[] = $ceiling . ($agent->alerts ? implode(' ', array_map(static function (string $alert): string {
            return ose_render_status_badge($alert, 'badge-warning');
        }, $agent->alerts)) : ose_render_status_badge(get_string('ripecc2ok', 'mod_ose'), 'badge-success'));
        $row[] = html_writer::tag('strong', $money($agent->amount));
        $table->data[] = $row;
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('ripecc2none', 'mod_ose'), 'info', false);
}

echo $OUTPUT->footer();
