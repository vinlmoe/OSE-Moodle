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
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = required_param('agentid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
$tools = verification_manager::tools((int) $campaign->id);
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/verify_agent.php', $base + ['agentid' => $agent->id]);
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
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/ose/verify_queue.php', $base + ['search' => $agent->lastname]),
    get_string('verifbacktoqueue', 'mod_ose')
), 'mb-2');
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
        $base + ['agentid' => $agent->id, 'action' => 'validate', 'returnurl' => $returnurl]
    );
    $actions[get_string('arbitrationnew', 'mod_ose')] = new moodle_url(
        '/mod/ose/arbitration_edit.php',
        $base + ['agentid' => $agent->id, 'returnurl' => $returnurl]
    );
}
if ($writable && $validated) {
    $actions[get_string('verifreopenagent', 'mod_ose')] = new moodle_url(
        '/mod/ose/verify_agent_state.php',
        $base + ['agentid' => $agent->id, 'action' => 'reopen', 'returnurl' => $returnurl]
    );
}
$actions[get_string('verifhistory', 'mod_ose')] = new moodle_url('/mod/ose/verify_history.php', $base + ['agentid' => $agent->id]);
echo html_writer::div(ose_render_actions($actions, 'btn btn-secondary mr-1 mb-1'), 'mb-3');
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
$statuses = [];
foreach (vocabulary::STATUSES as $value) {
    $statuses[$value] = get_string('verifstatus_' . $value, 'mod_ose');
}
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
    // Une liste par rubrique, chacune avec ses propres paramètres : trier ou filtrer l'une ne
    // touche pas aux autres. L'ordre par défaut reste celui de la saisie.
    $list = new data_list($pageurl, [
        'ref' => get_string('verifref', 'mod_ose'),
        'initial' => get_string('verifinitial', 'mod_ose'),
        'declared' => get_string('verifdeclared', 'mod_ose'),
        'nature' => get_string('verifnature', 'mod_ose'),
        'initialeqtd' => get_string('verifeqtdinitial', 'mod_ose'),
        'declaredeqtd' => get_string('verifeqtddeclared', 'mod_ose'),
        'eqtd' => get_string('verifeqtdvalidated', 'mod_ose'),
        'status' => get_string('verifstatus', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], [
        'prefix' => 'r' . clean_param((string) $rubric, PARAM_ALPHANUM) . '_',
        'class' => 'ose-verif-agent',
        'caption' => verification_view::rubric_label($tools, (string) $rubric),
        'search' => get_string('verifsearch', 'mod_ose'),
        'selects' => ['status' => ['label' => get_string('verifstatus', 'mod_ose'),
            'options' => ['' => get_string('all')] + $statuses]],
    ]);
    $cache = verification_view::prefetch($lines);
    $number = static function ($value): float {
        // Une valeur absente se range avant toutes les autres, quel que soit son signe.
        return $value !== null ? (float) $value : -INF;
    };
    $plain = static function (string $html): string {
        return html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
    };
    foreach ($lines as $row) {
        [$initial, $declared] = verification_view::values($row, $cache);
        $item = (object) [
            'row' => $row,
            'initial' => $initial ? verification_view::summary($tools, $initial['rubric'], $initial['data']) : '–',
            'declared' => $declared ? verification_view::summary($tools, $declared['rubric'], $declared['data']) : '–',
            'comment' => verification_view::comment($tools, $declared),
        ];
        $list->add($item, [
            'ref' => (string) $row->ref,
            'initial' => $plain($item->initial),
            'declared' => $plain($item->declared),
            'nature' => (string) $row->nature,
            'initialeqtd' => $number($row->initialeqtd),
            'declaredeqtd' => $number($row->declaredeqtd),
            'eqtd' => $number($row->eqtd),
            'status' => (string) $row->status,
        ], implode(' ', [$row->ref, $plain($item->initial), $plain($item->declared), $item->comment]), [
            'status' => (string) $row->status,
        ]);
    }
    $listreturn = $list->returnurl();
    $list->cells(static function ($item) use (
        $context,
        $tools,
        $cache,
        $withfiles,
        $writable,
        $validated,
        $base,
        $listreturn
    ): array {
        $row = $item->row;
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
                + ['verifid' => $row->id, 'returnurl' => $listreturn]);
        }
        return [
            'ref' => s($row->ref),
            'initial' => $item->initial,
            'declared' => $item->declared
                . ($item->comment !== '' ? html_writer::div(
                    get_string('verifcomment', 'mod_ose') . ' : ' . s($item->comment),
                    'small text-muted'
                ) : '')
                . ($proof !== '' ? html_writer::div($proof, 'small') : ''),
            'nature' => verification_view::nature_badge($row),
            'initialeqtd' => verification_view::number($row->initialeqtd),
            'declaredeqtd' => verification_view::number($row->declaredeqtd),
            'eqtd' => verification_view::number($row->eqtd) . ($correction !== '' ? html_writer::div(s($correction), 'small') : ''),
            'status' => $status,
            'actions' => ose_render_actions($links),
        ];
    });
    echo $list->out($OUTPUT);
}

// Arbitrages de l'agent.
$register = arbitration_manager::register((int) $campaign->id, (int) $agent->id);
if ($register) {
    echo $OUTPUT->heading(get_string('arbitrations', 'mod_ose'), 3);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-arbitrations';
    $table->head = [get_string('arbitrationtype', 'mod_ose'), get_string('verifref', 'mod_ose'),
        get_string('verifeqtd', 'mod_ose'), get_string('verifcircuit', 'mod_ose'), get_string('verifreason', 'mod_ose'),
        get_string('date')];
    foreach ($register as $arbitration) {
        $table->data[] = [
            get_string('arbitrationtype_' . $arbitration->type, 'mod_ose') . ($arbitration->revoked ? ' '
                . verification_view::badge(get_string('verifrevoked', 'mod_ose'), 'badge-secondary') : ''),
            s($arbitration->ref),
            verification_view::number($arbitration->eqtd),
            verification_view::circuit_label($tools, (string) $arbitration->circuit),
            s($arbitration->reason),
            userdate($arbitration->timecreated),
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
