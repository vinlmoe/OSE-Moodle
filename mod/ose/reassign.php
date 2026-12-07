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
 * Réattribuer des lignes attribuées à tort : chercher (texte, personne, source, dates), cocher
 * une ou plusieurs lignes, choisir les enseignants à qui elles reviennent, confirmer. Hors gestionnaire
 * des sources, c'est une proposition que les collègues concernés confirment. Les décisions
 * prises se relisent et s'annulent en bas de page.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\config\config_manager;
use mod_ose\local\source\analyser;
use mod_ose\local\source\line_reassigner;
use mod_ose\local\source\source_type;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$q = optional_param('q', '', PARAM_TEXT);
$agentfilter = optional_param('agentid', 0, PARAM_INT);
$sourcedefid = optional_param('sourcedefid', 0, PARAM_INT);
$from = optional_param('from', '', PARAM_RAW_TRIMMED);
$to = optional_param('to', '', PARAM_RAW_TRIMMED);
$page = optional_param('page', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
if (!line_reassigner::can_use($context, $campaign, (int) $USER->id)) {
    throw new required_capability_exception($context, 'mod/ose:deposit', 'nopermissions', '');
}

$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$filters = ['q' => $q, 'agentid' => $agentfilter, 'sourcedefid' => $sourcedefid, 'from' => $from, 'to' => $to];
$pageurl = new moodle_url('/mod/ose/reassign.php', $params + array_filter($filters));
$title = get_string('reassigntitle', 'mod_ose');
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$agents = $DB->get_records(
    'ose_agent',
    ['campaignid' => $campaign->id],
    'lastname, firstname',
    'id, lastname, firstname, included'
);
$agentname = static function (int $agentid) use ($agents): string {
    return isset($agents[$agentid]) ? trim($agents[$agentid]->lastname . ' ' . $agents[$agentid]->firstname) : '';
};
$returnurl = ose_get_returnurl($pageurl);
$searchfilters = ['q' => $q, 'agentid' => $agentfilter, 'sourcedefid' => $sourcedefid];
foreach (['from' => $from, 'to' => $to] as $key => $value) {
    $searchfilters[$key] = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match)
        ? make_timestamp((int) $match[1], (int) $match[2], (int) $match[3]) : 0;
}

