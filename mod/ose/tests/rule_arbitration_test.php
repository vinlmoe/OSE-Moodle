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
use mod_ose\local\import\table_reader;
use mod_ose\local\output\xlsx_stream;
use mod_ose\local\prefill\proposals;
use mod_ose\local\verification\arbitration_evidence;
use mod_ose\local\verification\rule_arbitration;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\vocabulary;

/**
 * Arbitrage par règle : tous les agents concernés par une règle P1 à P4 tranchés sur une page,
 * chacun avec sa valeur et son motif, chacun en arbitrage propre, figé et scellé ; rien n'est
 * appliqué pour un agent non coché, un agent validé ou un agent arbitré entre-temps.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\verification\rule_arbitration
 * @covers    \mod_ose\output\rule_arbitration
 * @covers    \mod_ose\form\rule_arbitration_import_form
 */
final class rule_arbitration_test extends \advanced_testcase {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \stdClass[] Agents, par nom. */
    private $agents = [];

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /**
     * Campagne au préréglage 2025-2026 en vérification, trois agents à la déclaration soumise.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VERIFICATION, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        foreach (['Hébrard', 'Vasseur', 'Lemaire'] as $lastname) {
            $agent = $this->generator->create_agent($this->campaign, ['lastname' => $lastname, 'firstname' => 'Alex']);
            $this->generator->create_declaration_line($this->campaign, $agent, ['cursus' => 'IUT', 'module' => 'Clinique',
                'intitule' => 'Service de chirurgie', 'date' => '2026-07-10', 'heures' => '4', 'type_heure' => 'TC',
                'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée', 'heures_deplacement' => '',
                'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''], 'enseignement');
            $declaration = $this->generator->create_declaration($this->campaign, $agent);
            $DB->set_field('ose_declaration', 'state', declaration_manager::STATE_SUBMITTED, ['id' => $declaration->id]);
            verification_manager::refresh_agent((int) $this->campaign->id, (int) $agent->id);
            $this->agents[$lastname] = $agent;
        }
    }

    /**
     * Repère du préremplissage, comme la génération l'enregistre.
     *
     * @param string $lastname Agent.
     * @param string $kind Règle.
     * @param array $data Repères.
     * @param string $state État au préremplissage.
     * @return string Clé de la ligne de la grille.
     */
    private function proposal(string $lastname, string $kind, array $data, string $state = proposals::STATE_PENDING): string {
        return 'p' . $this->generator->create_prefill_proposal($this->campaign, $this->agents[$lastname], $kind, $data, $state)->id;
    }

    /**
     * Repère P1 d'un agent.
     *
     * @param string $lastname Agent.
     * @return string Clé de la ligne de la grille.
     */
    private function leave(string $lastname): string {
        return $this->proposal($lastname, proposals::P1, ['start' => '2025-11-03', 'end' => '2025-11-30', 'days' => 28,
            'planned' => 8.0, 'weekly' => 24.0]);
    }

    /**
     * Lignes en vérification d'un agent.
     *
     * @param string $lastname Agent.
     * @return \stdClass[]
     */
    private function lines(string $lastname): array {
        global $DB;

        return $DB->get_records('ose_verif_line', ['campaignid' => $this->campaign->id,
            'agentid' => $this->agents[$lastname]->id, 'replacedby' => 0], 'id');
    }

