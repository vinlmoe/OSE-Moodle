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
 * Conseils et élus de la campagne : les instances (conseil d'administration, conseil des études,
 * groupes de travail…) et leurs membres, avec le statut en réunion et les dates du mandat.
 *
 * Le statut en réunion fixe le diviseur du décompte des réunions : une réunion préremplie sans
 * statut le reçoit de cette liste quand l'agent siège dans l'instance à la date de la séance.
 * « Verser au préremplissage » lance le connecteur interne « conseils », qui crée un lot de
 * source C6 : croisé avec le calendrier des instances (S6), il donne une réunion par séance du
 * mandat de chaque membre.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use core\output\notification;
use mod_ose\local\activity\council_manager;
use mod_ose\local\connector\sync_manager;
use mod_ose\local\import\table_reader;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$edit = optional_param('edit', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/councils.php', $params);
$closed = $campaign->state === \mod_ose\local\campaign_manager::STATE_CLOTUREE;
$councils = council_manager::councils((int) $campaign->id);
$councilmenu = [];
foreach ($councils as $council) {
    $councilmenu[$council->id] = format_string($council->name);
}
$statuses = council_manager::statuses((int) $campaign->id);

// Deux listes sur la page : conseils et membres. Chacune garde ses propres paramètres
// (préfixés) et conserve ceux de l'autre.
$councillist = static function (moodle_url $base): data_list {
    return new data_list($base, [
        'name' => get_string('councilname', 'mod_ose'),
        'aliases' => get_string('councilaliases', 'mod_ose'),
        'description' => get_string('councildescription', 'mod_ose'),
        'members' => get_string('councilmembers', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], ['prefix' => 'c', 'class' => 'ose-councils', 'caption' => get_string('councillist', 'mod_ose')]);
};
$memberlist = static function (moodle_url $base) use ($councilmenu, $statuses): data_list {
    return new data_list($base, [
        'council' => get_string('councilname', 'mod_ose'),
        'agent' => get_string('agent', 'mod_ose'),
        'status' => get_string('sourcefield:meetingstatus', 'mod_ose'),
        'start' => get_string('councilmandatestart', 'mod_ose'),
        'end' => get_string('councilmandateend', 'mod_ose'),
        'comment' => get_string('councilcomment', 'mod_ose'),
        'actions' => ['label' => get_string('actions'), 'sortable' => false],
    ], [
        'class' => 'ose-council-members',
        'caption' => get_string('councilmemberlist', 'mod_ose'),
        'selects' => [
            'council' => ['label' => get_string('councilname', 'mod_ose'),
                'options' => ['' => get_string('councilshowall', 'mod_ose')] + $councilmenu],
            'status' => ['label' => get_string('sourcefield:meetingstatus', 'mod_ose'),
                'options' => ['' => get_string('councilallstatuses', 'mod_ose')] + array_combine($statuses, $statuses)],
        ],
    ]);
};
$own = static function (data_list $list) use ($pageurl): array {
    return array_diff_key($list->url()->params(), $pageurl->params());
};
$cparams = $own($councillist($pageurl));
$mparams = $own($memberlist($pageurl));
$clist = $councillist(new moodle_url($pageurl, $mparams));
$mlist = $memberlist(new moodle_url($pageurl, $cparams));
$current = new moodle_url($pageurl, $cparams + $mparams);
$filtercouncil = (int) $mlist->filter('council');
$returnurl = ose_get_returnurl($pageurl);
$title = get_string('councilsof', 'mod_ose', format_string($campaign->label));

$PAGE->set_url($current);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('councils', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

// Supprimer un conseil retire ses membres et change le décompte de leurs réunions : confirmation.
if ($action === 'deletecouncil' && !$confirm) {
    $councilid = required_param('councilid', PARAM_INT);
    if (!isset($councils[$councilid])) {
        throw new moodle_exception('invalidrecord', 'error');
    }
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->confirm(
        get_string('councildeleteconfirm', 'mod_ose', (object) ['name' => format_string($councils[$councilid]->name),
            'members' => count(council_manager::members((int) $campaign->id, $councilid))]),
        new moodle_url($pageurl, ['action' => 'deletecouncil', 'councilid' => $councilid, 'confirm' => 1,
            'returnurl' => $returnurl->out_as_local_url(false)]),
        $returnurl
    );
    echo $OUTPUT->footer();
    die();
}

if ($action !== '' && confirm_sesskey()) {
    $message = '';
    $date = static function (string $name): int {
        $text = optional_param($name, '', PARAM_RAW_TRIMMED);
        $time = table_reader::parse_date($text);
        if ($time === null) {
            throw new moodle_exception('error:councildate', 'mod_ose', '', s($text));
        }
        return $time;
    };
    try {
        switch ($action) {
            case 'savecouncil':
                council_manager::save_council($campaign, [
                    'id' => optional_param('councilid', 0, PARAM_INT),
                    'name' => required_param('name', PARAM_TEXT),
                    'aliases' => optional_param('aliases', '', PARAM_TEXT),
                    'description' => optional_param('description', '', PARAM_TEXT),
                ], (int) $USER->id);
                $message = get_string('councilsaved', 'mod_ose');
                break;
            case 'deletecouncil':
                council_manager::delete_council($campaign, required_param('councilid', PARAM_INT));
                $message = get_string('councildeleted', 'mod_ose');
                break;
            case 'savemember':
                council_manager::save_member(
                    $campaign,
                    required_param('councilid', PARAM_INT),
                    required_param('agentid', PARAM_INT),
                    required_param('meetingstatus', PARAM_TEXT),
                    $date('mandatestart'),
                    $date('mandateend'),
                    optional_param('comment', '', PARAM_TEXT),
                    (int) $USER->id
                );
                $message = get_string('councilmembersaved', 'mod_ose');
                break;
            case 'removemember':
                council_manager::remove_member($campaign, required_param('memberid', PARAM_INT));
                $message = get_string('councilmemberremoved', 'mod_ose');
                break;
            case 'copyprevious':
                [$copied, $members, $lost] = council_manager::copy_from_previous($campaign, (int) $USER->id);
                $message = get_string('councilcopied', 'mod_ose', (object) ['councils' => $copied, 'members' => $members,
                    'lost' => $lost]);
                break;
            case 'sync':
                $result = sync_manager::run('councils', $campaign, (int) $USER->id);
                $message = get_string('connectorsync:' . $result->result, 'mod_ose', $result->message);
                break;
        }
    } catch (moodle_exception $error) {
        redirect($returnurl, $error->getMessage(), null, notification::NOTIFY_ERROR);
    }
    redirect($returnurl, $message, null, notification::NOTIFY_SUCCESS);
}

$hidden = static function (array $values): string {
    $html = '';
    foreach ($values as $name => $value) {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    return $html;
};
// Chaque écriture revient à la page telle qu'elle est affichée : filtres, tris et pages des deux listes.
$back = $current->out_as_local_url(false);
$base = $params + ['sesskey' => sesskey(), 'returnurl' => $back];
$post = static function (
    array $values,
    string $label,
    string $class = 'btn btn-sm btn-secondary mr-1 mb-1'
) use (
    $pageurl,
    $hidden,
    $base
): string {
    return html_writer::tag('form', $hidden($base + $values) . html_writer::tag('button', $label, ['type' => 'submit',
        'class' => $class]), ['method' => 'post', 'action' => $pageurl->out_omit_querystring(), 'class' => 'd-inline']);
};
$field = static function (string $name, string $label, string $value, array $attributes = []): string {
    return html_writer::label($label, 'id_council' . $name, true, ['class' => 'mr-2'])
        . html_writer::empty_tag('input', $attributes + ['type' => 'text', 'name' => $name, 'id' => 'id_council' . $name,
            'class' => 'form-control d-inline-block w-auto mr-3', 'value' => $value]);
};

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('councils_help', 'mod_ose'));

$buttons = '';
if (!$closed) {
    $buttons .= $post(['action' => 'sync'], get_string('councilsync', 'mod_ose'), 'btn btn-primary mr-1 mb-1');
    if (!empty($campaign->previousid)) {
        $buttons .= $post(['action' => 'copyprevious'], get_string('councilcopyprevious', 'mod_ose'));
    }
}
$state = sync_manager::state((int) $campaign->id, 'councils');
if ($state->batchid) {
    $buttons .= html_writer::link(
        new moodle_url('/mod/ose/batch.php', ['id' => $cm->id, 'batchid' => $state->batchid]),
        get_string('connectorlink:batch', 'mod_ose'),
        ['class' => 'btn btn-secondary mr-1 mb-1']
    );
}
echo html_writer::div($buttons, 'mb-3');

// Conseils.
echo $OUTPUT->heading(get_string('councillist', 'mod_ose'), 3);
$members = council_manager::members((int) $campaign->id);
$counts = [];
foreach ($members as $member) {
    $counts[$member->councilid] = ($counts[$member->councilid] ?? 0) + 1;
}
if ($councils) {
    foreach ($councils as $council) {
        $clist->add($council, [
            'name' => format_string($council->name),
            'aliases' => (string) $council->aliases,
            'description' => (string) $council->description,
            'members' => (int) ($counts[$council->id] ?? 0),
        ], implode(' ', [$council->name, $council->aliases, $council->description]));
    }
    $clist->cells(static function (stdClass $council) use ($closed, $current, $pageurl, $counts, $back): array {
        $actions = [];
        if (!$closed) {
            $actions[get_string('edit')] = new moodle_url($current, ['edit' => $council->id]);
            $actions[get_string('delete')] = new moodle_url($pageurl, ['action' => 'deletecouncil',
                'councilid' => $council->id, 'returnurl' => $back]);
        }
        // Le lien filtre la liste des membres sur le conseil, en repartant de sa première page.
        $filterurl = new moodle_url($current, ['council' => $council->id]);
        $filterurl->remove_params('page');
        return [
            'name' => html_writer::link($filterurl, format_string($council->name)),
            'aliases' => nl2br(s((string) $council->aliases)),
            'description' => s((string) $council->description),
            'members' => (int) ($counts[$council->id] ?? 0),
            'actions' => ose_render_actions($actions),
        ];
    });
    echo $clist->out($OUTPUT);
} else {
    echo $OUTPUT->notification(get_string('councilnone', 'mod_ose'), 'info', false);
}
if (!$closed) {
    $editing = $edit && isset($councils[$edit]) ? $councils[$edit] : null;
    $form = $hidden($base + ['action' => 'savecouncil', 'councilid' => $editing ? $editing->id : 0])
        . html_writer::div($field('name', get_string('councilname', 'mod_ose'), $editing ? $editing->name : '', ['size' => 40,
            'required' => 'required']), 'mb-2')
        . html_writer::div($field('aliases', get_string('councilaliases', 'mod_ose'), $editing
            ? str_replace("\n", '; ', (string) $editing->aliases) : '', ['size' => 60]), 'mb-2')
        . html_writer::div($field('description', get_string('councildescription', 'mod_ose'), $editing
            ? (string) $editing->description : '', ['size' => 60]), 'mb-2')
        . html_writer::tag(
            'button',
            get_string($editing ? 'councilupdate' : 'counciladd', 'mod_ose'),
            ['type' => 'submit', 'class' => 'btn btn-primary']
        );
    echo html_writer::tag('form', $form, ['method' => 'post', 'action' => $pageurl->out_omit_querystring(), 'class' => 'mb-4']);
}

// Membres.
echo $OUTPUT->heading(get_string('councilmemberlist', 'mod_ose'), 3);
if ($filtercouncil && isset($councils[$filtercouncil])) {
    $showall = new moodle_url($current);
    $showall->remove_params(['council', 'page']);
    echo html_writer::tag('p', get_string('councilfiltered', 'mod_ose', format_string($councils[$filtercouncil]->name))
        . ' ' . html_writer::link($showall, get_string('councilshowall', 'mod_ose')));
}
$day = static function (int $time): string {
    return $time ? userdate($time, get_string('strftimedate', 'langconfig')) : '–';
};
if ($members) {
    foreach ($members as $member) {
        $name = trim($member->lastname . ' ' . $member->firstname);
        $mlist->add($member, [
            'council' => format_string($member->name),
            'agent' => $name,
            'status' => (string) $member->meetingstatus,
            'start' => (int) $member->mandatestart,
            'end' => (int) $member->mandateend,
            'comment' => (string) $member->comment,
        ], implode(' ', [$member->name, $name, $member->meetingstatus, $member->comment]), [
            'council' => $member->councilid, 'status' => $member->meetingstatus]);
    }
    $mlist->cells(static function (stdClass $member) use ($closed, $post, $day, $statuses): array {
        // Un statut retiré du paramétrage n'est plus reconnu par le barème : il est signalé.
        $status = in_array($member->meetingstatus, $statuses, true) ? s($member->meetingstatus)
            : ose_render_status_badge(get_string('councilstatusunknown', 'mod_ose', s($member->meetingstatus)), 'badge-warning');
        return [
            'council' => format_string($member->name),
            'agent' => s(trim($member->lastname . ' ' . $member->firstname)),
            'status' => $status,
            'start' => $day((int) $member->mandatestart),
            'end' => $day((int) $member->mandateend),
            'comment' => s((string) $member->comment),
            'actions' => $closed ? '' : $post(
                ['action' => 'removemember', 'memberid' => $member->id],
                get_string('councilremove', 'mod_ose')
            ),
        ];
    });
    echo $mlist->out($OUTPUT);
} else {
    echo $OUTPUT->notification(get_string('councilnomember', 'mod_ose'), 'info', false);
}
if (!$closed && $councils) {
    $agentmenu = [];
    $agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id], 'lastname, firstname, id', 'id, lastname, firstname');
    foreach ($agents as $agent) {
        $agentmenu[$agent->id] = trim($agent->lastname . ' ' . $agent->firstname);
    }
    $form = $hidden($base + ['action' => 'savemember'])
        . html_writer::div(
            html_writer::label(get_string('councilname', 'mod_ose'), 'id_membercouncil', true, ['class' => 'mr-2'])
            . html_writer::select($councilmenu, 'councilid', $filtercouncil ?: '', false, ['id' => 'id_membercouncil',
                'class' => 'custom-select mr-3'])
            . html_writer::label(get_string('agent', 'mod_ose'), 'id_memberagent', true, ['class' => 'mr-2'])
            . html_writer::select($agentmenu, 'agentid', '', ['' => 'choosedots'], ['id' => 'id_memberagent',
                'class' => 'custom-select mr-3', 'required' => 'required'])
            . html_writer::label(get_string('sourcefield:meetingstatus', 'mod_ose'), 'id_memberstatus', true, ['class' => 'mr-2'])
            . html_writer::select(array_combine($statuses, $statuses), 'meetingstatus', '', ['' => 'choosedots'], [
                'id' => 'id_memberstatus', 'class' => 'custom-select mr-3', 'required' => 'required']),
            'mb-2'
        )
        . html_writer::div(
            $field('mandatestart', get_string('councilmandatestart', 'mod_ose'), '', ['type' => 'date', 'size' => 10,
                'placeholder' => get_string('councildateformat', 'mod_ose')])
            . $field('mandateend', get_string('councilmandateend', 'mod_ose'), '', ['type' => 'date', 'size' => 10,
                'placeholder' => get_string('councildateformat', 'mod_ose')])
            . $field('comment', get_string('councilcomment', 'mod_ose'), '', ['size' => 30]),
            'mb-2'
        )
        . html_writer::tag('button', get_string('councilmemberadd', 'mod_ose'), ['type' => 'submit',
            'class' => 'btn btn-primary']);
    echo html_writer::tag('form', $form, ['method' => 'post', 'action' => $pageurl->out_omit_querystring(), 'class' => 'mb-3']);
}

echo $OUTPUT->footer();
