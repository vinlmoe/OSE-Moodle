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
 * Vérification publique d'un tableau CNECA édité, sans compte : à partir du code imprimé sur le
 * tableau, la page ne montre que le nom, la campagne, la date d'édition et « conforme » ou
 * « modifié depuis l'édition ». Un code inconnu ne révèle rien.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Page publique : aucune connexion n'est demandée.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require(__DIR__ . '/../../config.php');

use mod_ose\local\output\cneca;

$code = optional_param('code', '', PARAM_ALPHANUM);

$PAGE->set_url(new moodle_url('/mod/ose/cneca_check.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('popup');
$PAGE->set_title(get_string('cnecacheck', 'mod_ose'));
$PAGE->set_heading(get_string('cnecacheck', 'mod_ose'));

$result = $code !== '' ? cneca::check($code) : null;

$PAGE->add_body_class('ose-page');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('cnecacheck', 'mod_ose'));
$form = html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out_omit_querystring(),
    'class' => 'form-inline mb-3']);
$form .= html_writer::label(get_string('cnecacode', 'mod_ose'), 'ose-cneca-code', false, ['class' => 'mr-2']);
$form .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'code', 'id' => 'ose-cneca-code', 'value' => s($code),
    'class' => 'form-control mr-2', 'size' => 34, 'autocomplete' => 'off']);
$form .= html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
    'value' => get_string('cnecacheckbutton', 'mod_ose')]);
$form .= html_writer::end_tag('form');
echo $form;

if ($code !== '' && !$result) {
    echo $OUTPUT->notification(get_string('cnecacheck_unknown', 'mod_ose'), 'warning');
} else if ($result) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->data = [
        [get_string('fullname'), s($result->name)],
        [get_string('campaign', 'mod_ose'), s($result->campaign)],
        [get_string('cnecaissuedate', 'mod_ose'), userdate($result->timecreated, get_string('strftimedate', 'langconfig'))],
        [get_string('status'), html_writer::span(get_string(
            $result->conform ? 'cnecacheck_conform' : 'cnecacheck_changed',
            'mod_ose'
        ), 'badge ' . ($result->conform ? 'badge-success' : 'badge-warning'), ['data-check' => $result->conform
            ? 'conform' : 'changed'])],
    ];
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}
echo $OUTPUT->footer();
