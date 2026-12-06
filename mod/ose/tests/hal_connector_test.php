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
use mod_ose\local\connector\connector_exception;
use mod_ose\local\connector\hal_connector;
use mod_ose\local\connector\hyperplanning_connector;
use mod_ose\local\connector\sync_manager;
use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/fake_hal_client.php');
require_once(__DIR__ . '/fixtures/fake_hyperplanning_client.php');

/**
 * Connecteurs et synchronisation, sur des réponses enregistrées : attribution des publications,
 * publications à vérifier, bascule sur le cache, reprise sans doublon, et rien d'écrit ailleurs
 * que dans les lots. Aucun appel réseau.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\connector\hal_connector
 * @covers    \mod_ose\local\connector\hyperplanning_connector
 * @covers    \mod_ose\local\connector\directory_connector
 * @covers    \mod_ose\local\connector\sync_manager
 * @covers    \mod_ose\local\source\c2
 */
final class hal_connector_test extends \advanced_testcase {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var fake_hal_client Faux client. */
    private $client;

    /** @var \stdClass[] Agents. */
    private $agents = [];

    /**
     * Une campagne en collecte, quatre agents, le faux client branché.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose, ['state' => campaign_manager::STATE_COLLECTE]);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('config_sources'));
        $people = ['hebrard' => ['Hébrard', 'Élodie', 'Premier'], 'vasseur' => ['Vasseur', 'Joséphine', 'Premier'],
            'marchand' => ['Marchand', 'Paul', 'Premier'], 'latour' => ['de La Tour', 'Anne-Marie', 'Second']];
        foreach ($people as $key => [$last, $first, $status]) {
            $this->agents[$key] = $this->generator->create_agent($this->campaign, ['lastname' => $last, 'firstname' => $first,
                'status' => $status]);
        }
        $this->client = new fake_hal_client();
        sync_manager::override('hal', new hal_connector($this->client));
    }

    /**
     * Débranche les faux connecteurs.
     */
    protected function tearDown(): void {
        sync_manager::override('hal', null);
        sync_manager::override('hyperplanning', null);
        parent::tearDown();
    }

    /**
     * Lignes du lot en cours des publications.
     *
     * @return array Liste de [agent, halid, status].
     */
    private function lines(): array {
        global $DB;

        $names = [];
        foreach ($this->agents as $key => $agent) {
            $names[$agent->id] = $key;
        }
        $sourcedef = $DB->get_record(
            'ose_source_def',
            ['campaignid' => $this->campaign->id, 'sourcetype' => 'C2'],
            '*',
            MUST_EXIST
        );
        $batch = batch_manager::current((int) $sourcedef->id);
        $lines = [];
        foreach ($DB->get_records('ose_source_line', ['batchid' => $batch->id], 'id ASC') as $line) {
            $lines[] = [$names[$line->agentid], json_decode($line->data, true)['halid'], $line->status];
        }
        return $lines;
    }

    /**
     * Nombre de lots par état.
     *
     * @return int[]
     */
    private function batches(): array {
        global $DB;

        $sql = 'SELECT state, COUNT(1) FROM {ose_source_batch} GROUP BY state ORDER BY state';
        return array_map('intval', $DB->get_records_sql_menu($sql));
    }

    /**
     * Attribution : tous les mots du nom, et le prénom principal ou son initiale.
     */
    public function test_is_author(): void {
        $this->assertTrue(hal_connector::is_author('Hébrard', 'Élodie', 'Élodie Hébrard'));
        $this->assertTrue(hal_connector::is_author('Hébrard', 'Élodie', 'HEBRARD Elodie'));
        $this->assertTrue(hal_connector::is_author('Hébrard', 'Élodie', 'E. Hebrard'));
        $this->assertTrue(hal_connector::is_author('de La Tour', 'Anne-Marie', 'Anne-Marie de la Tour'));
        $this->assertTrue(hal_connector::is_author('de La Tour', 'Anne-Marie', 'A. De La Tour'));
        $this->assertTrue(hal_connector::is_author('Marchand', 'Paul', 'Paul Marchand-Dupuis'));
        // Il manque un mot du nom, ou le prénom.
        $this->assertFalse(hal_connector::is_author('de La Tour', 'Anne-Marie', 'Anne-Marie Tour'));
        $this->assertFalse(hal_connector::is_author('Hébrard', 'Élodie', 'Marc Hébrard'));
        $this->assertFalse(hal_connector::is_author('Hébrard', 'Élodie', 'Hébrard'));
        // Le prénom ne se confond pas avec le nom.
        $this->assertFalse(hal_connector::is_author('Martin', 'Martin', 'Paul Martin'));
        $this->assertFalse(hal_connector::is_author('', 'Paul', 'Paul Martin'));
    }

