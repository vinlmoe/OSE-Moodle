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
 * Tableau CNECA d'un enseignant-chercheur : tableau de la campagne, rappel de l'année
 * précédente, édition conforme (PDF avec code de vérification), éditions passées, version
 * imprimable et, pour le validateur, ventilation ligne à ligne avec correction.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\output\bilan;
use mod_ose\local\output\cneca;
use mod_ose\local\output\individual;
use mod_ose\local\output\individual_view;
use mod_ose\local\prefill\settings;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$format = optional_param('format', '', PARAM_ALPHA);
$issue = optional_param('issue', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = $agentid ? $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id])
    : agent_manager::get_for_user((int) $campaign->id, (int) $USER->id);

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/cneca.php', $base + ($agentid ? ['agentid' => $agentid] : []));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('cneca', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

// Mêmes droits que l'OSE individuel : l'agent ne voit que le sien, une fois mis à disposition.
if (!$agent || !individual::can_view($context, $agent, (int) $USER->id)) {
    if ($agent && individual::is_own($agent, (int) $USER->id)) {
        echo ose_page_header($cm, $context, get_string('cneca', 'mod_ose'));
        echo $OUTPUT->notification(get_string('individualnotyet', 'mod_ose'), 'info');
        echo $OUTPUT->footer();
        die();
    }
    throw new required_capability_exception($context, 'mod/ose:verify', 'nopermissions', '');
}
$settings = settings::of_record((int) $campaign->id);
if (!cneca::applies($settings, $agent)) {
    throw new moodle_exception('error:cnecanotapplicable', 'mod_ose', new moodle_url(
        '/mod/ose/individual.php',
        $base + ['agentid' => $agent->id]
    ));
}
$own = individual::is_own($agent, (int) $USER->id);
$verifier = has_capability('mod/ose:verify', $context);
// Le responsable de département lit le tableau ; seuls l'agent, le validateur et la direction en émettent une édition certifiée.
$canissue = individual::can_issue($context, $agent, (int) $USER->id);
$table = cneca::for_agent($agent);
if (!$own) {
    \mod_ose\local\verification\verification_manager::trigger(
        \mod_ose\event\individual_viewed::class,
        $campaign,
        (int) $agent->id,
        (int) $agent->id
    );
}
$name = trim($agent->lastname . ' ' . $agent->firstname);

if ($issue) {
    if (!$canissue) {
        throw new required_capability_exception($context, 'mod/ose:verify', 'nopermissions', '');
    }
    if (!data_submitted() || !confirm_sesskey()) {
        throw new moodle_exception('invalidsesskey', 'error');
    }
    $edition = cneca::issue($campaign, $agent, (int) $USER->id);
    redirect(moodle_url::make_pluginfile_url(
        $context->id,
        'mod_ose',
        cneca::AREA,
        $edition->id,
        '/',
        cneca::filename($campaign, $agent),
        true
    ));
}
if ($format === 'pdf') {
    // Aperçu sans code de vérification, filigrané « aperçu ».
    $pdf = new \mod_ose\pdf\cneca_pdf($campaign, $agent, $table);
    $pdf->send(cneca::filename($campaign, $agent));
    die();
}
if ($format === 'png' && class_exists('Imagick')) {
    // Image produite à partir du PDF de l'aperçu.
    $pdf = new \mod_ose\pdf\cneca_pdf($campaign, $agent, $table);
    $image = new Imagick();
    $image->setResolution(150, 150);
    $image->readImageBlob($pdf->render_string());
    $image->setIteratorIndex(0);
    $image->setImageFormat('png');
    send_file($image->getImageBlob(), preg_replace('/\.pdf$/', '.png', cneca::filename($campaign, $agent)), 0, 0, true, true);
    die();
}
$title = get_string('cnecapdftitle', 'mod_ose', format_string($campaign->label));
$template = \mod_ose\local\output\cneca::template($table, $title);
if ($format === 'print') {
    // Gabarit HTML imprimable : le navigateur l'imprime ou l'enregistre en image.
    $PAGE->set_pagelayout('embedded');
    $PAGE->add_body_class('ose-page');
    echo $OUTPUT->header();
    echo html_writer::tag('h2', s($title));
    $dept = $agent->deptid ? (string) $DB->get_field('ose_dept', 'name', ['id' => $agent->deptid]) : '';
    echo html_writer::tag('p', html_writer::tag('strong', s($name)) . ($dept !== '' ? ' — ' . s($dept) : ''));
    echo html_writer::tag('p', get_string('cnecaissuedon', 'mod_ose', userdate(time(), get_string('strftimedate', 'langconfig'))));
    $template['caption'] = '';
    echo $OUTPUT->render_from_template('mod_ose/cneca_table', $template);
    echo html_writer::tag('p', get_string('cnecaconform', 'mod_ose', format_string($campaign->label)), ['class' => 'font-italic']);
    echo html_writer::tag('p', get_string('cnecaprintnote', 'mod_ose'), ['class' => 'text-muted small d-print-none']);
    echo $OUTPUT->footer();
    die();
}

