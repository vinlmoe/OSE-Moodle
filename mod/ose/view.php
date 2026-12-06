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
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\declaration\line_store;
use mod_ose\local\responsibility;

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

    // La page dit à l'agent où en est SA déclaration (et non la seule campagne) et ce qu'on attend
    // de lui, avec son échéance réelle : celle d'une réouverture individuelle l'emporte.
    $sheet = \mod_ose\local\agent_manager::get_for_user($campaign->id, $USER->id);
    $declaration = $sheet ? declaration_manager::get((int) $campaign->id, (int) $sheet->id) : null;
    $declmode = declaration_manager::mode($campaign, $declaration);
    if ($declaration) {
        $state = declaration_manager::state($declaration);
        if ($state === declaration_manager::STATE_TOCOMPLETE && $declmode === declaration_manager::MODE_FORECAST) {
            $key = 'declstatehelp_forecast';
        } else if ($state === declaration_manager::STATE_TOCOMPLETE && $declmode === declaration_manager::MODE_READONLY) {
            $key = 'declstatehelp_closed';
        } else {
            $key = 'declstatehelp_' . $state;
        }
        echo html_writer::tag('p', declaration_view::state_badge($state) . ' ' . get_string($key, 'mod_ose'));
        $reason = declaration_view::reopen_reason($campaign, $sheet, $declaration);
        if ($reason !== '') {
            echo $OUTPUT->notification(get_string('declarationreopenedreason', 'mod_ose', s($reason)), 'warning', false);
        }
    } else {
        $reopened = campaign_manager::is_reopened($campaign, $USER->id);
        $key = $reopened ? 'agentstate_reopened' : 'agentstate_' . $campaign->state;
        echo html_writer::tag('p', ose_render_status_badge(ose_state_label($campaign->state), 'badge-info') . ' '
            . get_string($key, 'mod_ose'));
    }
    $due = declaration_manager::due($campaign, $declaration);
    if ($due) {
        echo html_writer::tag('p', get_string('declarationsdueon', 'mod_ose', ose_format_date($due)));
    }

    // Sa situation telle que l'établissement la connaît, absences comprises : ce sont ses données.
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

    // À faire : d'abord sa déclaration (lignes à traiter, soumission, demandes de confirmation,
    // appel), puis le prévisionnel de l'année et les enseignements qu'il saisit lui-même.
    $todo = [];
    $base = ['id' => $cm->id, 'campaignid' => $campaign->id];
    if ($declaration && $declmode === declaration_manager::MODE_FULL) {
        $counts = line_store::counts((int) $campaign->id, (int) $sheet->id);
        $toconfirm = (int) $counts[line_rules::STATUS_TOCONFIRM];
        $incomplete = (int) $counts[line_rules::STATUS_INCOMPLETE];
        if ($toconfirm || $incomplete) {
            $todo[] = [get_string('todolines', 'mod_ose', (object) ['toconfirm' => $toconfirm, 'incomplete' => $incomplete]),
                new moodle_url('/mod/ose/declaration.php', $base + ['tab' => declaration_view::TAB_TODO]),
                get_string('todolinesbutton', 'mod_ose'), true];
        }
        $missions = \mod_ose\local\activity\proof::agent_missions_missing((int) $campaign->id, (int) $sheet->id);
        if ($missions) {
            // Sans justificatif, une mission n'est pas validée : l'agent le sait avant de soumettre.
            $todo[] = [get_string('todomissionproofs', 'mod_ose', count($missions)),
                new moodle_url('/mod/ose/declaration.php', $base + ['tab' => \mod_ose\local\prefill\line_builder::MISSIONS]),
                get_string('todomissionproofsbutton', 'mod_ose'), true];
        }
        $text = $due ? get_string('todosubmitbefore', 'mod_ose', ose_format_date($due)) : get_string('todosubmit', 'mod_ose');
        $todo[] = [$text, new moodle_url('/mod/ose/declaration_submit.php', $base), get_string('submitdeclaration', 'mod_ose'),
            !$toconfirm && !$incomplete];
    }
    $requests = \mod_ose\local\verification\request_manager::for_user((int) $campaign->id, (int) $USER->id);
    if ($requests) {
        $todo[] = [get_string('todorequests', 'mod_ose', count($requests)), new moodle_url('/mod/ose/confirm_answer.php', $base),
            get_string('todorequestsbutton', 'mod_ose'), true];
    }
    if ($sheet) {
        $claimmanager = \mod_ose\local\output\claim_manager::class;
        foreach ($claimmanager::list((int) $campaign->id, $claimmanager::STATE_OPEN, (int) $sheet->id) as $claim) {
            $todo[] = [get_string('todoclaim', 'mod_ose', ose_format_date((int) $claim->timecreated)),
                new moodle_url('/mod/ose/claim.php', $base + ['claimid' => $claim->id]), get_string('claimthread', 'mod_ose'),
                false];
        }
    }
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
        // Hors collecte, la grille refuserait la saisie : l'entrée n'apparaît que lorsqu'elle mène quelque part.
        if (!\mod_ose\local\source\batch_manager::can_deposit($context, $campaign, $selfsource, (int) $USER->id)) {
            continue;
        }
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
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('campaign', 'mod_ose'), get_string('period', 'mod_ose'), get_string('state', 'mod_ose')];
    foreach (campaign_manager::get_all($ose->id) as $item) {
        $table->data[] = [
            format_string($item->label),
            get_string('periodfromto', 'mod_ose', ['from' => ose_format_date($item->startdate),
                'to' => ose_format_date($item->enddate)]),
            ose_render_status_badge(ose_state_label($item->state)),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
