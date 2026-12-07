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
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$kind = optional_param('kind', '', PARAM_ALPHANUM);
$state = optional_param('state', proposals::STATE_PENDING, PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$ids = optional_param_array('ids', [], PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$sort = optional_param('tsort', '', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:prefill', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$kind = in_array($kind, proposals::KINDS, true) ? $kind : '';
$states = [proposals::STATE_PENDING, proposals::STATE_ACCEPTED, proposals::STATE_DISMISSED];
$state = in_array($state, $states, true) ? $state : '';
$sort = array_key_exists($sort, proposals::SORTS) ? $sort : '';
$dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
// L'état reste dans l'adresse même vide : « tous les états » ne doit pas redevenir « en attente »
// au retour d'une décision.
$listparams = $params + array_filter(['kind' => $kind, 'search' => $search]) + ['state' => $state];
$sorturl = new moodle_url('/mod/ose/prefill_proposals.php', $listparams);
$pageurl = new moodle_url($sorturl, $sort !== '' ? ['tsort' => $sort, 'tdir' => $dir] : []);
// La liste telle qu'elle est affichée, page comprise : l'annulation d'une décision y ramène.
$currenturl = new moodle_url($pageurl, $page ? ['page' => $page] : []);
$PAGE->set_url($currenturl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('prefillproposals', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$decision = in_array($action, [proposals::ACTION_ACCEPT, proposals::ACTION_DISMISS], true) ? $action : '';
// Motif manquant ou valeur illisible : la page de confirmation est réaffichée avec l'erreur,
// plutôt qu'une redirection qui porterait la clé de session dans l'adresse.
$confirmerror = '';
if ($decision !== '' && optional_param('confirm', 0, PARAM_BOOL)) {
    require_sesskey();
    $reason = trim(optional_param('reason', '', PARAM_TEXT));
    $valuetext = trim(optional_param('value', '', PARAM_RAW_TRIMMED));
    $value = $valuetext !== '' ? unformat_float($valuetext) : null;
    if ($reason === '') {
        $confirmerror = get_string('error:reasonrequired', 'mod_ose');
    } else if ($value === false) {
        $confirmerror = get_string('error:prefillvalue', 'mod_ose');
    } else {
        $count = proposals::decide($campaign, $ids, $decision, $reason, $value);
        redirect(
            $pageurl,
            get_string('prefilldecided_' . $decision, 'mod_ose', $count),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

if ($decision !== '') {
    // Page de confirmation : nombre de propositions et de lignes, motif obligatoire.
    require_sesskey();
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
        redirect($currenturl, get_string('prefillnoselection', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $title = get_string('prefillconfirm_' . $decision, 'mod_ose');
    echo ose_page_header($cm, $context, $title);
    if ($confirmerror !== '') {
        echo $OUTPUT->notification($confirmerror, \core\output\notification::NOTIFY_ERROR);
    }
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
    $single = count($selected) === 1 ? reset($selected) : null;
    if ($decision === proposals::ACTION_ACCEPT && $single && in_array($single->kind, proposals::WITH_VALUE, true)) {
        $form .= html_writer::div(
            html_writer::label(get_string('prefillvalue_' . $single->kind, 'mod_ose'), 'ose-prefill-value')
            . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'value', 'id' => 'ose-prefill-value',
                'class' => 'form-control', 'inputmode' => 'decimal', 'size' => 8])
            . html_writer::div(get_string('prefillvalue_help', 'mod_ose'), 'form-text text-muted'),
            'form-group'
        );
    }
    $form .= html_writer::div(
        html_writer::label(get_string('reason', 'mod_ose'), 'ose-prefill-reason')
        . html_writer::tag('textarea', '', ['name' => 'reason', 'id' => 'ose-prefill-reason', 'class' => 'form-control',
            'rows' => 3, 'required' => 'required']),
        'form-group'
    );
    $form .= html_writer::tag('button', $title, ['type' => 'submit', 'class' => 'btn btn-primary mr-1']);
    $form .= html_writer::link($currenturl, get_string('cancel'), ['class' => 'btn btn-secondary']);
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

// Filtres : recherche, règle et état.
$kindoptions = ['' => get_string('all')];
foreach (proposals::KINDS as $option) {
    $kindoptions[$option] = get_string('prefillkind_' . $option, 'mod_ose');
}
$stateoptions = ['' => get_string('all')];
foreach ($states as $option) {
    $stateoptions[$option] = get_string('prefillproposalstate_' . $option, 'mod_ose');
}
$filters = new list_filters($pageurl, ['kind', 'state'], $search, get_string('listsearch', 'mod_ose'), [
    'kind' => ['label' => get_string('prefillkind', 'mod_ose'), 'options' => $kindoptions, 'selected' => $kind],
    'state' => ['label' => get_string('status'), 'options' => $stateoptions, 'selected' => $state],
]);
echo $OUTPUT->render($filters);

[$records, $total] = proposals::get_list(
    (int) $campaign->id,
    ['kind' => $kind, 'state' => $state, 'search' => $search],
    $page * OSE_LIST_PERPAGE,
    OSE_LIST_PERPAGE,
    $sort,
    $dir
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
        'aria-label' => get_string('selectall'), 'data-action' => 'toggle', 'data-toggle' => 'master',
        'data-togglegroup' => 'ose-prefill', 'data-toggle-selectall' => get_string('selectall'),
        'data-toggle-deselectall' => get_string('deselectall')]),
    ose_sort_header($sorturl, 'agent', get_string('agent', 'mod_ose'), $sort, $dir),
    ose_sort_header($sorturl, 'kind', get_string('prefillkind', 'mod_ose'), $sort, $dir),
    get_string('prefillproposal', 'mod_ose'),
    ose_sort_header($sorturl, 'lines', get_string('prefilllines', 'mod_ose'), $sort, $dir),
    ose_sort_header($sorturl, 'state', get_string('status'), $sort, $dir),
    get_string('prefilldecision', 'mod_ose'),
];
$selectable = 0;
foreach ($records as $record) {
    $name = trim($record->lastname . ' ' . $record->firstname);
    $box = '';
    if ($record->state === proposals::STATE_PENDING && !isset($published[$record->agentid])) {
        $box = html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'ids[]', 'value' => $record->id,
            'class' => 'ose-check', 'aria-label' => get_string('prefillselect', 'mod_ose', $name), 'data-action' => 'toggle',
            'data-toggle' => 'slave', 'data-togglegroup' => 'ose-prefill']);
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
$content = html_writer::input_hidden_params(new moodle_url($currenturl, ['sesskey' => sesskey()]));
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
// « Tout cocher » : module de Moodle, sans script propre à la page ; sans JavaScript, chaque
// case se coche à la main.
$PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
echo $OUTPUT->footer();
