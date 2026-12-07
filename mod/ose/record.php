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
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$recordid = optional_param('recordid', 0, PARAM_INT);
$showdeleted = optional_param('showdeleted', 0, PARAM_BOOL);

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
// Après une action, retour à la liste d'où elle a été lancée (filtres, tri, page).
$returnurl = ose_get_returnurl($pageurl);
$returnparam = ['returnurl' => $returnurl->out_as_local_url(false)];

// Reprise de l'existant : lignes des campagnes versées au dossier (direction).
if ($action === 'import' && $access->direction && !$access->agent && confirm_sesskey()) {
    $from = $DB->get_record(
        'ose_campaign',
        ['id' => required_param('fromcampaign', PARAM_INT), 'oseid' => $ose->id],
        '*',
        MUST_EXIST
    );
    $created = record_manager::import_campaign($from, $campaign, (int) $USER->id);
    redirect($returnurl, get_string('recordimported', 'mod_ose', $created), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Validation de toutes les entrées en attente d'une personne (direction) : action en lot, donc
// page de confirmation qui dit combien d'entrées sont concernées, puis envoi en POST.
if ($action === 'validateall' && $access->agent && $access->direction) {
    if (!optional_param('confirm', 0, PARAM_BOOL) || !data_submitted()) {
        $pending = count(array_filter(
            record_manager::for_person((int) $ose->id, $access->agent, true),
            [record_manager::class, 'is_pending']
        ));
        echo ose_page_header($cm, $context, get_string('records', 'mod_ose'));
        echo $OUTPUT->confirm(
            get_string('recordvalidateallconfirm', 'mod_ose', $pending),
            new moodle_url($pageurl, ['action' => 'validateall', 'confirm' => 1] + $returnparam),
            $returnurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    require_sesskey();
    $count = record_manager::validate_all($campaign, $access->agent, (int) $USER->id);
    redirect($returnurl, get_string('recordvalidatedall', 'mod_ose', $count), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Suppression (avec confirmation), rétablissement et validation d'une entrée.
if ($access->agent && $recordid && in_array($action, ['delete', 'restore', 'validate'], true)) {
    $record = $DB->get_record('ose_record', ['id' => $recordid, 'oseid' => $ose->id], '*', MUST_EXIST);
    if (!isset(record_manager::for_person((int) $ose->id, $access->agent, true)[$record->id])) {
        throw new moodle_exception('error:recordlocked', 'mod_ose');
    }
    // Toute écriture passe par la page de confirmation, puis par un envoi en POST : un lien
    // suivi par erreur (ou préchargé par le navigateur) ne modifie rien.
    if (!optional_param('confirm', 0, PARAM_BOOL) || !data_submitted()) {
        echo ose_page_header($cm, $context, get_string('records', 'mod_ose'));
        $values = array_filter(array_map('strval', (array) json_decode((string) $record->data, true)), 'strlen');
        echo $OUTPUT->confirm(
            get_string('record' . $action . 'confirm', 'mod_ose', s(implode(' · ', array_slice($values, 0, 3)))),
            new moodle_url($pageurl, ['action' => $action, 'recordid' => $record->id, 'confirm' => 1] + $returnparam),
            $returnurl
        );
        echo $OUTPUT->footer();
        exit;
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
        redirect($returnurl, get_string('record' . $action . 'done', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $error) {
        redirect($returnurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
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
    $records = record_manager::for_agents($campaign, $agents);
    $columns = ['agent' => get_string('agent', 'mod_ose')];
    foreach ($rubrics as $rubricid) {
        // Texte brut : les intitulés de colonnes sont échappés par le gabarit.
        $columns['r_' . $rubricid] = format_string($settings->rubric($rubricid)['label'], true, ['escape' => false]);
    }
    $columns['pending'] = get_string('recordtovalidate', 'mod_ose');
    $columns['actions'] = ['label' => get_string('actions'), 'sortable' => false];
    $list = new data_list($pageurl, $columns, [
        'search' => get_string('recordsearch', 'mod_ose'),
        'empty' => get_string('recordnoagents', 'mod_ose'),
        'caption' => get_string('navrecords', 'mod_ose'),
        'selects' => [
            'pending' => ['label' => get_string('recordtovalidate', 'mod_ose'), 'options' => ['' => get_string('all'),
                '1' => get_string('yes'), '0' => get_string('no')]],
        ],
    ]);
    foreach ($agents as $agent) {
        $name = $agent->lastname . ' ' . $agent->firstname;
        $entry = (object) ['agent' => $agent, 'name' => $name, 'pending' => 0, 'counts' => []];
        foreach ($records[(int) $agent->id] ?? [] as $record) {
            $entry->pending += record_manager::is_pending($record) ? 1 : 0;
        }
        $sort = ['agent' => $name, 'pending' => $entry->pending];
        foreach ($rubrics as $rubricid) {
            $year = 0;
            $all = 0;
            foreach ($records[(int) $agent->id] ?? [] as $record) {
                if ($record->rubric === $rubricid) {
                    $all++;
                    $year += record_manager::overlaps($record, $campaign) ? 1 : 0;
                }
            }
            $entry->counts[$rubricid] = (object) ['year' => $year, 'all' => $all];
            // Tri sur les entrées de l'année, puis sur l'ensemble du dossier.
            $sort['r_' . $rubricid] = $year * 100000 + $all;
        }
        $list->add($entry, $sort, $name, ['pending' => $entry->pending ? '1' : '0']);
    }
    $list->cells(static function (stdClass $entry) use ($params, $rubrics): array {
        $cells = ['agent' => s($entry->name)];
        foreach ($rubrics as $rubricid) {
            $cells['r_' . $rubricid] = get_string('recordcounts', 'mod_ose', $entry->counts[$rubricid]);
        }
        $cells['pending'] = $entry->pending ? ose_render_status_badge((string) $entry->pending, 'badge-warning') : '–';
        $cells['actions'] = html_writer::link(
            new moodle_url('/mod/ose/record.php', $params + ['agentid' => $entry->agent->id]),
            get_string('recordopen', 'mod_ose')
        );
        return $cells;
    });
    echo html_writer::div($list->out($OUTPUT), 'table-responsive');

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
    $validateall = new moodle_url($pageurl, ['action' => 'validateall',
        'returnurl' => (new moodle_url($pageurl, $showdeleted ? ['showdeleted' => 1] : []))->out_as_local_url(false)]);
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
$listurl = new moodle_url($pageurl, $showdeleted ? ['showdeleted' => 1] : []);
$states = ['' => get_string('all'), 'pending' => get_string('recordpending', 'mod_ose'),
    'validated' => get_string('recordvalidated', 'mod_ose')];
if ($showdeleted) {
    $states['deleted'] = get_string('recorddeleted', 'mod_ose');
}
$index = 0;
foreach ($rubrics as $rubricid) {
    $rubric = $settings->rubric($rubricid);
    $index++;
    echo $OUTPUT->heading(format_string($rubric['label']), 4, 'mt-3');
    $datefield = record_manager::date_field($settings, $rubricid);
    // Une liste par rubrique sur la même page : chacune a son préfixe de paramètres.
    $columns = ['period' => get_string('recordperiod', 'mod_ose')];
    foreach ($rubric['fields'] as $field) {
        if ($field['id'] !== $datefield) {
            $columns['f_' . $field['id']] = format_string($field['label'], true, ['escape' => false]);
        }
    }
    $columns['by'] = get_string('recordby', 'mod_ose');
    $columns['actions'] = ['label' => get_string('actions'), 'sortable' => false];
    $list = new data_list($listurl, $columns, [
        'prefix' => 'r' . $index,
        'class' => 'table-sm',
        'caption' => format_string($rubric['label'], true, ['escape' => false]),
        'empty' => get_string('recordnone', 'mod_ose'),
        'selects' => ['state' => ['label' => get_string('status'), 'options' => $states]],
    ]);
    $listreturn = $list->returnurl();
    echo html_writer::div(html_writer::link(
        new moodle_url('/mod/ose/record_edit.php', $base + ['rubric' => $rubricid, 'returnurl' => $listreturn]),
        get_string('recordadd', 'mod_ose'),
        ['class' => 'btn btn-primary btn-sm']
    ), 'mb-2');
    foreach ($records as $record) {
        if ($record->rubric !== $rubricid || ($record->state !== record_manager::STATE_ACTIVE && !$showdeleted)) {
            continue;
        }
        $data = (array) json_decode((string) $record->data, true);
        $creator = $users[$record->createdby] ?? null;
        $by = get_string('recordorigin_' . $record->origin, 'mod_ose') . ($creator ? ' · ' . fullname($creator) : '');
        if ($record->state === record_manager::STATE_DELETED) {
            $state = 'deleted';
        } else {
            $state = record_manager::is_pending($record) ? 'pending' : 'validated';
        }
        $sort = ['period' => (int) $record->startdate, 'by' => $by];
        $search = [record_manager::period($record), $by];
        foreach ($rubric['fields'] as $field) {
            if ($field['id'] !== $datefield) {
                $value = (string) ($data[$field['id']] ?? '');
                $sort['f_' . $field['id']] = is_numeric($value) ? (float) $value : $value;
                $search[] = $value;
            }
        }
        $entry = (object) ['record' => $record, 'data' => $data, 'by' => $by, 'state' => $state];
        $list->add($entry, $sort, implode(' ', $search), ['state' => $state]);
    }
    $list->cells(static function (stdClass $entry) use (
        $rubric,
        $rubricid,
        $datefield,
        $campaign,
        $access,
        $base,
        $pageurl,
        $listreturn
    ): array {
        $record = $entry->record;
        $period = s(record_manager::period($record));
        if (record_manager::overlaps($record, $campaign)) {
            $period .= ' ' . ose_render_status_badge(get_string('recordthisyear', 'mod_ose'), 'badge-info');
        }
        $cells = ['period' => $period];
        foreach ($rubric['fields'] as $field) {
            if ($field['id'] !== $datefield) {
                $cells['f_' . $field['id']] = s((string) ($entry->data[$field['id']] ?? ''));
            }
        }
        $badges = ['deleted' => ['recorddeleted', 'badge-secondary'], 'pending' => ['recordpending', 'badge-warning'],
            'validated' => ['recordvalidated', 'badge-success']];
        [$key, $class] = $badges[$entry->state];
        $badge = ose_render_status_badge(get_string($key, 'mod_ose'), $class);
        $cells['by'] = html_writer::span(s($entry->by) . ' ' . $badge, 'small');
        $actions = [];
        $back = ['returnurl' => $listreturn];
        if ($record->state === record_manager::STATE_ACTIVE && record_manager::can_edit($record, $access->direction)) {
            $editparams = $base + ['rubric' => $rubricid, 'recordid' => $record->id] + $back;
            $actions[get_string('recordedit', 'mod_ose')] = new moodle_url('/mod/ose/record_edit.php', $editparams);
            $deleteparams = ['action' => 'delete', 'recordid' => $record->id] + $back;
            $actions[get_string('recorddelete', 'mod_ose')] = new moodle_url($pageurl, $deleteparams);
            if ($access->direction && record_manager::is_pending($record)) {
                $validateparams = ['action' => 'validate', 'recordid' => $record->id] + $back;
                $actions[get_string('recordvalidate', 'mod_ose')] = new moodle_url($pageurl, $validateparams);
            }
        } else if ($record->state === record_manager::STATE_DELETED && $access->direction) {
            $actions[get_string('recordrestore', 'mod_ose')] = new moodle_url($pageurl, ['action' => 'restore',
                'recordid' => $record->id] + $back);
        }
        $cells['actions'] = $actions ? ose_render_actions($actions, 'btn btn-sm btn-secondary mr-1 mb-1')
            : html_writer::span(get_string('recordlockedshort', 'mod_ose'), 'small text-muted');
        return $cells;
    });
    echo html_writer::div($list->out($OUTPUT), 'table-responsive');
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
    $actionlabels = [];
    $rubriclabels = [];
    foreach ($history as $entry) {
        $actionlabels[$entry->action] = get_string('recordaction_' . $entry->action, 'mod_ose');
        $rubric = $settings->rubric((string) $records[$entry->recordid]->rubric);
        $rubriclabels[$records[$entry->recordid]->rubric] = $rubric ? format_string($rubric['label'], true, ['escape' => false])
            : (string) $records[$entry->recordid]->rubric;
    }
    $list = new data_list($listurl, [
        'date' => get_string('date'),
        'user' => get_string('user'),
        'action' => get_string('action'),
        'rubric' => get_string('rubric', 'mod_ose'),
        'changes' => ['label' => get_string('recordchanges', 'mod_ose'), 'sortable' => false],
    ], [
        'prefix' => 'h',
        'sort' => 'date',
        'dir' => 'DESC',
        'class' => 'table-sm',
        'caption' => get_string('recordhistory', 'mod_ose'),
        'selects' => [
            'action' => ['label' => get_string('action'), 'options' => ['' => get_string('all')] + $actionlabels],
            'rubric' => ['label' => get_string('rubric', 'mod_ose'), 'options' => ['' => get_string('all')] + $rubriclabels],
        ],
    ]);
    foreach ($history as $entry) {
        $author = $users[$entry->userid] ?? null;
        $entry->author = $author ? fullname($author) : '';
        $rubricid = (string) $records[$entry->recordid]->rubric;
        $list->add($entry, [
            'date' => (int) $entry->timecreated,
            'user' => $entry->author,
            'action' => $actionlabels[$entry->action],
            'rubric' => $rubriclabels[$rubricid],
        ], $entry->author . ' ' . $actionlabels[$entry->action] . ' ' . $rubriclabels[$rubricid], [
            'action' => $entry->action,
            'rubric' => $rubricid,
        ]);
    }
    $list->cells(static function (stdClass $entry) use ($records, $settings, $actionlabels, $rubriclabels): array {
        $record = $records[$entry->recordid];
        return [
            'date' => userdate((int) $entry->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'user' => $entry->author !== '' ? s($entry->author) : '–',
            'action' => $actionlabels[$entry->action],
            'rubric' => s($rubriclabels[$record->rubric]),
            'changes' => record_changes($entry, $settings->rubric((string) $record->rubric)),
        ];
    });
    echo html_writer::div($list->out($OUTPUT), 'table-responsive');
}
$back = $access->own ? new moodle_url('/mod/ose/view.php', ['id' => $cm->id]) : new moodle_url('/mod/ose/record.php', $params);
echo html_writer::div(html_writer::link($back, get_string('back'), ['class' => 'btn btn-secondary']), 'mt-3');
echo $OUTPUT->footer();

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
