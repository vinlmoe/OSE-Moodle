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
 * Page d'arrivée de l'activité. Elle enregistre la consultation puis envoie chacun vers ce qui
 * l'attend : le gestionnaire vers le suivi de la campagne, la direction vers les tableaux de bord.
 * L'agent reste ici, sur l'état de sa déclaration ; s'il porte une responsabilité (déposer une
 * source, suivre un département), un encadré le lui dit.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\responsibility;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

// L'activité déclare FEATURE_COMPLETION_TRACKS_VIEWS : la consultation s'enregistre avant toute
// redirection, sans quoi l'achèvement ne serait jamais atteint par ceux qui ne voient pas cette page.
$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$event = \mod_ose\event\course_module_viewed::create(['objectid' => $ose->id, 'context' => $context]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('ose', $ose);
$event->trigger();

if (has_capability('mod/ose:managecampaign', $context)) {
    redirect(new moodle_url('/mod/ose/campaign.php', ['id' => $cm->id]));
}
// Le validateur commence sa journée par ses actions en attente.
$current = campaign_manager::get_current($ose->id);
if (
    $current && has_capability('mod/ose:verify', $context) && !has_capability('mod/ose:declare', $context)
    && \mod_ose\local\verification\verification_manager::writable($current)
) {
    redirect(new moodle_url('/mod/ose/verification.php', ['id' => $cm->id]));
}
if (has_capability('mod/ose:viewdashboard', $context) && !has_capability('mod/ose:declare', $context)) {
    redirect(new moodle_url('/mod/ose/dashboard.php', ['id' => $cm->id]));
}

$PAGE->set_url('/mod/ose/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($ose->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, format_string($ose->name));

if ($ose->intro) {
    echo $OUTPUT->box(format_module_intro('ose', $ose, $cm->id), 'generalbox mod_introbox', 'oseintro');
}

$campaign = campaign_manager::get_current($ose->id);
if (!$campaign) {
    echo $OUTPUT->notification(get_string('nocampaign', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Responsabilités : dites en tête, à ceux-là seuls qui en portent une.
$deposits = has_capability('mod/ose:deposit', $context) ? responsibility::sources_to_deposit($campaign->id, $USER->id) : [];
$selfsources = array_filter($deposits, [\mod_ose\local\source\sourcedef_manager::class, 'is_self']);
$sources = array_diff_key($deposits, $selfsources);
$departments = has_capability('mod/ose:viewdepartment', $context)
    ? responsibility::departments_headed($campaign->id, $USER->id) : [];
if ($sources || $departments) {
    $lines = [];
    if ($sources) {
        $lines[] = get_string('responsibilitysources', 'mod_ose', count($sources));
    }
    if ($departments) {
        $lines[] = get_string('responsibilitydepartments', 'mod_ose', implode(', ', array_map(static function ($dept) {
            return format_string($dept->name);
        }, $departments)));
    }
    echo $OUTPUT->box(
        $OUTPUT->heading(get_string('myresponsibilities', 'mod_ose'), 3) . html_writer::alist($lines),
        'generalbox ose-responsibilities'
    );
}

if (has_capability('mod/ose:declare', $context)) {
    echo $OUTPUT->heading(get_string('mydeclarationfor', 'mod_ose', format_string($campaign->label)), 3);

    // La page dit toujours à l'agent où en est la campagne et ce qu'on attend de lui.
    $reopened = campaign_manager::is_reopened($campaign, $USER->id);
    $key = $reopened ? 'agentstate_reopened' : 'agentstate_' . $campaign->state;
    echo html_writer::tag('p', ose_render_status_badge(ose_state_label($campaign->state), 'badge-info') . ' '
        . get_string($key, 'mod_ose'));
    if ($campaign->declarationsdue) {
        echo html_writer::tag('p', get_string('declarationsdueon', 'mod_ose', ose_format_date($campaign->declarationsdue)));
    }

    // Sa situation telle que l'établissement la connaît, absences comprises : ce sont ses données.
    $sheet = \mod_ose\local\agent_manager::get_for_user($campaign->id, $USER->id);
    if ($sheet) {
        $depts = \mod_ose\local\department_manager::menu($campaign->id);
        $lines = [
            get_string('mysituationstatus', 'mod_ose', s(trim($sheet->status . ' ' . $sheet->corps))),
            get_string('mysituationdept', 'mod_ose', $depts[$sheet->deptid] ?? get_string('nodepartment', 'mod_ose')),
            get_string('mysituationquota', 'mod_ose', format_float($sheet->quota, 2, true, true)),
        ];
        if ($sheet->onleave) {
            $lines[] = get_string('mysituationleave', 'mod_ose', ['from' => ose_format_date($sheet->leavestart),
                'to' => ose_format_date($sheet->leaveend)]);
        }
        echo $OUTPUT->heading(get_string('mysituation', 'mod_ose'), 3);
        echo html_writer::alist($lines);

        // Sa déclaration préremplie, dès qu'elle est publiée.
        $publication = $DB->get_record('ose_publication', ['campaignid' => $campaign->id, 'agentid' => $sheet->id]);
        if ($publication) {
            $added = $DB->count_records('ose_line', ['campaignid' => $campaign->id, 'agentid' => $sheet->id,
                'origin' => \mod_ose\local\prefill\publisher::ORIGIN_ESTABLISHMENT]);
            $text = get_string('mydeclarationpublished', 'mod_ose', (object) ['date' => ose_format_date(
                (int) $publication->timepublished
            ), 'lines' => (int) $publication->linecount]);
            if ($added) {
                $text .= ' ' . get_string('mydeclarationadded', 'mod_ose', $added);
            }
            echo $OUTPUT->notification($text, 'info', false);
            echo html_writer::div(html_writer::link(
                new moodle_url('/mod/ose/declaration.php', ['id' => $cm->id, 'campaignid' => $campaign->id]),
                get_string('declarationopen', 'mod_ose'),
                ['class' => 'btn btn-primary']
            ), 'mb-3');
        }
    }

    // Dossier permanent : formations, expertises, déclarées à tout moment, hors campagne.
    $permanent = $sheet ? \mod_ose\local\record\record_manager::rubrics(new \mod_ose\local\prefill\settings((int) $campaign->id))
        : [];
    if ($permanent && has_capability('mod/ose:declare', $context)) {
        echo html_writer::div(html_writer::span(get_string('recordsviewhelp', 'mod_ose'), 'mr-2') . html_writer::link(
            new moodle_url('/mod/ose/record.php', ['id' => $cm->id, 'campaignid' => $campaign->id]),
            get_string('recordsopen', 'mod_ose'),
            ['class' => 'btn btn-sm btn-secondary']
        ), 'mb-3');
    }

    // À faire : le prévisionnel de l'année et les enseignements que l'enseignant saisit lui-même.
    $todo = [];
    if ($sheet && $campaign->planstate !== campaign_manager::PLAN_FERME) {
        $plan = \mod_ose\local\plan\plan_manager::plan((int) $campaign->id, (int) $sheet->id, false);
        $planoptions = \mod_ose\local\plan\plan_options::get($campaign);
        $planurl = new moodle_url('/mod/ose/plan.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
        if (\mod_ose\local\plan\plan_manager::editable($campaign, $plan)) {
            $text = get_string('todoplan', 'mod_ose');
            if ($planoptions['deadline']) {
                $text .= ' ' . get_string('plandeadline', 'mod_ose', ose_format_date($planoptions['deadline']));
            }
            $todo[] = [$text, $planurl, get_string('todoplanbutton', 'mod_ose'), true];
        } else if ($plan) {
            $todo[] = [get_string('todoplan_' . $plan->state, 'mod_ose'), $planurl, get_string('todoplanview', 'mod_ose'), false];
        }
    }
    if ($sheet) {
        $sourcechanges = \mod_ose\local\prefill\source_changes::pending_count((int) $campaign->id, (int) $sheet->id);
        if ($sourcechanges) {
            $todo[] = [get_string('todolinechanges', 'mod_ose', $sourcechanges), new moodle_url('/mod/ose/line_changes.php', [
                'id' => $cm->id, 'campaignid' => $campaign->id]), get_string('linechanges_open', 'mod_ose'), true];
        }
    }
    foreach ($selfsources as $selfsource) {
        $own = \mod_ose\local\source\batch_manager::current_own((int) $selfsource->id, (int) $USER->id);
        $text = get_string($own ? 'todoselfdone' : 'todoself', 'mod_ose', format_string($selfsource->title));
        if (!$own && $selfsource->duedate) {
            $text .= ' ' . get_string('plandeadline', 'mod_ose', ose_format_date((int) $selfsource->duedate));
        }
        $todo[] = [$text, new moodle_url('/mod/ose/deposit_grid.php', ['id' => $cm->id, 'campaignid' => $campaign->id,
            'sourcedefid' => $selfsource->id]), get_string($own ? 'todoselfedit' : 'todoselfbutton', 'mod_ose'), !$own];
    }
    if ($todo) {
        $items = [];
        foreach ($todo as [$text, $url, $label, $primary]) {
            $items[] = html_writer::span($text, 'mr-2') . html_writer::link($url, $label, ['class' => 'btn btn-sm '
                . ($primary ? 'btn-primary' : 'btn-secondary')]);
        }
        echo $OUTPUT->box(
            $OUTPUT->heading(get_string('todoheading', 'mod_ose'), 3) . html_writer::alist($items, ['class' => 'list-unstyled']),
            'generalbox ose-todo'
        );
    }

    // Cours mal attribués : l'enseignant propose, ses collègues confirment.
    if (\mod_ose\local\source\line_reassigner::can_use($context, $campaign, (int) $USER->id)) {
        $waiting = \mod_ose\local\source\line_reassigner::waiting_count($campaign, (int) $USER->id);
        $content = html_writer::tag('p', get_string('reassignteacher_help', 'mod_ose'));
        if ($waiting) {
            $content .= $OUTPUT->notification(get_string('reassignwaiting', 'mod_ose', $waiting), 'warning', false);
        }
        $content .= html_writer::link(
            new moodle_url('/mod/ose/reassign.php', ['id' => $cm->id, 'campaignid' => $campaign->id]),
            get_string($waiting ? 'reassignanswerrequests' : 'reassignteacherbutton', 'mod_ose'),
            ['class' => 'btn ' . ($waiting ? 'btn-primary' : 'btn-secondary')]
        );
        echo $OUTPUT->box(
            $OUTPUT->heading(get_string('reassignteacher', 'mod_ose'), 3) . $content,
            'generalbox ose-reassign-teacher'
        );
    }

    echo $OUTPUT->heading(get_string('mycampaigns', 'mod_ose'), 3);
    // Sans tri demandé, les campagnes restent dans l'ordre où campaign_manager les rend.
    $list = new data_list($PAGE->url, [
        'campaign' => get_string('campaign', 'mod_ose'),
        'period' => get_string('period', 'mod_ose'),
        'state' => get_string('state', 'mod_ose'),
    ], ['caption' => get_string('mycampaigns', 'mod_ose')]);
    foreach (campaign_manager::get_all($ose->id) as $item) {
        $label = format_string($item->label);
        $list->add($item, [
            'campaign' => $label,
            'period' => (int) $item->startdate,
            'state' => (int) array_search($item->state, campaign_manager::STATES, true),
        ], $label . ' ' . ose_state_label($item->state));
    }
    $list->cells(static function ($item): array {
        return [
            'campaign' => format_string($item->label),
            'period' => get_string('periodfromto', 'mod_ose', ['from' => ose_format_date($item->startdate),
                'to' => ose_format_date($item->enddate)]),
            'state' => ose_render_status_badge(ose_state_label($item->state)),
        ];
    });
    echo $list->out($OUTPUT);
}

echo $OUTPUT->footer();
