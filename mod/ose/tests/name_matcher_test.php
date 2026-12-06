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

use mod_ose\local\matching\name_matcher;

/**
 * Tests du rapprochement des noms écrits en texte libre, et des décisions du gestionnaire
 * (une à une ou en lot).
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\matching\name_matcher
 */
final class name_matcher_test extends \advanced_testcase {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /** @var \stdClass[] Agents de la campagne, par repère. */
    private $agents = [];

    /**
     * Prépare une campagne et ses agents (personnes fictives).
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $people = [
            'accent' => ['Hébrard', 'Élodie', ''],
            'compound' => ['Le Goff-Moreau', 'Anne-Lise', ''],
            'particle' => ['de la Tourette', 'Émile', ''],
            'short' => ['Vasseur', 'Joséphine', 'Jo Vasseur'],
            'twin1' => ['Marchand', 'Paul', ''],
            'twin2' => ['Marchand', 'Lucie', ''],
        ];
        foreach ($people as $key => [$lastname, $firstname, $shortname]) {
            $this->agents[$key] = $this->generator->create_agent($this->campaign, ['lastname' => $lastname,
                'firstname' => $firstname, 'shortname' => $shortname]);
        }
    }

    /**
     * Rapprocheur neuf : il relit agents et alias.
     *
     * @return name_matcher
     */
    private function matcher(): name_matcher {
        return new name_matcher($this->campaign->id);
    }

    /**
     * Normalisation : ASCII, majuscules, ponctuation, espaces, civilités.
     */
    public function test_normalise(): void {
        $this->assertSame('HEBRARD ELODIE', name_matcher::normalise('  Hébrard   Élodie '));
        $this->assertSame('LE GOFF MOREAU ANNE LISE', name_matcher::normalise('Le Goff-Moreau, Anne-Lise'));
        $this->assertSame('D ALEMBERT', name_matcher::normalise("d'Alembert"));
        $this->assertSame('D ALEMBERT', name_matcher::normalise('d’Alembert'));
        foreach (['M. Hébrard', 'Mme Hébrard', 'Mlle Hébrard', 'Dr Hébrard', 'Pr. Hébrard', 'Prof Hébrard'] as $written) {
            $this->assertSame('HEBRARD', name_matcher::normalise($written), $written);
        }
        $this->assertSame('', name_matcher::normalise(' - '));
    }

    /**
     * La clé « mots triés » ne dépend pas de l'ordre nom/prénom.
     */
    public function test_sorted_key(): void {
        $this->assertSame('ELODIE HEBRARD', name_matcher::sorted_key('Hébrard Élodie'));
        $this->assertSame(name_matcher::sorted_key('Élodie HÉBRARD'), name_matcher::sorted_key('hebrard, elodie'));
    }

    /**
     * Accents, noms composés, particules, ordre inversé et civilités mènent au bon agent.
     *
     * @dataProvider fullname_provider
     * @param string $written Nom tel qu'il est écrit dans une source.
     * @param string $expected Repère de l'agent attendu.
     */
    public function test_match_fullname(string $written, string $expected): void {
        $result = $this->matcher()->match($written);
        $this->assertSame(name_matcher::OUTCOME_AGENT, $result->outcome);
        $this->assertEquals($this->agents[$expected]->id, $result->agentid);
        $this->assertSame('fullname', $result->via);
    }

    /**
     * Écritures d'un nom complet.
     *
     * @return array
     */
    public static function fullname_provider(): array {
        return [
            'sans accents' => ['HEBRARD Elodie', 'accent'],
            'accents et casse' => ['hébrard élodie', 'accent'],
            'ordre inversé' => ['Élodie Hébrard', 'accent'],
            'civilité' => ['Mme Hébrard Élodie', 'accent'],
            'civilité pointée' => ['Dr. Élodie HEBRARD', 'accent'],
            'nom composé avec tirets' => ['Le Goff-Moreau Anne-Lise', 'compound'],
            'nom composé sans tirets' => ['ANNE LISE LE GOFF MOREAU', 'compound'],
            'particule' => ['Émile de la Tourette', 'particle'],
            'particule en majuscules' => ['DE LA TOURETTE EMILE', 'particle'],
        ];
    }

