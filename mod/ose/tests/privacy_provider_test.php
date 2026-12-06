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

namespace mod_ose;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_ose\local\campaign_manager;
use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\decision_manager;
use mod_ose\local\verification\vocabulary;
use mod_ose\privacy\provider;

/**
 * Tests du fournisseur de confidentialité : ce qui appartient à l'agent est effacé, ce qu'a fait le
 * gestionnaire est dissocié.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\privacy\provider
 */
final class privacy_provider_test extends \advanced_testcase {
    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \context_module Contexte de l'activité. */
    private $context;

    /** @var \stdClass Gestionnaire. */
    private $manager;

    /** @var \stdClass Agent, responsable de département et déposant. */
    private $agent;

    /** @var \stdClass Campagne en vérification. */
    private $campaign;

    /**
     * Prépare une campagne menée par un gestionnaire, et un agent qui porte des responsabilités.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->manager = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->agent = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->context = \context_module::instance($this->ose->cmid);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');

        $this->setUser($this->manager);
        $this->campaign = $generator->create_campaign($this->ose, ['state' => 'verification']);
        $dept = $generator->create_dept($this->campaign);
        $generator->create_dept_head($dept, $this->agent->id);
        $generator->create_source_def($this->campaign, ['depositorid' => $this->agent->id]);
        campaign_manager::reopen_declaration($this->campaign->id, $this->agent->id, time() + DAYSECS, 'Oubli');
    }

    /**
     * Les deux personnes sont trouvées dans le contexte de l'activité, et lui seul.
     */
    public function test_contexts_and_users(): void {
        foreach ([$this->manager, $this->agent] as $user) {
            $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($user->id)->get_contextids());
        }
        $stranger = $this->getDataGenerator()->create_user();
        $this->assertSame([], provider::get_contexts_for_userid($stranger->id)->get_contextids());

