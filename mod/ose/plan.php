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
 * Prévisionnel amont d'un agent : l'enseignant le complète et le soumet ; la direction valide ou
 * refuse, ligne à ligne, ce que l'enseignant a ajouté, modifié ou supprimé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\plan\plan_manager;
use mod_ose\local\plan\plan_options;
use mod_ose\local\prefill\settings;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
if ($agentid) {
    $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
} else {
    $agent = \mod_ose\local\agent_manager::get_for_user((int) $campaign->id, (int) $USER->id);
    // La direction sans prévisionnel propre arrive sur la liste des agents.
    $overseer = has_capability('mod/ose:validateplan', $context) || has_capability('mod/ose:managecampaign', $context);
    if ($overseer && (!$agent || !has_capability('mod/ose:declare', $context))) {
        redirect(new moodle_url('/mod/ose/plan_admin.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
    }
    require_capability('mod/ose:declare', $context);
    if (!$agent) {
        throw new moodle_exception('error:noagent', 'mod_ose');
    }
}
$own = (int) $agent->userid === (int) $USER->id && has_capability('mod/ose:declare', $context);
$director = has_capability('mod/ose:validateplan', $context);
if (!$own && !$director && !has_capability('mod/ose:managecampaign', $context)) {
    throw new required_capability_exception($context, 'mod/ose:validateplan', 'nopermissions', '');
}

$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
// Le bouton « Retour » ramène à la page appelante (liste filtrée du suivi) ; les actions de la
// page y restent, car on y décide ligne après ligne.
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/plan_admin.php', $params));
$pageurl = new moodle_url('/mod/ose/plan.php', $params + ($own && !$agentid ? [] : ['agentid' => $agent->id,
    'returnurl' => $returnurl->out_as_local_url(false)]));
$title = $own ? get_string('planmine', 'mod_ose') : get_string('planof', 'mod_ose', s($agent->firstname . ' ' . $agent->lastname));
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$settings = new settings((int) $campaign->id);
$rules = new line_rules($settings);
$plan = plan_manager::plan((int) $campaign->id, (int) $agent->id, false);
$editable = $own && plan_manager::editable($campaign, $plan);
$decidable = $director && plan_manager::decidable($campaign) && $plan && $plan->state !== plan_manager::PLAN_DRAFT;

if ($action !== '' && confirm_sesskey()) {
    $lineid = optional_param('lineid', 0, PARAM_INT);
    $line = $lineid ? $DB->get_record('ose_plan_line', ['id' => $lineid, 'campaignid' => $campaign->id,
        'agentid' => $agent->id], '*', MUST_EXIST) : null;
    $message = '';
    try {
        if ($action === 'submit' && $editable) {
            plan_manager::submit($campaign, $agent);
            $message = get_string('plansubmitted', 'mod_ose');
        } else if ($action === 'delete' && $editable && $line) {
            plan_manager::delete($campaign, $line);
            $message = get_string('planlinedeleted', 'mod_ose');
        } else if ($action === 'restore' && $editable && $line) {
            plan_manager::restore($campaign, $line);
            $message = get_string('planlinerestored', 'mod_ose');
        } else if ($action === 'accept' && $decidable && $line) {
            plan_manager::decide($campaign, $line, true);
            $message = get_string('planlineaccepted', 'mod_ose');
        } else if ($action === 'reject' && $decidable && $line) {
            plan_manager::decide($campaign, $line, false, optional_param('reason', '', PARAM_TEXT));
            $message = get_string('planlinerejected', 'mod_ose');
        } else if ($action === 'acceptall' && $decidable) {
            $pendings = $DB->get_records('ose_plan_line', ['planid' => $plan->id, 'state' => plan_manager::LINE_PENDING]);
            foreach ($pendings as $pending) {
                plan_manager::decide($campaign, $pending, true);
            }
            $message = get_string('planlineaccepted', 'mod_ose');
        } else if ($action === 'giveback' && $decidable) {
            plan_manager::give_back($campaign, $plan, optional_param('reason', '', PARAM_TEXT));
            $message = get_string('plangivenback', 'mod_ose');
        } else {
            throw new moodle_exception('error:plannotopen', 'mod_ose');
        }
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($pageurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, $title);
$options = plan_options::get($campaign);
$lines = plan_manager::lines((int) $campaign->id, (int) $agent->id);
$changes = count(array_filter($lines, static function (stdClass $line): bool {
    return $line->state === plan_manager::LINE_PENDING;
}));

// Une phrase dit où l'on en est et ce qu'il reste à faire.
$deadline = $options['deadline'] ? get_string('plandeadline', 'mod_ose', ose_format_date($options['deadline'])) : '';
if ($campaign->planstate === campaign_manager::PLAN_FERME) {
    [$next, $level] = [get_string('plannext_closed', 'mod_ose'), 'info'];
} else if ($plan && $plan->state === plan_manager::PLAN_VALIDATED) {
    [$next, $level] = [get_string('plannext_validated', 'mod_ose'), 'success'];
} else if ($plan && $plan->state === plan_manager::PLAN_SUBMITTED) {
    $next = get_string('plannext_submitted', 'mod_ose', (object) ['date' => ose_format_date((int) $plan->timesubmitted),
        'count' => $changes]);
    $level = 'info';
} else if ($own && plan_options::locked_by_deadline($options)) {
    [$next, $level] = [get_string('plannext_late', 'mod_ose', ose_format_date($options['deadline'])), 'warning'];
} else if ($editable) {
    [$next, $level] = [trim(get_string('plannext_todo', 'mod_ose') . ' ' . $deadline), 'warning'];
} else {
    [$next, $level] = [get_string('plannext_notopen', 'mod_ose'), 'info'];
}
echo $OUTPUT->notification($next, $level, false);

if ($options['instructions'] !== '') {
    echo $OUTPUT->box(
        $OUTPUT->heading(get_string('planinstructions', 'mod_ose'), 4)
            . format_text($options['instructions'], FORMAT_MOODLE, ['context' => $context]),
        'generalbox ose-plan-instructions'
    );
}
if ($editable) {
    // Le mode d'emploi, en trois temps, adapté à ce que le gestionnaire permet.
    $steps = [get_string('planstep_check', 'mod_ose')];
    $can = [];
    foreach (['canadd' => 'add', 'canedit' => 'edit', 'candelete' => 'delete'] as $key => $verb) {
        if ($options[$key]) {
            $can[] = get_string('planstep_' . $verb, 'mod_ose');
        }
    }
    if ($can) {
        $steps[] = get_string('planstep_complete', 'mod_ose', implode(', ', $can));
    }
    $steps[] = get_string('planstep_submit_' . $options['validation'], 'mod_ose');
    echo $OUTPUT->box(
        $OUTPUT->heading(get_string('planhowto', 'mod_ose'), 4) . html_writer::alist($steps, [], 'ol'),
        'generalbox ose-plan-howto'
    );
}

$byrubric = [];
foreach ($lines as $line) {
    $byrubric[$line->rubric][] = $line;
}
$showeqtd = $options['showeqtd'] || !$own;
$total = 0.0;
$pending = 0;
$addable = [];
$states = ['' => get_string('all')];
$linestates = [plan_manager::LINE_ADMIN, plan_manager::LINE_PENDING, plan_manager::LINE_VALIDATED, plan_manager::LINE_REJECTED];
foreach ($linestates as $state) {
    $states[$state] = get_string('planline_' . $state, 'mod_ose');
}
$index = 0;
foreach ($settings->rubrics() as $rubricid => $rubric) {
    if ($editable && plan_manager::allowed($campaign, 'add', $rubricid)) {
        $addable[$rubricid] = format_string($rubric['label']);
    }
    $rows = $byrubric[$rubricid] ?? [];
    if (!$rows) {
        continue;
    }
    $index++;
    $fields = plan_manager::fields($rules, $rubricid);
    echo $OUTPUT->heading(format_string($rubric['label']), 3);
    $columns = [];
    foreach ($fields as $field) {
        // Texte brut : les intitulés de colonnes sont échappés par le gabarit.
        $columns['f_' . $field['id']] = format_string($field['label'], true, ['escape' => false]);
    }
    if ($showeqtd) {
        $columns['eqtd'] = get_string('prefilleqtd', 'mod_ose');
    }
    $columns['state'] = get_string('status');
    $columns['actions'] = ['label' => get_string('actions'), 'sortable' => false];
    // Une liste par rubrique sur la même page : chacune a son préfixe de paramètres.
    $list = new data_list($pageurl, $columns, [
        'prefix' => 'r' . $index,
        'class' => 'table-sm',
        'caption' => format_string($rubric['label'], true, ['escape' => false]),
        'selects' => ['state' => ['label' => get_string('status'), 'options' => $states]],
    ]);
    foreach ($rows as $line) {
        $data = (array) json_decode((string) $line->data, true);
        $eqtd = plan_manager::eqtd($rules, $rubricid, $data, $agent);
        $counted = !$line->deleted && in_array($line->state, [plan_manager::LINE_ADMIN, plan_manager::LINE_VALIDATED,
            plan_manager::LINE_PENDING], true);
        // Le total et le compte des lignes à décider portent sur toutes les lignes, pas sur la page affichée.
        if ($eqtd !== null && $counted) {
            $total += $eqtd;
        }
        if ($decidable && $line->state === plan_manager::LINE_PENDING) {
            $pending++;
        }
        $sort = ['eqtd' => $eqtd ?? -INF, 'state' => $states[$line->state] ?? (string) $line->state];
        $search = [];
        foreach ($fields as $field) {
            $value = (string) ($data[$field['id']] ?? '');
            $sort['f_' . $field['id']] = is_numeric($value) ? (float) $value : $value;
            $search[] = $value;
        }
        $entry = (object) ['line' => $line, 'data' => $data, 'eqtd' => $eqtd];
        $list->add($entry, $sort, implode(' ', $search), ['state' => (string) $line->state]);
    }
    $listreturn = $list->returnurl();
    $list->cells(static function (stdClass $entry) use (
        $fields,
        $showeqtd,
        $editable,
        $decidable,
        $campaign,
        $rubricid,
        $params,
        $pageurl,
        $listreturn
    ): array {
        $line = $entry->line;
        $cells = [];
        foreach ($fields as $field) {
            $value = s((string) ($entry->data[$field['id']] ?? ''));
            $cells['f_' . $field['id']] = $line->deleted ? html_writer::tag('del', $value) : $value;
        }
        if ($showeqtd) {
            $cells['eqtd'] = $entry->eqtd === null ? '–' : format_float($entry->eqtd, 2);
        }
        $cells['state'] = plan_line_status($line);
        $actions = '';
        if ($editable) {
            $links = [];
            $canedit = plan_manager::allowed($campaign, 'edit', $rubricid, $line);
            if ($canedit && !$line->deleted && $line->state !== plan_manager::LINE_REJECTED) {
                $links[get_string('edit')] = new moodle_url('/mod/ose/plan_line.php', $params + ['lineid' => $line->id,
                    'returnurl' => $listreturn]);
            }
            $actions .= ose_render_actions($links, 'btn btn-sm btn-secondary mr-1 mb-1');
            if ($line->deleted || ($line->origin === plan_manager::ORIGIN_ADMIN && $line->state !== plan_manager::LINE_ADMIN)) {
                $actions .= plan_post_button($pageurl, 'restore', $line->id, get_string('planrestore', 'mod_ose'));
            } else if (plan_manager::allowed($campaign, 'delete', $rubricid, $line)) {
                $actions .= plan_post_button($pageurl, 'delete', $line->id, get_string('delete'));
            }
        }
        if ($decidable && $line->state === plan_manager::LINE_PENDING) {
            $actions .= plan_post_button($pageurl, 'accept', $line->id, get_string('planaccept', 'mod_ose'), 'btn-success');
            $actions .= html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false),
                'class' => 'form-inline d-inline-flex mb-1']);
            $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'reject']);
            $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'lineid', 'value' => $line->id]);
            $actions .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reason', 'required' => 'required',
                'class' => 'form-control form-control-sm mr-1', 'placeholder' => get_string('planreason', 'mod_ose'),
                'aria-label' => get_string('planreason', 'mod_ose')]);
            $actions .= html_writer::tag('button', get_string('planreject', 'mod_ose'), ['type' => 'submit',
                'class' => 'btn btn-sm btn-outline-danger']);
            $actions .= html_writer::end_tag('form');
        }
        $cells['actions'] = $actions;
        return $cells;
    });
    echo html_writer::div($list->out($OUTPUT), 'table-responsive', ['tabindex' => 0, 'role' => 'region',
        'aria-label' => format_string($rubric['label'])]);
}
if (!$lines) {
    echo $OUTPUT->notification(get_string($editable ? 'planemptyeditable' : 'planempty', 'mod_ose'), 'info', false);
} else {
    echo html_writer::tag('p', get_string('planlegend', 'mod_ose'), ['class' => 'small text-muted']);
}