    /**
     * Nom d'usage court, puis nom de famille seul s'il est unique.
     */
    public function test_match_shortname_and_lastname(): void {
        $matcher = $this->matcher();
        $short = $matcher->match('Jo Vasseur');
        $this->assertEquals($this->agents['short']->id, $short->agentid);
        $this->assertSame('shortname', $short->via);

        $alone = $matcher->match('Pr HEBRARD');
        $this->assertEquals($this->agents['accent']->id, $alone->agentid);
        $this->assertSame('lastname', $alone->via);

        // Deux agents portent ce nom : il ne désigne personne.
        $ambiguous = $matcher->match('Marchand');
        $this->assertSame(name_matcher::OUTCOME_UNMATCHED, $ambiguous->outcome);
        $this->assertNull($ambiguous->agentid);
        $this->assertEquals($this->agents['twin2']->id, $matcher->match('Marchand Lucie')->agentid);
    }

    /**
     * L'alias l'emporte, se réutilise, et peut écarter un intervenant extérieur.
     */
    public function test_alias(): void {
        $matcher = $this->matcher();
        $this->assertSame(name_matcher::OUTCOME_UNMATCHED, $matcher->match('P. Marchand')->outcome);

        $matcher->set_alias('P. Marchand', name_matcher::OUTCOME_AGENT, $this->agents['twin1']->id);
        $matcher->set_alias('Cabinet Extérieur', name_matcher::OUTCOME_EXTERNAL);

        $result = $this->matcher()->match('marchand p');
        $this->assertSame('alias', $result->via);
        $this->assertEquals($this->agents['twin1']->id, $result->agentid);
        $external = $this->matcher()->match('CABINET EXTERIEUR');
        $this->assertSame(name_matcher::OUTCOME_EXTERNAL, $external->outcome);
        $this->assertNull($external->agentid);
    }

    /**
     * Un alias vers un agent exige un agent de la campagne.
     */
    public function test_alias_requires_agent(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:aliasagentrequired', 'mod_ose'));
        $this->matcher()->set_alias('Inconnu', name_matcher::OUTCOME_AGENT, null);
    }

    /**
     * Une ligne à plusieurs enseignants est éclatée, avec l'indicateur de co-intervention.
     */
    public function test_cointervention(): void {
        $this->assertSame(
            ['Hébrard Élodie', 'Vasseur Joséphine', 'Marchand Paul'],
            name_matcher::split('Hébrard Élodie, Vasseur Joséphine et Marchand Paul')
        );

        $results = $this->matcher()->match_line('Hébrard Élodie et Jo Vasseur', 'Planning', 'L12');
        $this->assertCount(2, $results);
        $this->assertEquals($this->agents['accent']->id, $results[0]->agentid);
        $this->assertEquals($this->agents['short']->id, $results[1]->agentid);
        $this->assertTrue($results[0]->cointervention);
        $this->assertTrue($results[1]->cointervention);

        $single = $this->matcher()->match_line('Hébrard Élodie');
        $this->assertCount(1, $single);
        $this->assertFalse($single[0]->cointervention);
    }

    /**
     * Un nom non reconnu entre dans la file, avec sa source, ses lignes et ses propositions.
     */
    public function test_queue_and_proposals(): void {
        global $DB;

        $matcher = $this->matcher();
        $matcher->match_line('Hebrart Elodie', 'Planning', 'L3');
        $matcher->match_line('Hebrart Elodie', 'Planning', 'L7');
        $entries = $DB->get_records('ose_unmatched', ['campaignid' => $this->campaign->id]);
        $this->assertCount(1, $entries);
        $entry = reset($entries);
        $this->assertSame('Planning', $entry->source);
        $this->assertStringContainsString('L3', $entry->linerefs);
        $this->assertStringContainsString('L7', $entry->linerefs);
        $this->assertSame(name_matcher::STATUS_PENDING, $entry->status);

        // Distance d'édition sur la clé : une faute de frappe propose le bon agent.
        $proposals = $matcher->proposals('Hebrart Elodie');
        $this->assertSame([(int) $this->agents['accent']->id], array_map('intval', array_keys($proposals)));
        // Nom de famille exact et unique, en tête.
        $proposals = $matcher->proposals('Vasseur J.');
        $this->assertEquals($this->agents['short']->id, array_key_first($proposals));
        $this->assertLessThanOrEqual(5, count($matcher->proposals('Marchand')));
        $this->assertSame([], $matcher->proposals('Zzzzzzzzzzzz Qqqqqqqqqq'));
    }

