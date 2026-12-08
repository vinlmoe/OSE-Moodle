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
 * Rapprochement de la liste des enseignants et de l'extraction RH (SLE) : lignes du SLE sans
 * agent, avec des propositions ; agents absents du SLE ; doublons de courriel.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\import\preview;
use mod_ose\local\import\sle_importer;
use mod_ose\local\import\teacher_importer;
use mod_ose\local\matching\name_matcher;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$line = optional_param('line', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managehr', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$pageurl = new moodle_url('/mod/ose/agents_reconcile.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('reconciliation', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$import = preview::last_done($campaign->id, 'sle');

// Rattachement d'une ligne du SLE à un agent.
if ($import && $line && $agentid && confirm_sesskey()) {
    sle_importer::attach($campaign, $import, $line, $agentid);
    // Retour à la liste telle qu'elle était affichée (filtres, tri, page).
    redirect(
        ose_get_returnurl($pageurl),
        get_string('reconciliationattached', 'mod_ose'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('reconciliation', 'mod_ose'));
echo html_writer::div(ose_render_actions([
    get_string('agents', 'mod_ose') => new moodle_url('/mod/ose/agents.php', ['id' => $cm->id, 'campaignid' => $campaign->id]),
    get_string('import:sle', 'mod_ose') => new moodle_url('/mod/ose/agents_import.php', ['id' => $cm->id,
        'campaignid' => $campaign->id, 'type' => 'sle']),
], 'btn btn-secondary mr-1 mb-1'), 'mb-3');

$agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id], 'lastname, firstname');
$name = static function (int $agentid) use ($agents): string {
    return isset($agents[$agentid]) ? s($agents[$agentid]->lastname . ' ' . $agents[$agentid]->firstname) : '–';
};

if (!$import) {
    echo $OUTPUT->notification(get_string('reconciliationnone', 'mod_ose'), 'info');
} else {
    $report = (array) json_decode((string) $import->report, true);
    echo html_writer::tag('p', get_string('reconciliationof', 'mod_ose', userdate($import->timemodified)));

    // Présents dans le SLE seulement.
    echo $OUTPUT->heading(get_string('reconciliationsleonly', 'mod_ose', count($report['unmatched'] ?? [])), 3);
    if (!empty($report['unmatched'])) {
        $index = teacher_importer::index_agents($agents);
        // Sans tri demandé, les lignes restent dans l'ordre du fichier.
        $list = new data_list($pageurl, [
            'line' => get_string('importline', 'mod_ose'),
            'slename' => get_string('reconciliationslename', 'mod_ose'),
            'hrid' => get_string('agenthrid', 'mod_ose'),
            'proposals' => ['label' => get_string('reconciliationproposals', 'mod_ose'), 'sortable' => false],
        ], ['caption' => get_string('reconciliationsleonly', 'mod_ose', count($report['unmatched']))]);
        foreach ($report['unmatched'] as $entry) {
            $hrid = (string) ($entry['data']['hrid'] ?? '');
            $list->add($entry, [
                'line' => (int) $entry['line'],
                'slename' => (string) $entry['label'],
                'hrid' => $hrid,
            ], $entry['label'] . ' ' . $hrid);
        }
        $listreturn = $list->returnurl();
        // Les propositions ne sont cherchées que pour les lignes de la page affichée.
        $list->cells(static function (array $entry) use ($index, $name, $pageurl, $listreturn, $OUTPUT): array {
            $links = [];
            foreach (sle_importer::proposals($index['name'], name_matcher::sorted_key($entry['label'])) as $proposal => $distance) {
                $label = get_string('reconciliationattach', 'mod_ose', ['name' => $name($proposal), 'distance' => $distance]);
                $links[] = $OUTPUT->single_button(
                    new moodle_url($pageurl, ['line' => $entry['line'], 'agentid' => $proposal, 'returnurl' => $listreturn]),
                    $label,
                    'post'
                );
            }
            return [
                'line' => (int) $entry['line'],
                'slename' => s($entry['label']),
                'hrid' => s($entry['data']['hrid'] ?? ''),
                'proposals' => $links ? implode(' ', $links) : get_string('reconciliationnoproposal', 'mod_ose'),
            ];
        });
        echo $list->out($OUTPUT);
    } else {
        echo html_writer::tag('p', get_string('reconciliationnothing', 'mod_ose'));
    }

    // Présents dans la liste des enseignants seulement.
    $missing = array_intersect($report['missing'] ?? [], array_keys($agents));
    echo $OUTPUT->heading(get_string('reconciliationlistonly', 'mod_ose', count($missing)), 3);
    if ($missing) {
        echo html_writer::alist(array_map($name, $missing));
    } else {
        echo html_writer::tag('p', get_string('reconciliationnothing', 'mod_ose'));
    }
}

// Doublons : deux fiches pour une même adresse.
$duplicates = agent_manager::duplicates($campaign->id);
echo $OUTPUT->heading(get_string('reconciliationduplicates', 'mod_ose', count($duplicates)), 3);
if ($duplicates) {
    $items = [];
    foreach ($duplicates as $email => $group) {
        $items[] = s($email) . ' : ' . implode(', ', array_map(static function (stdClass $agent): string {
            return s($agent->lastname . ' ' . $agent->firstname);
        }, $group));
    }
    echo html_writer::alist($items);
} else {
    echo html_writer::tag('p', get_string('reconciliationnothing', 'mod_ose'));
}

echo $OUTPUT->footer();