$heading = get_string('cnecaof', 'mod_ose', s($name));
echo ose_page_header($cm, $context, $heading);
echo html_writer::div($OUTPUT->single_button(
    new moodle_url('/mod/ose/individual.php', $base + ($own ? [] : ['agentid' => $agent->id])),
    get_string('individual', 'mod_ose'),
    'get'
), 'mb-2');

echo $OUTPUT->render_from_template('mod_ose/cneca_table', $template);

// Éditer, aperçu, image.
$buttons = [];
if ($canissue) {
    $buttons[] = $OUTPUT->single_button(
        new moodle_url($pageurl, ['issue' => 1]),
        get_string('cnecaissue', 'mod_ose'),
        'post',
        ['type' => single_button::BUTTON_PRIMARY]
    );
}
$buttons[] = $OUTPUT->single_button(new moodle_url($pageurl, ['format' => 'pdf']), get_string('cnecapreviewpdf', 'mod_ose'), 'get');
if (class_exists('Imagick')) {
    $buttons[] = $OUTPUT->single_button(new moodle_url($pageurl, ['format' => 'png']), get_string('cnecaimage', 'mod_ose'), 'get');
}
$buttons[] = $OUTPUT->single_button(new moodle_url($pageurl, ['format' => 'print']), get_string('cnecaprint', 'mod_ose'), 'get');
echo html_writer::div(implode('', $buttons), 'd-flex flex-wrap mt-2 mb-2');
if ($canissue) {
    echo html_writer::tag('p', get_string('cnecaissuehelp', 'mod_ose'), ['class' => 'text-muted']);
}
if (!class_exists('Imagick')) {
    echo $OUTPUT->notification(get_string('cnecanoimage', 'mod_ose'), 'info');
}

// Éditions passées.
$params = ['campaignid' => $campaign->id, 'agentid' => $agent->id];
$editions = $DB->get_records('ose_cneca_edition', $params, 'timecreated DESC, id DESC');
if ($editions) {
    echo $OUTPUT->heading(get_string('cnecaeditions', 'mod_ose'), 3);
    $hash = cneca::hash($table);
    $rows = new html_table();
    $rows->attributes['class'] = 'generaltable';
    $rows->head = [get_string('date'), get_string('cnecacode', 'mod_ose'), get_string('status'),
        get_string('exportfile', 'mod_ose')];
    foreach ($editions as $edition) {
        $conform = hash_equals((string) $edition->hash, $hash);
        $rows->data[] = [
            userdate($edition->timecreated, get_string('strftimedatetimeshort')),
            html_writer::link(cneca::check_url($edition), s($edition->token)),
            ose_render_status_badge(
                get_string($conform ? 'cnecacheck_conform' : 'cnecacheck_changed', 'mod_ose'),
                $conform ? 'badge-success' : 'badge-warning'
            ),
            html_writer::link(moodle_url::make_pluginfile_url(
                $context->id,
                'mod_ose',
                cneca::AREA,
                $edition->id,
                '/',
                cneca::filename($campaign, $agent),
                true
            ), get_string('download')),
        ];
    }
    echo html_writer::div(html_writer::table($rows), 'table-responsive');
}

// Rappel de l'année précédente.
$previous = cneca::previous($campaign, $agent);
if ($previous) {
    echo $OUTPUT->heading(get_string('cnecaprevious', 'mod_ose', format_string($previous['campaign']->label)), 3);
    echo $OUTPUT->render_from_template('mod_ose/cneca_table', \mod_ose\local\output\cneca::template($previous));
}

// Ventilation ligne à ligne, pour le validateur.
if ($verifier) {
    echo $OUTPUT->heading(get_string('cnecalines', 'mod_ose'), 3);
    $rows = new html_table();
    $rows->attributes['class'] = 'generaltable';
    $rows->head = [get_string('verifref', 'mod_ose'), get_string('individualline', 'mod_ose'), get_string('bilaneqtd', 'mod_ose'),
        get_string('cnecaactivity', 'mod_ose'), get_string('cnecacolumn', 'mod_ose'), get_string('actions')];
    $lines = [];
    foreach ($table['output']->retained() as $line) {
        $lines[$line->id] = $line;
    }
    foreach ($table['lines'] as $verifid => [$row, $column, $fixed]) {
        $line = $lines[$verifid];
        $place = s($table['rows'][$row][0]);
        if ($fixed) {
            $place .= ' ' . ose_render_status_badge(get_string('cnecafixed', 'mod_ose'), 'badge-info');
        }
        $rows->data[] = [s($line->ref), s(individual_view::describe($settings, $line)), bilan::format($line->eqtd), $place,
            s($table['columns'][$column] ?? $column),
            html_writer::link(new moodle_url('/mod/ose/cneca_fix.php', $base + ['agentid' => $agent->id, 'verifid' => $verifid,
                'returnurl' => $pageurl->out_as_local_url(false)]), get_string('cnecafix', 'mod_ose'))];
    }
    echo $rows->data ? html_writer::div(html_writer::table($rows), 'table-responsive')
        : html_writer::tag('p', get_string('none'), ['class' => 'text-muted']);
}

echo $OUTPUT->footer();