// Ajouter une ligne : un seul bouton, la rubrique au choix.
if ($addable) {
    $html = html_writer::start_tag('form', ['method' => 'get', 'action' => (new moodle_url('/mod/ose/plan_line.php'))->out(false),
        'class' => 'form-inline mb-3']);
    foreach ($params + ['returnurl' => $pageurl->out_as_local_url(false)] as $name => $value) {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    if (count($addable) > 1) {
        $html .= html_writer::label(get_string('planaddin', 'mod_ose'), 'id_planrubric', false, ['class' => 'mr-2']);
        $html .= html_writer::select($addable, 'rubric', array_key_first($addable), false, ['id' => 'id_planrubric',
            'class' => 'custom-select mr-2']);
    } else {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'rubric', 'value' => array_key_first($addable)]);
    }
    $html .= html_writer::tag('button', get_string('planadd', 'mod_ose'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
    echo $html . html_writer::end_tag('form');
}
if ($showeqtd) {
    echo html_writer::tag('p', html_writer::tag('strong', get_string('plantotal', 'mod_ose', format_float($total, 2))));
}
if ($editable) {
    // Avant de soumettre : ce que la direction aura à examiner.
    $key = $options['validation'] === plan_options::VALIDATION_NONE ? 'plansubmitnone'
        : ($options['validation'] === plan_options::VALIDATION_ALL ? 'plansubmitall' : ($changes ? 'plansubmitchanges'
        : 'plansubmitnochange'));
    echo html_writer::tag('p', get_string($key, 'mod_ose', $changes));
}

$buttons = '';
if ($editable) {
    $buttons .= plan_post_button($pageurl, 'submit', 0, get_string('plansubmit', 'mod_ose'), 'btn-primary');
}
if ($decidable && $pending > 1) {
    $buttons .= plan_post_button($pageurl, 'acceptall', 0, get_string('planacceptall', 'mod_ose', $pending), 'btn-success');
}
if ($decidable) {
    $buttons .= plan_post_button($pageurl, 'giveback', 0, get_string('plangiveback', 'mod_ose'));
}
if (!$own) {
    $buttons .= ose_render_actions(
        [get_string('back') => $returnurl],
        'btn btn-secondary mr-1 mb-1'
    );
}
echo html_writer::div($buttons, 'mt-3');
echo $OUTPUT->footer();

/**
 * Bouton d'une action du prévisionnel, envoyé en POST avec la clé de session.
 *
 * @param moodle_url $url Page.
 * @param string $action Action.
 * @param int $lineid Ligne, ou 0.
 * @param string $label Libellé.
 * @param string $class Classe du bouton.
 * @return string HTML
 */
function plan_post_button(moodle_url $url, string $action, int $lineid, string $label, string $class = 'btn-secondary'): string {
    $html = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline']);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'lineid', 'value' => $lineid]);
    $html .= html_writer::tag('button', $label, ['type' => 'submit', 'class' => 'btn btn-sm mr-1 mb-1 ' . $class]);
    return $html . html_writer::end_tag('form');
}

/**
 * État d'une ligne du prévisionnel : badge et précision.
 *
 * @param stdClass $line Ligne.
 * @return string HTML
 */
function plan_line_status(stdClass $line): string {
    $classes = [plan_manager::LINE_ADMIN => 'badge-secondary', plan_manager::LINE_PENDING => 'badge-warning',
        plan_manager::LINE_VALIDATED => 'badge-success', plan_manager::LINE_REJECTED => 'badge-danger'];
    $html = ose_render_status_badge(get_string('planline_' . $line->state, 'mod_ose'), $classes[$line->state] ?? 'badge-light');
    if ($line->state === plan_manager::LINE_PENDING || $line->state === plan_manager::LINE_VALIDATED) {
        $what = $line->origin === plan_manager::ORIGIN_AGENT ? 'added' : ($line->deleted ? 'deleted' : 'modified');
        $html .= ' ' . html_writer::span(get_string('planwhat_' . $what, 'mod_ose'), 'small text-muted');
    }
    if ((string) $line->reason !== '') {
        $html .= html_writer::div(s($line->reason), 'small');
    }
    return $html;
}
