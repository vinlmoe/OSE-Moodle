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
 * Vérification d'un agent : ses totaux initial / déclaré / validé en tête, puis ses lignes par
 * rubrique, initiale et déclarée côte à côte dans le même tableau, avec les décisions de groupe,
 * ses arbitrages et la clôture de sa vérification.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\calc\decimal;
use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = required_param('agentid', PARAM_INT);
$deptid = optional_param('deptid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$tools = verification_manager::tools((int) $campaign->id);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$queueurl = ose_get_returnurl(new moodle_url('/mod/ose/verify_queue.php', $base + ['search' => $agent->lastname]));
$pageurl = new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $agent->id]
    + ($deptid ? ['deptid' => $deptid] : []) + ['returnurl' => $queueurl->out_as_local_url(false)]);
$name = trim($agent->lastname . ' ' . $agent->firstname);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . $name);
$PAGE->set_heading(format_string($course->fullname));

$state = $DB->get_record('ose_verif_agent', ['campaignid' => $campaign->id, 'agentid' => $agent->id]);
$rows = $DB->get_records('ose_verif_line', ['campaignid' => $campaign->id, 'agentid' => $agent->id], 'rubric, id');
$writable = verification_manager::writable($campaign);
$validated = $state && $state->state === vocabulary::AGENT_VALIDATED;
$returnurl = $pageurl->out_as_local_url(false);

echo ose_page_header($cm, $context, get_string('verifagentof', 'mod_ose', s($name)));
// Retour à la liste d'où l'on vient, avec ses filtres ; agents voisins dans l'ordre alphabétique.
[$previousid, $nextid] = verification_view::neighbours((int) $campaign->id, $agent, $deptid);
$navigation = [get_string('verifbacktoqueue', 'mod_ose') => $queueurl];
foreach (['verifpreviousagent' => $previousid, 'verifnextagent' => $nextid] as $string => $neighbour) {
    if ($neighbour) {
        $navigation[get_string($string, 'mod_ose')] = new moodle_url($pageurl, ['agentid' => $neighbour]);
    }
}
echo html_writer::div(ose_render_actions($navigation), 'mb-2');
// RIPEC C2 : un dépassement de plafond est signalé au validateur, jamais corrigé.
foreach ((new \mod_ose\local\activity\ripec_c2((int) $campaign->id))->alerts((int) $agent->id) as $alert) {
    echo $OUTPUT->notification(get_string('ripecc2alert', 'mod_ose', $alert), 'warning', false);
}

