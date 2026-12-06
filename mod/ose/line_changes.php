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
 * Changements des sources sur les lignes déjà publiées : l'agent reprend les nouvelles valeurs
 * ou garde les siennes, ligne par ligne ou toutes à la fois après confirmation ; la gestion et
 * la vérification en suivent la trace, agent par agent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\declaration\declaration_view;
use mod_ose\local\prefill\source_changes;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$filter = optional_param('filter', source_changes::STATE_PENDING, PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$staff = has_any_capability(['mod/ose:prefill', 'mod/ose:verify', 'mod/ose:managecampaign'], $context);

// Vue d'ensemble pour la gestion : tous les agents, sans agent désigné ni déclaration propre.
$overview = !$agentid && $staff && !\mod_ose\local\agent_manager::get_for_user((int) $campaign->id, (int) $USER->id);
$access = $overview ? null : declaration_view::access($context, $campaign, (int) $USER->id, $agentid);
$agent = $access ? $access->agent : null;
if (!$overview && !$agent) {
    throw new moodle_exception('error:noagent', 'mod_ose');
}
$own = $access && $access->own;
$pageurl = new moodle_url('/mod/ose/line_changes.php', $params + ($agentid ? ['agentid' => $agentid] : []));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('linechanges', 'mod_ose'));
$returnurl = ose_get_returnurl(new moodle_url($own ? '/mod/ose/declaration.php' : '/mod/ose/line_changes.php', $params));
if (optional_param('returnurl', '', PARAM_LOCALURL) !== '') {
    // La page appelante suit chaque action, pour y revenir à la fin.
    $pageurl->param('returnurl', $returnurl->out_as_local_url(false));
}

// Décision en lot : « reprendre » ne vise que les valeurs changées (une ligne retirée de la source
// n'a rien à reprendre) ; « garder » vaut pour tous les changements en attente.
if ($own && in_array($action, ['applyall', 'keepall'], true)) {
    $pending = [];
    foreach (source_changes::for_agent((int) $campaign->id, (int) $agent->id, true) as $change) {
        $line = $DB->get_record('ose_line', ['id' => $change->lineid], 'id, rubric');
        if (!$line || in_array($line->rubric, $access->hidden, true)) {
            continue;
        }
        if ($action === 'keepall' || $change->kind === source_changes::KIND_CHANGED) {
            $pending[] = (int) $change->id;
        }
    }
    if (!$pending) {
        redirect($pageurl, get_string('linechanges_none', 'mod_ose'), null, \core\output\notification::NOTIFY_INFO);
    }
    if (!optional_param('confirm', 0, PARAM_BOOL) || !data_submitted()) {
        echo ose_page_header($cm, $context, get_string('linechanges', 'mod_ose'));
        echo $OUTPUT->confirm(
            get_string('linechange_' . $action . 'confirm', 'mod_ose', count($pending)),
            new single_button(
                new moodle_url($pageurl, ['action' => $action, 'confirm' => 1, 'sesskey' => sesskey()]),
                get_string('linechange_' . $action, 'mod_ose'),
                'post',
                single_button::BUTTON_PRIMARY
            ),
            new single_button($pageurl, get_string('cancel'), 'get')
        );
        echo $OUTPUT->footer();
        die();
    }
    require_sesskey();
    // Chaque changement est décidé pour lui-même, sous le verrou de l'agent : un changement déjà
    // tranché ailleurs (autre onglet) est compté à part, sans bloquer les autres.
    $done = 0;
    $failed = 0;
    foreach ($pending as $changeid) {
        try {
            source_changes::decide($campaign, $changeid, $action === 'applyall', (int) $USER->id);
            $done++;
        } catch (moodle_exception $error) {
            $failed++;
        }
    }
    $result = (object) ['done' => $done, 'failed' => $failed];
    redirect($pageurl, get_string('linechange_' . $action . 'done', 'mod_ose', $result), null, $failed
        ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS);
}

