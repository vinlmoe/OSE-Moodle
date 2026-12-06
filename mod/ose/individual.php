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
 * OSE individuel validé : identité, indicateurs, du réalisé au paiement, répartitions, lignes
 * retenues et non comptées, arbitrages, thèses et jurys, formations, expertises, publications,
 * tableau CNECA, réclamations ; export PDF et extrait annuel HTML autonome. L'agent lit le sien une fois mis à disposition ; le
 * validateur et le responsable de département lisent ceux qu'ils suivent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\output\bilan;
use mod_ose\local\output\claim_manager;
use mod_ose\local\output\cneca;
use mod_ose\local\output\individual;
use mod_ose\local\output\individual_view;
use mod_ose\local\output\vocabulary;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$agentid = optional_param('agentid', 0, PARAM_INT);
$format = optional_param('format', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$agent = $agentid ? $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id])
    : agent_manager::get_for_user((int) $campaign->id, (int) $USER->id);

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/individual.php', $base + ($agentid ? ['agentid' => $agentid] : []));
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('individual', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

if (!$agent || !individual::can_view($context, $agent, (int) $USER->id)) {
    if ($agent && individual::is_own($agent, (int) $USER->id)) {
        echo ose_page_header($cm, $context, get_string('individual', 'mod_ose'));
        echo $OUTPUT->notification(get_string('individualnotyet', 'mod_ose'), 'info');
        echo $OUTPUT->footer();
        die();
    }
    throw new required_capability_exception($context, 'mod/ose:verify', 'nopermissions', '');
}
$own = individual::is_own($agent, (int) $USER->id);
// Le responsable de département ne lit pas les rubriques que le paramétrage lui rend confidentielles.
// Ni les arbitrages de congé ou de surcharge, réservés à qui lit les données d'absence.
$view = individual_view::build(
    $campaign,
    $agent,
    individual::hidden($context, $agent, (int) $USER->id),
    \mod_ose\local\agent_manager::can_view_sensitive($context, $agent, (int) $USER->id)
);
// Seuls l'agent, le validateur et la direction émettent une édition certifiée du tableau CNECA.
$canissue = individual::can_issue($context, $agent, (int) $USER->id);
if (!$own) {
    \mod_ose\local\verification\verification_manager::trigger(
        \mod_ose\event\individual_viewed::class,
        $campaign,
        (int) $agent->id,
        (int) $agent->id
    );
}
if ($format === 'html') {
    // Extrait annuel autonome : une fois l'OSE mis à disposition, son tableau CNECA est une
    // édition conforme (créée au besoin par qui peut en émettre, une seule par version des chiffres).
    // L'édition s'émet par un envoi en POST ; un simple lien (GET) ne lit que l'édition existante.
    $issuer = $canissue && data_submitted() && confirm_sesskey() ? (int) $USER->id : 0;
    $html = \mod_ose\local\output\annual_extract::render($campaign, $agent, $view, $issuer);
    send_file($html, \mod_ose\local\output\annual_extract::filename($campaign, $agent), 0, 0, true, true, 'text/html');
    die();
}
if ($format === 'pdf') {
    $pdf = new \mod_ose\pdf\ose_pdf($view);
    $pdf->send(clean_filename(get_string('individualfilename', 'mod_ose', (object) ['campaign' => $campaign->label,
        'name' => trim($agent->lastname . ' ' . $agent->firstname)])) . '.pdf');
    die();
}

/**
 * Graphique doublé du tableau de ses valeurs.
 *
 * @param string $title Titre.
 * @param array $values Libellé => decimal.
 * @param bool $horizontal Barres horizontales.
 * @return string HTML
 */
function ose_individual_chart(string $title, array $values, bool $horizontal = false): string {
    global $OUTPUT;

    if (!$values) {
        return html_writer::tag('p', get_string('none'), ['class' => 'text-muted']);
    }
    $labels = array_map('strval', array_keys($values));
    $numbers = array_map(static function ($value): float {
        return round($value->to_float(), 2);
    }, array_values($values));
    $chart = new \core\chart_bar();
    $chart->set_title($title);
    $chart->set_horizontal($horizontal);
    $chart->add_series(new \core\chart_series(get_string('bilaneqtd', 'mod_ose'), $numbers));
    $chart->set_labels($labels);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = ['', get_string('bilaneqtd', 'mod_ose')];
    foreach ($values as $label => $value) {
        $table->data[] = [s((string) $label), bilan::format($value)];
    }
    return html_writer::div($OUTPUT->render($chart), 'ose-chart') . html_writer::div(
        html_writer::table($table),
        'table-responsive'
    );
}

$heading = $own ? get_string('individualmine', 'mod_ose', format_string($campaign->label))
    : get_string('individualof', 'mod_ose', s($view->name));
echo ose_page_header($cm, $context, $heading);

// Identité et actions.
$identity = [html_writer::tag('strong', s($view->name))];
foreach ([$view->department, $view->status] as $value) {
    if ($value !== '') {
        $identity[] = s($value);
    }
}
if ($view->januaryentry) {
    $identity[] = ose_render_status_badge(get_string('individualjanuaryentry', 'mod_ose'), 'badge-info');
}
echo html_writer::tag('p', implode(' · ', $identity));
if ($view->published) {
    $appealstatus = claim_manager::status($agent);
    $duedate = userdate((int) $view->published->claimdue, get_string('strftimedate', 'langconfig'));
    if ($appealstatus === claim_manager::STATUS_FINAL) {
        // Délai échu : l'OSE est définitif, aucun retour possible.
        $due = ose_render_status_badge(get_string('appealstatus_final', 'mod_ose'), 'badge-dark') . ' '
            . get_string('individualfinalsince', 'mod_ose', $duedate);
    } else if ($appealstatus === claim_manager::STATUS_WINDOW && $view->published->claimdue) {
        $due = get_string('individualclaimdue', 'mod_ose', $duedate);
    } else {
        $due = ose_render_status_badge(
            get_string('appealstatus_' . $appealstatus, 'mod_ose'),
            claim_manager::STATUS_BADGES[$appealstatus]
        );
    }
    echo html_writer::tag(
        'p',
        get_string(
            'individualpublishedon',
            'mod_ose',
            userdate($view->published->timepublished, get_string('strftimedate', 'langconfig'))
        ) . ' ' . $due,
        ['class' => 'text-muted']
    );
} else {
    echo $OUTPUT->notification(get_string('individualnotpublished', 'mod_ose'), 'info');
}
if ($view->masked) {
    echo $OUTPUT->notification(get_string('individualconfidential', 'mod_ose'), 'info', false);
}
// Le PDF est un lien : il se télécharge, s'ouvre dans un onglet ou s'enregistre sous.
$pdfurl = new moodle_url($pageurl, ['format' => 'pdf']);
$buttons = [html_writer::link($pdfurl, get_string('individualpdf', 'mod_ose'), ['class' => 'btn btn-secondary mr-1 mb-1']),
    $canissue ? $OUTPUT->single_button(
        new moodle_url($pageurl, ['format' => 'html']),
        get_string('extractdownload', 'mod_ose'),
        'post',
        ['class' => 'd-inline-block mr-1 mb-1']
    ) : html_writer::link(
        new moodle_url($pageurl, ['format' => 'html']),
        get_string('extractdownload', 'mod_ose'),
        ['class' => 'btn btn-secondary mr-1 mb-1']
    )];
if ($view->cneca) {
    $buttons[] = $OUTPUT->single_button(
        new moodle_url('/mod/ose/cneca.php', $base + ['agentid' => $agent->id]),
        get_string('cneca', 'mod_ose'),
        'get'
    );
}
if ($own && claim_manager::can_open($agent)) {
    $buttons[] = $OUTPUT->single_button(new moodle_url('/mod/ose/claim.php', $base), get_string('claimopen', 'mod_ose'), 'get');
}
echo html_writer::div(implode('', $buttons), 'd-flex flex-wrap mb-3');

// Indicateurs en tête.
$cards = '';
foreach ($view->cards as $key => [$label, $value, $detail]) {
    $cards .= html_writer::div(html_writer::div(
        html_writer::tag('h3', s($label), ['class' => 'h6 card-title text-muted']) .
        html_writer::div(s($value), 'h3 mb-1 ose-figure', ['data-figure' => 'card:' . $key]) .
        ($detail !== '' ? html_writer::div(s($detail), 'small text-muted') : ''),
        'card-body'
    ), 'card ose-card mr-2 mb-2');
}
echo html_writer::div($cards, 'd-flex flex-wrap mb-3 ose-cards');

// Du réalisé au paiement.
echo $OUTPUT->heading(get_string('individualtopayment', 'mod_ose'), 3);
$chart = new \core\chart_bar();
$chart->set_stacked(true);
$chart->set_horizontal(true);
$chart->set_labels([get_string('individualretained', 'mod_ose')]);
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = ['', get_string('bilaneqtd', 'mod_ose')];
foreach ($view->bar as $key => [$label, $decimal, $value]) {
    $chart->add_series(new \core\chart_series($label, [round($decimal->to_float(), 2)]));
    $table->data[] = [s($label), html_writer::span(s($value), 'ose-figure', ['data-figure' => 'bar:' . $key])];
}
echo html_writer::div($OUTPUT->render($chart), 'ose-chart');
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo $OUTPUT->heading(get_string('individualcalculation', 'mod_ose'), 4);
$table = new html_table();
$table->attributes['class'] = 'generaltable';
foreach ($view->calculation as $key => [$label, $value]) {
    $table->data[] = [s($label), html_writer::span(s($value), 'ose-figure', ['data-figure' => 'calc:' . $key])];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');

// Répartitions.
echo $OUTPUT->heading(get_string('individualbreakdowns', 'mod_ose'), 3);
foreach (['nature' => true, 'type' => true, 'month' => false] as $key => $horizontal) {
    echo $OUTPUT->heading(get_string('individualby_' . $key, 'mod_ose'), 4);
    echo ose_individual_chart(get_string('individualby_' . $key, 'mod_ose'), $view->breakdowns[$key], $horizontal);
}
echo $OUTPUT->heading(get_string('individualby_module', 'mod_ose'), 4);
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('bilanmodule', 'mod_ose'), get_string('bilanhours', 'mod_ose'), get_string('bilaneqtd', 'mod_ose')];
foreach ($view->breakdowns['module'] as $module => [$hours, $eqtd]) {
    $table->data[] = [s($module), bilan::format($hours), bilan::format($eqtd)];
}
echo $table->data ? html_writer::div(html_writer::table($table), 'table-responsive')
    : html_writer::tag('p', get_string('none'), ['class' => 'text-muted']);

// Lignes retenues par activité.
echo $OUTPUT->heading(get_string('individuallines', 'mod_ose'), 3);
foreach ($view->activities as $activity => $lines) {
    echo $OUTPUT->heading(s($activity), 4);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('verifref', 'mod_ose'), get_string('individualline', 'mod_ose'), get_string('status'),
        get_string('bilaneqtd', 'mod_ose'), get_string('individualpaid', 'mod_ose')];
    foreach ($lines as [$ref, $description, $status, $badge, $eqtd, $paid]) {
        $table->data[] = [s($ref), s($description), ose_render_status_badge($status, $badge), $eqtd,
            $paid ? get_string('yes') : get_string('no')];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}

// Déclarations non comptées.
echo $OUTPUT->heading(get_string('individualnotcounted', 'mod_ose'), 3);
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('verifref', 'mod_ose'), get_string('individualline', 'mod_ose'),
    get_string('individualreason', 'mod_ose'), get_string('individualvalidatorcomment', 'mod_ose')];
