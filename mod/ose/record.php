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
 * Dossier permanent : formations, expertises et autres activités qui ne dépendent d'aucune
 * campagne, déclarées à tout moment par l'agent ou la direction et conservées d'une année sur
 * l'autre ; vue d'ensemble de la direction, dossier d'une personne et son historique.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\prefill\settings;
use mod_ose\local\record\record_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$recordid = optional_param('recordid', 0, PARAM_INT);
$showdeleted = optional_param('showdeleted', 0, PARAM_BOOL);
$search = optional_param('search', '', PARAM_TEXT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$access = record_manager::access($context, $campaign, $agentid, (int) $USER->id);
$settings = new settings((int) $campaign->id);
$rubrics = record_manager::rubrics($settings);

$pageurl = new moodle_url('/mod/ose/record.php', $params + ($agentid ? ['agentid' => $agentid] : []));
$PAGE->set_url($pageurl, $showdeleted ? ['showdeleted' => 1] : []);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('records', 'mod_ose'));
$defaultback = $access->own ? new moodle_url('/mod/ose/view.php', ['id' => $cm->id])
    : new moodle_url('/mod/ose/record.php', $params);
$returnurl = ose_get_returnurl($defaultback);
if (optional_param('returnurl', '', PARAM_LOCALURL) !== '') {
    // La page appelante suit chaque action, pour y revenir à la fin.
    $pageurl->param('returnurl', $returnurl->out_as_local_url(false));
}