        $userlist = new userlist($this->context, 'mod_ose');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->manager->id, $this->agent->id], $userlist->get_userids());
    }

    /**
     * L'export de l'agent contient sa réouverture et ses responsabilités ; celui du gestionnaire, son journal.
     */
    public function test_export(): void {
        $contextlist = new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]);
        provider::export_user_data($contextlist);
        $writer = writer::with_context($this->context);
        $reopenings = $writer->get_data([get_string('privacy:path:reopenings', 'mod_ose')]);
        $this->assertSame('Oubli', $reopenings->reopenings[0]['reason']);
        $responsibilities = $writer->get_data([get_string('privacy:path:responsibilities', 'mod_ose')]);
        $this->assertCount(1, $responsibilities->departments);
        $this->assertCount(1, $responsibilities->sources);
        $this->assertEmpty($writer->get_data([get_string('privacy:path:journal', 'mod_ose')]));

        writer::reset();
        $contextlist = new approved_contextlist($this->manager, 'mod_ose', [$this->context->id]);
        provider::export_user_data($contextlist);
        $journal = writer::with_context($this->context)->get_data([get_string('privacy:path:journal', 'mod_ose')]);
        $this->assertNotEmpty($journal->entries);
    }

    /**
     * Suppression de l'agent : réouverture et responsabilités effacées, campagne et journal conservés.
     */
    public function test_delete_agent(): void {
        global $DB;

        $logs = $DB->count_records('ose_log', ['oseid' => $this->ose->id]);
        provider::delete_data_for_user(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));

        $this->assertFalse($DB->record_exists('ose_reopening', ['userid' => $this->agent->id]));
        $this->assertFalse($DB->record_exists('ose_dept_head', ['userid' => $this->agent->id]));
        $this->assertFalse($DB->record_exists('ose_source_def', ['depositorid' => $this->agent->id]));
        // La source reste attendue : elle n'a simplement plus de déposant.
        $this->assertSame(1, $DB->count_records('ose_source_def', ['campaignid' => $this->campaign->id]));
        $this->assertSame($logs, $DB->count_records('ose_log', ['oseid' => $this->ose->id]));
        $this->assertFalse($DB->record_exists('ose_log', ['objecttype' => 'user', 'objectid' => $this->agent->id]));
        $this->assertEquals($this->manager->id, $DB->get_field('ose_campaign', 'stateuser', ['id' => $this->campaign->id]));
    }

    /**
     * Suppression du gestionnaire : ses actions sont dissociées, rien de l'agent ni de la campagne ne bouge.
     */
    public function test_delete_manager(): void {
        global $DB;

        $logs = $DB->count_records('ose_log', ['oseid' => $this->ose->id]);
        $userlist = new approved_userlist($this->context, 'mod_ose', [$this->manager->id]);
        provider::delete_data_for_users($userlist);

        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id], '*', MUST_EXIST);
        $this->assertSame('verification', $campaign->state);
        $this->assertEquals(0, $campaign->stateuser);
        $this->assertEquals(0, $campaign->usermodified);
        $this->assertSame($logs, $DB->count_records('ose_log', ['oseid' => $this->ose->id]));
        $this->assertFalse($DB->record_exists('ose_log', ['userid' => $this->manager->id]));
        $reopening = $DB->get_record('ose_reopening', ['userid' => $this->agent->id], '*', MUST_EXIST);
        $this->assertEquals(0, $reopening->createdby);
        $this->assertTrue($DB->record_exists('ose_dept_head', ['userid' => $this->agent->id]));
    }

    /**
     * Suppression de tous dans le contexte ; une autre activité n'est pas touchée.
     */
    public function test_delete_all_in_context(): void {
        global $DB;

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $elsewhere = $generator->create_campaign($other);
        $generator->create_dept_head($generator->create_dept($elsewhere), $this->agent->id);

        provider::delete_data_for_all_users_in_context($this->context);

        $this->assertSame(0, $DB->count_records('ose_reopening', ['campaignid' => $this->campaign->id]));
        $this->assertSame(0, $DB->count_records_select('ose_log', 'oseid = ? AND userid <> 0', [$this->ose->id]));
        $this->assertSame(1, $DB->count_records('ose_dept_head', ['userid' => $this->agent->id]));
        $this->assertNotEquals(0, $DB->get_field('ose_campaign', 'stateuser', ['id' => $elsewhere->id]));
    }

    /**
     * Référentiels : la fiche de l'agent, absences comprises, lui est exportée puis effacée ; ce
     * que le gestionnaire a enregistré est dissocié de lui sans être perdu.
     */
    public function test_referentials(): void {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $generator->create_campaign($this->ose, ['previousid' => $this->campaign->id]);
        $start = make_timestamp(2026, 3, 2);
        $sheet = $generator->create_agent($campaign, ['userid' => $this->agent->id, 'lastname' => 'Hébrard', 'onleave' => 1,
            'leavestart' => $start, 'leaveend' => $start + WEEKSECS, 'usermodified' => $this->manager->id]);
        $other = $generator->create_agent($campaign, ['lastname' => 'Vasseur', 'usermodified' => $this->manager->id]);
        (new \mod_ose\local\matching\name_matcher($campaign->id))->set_alias('E. Hébrard', 'agent', $sheet->id);
        $generator->create_config($campaign);
        \mod_ose\local\config\config_manager::save_draft($campaign, $this->manager->id, $generator->config_fixture());

        $contexts = provider::get_contexts_for_userid($this->agent->id)->get_contextids();
        $this->assertEquals([$this->context->id], $contexts);

        provider::export_user_data(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        $data = writer::with_context($this->context)->get_data([get_string('privacy:path:agent', 'mod_ose')]);
        $this->assertCount(1, $data->sheets);
        $this->assertSame('Hébrard', $data->sheets[0]['lastname']);
        $this->assertNotEmpty($data->sheets[0]['leavestart']);
        writer::reset();

        provider::delete_data_for_user(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        $this->assertFalse($DB->record_exists('ose_agent', ['id' => $sheet->id]));
        $this->assertFalse($DB->record_exists('ose_alias', ['campaignid' => $campaign->id]));
        $this->assertTrue($DB->record_exists('ose_agent', ['id' => $other->id]));

        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_ose', [$this->manager->id]));
        $this->assertEquals(0, $DB->get_field('ose_agent', 'usermodified', ['id' => $other->id]));
        $this->assertEquals(0, $DB->get_field('ose_config', 'usermodified', ['campaignid' => $campaign->id]));
        $this->assertSame(0, $DB->count_records('ose_config_draft', ['campaignid' => $campaign->id]));
        $this->assertSame(1, \mod_ose\local\config\config_manager::current_version($campaign->id));
    }

    /**
     * Dépôts de sources : le déposant retrouve ses dépôts et ses courriels à l'export ; à
     * l'effacement, ses dépôts restent à la campagne sans son nom, ses courriels et les lignes
     * qui parlent de lui disparaissent.
     */
    public function test_deposits(): void {
        global $DB;

        $this->redirectMessages();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        // Une seule campagne en cours par instance : la première est validée avant d'ouvrir la suivante.
        $generator->transition($this->campaign, campaign_manager::STATE_VALIDEE);
        $campaign = $generator->create_campaign($this->ose, ['previousid' => $this->campaign->id]);
        $generator->create_config($campaign);
        $sheet = $generator->create_agent($campaign, ['userid' => $this->agent->id, 'lastname' => 'Hébrard',
            'firstname' => 'Élodie']);
        $generator->create_agent($campaign, ['lastname' => 'Vasseur', 'firstname' => 'Joséphine']);
        $sourcedef = $generator->create_source_def($campaign, ['title' => 'Réunions', 'depositorid' => $this->agent->id]);
        $campaign = $generator->transition($campaign, campaign_manager::STATE_COLLECTE);
        $batch = $generator->create_batch($sourcedef, [['meeting' => 'Réunion A', 'date' => '10/02/2026', 'duration' => '2',
            'present' => 'Hébrard Élodie, Vasseur Joséphine']], ['userid' => $this->agent->id]);
        \mod_ose\local\source\batch_manager::reject($batch->id, 'À revoir');
        $draft = $generator->create_batch($sourcedef, [], ['userid' => $this->agent->id, 'state' => 'draft']);
        $this->assertSame(2, $DB->count_records('ose_source_line', ['batchid' => $batch->id]));

        $userids = array_map('intval', (function (): array {
            $userlist = new \core_privacy\local\request\userlist($this->context, 'mod_ose');
            provider::get_users_in_context($userlist);
            return $userlist->get_userids();
        })());
        $this->assertContains((int) $this->agent->id, $userids);

        provider::export_user_data(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        $data = writer::with_context($this->context)->get_data([get_string('privacy:path:deposits', 'mod_ose')]);
        $this->assertSame(['Réunions', 'Réunions'], array_column($data->deposits, 'source'));
        $this->assertSame('À revoir', $data->deposits[0]['rejectreason']);
        $notices = writer::with_context($this->context)->get_data([get_string('privacy:path:notifications', 'mod_ose')]);
        $this->assertSame(['opening', 'rejected'], array_column($notices->notifications, 'type'));
        writer::reset();

        // Deux réattributions : l'une désigne l'agent, l'autre a été décidée par le gestionnaire.
        $vasseur = $DB->get_field('ose_agent', 'id', ['campaignid' => $campaign->id, 'lastname' => 'Vasseur']);
        $reassign = ['campaignid' => $campaign->id, 'sourcedefid' => $sourcedef->id, 'summary' => 'Réunion A', 'rawname' => 'x',
            'keepboth' => 0, 'reason' => 'Erreur', 'usermodified' => $this->manager->id, 'timecreated' => time()];
        $DB->insert_record('ose_line_reassign', (object) (['linekey' => sha1('a'), 'fromagentid' => $vasseur,
            'toagentid' => $sheet->id] + $reassign));
        $otherid = $DB->insert_record('ose_line_reassign', (object) (['linekey' => sha1('b'), 'fromagentid' => null,
            'toagentid' => $vasseur] + $reassign));
        // Une proposition de l'agent, sur laquelle on l'a aussi consulté : exportée, puis dissociée.
        $proposalid = $DB->insert_record('ose_reassign_proposal', (object) ['campaignid' => $campaign->id,
            'toagentid' => $vasseur, 'coagentids' => '', 'keepboth' => 0, 'reason' => 'Mon cours', 'state' => 'pending',
            'proposerid' => $this->agent->id, 'arbiterid' => $this->manager->id, 'arbitercomment' => 'Vu',
            'timecreated' => time(), 'timemodified' => time()]);
        $DB->insert_record('ose_reassign_ask', (object) ['proposalid' => $proposalid, 'agentid' => $sheet->id,
            'userid' => $this->agent->id, 'answer' => 'no', 'comment' => 'Pas d\'accord', 'timeanswered' => time()]);
        provider::export_user_data(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        $exported = writer::with_context($this->context)->get_data([get_string('privacy:path:reassignments', 'mod_ose')]);
        $this->assertSame('Mon cours', $exported->proposals[0]['reason']);
        $this->assertSame('Pas d\'accord', $exported->proposals[0]['mycomment']);
        writer::reset();

        provider::delete_data_for_user(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        $this->assertSame([(int) $otherid], array_map('intval', array_keys($DB->get_records('ose_line_reassign'))));
        $this->assertEquals(0, $DB->get_field('ose_reassign_proposal', 'proposerid', ['id' => $proposalid]));
        $this->assertSame(0, $DB->count_records('ose_reassign_ask', ['proposalid' => $proposalid]));
        $kept = $DB->get_record('ose_source_batch', ['id' => $batch->id], '*', MUST_EXIST);
        $this->assertEquals(0, $kept->userid);
        $this->assertEquals($this->manager->id, $kept->decidedby);
        $this->assertFalse($DB->record_exists('ose_source_batch', ['id' => $draft->id]));
        $this->assertSame(0, $DB->count_records('ose_notification', ['userid' => $this->agent->id]));
        $this->assertFalse($DB->record_exists('ose_source_line', ['agentid' => $sheet->id]));
        $this->assertSame(1, $DB->count_records('ose_source_line', ['batchid' => $batch->id]));

        // Une règle de classement garde son contenu et perd le nom de qui l'a modifiée.
        $ruleid = $DB->insert_record('ose_hp_rule', (object) ['campaignid' => $batch->campaignid, 'sortorder' => 1,
            'name' => 'Règle', 'fields' => 'memo', 'pattern' => 'x', 'effect' => 'type', 'value' => 'V', 'altvalue' => '',
            'scopetypes' => '', 'scopecursus' => '', 'enabled' => 1, 'usermodified' => $this->manager->id,
            'timemodified' => time()]);
        $this->assertContains((int) $this->context->id, array_map('intval', provider::get_contexts_for_userid(
            $this->manager->id
        )->get_contextids()));

        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_ose', [$this->manager->id]));
        $this->assertEquals(0, $DB->get_field('ose_source_batch', 'decidedby', ['id' => $batch->id]));
        $this->assertEquals(0, $DB->get_field('ose_hp_rule', 'usermodified', ['id' => $ruleid]));
        $this->assertEquals(0, $DB->get_field('ose_line_reassign', 'usermodified', ['id' => $otherid]));
        $this->assertEquals(0, $DB->get_field('ose_reassign_proposal', 'arbiterid', ['id' => $proposalid]));
        $this->assertSame('Règle', $DB->get_field('ose_hp_rule', 'name', ['id' => $ruleid]));
    }

    /**
     * La déclaration de l'agent (lignes, historique, état, résultats) s'exporte puis s'efface ;
     * ce qu'un gestionnaire y a fait est dissocié de lui.
     */
    public function test_declaration(): void {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $generator->transition($this->campaign, campaign_manager::STATE_VALIDEE);
        $campaign = $generator->create_campaign($this->ose, ['previousid' => $this->campaign->id]);
        $generator->create_config($campaign, $generator->config_fixture('preset:2025-2026'));
        $sheet = $generator->create_agent($campaign, ['userid' => $this->agent->id]);
        $other = $generator->create_agent($campaign, []);
        $DB->update_record('ose_campaign', (object) ['id' => $campaign->id, 'state' => campaign_manager::STATE_DECLARATION,
            'declarationsdue' => time() + 10 * DAYSECS]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaign->id]);
        $values = ['intitule' => 'Cours', 'heures' => '2', 'type_heure' => 'TD', 'realise' => 'Oui'];
        $line = $generator->create_declaration_line($campaign, $sheet, $values);
        $kept = $generator->create_declaration_line($campaign, $other, $values);
        $this->setUser($this->agent);
        $editor = new \mod_ose\local\declaration\line_editor($campaign);
        $this->assertTrue($editor->save(
            (int) $line->id,
            1,
            ['realise' => 'Non', 'commentaire' => 'Pas fait'],
            (int) $this->agent->id
        )->saved);
        // Le gestionnaire a touché à la déclaration d'un autre agent.
        $DB->set_field('ose_declaration', 'usermodified', $this->manager->id, ['agentid' => $other->id]);
        // Il a lancé et confirmé un recalcul.
        $runid = $DB->insert_record('ose_recalc_run', (object) ['campaignid' => $campaign->id, 'configversion' => 1,
            'status' => 'applied', 'needsconfirm' => 1, 'position' => 0, 'agents' => 2, 'done' => 2,
            'userid' => $this->manager->id, 'confirmedby' => $this->manager->id, 'timecreated' => time(),
            'timemodified' => time()]);
        $this->assertTrue($DB->record_exists('ose_result', ['agentid' => $sheet->id]));
        $this->assertContains((int) $this->context->id, array_map('intval', provider::get_contexts_for_userid(
            $this->manager->id
        )->get_contextids()));

        $this->assertContains((int) $this->context->id, array_map('intval', provider::get_contexts_for_userid(
            $this->agent->id
        )->get_contextids()));
        provider::export_user_data(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        $data = writer::with_context($this->context)->get_data([get_string('privacy:path:declaration', 'mod_ose')]);
        $this->assertSame('Non', $data->lines[0]['values']['realise']);
        $this->assertSame('tocomplete', $data->declarations[0]['state']);
        $this->assertSame('update', $data->history[0]['action']);
        $this->assertNotEmpty($data->results);
        $this->assertContains('obligation_service', array_column($data->results, 'item'));
        writer::reset();

        provider::delete_data_for_user(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        foreach (['ose_line', 'ose_line_history', 'ose_declaration', 'ose_result'] as $table) {
            $this->assertSame(0, $DB->count_records($table, ['agentid' => $sheet->id]), $table);
        }
        $this->assertTrue($DB->record_exists('ose_line', ['id' => $kept->id]));

        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_ose', [$this->manager->id]));
        $this->assertEquals(0, $DB->get_field('ose_declaration', 'usermodified', ['agentid' => $other->id]));
        $run = $DB->get_record('ose_recalc_run', ['id' => $runid]);
        $this->assertEquals(0, $run->userid);
        $this->assertEquals(0, $run->confirmedby);
    }

    /**
     * La vérification de l'agent (lignes, décisions, arbitrages, demandes reçues) s'exporte puis
     * s'efface ; le validateur est dissocié de ce qu'il a décidé chez un autre agent.
     */
    public function test_verification(): void {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $generator->create_config($this->campaign, $generator->config_fixture('preset:2025-2026'));
        $sheet = $generator->create_agent($this->campaign, ['userid' => $this->agent->id]);
        $other = $generator->create_agent($this->campaign, []);
        $values = ['cursus' => 'IUT', 'module' => 'M1', 'intitule' => 'Cours', 'heures' => '4', 'type_heure' => 'TD',
            'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée', 'realise' => 'Oui'];
        $line = $generator->create_declaration_line($this->campaign, $sheet, $values);
        $kept = $generator->create_declaration_line($this->campaign, $other, $values);
        $generator->submit_declaration($this->campaign, $sheet);
        $generator->submit_declaration($this->campaign, $other);
        $row = $DB->get_record('ose_verif_line', ['lineid' => $line->id], '*', MUST_EXIST);
        $otherrow = $DB->get_record('ose_verif_line', ['lineid' => $kept->id], '*', MUST_EXIST);
        decision_manager::decide(
            $this->campaign,
            [$row->id => $row->version],
            vocabulary::ACTION_CONFIRM,
            '',
            [
            'recipient' => vocabulary::RECIPIENT_AGENT, 'userid' => $this->agent->id, 'question' => 'Assuré ?'],
            'Doute',
            (int) $this->manager->id
        );
        decision_manager::decide(
            $this->campaign,
            [$otherrow->id => $otherrow->version],
            vocabulary::ACTION_REFUSE,
            '',
            [],
            'Doublon',
            (int) $this->manager->id
        );
        arbitration_manager::record(
            $this->campaign,
            (int) $sheet->id,
            vocabulary::ARBITRATION_LEAVE,
            ['eqtd' => '20'],
            'Congé',
            (int) $this->manager->id
        );

        $this->assertContains((int) $this->context->id, array_map('intval', provider::get_contexts_for_userid(
            $this->manager->id
        )->get_contextids()));
        provider::export_user_data(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        $data = writer::with_context($this->context)->get_data([get_string('privacy:path:verification', 'mod_ose')]);
        $this->assertSame(vocabulary::STATUS_WAITING, $data->lines[0]['status']);
        $this->assertSame(vocabulary::ACTION_CONFIRM, $data->decisions[0]['action']);
        $this->assertSame(vocabulary::ARBITRATION_LEAVE, $data->arbitrations[0]['type']);
        $this->assertSame('Assuré ?', $data->requests[0]['question']);
        writer::reset();

        provider::delete_data_for_user(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        foreach (['ose_verif_line', 'ose_verif_decision', 'ose_verif_agent', 'ose_confirm_request', 'ose_arbitration'] as $table) {
            $this->assertSame(0, $DB->count_records($table, ['agentid' => $sheet->id]), $table);
        }
        $this->assertTrue($DB->record_exists('ose_verif_line', ['id' => $otherrow->id]));

        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_ose', [$this->manager->id]));
        $this->assertEquals(0, $DB->get_field('ose_verif_decision', 'userid', ['verifid' => $otherrow->id]));
        $this->assertSame('Doublon', $DB->get_field('ose_verif_decision', 'reason', ['verifid' => $otherrow->id]));
    }
    /**
     * Les sorties d'un agent (OSE mis à disposition, réclamation, tableau CNECA édité et sa
     * correction) sont exportées puis effacées ; l'export fait par le gestionnaire est dissocié.
     */
    public function test_outputs(): void {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $generator->create_config($this->campaign, $generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->campaign->id]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $sheet = $generator->create_agent($campaign, ['userid' => $this->agent->id]);
        $line = $generator->create_validated_line($campaign, $sheet, 'missions', ['mission' => 'M', 'eqtd' => '200',
            'renouveler' => 'Non', 'commentaire' => ''], 'ssp');
        $generator->validate_agent($campaign, $sheet);
        \mod_ose\local\output\individual::publish($campaign, [$sheet], (int) $this->manager->id);
        $claim = \mod_ose\local\output\claim_manager::open($campaign, $sheet, 'Il manque une ligne.', (int) $this->agent->id);
        \mod_ose\local\output\claim_manager::reply($claim, (int) $this->manager->id, 'Laquelle ?');
        $edition = \mod_ose\local\output\cneca::issue($campaign, $sheet, (int) $this->manager->id);
        $managerid = (int) $this->manager->id;
        \mod_ose\local\output\cneca::fix($campaign, $sheet, (int) $line->id, 'cours', 'master', 'Reclassement', $managerid);
        $export = \mod_ose\local\output\export_manager::request($campaign, 'bilan', 0, (int) $this->manager->id);

        provider::export_user_data(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        $data = writer::with_context($this->context)->get_data([get_string('privacy:path:outputs', 'mod_ose')]);
        $this->assertCount(1, $data->individual);
        $this->assertSame('Il manque une ligne.', $data->claims[0]['messages'][0]['message']);
        $this->assertSame($edition->token, $data->cneca[0]['code']);
        $this->assertSame('Reclassement', $data->cnecafixes[0]['reason']);
        // Le tableau CNECA édité (PDF) sort avec ses données.
        $files = writer::with_context($this->context)->get_files([get_string('privacy:path:cneca', 'mod_ose'),
            (string) $edition->id]);
        $this->assertCount(1, $files);
        writer::reset();

        provider::delete_data_for_user(new approved_contextlist($this->agent, 'mod_ose', [$this->context->id]));
        foreach (['ose_individual', 'ose_claim', 'ose_cneca_edition', 'ose_cneca_fix'] as $table) {
            $this->assertSame(0, $DB->count_records($table, ['agentid' => $sheet->id]), $table);
        }
        $this->assertSame(0, $DB->count_records('ose_claim_message', ['claimid' => $claim->id]));
        $this->assertEmpty(get_file_storage()->get_area_files($this->context->id, 'mod_ose', 'cneca', $edition->id, '', false));

        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_ose', [$this->manager->id]));
        $this->assertEquals(0, $DB->get_field('ose_export', 'userid', ['id' => $export->id]));
        // Un nom lu dans une source sans agent correspondant ne se rattache à personne : il part
        // avec l'effacement de toute l'instance.
        $DB->insert_record('ose_unmatched', (object) ['campaignid' => $campaign->id, 'rawname' => 'Inconnu Jean',
            'normkey' => 'inconnu jean', 'source' => 'S1', 'linerefs' => '[]', 'timecreated' => time(), 'timemodified' => time()]);
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertFalse($DB->record_exists('ose_export', ['id' => $export->id]));
        $this->assertFalse($DB->record_exists('ose_unmatched', ['campaignid' => $campaign->id]));
    }
}