foreach ($view->notcounted as [$ref, $description, $reason, $comment]) {
    $table->data[] = [s($ref), s($description), ose_render_status_badge($reason, 'badge-secondary'), s($comment)];
}
echo $table->data ? html_writer::div(html_writer::table($table), 'table-responsive')
    : html_writer::tag('p', get_string('none'), ['class' => 'text-muted']);

/**
 * Tableau simple ou mention « aucun ».
 *
 * @param array $head En-têtes.
 * @param array $rows Lignes (textes).
 * @return string HTML
 */
function ose_individual_table(array $head, array $rows): string {
    if (!$rows) {
        return html_writer::tag('p', get_string('none'), ['class' => 'text-muted']);
    }
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = array_map('s', $head);
    foreach ($rows as $row) {
        $table->data[] = array_map(static function ($cell): string {
            return s((string) $cell);
        }, array_values($row));
    }
    return html_writer::div(html_writer::table($table), 'table-responsive');
}

echo $OUTPUT->heading(get_string('individualarbitrations', 'mod_ose'), 3);
echo ose_individual_table([get_string('verifref', 'mod_ose'), get_string('arbitrationtype', 'mod_ose'),
    get_string('bilaneqtd', 'mod_ose'), get_string('verifreason', 'mod_ose'), get_string('date')], $view->arbitrations);
