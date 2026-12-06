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
 * Suivi d'une campagne, page d'arrivée du gestionnaire : frise des états du réalisé, actions de
 * transition (désactivées avec leur motif si elles sont entravées), « Mes actions » par priorité,
 * échéances, compteurs, état du prévisionnel, puis la liste des campagnes de l'instance.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_counters;
use mod_ose\local\campaign_manager;
use mod_ose\output\campaign_timeline;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managecampaign', $context);

$campaign = ose_get_campaign($ose, $campaignid);

$baseurl = new moodle_url('/mod/ose/campaign.php', ['id' => $cm->id]);
$pageurl = new moodle_url($baseurl, $campaign ? ['campaignid' => $campaign->id] : []);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('campaignfollowup', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo ose_page_header($cm, $context, get_string('campaignfollowup', 'mod_ose'));

$newurl = new moodle_url('/mod/ose/campaign_new.php', ['id' => $cm->id]);
if (!$campaign) {
    echo $OUTPUT->notification(get_string('nocampaignmanager', 'mod_ose'), 'info');
    echo html_writer::link($newurl, get_string('newcampaign', 'mod_ose'), ['class' => 'btn btn-primary']);
    echo $OUTPUT->footer();
    exit;
}

$closed = $campaign->state === campaign_manager::STATE_CLOTUREE;
$returnurl = $pageurl->out_as_local_url(false);
$transitionurl = new moodle_url('/mod/ose/campaign_transition.php', [
    'id' => $cm->id,
    'campaignid' => $campaign->id,
    'returnurl' => $returnurl,
]);

echo $OUTPUT->heading(get_string('campaignnamed', 'mod_ose', format_string($campaign->label)), 3);
echo html_writer::tag('p', get_string('periodfromto', 'mod_ose', [
    'from' => ose_format_date($campaign->startdate),
    'to' => ose_format_date($campaign->enddate),
]));

// Réalisé : frise, puis les transitions permises depuis l'état en cours.
echo $OUTPUT->heading(get_string('realised', 'mod_ose'), 4);
echo $OUTPUT->render_from_template('mod_ose/campaign_timeline', (new campaign_timeline($campaign))->export_for_template($OUTPUT));

if ($closed) {
    echo $OUTPUT->notification(get_string('campaignclosedinfo', 'mod_ose'), 'info');
} else {
    // Les transitions entravées sont désactivées, avec leur motif.
    $allowed = campaign_manager::allowed_transitions($campaign->state);
    $blockers = [];
    foreach (array_keys($allowed) as $to) {
        $blockers[$to] = campaign_manager::blockers($campaign, $to);
    }
    echo html_writer::div(ose_campaign_transition_buttons(
        $allowed,
        'state',
        $campaign->state,
        $transitionurl,
        $blockers
    ), 'mb-3');
}

// Mes actions : ce qui attend le gestionnaire, la plus pressante d'abord ; chaque ligne mène à
// la liste déjà filtrée.
$myactions = campaign_counters::actions($campaign, $context);
echo $OUTPUT->heading(get_string('myactions', 'mod_ose'), 4);
if ($myactions) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-myactions';
    $table->head = [get_string('myaction', 'mod_ose'), get_string('verifcount', 'mod_ose'), get_string('actions')];
    foreach ($myactions as $action) {
        $table->data[] = [
            get_string('myaction_' . $action['key'], 'mod_ose'),
            ose_render_status_badge((string) $action['count'], 'badge-warning'),
            ose_render_actions([get_string('myactionopen', 'mod_ose') => $action['url']], 'btn btn-sm btn-primary mr-1 mb-1'),
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('myactionsnone', 'mod_ose'), 'success', false);
}

// Échéances : une échéance passée alors que sa phase court encore est signalée en toutes lettres.
$overdue = campaign_counters::overdue($campaign);
$table = new html_table();
$table->attributes['class'] = 'generaltable ose-counters';
$table->caption = get_string('deadlines', 'mod_ose');
foreach (['sourcesdue', 'declarationsdue', 'verificationdue'] as $field) {
    $table->data[] = [get_string($field, 'mod_ose'), ose_format_date($campaign->$field)
        . ($overdue[$field] ? ' ' . ose_render_status_badge(get_string('deadlineoverdue', 'mod_ose'), 'badge-danger') : '')];
}
echo html_writer::table($table);

// Compteurs.
echo $OUTPUT->heading(get_string('counters', 'mod_ose'), 4);
$items = [];
foreach (campaign_counters::get($campaign) as $key => $value) {
    $items[] = ['label' => get_string($key, 'mod_ose'), 'value' => (string) $value];
}
echo $OUTPUT->render_from_template('mod_ose/counters', ['caption' => get_string('counters', 'mod_ose'), 'items' => $items]);

// Prévisionnel : sa propre machine, indépendante du réalisé.
echo $OUTPUT->heading(get_string('forecast', 'mod_ose'), 4);
echo html_writer::tag('p', get_string('currentforecaststate', 'mod_ose', ose_forecast_label($campaign->forecaststate)) . ' '
    . get_string('forecast_' . $campaign->forecaststate . '_desc', 'mod_ose'));
if (!$closed) {
    echo html_writer::div(ose_campaign_transition_buttons(
        campaign_manager::allowed_forecast_transitions($campaign->forecaststate),
        'forecast',
        $campaign->forecaststate,
        $transitionurl
    ), 'mb-3');
}

// Autres actions sur cette campagne.
$actions = [];
if (!$closed) {
    $actions[get_string('editcampaign', 'mod_ose')] = new moodle_url('/mod/ose/campaign_edit.php', [
        'id' => $cm->id,
        'campaignid' => $campaign->id,
        'returnurl' => $returnurl,
    ]);
}
if ($campaign->state === campaign_manager::STATE_VERIFICATION) {
    $actions[get_string('reopendeclaration', 'mod_ose')] = new moodle_url('/mod/ose/campaign_reopen.php', [
        'id' => $cm->id,
        'campaignid' => $campaign->id,
        'returnurl' => $returnurl,
    ]);
}
$actions[get_string('declarations', 'mod_ose')] = new moodle_url('/mod/ose/declarations.php', [
    'id' => $cm->id,
    'campaignid' => $campaign->id,
]);
$actions[get_string('forecastsummary', 'mod_ose')] = new moodle_url('/mod/ose/forecast.php', [
    'id' => $cm->id,
    'campaignid' => $campaign->id,
]);
if (has_capability('mod/ose:managecampaign', $context)) {
    $actions[get_string('recalc', 'mod_ose')] = new moodle_url('/mod/ose/recalc.php', [
        'id' => $cm->id,
        'campaignid' => $campaign->id,
    ]);
}
$journalparams = ['id' => $cm->id, 'campaignid' => $campaign->id];
$actions[get_string('journal', 'mod_ose')] = new moodle_url('/mod/ose/journal.php', $journalparams);
echo html_writer::div(ose_render_actions($actions, 'btn btn-secondary mr-1 mb-1'), 'mb-4');

// Toutes les campagnes de l'instance.
echo $OUTPUT->heading(get_string('allcampaigns', 'mod_ose'), 3);
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('campaign', 'mod_ose'),
    get_string('period', 'mod_ose'),
    get_string('realised', 'mod_ose'),
    get_string('forecast', 'mod_ose'),
    get_string('actions'),
];
foreach (campaign_manager::get_all($ose->id) as $item) {
    $current = (int) $item->id === (int) $campaign->id;
    $period = ['from' => ose_format_date($item->startdate), 'to' => ose_format_date($item->enddate)];
    $table->data[] = [
        format_string($item->label),
        get_string('periodfromto', 'mod_ose', $period),
        ose_render_status_badge(ose_state_label($item->state), $current ? 'badge-info' : 'badge-secondary'),
        ose_render_status_badge(ose_forecast_label($item->forecaststate)),
        $current ? get_string('campaigndisplayed', 'mod_ose')
            : ose_render_actions([get_string('opencampaign', 'mod_ose', format_string($item->label))
                => new moodle_url($baseurl, ['campaignid' => $item->id])]),
    ];
}
echo html_writer::table($table);
echo html_writer::link($newurl, get_string('newcampaign', 'mod_ose'), ['class' => 'btn btn-primary']);

