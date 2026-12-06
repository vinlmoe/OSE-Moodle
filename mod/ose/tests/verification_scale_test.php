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

use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\verification\decision_manager;
use mod_ose\local\verification\request_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\verification_view;
use mod_ose\local\verification\vocabulary;

/**
 * Vérification à l'échelle d'un établissement et accès concurrents : validation en lot des agents
 * prêts, enchaînement des agents, validation forcée sur les lignes affichées, réponse à une
 * demande close entre-temps, relance générale, verrous réentrants.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\verification\verification_manager
 * @covers    \mod_ose\local\verification\verification_view
 * @covers    \mod_ose\local\verification\request_manager
 * @covers    \mod_ose\local\declaration\declaration_manager
 */
final class verification_scale_test extends \advanced_testcase {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass[] Agents, par nom. */
    private $agents = [];

    /** @var \stdClass[] Comptes des agents, par nom. */
    private $users = [];

    /**
     * Campagne au préréglage 2025-2026 en vérification et trois agents.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        $this->redirectEmails();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VERIFICATION, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        foreach (['Bernard', 'Martin', 'Petit'] as $index => $lastname) {
            $this->users[$lastname] = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $this->agents[$lastname] = $this->generator->create_agent($this->campaign, ['userid' => $this->users[$lastname]->id,
                'hrid' => 'RH' . $index, 'lastname' => $lastname, 'firstname' => 'Test']);
        }
    }

    /**
     * Valeurs d'un cours : 4 h de TD dans l'établissement, réalisé.
     *
     * @param array $values Valeurs à changer.
     * @return array
     */
    private function teaching(array $values = []): array {
        return $values + ['cursus' => 'IUT', 'module' => 'M1', 'intitule' => 'Cours', 'date' => '', 'heures' => '4',
            'type_heure' => 'TD', 'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée',
            'heures_deplacement' => '', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''];
    }

    /**
     * Ligne déclarée d'un agent, identique ou non à une ligne initiale.
     *
     * @param \stdClass $agent Agent.
     * @param array $data Valeurs déclarées.
     * @param bool $withinitial Vrai : la ligne initiale porte les mêmes valeurs (validée d'office).
     * @return \stdClass La ligne déclarée.
     */
    private function line(\stdClass $agent, array $data, bool $withinitial): \stdClass {
        global $DB;

        $line = $this->generator->create_declaration_line($this->campaign, $agent, $data);
        if ($withinitial) {
            $initialid = $DB->insert_record('ose_line_initial', (object) ['campaignid' => $this->campaign->id,
                'agentid' => $agent->id, 'publicationid' => 0, 'rubric' => 'enseignement', 'ref' => 'INI-' . $line->id,
                'origin' => 'prefill', 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'eqtd' => null, 'flags' => '',
                'timecreated' => time()]);
            $DB->set_field('ose_line', 'initialid', $initialid, ['id' => $line->id]);
        }
        return $DB->get_record('ose_line', ['id' => $line->id]);
    }

    /**
     * Dépose la déclaration d'un agent et lance la validation d'office.
     *
     * @param \stdClass $agent Agent.
     */
    private function submit(\stdClass $agent): void {
        global $DB;

        $declaration = $this->generator->create_declaration($this->campaign, $agent);
        $DB->set_field('ose_declaration', 'state', declaration_manager::STATE_SUBMITTED, ['id' => $declaration->id]);
        $this->assertTrue(verification_manager::refresh_agent((int) $this->campaign->id, (int) $agent->id));
    }

    /**
     * Agent prêt : une ligne identique à l'initiale, validée d'office.
     *
     * @param string $name Nom de l'agent.
     */
    private function ready(string $name): void {
        $this->line($this->agents[$name], $this->teaching(), true);
        $this->submit($this->agents[$name]);
    }

    /**
     * Ligne en vérification d'une ligne déclarée.
     *
     * @param \stdClass $line Ligne déclarée.
     * @return \stdClass
     */
    private function row(\stdClass $line): \stdClass {
        global $DB;
        return $DB->get_record('ose_verif_line', ['lineid' => $line->id], '*', MUST_EXIST);
    }

    /**
     * État de vérification d'un agent.
     *
     * @param string $name Nom de l'agent.
     * @return string
     */
    private function agent_state(string $name): string {
        return verification_manager::agent_record((int) $this->campaign->id, (int) $this->agents[$name]->id)->state;
    }

    /**
     * Liste des agents prêts, tri et filtre ; enchaînement et voisins dans l'ordre alphabétique.
     */
    public function test_ready_list_and_chaining(): void {
        $this->ready('Petit');
        $this->ready('Bernard');
        $pending = $this->line($this->agents['Martin'], $this->teaching(['intitule' => 'Ajout']), false);
        $this->submit($this->agents['Martin']);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($pending)->status);

