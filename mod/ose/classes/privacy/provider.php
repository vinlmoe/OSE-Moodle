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

namespace mod_ose\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Fournisseur de confidentialité de mod_ose.
 *
 * Règle de suppression : ce qui appartient à la personne comme agent (réouverture de sa
 * déclaration, responsabilités de département et de dépôt) est effacé ; ce qu'elle a fait comme
 * gestionnaire (transitions, lignes du journal, réouvertures accordées) est dissocié de son
 * identifiant, sans toucher aux campagnes ni aux données des autres.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Données personnelles tenues par le module.
     *
     * @param collection $collection Collection à compléter.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'ose_campaign' => ['stateuser', 'forecastuser', 'planuser', 'usermodified', 'timemodified'],
            'ose_log' => ['userid', 'action', 'detail', 'timecreated'],
            'ose_reopening' => ['userid', 'deadline', 'reason', 'createdby'],
            'ose_dept_head' => ['userid', 'deptid'],
            'ose_source_def' => ['depositorid', 'title'],
            'ose_agent' => ['userid', 'lastname', 'firstname', 'email', 'hrid', 'status', 'quota', 'leavestart', 'leaveend',
                'exclusionreason', 'usermodified'],
            'ose_alias' => ['agentid', 'usermodified'],
            'ose_config' => ['usermodified', 'reason'],
            'ose_config_draft' => ['userid', 'content'],
            'ose_import' => ['userid', 'filename', 'report'],
            'ose_source_batch' => ['userid', 'filename', 'content', 'rejectreason', 'decidedby', 'timesubmitted'],
            'ose_source_line' => ['agentid', 'rawname', 'data'],
            // Nom d'une personne lu dans une source sans agent correspondant : il n'est rattaché à
            // aucun utilisateur et disparaît avec l'instance. Les lancements de publication
            // (ose_publish_run) ne portent aucune donnée personnelle et ne sont pas déclarés.
            'ose_unmatched' => ['rawname', 'source', 'linerefs'],
            'ose_notification' => ['userid', 'type', 'timesent'],
            'ose_mail_template' => ['usermodified', 'timemodified'],
            'ose_hp_rule' => ['usermodified', 'timemodified'],
            'ose_line_reassign' => ['fromagentid', 'toagentid', 'rawname', 'summary', 'reason', 'usermodified'],
            'ose_reassign_proposal' => ['proposerid', 'arbiterid', 'arbitercomment', 'reason'],
            'ose_reassign_ask' => ['userid', 'answer', 'comment', 'timeanswered'],
            'ose_prefill_run' => ['userid', 'timecreated'],
            'ose_prefill_line' => ['agentid', 'data', 'eqtd'],
            'ose_prefill_proposal' => ['agentid', 'data', 'reason', 'decidedby'],
            'ose_publication' => ['agentid', 'userid', 'timepublished'],
            'ose_line_initial' => ['agentid', 'data', 'eqtd'],
            'ose_line' => ['agentid', 'data', 'origdata', 'eqtd', 'proofnote', 'usermodified'],
            'ose_line_history' => ['agentid', 'olddata', 'newdata', 'userid', 'timecreated'],
            'ose_declaration' => ['agentid', 'state', 'timesubmitted', 'submittedby', 'attestation', 'usermodified'],
            'ose_result' => ['agentid', 'kind', 'item', 'value'],
            'ose_recalc_run' => ['userid', 'confirmedby'],
            'ose_verif_line' => ['agentid', 'data', 'eqtd', 'status', 'usermodified'],
            'ose_verif_decision' => ['agentid', 'action', 'reason', 'userid', 'revokedby', 'revokereason'],
            'ose_verif_agent' => ['agentid', 'state', 'leaveeqtd', 'userid', 'reopenreason', 'reopenedby'],
            'ose_confirm_request' => ['agentid', 'userid', 'question', 'answer', 'comment', 'askedby'],
            'ose_arbitration' => ['agentid', 'data', 'eqtd', 'reason', 'aids', 'userid', 'revokedby'],
            'ose_arbitration_piece' => ['agentid', 'filename', 'description', 'userid', 'timecreated'],
            'ose_export' => ['userid', 'filename', 'timecreated'],
            'ose_individual' => ['agentid', 'figures', 'userid', 'timepublished'],
            'ose_claim' => ['agentid', 'userid', 'filedby', 'state', 'decision', 'decidedby', 'timecreated'],
            'ose_claim_message' => ['userid', 'message', 'timecreated'],
            'ose_cneca_edition' => ['agentid', 'token', 'userid', 'timecreated'],
            'ose_cneca_fix' => ['agentid', 'rowid', 'colid', 'reason', 'userid', 'revokedby'],
            'ose_mission' => ['usermodified', 'timemodified'],
            'ose_mission_agent' => ['agentid', 'eqtd', 'share', 'c2points', 'comment', 'usermodified'],
            'ose_referent' => ['studentid', 'studentname', 'teacherid', 'teachername', 'agentid', 'timesnapshot'],
            'ose_plan' => ['agentid', 'state', 'timesubmitted', 'submittedby', 'decidedby'],
            'ose_plan_line' => ['agentid', 'data', 'origdata', 'reason', 'decidedby', 'usermodified'],
            'ose_line_change' => ['agentid', 'basedata', 'sourcedata', 'linedata', 'state', 'decidedby', 'timedecided'],
            'ose_record' => ['userid', 'hrid', 'lastname', 'firstname', 'rubric', 'data', 'startdate', 'enddate', 'origin',
                'state', 'createdby', 'usermodified', 'timecreated', 'timemodified', 'validated', 'validatedby'],
            'ose_record_history' => ['action', 'olddata', 'newdata', 'userid', 'timecreated'],
            'ose_thesis_role' => ['studentid', 'studentname', 'title', 'defensedate', 'role', 'teacherid', 'teachername',
                'agentid', 'timesnapshot'],
        ];
        foreach ($tables as $table => $fields) {
            $privacyfields = [];
            foreach ($fields as $field) {
                $privacyfields[$field] = "privacy:metadata:$table:$field";
            }
            $collection->add_database_table($table, $privacyfields, "privacy:metadata:$table");
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        // Seul le nom de l'agent sort de Moodle, vers l'archive ouverte, pour la requête par auteur.
        $collection->add_external_location_link('hal', ['fullname' => 'privacy:metadata:hal:fullname'], 'privacy:metadata:hal');
        return $collection;
    }

    /**
     * Requêtes qui donnent, par table, l'instance du module et l'utilisateur concernés.
     *
     * @return string[] Requêtes « SELECT oseid, userid ».
     */
    private static function user_sources(): array {
        return [
            "SELECT c.oseid, c.stateuser AS userid FROM {ose_campaign} c",
            "SELECT c.oseid, c.forecastuser AS userid FROM {ose_campaign} c",
            "SELECT c.oseid, c.planuser AS userid FROM {ose_campaign} c",
            "SELECT c.oseid, t.submittedby AS userid FROM {ose_plan} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.decidedby AS userid FROM {ose_plan} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.decidedby AS userid FROM {ose_plan_line} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.usermodified AS userid FROM {ose_plan_line} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.decidedby AS userid FROM {ose_line_change} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT r.oseid, r.userid FROM {ose_record} r",
            "SELECT r.oseid, r.createdby AS userid FROM {ose_record} r",
            "SELECT r.oseid, r.usermodified AS userid FROM {ose_record} r",
            "SELECT r.oseid, r.validatedby AS userid FROM {ose_record} r",
            "SELECT r.oseid, h.userid FROM {ose_record_history} h JOIN {ose_record} r ON r.id = h.recordid",
            "SELECT c.oseid, c.usermodified AS userid FROM {ose_campaign} c",
            "SELECT l.oseid, l.userid FROM {ose_log} l",
            "SELECT c.oseid, r.userid FROM {ose_reopening} r JOIN {ose_campaign} c ON c.id = r.campaignid",
            "SELECT c.oseid, r.createdby AS userid FROM {ose_reopening} r JOIN {ose_campaign} c ON c.id = r.campaignid",
            "SELECT c.oseid, h.userid
               FROM {ose_dept_head} h
               JOIN {ose_dept} d ON d.id = h.deptid
               JOIN {ose_campaign} c ON c.id = d.campaignid",
            "SELECT c.oseid, s.depositorid AS userid FROM {ose_source_def} s JOIN {ose_campaign} c ON c.id = s.campaignid",
            "SELECT c.oseid, a.userid FROM {ose_agent} a JOIN {ose_campaign} c ON c.id = a.campaignid",
            "SELECT c.oseid, a.usermodified AS userid FROM {ose_agent} a JOIN {ose_campaign} c ON c.id = a.campaignid",
            "SELECT c.oseid, a.usermodified AS userid FROM {ose_alias} a JOIN {ose_campaign} c ON c.id = a.campaignid",
            "SELECT c.oseid, g.usermodified AS userid FROM {ose_config} g JOIN {ose_campaign} c ON c.id = g.campaignid",
            "SELECT c.oseid, g.userid FROM {ose_config_draft} g JOIN {ose_campaign} c ON c.id = g.campaignid",
            "SELECT i.oseid, i.userid FROM {ose_import} i",
            "SELECT c.oseid, b.userid FROM {ose_source_batch} b JOIN {ose_campaign} c ON c.id = b.campaignid",
            "SELECT c.oseid, b.decidedby AS userid FROM {ose_source_batch} b JOIN {ose_campaign} c ON c.id = b.campaignid",
            "SELECT n.oseid, n.userid FROM {ose_notification} n",
            "SELECT t.oseid, t.usermodified AS userid FROM {ose_mail_template} t",
            "SELECT c.oseid, r.usermodified AS userid FROM {ose_hp_rule} r JOIN {ose_campaign} c ON c.id = r.campaignid",
            "SELECT c.oseid, r.usermodified AS userid FROM {ose_line_reassign} r JOIN {ose_campaign} c ON c.id = r.campaignid",
            "SELECT c.oseid, p.proposerid AS userid FROM {ose_reassign_proposal} p JOIN {ose_campaign} c ON c.id = p.campaignid",
            "SELECT c.oseid, p.arbiterid AS userid FROM {ose_reassign_proposal} p JOIN {ose_campaign} c ON c.id = p.campaignid",
            "SELECT c.oseid, a.userid FROM {ose_reassign_ask} a JOIN {ose_reassign_proposal} p ON p.id = a.proposalid
               JOIN {ose_campaign} c ON c.id = p.campaignid",
            "SELECT c.oseid, r.userid FROM {ose_prefill_run} r JOIN {ose_campaign} c ON c.id = r.campaignid",
            "SELECT c.oseid, p.decidedby AS userid FROM {ose_prefill_proposal} p JOIN {ose_campaign} c ON c.id = p.campaignid",
            "SELECT c.oseid, p.userid FROM {ose_publication} p JOIN {ose_campaign} c ON c.id = p.campaignid",
            "SELECT c.oseid, l.usermodified AS userid FROM {ose_line} l JOIN {ose_campaign} c ON c.id = l.campaignid",
            "SELECT c.oseid, h.userid FROM {ose_line_history} h JOIN {ose_campaign} c ON c.id = h.campaignid",
            "SELECT c.oseid, d.submittedby AS userid FROM {ose_declaration} d JOIN {ose_campaign} c ON c.id = d.campaignid",
            "SELECT c.oseid, d.usermodified AS userid FROM {ose_declaration} d JOIN {ose_campaign} c ON c.id = d.campaignid",
            "SELECT c.oseid, r.userid FROM {ose_recalc_run} r JOIN {ose_campaign} c ON c.id = r.campaignid",
            "SELECT c.oseid, r.confirmedby AS userid FROM {ose_recalc_run} r JOIN {ose_campaign} c ON c.id = r.campaignid",
            "SELECT c.oseid, t.usermodified AS userid FROM {ose_verif_line} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_verif_decision} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.revokedby AS userid FROM {ose_verif_decision} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_verif_agent} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.reopenedby AS userid FROM {ose_verif_agent} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_confirm_request} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.askedby AS userid FROM {ose_confirm_request} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_arbitration} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.revokedby AS userid FROM {ose_arbitration} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_arbitration_piece} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_export} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_individual} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_claim} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.decidedby AS userid FROM {ose_claim} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.filedby AS userid FROM {ose_claim} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, m.userid FROM {ose_claim_message} m JOIN {ose_claim} t ON t.id = m.claimid
               JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_cneca_edition} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.userid FROM {ose_cneca_fix} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.revokedby AS userid FROM {ose_cneca_fix} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.usermodified AS userid FROM {ose_mission} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.usermodified AS userid FROM {ose_mission_agent} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.studentid AS userid FROM {ose_referent} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.teacherid AS userid FROM {ose_referent} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.studentid AS userid FROM {ose_thesis_role} t JOIN {ose_campaign} c ON c.id = t.campaignid",
            "SELECT c.oseid, t.teacherid AS userid FROM {ose_thesis_role} t JOIN {ose_campaign} c ON c.id = t.campaignid",
        ];
    }

    /**
     * Contextes où le module tient des données d'un utilisateur.
     *
     * @param int $userid Utilisateur.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::user_sources() as $source) {
            $sql = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN ($source) src ON src.oseid = cm.instance
                     WHERE src.userid = :userid";
            $contextlist->add_from_sql($sql, ['contextlevel' => CONTEXT_MODULE, 'modname' => 'ose', 'userid' => $userid]);
        }
        return $contextlist;
    }

    /**
     * Utilisateurs dont le module tient des données dans un contexte.
     *
     * @param userlist $userlist Liste à compléter.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        foreach (self::user_sources() as $source) {
            $sql = "SELECT src.userid
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN ($source) src ON src.oseid = cm.instance
                     WHERE cm.id = :cmid AND src.userid IS NOT NULL AND src.userid <> 0";
            $userlist->add_from_sql('userid', $sql, ['modname' => 'ose', 'cmid' => $context->instanceid]);
        }
    }

    /**
     * Instance du module portée par un contexte, ou nul si le contexte n'est pas le sien.
     *
     * @param \context $context Contexte.
     * @return int|null
     */
    private static function instance_id(\context $context): ?int {
        if (!$context instanceof \context_module) {
            return null;
        }
        $cm = get_coursemodule_from_id('ose', $context->instanceid);
        return $cm ? (int) $cm->instance : null;
    }

    /**
     * Exporte les données d'un utilisateur.
     *
     * @param approved_contextlist $contextlist Contextes approuvés.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $oseid = self::instance_id($context);
            if (!$oseid) {
                continue;
            }
            $writer = writer::with_context($context);
            $writer->export_data([], helper::get_context_data($context, $user));

            $sql = "SELECT r.id, c.label, r.deadline, r.reason, r.userid, r.createdby
                      FROM {ose_reopening} r
                      JOIN {ose_campaign} c ON c.id = r.campaignid
                     WHERE c.oseid = :oseid AND (r.userid = :userid OR r.createdby = :createdby)";
            $reopenings = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id, 'createdby' => $user->id]) as $row) {
                $reopenings[] = [
                    'campaign' => $row->label,
                    'deadline' => transform::datetime($row->deadline),
                    'reason' => $row->reason,
                    'declarationowner' => transform::yesno($row->userid == $user->id),
                    'grantedbyme' => transform::yesno($row->createdby == $user->id),
                ];
            }
            if ($reopenings) {
                $writer->export_data([get_string('privacy:path:reopenings', 'mod_ose')], (object) ['reopenings' => $reopenings]);
            }

            $sql = "SELECT d.id, c.label, d.name
                      FROM {ose_dept_head} h
                      JOIN {ose_dept} d ON d.id = h.deptid
                      JOIN {ose_campaign} c ON c.id = d.campaignid
                     WHERE c.oseid = :oseid AND h.userid = :userid";
            $departments = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $departments[] = ['campaign' => $row->label, 'department' => $row->name];
            }
            $sql = "SELECT s.id, c.label, s.title
                      FROM {ose_source_def} s
                      JOIN {ose_campaign} c ON c.id = s.campaignid
                     WHERE c.oseid = :oseid AND s.depositorid = :userid";
            $sources = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $sources[] = ['campaign' => $row->label, 'source' => $row->title];
            }
            if ($departments || $sources) {
                $writer->export_data(
                    [get_string('privacy:path:responsibilities', 'mod_ose')],
                    (object) ['departments' => $departments, 'sources' => $sources]
                );
            }

            // La fiche de l'agent, campagne par campagne, avec ses données d'absence : ce sont les siennes.
            $sql = "SELECT a.*, c.label
                      FROM {ose_agent} a
                      JOIN {ose_campaign} c ON c.id = a.campaignid
                     WHERE c.oseid = :oseid AND a.userid = :userid";
            $sheets = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $sheets[] = [
                    'campaign' => $row->label,
                    'lastname' => $row->lastname,
                    'firstname' => $row->firstname,
                    'email' => $row->email,
                    'hrid' => $row->hrid,
                    'campus' => $row->campus,
                    'status' => $row->status,
                    'corps' => $row->corps,
                    'discipline' => $row->discipline,
                    'parttime' => transform::yesno($row->parttime),
                    'quota' => $row->quota,
                    'januaryentry' => transform::yesno($row->januaryentry),
                    'onleave' => transform::yesno($row->onleave),
                    'leavestart' => $row->leavestart ? transform::date($row->leavestart) : '',
                    'leaveend' => $row->leaveend ? transform::date($row->leaveend) : '',
                    'leaveeqtd' => $row->leaveeqtd,
                    'included' => transform::yesno($row->included),
                    'exclusionreason' => $row->exclusionreason,
                ];
            }
            if ($sheets) {
                $writer->export_data([get_string('privacy:path:agent', 'mod_ose')], (object) ['sheets' => $sheets]);
            }

            // Ses dépôts de sources, avec leurs fichiers, et les courriels qu'il a reçus.
            $sql = "SELECT b.id, c.label, s.title, b.state, b.filename, b.rejectreason, b.timesubmitted
                      FROM {ose_source_batch} b
                      JOIN {ose_campaign} c ON c.id = b.campaignid
                      JOIN {ose_source_def} s ON s.id = b.sourcedefid
                     WHERE c.oseid = :oseid AND b.userid = :userid
                  ORDER BY b.id";
            $deposits = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $deposits[] = [
                    'campaign' => $row->label,
                    'source' => $row->title,
                    'state' => $row->state,
                    'filename' => $row->filename,
                    'rejectreason' => $row->rejectreason,
                    'submitted' => $row->timesubmitted ? transform::datetime($row->timesubmitted) : '',
                ];
                foreach (['batchfile', 'attachment'] as $area) {
                    $writer->export_area_files([get_string('privacy:path:deposits', 'mod_ose')], 'mod_ose', $area, $row->id);
                }
            }
            if ($deposits) {
                $writer->export_data([get_string('privacy:path:deposits', 'mod_ose')], (object) ['deposits' => $deposits]);
            }
            $sql = "SELECT n.id, c.label, n.type, n.status, n.timecreated, n.timesent
                      FROM {ose_notification} n
                      JOIN {ose_campaign} c ON c.id = n.campaignid
                     WHERE n.oseid = :oseid AND n.userid = :userid
                  ORDER BY n.id";
            $notices = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $notices[] = [
                    'campaign' => $row->label,
                    'type' => $row->type,
                    'status' => $row->status,
                    'created' => transform::datetime($row->timecreated),
                    'sent' => $row->timesent ? transform::datetime($row->timesent) : '',
                ];
            }
            if ($notices) {
                $writer->export_data([get_string('privacy:path:notifications', 'mod_ose')], (object) ['notifications' => $notices]);
            }

            // Propositions de réattribution : celles qu'il a faites, tranchées, ou sur lesquelles on l'a consulté.
            $sql = "SELECT p.id, c.label, p.reason, p.state, p.proposerid, p.arbiterid, p.arbitercomment, p.timecreated,
                           a.answer, a.comment, a.timeanswered
                      FROM {ose_reassign_proposal} p
                      JOIN {ose_campaign} c ON c.id = p.campaignid
                 LEFT JOIN {ose_reassign_ask} a ON a.proposalid = p.id AND a.userid = :askuser
                     WHERE c.oseid = :oseid AND (p.proposerid = :proposer OR p.arbiterid = :arbiter OR a.id IS NOT NULL)
                  ORDER BY p.id";
            $proposals = [];
            $params = ['oseid' => $oseid, 'askuser' => $user->id, 'proposer' => $user->id, 'arbiter' => $user->id];
            foreach ($DB->get_records_sql($sql, $params) as $row) {
                $proposals[] = [
                    'campaign' => $row->label,
                    'date' => transform::datetime($row->timecreated),
                    'state' => $row->state,
                    'reason' => $row->proposerid == $user->id ? $row->reason : '',
                    'proposedbyme' => transform::yesno($row->proposerid == $user->id),
                    'decision' => $row->arbiterid == $user->id ? (string) $row->arbitercomment : '',
                    'myanswer' => (string) $row->answer,
                    'mycomment' => (string) $row->comment,
                    'answered' => $row->timeanswered ? transform::datetime($row->timeanswered) : '',
                ];
            }
            if ($proposals) {
                $writer->export_data([get_string('privacy:path:reassignments', 'mod_ose')], (object) ['proposals' => $proposals]);
            }

            // Sa déclaration : l'initiale publiée et la copie de travail.
            $sql = "SELECT l.id, c.label, l.rubric, l.ref, l.origin, l.data, l.eqtd, l.proofnote, i.data AS initialdata
                      FROM {ose_line} l
                      JOIN {ose_agent} a ON a.id = l.agentid
                      JOIN {ose_campaign} c ON c.id = l.campaignid
                 LEFT JOIN {ose_line_initial} i ON i.id = l.initialid
                     WHERE c.oseid = :oseid AND a.userid = :userid
                  ORDER BY c.id, l.rubric, l.ref";
            $lines = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $lines[] = [
                    'campaign' => $row->label,
                    'rubric' => $row->rubric,
                    'ref' => $row->ref,
                    'origin' => $row->origin,
                    'values' => json_decode((string) $row->data, true),
                    'initial' => $row->initialdata !== null ? json_decode((string) $row->initialdata, true) : null,
                    'eqtd' => $row->eqtd,
                    'proofnote' => $row->proofnote,
                ];
            }
            $sql = "SELECT d.id, c.label, d.state, d.timesubmitted, d.attestation, d.timerecalled
                      FROM {ose_declaration} d
                      JOIN {ose_agent} a ON a.id = d.agentid
                      JOIN {ose_campaign} c ON c.id = d.campaignid
                     WHERE c.oseid = :oseid AND a.userid = :userid
                  ORDER BY c.id";
            $declarations = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $declarations[] = [
                    'campaign' => $row->label,
                    'state' => $row->state,
                    'submitted' => $row->timesubmitted ? transform::datetime($row->timesubmitted) : '',
                    'attestation' => transform::yesno($row->attestation),
                    'recalled' => $row->timerecalled ? transform::datetime($row->timerecalled) : '',
                ];
            }
            $sql = "SELECT h.id, c.label, h.ref, h.action, h.olddata, h.newdata, h.timecreated
                      FROM {ose_line_history} h
                      JOIN {ose_agent} a ON a.id = h.agentid
                      JOIN {ose_campaign} c ON c.id = h.campaignid
                     WHERE c.oseid = :oseid AND a.userid = :userid
                  ORDER BY h.timecreated, h.id";
            $history = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $history[] = [
                    'campaign' => $row->label,
                    'ref' => $row->ref,
                    'action' => $row->action,
                    'before' => $row->olddata !== null ? json_decode((string) $row->olddata, true) : null,
                    'after' => $row->newdata !== null ? json_decode((string) $row->newdata, true) : null,
                    'date' => transform::datetime($row->timecreated),
                ];
            }
            $sql = "SELECT r.id, c.label, r.kind, r.mode, r.item, r.value, r.timemodified
                      FROM {ose_result} r
                      JOIN {ose_agent} a ON a.id = r.agentid
                      JOIN {ose_campaign} c ON c.id = r.campaignid
                     WHERE c.oseid = :oseid AND a.userid = :userid
                  ORDER BY c.id, r.kind, r.mode, r.item";
            $results = [];
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $results[] = [
                    'campaign' => $row->label,
                    'set' => $row->kind,
                    'mode' => $row->mode,
                    'item' => $row->item,
                    'value' => $row->value,
                    'date' => transform::datetime($row->timemodified),
                ];
            }
            // Sa vérification : lignes validées, décisions, demandes et arbitrages qui le concernent.
            $verification = [];
            $sql = "SELECT v.id, c.label, v.ref, v.rubric, v.nature, v.status, v.circuit, v.eqtd, v.data, v.timemodified
                      FROM {ose_verif_line} v
                      JOIN {ose_agent} a ON a.id = v.agentid
                      JOIN {ose_campaign} c ON c.id = v.campaignid
                     WHERE c.oseid = :oseid AND a.userid = :userid
                  ORDER BY c.id, v.id";
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $verification['lines'][] = ['campaign' => $row->label, 'ref' => $row->ref, 'rubric' => $row->rubric,
                    'nature' => $row->nature, 'status' => $row->status, 'circuit' => $row->circuit, 'eqtd' => $row->eqtd,
                    'data' => $row->data !== null ? json_decode((string) $row->data, true) : null,
                    'date' => transform::datetime($row->timemodified)];
            }
            $sql = "SELECT d.id, c.label, d.scope, d.rubric, d.action, d.circuit, d.reason, d.revoked, d.timecreated
                      FROM {ose_verif_decision} d
                      JOIN {ose_agent} a ON a.id = d.agentid
                      JOIN {ose_campaign} c ON c.id = d.campaignid
                     WHERE c.oseid = :oseid AND a.userid = :userid
                  ORDER BY d.timecreated, d.id";
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                $verification['decisions'][] = ['campaign' => $row->label, 'scope' => $row->scope, 'rubric' => $row->rubric,
                    'action' => $row->action, 'circuit' => $row->circuit, 'reason' => $row->reason,
                    'revoked' => transform::yesno($row->revoked), 'date' => transform::datetime($row->timecreated)];
            }
            $sql = "SELECT r.id, c.label, r.type, r.ref, r.rubric, r.data, r.eqtd, r.circuit, r.reason, r.revoked, r.timecreated
                      FROM {ose_arbitration} r
                      JOIN {ose_agent} a ON a.id = r.agentid
                      JOIN {ose_campaign} c ON c.id = r.campaignid
                     WHERE c.oseid = :oseid AND a.userid = :userid
                  ORDER BY r.timecreated, r.id";
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id]) as $row) {
                // Les pièces justificatives : leur description et leur empreinte, les fichiers à côté.
                $pieces = [];
                foreach ($DB->get_records('ose_arbitration_piece', ['arbitrationid' => $row->id], 'id') as $piece) {
                    $pieces[] = ['filename' => $piece->filename, 'description' => $piece->description,
                        'sha256' => $piece->sha256, 'date' => transform::datetime($piece->timecreated)];
                }
                $verification['arbitrations'][] = ['campaign' => $row->label, 'type' => $row->type, 'ref' => $row->ref,
                    'rubric' => $row->rubric, 'data' => $row->data !== null ? json_decode((string) $row->data, true) : null,
                    'eqtd' => $row->eqtd, 'circuit' => $row->circuit, 'reason' => $row->reason,
                    'revoked' => transform::yesno($row->revoked), 'date' => transform::datetime($row->timecreated),
                    'pieces' => $pieces];
                if ($pieces) {
                    $writer->export_area_files(
                        [get_string('privacy:path:arbitrationpieces', 'mod_ose'), (string) $row->id],
                        'mod_ose',
                        \mod_ose\local\verification\arbitration_evidence::AREA,
                        (int) $row->id
                    );
                }
            }
            $sql = "SELECT r.id, c.label, r.question, r.answer, r.comment, r.state, r.timecreated, r.timeanswered
                      FROM {ose_confirm_request} r
                      JOIN {ose_campaign} c ON c.id = r.campaignid
                      JOIN {ose_agent} a ON a.id = r.agentid
                     WHERE c.oseid = :oseid AND (r.userid = :userid OR a.userid = :agentuserid)
                  ORDER BY r.timecreated, r.id";
            foreach ($DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $user->id, 'agentuserid' => $user->id]) as $row) {
                $verification['requests'][] = ['campaign' => $row->label, 'question' => $row->question,
                    'answer' => $row->answer, 'comment' => $row->comment, 'state' => $row->state,
                    'date' => transform::datetime($row->timecreated),
                    'answered' => $row->timeanswered ? transform::datetime($row->timeanswered) : null];
            }
            if ($lines || $declarations || $history || $results) {
                $writer->export_data([get_string('privacy:path:declaration', 'mod_ose')], (object) ['lines' => $lines,
                    'declarations' => $declarations, 'history' => $history, 'results' => $results]);
            }
            if ($verification) {
                $writer->export_data([get_string('privacy:path:verification', 'mod_ose')], (object) $verification);
            }
            $outputs = self::export_outputs($oseid, (int) $user->id);
            if ($outputs) {
                $writer->export_data([get_string('privacy:path:outputs', 'mod_ose')], (object) $outputs);
            }
            $activities = self::export_activities($oseid, (int) $user->id);
            if ($activities) {
                $writer->export_data([get_string('privacy:path:activities', 'mod_ose')], (object) $activities);
            }
            self::export_proofs($writer, $context, $oseid, (int) $user->id);
            self::export_cneca_files($writer, $oseid, (int) $user->id);

            $entries = [];
            foreach ($DB->get_records('ose_log', ['oseid' => $oseid, 'userid' => $user->id], 'timecreated, id') as $row) {
                $entries[] = [
                    'date' => transform::datetime($row->timecreated),
                    'action' => $row->action,
                    'detail' => $row->detail,
                ];
            }
            if ($entries) {
                $writer->export_data([get_string('privacy:path:journal', 'mod_ose')], (object) ['entries' => $entries]);
            }
        }
    }

    /**
     * Ses sorties : OSE mis à disposition, réclamations et leur fil, tableaux CNECA édités et
     * corrections de leur ventilation.
     *
     * @param int $oseid Instance.
     * @param int $userid Utilisateur.
     * @return array
     */
    private static function export_outputs(int $oseid, int $userid): array {
        global $DB;

        $outputs = [];
        $params = ['oseid' => $oseid, 'userid' => $userid];
        $join = "JOIN {ose_agent} a ON a.id = t.agentid JOIN {ose_campaign} c ON c.id = t.campaignid
                 WHERE c.oseid = :oseid AND a.userid = :userid";
        foreach ($DB->get_records_sql("SELECT t.*, c.label FROM {ose_individual} t $join ORDER BY t.id", $params) as $row) {
            $outputs['individual'][] = ['campaign' => $row->label, 'figures' => json_decode((string) $row->figures, true),
                'published' => transform::datetime($row->timepublished),
                'claimdue' => $row->claimdue ? transform::datetime($row->claimdue) : null];
        }
        $sql = "SELECT t.*, c.label FROM {ose_claim} t JOIN {ose_campaign} c ON c.id = t.campaignid
             LEFT JOIN {ose_agent} a ON a.id = t.agentid
                 WHERE c.oseid = :oseid AND (a.userid = :userid OR t.userid = :author OR t.decidedby = :decider)
              ORDER BY t.id";
        foreach ($DB->get_records_sql($sql, $params + ['author' => $userid, 'decider' => $userid]) as $row) {
            $messages = [];
            foreach ($DB->get_records('ose_claim_message', ['claimid' => $row->id], 'timecreated, id') as $message) {
                $messages[] = ['mine' => transform::yesno((int) $message->userid === $userid), 'message' => $message->message,
                    'date' => transform::datetime($message->timecreated)];
            }
            $outputs['claims'][] = ['campaign' => $row->label, 'state' => $row->state, 'decision' => $row->decision,
                'date' => transform::datetime($row->timecreated), 'messages' => $messages];
        }
        foreach ($DB->get_records_sql("SELECT t.*, c.label FROM {ose_cneca_edition} t $join ORDER BY t.id", $params) as $row) {
            $outputs['cneca'][] = ['campaign' => $row->label, 'code' => $row->token,
                'date' => transform::datetime($row->timecreated)];
        }
        foreach ($DB->get_records_sql("SELECT t.*, c.label FROM {ose_cneca_fix} t $join ORDER BY t.id", $params) as $row) {
            $outputs['cnecafixes'][] = ['campaign' => $row->label, 'ref' => $row->ref, 'row' => $row->rowid,
                'column' => $row->colid, 'reason' => $row->reason, 'revoked' => transform::yesno($row->revoked),
                'date' => transform::datetime($row->timecreated)];
        }
        $sql = "SELECT t.*, c.label FROM {ose_export} t JOIN {ose_campaign} c ON c.id = t.campaignid
                 WHERE c.oseid = :oseid AND t.userid = :userid ORDER BY t.id";
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $outputs['exports'][] = ['campaign' => $row->label, 'kind' => $row->kind, 'filename' => $row->filename,
                'date' => transform::datetime($row->timecreated)];
        }
        return $outputs;
    }

    /**
     * Ses missions, ses référents de stage et ses rôles de thèse (comme enseignant ou comme
     * étudiant).
     *
     * @param int $oseid Instance.
     * @param int $userid Utilisateur.
     * @return array
     */
    private static function export_activities(int $oseid, int $userid): array {
        global $DB;

        $activities = [];
        $params = ['oseid' => $oseid, 'userid' => $userid];
        $sql = "SELECT t.*, m.label AS mission, c.label
                  FROM {ose_mission_agent} t
                  JOIN {ose_mission} m ON m.id = t.missionid
                  JOIN {ose_agent} a ON a.id = t.agentid
                  JOIN {ose_campaign} c ON c.id = t.campaignid
                 WHERE c.oseid = :oseid AND a.userid = :userid
              ORDER BY t.id";
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $activities['missions'][] = ['campaign' => $row->label, 'mission' => $row->mission, 'eqtd' => $row->eqtd,
                'share' => $row->share, 'c2points' => $row->c2points, 'comment' => $row->comment];
        }
        // Son prévisionnel amont, ligne à ligne, avec les décisions de la direction.
        $sql = "SELECT t.*, c.label
                  FROM {ose_plan_line} t
                  JOIN {ose_agent} a ON a.id = t.agentid
                  JOIN {ose_campaign} c ON c.id = t.campaignid
                 WHERE c.oseid = :oseid AND a.userid = :userid
              ORDER BY t.id";
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $activities['plan'][] = ['campaign' => $row->label, 'rubric' => $row->rubric, 'origin' => $row->origin,
                'data' => json_decode((string) $row->data, true), 'deleted' => transform::yesno((bool) $row->deleted),
                'state' => $row->state, 'reason' => $row->reason];
        }
        // Les changements des sources sur ses lignes publiées, et ce qu'il en a décidé.
        $sql = "SELECT t.*, c.label
                  FROM {ose_line_change} t
                  JOIN {ose_agent} a ON a.id = t.agentid
                  JOIN {ose_campaign} c ON c.id = t.campaignid
                 WHERE c.oseid = :oseid AND a.userid = :userid
              ORDER BY t.id";
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $activities['linechanges'][] = ['campaign' => $row->label, 'ref' => $row->ref, 'kind' => $row->kind,
                'source' => json_decode((string) $row->sourcedata, true), 'yours' => json_decode((string) $row->linedata, true),
                'state' => $row->state, 'date' => transform::datetime($row->timecreated),
                'decided' => $row->timedecided ? transform::datetime($row->timedecided) : ''];
        }
        // Son dossier permanent, entrée par entrée, avec l'historique de chacune.
        $records = $DB->get_records('ose_record', ['oseid' => $oseid, 'userid' => $userid], 'id');
        $histories = [];
        if ($records) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($records), SQL_PARAMS_NAMED);
            foreach ($DB->get_records_select('ose_record_history', "recordid $insql", $inparams, 'id') as $entry) {
                $histories[$entry->recordid][] = ['action' => $entry->action,
                    'before' => json_decode((string) $entry->olddata, true),
                    'after' => json_decode((string) $entry->newdata, true), 'date' => transform::datetime($entry->timecreated)];
            }
        }
        foreach ($records as $row) {
            $activities['records'][] = ['rubric' => $row->rubric, 'data' => json_decode((string) $row->data, true),
                'start' => transform::date($row->startdate), 'end' => $row->enddate ? transform::date($row->enddate) : '',
                'origin' => $row->origin, 'state' => $row->state,
                'validated' => $row->validated ? transform::datetime($row->validated) : '',
                'history' => $histories[$row->id] ?? []];
        }
        $where = "WHERE c.oseid = :oseid AND (t.teacherid = :teacher OR t.studentid = :student) ORDER BY t.id";
        $params = ['oseid' => $oseid, 'teacher' => $userid, 'student' => $userid];
        $sql = "SELECT t.*, c.label FROM {ose_referent} t JOIN {ose_campaign} c ON c.id = t.campaignid $where";
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $activities['referents'][] = ['campaign' => $row->label, 'promotion' => $row->stagename,
                'student' => $row->studentname, 'teacher' => $row->teachername,
                'snapshot' => transform::datetime($row->timesnapshot)];
        }
        $sql = "SELECT t.*, c.label FROM {ose_thesis_role} t JOIN {ose_campaign} c ON c.id = t.campaignid $where";
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $activities['theses'][] = ['campaign' => $row->label, 'student' => $row->studentname, 'title' => $row->title,
                'defence' => transform::datetime($row->defensedate), 'role' => $row->role, 'teacher' => $row->teachername,
                'snapshot' => transform::datetime($row->timesnapshot)];
        }
        return $activities;
    }

    /**
     * Ses preuves de formation, jointes à ses lignes de déclaration.
     *
     * @param \core_privacy\local\request\content_writer $writer Écrivain.
     * @param \context $context Contexte.
     * @param int $oseid Instance.
     * @param int $userid Utilisateur.
     */
    private static function export_proofs($writer, \context $context, int $oseid, int $userid): void {
        global $DB;

        $sql = "SELECT l.id
                  FROM {ose_line} l
                  JOIN {ose_agent} a ON a.id = l.agentid
                  JOIN {ose_campaign} c ON c.id = l.campaignid
                 WHERE c.oseid = :oseid AND a.userid = :userid";
        foreach ($DB->get_fieldset_sql($sql, ['oseid' => $oseid, 'userid' => $userid]) as $lineid) {
            $writer->export_area_files(
                [get_string('privacy:path:proofs', 'mod_ose'), (string) $lineid],
                'mod_ose',
                \mod_ose\local\activity\proof::AREA,
                (int) $lineid
            );
        }
    }

    /**
     * Ses tableaux CNECA édités (PDF), une édition par dossier.
     *
     * @param \core_privacy\local\request\content_writer $writer Écrivain.
     * @param int $oseid Instance.
     * @param int $userid Utilisateur.
     */
    private static function export_cneca_files($writer, int $oseid, int $userid): void {
        global $DB;

        $sql = "SELECT e.id
                  FROM {ose_cneca_edition} e
                  JOIN {ose_agent} a ON a.id = e.agentid
                  JOIN {ose_campaign} c ON c.id = e.campaignid
                 WHERE c.oseid = :oseid AND a.userid = :userid";
        foreach ($DB->get_fieldset_sql($sql, ['oseid' => $oseid, 'userid' => $userid]) as $editionid) {
            $writer->export_area_files(
                [get_string('privacy:path:cneca', 'mod_ose'), (string) $editionid],
                'mod_ose',
                \mod_ose\local\output\cneca::AREA,
                (int) $editionid
            );
        }
    }

    /**
     * Contexte du module d'une instance.
     *
     * @param int $oseid Instance.
     * @return \context_module|null
     */
    private static function module_context(int $oseid): ?\context_module {
        $cm = get_coursemodule_from_instance('ose', $oseid);
        return $cm ? \context_module::instance($cm->id) : null;
    }

    /**
     * Efface ou dissocie les données de tous les utilisateurs d'un contexte.
     *
     * @param \context $context Contexte.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        $oseid = self::instance_id($context);
        if ($oseid) {
            self::forget($oseid, null);
        }
    }

    /**
     * Efface ou dissocie les données d'un utilisateur dans des contextes.
     *
     * @param approved_contextlist $contextlist Contextes approuvés.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            $oseid = self::instance_id($context);
            if ($oseid) {
                self::forget($oseid, [$contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Efface ou dissocie les données de plusieurs utilisateurs dans un contexte.
     *
     * @param approved_userlist $userlist Utilisateurs approuvés.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $oseid = self::instance_id($userlist->get_context());
        if ($oseid && $userlist->get_userids()) {
            self::forget($oseid, $userlist->get_userids());
        }
    }

    /**
     * Applique la règle de suppression à une instance.
     *
     * @param int $oseid Instance du module.
     * @param int[]|null $userids Utilisateurs concernés, nul pour tous.
     */
    private static function forget(int $oseid, ?array $userids): void {
        global $DB;

        $campaignids = $DB->get_fieldset_select('ose_campaign', 'id', 'oseid = ?', [$oseid]);
        [$campsql, $campparams] = $DB->get_in_or_equal($campaignids ?: [0], SQL_PARAMS_NAMED, 'camp');
        $deptsql = "deptid IN (SELECT d.id FROM {ose_dept} d WHERE d.campaignid $campsql)";

        // Clause « cet utilisateur », propre à chaque champ ; vraie pour tous quand $userids est nul.
        $who = static function (string $field) use ($DB, $userids): array {
            if ($userids === null) {
                return ['1 = 1', []];
            }
            [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, $field);
            return ["$field $sql", $params];
        };

        // Les noms lus dans les sources sans agent ne sont rattachés à personne : ils partent avec
        // l'effacement de toute l'instance.
        if ($userids === null) {
            $DB->delete_records_select('ose_unmatched', "campaignid $campsql", $campparams);
        }

        // Ce qui appartient à l'agent : effacé.
        [$usersql, $userparams] = $who('userid');
        $DB->delete_records_select('ose_reopening', "campaignid $campsql AND $usersql", $campparams + $userparams);
        $DB->delete_records_select('ose_dept_head', "$deptsql AND $usersql", $campparams + $userparams);
        [$depsql, $depparams] = $who('depositorid');
        $DB->set_field_select('ose_source_def', 'depositorid', null, "campaignid $campsql AND $depsql", $campparams + $depparams);
        // Lignes du journal qui parlent de l'agent : la référence à sa personne est retirée.
        [$objsql, $objparams] = $who('objectid');
        $DB->set_field_select(
            'ose_log',
            'objectid',
            0,
            "oseid = :oseid AND objecttype = 'user' AND $objsql",
            ['oseid' => $oseid] + $objparams
        );

        // Les courriels qu'il a reçus : effacés. Ses dépôts sont des pièces de la campagne : ils
        // restent, sans son nom ; seuls ses brouillons disparaissent.
        $DB->delete_records_select('ose_notification', "oseid = :oseid AND $usersql", ['oseid' => $oseid] + $userparams);
        $DB->delete_records_select(
            'ose_source_batch',
            "campaignid $campsql AND state = :draft AND $usersql",
            $campparams + $userparams + ['draft' => 'draft']
        );
        $DB->set_field_select('ose_source_batch', 'userid', 0, "campaignid $campsql AND $usersql", $campparams + $userparams);
        [$sql, $params] = $who('decidedby');
        $DB->set_field_select('ose_source_batch', 'decidedby', 0, "campaignid $campsql AND $sql", $campparams + $params);
        [$sql, $params] = $who('usermodified');
        $DB->set_field_select('ose_mail_template', 'usermodified', 0, "oseid = :oseid AND $sql", ['oseid' => $oseid] + $params);
        $DB->set_field_select('ose_hp_rule', 'usermodified', 0, "campaignid $campsql AND $sql", $campparams + $params);
        $DB->set_field_select('ose_line_reassign', 'usermodified', 0, "campaignid $campsql AND $sql", $campparams + $params);
        foreach (['proposerid', 'arbiterid'] as $field) {
            [$sql, $params] = $who($field);
            $DB->set_field_select('ose_reassign_proposal', $field, 0, "campaignid $campsql AND $sql", $campparams + $params);
        }
        $proposalsql = "proposalid IN (SELECT p.id FROM {ose_reassign_proposal} p WHERE p.campaignid $campsql)";
        $DB->delete_records_select('ose_reassign_ask', "$proposalsql AND $usersql", $campparams + $userparams);

        // Sa fiche d'agent, avec les alias et les lignes de source qui la désignent, ses brouillons et ses imports.
        $agentsql = "campaignid $campsql AND $usersql";
        $DB->delete_records_select(
            'ose_source_line',
            "agentid IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)",
            $campparams + $userparams
        );
        $DB->delete_records_select(
            'ose_alias',
            "agentid IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)",
            $campparams + $userparams
        );
        // Les réattributions qui le désignent, d'un côté ou de l'autre, disparaissent avec sa fiche.
        foreach (['fromagentid', 'toagentid'] as $field) {
            $DB->delete_records_select(
                'ose_line_reassign',
                "$field IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)",
                $campparams + $userparams
            );
        }
        $DB->delete_records_select(
            'ose_reassign_ask',
            "agentid IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)",
            $campparams + $userparams
        );
        // Ses preuves de formation partent avec ses lignes ; ses affectations de mission avec sa fiche.
        $context = self::module_context($oseid);
        if ($context) {
            $lineids = $DB->get_fieldset_select(
                'ose_line',
                'id',
                "agentid IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)",
                $campparams + $userparams
            );
            foreach ($lineids as $lineid) {
                get_file_storage()->delete_area_files(
                    $context->id,
                    'mod_ose',
                    \mod_ose\local\activity\proof::AREA,
                    (int) $lineid
                );
            }
            // Les pièces des arbitrages qui le concernent partent avec eux : la conservation des
            // preuves cède devant l'effacement de ses données.
            $arbitrationids = $DB->get_fieldset_select(
                'ose_arbitration',
                'id',
                "agentid IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)",
                $campparams + $userparams
            );
            foreach ($arbitrationids as $arbitrationid) {
                get_file_storage()->delete_area_files(
                    $context->id,
                    'mod_ose',
                    \mod_ose\local\verification\arbitration_evidence::AREA,
                    (int) $arbitrationid
                );
            }
        }
        $DB->delete_records_select(
            'ose_mission_agent',
            "agentid IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)",
            $campparams + $userparams
        );
        // Les instantanés qui le nomment, comme enseignant ou comme étudiant : effacés.
        foreach (['ose_referent', 'ose_thesis_role'] as $table) {
            foreach (['studentid', 'teacherid'] as $field) {
                [$sql, $params] = $who($field);
                $DB->delete_records_select($table, "campaignid $campsql AND $sql", $campparams + $params);
            }
        }
        // Sa déclaration préremplie, publiée et de travail, avec les propositions qui le concernent.
        foreach (
            ['ose_prefill_line', 'ose_prefill_proposal', 'ose_line', 'ose_line_initial', 'ose_publication', 'ose_line_history',
                'ose_declaration', 'ose_result', 'ose_recalc_item', 'ose_verif_line', 'ose_verif_decision', 'ose_verif_agent',
                'ose_confirm_request', 'ose_arbitration_piece', 'ose_arbitration', 'ose_individual', 'ose_cneca_fix',
                'ose_plan_line', 'ose_plan',
                'ose_line_change'] as $table
        ) {
            $DB->delete_records_select(
                $table,
                "agentid IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)",
                $campparams + $userparams
            );
        }
        // Ses réclamations, leurs fils, et ses tableaux CNECA édités avec leurs PDF.
        $agentin = "agentid IN (SELECT a.id FROM {ose_agent} a WHERE a.$agentsql)";
        $DB->delete_records_select(
            'ose_claim_message',
            "claimid IN (SELECT t.id FROM {ose_claim} t WHERE t.$agentin)",
            $campparams + $userparams
        );
        $DB->delete_records_select('ose_claim', $agentin, $campparams + $userparams);
        $editions = $DB->get_fieldset_select('ose_cneca_edition', 'id', $agentin, $campparams + $userparams);
        if ($context) {
            $storage = get_file_storage();
            foreach ($editions as $editionid) {
                $storage->delete_area_files($context->id, 'mod_ose', \mod_ose\local\output\cneca::AREA, (int) $editionid);
            }
        }
        $DB->delete_records_select('ose_cneca_edition', $agentin, $campparams + $userparams);
        if ($userids === null && $context) {
            // Tout le contexte : les exports, qui portent les données de tous les agents, partent aussi.
            get_file_storage()->delete_area_files($context->id, 'mod_ose', \mod_ose\local\output\export_manager::AREA);
            $DB->delete_records_select('ose_export', "campaignid $campsql", $campparams);
        }
        $DB->delete_records_select('ose_agent', $agentsql, $campparams + $userparams);
        $DB->delete_records_select('ose_config_draft', $agentsql, $campparams + $userparams);
        $DB->delete_records_select('ose_import', "oseid = :oseid AND $usersql", ['oseid' => $oseid] + $userparams);

        // Ce qu'il a fait comme gestionnaire : dissocié.
        [$modsql, $modparams] = $who('usermodified');
        foreach (['ose_agent', 'ose_alias', 'ose_config', 'ose_mission', 'ose_mission_agent'] as $table) {
            $DB->set_field_select($table, 'usermodified', 0, "campaignid $campsql AND $modsql", $campparams + $modparams);
        }
        $DB->set_field_select('ose_line', 'usermodified', 0, "campaignid $campsql AND $modsql", $campparams + $modparams);
        $DB->set_field_select('ose_declaration', 'usermodified', 0, "campaignid $campsql AND $modsql", $campparams + $modparams);
        [$sql, $params] = $who('submittedby');
        $DB->set_field_select('ose_declaration', 'submittedby', 0, "campaignid $campsql AND $sql", $campparams + $params);
        $DB->set_field_select('ose_line_history', 'userid', 0, "campaignid $campsql AND $usersql", $campparams + $userparams);
        $DB->set_field_select('ose_prefill_run', 'userid', 0, "campaignid $campsql AND $usersql", $campparams + $userparams);
        $DB->set_field_select('ose_publication', 'userid', 0, "campaignid $campsql AND $usersql", $campparams + $userparams);
        $DB->set_field_select('ose_recalc_run', 'userid', 0, "campaignid $campsql AND $usersql", $campparams + $userparams);
        [$sql, $params] = $who('confirmedby');
        $DB->set_field_select('ose_recalc_run', 'confirmedby', 0, "campaignid $campsql AND $sql", $campparams + $params);
        // Ses décisions, demandes et arbitrages de validateur : dissociés ; les demandes qu'il a
        // reçues sur d'autres agents : leur réponse reste, sans son nom.
        $DB->set_field_select('ose_verif_line', 'usermodified', 0, "campaignid $campsql AND $modsql", $campparams + $modparams);
        foreach (
            ['ose_verif_decision' => ['userid', 'revokedby'], 'ose_verif_agent' => ['userid', 'reopenedby'],
                'ose_confirm_request' => ['userid', 'askedby'], 'ose_arbitration' => ['userid', 'revokedby'],
                'ose_arbitration_piece' => ['userid'],
                'ose_export' => ['userid'], 'ose_individual' => ['userid'], 'ose_claim' => ['userid', 'decidedby', 'filedby'],
                'ose_cneca_edition' => ['userid'], 'ose_cneca_fix' => ['userid', 'revokedby']] as $table => $fields
        ) {
            foreach ($fields as $field) {
                [$sql, $params] = $who($field);
                $DB->set_field_select($table, $field, 0, "campaignid $campsql AND $sql", $campparams + $params);
            }
        }
        $DB->set_field_select('ose_claim_message', 'userid', 0, "claimid IN (SELECT t.id FROM {ose_claim} t
            WHERE t.campaignid $campsql) AND $usersql", $campparams + $userparams);
        [$sql, $params] = $who('decidedby');
        $DB->set_field_select('ose_prefill_proposal', 'decidedby', 0, "campaignid $campsql AND $sql", $campparams + $params);
        [$sql, $params] = $who('createdby');
        $DB->set_field_select('ose_reopening', 'createdby', 0, "campaignid $campsql AND $sql", $campparams + $params);
        $DB->set_field_select('ose_log', 'userid', 0, "oseid = :oseid AND $usersql", ['oseid' => $oseid] + $userparams);
        foreach (['stateuser', 'forecastuser', 'planuser', 'usermodified'] as $field) {
            [$sql, $params] = $who($field);
            $DB->set_field_select('ose_campaign', $field, 0, "oseid = :oseid AND $sql", ['oseid' => $oseid] + $params);
        }
        // Son dossier permanent : effacé avec son historique ; ce qu'il a saisi au dossier des autres : dissocié.
        if ($userids !== null) {
            [$ownsql, $ownparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'own');
            $recordsql = "recordid IN (SELECT r.id FROM {ose_record} r WHERE r.oseid = :oseid AND r.userid $ownsql)";
            $DB->delete_records_select('ose_record_history', $recordsql, ['oseid' => $oseid] + $ownparams);
            $DB->delete_records_select('ose_record', "oseid = :oseid AND userid $ownsql", ['oseid' => $oseid] + $ownparams);
        }
        foreach (['createdby', 'usermodified', 'validatedby'] as $field) {
            [$sql, $params] = $who($field);
            $DB->set_field_select('ose_record', $field, 0, "oseid = :oseid AND $sql", ['oseid' => $oseid] + $params);
        }
        $DB->set_field_select('ose_record_history', 'userid', 0, "recordid IN (SELECT r.id FROM {ose_record} r
            WHERE r.oseid = :oseid) AND $usersql", ['oseid' => $oseid] + $userparams);
        if ($userids === null) {
            $DB->delete_records_select(
                'ose_record_history',
                'recordid IN (SELECT r.id FROM {ose_record} r WHERE r.oseid = :oseid)',
                ['oseid' => $oseid]
            );
            $DB->delete_records('ose_record', ['oseid' => $oseid]);
        }
        // Ce qu'il a décidé ou modifié dans le prévisionnel amont des autres : dissocié.
        $userfields = ['ose_plan' => ['submittedby', 'decidedby'], 'ose_plan_line' => ['decidedby', 'usermodified'],
            'ose_line_change' => ['decidedby']];
        foreach ($userfields as $table => $fields) {
            foreach ($fields as $field) {
                [$sql, $params] = $who($field);
                $DB->set_field_select($table, $field, 0, "campaignid $campsql AND $sql", $campparams + $params);
            }
        }
    }
}