echo $OUTPUT->footer();

/**
 * Boutons des transitions permises d'une machine : l'avancée en bouton principal, le retour en
 * arrière en bouton secondaire. Une transition entravée est un bouton désactivé suivi de son
 * motif : on sait avant tout envoi pourquoi elle n'est pas possible.
 *
 * @param array $allowed État d'arrivée => vrai si c'est un retour en arrière.
 * @param string $machine « state » ou « forecast ».
 * @param string $from État en cours.
 * @param moodle_url $transitionurl Page de confirmation.
 * @param array $blockers État d'arrivée => motifs qui l'empêchent (campaign_manager::blockers()).
 * @return string HTML
 */
function ose_campaign_transition_buttons(
    array $allowed,
    string $machine,
    string $from,
    moodle_url $transitionurl,
    array $blockers = []
): string {
    $html = '';
    foreach ($allowed as $to => $backward) {
        $label = get_string(
            $backward ? 'transitionback' : 'transitionforward',
            'mod_ose',
            $machine === 'state' ? ose_state_label($to) : ose_forecast_label($to)
        );
        $class = 'btn mr-1 mb-1 ' . ($backward ? 'btn-secondary' : 'btn-primary');
        if (!empty($blockers[$to])) {
            $reasons = array_map(static function (array $blocker): string {
                return s($blocker['message']);
            }, $blockers[$to]);
            $html .= html_writer::span($label, $class . ' disabled', ['aria-disabled' => 'true'])
                . html_writer::span(
                    get_string('transitionblocked', 'mod_ose', implode(' ', $reasons)),
                    'small text-muted mr-3'
                );
            continue;
        }
        $html .= html_writer::link(
            new moodle_url($transitionurl, ['machine' => $machine, 'from' => $from, 'to' => $to]),
            $label,
            ['class' => $class]
        );
    }
    return $html;
}