    /**
     * Une synchronisation : requêtes émises, attribution, dédoublonnage, publications à vérifier.
     */
    public function test_synchronisation(): void {
        global $DB;

        set_config('halyearsback', 2, 'mod_ose');
        set_config('haldoctype', 'ART', 'mod_ose');
        $result = sync_manager::run('hal', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $result->result);
        $this->assertFalse($result->usedcache);

        // La collection, puis une requête par auteur pour le seul agent contrôlé resté sans publication.
        $this->assertCount(2, $this->client->calls);
        [$query, $filters, $params] = $this->client->calls[0];
        $this->assertSame('*:*', $query);
        $this->assertSame(['producedDate_tdate:[2023-01-01T00:00:00Z TO NOW]', 'docType_s:ART'], $filters);
        $this->assertSame(hal_connector::COLLECTION_ROWS, $params['rows']);
        $this->assertSame('producedDate_tdate desc', $params['sort']);
        $this->assertSame(hal_connector::FIELDS, $params['fl']);
        $this->assertSame('authFullName_t:"Paul Marchand"', $this->client->calls[1][0]);
        $this->assertSame($filters, $this->client->calls[1][1]);
        $this->assertSame(hal_connector::AUTHOR_ROWS, $this->client->calls[1][2]['rows']);

        // Même DOI ou même titre : une seule ligne. La requête par auteur ne fait que proposer.
        $this->assertSame([
            ['hebrard', 'hal-0001', analyser::STATUS_OK],
            ['hebrard', 'hal-0002', analyser::STATUS_OK],
            ['vasseur', 'hal-0002', analyser::STATUS_OK],
            ['marchand', 'hal-0010', analyser::STATUS_TOCHECK],
            ['marchand', 'hal-0011', analyser::STATUS_TOCHECK],
        ], $this->lines());

        $batch = $DB->get_record('ose_source_batch', ['id' => $result->batchid], '*', MUST_EXIST);
        $this->assertSame(batch_manager::STATE_CHECKED, $batch->state);
        $this->assertSame(batch_manager::ORIGIN_CONNECTOR, $batch->origin);
        $this->assertSame(2, json_decode($batch->report, true)[analyser::STATUS_TOCHECK]);
        $line = $DB->get_record('ose_source_line', ['batchid' => $batch->id, 'agentid' => $this->agents['hebrard']->id,
            'status' => analyser::STATUS_OK], '*', IGNORE_MULTIPLE);
        $this->assertSame(
            ['halid' => 'hal-0001', 'doi' => '10.1000/a1', 'title' => 'Étude des sols',
            'authors' => 'Élodie Hébrard, Jean Tiers', 'journal' => 'Revue fictive', 'year' => '2024', 'doctype' => '',
            'agentid' => (string) $this->agents['hebrard']->id, 'agentname' => 'Hébrard Élodie', 'tocheck' => '0'],
            json_decode($line->data, true)
        );

        $state = sync_manager::state((int) $this->campaign->id, 'hal');
        $this->assertSame('ok', sync_manager::status(sync_manager::get('hal'), $state));
        $this->assertSame((int) $batch->id, (int) $state->batchid);

        // L'acceptation d'un lot de connecteur ne prévient personne.
        $sink = $this->redirectMessages();
        batch_manager::accept((int) $batch->id);
        $this->assertSame(0, $sink->count());
        $this->assertSame(0, $DB->count_records('ose_notification'));
    }

