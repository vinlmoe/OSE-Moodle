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

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\recalc_manager;
use mod_ose\local\calc\result_store;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\declaration\line_editor;
use mod_ose\local\prefill\settings;

/**
 * Exécution des calculs : résultats enregistrés, recalcul après modification, recalcul complet.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\calc\result_store
 * @covers    \mod_ose\local\calc\recalc_manager
 * @covers    \mod_ose\local\calc\campaign_calculator
 * @covers    \mod_ose\task\recalculate
 * @covers    \mod_ose\local\prefill\settings
 * @covers    \mod_ose\local\campaign_manager
 */
final class calc_runtime_test extends \advanced_testcase {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Compte de l'agent. */
    private $user;

    /** @var \stdClass Agent. */
    private $agent;

    /** @var \stdClass Ligne de réunion. */
    private $meeting;

    /** @var \stdClass Ligne d'enseignement à confirmer. */
    private $teaching;

    /**
     * Campagne au préréglage 2025-2026, un agent et deux lignes.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $this->user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->agent = $this->generator->create_agent($this->campaign, ['userid' => $this->user->id]);
        $this->meeting = $this->generator->create_declaration_line(
            $this->campaign,
            $this->agent,
            $this->meeting_data(),
            'reunions'
        );
        $this->teaching = $this->generator->create_declaration_line(
            $this->campaign,
            $this->agent,
            $this->teaching_data(['realise' => 'A confirmer'])
        );
    }

    /**
     * Réunion de 3 h d'un élu : 3 / 2,1.
     *
     * @return array
     */
    private function meeting_data(): array {
        return ['instance' => 'Conseil', 'date' => '', 'lieu' => '', 'heures' => '3',
            'statut_reunion' => 'Elu (titulaire ou suppléant)', 'heures_deplacement' => '', 'presence' => 'Oui',
            'previsionnel' => 'Non', 'commentaire' => ''];
    }

    /**
     * Valeurs d'une ligne d'enseignement de 4 h de TD.
     *
     * @param array $values Valeurs à changer.
     * @return array
     */
    private function teaching_data(array $values = []): array {
        return $values + ['cursus' => 'IUT', 'module' => 'M1', 'intitule' => 'Cours', 'date' => '', 'heures' => '4',
            'type_heure' => 'TD', 'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée',
            'heures_deplacement' => '', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''];
    }

    /**
     * Résultat enregistré.
     *
     * @param string $item Indicateur.
     * @param string $kind Jeu.
     * @param string $mode Période.
     * @return string|null Valeur au dix-millième.
     */
    private function stored(
        string $item,
        string $kind = campaign_calculator::KIND_DECLARED,
        string $mode = campaign_calculator::MODE_REALISED
    ): ?string {
        global $DB;
        $value = $DB->get_field('ose_result', 'value', ['campaignid' => $this->campaign->id, 'agentid' => $this->agent->id,
            'kind' => $kind, 'mode' => $mode, 'item' => $item]);
        return $value === false || $value === null ? null : decimal::of($value)->stored();
    }

