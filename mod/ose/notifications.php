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
 * « Courriels » : les textes envoyés aux déposants (ouverture de la collecte, rappel, rejet,
 * acceptation), personnalisables pour l'instance.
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
$returnurl = ose_get_returnurl($pageurl);
$back = ['returnurl' => $returnurl->out_as_local_url(false)];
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
        redirect($returnurl, get_string('mailreset', 'mod_ose', $name), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->confirm(
        get_string('mailresetconfirm', 'mod_ose', $name),
        new moodle_url($pageurl, ['type' => $type, 'reset' => 1, 'confirm' => 1] + $back),
        $returnurl
    );
    echo $OUTPUT->footer();
    die();
}

if ($type !== '') {
    $placeholders = implode(', ', array_map(static function (string $name): string {
        return '{' . $name . '} : ' . get_string('mailplaceholder_' . $name, 'mod_ose');
    }, mailer::PLACEHOLDERS));
    $form = new mail_template_form(new moodle_url($pageurl, ['type' => $type] + $back), ['placeholders' => $placeholders]);
    $template = mailer::template($ose->id, $type);
    $form->set_data(['subject' => $template->subject, 'body' => $template->body]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        mailer::save_template($ose->id, $type, $data->subject, $data->body);
        redirect(
            $returnurl,
            get_string('mailsaved', 'mod_ose', get_string('mailtype_' . $type, 'mod_ose')),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo ose_page_header($cm, $context, get_string('mailedit', 'mod_ose', get_string('mailtype_' . $type, 'mod_ose')));
    $form->display();
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('adminemails_help', 'mod_ose'));

// Tableau fixe (un courriel par modèle livré) : ni filtre ni tri, mais les actions reviennent ici.
$listback = ['returnurl' => $pageurl->out_as_local_url(false)];
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [get_string('mailtype', 'mod_ose'), get_string('mailsubject', 'mod_ose'), get_string('status'),
    get_string('actions')];
foreach (mailer::TEMPLATES as $name) {
    $template = mailer::template($ose->id, $name);
    $actions = [get_string('edit') => new moodle_url($pageurl, ['type' => $name] + $listback)];
    if ($template->custom) {
        $actions[get_string('mailresetaction', 'mod_ose')] = new moodle_url($pageurl, ['type' => $name, 'reset' => 1]
            + $listback);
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
