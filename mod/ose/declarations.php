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
 * Déclarations d'une campagne, pour le gestionnaire : état de chacune, et traitement des
 * déclarations non déposées (sur la base de l'initiale, ou réouverture).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\agent_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\output\list_filters;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_TEXT));
$state = optional_param('state', '', PARAM_ALPHA);
$treat = optional_param('treat', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
ose_require_any_capability(['mod/ose:managecampaign', 'mod/ose:verify'], $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
if (!array_key_exists($state, declaration_view::state_menu())) {
    $state = '';
}
$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/declarations.php', $base + ['search' => $search, 'state' => $state]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('declarations', 'mod_ose'));

// Déclaration non déposée traitée sur la base de l'initiale : confirmation, puis POST.
if ($treat) {
    require_capability('mod/ose:managecampaign', $context);
    $agent = $DB->get_record('ose_agent', ['id' => $treat, 'campaignid' => $campaign->id], '*', MUST_EXIST);
    $name = s(trim($agent->lastname . ' ' . $agent->firstname));
    if ($confirm && confirm_sesskey()) {
        declaration_manager::treat_as_initial($campaign, $agent, (int) $USER->id);
        redirect($pageurl, get_string('declarationtreated', 'mod_ose', $name), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo ose_page_header($cm, $context, get_string('declarationtreat', 'mod_ose'));
    echo $OUTPUT->confirm(
        get_string('declarationtreatconfirm', 'mod_ose', $name),
        new single_button(
            new moodle_url($pageurl, ['treat' => $agent->id, 'confirm' => 1, 'sesskey' => sesskey()]),
            get_string('declarationtreat', 'mod_ose'),
            'post'
        ),
        new single_button($pageurl, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    die();
}

echo ose_page_header($cm, $context, get_string('declarationsof', 'mod_ose', format_string($campaign->label)));
echo $OUTPUT->render(new list_filters($pageurl, ['state'], $search, get_string('agentsearch', 'mod_ose'), [
    'state' => ['label' => get_string('declarationstate', 'mod_ose'), 'options' => declaration_view::state_menu(),
        'selected' => $state],
]));

$manages = has_capability('mod/ose:managecampaign', $context);
$verification = $campaign->state === campaign_manager::STATE_VERIFICATION;
$returnurl = $pageurl->out_as_local_url(false);
$table = declaration_view::list_table(
    $cm,
    $campaign,
    agent_manager::get_list((int) $campaign->id, ['search' => $search]),
    $state,
    static function (stdClass $agent, ?stdClass $declaration) use ($manages, $verification, $pageurl, $base, $returnurl): array {
        if (!$manages || declaration_manager::state($declaration) !== declaration_manager::STATE_NOTSUBMITTED) {
            return [];
        }
        $links = [get_string('declarationtreat', 'mod_ose') => new moodle_url($pageurl, ['treat' => $agent->id])];
        if ($verification && $agent->userid) {
            $links[get_string('reopendeclaration', 'mod_ose')] = new moodle_url(
                '/mod/ose/campaign_reopen.php',
                $base + ['userid' => $agent->userid, 'returnurl' => $returnurl]
            );
        }
        return $links;
    }
);
echo $table ? html_writer::table($table) : $OUTPUT->notification(get_string('declarationsnone', 'mod_ose'), 'info');
echo $OUTPUT->footer();