    /**
     * Passe la campagne dans un état.
     *
     * @param string $state État.
     */
    private function state(string $state): void {
        global $DB;
        $DB->set_field('ose_campaign', 'state', $state, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
    }

    /**
     * Enregistre le préréglage avec un autre diviseur pour les élus.
     *
     * @param float $divider Diviseur.
     * @return \stdClass Le recalcul lancé par l'enregistrement.
     */
    private function change_divider(float $divider): \stdClass {
        $content = $this->generator->config_fixture('preset:2025-2026');
        foreach ($content['tables'] as &$table) {
            if ($table['id'] === 'diviseur_reunion') {
                $table['rows'][0]['value'] = $divider;
            }
        }
        unset($table);
        $this->generator->create_config($this->campaign, $content);
        $run = recalc_manager::latest((int) $this->campaign->id);
        $this->assertNotNull($run);
        return $run;
    }

    /**
     * Les résultats s'enregistrent au dix-millième et se relisent à l'identique ; le jeu validé
     * reste vide tant que la validation ne le fournit pas, et les jeux ne se mêlent pas.
     */
    public function test_results_round_trip(): void {
        global $DB;

        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $this->assertSame('1.4286', $this->stored('eqtd_activites'));
        $this->assertSame('0.0000', $this->stored('eqtd_cours'));
        $this->assertSame('4.0000', $this->stored('eqtd_a_confirmer'));
        $this->assertSame('192.0000', $this->stored('obligation_service'));
        $this->assertSame(0, $DB->count_records('ose_result', ['kind' => campaign_calculator::KIND_VALIDATED]));
        $this->assertSame(0, $DB->count_records('ose_result', ['kind' => campaign_calculator::KIND_INITIAL]));
        $this->assertSame([], result_store::diff(
            result_store::compute(
                new campaign_calculator(new \mod_ose\local\prefill\settings((int) $this->campaign->id)),
                $this->agent,
                campaign_calculator::KINDS
            ),
            result_store::stored((int) $this->campaign->id, (int) $this->agent->id),
            campaign_calculator::KINDS
        ));
        // Un second calcul sans changement n'écrit rien.
        $this->assertSame(0, result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id));

        // Le jeu validé, fourni par la validation, est calculé à part.
        result_store::set_provider(campaign_calculator::KIND_VALIDATED, function (int $campaignid, int $agentid): array {
            return [(object) ['id' => 1, 'ref' => 'V1', 'rubric' => 'enseignement', 'data' => $this->teaching_data()]];
        });
        try {
            result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
            $this->assertSame('4.0000', $this->stored('eqtd_cours', campaign_calculator::KIND_VALIDATED));
            $this->assertSame('0.0000', $this->stored('eqtd_activites', campaign_calculator::KIND_VALIDATED));
            $this->assertSame('0.0000', $this->stored('eqtd_cours'));
        } finally {
            result_store::set_provider(campaign_calculator::KIND_VALIDATED, null);
        }
    }

    /**
     * Enregistrer une ligne recalcule les résultats déclarés de l'agent.
     */
    public function test_line_save_refreshes_results(): void {
        global $DB;

        $this->state(campaign_manager::STATE_DECLARATION);
        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $this->setUser($this->user);
        $line = $DB->get_record('ose_line', ['id' => $this->teaching->id]);
        $saved = (new line_editor($this->campaign))->save((int) $line->id, (int) $line->version, ['realise' => 'Oui',
            'commentaire' => 'Fait'], (int) $this->user->id);
        $this->assertTrue($saved->saved, json_encode($saved->errors));
        $this->assertSame('4.0000', $this->stored('eqtd_cours'));
        $this->assertSame('0.0000', $this->stored('eqtd_a_confirmer'));
        $this->assertSame('5.4286', $this->stored('total_realise'));
    }

    /**
     * Avant la déclaration, un nouveau paramétrage s'applique sans confirmation.
     */
    public function test_recalc_applies_before_declaration(): void {
        global $DB;

        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $run = $this->change_divider(3);
        $this->assertSame(0, (int) $run->needsconfirm);
        recalc_manager::execute((int) $run->id);

        $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
        $this->assertSame(recalc_manager::STATUS_APPLIED, $run->status);
        $this->assertSame(0, $DB->count_records('ose_recalc_item', ['runid' => $run->id]));
        $this->assertSame('1.0000', $this->stored('eqtd_activites'));
        $this->assertEqualsWithDelta(1.0, (float) $DB->get_field('ose_line', 'eqtd', ['id' => $this->meeting->id]), 0.00001);
        $report = json_decode($run->report, true);
        $this->assertSame(1, $report['lineschanged']);
        $this->assertSame('-0.4286', $report['totaldiff']);
    }

