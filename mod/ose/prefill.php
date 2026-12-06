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
 * Contrôle du préremplissage : génération, contrôles avant publication, propositions
 * d'arbitrage, synthèse par agent et accès à la publication.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\prefill\controls;
use mod_ose\local\prefill\generator;
use mod_ose\local\prefill\proposals;
use mod_ose\local\prefill\publisher;
use mod_ose\local\prefill\settings;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$sort = optional_param('tsort', 'name', PARAM_ALPHA);
$dir = optional_param('tdir', 'ASC', PARAM_ALPHA) === 'DESC' ? 'DESC' : 'ASC';

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:prefill', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$sort = array_key_exists($sort, controls::SUMMARY_SORTS) ? $sort : 'name';
$baseurl = new moodle_url('/mod/ose/prefill.php', $params);
$pageurl = new moodle_url($baseurl, ['tsort' => $sort, 'tdir' => $dir]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('prefill', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

// Lancer ou relancer la génération recalcule le préremplissage de tous les agents inclus :
// une page de confirmation dit sur combien d'agents, puis la tâche est mise en file par POST.
if ($action === 'generate') {
    $latest = generator::latest((int) $campaign->id);
    $resume = $latest && $latest->state === generator::STATE_FAILED;
    if ($confirm && confirm_sesskey()) {
        if (generator::is_active((int) $campaign->id) && !$resume) {
            redirect($pageurl, get_string('prefillbusy', 'mod_ose'), null, \core\output\notification::NOTIFY_WARNING);
        }
        generator::queue($campaign, (int) $USER->id);
        redirect($pageurl, get_string('prefillqueued', 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $agentcount = $DB->count_records('ose_agent', ['campaignid' => $campaign->id, 'included' => 1]);
    $label = get_string($resume ? 'prefillresume' : 'prefillgenerate', 'mod_ose');
    echo ose_page_header($cm, $context, $label);
    echo $OUTPUT->confirm(
        get_string($resume ? 'prefillresumeconfirm' : 'prefillgenerateconfirm', 'mod_ose', $agentcount),
        new single_button(new moodle_url($pageurl, ['action' => 'generate', 'confirm' => 1]), $label, 'post'),
        new single_button($pageurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, get_string('prefillof', 'mod_ose', format_string($campaign->label)));
echo html_writer::tag('p', get_string('prefill_help', 'mod_ose'));

// Génération : avancement de la dernière.
echo $OUTPUT->heading(get_string('prefillgeneration', 'mod_ose'), 3);
$run = generator::latest((int) $campaign->id);
if (!$run) {
    echo html_writer::tag('p', get_string('prefillnorun', 'mod_ose'));
} else {
    $stages = count((array) json_decode((string) $run->stages, true));
    $a = (object) ['stage' => min((int) $run->stage + 1, max($stages, 1)), 'stages' => $stages,
        'date' => ose_format_date((int) ($run->timefinished ?: $run->timemodified)), 'lines' => (int) $run->linecount,
        'message' => s((string) $run->message)];
    $badges = [
        generator::STATE_QUEUED => 'badge-info',
        generator::STATE_RUNNING => 'badge-info',
        generator::STATE_DONE => 'badge-success',
        generator::STATE_FAILED => 'badge-danger',
    ];
    echo html_writer::tag('p', ose_render_status_badge(get_string('prefillrun_' . $run->state, 'mod_ose'), $badges[$run->state])
        . ' ' . get_string('prefillrundetail_' . $run->state, 'mod_ose', $a), ['class' => 'ose-prefill-run']);
    $skipped = generator::skipped($run);
    if ($skipped) {
        $parts = [];
        foreach ($skipped as $rubric => $count) {
            $parts[] = s($rubric) . ' (' . (int) $count . ')';
        }
        echo $OUTPUT->notification(get_string('prefillskipped', 'mod_ose', implode(', ', $parts)), 'warning', false);
    }
    if (generator::is_active((int) $campaign->id)) {
        echo html_writer::tag('p', html_writer::link($pageurl, get_string('refresh')));
    }
}
if (in_array($campaign->state, generator::CAMPAIGN_STATES, true)) {
    $label = $run && $run->state === generator::STATE_FAILED ? get_string('prefillresume', 'mod_ose')
        : get_string('prefillgenerate', 'mod_ose');
    if (!$run || in_array($run->state, [generator::STATE_DONE, generator::STATE_FAILED], true)) {
        echo $OUTPUT->single_button(
            new moodle_url($pageurl, ['action' => 'generate']),
            $label,
            'get',
            ['type' => single_button::BUTTON_PRIMARY]
        );
    }
} else {
    echo $OUTPUT->notification(get_string('error:prefillstate', 'mod_ose'), 'info');
}

$done = generator::latest_done((int) $campaign->id);
if (!$done) {
    echo $OUTPUT->footer();
    die();
}

// Contrôles avant publication : les bloquants en tête.
$settings = new settings((int) $campaign->id);
$checks = new controls($campaign, $settings);
$all = $checks->all();
echo $OUTPUT->heading(get_string('prefillcontrols', 'mod_ose'), 3);
$badges = [
    controls::STATUS_BLOCKING => ['prefillstatus_blocking', 'badge-danger'],
    controls::STATUS_WARNING => ['prefillstatus_warning', 'badge-warning'],
    controls::STATUS_NONE => ['prefillstatus_none', 'badge-secondary'],
];
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-prefill-controls';
$table->head = [get_string('prefillcontrol', 'mod_ose'), get_string('prefillcases', 'mod_ose'), get_string('status'), ''];
foreach ($all as $control) {
    [$string, $class] = $badges[$control->status];
    $table->data[] = [
        s($control->label),
        $control->count,
        ose_render_status_badge(get_string($string, 'mod_ose'), $class),
        $control->count ? ose_render_actions([get_string('view') => new moodle_url(
            '/mod/ose/prefill_cases.php',
            $params + ['control' => $control->id]
        )]) : '',
    ];
}
echo html_writer::table($table);

// Publication : proposée seulement quand plus rien ne bloque.
$blocking = $checks->blocking();
$published = count(publisher::published_agents((int) $campaign->id));
$included = $DB->count_records('ose_agent', ['campaignid' => $campaign->id, 'included' => 1]);
echo $OUTPUT->heading(get_string('prefillpublication', 'mod_ose'), 3);
echo html_writer::tag('p', get_string('prefillpublishedcount', 'mod_ose', (object) ['published' => $published,
    'agents' => $included]));
if ($blocking) {
    $items = array_map(static function (\stdClass $control): string {
        return s($control->label) . ' (' . $control->count . ')';
    }, $blocking);
    echo $OUTPUT->notification(get_string('prefillblocked', 'mod_ose') . html_writer::alist($items), 'warning');
} else if (in_array($campaign->state, publisher::CAMPAIGN_STATES, true) && $published < $included) {
    echo $OUTPUT->single_button(
        new moodle_url('/mod/ose/prefill_publish.php', $params),
        get_string('prefillpublish', 'mod_ose'),
        'get',
        ['type' => single_button::BUTTON_PRIMARY]
    );
}

// Propositions d'arbitrage en attente, par règle.
echo $OUTPUT->heading(get_string('prefillproposals', 'mod_ose'), 3);
$counts = $DB->get_records_sql_menu("SELECT kind, COUNT(1) FROM {ose_prefill_proposal}
    WHERE campaignid = :campaignid AND state = :pending GROUP BY kind", ['campaignid' => $campaign->id,
    'pending' => proposals::STATE_PENDING]);
$items = [];
foreach (proposals::KINDS as $kind) {
    $items[] = html_writer::link(
        new moodle_url('/mod/ose/prefill_proposals.php', $params + ['kind' => $kind]),
        get_string('prefillkind_' . $kind, 'mod_ose')
    ) . ' : ' . (int) ($counts[$kind] ?? 0);
}
echo html_writer::alist($items);
$links = [get_string('prefillproposalsall', 'mod_ose') => new moodle_url('/mod/ose/prefill_proposals.php', $params)];
// Changements des sources sur les déclarations publiées, en attente des agents.
$pendingchanges = $DB->count_records('ose_line_change', ['campaignid' => $campaign->id,
    'state' => \mod_ose\local\prefill\source_changes::STATE_PENDING]);
$links[get_string('linechanges_count', 'mod_ose', $pendingchanges)] = new moodle_url('/mod/ose/line_changes.php', $params);
if (\mod_ose\local\plan\plan_manager::in_force($campaign)) {
    // Prévisionnel amont validé : comparatif des lignes prévues et préremplies.
    $links[get_string('plancompare', 'mod_ose')] = new moodle_url('/mod/ose/plan_compare.php', $params);
}
echo html_writer::div(ose_render_actions($links, 'btn btn-secondary mr-1 mb-1'), 'mb-3');

// Synthèse par agent et comparaison avec la campagne précédente.
echo $OUTPUT->heading(get_string('prefillsummary', 'mod_ose'), 3);
[$rows, $total] = $checks->summary($page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE, $sort, $dir);
$rubrics = $settings->rubrics();
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-prefill-summary';
$table->head = [ose_sort_header($baseurl, 'name', get_string('agent', 'mod_ose'), $sort, $dir)];
foreach ($rubrics as $rubric) {
    $table->head[] = format_string($rubric['label']);
}
$table->head = array_merge($table->head, [ose_sort_header($baseurl, 'total', get_string('prefilltotal', 'mod_ose'), $sort, $dir),
    get_string('prefillprevious', 'mod_ose'),
    get_string('prefilldiff', 'mod_ose'), '']);
$number = static function (?float $value, string $suffix = ''): string {
    return $value === null ? '–' : format_float($value, 2, true, true) . $suffix;
};
foreach ($rows as $row) {
    $cells = [s($row->name)];
    foreach (array_keys($rubrics) as $rubricid) {
        [$count, $eqtd] = $row->rubrics[$rubricid] ?? [0, 0.0];
        $cells[] = $count ? get_string('prefillcell', 'mod_ose', (object) ['count' => $count,
            'eqtd' => format_float($eqtd, 2, true, true)]) : '';
    }
    $cells[] = $number($row->total);
    $cells[] = $number($row->previous);
    $percent = $row->percent === null ? '' : ' (' . $number($row->percent, ' %') . ')';
    $cells[] = $row->diff === null ? '–' : $number($row->diff) . $percent;
    $cells[] = ose_render_actions([get_string('view') => new moodle_url(
        '/mod/ose/prefill_agent.php',
        $params + ['agentid' => $row->id]
    )]);
    $table->data[] = $cells;
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);

echo $OUTPUT->footer();