    /**
     * La liste d'une règle : les agents concernés, ceux qui ne s'arbitrent plus ici signalés.
     */
    public function test_rows(): void {
        $first = $this->leave('Hébrard');
        $second = $this->leave('Vasseur');
        $third = $this->leave('Lemaire');
        $this->generator->validate_agent($this->campaign, $this->agents['Lemaire']);
        $exclusion = $this->proposal('Vasseur', proposals::P5, ['total' => 2.0, 'threshold' => 20]);

        $rows = rule_arbitration::rows($this->campaign, proposals::P1);
        $this->assertSame([$first, $third, $second], array_keys($rows));
        $this->assertSame('', $rows[$first]->blocked);
        $this->assertSame(vocabulary::ARBITRATION_LEAVE, $rows[$first]->type);
        $this->assertStringContainsString('2025-11-03', $rows[$first]->summary);
        $this->assertSame('validated', $rows[$third]->blocked);
        $this->assertSame('exclusion', rule_arbitration::rows($this->campaign, proposals::P5)[$exclusion]->blocked);
        $this->assertSame(3, rule_arbitration::counts($this->campaign)[proposals::P1]);

        // Un repère P2 à P4 accepté au préremplissage est déjà dans les lignes publiées.
        $applied = $this->proposal('Hébrard', proposals::P4, ['sessions' => []], proposals::STATE_ACCEPTED);
        $this->assertSame('applied', rule_arbitration::rows($this->campaign, proposals::P4)[$applied]->blocked);

        // Le rendu propose la saisie pour les seuls agents arbitrables.
        $output = new \mod_ose\output\rule_arbitration(
            proposals::P1,
            $rows,
            [],
            [],
            '',
            new \moodle_url('/mod/ose/arbitrate_rule.php'),
            ['id' => 1],
            true
        );
        $data = $output->export_for_template($GLOBALS['PAGE']->get_renderer('core'));
        $editable = array_column($data['rows'], 'editable', 'proposalid');
        $this->assertTrue($editable[$first]);
        $this->assertFalse($editable[$third]);
    }

    /**
     * Contrôle de la saisie : agents cochés seuls, motif propre ou commun, valeur valide.
     */
    public function test_prepare(): void {
        $first = $this->leave('Hébrard');
        $second = $this->leave('Vasseur');
        $third = $this->leave('Lemaire');
        $rows = rule_arbitration::rows($this->campaign, proposals::P1);
        $input = ['selected' => [$first => 1, $second => 1], 'value' => [$first => '12,5', $second => '-1', $third => '9'],
            'reason' => [$first => 'Certificat versé'], 'seen' => [$first => 0, $second => 0, $third => 0]];

        // Sans motif commun, l'agent sans motif propre est refusé ; l'agent non coché est ignoré.
        [$entries, $errors] = rule_arbitration::prepare($rows, proposals::P1, $input, '');
        $this->assertSame([$first], array_keys($entries));
        $this->assertSame('12.5', $entries[$first]->calls[0]['eqtd']);
        $this->assertSame('Certificat versé', $entries[$first]->reason);
        $this->assertSame(get_string('error:reasonrequired', 'mod_ose'), $errors[$second]);
        $this->assertArrayNotHasKey($third, $errors);

        // Avec un motif, une valeur négative reste refusée.
        [, $errors] = rule_arbitration::prepare($rows, proposals::P1, $input, 'Arrêts de l\'automne');
        $this->assertSame(get_string('error:verifbase', 'mod_ose'), $errors[$second]);

        // Le motif commun complète les agents sans motif propre.
        $input['value'][$second] = '6';
        [$entries, $errors] = rule_arbitration::prepare($rows, proposals::P1, $input, 'Arrêts de l\'automne');
        $this->assertSame([], $errors);
        $this->assertSame('Arrêts de l\'automne', $entries[$second]->reason);
        $this->assertSame('Certificat versé', $entries[$first]->reason);

        // Un agent arbitré depuis l'affichage est refusé.
        $input['seen'][$first] = 99;
        [, $errors] = rule_arbitration::prepare($rows, proposals::P1, $input, 'Motif');
        $this->assertSame(get_string('rulebatcherror:changed', 'mod_ose'), $errors[$first]);
    }