    /**
     * À partir de la déclaration, rien n'est remplacé avant la confirmation du rapport.
     */
    public function test_recalc_waits_for_confirmation(): void {
        global $DB;

        $this->state(campaign_manager::STATE_DECLARATION);
        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $run = $this->change_divider(3);
        $this->assertSame(1, (int) $run->needsconfirm);
        recalc_manager::execute((int) $run->id);

        $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
        $this->assertSame(recalc_manager::STATUS_READY, $run->status);
        $this->assertSame('1.4286', $this->stored('eqtd_activites'));
        $this->assertEqualsWithDelta(
            1.4286,
            (float) $DB->get_field('ose_line', 'eqtd', ['id' => $this->meeting->id]),
            0.00001
        );
        $report = json_decode($run->report, true);
        $this->assertSame(1, $report['agents']);
        $this->assertSame(1, $report['agentschanged']);
        $this->assertSame(1, $report['lineschanged']);
        $this->assertSame('-0.4286', $report['totaldiff']);
        $this->assertSame([['agentid' => (int) $this->agent->id, 'diff' => '-0.4286']], $report['top']);
        $items = array_column($report['indicators'], 'diff', 'item');
        $this->assertSame('-0.4286', $items['eqtd_activites']);

        // Une seconde exécution de la tâche ne change rien tant que ce n'est pas confirmé.
        recalc_manager::execute((int) $run->id);
        $this->assertSame('1.4286', $this->stored('eqtd_activites'));

        $admin = get_admin();
        $this->assertTrue(recalc_manager::confirm($run, (int) $admin->id));
        $this->assertFalse(recalc_manager::confirm($run, (int) $admin->id));
        recalc_manager::execute((int) $run->id);
        $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
        $this->assertSame(recalc_manager::STATUS_APPLIED, $run->status);
        $this->assertSame((int) $admin->id, (int) $run->confirmedby);
        $this->assertSame('1.0000', $this->stored('eqtd_activites'));
        $this->assertEqualsWithDelta(1.0, (float) $DB->get_field('ose_line', 'eqtd', ['id' => $this->meeting->id]), 0.00001);
    }

    /**
     * Les totaux appliqués sont ceux du moment de la confirmation : une ligne enregistrée pendant que
     * le rapport attendait n'est pas effacée par l'instantané du calcul.
     */
    public function test_recalc_keeps_fresher_totals(): void {
        $this->state(campaign_manager::STATE_DECLARATION);
        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $run = $this->change_divider(3);
        recalc_manager::execute((int) $run->id);
        $this->generator->create_declaration_line($this->campaign, $this->agent, $this->meeting_data(), 'reunions');
        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        // Le paramétrage en vigueur s'applique déjà à l'enregistrement : deux réunions à 1 eqTD.
        $this->assertSame('2.0000', $this->stored('eqtd_activites'));

        // L'instantané du calcul (une réunion) ne remplace pas ce total plus récent.
        $this->assertTrue(recalc_manager::confirm(recalc_manager::latest((int) $this->campaign->id), (int) get_admin()->id));
        recalc_manager::execute((int) $run->id);
        $this->assertSame('2.0000', $this->stored('eqtd_activites'));
    }