    /**
     * La date de début et la liste des agents toujours contrôlés se règlent par campagne.
     */
    public function test_campaign_options(): void {
        sync_manager::set_options((int) $this->campaign->id, 'hal', ['startdate' => gmmktime(0, 0, 0, 6, 1, 2020),
            'alwaysagents' => [(int) $this->agents['hebrard']->id]]);
        sync_manager::run('hal', $this->campaign, 2);

        $this->assertSame('producedDate_tdate:[2020-06-01T00:00:00Z TO NOW]', $this->client->calls[0][1][0]);
        $this->assertSame(
            ['*:*', 'authFullName_t:"Élodie Hébrard"', 'authFullName_t:"Paul Marchand"'],
            array_column($this->client->calls, 0)
        );
        // Ce que la collection lui attribue déjà n'est pas reproposé.
        $this->assertSame([
            ['hebrard', 'hal-0001', analyser::STATUS_OK],
            ['hebrard', 'hal-0002', analyser::STATUS_OK],
            ['vasseur', 'hal-0002', analyser::STATUS_OK],
            ['hebrard', 'hal-0020', analyser::STATUS_TOCHECK],
            ['marchand', 'hal-0010', analyser::STATUS_TOCHECK],
            ['marchand', 'hal-0011', analyser::STATUS_TOCHECK],
        ], $this->lines());
    }

    /**
     * Le gestionnaire retient ou écarte une publication proposée ; sa décision vaut pour les synchronisations suivantes.
     */
    public function test_decisions(): void {
        global $DB;

        sync_manager::run('hal', $this->campaign, 2);
        $tocheck = $DB->get_records('ose_source_line', ['status' => analyser::STATUS_TOCHECK], 'id ASC');
        $this->assertCount(2, $tocheck);
        [$first, $second] = array_values($tocheck);
        hal_connector::decide($this->campaign, (int) $first->id, hal_connector::DECISION_CONFIRMED);
        hal_connector::decide($this->campaign, (int) $second->id, hal_connector::DECISION_DISMISSED);
        $this->assertSame([
            ['hebrard', 'hal-0001', analyser::STATUS_OK],
            ['hebrard', 'hal-0002', analyser::STATUS_OK],
            ['vasseur', 'hal-0002', analyser::STATUS_OK],
            ['marchand', 'hal-0010', analyser::STATUS_OK],
            ['marchand', 'hal-0011', analyser::STATUS_IGNORED],
        ], $this->lines());
        // Une ligne déjà décidée ne se décide pas deux fois.
        try {
            hal_connector::decide($this->campaign, (int) $first->id, hal_connector::DECISION_DISMISSED);
            $this->fail('La ligne n\'est plus à vérifier.');
        } catch (\dml_missing_record_exception $error) {
            $this->assertSame(0, $DB->count_records('ose_source_line', ['status' => analyser::STATUS_TOCHECK]));
        }

        // La collection a changé : nouveau lot, sans redemander ce qui a été décidé.
        $this->client->collection = 'collection_later';
        $result = sync_manager::run('hal', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $result->result);
        $this->assertSame([
            ['hebrard', 'hal-0001', analyser::STATUS_OK],
            ['hebrard', 'hal-0002', analyser::STATUS_OK],
            ['hebrard', 'hal-0006', analyser::STATUS_OK],
            ['vasseur', 'hal-0002', analyser::STATUS_OK],
            ['marchand', 'hal-0010', analyser::STATUS_OK],
        ], $this->lines());
        $this->assertSame(['checked' => 1, 'replaced' => 1], $this->batches());
    }

