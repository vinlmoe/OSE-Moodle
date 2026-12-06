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
 * Décision en lot (sélection de la file) ou de groupe (agent + rubrique) : page de confirmation
 * qui donne le nombre de lignes, l'effet en eqTD et les lignes qui gardent leur décision propre,
 * puis application dans une transaction, avec la liste des lignes refusées.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\verif_reason_form;
use mod_ose\local\verification\decision_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$rubric = optional_param('rubric', '', PARAM_ALPHANUMEXT);
$action = optional_param('bulkaction', vocabulary::ACTION_VALIDATE, PARAM_ALPHA);
$circuit = optional_param('bulkcircuit', '', PARAM_ALPHANUMEXT);
$selected = optional_param_array('sel', [], PARAM_RAW);
$lines = optional_param('lines', '', PARAM_RAW);
$allfilter = optional_param('allfilter', '', PARAM_RAW) !== '';

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
verification_manager::require_writable($campaign);
$tools = verification_manager::tools((int) $campaign->id);

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/verify_queue.php', $base));
$group = $agentid && $rubric !== '';
if (
    !in_array($action, $group ? vocabulary::GROUP_ACTIONS : vocabulary::ACTIONS, true)
        || in_array($action, [vocabulary::ACTION_MOVE, vocabulary::ACTION_CORRECT, vocabulary::ACTION_CONFIRM], true)
) {
    throw new moodle_exception('error:verifaction', 'mod_ose');
}
if ($action === vocabulary::ACTION_REFUSE || $action === vocabulary::ACTION_INITIAL) {
    $circuit = '';
}