if (!$state || !$rows) {
    echo $OUTPUT->notification(get_string('verifagentnone', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}

// Totaux en tête.
$total = decimal::zero();
foreach ($rows as $row) {
    if (
        $row->status === vocabulary::STATUS_VALIDATED && !$row->excluded && $row->eqtd !== null
            && verification_manager::role($tools, (string) $row->circuit) !== vocabulary::ROLE_INFO
    ) {
        $total = $total->add(decimal::of((string) $row->eqtd));
    }
}
$badges = verification_view::badge(
    get_string('verifagentstate_' . $state->state, 'mod_ose'),
    $validated ? 'badge-success' : 'badge-warning'
);
if ($state->alert) {
    $badges .= ' ' . verification_view::badge(get_string('verifalert', 'mod_ose'), 'badge-danger');
}
echo html_writer::tag('p', $badges);
$totals = new html_table();
$totals->attributes['class'] = 'generaltable ose-verif-totals';
$totals->head = [get_string('verifinitial', 'mod_ose'), get_string('verifdeclared', 'mod_ose'),
    get_string('verifvalidated', 'mod_ose'), get_string('verifleave', 'mod_ose')];
$totals->data[] = [verification_view::number($state->initialeqtd), verification_view::number($state->declaredeqtd),
    verification_view::number($total), verification_view::number($state->leaveeqtd)];
echo html_writer::table($totals);
echo verification_view::chart(
    [$name => [$state->initialeqtd, $state->declaredeqtd, $total->stored()]],
    get_string('verifagentcaption', 'mod_ose')
);

// Clôture de la vérification de l'agent.
$actions = [];
if ($writable && !$validated) {
    $actions[get_string('verifvalidateagent', 'mod_ose')] = new moodle_url(
        '/mod/ose/verify_agent_state.php',
        $base + ['agentid' => $agent->id, 'action' => 'validate', 'deptid' => $deptid, 'returnurl' => $returnurl]
    );
    $actions[get_string('arbitrationnew', 'mod_ose')] = new moodle_url(
        '/mod/ose/arbitration_edit.php',
        $base + ['agentid' => $agent->id]
    );
}
if ($writable && $validated) {
    $actions[get_string('verifreopenagent', 'mod_ose')] = new moodle_url(
        '/mod/ose/verify_agent_state.php',
        $base + ['agentid' => $agent->id, 'action' => 'reopen', 'deptid' => $deptid, 'returnurl' => $returnurl]
    );
}
$actions[get_string('verifhistory', 'mod_ose')] = new moodle_url('/mod/ose/verify_history.php', $base + ['agentid' => $agent->id]);
echo html_writer::div(ose_render_actions($actions, 'btn btn-secondary mr-1 mb-1'), 'mb-3');

// Repères P1 à P5 relevés au préremplissage : signalés ici, détaillés et arbitrés sur la page
// d'arbitrage. Rien n'est appliqué sans le validateur.
$benchmarks = \mod_ose\local\verification\arbitration_aid::proposals((int) $campaign->id, (int) $agent->id);
if ($benchmarks) {
    $kinds = array_unique(array_map(static function ($proposal): string {
        return get_string('prefillkind_' . $proposal->kind, 'mod_ose');
    }, $benchmarks));
    $message = get_string('aidbenchmarksfound', 'mod_ose', implode(', ', $kinds));
    if ($writable && !$validated) {
        $message .= ' ' . html_writer::link(
            new moodle_url('/mod/ose/arbitration_edit.php', $base + ['agentid' => $agent->id]),
            get_string('aidopen', 'mod_ose')
        );
    }
    echo $OUTPUT->notification($message, 'info', false);
}
if ($validated) {
    echo $OUTPUT->notification(get_string('verifagentvalidatedon', 'mod_ose', userdate($state->timevalidated)), 'success', false);
    $excluded = array_filter($rows, static function ($row) {
        return (bool) $row->excluded;
    });
    if ($excluded) {
        echo $OUTPUT->notification(get_string('verifexcludedlines', 'mod_ose', implode(', ', array_map(static function ($row) {
            return s($row->ref);
        }, $excluded))), 'warning', false);
    }
}

// Lignes par rubrique.
$byrubric = [];
foreach ($rows as $row) {
    $byrubric[$row->rubric][] = $row;
}
$groupactions = [];
foreach (vocabulary::GROUP_ACTIONS as $action) {
    if ($action !== vocabulary::ACTION_CONFIRM) {
        $groupactions[$action] = get_string('verifaction_' . $action, 'mod_ose');
    }
}
// Pièces jointes des lignes : lues une fois pour toute la page.
$withfiles = \mod_ose\local\activity\proof::lines_with_files((int) $context->id);
foreach ($byrubric as $rubric => $lines) {
    echo $OUTPUT->heading(verification_view::rubric_label($tools, (string) $rubric), 3);
    if ($writable && !$validated) {
        // Décision de groupe (agent + rubrique) : confirmée sur la page suivante.
        echo html_writer::start_tag('form', ['method' => 'get', 'action' => (new moodle_url('/mod/ose/verify_bulk.php'))
            ->out(false), 'class' => 'form-inline mb-2']);
        echo html_writer::input_hidden_params(new moodle_url('', $base + ['agentid' => $agent->id, 'rubric' => $rubric,
            'returnurl' => $returnurl]));
        $suffix = '_' . clean_param((string) $rubric, PARAM_ALPHANUMEXT);
        echo html_writer::label(get_string('verifgroupaction', 'mod_ose'), 'id_bulkaction' . $suffix, false, ['class' => 'mr-1']);
        echo html_writer::select(
            $groupactions,
            'bulkaction',
            vocabulary::ACTION_VALIDATE,
            false,
            ['id' => 'id_bulkaction' . $suffix, 'class' => 'custom-select mr-2']
        );
        echo html_writer::label(get_string('verifcircuit', 'mod_ose'), 'id_bulkcircuit' . $suffix, false, ['class' => 'mr-1']);
        echo html_writer::select(
            verification_view::circuit_menu($tools),
            'bulkcircuit',
            $tools->default,
            false,
            ['id' => 'id_bulkcircuit' . $suffix, 'class' => 'custom-select mr-2']
        );
        echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-secondary',
            'value' => get_string('verifgroupdecide', 'mod_ose', verification_view::rubric_label($tools, (string) $rubric))]);
        echo html_writer::end_tag('form');
    }
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-verif-agent';
    $table->head = [get_string('verifref', 'mod_ose'), get_string('verifinitial', 'mod_ose'),
        get_string('verifdeclared', 'mod_ose'), get_string('verifnature', 'mod_ose'), get_string('verifeqtdinitial', 'mod_ose'),
        get_string('verifeqtddeclared', 'mod_ose'), get_string('verifeqtdvalidated', 'mod_ose'),
        get_string('verifstatus', 'mod_ose'), get_string('actions')];
    $cache = verification_view::prefetch($lines);
    foreach ($lines as $row) {
        [$initial, $declared] = verification_view::values($row, $cache);
        $proof = '';
        if ($row->lineid && ($record = $cache['line'][(int) $row->lineid] ?? null)) {
            $proof = \mod_ose\local\activity\proof::html($context, $tools->settings, $record, $withfiles);
        }
        $status = verification_view::status_badge((string) $row->status) . ' '
            . verification_view::circuit_label($tools, (string) $row->circuit)
            . ($row->source !== vocabulary::SOURCE_AUTO ? ' ' . verification_view::badge(
                get_string('verifsource_' . $row->source, 'mod_ose'),
                'badge-light'
            ) : '')
            . ($row->excluded ? ' ' . verification_view::badge(get_string('verifexcluded', 'mod_ose'), 'badge-dark') : '');
        $correction = verification_view::correction($tools, $row);
        $links = [];
        if ($writable && !$validated && !$row->replacedby) {
            $links[get_string('verifdecide', 'mod_ose')] = new moodle_url('/mod/ose/verify_decide.php', $base
                + ['verifid' => $row->id, 'returnurl' => $returnurl]);
        }
        $table->data[] = [
            s($row->ref),
            $initial ? verification_view::summary($tools, $initial['rubric'], $initial['data']) : '–',
            ($declared ? verification_view::summary($tools, $declared['rubric'], $declared['data']) : '–')
                . (($comment = verification_view::comment($tools, $declared)) !== '' ? html_writer::div(
                    get_string('verifcomment', 'mod_ose') . ' : ' . s($comment),
                    'small text-muted'
                ) : '')
                . ($proof !== '' ? html_writer::div($proof, 'small') : ''),
            verification_view::nature_badge($row),
            verification_view::number($row->initialeqtd),
            verification_view::number($row->declaredeqtd),
            verification_view::number($row->eqtd) . ($correction !== '' ? html_writer::div(s($correction), 'small') : ''),
            $status,
            ose_render_actions($links),
        ];
    }
    echo html_writer::table($table);
}