    /**
     * Option A de l'audit R5 : la validation de la campagne fige les jeux validé et initial sur la
     * version de paramétrage en vigueur. Un changement de barème ensuite ne recalcule que le jeu
     * déclaré ; les sorties lisent la version figée ; un retour en vérification libère le gel tant
     * qu'aucun OSE n'a été mis à disposition, et le garde sinon.
     */
    public function test_validation_freezes_outputs(): void {
        global $DB;

        $campaignid = (int) $this->campaign->id;
        $this->state(campaign_manager::STATE_VERIFICATION);
        // Le jeu validé reprend ici les lignes de la déclaration.
        result_store::set_provider(campaign_calculator::KIND_VALIDATED, function (int $campaignid, int $agentid): array {
            return array_values($GLOBALS['DB']->get_records('ose_line', ['agentid' => $agentid], 'id', 'id, ref, rubric, data'));
        });
        try {
            result_store::refresh_agent($campaignid, (int) $this->agent->id);
            $this->assertSame('1.4286', $this->stored('eqtd_activites', campaign_calculator::KIND_VALIDATED));
            $this->assertSame(0, settings::frozen_version($campaignid));

            $first = config_manager::current_version($campaignid);
            $this->campaign = campaign_manager::transition(
                $campaignid,
                campaign_manager::STATE_VERIFICATION,
                campaign_manager::STATE_VALIDEE
            );
            $this->assertSame($first, settings::frozen_version($campaignid));
            $this->assertTrue($DB->record_exists('ose_log', ['campaignid' => $campaignid, 'action' => 'config_frozen']));

            // Nouveau barème : seul le jeu déclaré change.
            $run = $this->change_divider(3);
            $this->assertSame([campaign_calculator::KIND_DECLARED], recalc_manager::kinds($campaignid));
            recalc_manager::execute((int) $run->id);
            $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
            $this->assertFalse($DB->record_exists_select(
                'ose_recalc_item',
                'runid = :runid AND kind <> :line AND kind <> :kind',
                ['runid' => $run->id, 'line' => 'line', 'kind' => campaign_calculator::KIND_DECLARED]
            ));
            $this->assertTrue(recalc_manager::confirm($run, (int) get_admin()->id));
            recalc_manager::execute((int) $run->id);
            $this->assertSame('1.0000', $this->stored('eqtd_activites'));
            $this->assertSame('1.4286', $this->stored('eqtd_activites', campaign_calculator::KIND_VALIDATED));
            $this->assertFalse(recalc_manager::stale($campaignid), 'Le jeu validé figé n\'est pas « en retard ».');

            // Un recalcul de l'agent (enregistrement d'une ligne, observateur) garde le jeu validé figé.
            result_store::refresh_agent($campaignid, (int) $this->agent->id);
            $this->assertSame('1.4286', $this->stored('eqtd_activites', campaign_calculator::KIND_VALIDATED));
            $this->assertSame((string) $first, (string) $DB->get_field('ose_result', 'configversion', [
                'campaignid' => $campaignid, 'agentid' => $this->agent->id, 'kind' => campaign_calculator::KIND_VALIDATED,
                'mode' => campaign_calculator::MODE_REALISED, 'item' => 'eqtd_activites']));

            // Les sorties lisent la version figée ; la déclaration, la version en vigueur.
            $this->assertSame($first, settings::of_record($campaignid)->version);
            $this->assertNotSame($first, (new settings($campaignid))->version);

            // Retour en vérification sans OSE mis à disposition : le gel est levé.
            $this->campaign = campaign_manager::transition(
                $campaignid,
                campaign_manager::STATE_VALIDEE,
                campaign_manager::STATE_VERIFICATION,
                'Correction du barème avant mise à disposition'
            );
            $this->assertSame(0, settings::frozen_version($campaignid));
            $this->assertSame(campaign_calculator::KINDS, recalc_manager::kinds($campaignid));

            // Validée de nouveau, sur la nouvelle version ; un OSE mis à disposition garde ensuite le gel.
            $this->campaign = campaign_manager::transition(
                $campaignid,
                campaign_manager::STATE_VERIFICATION,
                campaign_manager::STATE_VALIDEE
            );
            $second = config_manager::current_version($campaignid);
            $this->assertSame($second, settings::frozen_version($campaignid));
            $DB->insert_record('ose_individual', (object) ['campaignid' => $campaignid, 'agentid' => $this->agent->id,
                'hash' => str_repeat('b', 64), 'figures' => '{}', 'userid' => get_admin()->id, 'timepublished' => time(),
                'claimdue' => 0]);
            $this->campaign = campaign_manager::transition(
                $campaignid,
                campaign_manager::STATE_VALIDEE,
                campaign_manager::STATE_VERIFICATION,
                'Retour après mise à disposition'
            );
            $this->assertSame($second, settings::frozen_version($campaignid));
        } finally {
            result_store::set_provider(campaign_calculator::KIND_VALIDATED, null);
        }
    }

