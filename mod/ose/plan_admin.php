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
 * Prévisionnel amont de la campagne : états, préremplissage par l'administration, suivi des
 * prévisionnels des agents et accès à leur validation par la direction.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\plan\plan_manager;
use mod_ose\local\plan\plan_options;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$filter = optional_param('filter', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$manages = has_capability('mod/ose:managecampaign', $context);
if (!$manages) {
    require_capability('mod/ose:validateplan', $context);
}

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/plan_admin.php', $params);
$title = get_string('planadmin', 'mod_ose', format_string($campaign->label));
$PAGE->set_url(new moodle_url($pageurl, array_filter(['filter' => $filter])));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('navplanadmin', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

// Le préremplissage écrit en lot dans le prévisionnel de tous les agents : il passe par une page
// qui dit ce qui va être fait et pour combien d'agents.
if ($action === 'prefill' && $manages && !optional_param('confirm', 0, PARAM_BOOL)) {
    require_sesskey();
    $PAGE->set_url(new moodle_url($pageurl, ['action' => 'prefill']));
    echo ose_page_header($cm, $context, get_string('planprefill', 'mod_ose'));
    $count = $DB->count_records('ose_agent', ['campaignid' => $campaign->id, 'included' => 1]);
    echo $OUTPUT->confirm(
        get_string('planprefillconfirm', 'mod_ose', $count),
        new single_button(
            new moodle_url($pageurl, ['action' => 'prefill', 'confirm' => 1, 'sesskey' => sesskey()]),
            get_string('planprefill', 'mod_ose'),
            'post',
            single_button::BUTTON_PRIMARY
        ),
        new single_button($pageurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    exit;
}

// Une transition du prévisionnel passe par le formulaire de transition des campagnes : il porte
// l'état vu à l'affichage et exige le motif d'un retour en arrière, côté serveur.
if ($action === 'transition' && $manages && $campaign->state !== campaign_manager::STATE_CLOTUREE) {
    $to = required_param('to', PARAM_ALPHA);
    $allowed = campaign_manager::allowed_plan_transitions($campaign->planstate);
    if (!array_key_exists($to, $allowed)) {
        redirect($pageurl, get_string('error:planstate', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
    }
    $formurl = new moodle_url($pageurl, ['action' => 'transition', 'to' => $to]);
    $form = new \mod_ose\form\transition_form($formurl, ['backward' => $allowed[$to]]);
    $form->set_data($params + ['machine' => 'plan', 'from' => $campaign->planstate, 'to' => $to]);
    if ($form->is_cancelled()) {
        redirect($pageurl);
    }
    if ($data = $form->get_data()) {
        try {
            campaign_manager::plan_transition((int) $campaign->id, (string) $data->from, $to, (string) $data->reason);
        } catch (moodle_exception $error) {
            redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect($pageurl, get_string('planstatechanged', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $PAGE->set_url($formurl);
    echo ose_page_header($cm, $context, get_string('planmoveto', 'mod_ose', get_string('planstate_' . $to, 'mod_ose')));
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'prefill' && $manages && confirm_sesskey()) {
    try {
        $added = plan_manager::prefill($campaign);
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($pageurl, get_string('planprefilled', 'mod_ose', $added), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('planadmin_help', 'mod_ose'));
echo html_writer::tag('p', get_string('planstatecurrent', 'mod_ose', get_string('planstate_' . $campaign->planstate, 'mod_ose')));

// Paramètres en vigueur, en clair : ce qu'on demande aux enseignants et ce que valide la direction.
$options = plan_options::get($campaign);
$summary = [get_string('planopt_validation_' . $options['validation'], 'mod_ose')];
$summary[] = $options['deadline'] ? get_string('plandeadline', 'mod_ose', ose_format_date($options['deadline']))
    . ($options['lockafterdeadline'] ? ' ' . get_string('planopt_locked', 'mod_ose') : '')
    : get_string('planopt_nodeadline', 'mod_ose');
$rights = [];
foreach (['canadd', 'canedit', 'candelete'] as $right) {
    if ($options[$right]) {
        $rights[] = get_string('planopt_short_' . $right, 'mod_ose');
    }
}
$summary[] = get_string('planopt_rightsare', 'mod_ose', $rights ? implode(', ', $rights) : get_string('none'));
if ($options['rubrics']) {
    $labels = [];
    $campaignsettings = new \mod_ose\local\prefill\settings((int) $campaign->id);
    foreach ($options['rubrics'] as $rubricid) {
        $rubric = $campaignsettings->rubric($rubricid);
        $labels[] = $rubric ? format_string($rubric['label']) : s($rubricid);
    }
    $summary[] = get_string('planopt_rubricsare', 'mod_ose', implode(', ', $labels));
}
$summary[] = get_string($options['useinprefill'] ? 'planopt_usedinprefill' : 'planopt_notusedinprefill', 'mod_ose');
$settingslink = $manages ? ose_render_actions([get_string('planoptionsedit', 'mod_ose') => new moodle_url(
    '/mod/ose/plan_settings.php',
    $params
)], 'btn btn-sm btn-secondary') : '';
echo $OUTPUT->box(
    $OUTPUT->heading(get_string('planoptions', 'mod_ose'), 4) . html_writer::alist($summary) . $settingslink,
    'generalbox ose-plan-options'
);

if ($manages && $campaign->state !== campaign_manager::STATE_CLOTUREE) {
    $html = '';
    foreach (campaign_manager::allowed_plan_transitions($campaign->planstate) as $to => $backward) {
        $html .= html_writer::link(
            new moodle_url($pageurl, ['action' => 'transition', 'to' => $to]),
            get_string('planmoveto', 'mod_ose', get_string('planstate_' . $to, 'mod_ose')),
            ['class' => 'btn btn-sm mr-2 mb-1 ' . ($backward ? 'btn-outline-secondary' : 'btn-primary')]
        );
    }
    if (in_array($campaign->planstate, [campaign_manager::PLAN_FERME, campaign_manager::PLAN_SAISIE], true)) {
        $html .= html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false), 'class' => 'd-inline']);
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'prefill']);
        $html .= html_writer::tag('button', get_string('planprefill', 'mod_ose'), ['type' => 'submit',
            'class' => 'btn btn-sm btn-secondary mb-1']);
        $html .= html_writer::end_tag('form');
    }
    echo html_writer::div($html, 'mb-3');
}
if (plan_manager::in_force($campaign) && has_capability('mod/ose:prefill', $context)) {
    echo html_writer::div(ose_render_actions([get_string('plancompare', 'mod_ose') => new moodle_url(
        '/mod/ose/plan_compare.php',
        $params
    )], 'btn btn-secondary'), 'mb-3');
}

$agents = $DB->get_records(
    'ose_agent',
    ['campaignid' => $campaign->id, 'included' => 1],
    'lastname, firstname',
    'id, lastname, firstname'
);
$plans = $DB->get_records('ose_plan', ['campaignid' => $campaign->id], '', 'agentid, id, state, timesubmitted');
$counts = [];
$rs = $DB->get_recordset_sql("SELECT agentid, state, COUNT(1) AS n FROM {ose_plan_line} WHERE campaignid = :campaignid
                               GROUP BY agentid, state", ['campaignid' => $campaign->id]);
foreach ($rs as $row) {
    $counts[$row->agentid][$row->state] = (int) $row->n;
}
$rs->close();

$filters = ['' => get_string('all'), 'pending' => get_string('planfilterpending', 'mod_ose'),
    'submitted' => get_string('planagent_submitted', 'mod_ose'), 'draft' => get_string('planagent_draft', 'mod_ose')];
$links = [];
foreach ($filters as $key => $label) {
    $links[] = $key === $filter ? html_writer::tag('strong', $label)
        : html_writer::link(new moodle_url($pageurl, array_filter(['filter' => $key])), $label);
}
echo html_writer::div(implode(' · ', $links), 'mb-2');

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('agent', 'mod_ose'), get_string('status'), get_string('planlines', 'mod_ose'),
    get_string('planline_pending', 'mod_ose'), get_string('actions')];
foreach ($agents as $agent) {
    $plan = $plans[$agent->id] ?? null;
    // Sans prévisionnel : l'enseignant n'a encore rien ouvert, il est compté avec ceux en saisie.
    $state = $plan->state ?? 'none';
    $pending = $counts[$agent->id][plan_manager::LINE_PENDING] ?? 0;
    $filterstate = $state === 'none' ? plan_manager::PLAN_DRAFT : $state;
    if (($filter === 'pending' && !$pending) || (in_array($filter, ['submitted', 'draft'], true) && $filterstate !== $filter)) {
        continue;
    }
    $table->data[] = [
        s($agent->lastname . ' ' . $agent->firstname),
        ose_render_status_badge(get_string('planagent_' . $state, 'mod_ose'), $state === plan_manager::PLAN_VALIDATED
            ? 'badge-success' : ($state === plan_manager::PLAN_SUBMITTED ? 'badge-info' : 'badge-light')),
        array_sum($counts[$agent->id] ?? []),
        $pending ?: '–',
        ose_render_actions([get_string('planopen', 'mod_ose') => new moodle_url('/mod/ose/plan.php', $params + [
            'agentid' => $agent->id])]),
    ];
}
if ($table->data) {
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('plannoagent', 'mod_ose'), 'info');
}
echo $OUTPUT->footer();
