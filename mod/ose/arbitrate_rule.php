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
 * Arbitrage par règle : une règle particulière (P1 à P5) à la fois, pour tous les agents concernés.
 * Le validateur coche les agents qu'il tranche, saisit pour chacun la valeur et, au besoin, un motif
 * propre, confirme, et chaque agent reçoit son propre arbitrage scellé. La grille s'exporte en
 * classeur et se relit une fois remplie : la relecture ne fait que remplir la grille.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\rule_arbitration_import_form;
use mod_ose\local\department_manager;
use mod_ose\local\import\table_reader;
use mod_ose\local\output\xlsx_stream;
use mod_ose\local\prefill\proposals;
use mod_ose\local\verification\rule_arbitration;
use mod_ose\local\verification\verification_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$kind = optional_param('kind', proposals::P1, PARAM_ALPHANUM);
$deptid = optional_param('deptid', 0, PARAM_INT);
$step = optional_param('step', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$download = optional_param('download', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:verify', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$kind = in_array($kind, proposals::KINDS, true) ? $kind : proposals::P1;
$depts = department_manager::menu((int) $campaign->id);
$deptid = isset($depts[$deptid]) ? $deptid : 0;
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/arbitrate_rule.php', $base + ['kind' => $kind, 'deptid' => $deptid]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('rulebatch', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

$writable = verification_manager::writable($campaign);
$rows = rule_arbitration::rows($campaign, $kind, $deptid);
$input = [];
$errors = [];
$commonreason = '';
$entries = [];
$batchkind = $writable && in_array($kind, rule_arbitration::BATCH_KINDS, true);

if ($download) {
    // Classeur de la grille, écrit en flux ; il se remplit hors ligne puis se relit ici.
    $path = make_request_directory() . '/arbitrage.xlsx';
    $xlsx = new xlsx_stream($path);
    rule_arbitration::export($xlsx, $rows, $kind);
    $xlsx->close();
    send_temp_file($path, clean_filename(get_string('rulebatchfile', 'mod_ose', (object) [
        'campaign' => format_string($campaign->label), 'rule' => strtoupper($kind)])) . '.xlsx');
}

$importform = null;
$imported = null;
if ($batchkind && $action === 'import') {
    $importform = new rule_arbitration_import_form(new moodle_url($pageurl, ['action' => 'import']));
    $importform->set_data($base + ['kind' => $kind, 'deptid' => $deptid, 'action' => 'import']);
    if ($importform->is_cancelled()) {
        redirect($pageurl);
    }
    if ($data = $importform->get_data()) {
        $pasted = trim((string) ($data->pasted ?? ''));
        try {
            if ($pasted !== '') {
                $table = table_reader::read_text($pasted);
            } else {
                $filename = (string) $importform->get_new_filename('importfile');
                $path = make_request_directory() . '/' . clean_filename($filename);
                $importform->save_file('importfile', $path, true);
                $table = table_reader::read_file($path, $filename);
            }
            $imported = rule_arbitration::import($table, $rows);
        } catch (moodle_exception $e) {
            $imported = ['input' => [], 'errors' => [], 'problems' => [$e->getMessage()], 'count' => 0];
        }
        $input = $imported['input'];
        $errors = $imported['errors'];
        $importform = null;
    }
}
if ($step !== '' && $batchkind) {
    require_sesskey();
    // Lignes cochées : line[<proposition>_<ligne>], regroupées par proposition.
    $lines = [];
    foreach (optional_param_array('line', [], PARAM_BOOL) as $key => $checked) {
        // Ligne en vérification (numéro) ou séance signalée P4 (clé « s » + empreinte).
        if ($checked && preg_match('/^([pa]\d+)_(\d+|s[0-9a-f]{12})$/', (string) $key, $match)) {
            $lines[$match[1]][ctype_digit($match[2]) ? (int) $match[2] : $match[2]] = 1;
        }
    }
    $input = [
        'selected' => optional_param_array('selected', [], PARAM_BOOL),
        'value' => optional_param_array('value', [], PARAM_RAW_TRIMMED),
        'reason' => optional_param_array('reason', [], PARAM_TEXT),
        'target' => optional_param_array('target', [], PARAM_TEXT),
        'seen' => optional_param_array('seen', [], PARAM_INT),
        'lines' => $lines,
    ];
    $commonreason = optional_param('commonreason', '', PARAM_TEXT);
    [$entries, $errors] = rule_arbitration::prepare($rows, $kind, $input, $commonreason);
    if (!$entries && !$errors) {
        $errors[0] = get_string('rulebatchnone', 'mod_ose');
    }
    if ($step === 'record' && !$errors) {
        [$recorded, $failures] = rule_arbitration::record($campaign, $kind, $entries, $commonreason, (int) $USER->id);
        $message = get_string('rulebatchrecorded', 'mod_ose', array_sum(array_map('count', $recorded)));
        foreach ($failures as $proposalid => $failure) {
            $agent = $rows[$proposalid]->agent;
            $message .= html_writer::empty_tag('br') . s(trim($agent->lastname . ' ' . $agent->firstname)) . ' : ' . s($failure);
        }
        redirect(
            $pageurl,
            $message,
            null,
            $failures ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

echo ose_page_header($cm, $context, get_string('rulebatchof', 'mod_ose', get_string('prefillkind_' . $kind, 'mod_ose')));
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/ose/verification.php', $base),
    get_string('verifbacktohome', 'mod_ose')
), 'mb-2');

if ($step === 'preview' && $entries && !$errors) {
    // Confirmation : ce qui va être enregistré, agent par agent ; la saisie repasse en champs cachés.
    $hidden = $pageurl->params() + ['sesskey' => sesskey(), 'step' => 'record', 'commonreason' => $commonreason];
    $list = [];
    foreach ($entries as $proposalid => $entry) {
        $row = $rows[$proposalid];
        $hidden['selected[' . $proposalid . ']'] = 1;
        $hidden['seen[' . $proposalid . ']'] = $row->seen;
        $hidden['value[' . $proposalid . ']'] = $input['value'][$proposalid] ?? '';
        $hidden['reason[' . $proposalid . ']'] = $input['reason'][$proposalid] ?? '';
        if ($kind === proposals::P3) {
            $hidden['target[' . $proposalid . ']'] = $entry->target;
        }
        foreach ($entry->lines as $lineid) {
            $hidden['line[' . $proposalid . '_' . $lineid . ']'] = 1;
        }
        $list[] = ['agent' => trim($row->agent->lastname . ' ' . $row->agent->firstname), 'value' => $entry->value,
            'linecount' => count($entry->lines), 'reason' => $entry->reason,
            'replaces' => implode(', ', array_map(static function ($arbitration): string {
                return (string) $arbitration->ref;
            }, $row->arbitrations))];
    }
    echo $OUTPUT->render_from_template('mod_ose/rule_arbitration_confirm', [
        'message' => get_string('rulebatchconfirm', 'mod_ose', (object) ['count' => count($entries),
            'rule' => get_string('prefillkind_' . $kind, 'mod_ose')]),
        'actionurl' => $pageurl->out_omit_querystring(),
        'hidden' => \mod_ose\output\rule_arbitration::hidden($hidden),
        'hasvalue' => in_array($kind, rule_arbitration::WITH_VALUE, true),
        'valueheader' => in_array($kind, rule_arbitration::WITH_VALUE, true)
            ? get_string('rulebatchvalue_' . $kind, 'mod_ose') : '',
        'entries' => $list,
        'cancelurl' => $pageurl->out(false),
    ]);
    echo $OUTPUT->footer();
    die();
}

// Une règle par onglet, avec le nombre d'agents concernés.
$counts = rule_arbitration::counts($campaign);
$tabs = [];
foreach (proposals::KINDS as $name) {
    $tabs[] = new tabobject($name, new moodle_url($pageurl, ['kind' => $name]), get_string('prefillkind_' . $name, 'mod_ose')
        . ' (' . $counts[$name] . ')');
}
echo $OUTPUT->tabtree($tabs, $kind);
if ($importform) {
    echo $OUTPUT->heading(get_string('rulebatchimport', 'mod_ose'), 3);
    echo $OUTPUT->notification(get_string('rulebatchimport_help', 'mod_ose'), 'info', false);
    $importform->display();
    echo $OUTPUT->footer();
    die();
}
$intro = get_string($kind === proposals::P5 ? 'rulebatchintro_p5' : 'rulebatchintro', 'mod_ose');
if (in_array($kind, [proposals::P2, proposals::P4], true)) {
    $intro .= ' ' . get_string('rulebatchhint_' . $kind, 'mod_ose');
}
echo $OUTPUT->notification($intro, 'info', false);
if (!$writable) {
    echo $OUTPUT->notification(get_string('verifnotopen', 'mod_ose', ose_state_label($campaign->state)), 'info');
}
if ($depts) {
    echo $OUTPUT->single_select(
        new moodle_url($pageurl, ['deptid' => null]),
        'deptid',
        [0 => get_string('all')] + $depts,
        $deptid,
        null,
        null,
        ['label' => get_string('department', 'mod_ose')]
    );
}
if ($rows) {
    $links = [get_string('rulebatchexport', 'mod_ose') => new moodle_url($pageurl, ['download' => 1])];
    if ($batchkind) {
        $links[get_string('rulebatchimport', 'mod_ose')] = new moodle_url($pageurl, ['action' => 'import']);
    }
    echo html_writer::div(ose_render_actions($links, 'btn btn-secondary mr-1 mb-1'), 'mb-3');
}
if ($imported) {
    // Classeur relu : la grille est remplie, rien n'est encore écrit.
    $message = get_string('rulebatchimported', 'mod_ose', $imported['count']);
    if ($imported['problems']) {
        $message .= html_writer::alist(array_map('s', $imported['problems']));
    }
    echo $OUTPUT->notification($message, $imported['problems'] || $imported['errors'] ? 'warning' : 'info', false);
}
if (isset($errors[0])) {
    echo $OUTPUT->notification($errors[0], 'error');
    unset($errors[0]);
} else if ($errors) {
    echo $OUTPUT->notification(get_string('rulebatcherrors', 'mod_ose', count($errors)), 'error');
}
if (!$rows) {
    echo $OUTPUT->notification(get_string('rulebatchempty', 'mod_ose'), 'info', false);
} else {
    echo $OUTPUT->render(new \mod_ose\output\rule_arbitration(
        $kind,
        $rows,
        $input,
        $errors,
        $commonreason,
        $pageurl,
        $base,
        $writable
    ));
}
echo $OUTPUT->footer();