// Lignes visées et versions affichées.
$versions = [];
if ($allfilter && !$group && $lines === '') {
    // Toutes les lignes du filtre de la file, pas seulement la page affichée : leurs versions
    // sont lues maintenant et transmises par la confirmation, qui refusera toute ligne changée
    // entre-temps.
    require_sesskey();
    $filters = [
        'search' => trim(optional_param('search', '', PARAM_TEXT)),
        'deptid' => optional_param('deptid', 0, PARAM_INT),
        'rubric' => optional_param('rubric', '', PARAM_ALPHANUMEXT),
        'nature' => optional_param('nature', '', PARAM_ALPHA),
        'status' => optional_param('status', '', PARAM_ALPHA),
        'alert' => optional_param('alert', 0, PARAM_BOOL),
        'pending' => optional_param('pending', 0, PARAM_BOOL),
    ];
    [, $all] = verification_view::queue((int) $campaign->id, $filters, 'priority', 'ASC', 0, 0);
    $selected = [];
    foreach ($all as $row) {
        if (!$row->replacedby && $row->agentstate !== vocabulary::AGENT_VALIDATED) {
            $selected[] = $row->id . ':' . $row->version;
        }
    }
    if (!$selected) {
        redirect($returnurl, get_string('verifnoselection', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
}
if ($selected) {
    require_sesskey();
    $lines = implode(',', array_map('strval', $selected));
}
foreach (explode(',', $lines) as $pair) {
    [$verifid, $version] = array_pad(array_map('intval', explode(':', $pair, 2)), 2, 0);
    if ($verifid) {
        $versions[$verifid] = $version;
    }
}
if ($group) {
    $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
    $rows = $DB->get_records('ose_verif_line', ['campaignid' => $campaign->id, 'agentid' => $agentid, 'rubric' => $rubric,
        'arbitrationid' => 0, 'replacedby' => 0], 'id');
    if (!$versions) {
        foreach ($rows as $row) {
            $versions[(int) $row->id] = (int) $row->version;
        }
        $lines = implode(',', array_map(static function ($key, $value) {
            return $key . ':' . $value;
        }, array_keys($versions), $versions));
    }
} else {
    if (!$versions) {
        redirect($returnurl, get_string('verifnoselection', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
    }
    [$insql, $inparams] = $DB->get_in_or_equal(array_keys($versions), SQL_PARAMS_NAMED);
    $rows = $DB->get_records_select(
        'ose_verif_line',
        "id $insql AND campaignid = :campaignid",
        $inparams + ['campaignid' => $campaign->id],
        'id'
    );
}

// Une mission sans justificatif n'est pas validée : en lot, elle est écartée et nommée, au lieu
// de faire échouer tout l'envoi.
$unjustified = in_array($action, [vocabulary::ACTION_REFUSE, vocabulary::ACTION_CONFIRM], true) ? []
    : decision_manager::unjustified($campaign, $rows);
if ($unjustified && !$group) {
    $rows = array_diff_key($rows, $unjustified);
    $versions = array_diff_key($versions, $unjustified);
    if (!$versions) {
        redirect(
            $returnurl,
            get_string('error:missionproofmissing', 'mod_ose', implode(', ', $unjustified)),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    $lines = implode(',', array_map(static function ($key, $value) {
        return $key . ':' . $value;
    }, array_keys($versions), $versions));
}

$params = $base + ['agentid' => $agentid, 'rubric' => $rubric, 'bulkaction' => $action, 'bulkcircuit' => $circuit,
    'returnurl' => $returnurl->out_as_local_url(false)];
$pageurl = new moodle_url('/mod/ose/verify_bulk.php', $params);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('verifbulk', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

$form = new verif_reason_form($pageurl, [
    'hidden' => ['lines' => PARAM_RAW],
    'required' => $action !== vocabulary::ACTION_VALIDATE,
    'submit' => get_string('verifbulkconfirm', 'mod_ose'),
]);
$form->set_data(['lines' => $lines]);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    try {
        if ($group) {
            $result = decision_manager::decide_group(
                $campaign,
                $agentid,
                $rubric,
                $versions,
                $action,
                $circuit,
                (string) $data->reason,
                (int) $USER->id
            );
        } else {
            $result = decision_manager::decide(
                $campaign,
                $versions,
                $action,
                $circuit,
                [],
                (string) $data->reason,
                (int) $USER->id
            );
        }
    } catch (moodle_exception $e) {
        // Ligne justifiée puis retirée entre l'aperçu et l'envoi, campagne clôturée… : rien n'est écrit.
        redirect($returnurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    if ($result['refused']) {
        $refused = [];
        foreach ($result['refused'] as $competitor) {
            $user = $competitor['userid'] ? $DB->get_record('user', ['id' => $competitor['userid']]) : null;
            $refused[] = get_string('verifrefusedline', 'mod_ose', ['ref' => s($competitor['ref']),
                'user' => $user ? fullname($user) : get_string('verifautomatic', 'mod_ose'),
                'date' => userdate($competitor['time'])]);
        }
        redirect($returnurl, get_string('verifbulkpartial', 'mod_ose', ['applied' => count($result['applied']),
            'refused' => implode(' ; ', $refused)]), null, \core\output\notification::NOTIFY_WARNING);
    }
    redirect(
        $returnurl,
        get_string('verifbulkdone', 'mod_ose', count($result['applied'])),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$preview = decision_manager::preview($campaign, $rows, $action, $circuit, $group);
echo ose_page_header($cm, $context, get_string('verifbulk', 'mod_ose'));
$summary = [
    get_string('verifbulkaction', 'mod_ose') => get_string('verifaction_' . $action, 'mod_ose')
        . ($circuit !== '' ? ' — ' . verification_view::circuit_label($tools, $circuit) : ''),
    get_string('verifbulkcount', 'mod_ose') => (string) $preview['count'],
    get_string('verifbulkeffect', 'mod_ose') => get_string('verifbulkeffectvalue', 'mod_ose', [
        'before' => verification_view::number($preview['before']), 'after' => verification_view::number($preview['after'])]),
];
if ($group) {
    $summary = [get_string('verifgroup', 'mod_ose') => s(trim($agent->lastname . ' ' . $agent->firstname)) . ' — '
        . verification_view::rubric_label($tools, $rubric)] + $summary;
}
$list = '';
foreach ($summary as $label => $value) {
    $list .= html_writer::tag('dt', $label, ['class' => 'col-sm-4']) . html_writer::tag('dd', $value, ['class' => 'col-sm-8']);
}
echo html_writer::tag('dl', $list, ['class' => 'row ose-bulk-summary']);
if ($unjustified) {
    echo $OUTPUT->notification(get_string(
        $group ? 'verifbulkunjustifiedgroup' : 'verifbulkunjustified',
        'mod_ose',
        s(implode(', ', $unjustified))
    ), 'warning', false);
}
if ($preview['kept']) {
    echo $OUTPUT->notification(get_string('verifbulkkept', 'mod_ose', implode(', ', array_map(static function ($row) {
        return s($row->ref);
    }, $preview['kept']))), 'info', false);
}
$form->display();
echo $OUTPUT->footer();