    /**
     * Enregistrement : un arbitrage par agent, figé avec ses aides et le lot, scellé, chaîne intacte.
     */
    public function test_record_leave(): void {
        global $DB;

        $first = $this->leave('Hébrard');
        $second = $this->leave('Vasseur');
        $rows = rule_arbitration::rows($this->campaign, proposals::P1);
        $input = ['selected' => [$first => 1, $second => 1], 'value' => [$first => '12', $second => '6'],
            'seen' => [$first => 0, $second => 0]];
        [$entries] = rule_arbitration::prepare($rows, proposals::P1, $input, 'Arrêts maladie, certificats versés');
        [$recorded, $failures] = rule_arbitration::record(
            $this->campaign,
            proposals::P1,
            $entries,
            'Arrêts maladie, certificats versés',
            (int) get_admin()->id
        );
        $this->assertSame([], $failures);
        $this->assertCount(2, $recorded);
        foreach ([$first => '12', $second => '6'] as $proposalid => $eqtd) {
            $arbitration = $recorded[$proposalid][0];
            $this->assertSame(vocabulary::ARBITRATION_LEAVE, $arbitration->type);
            $this->assertEquals((float) $eqtd, (float) $arbitration->eqtd);
            $aids = json_decode($DB->get_field('ose_arbitration', 'aids', ['id' => $arbitration->id]), true);
            $this->assertSame(
                ['kind' => 'p1', 'count' => 2, 'commonreason' => 'Arrêts maladie, certificats versés',
                    'row' => (string) $proposalid],
                $aids['batch']
            );
            $this->assertNotEmpty($aids['situation']);
            $leave = $DB->get_field('ose_verif_agent', 'leaveeqtd', ['campaignid' => $this->campaign->id,
                'agentid' => $arbitration->agentid]);
            $this->assertEquals((float) $eqtd, (float) $leave);
        }
        $this->assertSame(
            [arbitration_evidence::INTACT, arbitration_evidence::INTACT],
            array_values(arbitration_evidence::check_campaign((int) $this->campaign->id))
        );

        // Le dossier mentionne le lot.
        $arbitration = $DB->get_record('ose_arbitration', ['id' => $recorded[$first][0]->id]);
        $aids = new \mod_ose\output\arbitration_aids((array) json_decode($arbitration->aids, true), true);
        $this->assertStringContainsString('2', $aids->export_for_template($GLOBALS['PAGE']->get_renderer('core'))['batch']);

        // Les lignes ne sont plus arbitrables tant que l'affichage n'est pas repris.
        [, $errors] = rule_arbitration::prepare(rule_arbitration::rows($this->campaign, proposals::P1), proposals::P1, $input, 'X');
        $this->assertSame(get_string('rulebatcherror:changed', 'mod_ose'), $errors[$first]);
    }

    /**
     * P3 : les lignes de la période d'été converties au type cible, agent par agent ; un agent validé
     * entre l'aperçu et l'enregistrement est refusé sans bloquer les autres.
     */
    public function test_record_conversion(): void {
        $refs = [];
        foreach (['Hébrard', 'Vasseur'] as $lastname) {
            $line = current($this->lines($lastname));
            $refs[$lastname] = $this->proposal($lastname, proposals::P3, ['refs' => [$line->ref], 'hours' => 4.0, 'from' => 'TC',
                'to' => 'TC été']);
        }
        $rows = rule_arbitration::rows($this->campaign, proposals::P3);
        $this->assertSame('TC été', $rows[$refs['Hébrard']]->target);
        $this->assertCount(1, $rows[$refs['Hébrard']]->lines);
        $input = ['selected' => [], 'lines' => [], 'seen' => []];
        foreach ($refs as $proposalid) {
            $input['selected'][$proposalid] = 1;
            $input['lines'][$proposalid] = array_fill_keys(array_keys($rows[$proposalid]->lines), 1);
            $input['seen'][$proposalid] = 0;
        }
        [$entries, $errors] = rule_arbitration::prepare($rows, proposals::P3, $input, 'Séances de juillet');
        $this->assertSame([], $errors);

        $this->generator->validate_agent($this->campaign, $this->agents['Vasseur']);
        [$recorded, $failures] = rule_arbitration::record(
            $this->campaign,
            proposals::P3,
            $entries,
            'Séances de juillet',
            (int) get_admin()->id
        );
        $this->assertSame([$refs['Hébrard']], array_keys($recorded));
        $this->assertSame([$refs['Vasseur']], array_keys($failures));
        $this->assertSame(vocabulary::ARBITRATION_CONVERT, $recorded[$refs['Hébrard']][0]->type);
    }