echo $OUTPUT->heading(get_string('individualtheses', 'mod_ose'), 3);
echo ose_individual_table(
    [get_string('campaign', 'mod_ose'), get_string('individualrole', 'mod_ose'),
    get_string('individualstudent', 'mod_ose'), get_string('bilantitle', 'mod_ose'), get_string('bilaneqtd', 'mod_ose')],
    $view->theses
);
if (!$view->hidden['trainings']) {
    echo $OUTPUT->heading(get_string('individualtrainings', 'mod_ose'), 3);
    echo ose_individual_table($view->trainings['head'], $view->trainings['rows']);
    echo $OUTPUT->heading(get_string('individualmandatory', 'mod_ose'), 4);
    $rows = [];
    foreach ($view->mandatory as $label => $done) {
        $rows[] = [$label, $done ? get_string('yes') : get_string('no')];
    }
    echo ose_individual_table(['', get_string('individualdone', 'mod_ose')], $rows);
}
if (!$view->hidden['expertises']) {
    echo $OUTPUT->heading(get_string('individualexpertises', 'mod_ose'), 3);
    echo ose_individual_table($view->expertises['head'], $view->expertises['rows']);
}

// Publications.
if (!$view->hidden['publications']) {
    echo $OUTPUT->heading(get_string('individualpublications', 'mod_ose'), 3);
    $rows = [];
    foreach ($view->publications['declared'] as $publication) {
        $rows[] = [$publication->reference, $publication->year, $publication->hal !== '' ? $publication->hal
            : get_string('individualnothal', 'mod_ose')];
    }
    echo ose_individual_table([get_string('individualreference', 'mod_ose'), get_string('individualyear', 'mod_ose'),
        get_string('individualinhal', 'mod_ose')], $rows);
    echo $OUTPUT->heading(get_string('individualhalnotdeclared', 'mod_ose'), 4);
    if ($view->publications['hal']) {
        echo html_writer::tag('p', get_string('individualhalpropose', 'mod_ose'), ['class' => 'text-muted']);
    }
    $rows = [];
    foreach ($view->publications['hal'] as $doc) {
        $rows[] = [$doc->title, $doc->year, $doc->doctype, $doc->position];
    }
    echo ose_individual_table([get_string('bilantitle', 'mod_ose'), get_string('individualyear', 'mod_ose'),
        get_string('individualdoctype', 'mod_ose'), get_string('individualposition', 'mod_ose')], $rows);
}

// Tableau CNECA.
if ($view->cneca) {
    echo $OUTPUT->heading(get_string('cneca', 'mod_ose'), 3);
    echo $OUTPUT->render_from_template('mod_ose/cneca_table', \mod_ose\local\output\cneca::template($view->cneca));
}

// Réclamations.
// Les appels ne se montrent qu'à l'agent et à ceux qui les instruisent (voir claim.php).
$claims = claim_manager::can_write($context, $agent, (int) $USER->id)
    ? claim_manager::list((int) $campaign->id, '', (int) $agent->id) : [];
if ($claims) {
    echo $OUTPUT->heading(get_string('claims', 'mod_ose'), 3);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('date'), get_string('status'), get_string('actions')];
    foreach ($claims as $claim) {
        $table->data[] = [userdate($claim->timecreated, get_string('strftimedatetimeshort')),
            ose_render_status_badge(get_string('claimstate_' . $claim->state, 'mod_ose'), claim_manager::BADGES[$claim->state]),
            html_writer::link(
                new moodle_url('/mod/ose/claim.php', $base + ['claimid' => $claim->id]),
                get_string('claimthread', 'mod_ose')
            )];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}

echo $OUTPUT->footer();