    /**
     * Une décision relit les réglages sous verrou au moment de les écrire : ce qu'un autre
     * gestionnaire a enregistré entre l'affichage et la décision (une autre décision, la liste
     * des agents contrôlés) n'est pas effacé. Une ligne tranchée entre-temps est refusée.
     */
    public function test_decision_keeps_concurrent_options(): void {
        global $DB;

        sync_manager::run('hal', $this->campaign, 2);
        [$first, $second] = array_values($DB->get_records('ose_source_line', ['status' => analyser::STATUS_TOCHECK], 'id ASC'));
        $firstdata = json_decode($first->data, true);
        $seconddata = json_decode($second->data, true);

        // Un autre gestionnaire a tranché la première ligne et réglé les agents contrôlés pendant
        // que la page du premier était ouverte.
        hal_connector::decide($this->campaign, (int) $first->id, hal_connector::DECISION_CONFIRMED);
        sync_manager::update_options((int) $this->campaign->id, 'hal', function (array $options): array {
            $options['alwaysagents'] = [(int) $this->agents['vasseur']->id];
            return $options;
        });
        hal_connector::decide($this->campaign, (int) $second->id, hal_connector::DECISION_DISMISSED);

        $options = sync_manager::options((int) $this->campaign->id, 'hal');
        $this->assertSame([(int) $this->agents['vasseur']->id], $options['alwaysagents']);
        $this->assertSame(hal_connector::DECISION_CONFIRMED, $options['decisions'][$first->agentid][$firstdata['halid']]);
        $this->assertSame(hal_connector::DECISION_DISMISSED, $options['decisions'][$second->agentid][$seconddata['halid']]);

        // Une décision refusée n'écrit rien : ni réglage, ni journal.
        $logs = $DB->count_records('ose_log');
        try {
            hal_connector::decide($this->campaign, (int) $second->id, hal_connector::DECISION_CONFIRMED);
            $this->fail('La ligne a déjà été tranchée.');
        } catch (\moodle_exception $error) {
            $this->assertSame($options, sync_manager::options((int) $this->campaign->id, 'hal'));
            $this->assertSame($logs, $DB->count_records('ose_log'));
        }
    }

    /**
     * La campagne suivante reprend les réglages HAL : les agents et les décisions suivent les
     * agents repris, la date de début se décale d'un an.
     */
    public function test_options_carried_to_next_campaign(): void {
        $start = gmmktime(0, 0, 0, 6, 1, 2020);
        $hebrard = (int) $this->agents['hebrard']->id;
        $vasseur = (int) $this->agents['vasseur']->id;
        sync_manager::set_options((int) $this->campaign->id, 'hal', ['startdate' => $start,
            'alwaysagents' => [$hebrard, $vasseur], 'decisions' => [$hebrard => ['hal-0020' => 'dismissed']]]);
        $next = (object) ['id' => 0, 'startdate' => $this->campaign->startdate + YEARSECS];

        $carried = (new hal_connector(new fake_hal_client()))->carry_options(
            sync_manager::options((int) $this->campaign->id, 'hal'),
            $next,
            $this->campaign,
            [$hebrard => 901]
        );
        $this->assertSame($start + YEARSECS, $carried['startdate']);
        $this->assertSame([901], $carried['alwaysagents']);
        $this->assertSame([901 => ['hal-0020' => 'dismissed']], $carried['decisions']);
    }

    /**
     * Service indisponible : la dernière réponse valide est reprise, et cela se voit.
     */
    public function test_falls_back_on_cache(): void {
        global $DB;

        // Sans réponse antérieure, il n'y a rien à reprendre : aucun lot.
        $this->client->failfrom = 1;
        $result = sync_manager::run('hal', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_FAILED, $result->result);
        $this->assertSame('The service answered with an error (HTTP code 503).', $result->message);
        $this->assertSame([], $this->batches());
        $state = sync_manager::state((int) $this->campaign->id, 'hal');
        $this->assertSame('failed', sync_manager::status(sync_manager::get('hal'), $state));

        $this->client->failfrom = null;
        $first = sync_manager::run('hal', $this->campaign, 2);
        $lines = $this->lines();

        // Panne : le cache dit ce que le lot en cours dit déjà, rien n'est réécrit.
        $this->client->failfrom = 1;
        $result = sync_manager::run('hal', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_UNCHANGED, $result->result);
        $this->assertTrue($result->usedcache);
        $this->assertSame($first->batchid, $result->batchid);
        $state = sync_manager::state((int) $this->campaign->id, 'hal');
        $this->assertSame('cache', sync_manager::status(sync_manager::get('hal'), $state));
        $this->assertSame('The service answered with an error (HTTP code 503).', $state->failuremessage);
        $this->assertSame(['checked' => 1], $this->batches());

        // Panne alors que les agents ont changé : le lot est refait à partir du cache, avec l'avertissement.
        $this->agents['tiers'] = $this->generator->create_agent($this->campaign, ['lastname' => 'Tiers', 'firstname' => 'Jean',
            'status' => 'Second']);
        $result = sync_manager::run('hal', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $result->result);
        $this->assertTrue($result->usedcache);
        $expected = array_merge(array_slice($lines, 0, 3), [['tiers', 'hal-0001', analyser::STATUS_OK]], array_slice($lines, 3));
        $this->assertSame($expected, $this->lines());

        // Une réponse illisible ne remplace jamais le cache.
        $this->client->failfrom = null;
        $this->client->garbage = '<html>Maintenance</html>';
        $result = sync_manager::run('hal', $this->campaign, 2);
        $this->assertTrue($result->usedcache);
        $this->assertSame(sync_manager::RESULT_UNCHANGED, $result->result);
        $this->assertStringNotContainsString('Maintenance', $result->message);
        $this->assertStringNotContainsString('Maintenance', $DB->get_field('ose_connector_state', 'cache', [
            'campaignid' => $this->campaign->id, 'connector' => 'hal']));

        // Le service revenu, l'état repasse à jour.
        $this->client->garbage = null;
        sync_manager::run('hal', $this->campaign, 2);
        $state = sync_manager::state((int) $this->campaign->id, 'hal');
        $this->assertSame('ok', sync_manager::status(sync_manager::get('hal'), $state));
    }