    /**
     * P2 : la surcharge RH est un contexte ; chaque agent qui a des lignes dans ce contexte est listé,
     * même sans repère clinique, et ses lignes sont celles du contexte. Une campagne close refuse tout.
     */
    public function test_surcharge_context_and_closed_campaign(): void {
        global $DB;

        $agent = $this->agents['Hébrard'];
        $this->generator->create_declaration_line($this->campaign, $agent, ['cursus' => 'Master', 'module' => 'M2',
            'intitule' => 'Cours de renfort', 'date' => '2026-03-02', 'heures' => '6', 'type_heure' => 'TD',
            'contexte' => 'Heures Réalisées en surcharge RH', 'heures_deplacement' => '', 'realise' => 'Oui',
            'previsionnel' => 'Non', 'commentaire' => ''], 'enseignement');
        verification_manager::refresh_agent((int) $this->campaign->id, (int) $agent->id);
        $clinic = $this->proposal('Vasseur', proposals::P2, ['service' => 'Imagerie', 'hours' => 300.0, 'mean' => 200.0,
            'excess' => 100.0, 'benchmark' => 75.0]);

        $rows = rule_arbitration::rows($this->campaign, proposals::P2);
        $key = 'a' . $agent->id;
        $this->assertSame([$key, 'a' . $this->agents['Vasseur']->id], array_keys($rows));
        $this->assertCount(1, $rows[$key]->lines);
        $this->assertStringContainsString('Cours de renfort', current($rows[$key]->lines));
        $this->assertNull($rows[$key]->proposal);
        // Le repère clinique sans ligne dans le contexte s'arbitre sur la page de l'agent.
        $this->assertSame('nolines', $rows['a' . $this->agents['Vasseur']->id]->blocked);
        $this->assertNotEmpty($clinic);

        // Des heures de surcharge sont strictement positives : zéro est refusé (audit G10).
        $input = ['selected' => [$key => 1], 'value' => [$key => '0'], 'seen' => [$key => 0],
            'lines' => [$key => array_fill_keys(array_keys($rows[$key]->lines), 1)]];
        [, $errors] = rule_arbitration::prepare($rows, proposals::P2, $input, 'Renfort du second semestre');
        $this->assertArrayHasKey($key, $errors);
        $input['value'][$key] = '4';
        [$entries, $errors] = rule_arbitration::prepare($rows, proposals::P2, $input, 'Renfort du second semestre');
        $this->assertSame([], $errors);
        [$recorded] = rule_arbitration::record($this->campaign, proposals::P2, $entries, 'Renfort', (int) get_admin()->id);
        $this->assertSame(vocabulary::ARBITRATION_SURCHARGE, $recorded[$key][0]->type);

        // La ligne remplacée reste proposée : une nouvelle décision reprend l'ancienne.
        $rows = rule_arbitration::rows($this->campaign, proposals::P2);
        $this->assertCount(1, $rows[$key]->lines);
        $this->assertCount(1, $rows[$key]->arbitrations);

        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_CLOTUREE, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->expectException(\moodle_exception::class);
        rule_arbitration::record($this->campaign, proposals::P2, $entries, 'Renfort', (int) get_admin()->id);
    }

    /**
     * P4 : pas d'ajustement global ; chaque séance cochée devient sa propre ligne d'enseignement,
     * dont l'eqTD est calculé par le barème.
     */
    public function test_sessions_become_lines(): void {
        global $DB;

        $session = ['key' => 'k1', 'date' => '2026-01-12', 'subject' => 'Examen blanc', 'hours' => '2', 'hourtype' => 'TD',
            'signal' => 'Examen', 'cursus' => 'IUT', 'context' => '', 'slot' => '08:00'];
        $key = $this->proposal('Lemaire', proposals::P4, ['sessions' => [$session, ['key' => 'k2', 'subject' => 'Soutenance',
            'hours' => '3', 'hourtype' => 'CM', 'date' => '2026-01-19'] + $session]]);
        $rows = rule_arbitration::rows($this->campaign, proposals::P4);
        // Une séance est désignée par sa clé, pas par sa place dans le repère.
        $s1 = 's' . substr(sha1('k1'), 0, 12);
        $s2 = 's' . substr(sha1('k2'), 0, 12);
        $this->assertSame([$s1 => 'S1', $s2 => 'S2'], $rows[$key]->linerefs);
        $this->assertSame(vocabulary::ARBITRATION_MANUAL, $rows[$key]->type);

        // Une séance inconnue (repère régénéré entre l'affichage et l'envoi) est refusée.
        $stale = ['selected' => [$key => 1], 'seen' => [$key => 0], 'lines' => [$key => ['s000000000000' => 1]]];
        [, $errors] = rule_arbitration::prepare($rows, proposals::P4, $stale, 'Examens blancs des PCEA');
        $this->assertNotEmpty($errors);

        $input = ['selected' => [$key => 1], 'seen' => [$key => 0], 'lines' => [$key => [$s1 => 1, $s2 => 1]]];
        [$entries, $errors] = rule_arbitration::prepare($rows, proposals::P4, $input, 'Examens blancs des PCEA');
        $this->assertSame([], $errors);
        [$recorded, $failures] = rule_arbitration::record(
            $this->campaign,
            proposals::P4,
            $entries,
            'Examens blancs',
            (int) get_admin()->id
        );
        $this->assertSame([], $failures);
        $this->assertCount(2, $recorded[$key]);
        $first = $recorded[$key][0];
        $this->assertSame('enseignement', $first->rubric);
        $this->assertEquals(2.0, (float) $first->eqtd);
        $this->assertEquals(4.5, (float) $recorded[$key][1]->eqtd);
        $line = $DB->get_record('ose_verif_line', ['arbitrationid' => $first->id], '*', MUST_EXIST);
        $this->assertEquals(2.0, (float) $line->declaredeqtd);

        // Rejouée, la ligne de la grille remplace ses propres lignes, pas les autres lignes manuelles.
        $rows = rule_arbitration::rows($this->campaign, proposals::P4);
        $this->assertCount(2, $rows[$key]->arbitrations);
    }

