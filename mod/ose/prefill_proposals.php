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
 * Propositions d'arbitrage du préremplissage (P1 à P5) : liste avec cases à cocher, actions en
 * lot (accepter, écarter) et page de confirmation qui rappelle le nombre de lignes et demande le motif.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\prefill\proposals;
use mod_ose\local\prefill\publisher;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$kind = optional_param('kind', '', PARAM_ALPHANUM);
$state = optional_param('state', proposals::STATE_PENDING, PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$ids = optional_param_array('ids', [], PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:prefill', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$kind = in_array($kind, proposals::KINDS, true) ? $kind : '';
$states = [proposals::STATE_PENDING, proposals::STATE_ACCEPTED, proposals::STATE_DISMISSED];
$state = in_array($state, $states, true) ? $state : '';
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$listparams = $params + array_filter(['kind' => $kind, 'state' => $state]);
$pageurl = new moodle_url('/mod/ose/prefill_proposals.php', $listparams);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('prefillproposals', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$decision = in_array($action, [proposals::ACTION_ACCEPT, proposals::ACTION_DISMISS], true) ? $action : '';
if ($decision !== '' && optional_param('confirm', 0, PARAM_BOOL)) {
    require_sesskey();
    $reason = trim(optional_param('reason', '', PARAM_TEXT));
    // Une valeur par proposition P1 / P2 : le repère n'est jamais retenu d'office.
    $values = [];
    $invalid = false;
    foreach (optional_param_array('values', [], PARAM_RAW_TRIMMED) as $proposalid => $valuetext) {
        $valuetext = trim((string) $valuetext);
        if ($valuetext === '') {
            continue;
        }
        $parsed = unformat_float($valuetext, true);
        if ($parsed === false || $parsed === null) {
            $invalid = true;
            continue;
        }
        $values[(int) $proposalid] = (float) $parsed;
    }
    if ($reason === '') {
        redirect(
            new moodle_url($pageurl, ['action' => $decision, 'ids' => $ids]),
            get_string('error:reasonrequired', 'mod_ose'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    if ($invalid) {
        redirect(
            new moodle_url($pageurl, ['action' => $decision, 'ids' => $ids]),
            get_string('error:prefillvalue', 'mod_ose'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    try {
        $count = proposals::decide($campaign, $ids, $decision, $reason, $values);
    } catch (moodle_exception $e) {
        redirect(
            new moodle_url($pageurl, ['action' => $decision, 'ids' => $ids]),
            $e->getMessage(),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    redirect(
        $pageurl,
        get_string('prefilldecided_' . $decision, 'mod_ose', $count),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($decision !== '') {
    // Page de confirmation : nombre de propositions et de lignes, motif obligatoire. Elle ne fait que
    // lire ; l'écriture, plus haut, exige le sesskey envoyé en POST par son formulaire.
    $selected = [];
    if ($ids) {
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $selected = $DB->get_records_select(
            'ose_prefill_proposal',
            "id $insql AND campaignid = :campaignid AND state = :pending",
            $inparams + ['campaignid' => $campaign->id, 'pending' => proposals::STATE_PENDING]
        );
    }
    if (!$selected) {
        redirect($pageurl, get_string('prefillnoselection', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $title = get_string('prefillconfirm_' . $decision, 'mod_ose');
    echo ose_page_header($cm, $context, $title);
    $lines = array_sum(array_column($selected, 'linecount'));
    $agents = count(array_unique(array_column($selected, 'agentid')));
    echo html_writer::tag('p', get_string('prefillconfirmcount', 'mod_ose', (object) ['proposals' => count($selected),
        'lines' => $lines, 'agents' => $agents]));
    $items = [];
    foreach ($selected as $proposal) {
        $agent = $DB->get_record('ose_agent', ['id' => $proposal->agentid], 'id, lastname, firstname');
        $items[] = s(trim($agent->lastname . ' ' . $agent->firstname)) . ' — ' . s(proposals::describe($proposal));
    }
    echo html_writer::alist($items);

    $form = html_writer::input_hidden_params(new moodle_url($pageurl, ['action' => $decision, 'confirm' => 1,
        'sesskey' => sesskey()]));
    foreach (array_keys($selected) as $proposalid) {
        $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'ids[]', 'value' => $proposalid]);
    }
    if ($decision === proposals::ACTION_ACCEPT) {
        // Le validateur saisit la valeur de chaque proposition P1 / P2 ; le repère reste affiché à côté.
        foreach ($selected as $proposal) {
            if (!in_array($proposal->kind, proposals::WITH_VALUE, true)) {
                continue;
            }
            $agent = $DB->get_record('ose_agent', ['id' => $proposal->agentid], 'id, lastname, firstname');
            $name = trim($agent->lastname . ' ' . $agent->firstname);
            $fieldid = 'ose-prefill-value-' . $proposal->id;
            $form .= html_writer::div(
                html_writer::label(get_string('prefillvaluefor_' . $proposal->kind, 'mod_ose', $name), $fieldid)
                . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'values[' . $proposal->id . ']', 'id' => $fieldid,
                    'class' => 'form-control', 'inputmode' => 'decimal', 'size' => 8, 'required' => 'required'])
                . html_writer::div(s(proposals::describe($proposal)), 'form-text text-muted'),
                'form-group'
            );
        }
    }
    $form .= html_writer::div(
        html_writer::label(get_string('reason', 'mod_ose'), 'ose-prefill-reason')
        . html_writer::tag('textarea', '', ['name' => 'reason', 'id' => 'ose-prefill-reason', 'class' => 'form-control',
            'rows' => 3, 'required' => 'required']),
        'form-group'
    );
    $form .= html_writer::tag('button', $title, ['type' => 'submit', 'class' => 'btn btn-primary mr-1']);
    $form .= html_writer::link($pageurl, get_string('cancel'), ['class' => 'btn btn-secondary']);
    echo html_writer::tag('form', $form, ['method' => 'post', 'action' => (new moodle_url('/mod/ose/prefill_proposals.php'))
        ->out(false)]);
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, get_string('prefillproposalsof', 'mod_ose', format_string($campaign->label)));
echo html_writer::div(ose_render_actions([get_string('prefillback', 'mod_ose') => new moodle_url(
    '/mod/ose/prefill.php',
    $params
)], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
echo html_writer::tag('p', get_string('prefillproposals_help', 'mod_ose'));

// Filtres : règle et état.
$kindoptions = ['' => get_string('all')];
foreach (proposals::KINDS as $option) {
    $kindoptions[$option] = get_string('prefillkind_' . $option, 'mod_ose');
}
$stateoptions = ['' => get_string('all')];
foreach ($states as $option) {
    $stateoptions[$option] = get_string('prefillproposalstate_' . $option, 'mod_ose');
}
$filters = html_writer::input_hidden_params(new moodle_url('/mod/ose/prefill_proposals.php', $params));
$filters .= html_writer::label(get_string('prefillkind', 'mod_ose'), 'ose-filter-kind', true, ['class' => 'mr-1'])
    . html_writer::select($kindoptions, 'kind', $kind, false, ['id' => 'ose-filter-kind', 'class' => 'custom-select mr-2']);
$filters .= html_writer::label(get_string('status'), 'ose-filter-state', true, ['class' => 'mr-1'])
    . html_writer::select($stateoptions, 'state', $state, false, ['id' => 'ose-filter-state', 'class' => 'custom-select mr-2']);
$filters .= html_writer::tag('button', get_string('filter'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::tag('form', $filters, ['method' => 'get', 'class' => 'form-inline mb-3',
    'action' => (new moodle_url('/mod/ose/prefill_proposals.php'))->out(false)]);

[$records, $total] = proposals::get_list(
    (int) $campaign->id,
    ['kind' => $kind, 'state' => $state],
    $page * OSE_LIST_PERPAGE,
    OSE_LIST_PERPAGE
);
if (!$records) {
    echo $OUTPUT->notification(get_string('prefillnoproposal', 'mod_ose'), 'info');
    echo $OUTPUT->footer();
    die();
}
$published = publisher::published_agents((int) $campaign->id);
$badges = [proposals::STATE_PENDING => 'badge-info', proposals::STATE_ACCEPTED => 'badge-success',
    proposals::STATE_DISMISSED => 'badge-secondary'];
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-prefill-proposals';
$table->head = [
    html_writer::empty_tag('input', ['type' => 'checkbox', 'id' => 'ose-check-all', 'title' => get_string('selectall'),
        'aria-label' => get_string('selectall')]),
    get_string('agent', 'mod_ose'), get_string('prefillkind', 'mod_ose'), get_string('prefillproposal', 'mod_ose'),
    get_string('prefilllines', 'mod_ose'), get_string('status'), get_string('prefilldecision', 'mod_ose'),
];
$selectable = 0;
foreach ($records as $record) {
    $name = trim($record->lastname . ' ' . $record->firstname);
    $box = '';
    if ($record->state === proposals::STATE_PENDING && !isset($published[$record->agentid])) {
        $box = html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'ids[]', 'value' => $record->id,
            'class' => 'ose-check', 'aria-label' => get_string('prefillselect', 'mod_ose', $name)]);
        $selectable++;
    }
    $decided = '';
    if ($record->state !== proposals::STATE_PENDING) {
        $decided = s((string) $record->reason);
        if ($record->value !== null) {
            $decided .= ' (' . format_float((float) $record->value, 2, true, true) . ')';
        }
    } else if (isset($published[$record->agentid])) {
        $decided = get_string('prefillalreadypublished', 'mod_ose');
    }
    $table->data[] = [
        $box,
        html_writer::link(new moodle_url('/mod/ose/prefill_agent.php', $params + ['agentid' => $record->agentid]), s($name)),
        get_string('prefillkind_' . $record->kind, 'mod_ose'),
        s(proposals::describe($record)),
        (int) $record->linecount ?: '',
        ose_render_status_badge(get_string('prefillproposalstate_' . $record->state, 'mod_ose'), $badges[$record->state]),
        $decided,
    ];
}
$content = html_writer::input_hidden_params(new moodle_url($pageurl, ['sesskey' => sesskey()]));
$content .= html_writer::table($table);
if ($selectable) {
    $content .= html_writer::tag('button', get_string('prefillaccept', 'mod_ose'), ['type' => 'submit', 'name' => 'action',
        'value' => proposals::ACTION_ACCEPT, 'class' => 'btn btn-primary mr-1']);
    $content .= html_writer::tag('button', get_string('prefilldismiss', 'mod_ose'), ['type' => 'submit', 'name' => 'action',
        'value' => proposals::ACTION_DISMISS, 'class' => 'btn btn-secondary mr-1']);
}
echo html_writer::tag('form', $content, ['method' => 'post', 'id' => 'ose-proposals-form',
    'action' => (new moodle_url('/mod/ose/prefill_proposals.php'))->out(false)]);
echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
$PAGE->requires->js_amd_inline("require([], function() {
    var all = document.getElementById('ose-check-all');
    if (all) {
        all.addEventListener('change', function() {
            document.querySelectorAll('#ose-proposals-form .ose-check').forEach(function(box) {
                box.checked = all.checked;
            });
        });
    }
});");
echo $OUTPUT->footer();
