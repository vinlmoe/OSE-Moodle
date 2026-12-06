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
 * « Courriels » : les textes envoyés par le module (collecte, déclaration, vérification, appels,
 * prévisionnel), personnalisables pour l'instance : chaque courriel propose ses seules variables,
 * refuse à l'enregistrement une variable qu'il ne connaît pas, et s'affiche en aperçu.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\mail_template_form;
use mod_ose\local\notification\mailer;

$id = required_param('id', PARAM_INT);
$type = optional_param('type', '', PARAM_ALPHA);
$reset = optional_param('reset', 0, PARAM_BOOL);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$pageurl = new moodle_url('/mod/ose/notifications.php', ['id' => $cm->id]);
$title = get_string('adminemails', 'mod_ose');
$PAGE->set_url(new moodle_url($pageurl, $type !== '' ? ['type' => $type] : []));
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

if ($type !== '' && !in_array($type, mailer::TEMPLATES, true)) {
    throw new moodle_exception('invalidparameter', 'debug');
}

if ($type !== '' && $reset) {
    $name = get_string('mailtype_' . $type, 'mod_ose');
    if ($confirm && confirm_sesskey()) {
        mailer::reset_template($ose->id, $type);
        redirect($pageurl, get_string('mailreset', 'mod_ose', $name), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->confirm(
        get_string('mailresetconfirm', 'mod_ose', $name),
        new moodle_url($pageurl, ['type' => $type, 'reset' => 1, 'confirm' => 1]),
        $pageurl
    );
    echo $OUTPUT->footer();
    die();
}

if ($type !== '') {
    // Seules les variables de ce courriel sont proposées : celles d'un autre resteraient vides.
    $placeholders = html_writer::alist(array_map(static function (string $name): string {
        return html_writer::tag('code', '{' . $name . '}') . ' : ' . get_string('mailplaceholder_' . $name, 'mod_ose');
    }, mailer::placeholders($type)), ['class' => 'list-unstyled mb-0']);
    $form = new mail_template_form(new moodle_url($pageurl, ['type' => $type]), ['placeholders' => $placeholders,
        'type' => $type]);
    $template = mailer::template($ose->id, $type);
    $form->set_data(['subject' => $template->subject, 'body' => $template->body]);
    if ($form->is_cancelled()) {
        redirect($pageurl);
    }
    if ($data = $form->get_data()) {
        mailer::save_template($ose->id, $type, $data->subject, $data->body);
        redirect(
            $pageurl,
            get_string('mailsaved', 'mod_ose', get_string('mailtype_' . $type, 'mod_ose')),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo ose_page_header($cm, $context, get_string('mailedit', 'mod_ose', get_string('mailtype_' . $type, 'mod_ose')));
    if (optional_param('previewbutton', '', PARAM_RAW) !== '' && confirm_sesskey()) {
        // Aperçu du texte saisi, variables remplacées par des valeurs d'exemple.
        [$subject, $body] = mailer::preview(
            $type,
            optional_param('subject', '', PARAM_TEXT),
            optional_param('body', '', PARAM_TEXT)
        );
        $unknown = mailer::unknown_placeholders($type, $subject . ' ' . $body);
        $html = $OUTPUT->heading(get_string('mailpreview', 'mod_ose'), 3)
            . html_writer::tag('p', html_writer::tag('strong', get_string('mailsubject', 'mod_ose') . ' : ') . s($subject))
            . html_writer::div(text_to_html(s($body), false, false, true));
        if ($unknown) {
            $html .= $OUTPUT->notification(get_string('error:mailplaceholder', 'mod_ose', implode(', ', array_map(
                static function (string $name): string {
                    return '{' . $name . '}';
                },
                $unknown
            ))), 'error', false);
        }
        echo $OUTPUT->box($html, 'generalbox ose-mail-preview');
    }
    $form->display();
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('adminemails_help', 'mod_ose'));

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('mailtype', 'mod_ose'), get_string('mailsubject', 'mod_ose'), get_string('status'),
    get_string('actions')];
foreach (mailer::TEMPLATES as $name) {
    $template = mailer::template($ose->id, $name);
    $actions = [get_string('edit') => new moodle_url($pageurl, ['type' => $name])];
    if ($template->custom) {
        $actions[get_string('mailresetaction', 'mod_ose')] = new moodle_url($pageurl, ['type' => $name, 'reset' => 1]);
    }
    $table->data[] = [
        get_string('mailtype_' . $name, 'mod_ose'),
        s($template->subject),
        ose_render_status_badge(
            get_string($template->custom ? 'mailcustom' : 'maildefault', 'mod_ose'),
            $template->custom ? 'badge-info' : 'badge-secondary'
        ),
        ose_render_actions($actions),
    ];
}
echo html_writer::table($table);

echo $OUTPUT->footer();