    /**
     * La décision du gestionnaire crée un alias et vide la file ; elle ne se prend qu'une fois.
     */
    public function test_resolve(): void {
        global $DB;

        $matcher = $this->matcher();
        $matcher->match_line('Marchand', 'Réunions', 'R1');
        $entry = $DB->get_record('ose_unmatched', ['campaignid' => $this->campaign->id], '*', MUST_EXIST);

        $matcher->resolve($entry->id, name_matcher::OUTCOME_AGENT, $this->agents['twin2']->id);

        $this->assertSame(name_matcher::STATUS_RESOLVED, $DB->get_field('ose_unmatched', 'status', ['id' => $entry->id]));
        $this->assertEquals($this->agents['twin2']->id, $this->matcher()->match('MARCHAND')->agentid);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:namealreadyresolved', 'mod_ose'));
        $this->matcher()->resolve($entry->id, name_matcher::OUTCOME_IGNORE);
    }

    /**
     * Propositions uniques acceptées en lot : seule la proposition confirmée et toujours valable
     * est acceptée, avec journal et événement ; un nom déjà tranché est écarté.
     */
    public function test_accept_unique(): void {
        global $DB;

        $this->matcher()->match_line('Hebrar Elodie', 'Réunions', 'R1');
        $entry = $DB->get_record('ose_unmatched', ['campaignid' => $this->campaign->id], '*', MUST_EXIST);
        $unique = $this->matcher()->unique_proposals();
        $this->assertSame((int) $this->agents['accent']->id, $unique[(int) $entry->id]);

        $cm = get_coursemodule_from_instance('ose', $this->campaign->oseid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        // La proposition a changé depuis la confirmation : rien n'est accepté.
        $result = name_matcher::accept_unique($this->campaign, $context, [$entry->id => $this->agents['twin1']->id]);
        $this->assertSame(['accepted' => 0, 'skipped' => 1], $result);
        $this->assertSame(name_matcher::STATUS_PENDING, $DB->get_field('ose_unmatched', 'status', ['id' => $entry->id]));

        $sink = $this->redirectEvents();
        $result = name_matcher::accept_unique($this->campaign, $context, $unique);
        $this->assertSame(['accepted' => 1, 'skipped' => 0], $result);
        $this->assertSame(name_matcher::STATUS_RESOLVED, $DB->get_field('ose_unmatched', 'status', ['id' => $entry->id]));
        $this->assertEquals($this->agents['accent']->id, $this->matcher()->match('Hebrar Elodie')->agentid);
        $this->assertTrue($DB->record_exists('ose_log', ['campaignid' => $this->campaign->id, 'action' => 'name_resolved']));
        $events = array_filter($sink->get_events(), static function ($event): bool {
            return $event instanceof \mod_ose\event\name_resolved;
        });
        $this->assertCount(1, $events);

        // Rejouer la même confirmation (double envoi) ne retranche rien.
        $this->assertSame(['accepted' => 0, 'skipped' => 1], name_matcher::accept_unique($this->campaign, $context, $unique));
    }

    /**
     * Les alias suivent la campagne suivante, vers les agents copiés.
     */
    public function test_aliases_are_copied(): void {
        global $DB;

        $this->matcher()->set_alias('P. Marchand', name_matcher::OUTCOME_AGENT, $this->agents['twin1']->id);
        $this->matcher()->set_alias('Cabinet Extérieur', name_matcher::OUTCOME_EXTERNAL);
        $ose = $DB->get_record('ose', ['id' => $this->campaign->oseid], '*', MUST_EXIST);

        $next = $this->generator->create_campaign($ose, ['previousid' => $this->campaign->id], ['agents', 'aliases']);

        $result = (new name_matcher($next->id))->match('P. Marchand');
        $this->assertSame('alias', $result->via);
        $copy = $DB->get_record('ose_agent', ['id' => $result->agentid], '*', MUST_EXIST);
        $this->assertEquals($next->id, $copy->campaignid);
        $this->assertSame('Paul', $copy->firstname);
        $this->assertSame(name_matcher::OUTCOME_EXTERNAL, (new name_matcher($next->id))->match('Cabinet Extérieur')->outcome);
    }
}