// Annulation d'une décision : le bouton est un envoi POST.
if ($action === 'undo' && confirm_sesskey()) {
    line_reassigner::undo($context, $campaign, required_param('reassignid', PARAM_INT));
    redirect($returnurl, get_string('reassignundone', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Application après confirmation : proposition, appliquée tout de suite si personne d'autre n'a à confirmer.
if ($action === 'apply' && confirm_sesskey()) {
    $toagentids = array_map('intval', explode(',', required_param('toagentids', PARAM_SEQUENCE)));
    $proposal = line_reassigner::propose(
        $context,
        $campaign,
        array_map('intval', explode(',', required_param('lineids', PARAM_SEQUENCE))),
        $toagentids,
        (bool) optional_param('keepboth', 0, PARAM_BOOL),
        required_param('reason', PARAM_TEXT)
    );
    if (!$proposal) {
        redirect($returnurl, get_string('reassignnochange', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $a = (object) ['count' => $DB->count_records('ose_line_reassign', ['proposalid' => $proposal->id]),
        'agent' => implode(', ', array_map($agentname, $toagentids))];
    $done = ['accepted' => 'reassigndone', 'pending' => 'reassignproposed', 'arbitration' => 'reassignproposedarbitration'];
    redirect(
        $returnurl,
        get_string($done[$proposal->state] ?? 'reassigndone', 'mod_ose', $a),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Confirmation : ce qui va changer, avant de rien écrire.
if ($action === 'confirm' && confirm_sesskey()) {
    $lineids = optional_param_array('lineids', [], PARAM_INT);
    if (optional_param('scope', '', PARAM_ALPHA) === 'all') {
        // Toutes les lignes trouvées, sur toutes les pages, recalculées avec les mêmes filtres.
        $lineids = line_reassigner::search_ids($context, $campaign, (int) $USER->id, $searchfilters);
        if ($lineids === null) {
            redirect(
                $returnurl,
                get_string('error:reassigntoomany', 'mod_ose', line_reassigner::MAXLINES),
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
    }
    $toagentids = array_values(array_unique(array_filter(optional_param_array('toagentids', [], PARAM_INT))));
    $reason = trim(optional_param('reason', '', PARAM_TEXT));
    $keepboth = optional_param('keepboth', 0, PARAM_BOOL);
    $unknown = array_filter($toagentids, static fn($agentid) => empty($agents[$agentid]->included));
    $error = !$lineids ? 'error:reassignnone' : (!$toagentids || $unknown ? 'error:reassignnoagent'
        : ($reason === '' ? 'error:reasonrequired' : ''));
    if ($error) {
        redirect($returnurl, get_string($error, 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
    }
    echo ose_page_header($cm, $context, $title);
    $message = get_string($keepboth ? 'reassignconfirmboth' : 'reassignconfirm', 'mod_ose', (object) [
        'count' => count($lineids),
        'agent' => s(implode(', ', array_map($agentname, $toagentids))),
        'reason' => s($reason),
    ]);
    if (!has_capability('mod/ose:managesources', $context)) {
        // Les collègues concernés confirment avant que rien ne change.
        $message .= html_writer::tag('p', get_string('reassignconfirmproposal', 'mod_ose'), ['class' => 'mt-2 mb-0']);
    }
    $continue = new single_button(new moodle_url('/mod/ose/reassign.php', $params + [
        'action' => 'apply',
        'lineids' => implode(',', array_map('intval', $lineids)),
        'toagentids' => implode(',', $toagentids),
        'keepboth' => (int) $keepboth,
        'reason' => $reason,
        'returnurl' => $returnurl->out_as_local_url(false),
    ]), get_string('continue'), 'post', single_button::BUTTON_PRIMARY);
    echo $OUTPUT->confirm($message, $continue, $returnurl);
    echo $OUTPUT->footer();
    die();
}

// Recherche.
[$total, $lines] = line_reassigner::search($context, $campaign, (int) $USER->id, $searchfilters, $page);

$classes = [analyser::STATUS_OK => 'badge-success', analyser::STATUS_ANOMALY => 'badge-danger',
    analyser::STATUS_UNMATCHED => 'badge-warning', analyser::STATUS_EXTERNAL => 'badge-secondary',
    analyser::STATUS_IGNORED => 'badge-secondary'];
$types = [];
$dateformat = get_string('strftimedatefullshort', 'langconfig');
$rows = [];
foreach ($lines as $line) {
    $types[$line->sourcetype] ??= source_type::create(
        $line->sourcetype,
        config_manager::content($campaign->id),
        (int) $campaign->id
    );
    $type = $types[$line->sourcetype];
    // Le nom et la date ont leur colonne : le résumé ne les répète pas.
    $skip = ['date'];
    foreach ($type->fields() as $field => $spec) {
        if ($spec['type'] === source_type::NAMES) {
            $skip[] = $field;
        }
    }
    $summary = $type->describe((array) json_decode((string) $line->data, true), $skip);
    $rows[] = [
        'id' => (int) $line->id,
        'selectlabel' => get_string('reassignselectline', 'mod_ose', $summary),
        'date' => $line->nodate || !$line->linedate ? '–' : userdate($line->linedate, $dateformat),
        'person' => $line->agentid ? $agentname((int) $line->agentid) : $line->rawname,
        'unmatched' => !$line->agentid && $line->rawname !== '',
        'source' => format_string($line->sourcetitle),
        'summary' => $summary,
        'statuslabel' => get_string('linestatus_' . $line->status, 'mod_ose'),
        'statusclass' => $classes[$line->status] ?? 'badge-secondary',
        'reassigned' => !empty($line->reassignid),
    ];
}

$hidden = [];
foreach ($params as $name => $value) {
    $hidden[] = ['name' => $name, 'value' => $value];
}
$filterhidden = [];
foreach (array_filter($filters) as $name => $value) {
    $filterhidden[] = ['name' => $name, 'value' => $value];
}
$agentoptions = [['value' => 0, 'label' => get_string('reassigneveryone', 'mod_ose'), 'selected' => $agentfilter === 0],
    ['value' => -1, 'label' => get_string('reassignnoagent', 'mod_ose'), 'selected' => $agentfilter === -1]];
$targets = [];
foreach ($agents as $agent) {
    $agentoptions[] = ['value' => $agent->id, 'label' => $agentname((int) $agent->id),
        'selected' => $agentfilter === (int) $agent->id];
    if ($agent->included) {
        $targets[] = ['value' => $agent->id, 'label' => $agentname((int) $agent->id)];
    }
}
$sourceoptions = [['value' => 0, 'label' => get_string('reassignallsources', 'mod_ose'), 'selected' => !$sourcedefid]];
foreach ($DB->get_records('ose_source_def', ['campaignid' => $campaign->id], 'sortorder, title', 'id, title') as $sourcedef) {
    $sourceoptions[] = ['value' => $sourcedef->id, 'label' => format_string($sourcedef->title),
        'selected' => $sourcedefid === (int) $sourcedef->id];
}

$PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
// Choix des enseignants : champ de recherche dans la liste, plusieurs noms possibles.
$PAGE->requires->js_call_amd('core/form-autocomplete', 'enhance', ['#ose-reassign-targets', false, false,
    get_string('reassignpersonsearch', 'mod_ose'), false, true, get_string('noselection', 'form')]);
$PAGE->requires->js_call_amd('mod_ose/reassign', 'init');
echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('reassign_help', 'mod_ose'));
$waiting = line_reassigner::waiting_count($campaign, (int) $USER->id);
$toarbitrate = has_capability('mod/ose:managesources', $context) ? line_reassigner::arbitration_count($campaign) : 0;
if ($waiting || $toarbitrate) {
    $text = [];
    if ($waiting) {
        $text[] = get_string('reassignwaiting', 'mod_ose', $waiting);
    }
    if ($toarbitrate) {
        $text[] = get_string('reassigntoarbitrate', 'mod_ose', $toarbitrate);
    }
    echo $OUTPUT->notification(implode(' ', $text) . ' ' . html_writer::link(
        '#ose-proposals',
        get_string('reassignseeproposals', 'mod_ose')
    ), 'warning', false);
}
if (!has_capability('mod/ose:managesources', $context)) {
    echo html_writer::tag('p', get_string('reassignproposal_help', 'mod_ose'), ['class' => 'text-muted']);
}
echo $OUTPUT->render(new \mod_ose\output\reassign_search([
    'formurl' => (new moodle_url('/mod/ose/reassign.php'))->out(false),
    'hidden' => $hidden,
    'q' => $q,
    'from' => $from,
    'to' => $to,
    'agents' => $agentoptions,
    'sources' => $sourceoptions,
    'reseturl' => (new moodle_url('/mod/ose/reassign.php', $params))->out(false),
    'hasresults' => (bool) $rows,
    'total' => $total,
    'multipage' => $total > count($rows),
    'filterhidden' => $filterhidden,
    'lines' => $rows,
    'targets' => $targets,
    'sesskey' => sesskey(),
    'returnurl' => (new moodle_url($pageurl, ['page' => $page]))->out_as_local_url(false),
]));
if (!$rows) {
    echo $OUTPUT->notification(get_string('reassignnothing', 'mod_ose'), 'info');
}
echo $OUTPUT->paging_bar($total, $page, line_reassigner::PERPAGE, $pageurl);

// Les deux listes du bas gardent la recherche du haut : elles partent de la page telle qu'affichée.
$listurl = new moodle_url($pageurl, $page ? ['page' => $page] : []);

// Propositions : celles qui attendent une réponse d'abord.
$proposals = line_reassigner::proposals($context, $campaign, (int) $USER->id);
if ($proposals) {
    echo $OUTPUT->heading(get_string('reassignproposals', 'mod_ose'), 3, null, 'ose-proposals');
    $users = \mod_ose\local\responsibility::user_menu($context);
    $states = ['' => get_string('all')];
    foreach ($proposals as $proposal) {
        $states[$proposal->state] = get_string('reassignstate_' . $proposal->state, 'mod_ose');
    }
    $list = new data_list($listurl, [
        'date' => get_string('date'),
        'proposer' => get_string('reassignproposer', 'mod_ose'),
        'targets' => get_string('reassigntargets', 'mod_ose'),
        'lines' => get_string('reassignlines', 'mod_ose'),
        'reason' => get_string('reassignreason', 'mod_ose'),
        'state' => get_string('state', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], [
        // Préfixe propre : la recherche du haut a ses propres paramètres (q, page…).
        'prefix' => 'p',
        'caption' => get_string('reassignproposals', 'mod_ose'),
        'selects' => ['state' => ['label' => get_string('state', 'mod_ose'), 'options' => $states]],
    ]);
    foreach ($proposals as $proposal) {
        $proposal->proposername = $users[$proposal->proposerid] ?? fullname(core_user::get_user($proposal->proposerid));
        $proposal->targetnames = implode(', ', array_map($agentname, line_reassigner::targets($proposal)));
        $list->add($proposal, [
            'date' => (int) $proposal->timecreated,
            'proposer' => $proposal->proposername,
            'targets' => $proposal->targetnames,
            'lines' => (int) $proposal->linecount,
            'reason' => (string) $proposal->reason,
            'state' => $states[$proposal->state],
        ], implode(' ', [$proposal->proposername, $proposal->targetnames, $proposal->reason]), [
            'state' => $proposal->state,
        ]);
    }
    $manages = has_capability('mod/ose:managesources', $context);
    $listreturn = $list->returnurl();
    $list->cells(static function (stdClass $proposal) use ($params, $manages, $listreturn): array {
        $link = new moodle_url('/mod/ose/reassign_proposal.php', $params + ['proposalid' => $proposal->id,
            'returnurl' => $listreturn]);
        $todo = ($proposal->myanswer === '' && $proposal->state === line_reassigner::STATE_PENDING)
            || ($proposal->state === line_reassigner::STATE_ARBITRATION && $manages);
        return [
            'date' => userdate($proposal->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'proposer' => s($proposal->proposername),
            'targets' => s($proposal->targetnames)
                . ($proposal->keepboth ? ' ' . ose_render_status_badge(get_string('reassignshared', 'mod_ose'), 'badge-info') : ''),
            'lines' => (string) (int) $proposal->linecount,
            'reason' => s($proposal->reason),
            'state' => ose_render_status_badge(
                get_string('reassignstate_' . $proposal->state, 'mod_ose'),
                ose_reassign_state_class($proposal->state)
            ),
            'actions' => html_writer::link(
                $link,
                $todo ? get_string('reassignanswer', 'mod_ose') : get_string('view'),
                ['class' => 'btn btn-sm ' . ($todo ? 'btn-primary' : 'btn-secondary')]
            ),
        ];
    });
    echo $list->out($OUTPUT);
}

// Décisions appliquées, ligne par ligne.
$decisions = line_reassigner::decisions($context, $campaign, (int) $USER->id);
if ($decisions) {
    echo $OUTPUT->heading(get_string('reassigndecisions', 'mod_ose'), 3);
    $users ??= \mod_ose\local\responsibility::user_menu($context);
    $sources = [];
    foreach ($decisions as $decision) {
        // Texte brut : les libellés des listes déroulantes sont échappés par le gabarit.
        $sources[$decision->sourcetitle] = format_string($decision->sourcetitle, true, ['escape' => false]);
    }
    $list = new data_list($listurl, [
        'date' => get_string('date'),
        'source' => get_string('source', 'mod_ose'),
        'line' => get_string('reassignline', 'mod_ose'),
        'fromto' => get_string('reassignfromto', 'mod_ose'),
        'reason' => get_string('reassignreason', 'mod_ose'),
        'by' => get_string('reassignby', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], [
        'prefix' => 'd',
        'caption' => get_string('reassigndecisions', 'mod_ose'),
        'selects' => ['source' => ['label' => get_string('source', 'mod_ose'),
            'options' => ['' => get_string('reassignallsources', 'mod_ose')] + $sources]],
    ]);
    foreach ($decisions as $decision) {
        $fromname = $decision->fromagentid ? trim($decision->fromlastname . ' ' . $decision->fromfirstname) : $decision->rawname;
        $toname = implode(', ', array_map($agentname, line_reassigner::targets($decision)));
        $decision->fromto = get_string(
            $decision->keepboth ? 'reassignfromtoboth' : 'reassignfromtovalue',
            'mod_ose',
            (object) ['from' => $fromname ?: '–', 'to' => $toname]
        );
        $decision->byname = $decision->usermodified
            ? ($users[$decision->usermodified] ?? fullname(core_user::get_user($decision->usermodified))) : '';
        $list->add($decision, [
            'date' => (int) $decision->timecreated,
            'source' => $sources[$decision->sourcetitle],
            'line' => (string) $decision->summary,
            'fromto' => $decision->fromto,
            'reason' => (string) $decision->reason,
            'by' => $decision->byname,
        ], implode(' ', [$decision->summary, $decision->fromto, $decision->reason, $decision->byname]), [
            'source' => $decision->sourcetitle,
        ]);
    }
    $listreturn = $list->returnurl();
    $list->cells(static function (stdClass $decision) use ($params, $sources, $listreturn, $OUTPUT): array {
        $undo = new single_button(new moodle_url('/mod/ose/reassign.php', $params + [
            'action' => 'undo',
            'reassignid' => $decision->id,
            'returnurl' => $listreturn,
        ]), get_string('reassignundo', 'mod_ose'), 'post');
        $undo->class = 'd-inline-block';
        return [
            'date' => userdate($decision->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'source' => s($sources[$decision->sourcetitle]),
            'line' => s($decision->summary),
            'fromto' => s($decision->fromto),
            'reason' => s($decision->reason),
            'by' => $decision->byname !== '' ? s($decision->byname) : '–',
            'actions' => $OUTPUT->render($undo),
        ];
    });
    echo $list->out($OUTPUT);
}

echo $OUTPUT->footer();
