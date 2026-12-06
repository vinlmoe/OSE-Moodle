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
 * Versions du paramétrage d'une campagne : qui a enregistré quoi, quand et pourquoi ;
 * consultation d'une version passée, export JSON, import JSON.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\form\config_import_form;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$export = optional_param('export', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$restore = optional_param('restore', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$from = optional_param('from', 0, PARAM_INT);
$to = optional_param('to', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/parameters_versions.php', $params);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('configversions', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

// Une version inconnue (lien ancien, adresse retouchée) donne un message, pas une erreur brute.
$known = static function (int $version) use ($DB, $campaign): bool {
    return $DB->record_exists('ose_config', ['campaignid' => $campaign->id, 'version' => $version]);
};
foreach (['export' => $export, 'from' => $from, 'to' => $to] as $version) {
    if ($version && !$known($version)) {
        redirect($pageurl, get_string('error:configversionunknown', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
    }
}
if ($export) {
    $json = config_manager::export_json(config_manager::content($campaign->id, $export));
    send_file($json, clean_filename('ose-' . $campaign->label . '-v' . $export . '.json'), 0, 0, true, true, 'application/json');
}

$closed = $campaign->state === campaign_manager::STATE_CLOTUREE;
$current = config_manager::current_version($campaign->id);

// Restauration d'une version : elle est recopiée dans le brouillon, puis passe par la simulation
// et le motif comme toute nouvelle version. Rien n'est appliqué à la campagne ici.
if ($restore && !$closed && $restore !== $current) {
    if (!$known($restore)) {
        redirect($pageurl, get_string('error:configversionunknown', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
    }
    if ($confirm && confirm_sesskey()) {
        config_manager::restore_to_draft($campaign, (int) $USER->id, $restore);
        redirect(
            new moodle_url('/mod/ose/parameters_save.php', $params),
            get_string('configrestored', 'mod_ose', $restore),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $changes = config_manager::diff(config_manager::content($campaign->id), config_manager::content($campaign->id, $restore));
    $message = get_string('configrestoreconfirm', 'mod_ose', (object) ['version' => $restore, 'current' => $current,
        'changes' => count($changes)]);
    if (config_manager::draft($campaign->id, (int) $USER->id)) {
        $message .= ' ' . get_string('configrestorereplacesdraft', 'mod_ose');
    }
    echo ose_page_header($cm, $context, get_string('configrestore', 'mod_ose'));
    echo $OUTPUT->confirm(
        $message,
        new single_button(
            new moodle_url($pageurl, ['restore' => $restore, 'confirm' => 1, 'sesskey' => sesskey()]),
            get_string('configrestore', 'mod_ose'),
            'post'
        ),
        new single_button($pageurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    die();
}

$form = new config_import_form($pageurl);
if (!$closed && ($data = $form->get_data())) {
    $json = (string) $form->get_file_content('importfile');
    if ($json === '') {
        $json = (string) $data->pasted;
    }
    // L'import ne remplace rien : il devient le brouillon, qui passe par la simulation. Les
    // sections absentes du fichier gardent leur contenu. Le formulaire a contrôlé le texte ; un
    // refus tardif ramène ici avec le message.
    try {
        [$working] = config_manager::working($campaign->id, $USER->id);
        config_manager::save_draft($campaign, $USER->id, config_manager::import_json_into($working, $json));
    } catch (moodle_exception $error) {
        redirect($pageurl, $error->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect(
        new moodle_url('/mod/ose/parameters_save.php', $params),
        get_string('configimported', 'mod_ose'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo ose_page_header($cm, $context, get_string('parametersof', 'mod_ose', format_string($campaign->label)));
echo ose_parameter_tabs($cm, $campaign, 'versions');

$total = $DB->count_records('ose_config', ['campaignid' => $campaign->id]);
$versions = config_manager::versions($campaign->id, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE);

// Comparaison de deux versions : ce qui change, valeur par valeur.
$numbers = $DB->get_fieldset_select('ose_config', 'version', 'campaignid = ?', [$campaign->id]);
if ($total > 1) {
    $menu = [];
    foreach ($numbers as $number) {
        $menu[(int) $number] = get_string('configversionnumber', 'mod_ose', $number);
    }
    krsort($menu);
    $from = isset($menu[$from]) ? $from : 0;
    $to = isset($menu[$to]) ? $to : 0;
    echo $OUTPUT->heading(get_string('configcompare', 'mod_ose'), 3);
    echo $OUTPUT->render(new \mod_ose\output\list_filters(
        new moodle_url($pageurl, ['from' => $from, 'to' => $to]),
        ['from', 'to'],
        '',
        '',
        [
            'from' => ['label' => get_string('configcomparefrom', 'mod_ose'), 'options' => [0 => get_string('choosedots')] + $menu,
                'selected' => $from],
            'to' => ['label' => get_string('configcompareto', 'mod_ose'), 'options' => [0 => get_string('choosedots')] + $menu,
                'selected' => $to],
        ]
    ));
    if ($from && $to && $from !== $to) {
        $changes = config_manager::describe_changes(
            config_manager::content($campaign->id, $from),
            config_manager::content($campaign->id, $to)
        );
        echo html_writer::tag('p', get_string('configcompareresult', 'mod_ose', (object) ['from' => $from, 'to' => $to,
            'changes' => count($changes)]));
        echo $OUTPUT->render(new \mod_ose\output\config_changes($changes));
    }
}

if (!$versions) {
    echo $OUTPUT->notification(get_string('confignone', 'mod_ose'), 'info');
} else {
    $users = $DB->get_records_list('user', 'id', array_unique(array_column($versions, 'usermodified')));
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('configversion', 'mod_ose'), get_string('date'), get_string('journalactor', 'mod_ose'),
        get_string('reason', 'mod_ose'), get_string('configdifferences', 'mod_ose'), get_string('actions')];
    foreach ($versions as $version) {
        $changes = [];
        foreach ((array) json_decode((string) $version->changes, true) as $change) {
            $changes[] = $change['id'] . ' (' . get_string('configchange_' . $change['change'], 'mod_ose') . ')';
        }
        $number = get_string('configversionnumber', 'mod_ose', $version->version);
        if ((int) $version->version === $current) {
            $number .= ' ' . ose_render_status_badge(get_string('configversioncurrent', 'mod_ose'), 'badge-success');
        }
        $actions = [
            get_string('configversionview', 'mod_ose') => new moodle_url('/mod/ose/parameters.php', $params
                + ['version' => $version->version]),
            get_string('configexport', 'mod_ose') => new moodle_url($pageurl, ['export' => $version->version]),
        ];
        if ((int) $version->version > 1) {
            // Ce que la version a changé par rapport à la précédente, valeur par valeur.
            $actions[get_string('configcompareprevious', 'mod_ose')] = new moodle_url($pageurl, ['from' => $version->version - 1,
                'to' => $version->version]);
        }
        if (!$closed && (int) $version->version !== $current) {
            $actions[get_string('configrestore', 'mod_ose')] = new moodle_url($pageurl, ['restore' => $version->version]);
        }
        $table->data[] = [
            $number,
            userdate($version->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            isset($users[$version->usermodified]) ? fullname($users[$version->usermodified]) : '–',
            s($version->reason),
            $changes ? s(shorten_text(implode(', ', $changes), 200)) : '–',
            ose_render_actions($actions),
        ];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, OSE_LIST_PERPAGE, $pageurl);
}

if (!$closed) {
    echo $OUTPUT->heading(get_string('configimport', 'mod_ose'), 3);
    echo html_writer::tag('p', get_string('configimport_help', 'mod_ose'));
    $form->display();
}

echo $OUTPUT->footer();
