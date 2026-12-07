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
 * Une proposition de réattribution : les lignes visées, les réponses des collègues consultés.
 * Le collègue consulté confirme ou conteste, le gestionnaire des sources arbitre, l'auteur peut
 * retirer sa proposition tant qu'elle n'est pas tranchée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\source\line_reassigner;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$proposalid = required_param('proposalid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$proposal = line_reassigner::get_proposal($campaign, $proposalid);
if (!line_reassigner::can_view_proposal($context, $proposal, (int) $USER->id)) {
    throw new required_capability_exception($context, 'mod/ose:managesources', 'nopermissions', '');
}

$params = ['id' => $cm->id, 'campaignid' => $campaign->id, 'proposalid' => $proposal->id];
// La liste d'où l'on vient (filtres, tri, page) ; les réponses restent sur la proposition, qui en
// montre le nouvel état, et le lien de retour y ramène.
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/reassign.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
$pageurl = new moodle_url('/mod/ose/reassign_proposal.php', $params + ['returnurl' => $returnurl->out_as_local_url(false)]);
$title = get_string('reassignproposal', 'mod_ose');
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($ose->name) . ' - ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$open = in_array($proposal->state, [line_reassigner::STATE_PENDING, line_reassigner::STATE_ARBITRATION], true);
$manages = has_capability('mod/ose:managesources', $context);
$myask = $DB->get_record('ose_reassign_ask', ['proposalid' => $proposal->id, 'userid' => $USER->id], '*', IGNORE_MULTIPLE);
$comment = trim(optional_param('comment', '', PARAM_TEXT));

if ($action !== '' && confirm_sesskey()) {
    $done = [
        'agree' => 'reassignanswered',
        'contest' => 'reassigncontested',
        'accept' => 'reassignarbitrated',
        'refuse' => 'reassignarbitrated',
        'cancel' => 'reassigncancelled',
    ];
    if (!isset($done[$action])) {
        throw new moodle_exception('invalidaction');
    }
    if (($action === 'contest' || $action === 'refuse') && $comment === '') {
        redirect($pageurl, get_string('error:commentrequired', 'mod_ose'), null, \core\output\notification::NOTIFY_ERROR);
    }
    if ($action === 'agree' || $action === 'contest') {
        line_reassigner::answer($context, $campaign, (int) $proposal->id, $action === 'agree', $comment);
    } else if ($action === 'accept' || $action === 'refuse') {
        line_reassigner::arbitrate($context, $campaign, (int) $proposal->id, $action === 'accept', $comment);
    } else {
        line_reassigner::cancel($context, $campaign, (int) $proposal->id);
    }
    redirect($pageurl, get_string($done[$action], 'mod_ose'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$agents = $DB->get_records_menu('ose_agent', ['campaignid' => $campaign->id], '', "id, " . $DB->sql_concat_join(
    "' '",
    ['lastname', 'firstname']
));
$name = static fn(int $agentid): string => $agents[$agentid] ?? '–';
$users = \mod_ose\local\responsibility::user_menu($context);
$username = static fn(int $userid): string => $userid
    ? ($users[$userid] ?? fullname(core_user::get_user($userid))) : '–';

echo ose_page_header($cm, $context, $title);
echo html_writer::link(
    $returnurl,
    get_string('reassignbacktolist', 'mod_ose'),
    ['class' => 'd-inline-block mb-3']
);

// Ce qui est proposé.
$facts = [
    get_string('reassignproposer', 'mod_ose') => s($username((int) $proposal->proposerid)) . ', '
        . userdate($proposal->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
    get_string('reassigntargets', 'mod_ose') => s(implode(', ', array_map($name, line_reassigner::targets($proposal))))
        . ($proposal->keepboth ? ' ' . ose_render_status_badge(get_string('reassignshared', 'mod_ose'), 'badge-info') : ''),
    get_string('reassignreason', 'mod_ose') => s($proposal->reason),
    get_string('state', 'mod_ose') => ose_render_status_badge(
        get_string('reassignstate_' . $proposal->state, 'mod_ose'),
        ose_reassign_state_class($proposal->state)
    ) . ' ' . get_string('reassignstate_' . $proposal->state . '_help', 'mod_ose'),
];
if ((string) $proposal->arbitercomment !== '') {
    $facts[get_string('reassignarbitercomment', 'mod_ose')] = s($proposal->arbitercomment) . ' ('
        . s($username((int) $proposal->arbiterid)) . ')';
}
$list = '';
foreach ($facts as $label => $value) {
    $list .= html_writer::tag('dt', $label, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
}
echo html_writer::tag('dl', $list, ['class' => 'row']);

// Lignes visées.
echo $OUTPUT->heading(get_string('reassignlines', 'mod_ose'), 3);
$records = $DB->get_records_sql(
    "SELECT r.*, s.title AS sourcetitle
       FROM {ose_line_reassign} r
       JOIN {ose_source_def} s ON s.id = r.sourcedefid
      WHERE r.proposalid = :proposalid
   ORDER BY s.sortorder, r.id",
    ['proposalid' => $proposal->id]
);
$list = new data_list($pageurl, [
    'source' => get_string('source', 'mod_ose'),
    'line' => get_string('reassignline', 'mod_ose'),
    'from' => get_string('reassignfromnow', 'mod_ose'),
], [
    // Préfixe propre : la page reçoit aussi les réponses à la proposition.
    'prefix' => 'l',
    'caption' => get_string('reassignlines', 'mod_ose'),
    'empty' => get_string('reassignnolines', 'mod_ose'),
]);
foreach ($records as $record) {
    // Texte brut pour le tri et la recherche ; échappé à l'affichage.
    $record->sourcelabel = format_string($record->sourcetitle, true, ['escape' => false]);
    $record->fromname = $record->fromagentid ? $name((int) $record->fromagentid) : (string) $record->rawname;
    $list->add($record, [
        'source' => $record->sourcelabel,
        'line' => (string) $record->summary,
        'from' => $record->fromname,
    ], implode(' ', [$record->sourcelabel, $record->summary, $record->fromname]));
}
$list->cells(static function (stdClass $record): array {
    return [
        'source' => s($record->sourcelabel),
        'line' => s($record->summary),
        'from' => s($record->fromname),
    ];
});
echo $list->out($OUTPUT);

// Réponses des collègues consultés.
$asks = $DB->get_records('ose_reassign_ask', ['proposalid' => $proposal->id], 'id');
if ($asks) {
    echo $OUTPUT->heading(get_string('reassignasks', 'mod_ose'), 3);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [get_string('reassigncolleague', 'mod_ose'), get_string('reassignanswerlabel', 'mod_ose'),
        get_string('reassigncomment', 'mod_ose'), get_string('date')];
    $badges = ['' => 'badge-warning', 'yes' => 'badge-success', 'no' => 'badge-danger'];
    foreach ($asks as $ask) {
        $answer = $ask->answer === '' && !$ask->userid ? 'noaccount' : ($ask->answer ?: 'waiting');
        $table->data[] = [
            s($name((int) $ask->agentid)),
            ose_render_status_badge(get_string('reassignanswer_' . $answer, 'mod_ose'), $badges[$ask->answer] ?? 'badge-secondary'),
            s((string) $ask->comment),
            $ask->timeanswered ? userdate($ask->timeanswered, get_string('strftimedatetimeshort', 'langconfig')) : '–',
        ];
    }
    echo html_writer::table($table);
}

// Ce que la personne peut faire.
$form = static function (string $legend, string $help, array $buttons, bool $withcomment) use ($pageurl): string {
    $inner = html_writer::tag('legend', $legend, ['class' => 'w-auto px-2 h5'])
        . html_writer::tag('p', $help, ['class' => 'text-muted'])
        . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    if ($withcomment) {
        $inner .= html_writer::label(get_string('reassigncomment', 'mod_ose'), 'ose-proposal-comment')
            . html_writer::tag('textarea', '', ['name' => 'comment', 'id' => 'ose-proposal-comment', 'rows' => 3,
                'class' => 'form-control mb-2', 'maxlength' => 1000]);
    }
    foreach ($buttons as [$action, $label, $class]) {
        $inner .= html_writer::tag('button', $label, ['type' => 'submit', 'name' => 'action', 'value' => $action,
            'class' => 'btn mr-2 ' . $class]);
    }
    return html_writer::tag(
        'form',
        html_writer::tag('fieldset', $inner, ['class' => 'border rounded p-3 mb-3']),
        ['method' => 'post', 'action' => $pageurl->out(false)]
    );
};
if ($open && $myask && $myask->answer === '' && $proposal->state === line_reassigner::STATE_PENDING) {
    echo $form(get_string('reassignyouranswer', 'mod_ose'), get_string('reassignyouranswer_help', 'mod_ose'), [
        ['agree', get_string('reassignagree', 'mod_ose'), 'btn-primary'],
        ['contest', get_string('reassigncontest', 'mod_ose'), 'btn-outline-danger'],
    ], true);
}
if ($open && $manages && $campaign->state !== \mod_ose\local\campaign_manager::STATE_CLOTUREE) {
    echo $form(get_string('reassignarbitrate', 'mod_ose'), get_string('reassignarbitrate_help', 'mod_ose'), [
        ['accept', get_string('reassignaccept', 'mod_ose'), 'btn-primary'],
        ['refuse', get_string('reassignrefuse', 'mod_ose'), 'btn-outline-danger'],
    ], true);
}
if ($open && (int) $proposal->proposerid === (int) $USER->id) {
    echo $form(get_string('reassigncancel', 'mod_ose'), get_string('reassigncancel_help', 'mod_ose'), [
        ['cancel', get_string('reassigncancel', 'mod_ose'), 'btn-secondary'],
    ], false);
}

echo $OUTPUT->footer();
