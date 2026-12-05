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

namespace mod_ose\local\source;

/**
 * Messages du circuit de réattribution : demande de confirmation aux collègues concernés,
 * arbitrage demandé au gestionnaire des sources, issue de la proposition. Chaque message est
 * écrit dans la langue du destinataire et mène à la page de la proposition.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reassign_notifier {
    /**
     * Demande de confirmation aux collègues consultés.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $proposal Proposition.
     * @param \stdClass[] $asks Demandes à envoyer.
     */
    public static function ask(\stdClass $campaign, \stdClass $proposal, array $asks): void {
        foreach ($asks as $ask) {
            self::send('reassignrequest', (int) $ask->userid, 'reassignmsg_ask', $campaign, $proposal);
        }
    }

    /**
     * Arbitrage demandé aux gestionnaires des sources, et l'auteur prévenu.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $proposal Proposition.
     */
    public static function arbitration(\context_module $context, \stdClass $campaign, \stdClass $proposal): void {
        $users = get_users_by_capability($context, 'mod/ose:managesources', 'u.id');
        foreach (array_keys($users) as $userid) {
            self::send('reassignarbitration', (int) $userid, 'reassignmsg_arbitration', $campaign, $proposal);
        }
        self::send('reassignrequest', (int) $proposal->proposerid, 'reassignmsg_contested', $campaign, $proposal);
    }

    /**
     * Issue de la proposition : l'auteur et les collègues consultés sont prévenus.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $proposal Proposition.
     * @param bool $accepted Vrai si elle est appliquée.
     */
    public static function outcome(\stdClass $campaign, \stdClass $proposal, bool $accepted): void {
        global $DB;

        $key = $accepted ? 'reassignmsg_accepted' : 'reassignmsg_refused';
        $userids = [(int) $proposal->proposerid];
        foreach ($DB->get_records('ose_reassign_ask', ['proposalid' => $proposal->id]) as $ask) {
            $userids[] = (int) $ask->userid;
        }
        foreach (array_unique(array_filter($userids)) as $userid) {
            self::send('reassignrequest', $userid, $key, $campaign, $proposal);
        }
    }

    /**
     * Décision prise directement par le gestionnaire : les collègues concernés sont informés.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $proposal Proposition.
     * @param int[] $agentids Agents concernés.
     */
    public static function applied(\stdClass $campaign, \stdClass $proposal, array $agentids): void {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($agentids ?: [0]);
        foreach ($DB->get_fieldset_select('ose_agent', 'userid', "id $insql AND userid IS NOT NULL", $params) as $userid) {
            self::send('reassignrequest', (int) $userid, 'reassignmsg_applied', $campaign, $proposal);
        }
    }

    /**
     * Envoie un message.
     *
     * @param string $provider Fournisseur du message.
     * @param int $userid Destinataire.
     * @param string $key Préfixe des chaînes : _subject et _body.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $proposal Proposition.
     */
    private static function send(string $provider, int $userid, string $key, \stdClass $campaign, \stdClass $proposal): void {
        global $DB;

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
        $cm = get_coursemodule_from_instance('ose', $campaign->oseid);
        if (!$user || !$cm) {
            return;
        }
        $url = new \moodle_url('/mod/ose/reassign_proposal.php', ['id' => $cm->id, 'campaignid' => $campaign->id,
            'proposalid' => $proposal->id]);
        $proposer = $DB->get_record('user', ['id' => $proposal->proposerid]);
        $names = [];
        foreach (line_reassigner::targets($proposal) as $agentid) {
            $agent = $DB->get_record('ose_agent', ['id' => $agentid], 'lastname, firstname');
            if ($agent) {
                $names[] = trim($agent->lastname . ' ' . $agent->firstname);
            }
        }
        $a = (object) [
            'proposer' => $proposer ? fullname($proposer) : '',
            'count' => $DB->count_records('ose_line_reassign', ['proposalid' => $proposal->id]),
            'targets' => implode(', ', $names),
            'reason' => (string) $proposal->reason,
            'comment' => (string) ($proposal->arbitercomment ?? ''),
            'campaign' => format_string($campaign->label),
            'url' => $url->out(false),
        ];
        $strings = get_string_manager();
        $subject = $strings->get_string($key . '_subject', 'mod_ose', $a, $user->lang);
        $body = $strings->get_string($key . '_body', 'mod_ose', $a, $user->lang);

        $message = new \core\message\message();
        $message->component = 'mod_ose';
        $message->name = $provider;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html($body, false, false, true);
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $strings->get_string('reassignproposal', 'mod_ose', null, $user->lang);
        $message->courseid = $cm->course;
        message_send($message);
    }
}