if ($own && in_array($action, ['apply', 'keep'], true) && data_submitted() && confirm_sesskey()) {
    try {
        source_changes::decide($campaign, required_param('changeid', PARAM_INT), $action === 'apply', (int) $USER->id);
        $done = get_string('linechange_' . ($action === 'apply' ? 'applied' : 'kept') . 'done', 'mod_ose');
        redirect($pageurl, $done, null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

echo ose_page_header($cm, $context, get_string('linechanges', 'mod_ose'));
echo html_writer::tag('p', get_string($own ? 'linechanges_help' : 'linechanges_staffhelp', 'mod_ose'));

if ($overview) {
    // Tableau de bord de la gestion : chaque changement, son état, qui a décidé.
    $filters = [source_changes::STATE_PENDING => get_string('linechange_state_pending', 'mod_ose'), 'all' => get_string('all')];
    $links = [];
    foreach ($filters as $key => $label) {
        $links[] = $key === $filter ? html_writer::tag('strong', $label)
            : html_writer::link(new moodle_url($pageurl, ['filter' => $key]), $label);
    }
    echo html_writer::div(implode(' · ', $links), 'mb-2');
    $conditions = ['campaignid' => $campaign->id] + ($filter === 'all' ? [] : ['state' => source_changes::STATE_PENDING]);
    $changes = $DB->get_records('ose_line_change', $conditions, 'id DESC', '*', 0, 500);
    if (!$changes) {
        echo $OUTPUT->notification(get_string('linechanges_none', 'mod_ose'), 'info', false);
    } else {
        $agentids = array_unique(array_map(static function (stdClass $change): int {
            return (int) $change->agentid;
        }, $changes));
        $agents = $DB->get_records_list('ose_agent', 'id', $agentids, '', 'id, lastname, firstname');
        $table = new html_table();
        $table->attributes['class'] = 'generaltable';
        $table->head = [get_string('date'), get_string('agent', 'mod_ose'), get_string('lineref', 'mod_ose'),
            get_string('linechange_kind', 'mod_ose'), get_string('status'), get_string('actions')];
        foreach ($changes as $change) {
            $person = $agents[$change->agentid] ?? null;
            $table->data[] = [
                userdate((int) $change->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                $person ? s($person->lastname . ' ' . $person->firstname) : '–',
                s($change->ref),
                get_string('linechange_kind_' . $change->kind, 'mod_ose'),
                line_change_state($change),
                html_writer::link(
                    new moodle_url('/mod/ose/line_changes.php', $params + ['agentid' => $change->agentid]),
                    get_string('linechanges_open', 'mod_ose')
                ),
            ];
        }
        echo html_writer::div(html_writer::table($table), 'table-responsive');
    }
    echo $OUTPUT->footer();
    exit;
}

$settings = $access->settings;
$changes = source_changes::for_agent((int) $campaign->id, (int) $agent->id);
if (!$own) {
    echo $OUTPUT->heading(s($agent->lastname . ' ' . $agent->firstname), 3);
}
if (!$changes) {
    echo $OUTPUT->notification(get_string('linechanges_none', 'mod_ose'), 'info', false);
}
$pendingcount = count(array_filter($changes, static function (stdClass $change): bool {
    return $change->state === source_changes::STATE_PENDING;
}));
if ($own && $pendingcount > 1) {
    // Plusieurs changements en attente : on les tranche tous d'un geste, après confirmation.
    echo html_writer::div(
        html_writer::link(new moodle_url($pageurl, ['action' => 'applyall']), get_string('linechange_applyall', 'mod_ose'), [
            'class' => 'btn btn-secondary mr-1 mb-1']) .
        html_writer::link(new moodle_url($pageurl, ['action' => 'keepall']), get_string('linechange_keepall', 'mod_ose'), [
            'class' => 'btn btn-secondary mr-1 mb-1']),
        'mb-3'
    );
}
$lines = $changes ? $DB->get_records_list('ose_line', 'id', array_unique(array_column($changes, 'lineid'))) : [];
// En attente d'abord, puis l'historique des décisions.
usort($changes, static function (stdClass $a, stdClass $b): int {
    return [(int) ($a->state !== source_changes::STATE_PENDING), -$a->id] <=> [(int) ($b->state !== source_changes::STATE_PENDING),
        -$b->id];
});
foreach ($changes as $change) {
    $line = $lines[$change->lineid] ?? null;
    $rubric = $line ? $settings->rubric((string) $line->rubric) : null;
    if (!$line || !$rubric || in_array($line->rubric, $access->hidden, true)) {
        continue;
    }
    $labels = [];
    foreach ($rubric['fields'] as $field) {
        $labels[$field['id']] = format_string($field['label']);
    }
    $data = (array) json_decode((string) $line->data, true);
    $title = format_string($rubric['label']) . ' · ' . s($line->ref);
    $summary = array_filter(array_map('strval', array_slice($data, 0, 3)));
    $html = $OUTPUT->heading($title, 4) . html_writer::tag('p', s(implode(' · ', $summary)), ['class' => 'text-muted mb-1']);
    $html .= html_writer::tag('p', line_change_state($change) . ' '
        . html_writer::span(userdate((int) $change->timecreated, get_string('strftimedatetimeshort', 'langconfig')), 'small'));
    if ($change->kind === source_changes::KIND_CHANGED) {
        $rows = source_changes::preview($change, $line);
        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [get_string('linechange_field', 'mod_ose'), get_string('linechange_yours', 'mod_ose'),
            get_string('linechange_source', 'mod_ose'), ''];
        foreach ($rows as $fieldid => $row) {
            $table->data[] = [$labels[$fieldid] ?? s($fieldid), s($row['line']), html_writer::tag('strong', s($row['source'])),
                $row['kept'] ? html_writer::span(get_string('linechange_keptyours', 'mod_ose'), 'small text-muted') : ''];
        }
        $html .= $rows ? html_writer::div(html_writer::table($table), 'table-responsive')
            : html_writer::tag('p', get_string('linechange_nodiff', 'mod_ose'));
    } else {
        $html .= html_writer::tag('p', get_string('linechange_removed_help', 'mod_ose'));
    }
    if ($own && $change->state === source_changes::STATE_PENDING) {
        $buttons = '';
        if ($change->kind === source_changes::KIND_CHANGED) {
            $apply = get_string('linechange_apply', 'mod_ose');
            $buttons .= line_change_button($pageurl, 'apply', (int) $change->id, $apply, 'btn-primary');
            $buttons .= line_change_button($pageurl, 'keep', (int) $change->id, get_string('linechange_keep', 'mod_ose'));
        } else {
            $buttons .= line_change_button($pageurl, 'keep', (int) $change->id, get_string('linechange_noted', 'mod_ose'));
        }
        $lineurl = new moodle_url('/mod/ose/declaration_line.php', $params + ['lineid' => $line->id,
            'returnurl' => $pageurl->out_as_local_url(false)]);
        $buttons .= html_writer::link($lineurl, get_string('linechange_openline', 'mod_ose'), ['class' => 'btn btn-sm btn-link']);
        $html .= html_writer::div($buttons);
    }
    echo $OUTPUT->box($html, 'generalbox ose-line-change');
}
$back = $returnurl;
echo html_writer::div(html_writer::link($back, get_string('back'), ['class' => 'btn btn-secondary']), 'mt-3');
echo $OUTPUT->footer();

/**
 * État d'un changement : badge, et qui a décidé.
 *
 * @param stdClass $change Changement.
 * @return string HTML
 */
function line_change_state(stdClass $change): string {
    global $DB;

    $classes = [source_changes::STATE_PENDING => 'badge-warning', source_changes::STATE_APPLIED => 'badge-success',
        source_changes::STATE_KEPT => 'badge-info', source_changes::STATE_CLOSED => 'badge-light'];
    $html = ose_render_status_badge(get_string('linechange_state_' . $change->state, 'mod_ose'), $classes[$change->state] ?? '');
    if ($change->decidedby) {
        $user = $DB->get_record('user', ['id' => $change->decidedby], implode(',', \core_user\fields::get_name_fields()) . ', id');
        $html .= ' ' . html_writer::span(get_string('linechange_decidedby', 'mod_ose', (object) [
            'name' => $user ? fullname($user) : '?',
            'date' => userdate((int) $change->timedecided, get_string('strftimedatetimeshort', 'langconfig')),
        ]), 'small text-muted');
    }
    return $html;
}

/**
 * Bouton d'une décision, envoyé en POST avec la clé de session.
 *
 * @param moodle_url $url Page.
 * @param string $action apply ou keep.
 * @param int $changeid Changement.
 * @param string $label Libellé.
 * @param string $class Classe du bouton.
 * @return string HTML
 */
function line_change_button(
    moodle_url $url,
    string $action,
    int $changeid,
    string $label,
    string $class = 'btn-secondary'
): string {
    $html = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline']);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'changeid', 'value' => $changeid]);
    $html .= html_writer::tag('button', $label, ['type' => 'submit', 'class' => 'btn btn-sm mr-1 mb-1 ' . $class]);
    return $html . html_writer::end_tag('form');
}