// Arbitrages de l'agent.
$register = arbitration_manager::register((int) $campaign->id, (int) $agent->id);
if ($register) {
    echo $OUTPUT->heading(get_string('arbitrations', 'mod_ose'), 3);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-arbitrations';
    $table->head = [get_string('arbitrationtype', 'mod_ose'), get_string('verifref', 'mod_ose'),
        get_string('verifeqtd', 'mod_ose'), get_string('verifcircuit', 'mod_ose'), get_string('verifreason', 'mod_ose'),
        get_string('date'), get_string('evidenceintegrity', 'mod_ose'), get_string('actions')];
    $integrity = \mod_ose\local\verification\arbitration_evidence::check_campaign((int) $campaign->id);
    foreach ($register as $arbitration) {
        $integritystate = $integrity[(int) $arbitration->id] ?? \mod_ose\local\verification\arbitration_evidence::UNSEALED;
        $table->data[] = [
            get_string('arbitrationtype_' . $arbitration->type, 'mod_ose') . ($arbitration->revoked ? ' '
                . verification_view::badge(get_string('verifrevoked', 'mod_ose'), 'badge-secondary') : ''),
            s($arbitration->ref),
            verification_view::number($arbitration->eqtd),
            verification_view::circuit_label($tools, (string) $arbitration->circuit),
            s($arbitration->reason),
            userdate($arbitration->timecreated),
            ose_render_status_badge(
                get_string('evidencestate_' . $integritystate, 'mod_ose'),
                \mod_ose\output\arbitration_dossier::BADGES[$integritystate]
            ),
            ose_render_actions([get_string('evidencedossier', 'mod_ose') => new moodle_url(
                '/mod/ose/arbitration.php',
                $base + ['arbitrationid' => $arbitration->id]
            )]),
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
