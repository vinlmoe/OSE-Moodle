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
 * Règles de classement des séances de l'emploi du temps : liste ordonnée, une ligne par règle,
 * avec le nombre de séances que chacune a classées dans le lot en cours. Monter, descendre,
 * activer, désactiver et supprimer se font par envoi de formulaire.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use core\output\notification;
use mod_ose\local\campaign_manager;
use mod_ose\local\connector\hp_classifier;
use mod_ose\local\connector\hp_rules;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$ruleid = optional_param('ruleid', 0, PARAM_INT);
$preset = optional_param('preset', '', PARAM_FILE);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/hp_rules.php', $params);
$title = get_string('hprulesof', 'mod_ose', format_string($campaign->label));
$effects = ['' => get_string('all')];
foreach (hp_classifier::EFFECTS as $effect) {
    $effects[$effect] = get_string('hpruleeffect_' . $effect, 'mod_ose');
}
// Pas de tri par défaut : l'ordre de la liste est l'ordre d'application des règles.
$list = new data_list($pageurl, [
    'order' => get_string('hpruleorder', 'mod_ose'),
    'name' => get_string('hprulename', 'mod_ose'),
    'fields' => get_string('hprulefields', 'mod_ose'),
    'pattern' => get_string('hprulepattern', 'mod_ose'),
    'effect' => get_string('hpruleeffect', 'mod_ose'),
    'status' => get_string('status'),
    'hits' => get_string('hprulehits', 'mod_ose'),
    'actions' => ['label' => get_string('actions'), 'sortable' => false],
], [
    'empty' => get_string('hprulesnone', 'mod_ose'),
    'selects' => [
        'effect' => ['label' => get_string('hpruleeffect', 'mod_ose'), 'options' => $effects],
        'status' => ['label' => get_string('status'), 'options' => ['' => get_string('all'),
            'enabled' => get_string('hprulestatus_enabled', 'mod_ose'),
            'disabled' => get_string('hprulestatus_disabled', 'mod_ose')]],
    ],
]);
$returnurl = ose_get_returnurl($list->url());
$back = ['returnurl' => $returnurl->out_as_local_url(false)];
$PAGE->set_url($list->url());
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('hprules', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$rules = hp_rules::get_all((int) $campaign->id);
$closed = $campaign->state === campaign_manager::STATE_CLOTUREE;

// Supprimer une règle et charger un jeu livré remplacent des données : ils passent par une confirmation.
$confirmations = [
    'delete' => $ruleid && isset($rules[$ruleid]) ? get_string('hpruledeleteconfirm', 'mod_ose', s($rules[$ruleid]->name)) : null,
    'preset' => isset(hp_rules::presets()[$preset]) ? get_string('hprulepresetconfirm', 'mod_ose', (object) [
        'preset' => s($preset), 'count' => count($rules)]) : null,
];
if (isset($confirmations[$action]) && !$confirm) {
    echo ose_page_header($cm, $context, $title);
    echo $OUTPUT->confirm(
        $confirmations[$action],
        new moodle_url($pageurl, ['action' => $action, 'ruleid' => $ruleid, 'preset' => $preset, 'confirm' => 1] + $back),
        $returnurl
    );
    echo $OUTPUT->footer();
    die();
}

if ($action !== '' && confirm_sesskey()) {
    try {
        if ($action === 'up' || $action === 'down') {
            hp_rules::move($campaign, $ruleid, $action === 'up' ? -1 : 1);
        } else if ($action === 'enable' || $action === 'disable') {
            hp_rules::set_enabled($campaign, $ruleid, $action === 'enable');
        } else if ($action === 'delete' && $confirm) {
            hp_rules::delete($campaign, $ruleid);
        } else if ($action === 'preset' && $confirm) {
            hp_rules::load_preset($campaign, $preset);
        } else {
            throw new moodle_exception('error:hpruleunknown', 'mod_ose');
        }
        $applied = hp_rules::reclassify($campaign);
    } catch (moodle_exception $error) {
        redirect($returnurl, $error->getMessage(), null, notification::NOTIFY_ERROR);
    }
    redirect($returnurl, get_string($applied ? 'hprulesapplied' : 'hprulesupdated', 'mod_ose'), null, notification::NOTIFY_SUCCESS);
}

echo ose_page_header($cm, $context, $title);
echo html_writer::tag('p', get_string('hprules_help', 'mod_ose'));

$listreturn = $list->returnurl();
$buttons = [];
if (!$closed) {
    $buttons[get_string('hpruleadd', 'mod_ose')] = new moodle_url('/mod/ose/hp_rule_edit.php', $params + [
        'returnurl' => $listreturn]);
}
$buttons[get_string('connectorlink:hpcontrols', 'mod_ose')] = new moodle_url('/mod/ose/hp_controls.php', $params);
$buttons[get_string('adminconnectors', 'mod_ose')] = new moodle_url('/mod/ose/connectors.php', $params);
echo html_writer::div(ose_render_actions($buttons, 'btn btn-secondary mr-1 mb-1'), 'mb-3');

if (!$closed) {
    foreach (array_keys(hp_rules::presets()) as $name) {
        echo $OUTPUT->single_button(
            new moodle_url($pageurl, ['action' => 'preset', 'preset' => $name, 'sesskey' => sesskey(), 'returnurl' => $listreturn]),
            get_string('hprulepreset', 'mod_ose', $name),
            'post'
        );
    }
}

$hits = hp_rules::hits((int) $campaign->id);
$position = 0;
foreach ($rules as $rule) {
    $position++;
    $fields = [];
    foreach (array_filter(explode(',', $rule->fields)) as $field) {
        $fields[] = get_string('sourcefield:' . $field, 'mod_ose');
    }
    $effect = get_string('hpruleeffect_' . $rule->effect, 'mod_ose') . ' : ' . $rule->value;
    if ($rule->effect === hp_classifier::EFFECT_PROMOTION) {
        $effect .= ' / ' . $rule->altvalue;
    }
    $status = $rule->enabled ? 'enabled' : 'disabled';
    $list->add((object) ['rule' => $rule, 'position' => $position, 'fields' => $fields, 'effect' => $effect], [
        'order' => $position,
        'name' => format_string($rule->name),
        'fields' => implode(', ', $fields),
        'pattern' => (string) $rule->pattern,
        'effect' => $effect,
        'status' => get_string('hprulestatus_' . $status, 'mod_ose'),
        'hits' => (int) ($hits[$rule->id] ?? 0),
    ], implode(' ', [$rule->name, $rule->pattern, $effect, implode(' ', $fields)]), [
        'effect' => $rule->effect,
        'status' => $status,
    ]);
}
// Monter et descendre n'ont de sens que sur la liste entière dans l'ordre d'application : sur une
// liste filtrée ou triée autrement, la règle voisine à l'écran n'est pas celle qu'on échangerait.
$sort = $list->url()->get_param('tsort');
$ordered = ($sort === null || ($sort === 'order' && $list->url()->get_param('tdir') === 'ASC'))
    && count($list->matching()) === count($rules);
$count = count($rules);
$list->cells(static function (stdClass $row) use ($closed, $ordered, $count, $pageurl, $params, $hits, $listreturn): array {
    global $OUTPUT;
    $rule = $row->rule;
    // Les écritures sont des boutons envoyés en POST ; modifier et supprimer mènent à une autre page.
    $actions = '';
    if (!$closed) {
        $post = static function (string $name, string $label) use ($pageurl, $rule, $listreturn, $OUTPUT): string {
            $url = new moodle_url($pageurl, ['action' => $name, 'ruleid' => $rule->id, 'sesskey' => sesskey(),
                'returnurl' => $listreturn]);
            $button = new single_button($url, $label, 'post');
            $button->class = 'd-inline-block mr-1 mb-1';
            $button->set_attribute('aria-label', $label . ' : ' . format_string($rule->name));
            return $OUTPUT->render($button);
        };
        if ($ordered && $row->position > 1) {
            $actions .= $post('up', get_string('moveup'));
        }
        if ($ordered && $row->position < $count) {
            $actions .= $post('down', get_string('movedown'));
        }
        $actions .= $post($rule->enabled ? 'disable' : 'enable', get_string($rule->enabled ? 'disable' : 'enable'));
        $actions .= ose_render_actions([
            get_string('edit') => new moodle_url('/mod/ose/hp_rule_edit.php', $params + ['ruleid' => $rule->id,
                'returnurl' => $listreturn]),
            get_string('delete') => new moodle_url($pageurl, ['action' => 'delete', 'ruleid' => $rule->id,
                'returnurl' => $listreturn]),
        ]);
    }
    return [
        'order' => $row->position,
        'name' => format_string($rule->name),
        'fields' => $row->fields ? s(implode(', ', $row->fields)) : '–',
        'pattern' => trim((string) $rule->pattern) !== '' ? html_writer::tag('code', s($rule->pattern))
            : get_string('hprulealways', 'mod_ose'),
        'effect' => s($row->effect),
        'status' => $rule->enabled ? ose_render_status_badge(get_string('hprulestatus_enabled', 'mod_ose'), 'badge-success')
            : ose_render_status_badge(get_string('hprulestatus_disabled', 'mod_ose'), 'badge-secondary'),
        'hits' => $hits[$rule->id] ?? 0,
        'actions' => $actions !== '' ? $actions : '–',
    ];
});
echo $list->out($OUTPUT);

echo $OUTPUT->footer();