    /**
     * Panne au milieu d'une synchronisation : ni lot à moitié écrit, ni doublon à la reprise.
     */
    public function test_resumes_without_duplicate(): void {
        global $DB;

        // La collection répond, la requête par auteur tombe en panne.
        $this->client->failfrom = 2;
        $result = sync_manager::run('hal', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_FAILED, $result->result);
        $this->assertSame(0, $DB->count_records('ose_source_batch'));
        $this->assertSame(0, $DB->count_records('ose_source_line'));
        $this->assertEmpty($DB->get_field('ose_connector_state', 'cache', ['campaignid' => $this->campaign->id]));

        $this->client->failfrom = null;
        $first = sync_manager::run('hal', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $first->result);
        $count = $DB->count_records('ose_source_line');

        // Rejouée, la même synchronisation ne crée rien de plus.
        foreach ([1, 2] as $unused) {
            $again = sync_manager::run('hal', $this->campaign, 2);
            $this->assertSame(sync_manager::RESULT_UNCHANGED, $again->result);
            $this->assertSame($first->batchid, $again->batchid);
        }
        $this->assertSame(['checked' => 1], $this->batches());
        $this->assertSame($count, $DB->count_records('ose_source_line'));
        $this->assertSame(1, $DB->count_records('ose_source_def', ['sourcetype' => 'C2']));
        $this->assertSame(1, $DB->count_records('ose_connector_state'));
    }

    /**
     * Une synchronisation n'écrit que le lot, ses lignes et l'état du connecteur : jamais ailleurs.
     */
    public function test_writes_only_batches(): void {
        global $DB;

        $count = static function () use ($DB): array {
            $counts = [];
            foreach ($DB->get_tables(false) as $table) {
                if (strpos($table, 'ose') === 0) {
                    $counts[$table] = $DB->count_records($table);
                }
            }
            return $counts;
        };
        $before = $count();
        sync_manager::run('hal', $this->campaign, 2);
        $changed = array_keys(array_diff_assoc($count(), $before));
        sort($changed);
        $this->assertSame(['ose_connector_state', 'ose_log', 'ose_source_batch', 'ose_source_def', 'ose_source_line'], $changed);
    }