    /**
     * Le rapport annonce les OSE individuels déjà mis à disposition dont les totaux validés
     * changeraient (audit R5) : ni les jeux initial et déclaré, ni un agent non publié n'y comptent.
     */
    public function test_recalc_report_counts_published(): void {
        global $DB;

        $this->state(campaign_manager::STATE_DECLARATION);
        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $run = $this->change_divider(3);
        recalc_manager::execute((int) $run->id);
        $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
        $this->assertSame(0, recalc_manager::report($run)['published']);

        $item = ['runid' => $run->id, 'agentid' => $this->agent->id, 'lineid' => 0,
            'kind' => campaign_calculator::KIND_VALIDATED, 'mode' => campaign_calculator::MODE_REALISED,
            'item' => 'eqtd_activites', 'oldvalue' => '1.4286', 'newvalue' => '1.0000'];
        $DB->insert_record('ose_recalc_item', (object) $item);
        $this->assertSame(0, recalc_manager::report($run)['published'], 'Agent pas encore publié.');
        $DB->insert_record('ose_individual', (object) ['campaignid' => $this->campaign->id,
            'agentid' => $this->agent->id, 'hash' => str_repeat('a', 64), 'figures' => '{}',
            'userid' => get_admin()->id, 'timepublished' => time(), 'claimdue' => 0]);
        $this->assertSame(1, recalc_manager::report($run)['published']);
    }

    /**
     * Un recalcul en attente empêche la clôture, et ne s'applique jamais à une campagne clôturée.
     */
    public function test_recalc_never_touches_closed_campaign(): void {
        global $DB;

        $this->state(campaign_manager::STATE_VALIDEE);
        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $run = $this->change_divider(3);
        recalc_manager::execute((int) $run->id);
        $this->assertSame(recalc_manager::STATUS_READY, $DB->get_field('ose_recalc_run', 'status', ['id' => $run->id]));
        $codes = array_column(campaign_manager::blockers($this->campaign, campaign_manager::STATE_CLOTUREE), 'code');
        $this->assertContains('error:recalcopen', $codes);

        $this->state(campaign_manager::STATE_CLOTUREE);
        try {
            recalc_manager::confirm($DB->get_record('ose_recalc_run', ['id' => $run->id]), (int) get_admin()->id);
            $this->fail('Recalcul confirmé sur une campagne clôturée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:campaignclosed', $e->errorcode);
        }
        // Une application déjà en file s'arrête d'elle-même.
        $DB->set_field('ose_recalc_run', 'status', recalc_manager::STATUS_APPLYING, ['id' => $run->id]);
        recalc_manager::execute((int) $run->id);
        $this->assertSame(recalc_manager::STATUS_DISCARDED, $DB->get_field('ose_recalc_run', 'status', ['id' => $run->id]));
        $this->assertSame('1.4286', $this->stored('eqtd_activites'));
        $this->assertEqualsWithDelta(
            1.4286,
            (float) $DB->get_field('ose_line', 'eqtd', ['id' => $this->meeting->id]),
            0.00001
        );
    }

    /**
     * Un rapport écarté ne remplace rien ; un nouveau recalcul écarte le précédent.
     */
    public function test_recalc_discard(): void {
        global $DB;

        $this->state(campaign_manager::STATE_DECLARATION);
        result_store::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $first = $this->change_divider(3);
        $second = $this->change_divider(4);
        $this->assertSame(recalc_manager::STATUS_DISCARDED, $DB->get_field('ose_recalc_run', 'status', ['id' => $first->id]));
        recalc_manager::execute((int) $first->id);
        recalc_manager::execute((int) $second->id);
        recalc_manager::discard($DB->get_record('ose_recalc_run', ['id' => $second->id]));
        $this->assertSame(recalc_manager::STATUS_DISCARDED, $DB->get_field('ose_recalc_run', 'status', ['id' => $second->id]));
        $this->assertSame('1.4286', $this->stored('eqtd_activites'));
        $this->assertSame(0, $DB->count_records('ose_recalc_item'));
        $this->assertSame([], recalc_manager::open_runs((int) $this->campaign->id));
    }