// Reprise de l'existant : lignes des campagnes versées au dossier (direction).
if ($action === 'import' && $access->direction && !$access->agent && data_submitted() && confirm_sesskey()) {
    $from = $DB->get_record(
        'ose_campaign',
        ['id' => required_param('fromcampaign', PARAM_INT), 'oseid' => $ose->id],
        '*',
        MUST_EXIST
    );
    $created = record_manager::import_campaign($from, $campaign, (int) $USER->id);
    redirect($pageurl, get_string('recordimported', 'mod_ose', $created), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Validation de toutes les entrées en attente d'une personne (direction) : action en lot, donc
// précédée d'une confirmation qui annonce combien d'entrées seront validées.
if ($action === 'validateall' && $access->agent && $access->direction) {
    $pending = count(array_filter(record_manager::for_person((int) $ose->id, $access->agent, true), [record_manager::class,
        'is_pending']));
    if (!$pending) {
        redirect($pageurl, get_string('recordvalidatedall', 'mod_ose', 0), null, \core\output\notification::NOTIFY_INFO);
    }
    if (!optional_param('confirm', 0, PARAM_BOOL) || !data_submitted()) {
        echo ose_page_header($cm, $context, get_string('records', 'mod_ose'));
        echo $OUTPUT->confirm(
            get_string('recordvalidateallconfirm', 'mod_ose', $pending),
            new single_button(
                new moodle_url($pageurl, ['action' => 'validateall', 'confirm' => 1, 'sesskey' => sesskey()]),
                get_string('recordvalidateall', 'mod_ose'),
                'post',
                single_button::BUTTON_PRIMARY
            ),
            new single_button($pageurl, get_string('cancel'), 'get')
        );
        echo $OUTPUT->footer();
        exit;
    }
    require_sesskey();
    $count = record_manager::validate_all($campaign, $access->agent, (int) $USER->id);
    redirect($pageurl, get_string('recordvalidatedall', 'mod_ose', $count), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Suppression (avec confirmation), rétablissement et validation d'une entrée.
if ($access->agent && $recordid && in_array($action, ['delete', 'restore', 'validate'], true)) {
    $record = $DB->get_record('ose_record', ['id' => $recordid, 'oseid' => $ose->id], '*', MUST_EXIST);
    if (!isset(record_manager::for_person((int) $ose->id, $access->agent, true)[$record->id])) {
        throw new moodle_exception('error:recordlocked', 'mod_ose');
    }
    if ($action === 'delete' && (!optional_param('confirm', 0, PARAM_BOOL) || !data_submitted())) {
        echo ose_page_header($cm, $context, get_string('records', 'mod_ose'));
        $values = array_filter(array_map('strval', (array) json_decode((string) $record->data, true)), 'strlen');
        echo $OUTPUT->confirm(
            get_string('recorddeleteconfirm', 'mod_ose', s(implode(' · ', array_slice($values, 0, 3)))),
            new single_button(new moodle_url($pageurl, ['action' => 'delete', 'recordid' => $record->id, 'confirm' => 1,
                'sesskey' => sesskey()]), get_string('recorddelete', 'mod_ose'), 'post', single_button::BUTTON_PRIMARY),
            new single_button($pageurl, get_string('cancel'), 'get')
        );
        echo $OUTPUT->footer();
        exit;
    }
    // Toute écriture arrive en POST : un lien suivi (préchargement, historique) ne change rien.
    if (!data_submitted()) {
        redirect($pageurl);
    }
    require_sesskey();
    try {
        if ($action === 'delete') {
            record_manager::delete($campaign, $record, (int) $USER->id, $access->direction);
        } else if ($access->direction && $action === 'restore') {
            record_manager::restore($campaign, $record, (int) $USER->id);
        } else if ($access->direction) {
            record_manager::validate($campaign, $record, (int) $USER->id);
        } else {
            throw new moodle_exception('error:recordlocked', 'mod_ose');
        }
        redirect($pageurl, get_string('record' . $action . 'done', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

echo ose_page_header($cm, $context, get_string($access->own ? 'records' : 'navrecords', 'mod_ose'));

if (!$rubrics) {
    echo $OUTPUT->notification(get_string('recordsnorubric', 'mod_ose'), 'info', false);
    echo $OUTPUT->footer();
    exit;
}

if (!$access->agent) {
    // Vue d'ensemble de la direction : chaque agent de la campagne et son dossier.
    echo html_writer::tag('p', get_string('records_directionhelp', 'mod_ose'));
    $own = record_manager::agent_for_user((int) $ose->id, (int) $campaign->id, (int) $USER->id);
    if ($own) {
        echo html_writer::div(html_writer::link(
            new moodle_url('/mod/ose/record.php', $params + ['agentid' => $own->id]),
            get_string('recordsmine', 'mod_ose'),
            ['class' => 'btn btn-secondary']
        ), 'mb-3');
    }
    $agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id], 'lastname, firstname');
    if ($search !== '') {
        $agents = array_filter($agents, static function (stdClass $agent) use ($search): bool {
            return core_text::strpos(
                core_text::strtolower($agent->lastname . ' ' . $agent->firstname),
                core_text::strtolower($search)
            ) !== false;
        });
    }
    $records = record_manager::for_agents($campaign, $agents);
    $action = $pageurl->out_omit_querystring();
    echo html_writer::start_tag('form', ['method' => 'get', 'action' => $action, 'class' => 'form-inline mb-2']);
    foreach ($params as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    echo html_writer::empty_tag('input', ['type' => 'search', 'name' => 'search', 'value' => $search,
        'class' => 'form-control mr-1',
        'placeholder' => get_string('recordsearch', 'mod_ose'), 'aria-label' => get_string('recordsearch', 'mod_ose')]);
    echo html_writer::tag('button', get_string('search'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');

    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('agent', 'mod_ose')];
    foreach ($rubrics as $rubricid) {
        $table->head[] = format_string($settings->rubric($rubricid)['label']);
    }
    $table->head[] = get_string('recordtovalidate', 'mod_ose');
    $table->head[] = get_string('actions');
    foreach ($agents as $agent) {
        $row = [s($agent->lastname . ' ' . $agent->firstname)];
        $pending = 0;
        foreach ($records[(int) $agent->id] ?? [] as $record) {
            $pending += record_manager::is_pending($record) ? 1 : 0;
        }
        foreach ($rubrics as $rubricid) {
            $year = 0;
            $all = 0;
            foreach ($records[(int) $agent->id] ?? [] as $record) {
                if ($record->rubric === $rubricid) {
                    $all++;
                    $year += record_manager::overlaps($record, $campaign) ? 1 : 0;
                }
            }
            $row[] = get_string('recordcounts', 'mod_ose', (object) ['year' => $year, 'all' => $all]);
        }
        $row[] = $pending ? ose_render_status_badge((string) $pending, 'badge-warning') : '–';
        $row[] = html_writer::link(
            new moodle_url('/mod/ose/record.php', $params + ['agentid' => $agent->id]),
            get_string('recordopen', 'mod_ose')
        );
        $table->data[] = $row;
    }
    echo $table->data ? html_writer::div(html_writer::table($table), 'table-responsive')
        : $OUTPUT->notification(get_string('recordnoagents', 'mod_ose'), 'info', false);

    // Reprise des lignes déjà déclarées dans les campagnes.
    $campaigns = $DB->get_records_menu('ose_campaign', ['oseid' => $ose->id], 'startdate DESC', 'id, label');
    $html = html_writer::tag('p', get_string('recordimport_help', 'mod_ose'));
    $html .= html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out_omit_querystring(),
        'class' => 'form-inline']);
    foreach ($params + ['action' => 'import', 'sesskey' => sesskey()] as $name => $value) {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    $html .= html_writer::select(
        array_map('format_string', $campaigns),
        'fromcampaign',
        $campaign->id,
        false,
        ['class' => 'custom-select mr-1', 'aria-label' => get_string('campaign', 'mod_ose')]
    );
    $button = ['type' => 'submit', 'class' => 'btn btn-secondary'];
    $html .= html_writer::tag('button', get_string('recordimport', 'mod_ose'), $button);
    $html .= html_writer::end_tag('form');
    echo $OUTPUT->box($OUTPUT->heading(get_string('recordimport', 'mod_ose'), 4) . $html, 'generalbox mt-3');
    echo $OUTPUT->footer();
    exit;
}

// Dossier d'une personne.
$agent = $access->agent;
if (!$access->own) {
    echo $OUTPUT->heading(s($agent->lastname . ' ' . $agent->firstname), 3);
}
echo html_writer::tag('p', get_string($access->own ? 'records_help' : 'records_directionpersonhelp', 'mod_ose'));
$records = record_manager::for_person((int) $ose->id, $agent, true);
$pending = count(array_filter($records, [record_manager::class, 'is_pending']));
if ($access->direction && $pending) {
    $validateall = new moodle_url($pageurl, ['action' => 'validateall']);
    echo $OUTPUT->notification(get_string('recordpendingcount', 'mod_ose', $pending), 'warning', false);
    echo html_writer::div(html_writer::link(
        $validateall,
        get_string('recordvalidateall', 'mod_ose'),
        ['class' => 'btn btn-primary']
    ), 'mb-3');
}
$users = [];
$userids = array_unique(array_merge(array_column($records, 'createdby'), array_column($records, 'usermodified')));
if ($userids) {
    $users = $DB->get_records_list('user', 'id', $userids, '', 'id, ' . implode(', ', \core_user\fields::get_name_fields()));
}
$base = $params + ['agentid' => $agent->id];
foreach ($rubrics as $rubricid) {
    $rubric = $settings->rubric($rubricid);
    echo $OUTPUT->heading(format_string($rubric['label']), 4, 'mt-3');
    echo html_writer::div(html_writer::link(
        new moodle_url('/mod/ose/record_edit.php', $base + ['rubric' => $rubricid]),
        get_string('recordadd', 'mod_ose'),
        ['class' => 'btn btn-primary btn-sm']
    ), 'mb-2');
    $datefield = record_manager::date_field($settings, $rubricid);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = [get_string('recordperiod', 'mod_ose')];
    foreach ($rubric['fields'] as $field) {
        if ($field['id'] !== $datefield) {
            $table->head[] = format_string($field['label']);
        }
    }
    $table->head = array_merge($table->head, [get_string('recordby', 'mod_ose'), get_string('actions')]);
    foreach ($records as $record) {
        if ($record->rubric !== $rubricid || ($record->state !== record_manager::STATE_ACTIVE && !$showdeleted)) {
            continue;
        }
        $data = (array) json_decode((string) $record->data, true);
        $period = s(record_manager::period($record));
        if (record_manager::overlaps($record, $campaign)) {
            $period .= ' ' . ose_render_status_badge(get_string('recordthisyear', 'mod_ose'), 'badge-info');
        }
        $row = [$period];
        foreach ($rubric['fields'] as $field) {
            if ($field['id'] !== $datefield) {
                $row[] = s((string) ($data[$field['id']] ?? ''));
            }
        }
        $creator = $users[$record->createdby] ?? null;
        $by = get_string('recordorigin_' . $record->origin, 'mod_ose') . ($creator ? ' · ' . fullname($creator) : '');
        if ($record->state === record_manager::STATE_DELETED) {
            $by .= ' ' . ose_render_status_badge(get_string('recorddeleted', 'mod_ose'), 'badge-secondary');
        } else if (record_manager::is_pending($record)) {
            $by .= ' ' . ose_render_status_badge(get_string('recordpending', 'mod_ose'), 'badge-warning');
        } else {
            $by .= ' ' . ose_render_status_badge(get_string('recordvalidated', 'mod_ose'), 'badge-success');
        }
        // Modifier et supprimer mènent à une page (formulaire, confirmation) ; valider et rétablir
        // écrivent aussitôt, donc en POST avec la clé de session.
        $actions = [];
        $posts = '';
        if ($record->state === record_manager::STATE_ACTIVE && record_manager::can_edit($record, $access->direction)) {
            $editparams = $base + ['rubric' => $rubricid, 'recordid' => $record->id];
            $actions[get_string('recordedit', 'mod_ose')] = new moodle_url('/mod/ose/record_edit.php', $editparams);
            $deleteparams = ['action' => 'delete', 'recordid' => $record->id];
            $actions[get_string('recorddelete', 'mod_ose')] = new moodle_url($pageurl, $deleteparams);
            if ($access->direction && record_manager::is_pending($record)) {
                $posts .= record_post_button($pageurl, 'validate', (int) $record->id, get_string('recordvalidate', 'mod_ose'));
            }
        } else if ($record->state === record_manager::STATE_DELETED && $access->direction) {
            $posts .= record_post_button($pageurl, 'restore', (int) $record->id, get_string('recordrestore', 'mod_ose'));
        }
        $row[] = html_writer::span($by, 'small');
        $row[] = $actions || $posts ? ($actions ? ose_render_actions($actions, 'btn btn-sm btn-secondary mr-1 mb-1') : '') . $posts
            : html_writer::span(get_string('recordlockedshort', 'mod_ose'), 'small text-muted');
        $table->data[] = $row;
    }
    echo $table->data ? html_writer::div(html_writer::table($table), 'table-responsive')
        : html_writer::tag('p', get_string('recordnone', 'mod_ose'), ['class' => 'text-muted']);
}
echo html_writer::div(html_writer::link(
    new moodle_url($pageurl, ['showdeleted' => $showdeleted ? 0 : 1]),
    get_string($showdeleted ? 'recordhidedeleted' : 'recordshowdeleted', 'mod_ose')
), 'mt-2');

// Historique : chaque geste, qui, quand, avant et après.
$history = record_manager::history(array_keys($records));
echo $OUTPUT->heading(get_string('recordhistory', 'mod_ose'), 4, 'mt-4');
if (!$history) {
    echo html_writer::tag('p', get_string('recordhistorynone', 'mod_ose'), ['class' => 'text-muted']);
} else {
    $authorids = array_diff(array_unique(array_column($history, 'userid')), array_keys($users));
    if ($authorids) {
        $users += $DB->get_records_list('user', 'id', $authorids, '', 'id, ' . implode(', ', \core_user\fields::get_name_fields()));
    }
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = [get_string('date'), get_string('user'), get_string('action'), get_string('rubric', 'mod_ose'),
        get_string('recordchanges', 'mod_ose')];
    foreach ($history as $entry) {
        $record = $records[$entry->recordid];
        $rubric = $settings->rubric((string) $record->rubric);
        $author = $users[$entry->userid] ?? null;
        $table->data[] = [
            userdate((int) $entry->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            $author ? fullname($author) : '–',
            get_string('recordaction_' . $entry->action, 'mod_ose'),
            $rubric ? format_string($rubric['label']) : s($record->rubric),
            record_changes($entry, $rubric),
        ];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}
echo html_writer::div(html_writer::link($returnurl, get_string('back'), ['class' => 'btn btn-secondary']), 'mt-3');
echo $OUTPUT->footer();

/**
 * Bouton d'une action qui écrit aussitôt, envoyé en POST avec la clé de session.
 *
 * @param moodle_url $url Page.
 * @param string $action validate ou restore.
 * @param int $recordid Entrée.
 * @param string $label Libellé.
 * @return string HTML
 */
function record_post_button(moodle_url $url, string $action, int $recordid, string $label): string {
    $html = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline']);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'recordid', 'value' => $recordid]);
    $html .= html_writer::tag('button', $label, ['type' => 'submit', 'class' => 'btn btn-sm btn-secondary mr-1 mb-1']);
    return $html . html_writer::end_tag('form');
}

/**
 * Ce qu'un geste a changé : chaque champ, avant → après.
 *
 * @param stdClass $entry Historique.
 * @param array|null $rubric Rubrique.
 * @return string HTML
 */
function record_changes(stdClass $entry, ?array $rubric): string {
    $before = (array) json_decode((string) $entry->olddata, true);
    $after = (array) json_decode((string) $entry->newdata, true);
    $labels = [];
    foreach ($rubric['fields'] ?? [] as $field) {
        $labels[$field['id']] = format_string($field['label']);
    }
    $items = [];
    $old = (array) ($before['data'] ?? []);
    foreach ((array) ($after['data'] ?? []) as $fieldid => $value) {
        $was = (string) ($old[$fieldid] ?? '');
        if ($before && $was === (string) $value) {
            continue;
        }
        if (!$before && (string) $value === '') {
            continue;
        }
        $items[] = ($labels[$fieldid] ?? s($fieldid)) . ' : ' . ($before ? s($was === '' ? '–' : $was) . ' → ' : '')
            . s((string) $value);
    }
    $period = static function (array $values): string {
        return record_manager::period((object) ['startdate' => $values['startdate'] ?? 0, 'enddate' => $values['enddate'] ?? 0]);
    };
    $moved = ($before['startdate'] ?? 0) !== ($after['startdate'] ?? 0) || ($before['enddate'] ?? 0) !== ($after['enddate'] ?? 0);
    if (!$before || $moved) {
        $was = $before ? s($period($before)) . ' → ' : '';
        $items[] = get_string('recordperiod', 'mod_ose') . ' : ' . $was . s($period($after));
    }
    if (empty($before['validated']) && !empty($after['validated'])) {
        $items[] = get_string('recordvalidated', 'mod_ose');
    }
    return $items ? html_writer::alist($items, ['class' => 'list-unstyled mb-0 small']) : '–';
}