    /**
     * Synchronisation planifiée, connecteur non réglé, campagne clôturée, annuaire.
     */
    public function test_scheduled_and_guards(): void {
        $report = sync_manager::run_scheduled('hal');
        $this->assertSame([$this->campaign->label . ' : created'], $report);
        $this->assertSame([$this->campaign->label . ' : unchanged'], sync_manager::run_scheduled('hal'));

        // Le vrai connecteur, sans collection réglée, ne fait rien et n'appelle rien.
        sync_manager::override('hal', null);
        set_config('halcollection', '', 'mod_ose');
        $this->assertFalse(sync_manager::get('hal')->is_configured());
        $this->assertSame([], sync_manager::run_scheduled('hal'));
        $state = sync_manager::state((int) $this->campaign->id, 'hal');
        $this->assertSame('notconfigured', sync_manager::status(sync_manager::get('hal'), $state));
        try {
            sync_manager::run('hal', $this->campaign, 2);
            $this->fail('Un connecteur non réglé ne se synchronise pas.');
        } catch (connector_exception $error) {
            $this->assertSame('connectorerror:notconfigured', $error->errorcode);
        }

        // L'annuaire n'est qu'un point d'extension : sans export branché, il ne crée rien.
        $directory = sync_manager::get('directory');
        $this->assertFalse($directory->is_configured());
        $this->assertNull($directory->source_type());
        try {
            $directory->fetch($this->campaign);
            $this->fail('Sans export branché, l\'annuaire ne rend rien.');
        } catch (connector_exception $error) {
            $this->assertSame('connectorerror:notconfigured', $error->errorcode);
        }

        // Une campagne clôturée ne reçoit plus de lot.
        sync_manager::override('hal', new hal_connector($this->client));
        $closed = $this->generator->transition($this->campaign, campaign_manager::STATE_CLOTUREE);
        $this->expectException(\moodle_exception::class);
        sync_manager::run('hal', $closed, 2);
    }

    /**
     * Emploi du temps par le service : même structure que le fichier, identifiant source comme clé.
     */
    public function test_hyperplanning_connector(): void {
        global $DB;

        // Le client livré ne connaît pas encore les opérations du service : il le dit, sans rien inventer.
        set_config('hpurl', 'https://hp.example.invalid/hpsw', 'mod_ose');
        set_config('hpuser', 'compte', 'mod_ose');
        set_config('hppassword', 'motdepasse-secret', 'mod_ose');
        $result = sync_manager::run('hyperplanning', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_FAILED, $result->result);
        $this->assertStringContainsString('Extraction HP', $result->message);
        $this->assertStringNotContainsString('motdepasse-secret', json_encode($DB->get_records('ose_log')));
        $this->assertStringNotContainsString('hp.example.invalid', $result->message);

        $client = new fake_hyperplanning_client();
        $client->sessions = [
            ['id' => 'HP-1', 'date' => '2025-09-12', 'slot' => '08h00', 'duration' => '1.5', 'subject' => 'Anatomie',
                'memo' => 'CM', 'public' => 'A1', 'room' => 'Amphi 1', 'teachers' => ['Hébrard Élodie', 'Vasseur Joséphine']],
            ['id' => 'HP-2', 'date' => '2025-09-19', 'slot' => '10h00', 'duration' => '2', 'subject' => 'Biochimie',
                'memo' => '', 'public' => 'A1', 'room' => 'Labo', 'teachers' => ['Marchand Paul']],
            // Le service rend parfois deux fois la même séance.
            ['id' => 'HP-2', 'date' => '2025-09-19', 'slot' => '10h00', 'duration' => '2', 'subject' => 'Biochimie',
                'memo' => '', 'public' => 'A1', 'room' => 'Labo', 'teachers' => ['Marchand Paul']],
        ];
        sync_manager::override('hyperplanning', new hyperplanning_connector($client));
        $this->assertSame('The service answered (HTTP code 200).', sync_manager::get('hyperplanning')->test_connection());

        $result = sync_manager::run('hyperplanning', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_CREATED, $result->result);
        $lines = array_values($DB->get_records('ose_source_line', ['batchid' => $result->batchid], 'id ASC'));
        $this->assertCount(3, $lines);
        $this->assertSame(['HP-1', 'HP-1', 'HP-2'], array_map(static function (\stdClass $line): string {
            return json_decode($line->data, true)['sessionid'];
        }, $lines));
        $this->assertSame('1.5', json_decode($lines[0]->data, true)['hours']);
        $this->assertSame((int) $this->agents['marchand']->id, (int) $lines[2]->agentid);

        // Panne : le cache redonne le même lot.
        $client->down = true;
        $again = sync_manager::run('hyperplanning', $this->campaign, 2);
        $this->assertSame(sync_manager::RESULT_UNCHANGED, $again->result);
        $this->assertTrue($again->usedcache);
        $this->assertSame('The service does not answer.', $again->message);
    }
}