    /**
     * Un recalcul interrompu reprend où il s'était arrêté.
     */
    public function test_recalc_resumes(): void {
        global $DB;

        $this->state(campaign_manager::STATE_DECLARATION);
        $agents = [$this->agent];
        for ($i = 0; $i < recalc_manager::AGENT_BATCH + 5; $i++) {
            $agent = $this->generator->create_agent($this->campaign);
            $this->generator->create_declaration_line($this->campaign, $agent, $this->meeting_data(), 'reunions');
            $agents[] = $agent;
        }
        $run = recalc_manager::start((int) $this->campaign->id, 0);
        // Une panne après les dix premiers agents : la position est celle du dixième.
        $DB->update_record('ose_recalc_run', (object) ['id' => $run->id, 'status' => recalc_manager::STATUS_COMPUTING,
            'position' => $agents[9]->id, 'done' => 10]);
        recalc_manager::execute((int) $run->id);

        $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
        $this->assertSame(recalc_manager::STATUS_READY, $run->status);
        $this->assertSame(count($agents), (int) $run->done);
        $this->assertSame(count($agents), (int) $run->agents);
        $computed = $DB->get_fieldset_sql(
            'SELECT DISTINCT agentid FROM {ose_recalc_item} WHERE runid = :runid',
            ['runid' => $run->id]
        );
        $this->assertCount(count($agents) - 10, $computed);
        foreach ($computed as $agentid) {
            $this->assertGreaterThan((int) $agents[9]->id, (int) $agentid);
        }
    }

    /**
     * La tâche ad hoc exécute le recalcul, et une campagne close n'est pas recalculée.
     */
    public function test_task_and_closed_campaign(): void {
        global $DB;

        $run = recalc_manager::start((int) $this->campaign->id, 0);
        $this->runAdhocTasks(\mod_ose\task\recalculate::class);
        $this->assertSame(recalc_manager::STATUS_APPLIED, $DB->get_field('ose_recalc_run', 'status', ['id' => $run->id]));
        $this->assertSame('1.4286', $this->stored('eqtd_activites'));

        $this->state(campaign_manager::STATE_CLOTUREE);
        $this->assertNull(recalc_manager::start((int) $this->campaign->id, 0));
    }

    /**
     * 300 agents de 200 lignes, soit 60 000 lignes, se recalculent dans la mémoire par défaut.
     */
    public function test_volume(): void {
        global $DB;

        $this->state(campaign_manager::STATE_PREPARATION);
        $now = time();
        $data = json_encode($this->teaching_data(), JSON_UNESCAPED_UNICODE);
        for ($a = 0; $a < 300; $a++) {
            $agent = $this->generator->create_agent($this->campaign);
            $records = [];
            for ($l = 0; $l < 200; $l++) {
                $records[] = ['campaignid' => $this->campaign->id, 'agentid' => $agent->id, 'rubric' => 'enseignement',
                    'ref' => "V{$a}-{$l}", 'origin' => 'prefill', 'runid' => 0, 'data' => $data, 'eqtd' => null,
                    'flags' => '', 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 0, 'origdata' => $data,
                    'version' => 1, 'status' => '', 'changed' => 0];
            }
            $DB->insert_records('ose_line', $records);
        }
        $this->assertGreaterThanOrEqual(60000, $DB->count_records('ose_line', ['campaignid' => $this->campaign->id]));

        gc_collect_cycles();
        $before = memory_get_usage();
        $run = recalc_manager::start((int) $this->campaign->id, 0, false);
        recalc_manager::execute((int) $run->id);
        $peak = memory_get_peak_usage() - $before;

        $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
        $this->assertSame(recalc_manager::STATUS_APPLIED, $run->status);
        // Les 300 agents ajoutés et celui de la mise en place.
        $this->assertSame(301, (int) $run->done);
        $this->assertSame(0, $DB->count_records_select(
            'ose_line',
            'campaignid = :id AND eqtd IS NULL',
            ['id' => $this->campaign->id]
        ));
        $this->assertSame('800.0000', decimal::of($DB->get_field('ose_result', 'value', ['agentid' => $agent->id,
            'kind' => campaign_calculator::KIND_DECLARED, 'mode' => campaign_calculator::MODE_REALISED,
            'item' => 'eqtd_cours']))->stored());
        // La limite par défaut de PHP est de 128 Mo ; le recalcul en garde la plus grande part libre.
        $this->assertLessThan(64 * 1024 * 1024, $peak);
    }
}