        [$total, $rows] = verification_view::ready_list((int) $this->campaign->id, []);
        $this->assertSame(2, $total);
        $this->assertSame([(int) $this->agents['Bernard']->id, (int) $this->agents['Petit']->id], array_keys($rows));
        [, $rows] = verification_view::ready_list((int) $this->campaign->id, [], 'name', 'DESC');
        $this->assertSame((int) $this->agents['Petit']->id, (int) array_key_first($rows));
        [$total] = verification_view::ready_list((int) $this->campaign->id, ['search' => 'pet']);
        $this->assertSame(1, $total);

        // Après Bernard vient Petit (Martin n'est pas prêt) ; après Petit, on reprend au début.
        $campaignid = (int) $this->campaign->id;
        $this->assertSame((int) $this->agents['Petit']->id, verification_view::next_ready($campaignid, $this->agents['Bernard']));
        $this->assertSame((int) $this->agents['Bernard']->id, verification_view::next_ready($campaignid, $this->agents['Petit']));
        // Voisins : tous les agents en vérification, prêts ou non.
        $this->assertSame(
            [(int) $this->agents['Bernard']->id, (int) $this->agents['Petit']->id],
            verification_view::neighbours($campaignid, $this->agents['Martin'])
        );
        $this->assertSame(
            [0, (int) $this->agents['Martin']->id],
            verification_view::neighbours($campaignid, $this->agents['Bernard'])
        );
    }

    /**
     * Validation en lot : un agent dont les lignes ont changé depuis l'affichage, ou qu'un autre
     * validateur vient de valider, est refusé ; les autres sont validés.
     */
    public function test_validate_ready_refuses_changed_agents(): void {
        global $DB;

        $this->ready('Bernard');
        $this->ready('Martin');
        $this->ready('Petit');
        $campaignid = (int) $this->campaign->id;
        $ids = array_map(static function (\stdClass $agent): int {
            return (int) $agent->id;
        }, $this->agents);
        $tokens = verification_manager::agent_tokens($campaignid, array_values($ids));
        $this->assertSame(verification_manager::agent_token($campaignid, $ids['Bernard']), $tokens[$ids['Bernard']]);

        // Entre l'affichage et l'envoi : une ligne de Martin change, Petit est validé par un autre.
        $DB->execute(
            'UPDATE {ose_verif_line} SET version = version + 1 WHERE agentid = :agentid',
            ['agentid' => $ids['Martin']]
        );
        verification_manager::validate_agent($this->campaign, $ids['Petit'], false, (int) get_admin()->id);

        $result = verification_manager::validate_ready($this->campaign, $tokens, (int) get_admin()->id);
        $this->assertSame([$ids['Bernard']], $result['validated']);
        $this->assertEqualsCanonicalizing([$ids['Martin'], $ids['Petit']], array_keys($result['refused']));
        $this->assertSame(get_string('error:statechanged', 'mod_ose'), $result['refused'][$ids['Martin']]);
        $this->assertSame(vocabulary::AGENT_VALIDATED, $this->agent_state('Bernard'));
        $this->assertSame(vocabulary::AGENT_PENDING, $this->agent_state('Martin'));
        $this->assertSame(declaration_manager::STATE_VALIDATED, declaration_manager::get($campaignid, $ids['Bernard'])->state);

        // Un agent qui n'est plus prêt n'est jamais validé par le lot, même avec une empreinte à jour.
        $this->line($this->agents['Martin'], $this->teaching(['intitule' => 'Ajout']), false);
        verification_manager::refresh_agent($campaignid, $ids['Martin']);
        $result = verification_manager::validate_ready($this->campaign, [$ids['Martin'] =>
            verification_manager::agent_token($campaignid, $ids['Martin'])], (int) get_admin()->id);
        $this->assertSame([], $result['validated']);
        $this->assertSame(vocabulary::AGENT_PENDING, $this->agent_state('Martin'));
    }

    /**
     * Validation forcée : elle n'exclut que les lignes en attente affichées au validateur, à leur
     * version ; une ligne décidée ou modifiée entre-temps fait refuser la validation.
     */
    public function test_forced_validation_checks_displayed_lines(): void {
        global $DB;

        $this->line($this->agents['Bernard'], $this->teaching(), true);
        $pending = $this->line($this->agents['Bernard'], $this->teaching(['intitule' => 'Ajout']), false);
        $this->submit($this->agents['Bernard']);
        $campaignid = (int) $this->campaign->id;
        $agentid = (int) $this->agents['Bernard']->id;
        $displayed = verification_manager::versions(verification_manager::pending($campaignid, $agentid));
        $token = verification_manager::agent_token($campaignid, $agentid);
        $this->assertSame([(int) $this->row($pending)->id => (int) $this->row($pending)->version], $displayed);

        // Un autre validateur décide la ligne entre l'affichage et l'envoi.
        $row = $this->row($pending);
        decision_manager::decide(
            $this->campaign,
            [$row->id => $row->version],
            vocabulary::ACTION_REFUSE,
            '',
            [],
            'Doublon',
            (int) get_admin()->id
        );
        try {
            verification_manager::validate_agent($this->campaign, $agentid, true, (int) get_admin()->id, $displayed, $token);
            $this->fail('Validation forcée sur des lignes qui ont changé');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:statechanged', $e->errorcode);
        }
        $this->assertSame(vocabulary::AGENT_PENDING, $this->agent_state('Bernard'));
        $this->assertEquals(0, $DB->get_field('ose_verif_line', 'excluded', ['id' => $row->id]));

        // Avec les lignes à jour, la validation passe (plus rien en attente).
        $excluded = verification_manager::validate_agent(
            $this->campaign,
            $agentid,
            true,
            (int) get_admin()->id,
            verification_manager::versions(verification_manager::pending($campaignid, $agentid)),
            verification_manager::agent_token($campaignid, $agentid)
        );
        $this->assertSame([], $excluded);
        $this->assertSame(vocabulary::AGENT_VALIDATED, $this->agent_state('Bernard'));

        // Une seconde validation du même agent est refusée sans rien réécrire.
        try {
            verification_manager::validate_agent($this->campaign, $agentid, false, (int) get_admin()->id);
            $this->fail('Agent validé deux fois');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:statechanged', $e->errorcode);
        }
    }

    /**
     * Une réponse envoyée après que le validateur a tranché la ligne (demande close) est
     * refusée explicitement et n'écrase pas la clôture.
     */
    public function test_answer_after_close_is_refused(): void {
        global $DB;

        $line = $this->line($this->agents['Bernard'], $this->teaching(['intitule' => 'Ajout']), false);
        $this->submit($this->agents['Bernard']);
        $row = $this->row($line);
        decision_manager::decide($this->campaign, [$row->id => $row->version], vocabulary::ACTION_CONFIRM, '', [
            'recipient' => vocabulary::RECIPIENT_AGENT, 'userid' => $this->users['Bernard']->id,
            'question' => 'Avez-vous assuré ce cours ?'], 'Cours inconnu', (int) get_admin()->id);
        $request = $DB->get_record('ose_confirm_request', ['verifid' => $row->id], '*', MUST_EXIST);

        // Le validateur tranche pendant que l'agent rédige sa réponse.
        $row = $this->row($line);
        decision_manager::decide(
            $this->campaign,
            [$row->id => $row->version],
            vocabulary::ACTION_VALIDATE,
            'ssp',
            [],
            '',
            (int) get_admin()->id
        );
        $this->assertSame(vocabulary::REQUEST_CLOSED, $DB->get_field('ose_confirm_request', 'state', ['id' => $request->id]));
        try {
            request_manager::answer(
                $this->campaign,
                (int) $request->id,
                vocabulary::ANSWER_CONFIRMED,
                '',
                (int) $this->users['Bernard']->id
            );
            $this->fail('Réponse à une demande close');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:statechanged', $e->errorcode);
        }
        $this->assertSame(vocabulary::REQUEST_CLOSED, $DB->get_field('ose_confirm_request', 'state', ['id' => $request->id]));
        $this->assertEmpty($DB->get_field('ose_confirm_request', 'timeanswered', ['id' => $request->id]));

        // Une demande ouverte reçoit sa réponse une fois ; la seconde est refusée.
        $other = $this->line($this->agents['Bernard'], $this->teaching(['intitule' => 'Autre']), false);
        verification_manager::refresh_agent((int) $this->campaign->id, (int) $this->agents['Bernard']->id);
        $row = $this->row($other);
        decision_manager::decide($this->campaign, [$row->id => $row->version], vocabulary::ACTION_CONFIRM, '', [
            'recipient' => vocabulary::RECIPIENT_AGENT, 'userid' => $this->users['Bernard']->id,
            'question' => 'Et celui-ci ?'], 'Cours inconnu', (int) get_admin()->id);
        $request = $DB->get_record('ose_confirm_request', ['verifid' => $row->id], '*', MUST_EXIST);
        request_manager::answer(
            $this->campaign,
            (int) $request->id,
            vocabulary::ANSWER_CONFIRMED,
            '',
            (int) $this->users['Bernard']->id
        );
        $this->expectException(\moodle_exception::class);
        request_manager::answer(
            $this->campaign,
            (int) $request->id,
            vocabulary::ANSWER_CONFIRMED,
            '',
            (int) $this->users['Bernard']->id
        );
    }

    /**
     * Relance générale : chaque demande ouverte une fois, celles relancées depuis moins de
     * 24 heures laissées de côté ; liste filtrée, triée et paginée.
     */
    public function test_remind_all_and_list(): void {
        foreach (['Bernard', 'Martin'] as $name) {
            $line = $this->line($this->agents[$name], $this->teaching(['intitule' => 'Ajout']), false);
            $this->submit($this->agents[$name]);
            $row = $this->row($line);
            decision_manager::decide($this->campaign, [$row->id => $row->version], vocabulary::ACTION_CONFIRM, '', [
                'recipient' => vocabulary::RECIPIENT_AGENT, 'userid' => $this->users[$name]->id,
                'question' => 'Avez-vous assuré ce cours ?'], 'Cours inconnu', (int) get_admin()->id);
        }
        $campaignid = (int) $this->campaign->id;
        $now = time();
        $this->assertSame(2, request_manager::remindable($campaignid, $now));
        $this->assertSame(['reminded' => 2, 'skipped' => 0], request_manager::remind_all($this->campaign, $now));
        $this->assertSame(0, request_manager::remindable($campaignid, $now + HOURSECS));
        $this->assertSame(['reminded' => 0, 'skipped' => 2], request_manager::remind_all($this->campaign, $now + HOURSECS));
        $this->assertSame(['reminded' => 2, 'skipped' => 0], request_manager::remind_all($this->campaign, $now + DAYSECS + 1));

        $open = [vocabulary::REQUEST_OPEN];
        $this->assertSame(2, request_manager::count($campaignid, $open));
        $this->assertSame(1, request_manager::count($campaignid, $open, ['search' => 'Martin']));
        $list = request_manager::list($campaignid, $open, [], 'agent', 'DESC');
        $this->assertSame('Martin', reset($list)->agentlastname);
        $this->assertCount(1, request_manager::list($campaignid, $open, [], 'agent', 'ASC', 1, 1));
    }

    /**
     * Le verrou d'un agent est réentrant (une décision qui recalcule l'agent ne se bloque pas
     * elle-même) et les verrous de plusieurs agents sont tous tenus pendant l'action.
     */
    public function test_locks_are_reentrant(): void {
        $first = (int) $this->agents['Bernard']->id;
        $second = (int) $this->agents['Martin']->id;
        $result = declaration_manager::locked($first, function () use ($first): string {
            $this->assertTrue(declaration_manager::is_locked($first));
            return declaration_manager::locked($first, static function (): string {
                return 'nested';
            });
        });
        $this->assertSame('nested', $result);
        $this->assertFalse(declaration_manager::is_locked($first));

        declaration_manager::locked_many([$second, $first, $second], function () use ($first, $second): void {
            $this->assertTrue(declaration_manager::is_locked($first));
            $this->assertTrue(declaration_manager::is_locked($second));
        });
        $this->assertFalse(declaration_manager::is_locked($first));
        $this->assertFalse(declaration_manager::is_locked($second));

        // Une exception relâche les verrous.
        try {
            declaration_manager::locked($first, static function (): void {
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            });
        } catch (\moodle_exception $e) {
            $this->assertSame('error:statechanged', $e->errorcode);
        }
        $this->assertFalse(declaration_manager::is_locked($first));
    }

    /**
     * La passe d'office ne fait passer en examen qu'une déclaration soumise : une déclaration
     * validée entre-temps garde son état.
     */
    public function test_refresh_agent_updates_declaration_conditionally(): void {
        global $DB;

        $this->line($this->agents['Bernard'], $this->teaching(['intitule' => 'Ajout']), false);
        $this->submit($this->agents['Bernard']);
        $campaignid = (int) $this->campaign->id;
        $agentid = (int) $this->agents['Bernard']->id;
        $declaration = declaration_manager::get($campaignid, $agentid);
        $this->assertNotSame(declaration_manager::STATE_SUBMITTED, $declaration->state);

        $DB->set_field('ose_declaration', 'state', declaration_manager::STATE_REOPENED, ['id' => $declaration->id]);
        verification_manager::refresh_agent($campaignid, $agentid);
        $this->assertSame(declaration_manager::STATE_REOPENED, declaration_manager::get($campaignid, $agentid)->state);
    }
}
