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
use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\grid;
use mod_ose\local\source\line_reassigner;
use mod_ose\local\source\source_type;
use mod_ose\local\config\config_manager;

/**
 * Tests de la grille de saisie (reprise, correction, ajout) et de la réattribution des lignes.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\source\line_reassigner
 * @covers    \mod_ose\local\source\grid
 * @covers    \mod_ose\local\source\analyser
 * @covers    \mod_ose\local\source\batch_manager
 */
final class line_reassigner_test extends \advanced_testcase {
    /** @var \context_module Contexte de l'activité. */
    private $context;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /** @var \stdClass Campagne en collecte. */
    private $campaign;

    /** @var \stdClass Responsable du département A, déposant de la source des cours. */
    private $head;

    /** @var \stdClass Déposant d'une autre source, sans département. */
    private $other;

    /** @var \stdClass[] Agents par nom de famille. */
    private $agents = [];

    /** @var \stdClass Source des cours (S1), confiée au département A. */
    private $courses;

    /** @var \stdClass Source des réunions (S8), confiée à l'autre déposant. */
    private $meetings;

    /**
     * Prépare une campagne en collecte : deux départements, trois agents, deux sources.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->context = \context_module::instance($ose->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->head = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->other = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($campaign, $this->generator->config_fixture('config_sources'));
        $depta = $this->generator->create_dept($campaign, ['name' => 'A']);
        $deptb = $this->generator->create_dept($campaign, ['name' => 'B']);
        $this->generator->create_dept_head($depta, $this->head->id);
        foreach ([['Hébrard', 'Élodie', $depta], ['Vasseur', 'Joséphine', $depta], ['Lemoine', 'Arthur', $deptb]] as $row) {
            $this->agents[$row[0]] = $this->generator->create_agent($campaign, ['lastname' => $row[0], 'firstname' => $row[1],
                'deptid' => $row[2]->id]);
        }
        $this->courses = $this->generator->create_source_def($campaign, ['sourcetype' => 'S1', 'title' => 'Cours',
            'deptid' => $depta->id]);
        $this->meetings = $this->generator->create_source_def($campaign, ['sourcetype' => 'S8', 'title' => 'Réunions',
            'depositorid' => $this->other->id]);
        $this->campaign = $this->generator->transition($campaign, campaign_manager::STATE_COLLECTE);
    }

    /**
     * Une ligne de cours S1.
     *
     * @param string $agent Enseignant.
     * @param string $title Intitulé.
     * @param string $date Date.
     * @return array
     */
    private function course(string $agent, string $title, string $date = '12/11/2025'): array {
        return ['agent' => $agent, 'title' => $title, 'date' => $date, 'hours' => '2', 'hourtype' => 'Magistral'];
    }

    /**
     * Lignes d'un lot, par intitulé : agent attribué et réattribution.
     *
     * @param int $batchid Lot.
     * @return array Intitulé => liste de [agentid, reassignid, cointervention].
     */
    private function lines(int $batchid): array {
        global $DB;

        $result = [];
        foreach ($DB->get_records('ose_source_line', ['batchid' => $batchid], 'id') as $line) {
            $title = json_decode($line->data, true)['title'];
            $result[$title][] = [(int) $line->agentid, $line->reassignid ? 1 : 0, (int) $line->cointervention];
        }
        return $result;
    }