    /**
     * Tout se modifie : un agent déjà arbitré reçoit la nouvelle décision, l'ancienne est annulée
     * avec le motif, les deux restent au registre ; le type cible P3 se saisit.
     */
    public function test_replace_and_edit(): void {
        global $DB;

        $proposalid = $this->leave('Hébrard');
        $record = function (string $value, string $reason) use ($proposalid): array {
            $rows = rule_arbitration::rows($this->campaign, proposals::P1);
            $input = ['selected' => [$proposalid => 1], 'value' => [$proposalid => $value],
                'seen' => [$proposalid => $rows[$proposalid]->seen]];
            [$entries, $errors] = rule_arbitration::prepare($rows, proposals::P1, $input, $reason);
            $this->assertSame([], $errors);
            return rule_arbitration::record($this->campaign, proposals::P1, $entries, $reason, (int) get_admin()->id);
        };
        [$first] = $record('12', 'Premier certificat');
        $rows = rule_arbitration::rows($this->campaign, proposals::P1);
        $this->assertSame([(int) $first[$proposalid][0]->id], array_map('intval', array_keys($rows[$proposalid]->arbitrations)));

        [$second, $failures] = $record('9,5', 'Certificat rectifié');
        $this->assertSame([], $failures);
        $old = $DB->get_record('ose_arbitration', ['id' => $first[$proposalid][0]->id]);
        $this->assertSame(1, (int) $old->revoked);
        $this->assertStringContainsString('Certificat rectifié', $old->revokereason);
        $this->assertEquals(9.5, (float) $DB->get_field('ose_verif_agent', 'leaveeqtd', ['campaignid' => $this->campaign->id,
            'agentid' => $this->agents['Hébrard']->id]));
        $this->assertSame(2, $DB->count_records('ose_arbitration', ['campaignid' => $this->campaign->id]));
        $this->assertSame(
            [arbitration_evidence::INTACT, arbitration_evidence::INTACT],
            array_values(arbitration_evidence::check_campaign((int) $this->campaign->id))
        );

        // P3 : le type cible proposé se corrige ; vide, il est refusé.
        $line = current($this->lines('Vasseur'));
        $conversion = $this->proposal('Vasseur', proposals::P3, ['refs' => [$line->ref], 'hours' => 4.0, 'from' => 'TC',
            'to' => 'TC été']);
        $rows = rule_arbitration::rows($this->campaign, proposals::P3);
        $input = ['selected' => [$conversion => 1], 'target' => [$conversion => 'TD'], 'seen' => [$conversion => 0],
            'lines' => [$conversion => [(int) $line->id => 1]]];
        [$entries] = rule_arbitration::prepare($rows, proposals::P3, $input, 'Séance à reclasser');
        $this->assertSame('TD', $entries[$conversion]->calls[0]['type']);
        $input['target'][$conversion] = ' ';
        [, $errors] = rule_arbitration::prepare($rows, proposals::P3, $input, 'Séance à reclasser');
        $this->assertSame(get_string('rulebatcherror:target', 'mod_ose'), $errors[$conversion]);
    }

