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
$pageurl = new moodle_url('/mod/ose/plan.php', $params + ($own && !$agentid ? [] : ['agentid' => $agent->id]));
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
$recallable = $own && plan_manager::can_recall($campaign, $plan);

// Soumission : une page de confirmation récapitule ce que la direction aura à examiner.
if ($action === 'submit' && $editable && !optional_param('confirm', 0, PARAM_BOOL)) {
    $options = plan_options::get($campaign);
    $lines = plan_manager::lines((int) $campaign->id, (int) $agent->id);
    $counts = ['added' => 0, 'modified' => 0, 'deleted' => 0, 'kept' => 0];
    $total = 0.0;
    foreach ($lines as $line) {
        if ($line->state === plan_manager::LINE_REJECTED) {
            continue;
        }
        if ($line->origin === plan_manager::ORIGIN_AGENT) {
            $counts['added']++;
        } else if ($line->deleted) {
            $counts['deleted']++;
        } else if ($line->state === plan_manager::LINE_PENDING) {
            $counts['modified']++;
        } else {
            $counts['kept']++;
        }
        $eqtd = $line->deleted ? null : plan_manager::eqtd($rules, (string) $line->rubric, (array) json_decode(
            (string) $line->data,
            true
        ), $agent);
        $total += $eqtd ?? 0.0;
    }
    $recap = [];
    foreach ($counts as $key => $count) {
        $recap[] = get_string('plansubmitrecap_' . $key, 'mod_ose', $count);
    }
    if ($options['showeqtd']) {
        $recap[] = get_string('plantotal', 'mod_ose', format_float($total, 2));
    }
    echo ose_page_header($cm, $context, get_string('plansubmit', 'mod_ose'));
    echo $OUTPUT->heading(get_string('plansubmitrecap', 'mod_ose'), 3);
    echo html_writer::alist($recap);
    echo $OUTPUT->confirm(
        get_string('plansubmitconfirm', 'mod_ose'),
        new single_button(
            new moodle_url($pageurl, ['action' => 'submit', 'confirm' => 1, 'sesskey' => sesskey()]),
            get_string('plansubmit', 'mod_ose'),
            'post',
            single_button::BUTTON_PRIMARY
        ),
        new single_button($pageurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    die();
}

if ($action !== '' && data_submitted() && confirm_sesskey()) {
    $lineid = optional_param('lineid', 0, PARAM_INT);
    // Version de la ligne affichée ; vide (ancienne page) : pas de contrôle.
    $stamp = optional_param('stamp', '', PARAM_ALPHANUM);
    $stamp = $stamp === '' ? null : $stamp;
    $line = $lineid ? $DB->get_record('ose_plan_line', ['id' => $lineid, 'campaignid' => $campaign->id,
        'agentid' => $agent->id], '*', MUST_EXIST) : null;
    $message = '';
    try {
        if ($action === 'submit' && $editable) {
            plan_manager::submit($campaign, $agent);
            $message = get_string('plansubmitted', 'mod_ose');
        } else if ($action === 'delete' && $editable && $line) {
            plan_manager::delete($campaign, $line, $stamp);
            $message = get_string('planlinedeleted', 'mod_ose');
        } else if ($action === 'restore' && $editable && $line) {
            plan_manager::restore($campaign, $line, $stamp);
            $message = get_string('planlinerestored', 'mod_ose');
        } else if ($action === 'accept' && $decidable && $line) {
            plan_manager::decide($campaign, $line, true, '', $stamp);
            $message = get_string('planlineaccepted', 'mod_ose');
        } else if ($action === 'reject' && $decidable && $line) {
            plan_manager::decide($campaign, $line, false, optional_param('reason', '', PARAM_TEXT), $stamp);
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
        } else if ($action === 'recall' && $own) {
            plan_manager::recall($campaign, $agent);
            $message = get_string('planrecalled', 'mod_ose');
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
$givenback = plan_manager::given_back_reason($campaign, $plan);
if ($givenback !== '') {
    // Le motif du retour, en tête : l'enseignant sait ce qu'on attend de lui avant de resoumettre.
    echo $OUTPUT->notification(get_string('plangivenbackreason', 'mod_ose', s($givenback)), 'warning', false);
}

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
foreach ($settings->rubrics() as $rubricid => $rubric) {
    if ($editable && plan_manager::allowed($campaign, 'add', $rubricid)) {
        $addable[$rubricid] = format_string($rubric['label']);
    }
    $rows = $byrubric[$rubricid] ?? [];
    if (!$rows) {
        continue;
    }
    $fields = plan_manager::fields($rules, $rubricid);
    echo $OUTPUT->heading(format_string($rubric['label']), 3);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = array_map(static function (array $field): string {
        return format_string($field['label']);
    }, $fields);
    if ($showeqtd) {
        $table->head[] = get_string('prefilleqtd', 'mod_ose');
    }
    $table->head = array_merge($table->head, [get_string('status'), get_string('actions')]);
    foreach ($rows as $line) {
        $data = (array) json_decode((string) $line->data, true);
        $cells = [];
        foreach ($fields as $field) {
            $value = s((string) ($data[$field['id']] ?? ''));
            $cells[] = $line->deleted ? html_writer::tag('del', $value) : $value;
        }
        $eqtd = plan_manager::eqtd($rules, $rubricid, $data, $agent);
        $counted = !$line->deleted && in_array($line->state, [plan_manager::LINE_ADMIN, plan_manager::LINE_VALIDATED,
            plan_manager::LINE_PENDING], true);
        if ($eqtd !== null && $counted) {
            $total += $eqtd;
        }
        if ($showeqtd) {
            $cells[] = $eqtd === null ? '–' : format_float($eqtd, 2);
        }
        $cells[] = plan_line_status($line);
        $actions = '';
        if ($editable) {
            $links = [];
            $canedit = plan_manager::allowed($campaign, 'edit', $rubricid, $line);
            if ($canedit && !$line->deleted && $line->state !== plan_manager::LINE_REJECTED) {
                $links[get_string('edit')] = new moodle_url('/mod/ose/plan_line.php', $params + ['lineid' => $line->id]);
            }
            $actions .= ose_render_actions($links, 'btn btn-sm btn-secondary mr-1 mb-1');
            if ($line->deleted || ($line->origin === plan_manager::ORIGIN_ADMIN && $line->state !== plan_manager::LINE_ADMIN)) {
                $actions .= plan_post_button(
                    $pageurl,
                    'restore',
                    $line->id,
                    get_string('planrestore', 'mod_ose'),
                    'btn-secondary',
                    plan_manager::stamp($line)
                );
            } else if (plan_manager::allowed($campaign, 'delete', $rubricid, $line)) {
                $actions .= plan_post_button(
                    $pageurl,
                    'delete',
                    $line->id,
                    get_string('delete'),
                    'btn-secondary',
                    plan_manager::stamp($line)
                );
            }
        }
        if ($decidable && $line->state === plan_manager::LINE_PENDING) {
            $pending++;
            $actions .= plan_post_button(
                $pageurl,
                'accept',
                $line->id,
                get_string('planaccept', 'mod_ose'),
                'btn-success',
                plan_manager::stamp($line)
            );
            $actions .= html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false),
                'class' => 'form-inline d-inline-flex mb-1']);
            $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'reject']);
            $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'stamp',
                'value' => plan_manager::stamp($line)]);
            $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'lineid', 'value' => $line->id]);
            $actions .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reason', 'required' => 'required',
                'class' => 'form-control form-control-sm mr-1', 'placeholder' => get_string('planreason', 'mod_ose'),
                'aria-label' => get_string('planreason', 'mod_ose')]);
            $actions .= html_writer::tag('button', get_string('planreject', 'mod_ose'), ['type' => 'submit',
                'class' => 'btn btn-sm btn-outline-danger']);
            $actions .= html_writer::end_tag('form');
        }
        $table->data[] = array_merge($cells, [$actions]);
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive', ['tabindex' => 0, 'role' => 'region',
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
    foreach ($params as $name => $value) {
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
    // La soumission passe par la page de confirmation, qui récapitule le prévisionnel.
    $buttons .= html_writer::link(
        new moodle_url($pageurl, ['action' => 'submit']),
        get_string('plansubmit', 'mod_ose'),
        ['class' => 'btn btn-sm btn-primary mr-1 mb-1']
    );
}
if ($recallable) {
    $buttons .= plan_post_button($pageurl, 'recall', 0, get_string('planrecall', 'mod_ose'));
}
if ($decidable && $pending > 1) {
    $buttons .= plan_post_button($pageurl, 'acceptall', 0, get_string('planacceptall', 'mod_ose', $pending), 'btn-success');
}
if ($decidable) {
    // Rendre à l'enseignant exige un motif : il le lira en tête de son prévisionnel et le recevra par courriel.
    $buttons .= html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false),
        'class' => 'form-inline d-inline-flex mb-1 mr-1']);
    $buttons .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $buttons .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'giveback']);
    $buttons .= html_writer::label(get_string('plangivebackreason', 'mod_ose'), 'id_givebackreason', false, ['class' => 'sr-only']);
    $buttons .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reason', 'required' => 'required',
        'id' => 'id_givebackreason', 'class' => 'form-control form-control-sm mr-1',
        'placeholder' => get_string('plangivebackreason', 'mod_ose')]);
    $buttons .= html_writer::tag('button', get_string('plangiveback', 'mod_ose'), ['type' => 'submit',
        'class' => 'btn btn-sm btn-secondary']);
    $buttons .= html_writer::end_tag('form');
}
if (!$own) {
    $buttons .= ose_render_actions(
        [get_string('back') => new moodle_url('/mod/ose/plan_admin.php', $params)],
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
 * @param string $stamp Version de la ligne affichée (plan_manager::stamp()), vide sans contrôle.
 * @return string HTML
 */
function plan_post_button(
    moodle_url $url,
    string $action,
    int $lineid,
    string $label,
    string $class = 'btn-secondary',
    string $stamp = ''
): string {
    $html = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline']);
    if ($stamp !== '') {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'stamp', 'value' => $stamp]);
    }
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