    /**
     * Une ligne mal attribuée passe à la bonne personne ; la décision survit à un nouveau dépôt
     * identique et à un lot accepté ; son annulation rend la ligne à la source.
     */
    public function test_reassign_survives_redeposit_and_undo(): void {
        global $DB;

        $hebrard = (int) $this->agents['Hébrard']->id;
        $vasseur = (int) $this->agents['Vasseur']->id;
        $rows = [$this->course('Hébrard Élodie', 'Épidémiologie'), $this->course('Hébrard Élodie', 'Biostatistique')];
        $batch = $this->generator->create_batch($this->courses, $rows, ['userid' => $this->head->id]);
        [, $found] = line_reassigner::search($this->context, $this->campaign, (int) get_admin()->id, ['q' => 'épidém']);
        $this->assertCount(1, $found);

        $this->setUser($this->head);
        $count = line_reassigner::reassign($this->context, $this->campaign, array_keys($found), $vasseur, false, 'Erreur de nom');
        $this->assertSame(1, $count);
        $this->assertSame([[$vasseur, 1, 0]], $this->lines((int) $batch->id)['Épidémiologie']);
        $this->assertSame([[$hebrard, 0, 0]], $this->lines((int) $batch->id)['Biostatistique']);
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'lines_reassigned']));

        // Le même fichier redéposé : la décision est réappliquée.
        $second = $this->generator->create_batch($this->courses, $rows, ['userid' => $this->head->id]);
        $this->assertSame([[$vasseur, 1, 0]], $this->lines((int) $second->id)['Épidémiologie']);

        // Lot accepté : il le reste après annulation, et la ligne revient à la source.
        $this->setAdminUser();
        batch_manager::accept((int) $second->id);
        $this->setUser($this->head);
        $reassign = $DB->get_record('ose_line_reassign', ['sourcedefid' => $this->courses->id], '*', MUST_EXIST);
        line_reassigner::undo($this->context, $this->campaign, (int) $reassign->id);
        $this->assertSame([[$hebrard, 0, 0]], $this->lines((int) $second->id)['Épidémiologie']);
        $this->assertSame(batch_manager::STATE_ACCEPTED, $DB->get_field('ose_source_batch', 'state', ['id' => $second->id]));
    }

    /**
     * Co-intervention : la ligne reste à la personne d'origine et s'ajoute à l'autre. Une ligne
     * dont le nom n'est pas reconnu peut être attribuée.
     */
    public function test_keepboth_and_unmatched(): void {
        global $DB;

        $hebrard = (int) $this->agents['Hébrard']->id;
        $vasseur = (int) $this->agents['Vasseur']->id;
        $batch = $this->generator->create_batch($this->courses, [$this->course('Hébrard Élodie', 'TP commun'),
            $this->course('Inconnu Total', 'Séminaire')], ['userid' => $this->head->id]);
        [$total, $found] = line_reassigner::search($this->context, $this->campaign, (int) get_admin()->id, ['agentid' => -1]);
        $this->assertSame(1, $total);
        line_reassigner::reassign($this->context, $this->campaign, array_keys($found), $vasseur, false, 'Nom mal écrit');
        [, $found] = line_reassigner::search($this->context, $this->campaign, (int) get_admin()->id, ['q' => 'TP commun']);
        line_reassigner::reassign($this->context, $this->campaign, array_keys($found), $vasseur, true, 'Cours à deux');

        $lines = $this->lines((int) $batch->id);
        $this->assertSame([[$vasseur, 1, 0]], $lines['Séminaire']);
        $this->assertSame([[$hebrard, 0, 1], [$vasseur, 1, 1]], $lines['TP commun']);
        $report = json_decode($DB->get_field('ose_source_batch', 'report', ['id' => $batch->id]), true);
        $this->assertSame(0, $report[analyser::STATUS_UNMATCHED]);
    }

    /**
     * Chacun ne cherche que dans ce qu'il lit ailleurs : le responsable dans ses sources et les
     * lignes de son département, l'autre déposant dans sa source. Un identifiant ajouté à la
     * main hors de ce périmètre est ignoré.
     */
    public function test_scope(): void {
        global $DB;

        $lemoine = (int) $this->agents['Lemoine']->id;
        $courses = $this->generator->create_batch(
            $this->courses,
            [$this->course('Lemoine Arthur', 'Anatomie')],
            ['userid' => $this->head->id]
        );
        $this->generator->create_batch($this->meetings, [['meeting' => 'Conseil', 'date' => '10/02/2026', 'duration' => '2',
            'present' => 'Lemoine Arthur, Hébrard Élodie']], ['userid' => $this->other->id]);

        [$total] = line_reassigner::search($this->context, $this->campaign, (int) $this->head->id, []);
        // La ligne de cours (sa source) et la ligne de réunion d'Élodie Hébrard (son département).
        $this->assertSame(2, $total);
        [$total, $found] = line_reassigner::search($this->context, $this->campaign, (int) $this->other->id, []);
        $this->assertSame(2, $total);
        $this->assertTrue(line_reassigner::can_use($this->context, $this->campaign, (int) $this->other->id));

        $this->setUser($this->other);
        $courselineid = (int) $DB->get_field('ose_source_line', 'id', ['batchid' => $courses->id]);
        $count = line_reassigner::reassign(
            $this->context,
            $this->campaign,
            [$courselineid],
            (int) $this->agents['Vasseur']->id,
            false,
            'Hors de mon périmètre'
        );
        $this->assertSame(0, $count);
        $this->assertSame([[$lemoine, 0, 0]], $this->lines((int) $courses->id)['Anatomie']);

        // Campagne fermée à la collecte : plus de réattribution pour les déposants.
        $campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_CONTROLE);
        $this->assertFalse(line_reassigner::can_use($this->context, $campaign, (int) $this->head->id));
        $this->assertTrue(line_reassigner::can_use($this->context, $campaign, (int) get_admin()->id));
    }

    /**
     * Grille : elle reprend le dépôt en vigueur, une page renvoyée remplace ses lignes, les
     * lignes vides et supprimées sont écartées, les numéros suivent l'ordre de la grille ; la
     * vérification à blanc signale les cellules fautives et les noms inconnus.
     */
    public function test_grid_merge_and_check(): void {
        global $DB;

        $type = source_type::create('S1', config_manager::content($this->campaign->id), (int) $this->campaign->id);
        $rows = [];
        foreach (['A', 'B', 'C', 'D'] as $index => $title) {
            $rows[] = ['line' => $index + 2, 'sheet' => '', 'data' => $this->course('Hébrard Élodie', $title)];
        }
        // La page montre les lignes 2 et 3 (B, C) et deux lignes vides ; B est supprimée, C corrigée, une ligne ajoutée.
        $cells = [];
        foreach (array_keys($type->fields()) as $field) {
            $cells[$field] = [1 => $rows[1]['data'][$field] ?? '', 2 => $rows[2]['data'][$field] ?? '', 3 => '', 4 => ''];
        }
        $cells['hours'][2] = 'deux';
        foreach ($this->course('Inconnu Total', 'E', '3 février') as $field => $value) {
            $cells[$field][3] = $value;
        }
        $posted = grid::posted($type, $cells, [1 => '1'], [], 1, 4);
        $this->assertCount(2, $posted);
        $merged = grid::merge($rows, 1, 2, $posted);
        $this->assertSame(['A', 'C', 'E', 'D'], array_map(static function (array $row): string {
            return $row['data']['title'];
        }, $merged));
        $this->assertSame([1, 2, 3, 4], array_column($merged, 'line'));

        $messages = grid::check($this->campaign, $type, $merged);
        $this->assertSame([2, 3], array_keys($messages));
        $this->assertStringContainsString('deux', implode(' ', $messages[2]));
        $text = implode(' ', $messages[3]);
        $this->assertStringContainsString('3 février', $text);
        $this->assertStringContainsString(get_string('sourceunmatched', 'mod_ose'), $text);

        // Aucun nom n'est inscrit dans la file des noms à rapprocher par une vérification à blanc.
        $this->assertSame(0, $DB->count_records('ose_unmatched', ['campaignid' => $this->campaign->id]));
        $this->assertGreaterThanOrEqual(grid::STEP, grid::perpage($type));
    }

    /**
     * Le résumé d'une ligne nomme ses champs, dans l'ordre des colonnes, dates au format JJ/MM/AAAA.
     */
    public function test_describe(): void {
        $type = source_type::create('S1', config_manager::content($this->campaign->id), (int) $this->campaign->id);
        $text = $type->describe(['hours' => '2', 'title' => 'Anatomie', 'date' => '2025-11-12', 'agent' => 'X'], ['agent']);
        $this->assertSame(get_string('sourcefield:title', 'mod_ose') . ' : Anatomie · '
            . get_string('sourcefield:date', 'mod_ose') . ' : 12/11/2025 · '
            . get_string('sourcefield:hours', 'mod_ose') . ' : 2', $text);
    }
}