    /**
     * Classeur : l'export se relit tel quel ; rempli, il devient la saisie de la grille, colonnes
     * dans n'importe quel ordre ; repère inconnu, ligne étrangère et colonne absente sont rapportés.
     */
    public function test_export_import(): void {
        $first = $this->leave('Hébrard');
        $second = $this->leave('Vasseur');
        $rows = rule_arbitration::rows($this->campaign, proposals::P1);

        $path = make_request_directory() . '/grille.xlsx';
        $xlsx = new xlsx_stream($path);
        rule_arbitration::export($xlsx, $rows, proposals::P1);
        $xlsx->close();
        $table = table_reader::read_file($path, 'grille.xlsx');
        $this->assertSame(get_string('rulebatchcol_proposal', 'mod_ose'), $table['headers'][0]);
        $this->assertCount(2, $table['rows']);
        $this->assertSame((string) $first, $table['rows'][0]['cells'][0]);

        // Le classeur rempli, colonnes déplacées et intitulés français, comme collé depuis le tableur.
        $text = "Motif\tValeur\tArbitrer\tNuméro du repère\tDernier arbitrage connu\n"
            . "Certificat versé\t12,5\toui\t$first\t0\n"
            . "\t\t\t\t\n"
            . "\t3\tnon\t$second\t0\n"
            . "Inconnu\t1\toui\t999999\t0\n";
        $result = rule_arbitration::import(table_reader::read_text($text), $rows);
        $this->assertSame(1, $result['count']);
        $this->assertSame([$first => 1], $result['input']['selected']);
        $this->assertSame('12,5', $result['input']['value'][$first]);
        $this->assertSame('Certificat versé', $result['input']['reason'][$first]);
        $this->assertCount(1, $result['problems']);
        $this->assertStringContainsString('999999', $result['problems'][0]);
        [$entries, $errors] = rule_arbitration::prepare($rows, proposals::P1, $result['input'], '');
        $this->assertSame([], $errors);
        $this->assertSame('12.5', $entries[$first]->calls[0]['eqtd']);

        // Sans numéro de repère, l'agent est reconnu à son nom ; sans nom ni numéro, rien n'est lu.
        $result = rule_arbitration::import(table_reader::read_text(
            "Agent\tValeur\tArbitrer\tLast arbitration known\nhebrard alex\t3\toui\t0\n"
        ), $rows);
        $this->assertSame([$first => 1], $result['input']['selected']);
        $result = rule_arbitration::import(table_reader::read_text("Statut\tValeur\nEC\t3\n"), $rows);
        $this->assertSame([], $result['input']['selected']);
        $this->assertCount(1, $result['problems']);

        // Le dernier arbitrage connu est celui du classeur, pas celui de l'import : un arbitrage enregistré
        // depuis l'export fait refuser la ligne ; un classeur sans cette colonne n'est pas lu.
        $result = rule_arbitration::import(table_reader::read_text(
            "Agent\tValeur\tArbitrer\tDernier arbitrage connu\nhebrard alex\t3\toui\t12345\n"
        ), $rows);
        [, $errors] = rule_arbitration::prepare($rows, proposals::P1, $result['input'], 'Motif');
        $this->assertArrayHasKey($first, $errors);
        $result = rule_arbitration::import(table_reader::read_text("Agent\tValeur\tArbitrer\nhebrard alex\t3\toui\n"), $rows);
        $this->assertSame([], $result['input']['selected']);
        $this->assertStringContainsString(get_string('rulebatchcol_seen', 'mod_ose'), $result['problems'][0]);

        // P3 : une référence qui n'est pas une ligne du repère est signalée.
        $line = current($this->lines('Lemaire'));
        $conversion = $this->proposal('Lemaire', proposals::P3, ['refs' => [$line->ref], 'hours' => 4.0, 'from' => 'TC',
            'to' => 'TC été']);
        $rows = rule_arbitration::rows($this->campaign, proposals::P3);
        $result = rule_arbitration::import(
            table_reader::read_text("Proposal;Lines;Arbitrate;Last arbitration known\n$conversion;{$line->ref}, XX_1;yes;0\n"),
            $rows
        );
        $this->assertSame([(int) $line->id => 1], $result['input']['lines'][$conversion]);
        $this->assertStringContainsString('XX_1', $result['errors'][$conversion]);
    }
}
