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
use mod_ose\local\config\config_manager;
use mod_ose\local\output\individual;
use mod_ose\local\prefill\settings;
use mod_ose\local\record\record_manager;

/**
 * Tests du dossier permanent : formations et expertises déclarées hors campagne, par l'agent ou
 * la direction, conservées d'une année sur l'autre et tracées.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\record\record_manager
 * @covers    \mod_ose\local\output\individual
 */
final class record_test extends \advanced_testcase {
    /** @var \stdClass Activité. */
    private $ose;

    /** @var \stdClass Campagne 2025-2026, validée. */
    private $first;

    /** @var \stdClass Campagne 2026-2027. */
    private $second;

    /** @var \stdClass[] Agents : [campagne][nom]. */
    private $agents = [];

    /** @var \stdClass[] Comptes, par nom. */
    private $users = [];

    /** @var settings Paramétrage de la seconde campagne. */
    private $settings;

    /**
     * Deux campagnes de la même activité ; Lenoir figure dans les deux, Huet dans la seconde.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        global $CFG, $DB;

        $course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $preset = config_manager::import_json(file_get_contents($CFG->dirroot . '/mod/ose/db/presets/2025-2026.json'));
        foreach (['Lenoir', 'Huet'] as $lastname) {
            $this->users[$lastname] = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => $lastname,
                'firstname' => 'Prénom']);
        }
        $this->first = $generator->create_campaign($this->ose);
        $generator->create_config($this->first, $preset);
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->first->id]);
        $this->agents['first']['Lenoir'] = $generator->create_agent($this->first, ['lastname' => 'Lenoir',
            'firstname' => 'Prénom', 'hrid' => 'M1', 'userid' => $this->users['Lenoir']->id]);
        $this->second = $generator->create_campaign($this->ose, ['previousid' => $this->first->id]);
        $generator->create_config($this->second, $preset);
        foreach (['Lenoir' => 'M1', 'Huet' => 'M2'] as $lastname => $hrid) {
            $this->agents['second'][$lastname] = $generator->create_agent($this->second, ['lastname' => $lastname,
                'firstname' => 'Prénom', 'hrid' => $hrid, 'userid' => $this->users[$lastname]->id]);
        }
        $this->settings = new settings((int) $this->second->id);
        record_manager::reset_cache();
    }

    /**
     * Enregistre une entrée après contrôle.
     *
     * @param \stdClass $agent Agent.
     * @param string $rubric Rubrique.
     * @param array $values Valeurs.
     * @param int $start Début.
     * @param int $end Fin.
     * @param bool $direction Direction.
     * @param \stdClass|null $record Entrée modifiée.
     * @return \stdClass
     */
    private function save(
        \stdClass $agent,
        string $rubric,
        array $values,
        int $start = 0,
        int $end = 0,
        bool $direction = false,
        ?\stdClass $record = null
    ): \stdClass {
        [$data, $start, $end, $errors] = record_manager::check($this->settings, $rubric, $values, $start, $end);
        $this->assertSame([], $errors);
        $userid = $direction ? (int) get_admin()->id : (int) $agent->userid;
        return record_manager::save($this->second, $agent, $rubric, $data, $start, $end, $userid, $direction, $record);
    }

    /**
     * Les rubriques du dossier, et le contrôle d'une entrée.
     */
    public function test_rubrics_and_check(): void {
        $this->assertSame(['formations', 'expertises'], record_manager::rubrics($this->settings));
        $this->assertTrue(record_manager::is_permanent($this->settings, 'expertises'));
        $this->assertFalse(record_manager::is_permanent($this->settings, 'enseignement'));
        $this->assertSame('date', record_manager::date_field($this->settings, 'formations'));
        $this->assertSame('', record_manager::date_field($this->settings, 'expertises'));

        // Formation : la date de la rubrique fait la période, au format enregistré.
        [$data, $start, $end, $errors] = record_manager::check(
            $this->settings,
            'formations',
            ['formation' => 'Sécurité', 'date' => '15/11/2025', 'heures' => '3,5'],
            0,
            0
        );
        $this->assertSame([], $errors);
        $this->assertSame('2025-11-15', $data['date']);
        $this->assertSame('3.5', $data['heures']);
        $this->assertSame(make_timestamp(2025, 11, 15), $start);
        $this->assertSame($start, $end);

        // Erreurs : date absente, nombre illisible, valeur hors liste, période à l'envers, rubrique hors dossier.
        [, , , $errors] = record_manager::check($this->settings, 'formations', ['formation' => 'X', 'heures' => 'trois',
            'realisee' => 'Peut-être'], 0, 0);
        $expected = ['heures' => 'error:linenumber', 'realisee' => 'error:recordlist', 'date' => 'error:recorddate'];
        $this->assertSame($expected, $errors);
        [, , , $errors] = record_manager::check(
            $this->settings,
            'expertises',
            ['organisme' => 'Anses'],
            make_timestamp(2026, 5, 1),
            make_timestamp(2026, 1, 1)
        );
        $this->assertSame(['_period' => 'error:recordperiod'], $errors);
        [, , , $errors] = record_manager::check($this->settings, 'expertises', [], make_timestamp(2026, 5, 1), 0);
        $this->assertSame(['_line' => 'error:recordempty'], $errors);
        [, , , $errors] = record_manager::check($this->settings, 'enseignement', ['heures' => '2'], 1, 0);
        $this->assertSame(['_line' => 'error:recordrubric'], $errors);
    }

    /**
     * Une expertise en cours et une formation suivie l'an passé : gardées d'une année sur l'autre.
     */
    public function test_kept_from_year_to_year(): void {
        $old = $this->agents['first']['Lenoir'];
        $new = $this->agents['second']['Lenoir'];
        $mandatory = $this->settings->mandatory_trainings();
        $this->assertNotEmpty($mandatory);
        $realised = $this->settings->text('realise_defaut');

        // Déclarées l'an passé, depuis la fiche de la première campagne.
        $expertise = $this->save($old, 'expertises', ['organisme' => 'Anses', 'heures' => '20'], make_timestamp(2025, 10, 1));
        $this->save($old, 'formations', ['formation' => $mandatory[0], 'date' => '2025-11-15', 'realisee' => $realised]);

        // L'expertise en cours vaut aussi cette année, sans ressaisie ; la formation reste sur son année.
        $this->assertSame(
            [['organisme' => 'Anses', 'heures' => '20', 'commentaire' => '']],
            individual::declared($new, 'expertises')
        );
        $this->assertSame([], individual::declared($new, 'formations'));
        $this->assertCount(1, individual::declared($old, 'formations'));
        // Mais la formation obligatoire suivie l'an passé compte encore.
        $this->assertTrue(individual::mandatory($new, $this->settings)[$mandatory[0]]);

        // Le préchargement des tableaux de bord lit la même chose.
        $agents = [];
        foreach ($this->agents['second'] as $agent) {
            $agents[$agent->id] = $agent;
        }
        individual::preload($this->second, $agents, $this->settings);
        $this->assertCount(1, individual::declared($new, 'expertises'));
        $this->assertSame([], individual::declared($this->agents['second']['Huet'], 'expertises'));
        $this->assertTrue(individual::mandatory($new, $this->settings)[$mandatory[0]]);
        individual::release();

        // L'expertise prend fin avant la seconde campagne : elle n'y figure plus, l'historique garde tout.
        $this->save(
            $new,
            'expertises',
            ['organisme' => 'Anses', 'heures' => '20'],
            make_timestamp(2025, 10, 1),
            make_timestamp(2026, 6, 30),
            false,
            $expertise
        );
        $this->assertSame([], individual::declared($new, 'expertises'));
        $this->assertCount(1, individual::declared($old, 'expertises'));
        $history = array_values(record_manager::history([$expertise->id]));
        $this->assertSame(['update', 'add'], array_column($history, 'action'));
        $this->assertSame(0, json_decode($history[0]->olddata, true)['enddate']);
        $this->assertSame(make_timestamp(2026, 6, 30), json_decode($history[0]->newdata, true)['enddate']);
    }

    /**
     * Ce que saisit la direction, l'agent le lit sans le modifier ; rien n'est effacé.
     */
    public function test_direction_entries_and_trace(): void {
        global $DB;

        $huet = $this->agents['second']['Huet'];
        $byboard = $this->save($huet, 'expertises', ['organisme' => 'HAS'], make_timestamp(2026, 9, 1), 0, true);
        $this->assertSame(record_manager::ORIGIN_DIRECTION, $byboard->origin);
        $this->assertFalse(record_manager::can_edit($byboard, false));
        $this->assertTrue(record_manager::can_edit($byboard, true));
        try {
            record_manager::delete($this->second, $byboard, (int) $huet->userid, false);
            $this->fail('L\'agent ne supprime pas une entrée de la direction.');
        } catch (\moodle_exception $error) {
            $this->assertSame('error:recordlocked', $error->errorcode);
        }

        // L'agent supprime la sienne : elle reste, supprimée, avec sa trace et le journal.
        $own = $this->save($huet, 'expertises', ['organisme' => 'EFSA'], make_timestamp(2026, 9, 1));
        record_manager::delete($this->second, $own, (int) $huet->userid, false);
        $this->assertSame(record_manager::STATE_DELETED, $DB->get_field('ose_record', 'state', ['id' => $own->id]));
        $this->assertArrayNotHasKey($own->id, record_manager::for_person((int) $this->ose->id, $huet));
        $this->assertArrayHasKey($own->id, record_manager::for_person((int) $this->ose->id, $huet, true));
        $this->assertCount(1, individual::declared($huet, 'expertises'));
        $this->assertSame(['delete', 'add'], array_column(array_values(record_manager::history([$own->id])), 'action'));
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'record_delete', 'objectid' => $own->id,
            'userid' => $huet->userid]));

        // La direction la rétablit.
        record_manager::restore($this->second, $DB->get_record('ose_record', ['id' => $own->id]), (int) get_admin()->id);
        $this->assertCount(2, individual::declared($huet, 'expertises'));
    }

    /**
     * Une fois validée par la direction, l'entrée de l'agent n'est plus modifiable que par elle.
     */
    public function test_validation_locks_entry(): void {
        global $DB;

        $huet = $this->agents['second']['Huet'];
        $admin = (int) get_admin()->id;
        $values = ['organisme' => 'Anses', 'heures' => '10'];
        $entry = $this->save($huet, 'expertises', $values, make_timestamp(2026, 9, 1));
        $this->assertTrue(record_manager::is_pending($entry));
        $this->assertTrue(record_manager::can_edit($entry, false));

        // En attente : l'agent la modifie encore.
        $values['heures'] = '12';
        $shown = (int) $entry->timemodified;
        $entry = $this->save($huet, 'expertises', $values, make_timestamp(2026, 9, 1), 0, false, $entry);

        // Deux onglets : l'envoi parti d'une version déjà remplacée est refusé (audit T2).
        $DB->set_field('ose_record', 'timemodified', $shown + 1, ['id' => $entry->id]);
        [$data, $start, $end] = record_manager::check(
            $this->settings,
            'expertises',
            ['heures' => '15'] + $values,
            make_timestamp(2026, 9, 1),
            0
        );
        try {
            record_manager::save(
                $this->second,
                $huet,
                'expertises',
                $data,
                $start,
                $end,
                (int) $huet->userid,
                false,
                $entry,
                $shown
            );
            $this->fail('Une version périmée ne recouvre pas l\'entrée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:recordstale', $e->errorcode);
        }
        $entry = $DB->get_record('ose_record', ['id' => $entry->id]);
        $this->assertStringContainsString('"12"', $entry->data);

        // La direction valide : l'agent ne peut plus ni la modifier ni la supprimer.
        record_manager::validate($this->second, $entry, $admin);
        $entry = $DB->get_record('ose_record', ['id' => $entry->id]);
        $this->assertFalse(record_manager::is_pending($entry));
        $this->assertSame($admin, (int) $entry->validatedby);
        $this->assertFalse(record_manager::can_edit($entry, false));
        foreach (['update', 'delete'] as $gesture) {
            try {
                if ($gesture === 'update') {
                    $values['heures'] = '99';
                    $this->save($huet, 'expertises', $values, make_timestamp(2026, 9, 1), 0, false, $entry);
                } else {
                    record_manager::delete($this->second, $entry, (int) $huet->userid, false);
                }
                $this->fail('L\'agent ne touche plus une entrée validée (' . $gesture . ').');
            } catch (\moodle_exception $error) {
                $this->assertSame('error:recordlocked', $error->errorcode);
            }
        }
        $this->assertSame('12', json_decode($DB->get_field('ose_record', 'data', ['id' => $entry->id]), true)['heures']);
        // Une validation déjà faite ne se refait pas.
        try {
            record_manager::validate($this->second, $entry, $admin);
            $this->fail('Une entrée validée ne se valide pas deux fois.');
        } catch (\moodle_exception $error) {
            $this->assertSame('error:recordlocked', $error->errorcode);
        }

        // La direction, seule, la met à jour ; elle reste validée et l'historique garde chaque geste.
        $values['heures'] = '15';
        $entry = $this->save($huet, 'expertises', $values, make_timestamp(2026, 9, 1), 0, true, $entry);
        $this->assertFalse(record_manager::can_edit($entry, false));
        $history = array_values(record_manager::history([$entry->id]));
        $this->assertSame(['update', 'validate', 'update', 'add'], array_column($history, 'action'));
        $this->assertSame(0, json_decode($history[1]->olddata, true)['validated']);
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'record_validate', 'objectid' => $entry->id]));

        // Une entrée en attente, modifiée par la direction, est validée par ce geste.
        $other = $this->save($huet, 'expertises', ['organisme' => 'EFSA'], make_timestamp(2026, 9, 1));
        $changed = ['organisme' => 'EFSA', 'heures' => '3'];
        $other = $this->save($huet, 'expertises', $changed, make_timestamp(2026, 9, 1), 0, true, $other);
        $this->assertFalse(record_manager::is_pending($other));
        $this->assertFalse(record_manager::can_edit($other, false));

        // Tout valider d'un coup : seules les entrées en attente de la personne.
        $this->save($huet, 'expertises', ['organisme' => 'OMS'], make_timestamp(2026, 9, 1));
        $training = ['formation' => 'Pédagogie', 'date' => '2026-10-15', 'realisee' => $this->settings->text('realise_defaut')];
        $this->save($huet, 'formations', $training);
        $lenoir = $this->save($this->agents['second']['Lenoir'], 'expertises', ['organisme' => 'OIE'], make_timestamp(2026, 9, 1));
        $this->assertSame(2, record_manager::validate_all($this->second, $huet, $admin));
        $this->assertSame(0, record_manager::validate_all($this->second, $huet, $admin));
        $this->assertTrue(record_manager::is_pending($DB->get_record('ose_record', ['id' => $lenoir->id])));
    }

    /**
     * Qui ouvre quel dossier.
     */
    public function test_access(): void {
        $context = \context_module::instance($this->ose->cmid);
        $lenoir = $this->users['Lenoir'];
        $this->setUser($lenoir);
        $access = record_manager::access($context, $this->second, 0, (int) $lenoir->id);
        $this->assertSame((int) $this->agents['second']['Lenoir']->id, (int) $access->agent->id);
        $this->assertTrue($access->own);
        $this->assertFalse($access->direction);
        // Sa fiche de l'an passé désigne la même personne.
        $access = record_manager::access($context, $this->second, (int) $this->agents['first']['Lenoir']->id, (int) $lenoir->id);
        $this->assertTrue($access->own);
        try {
            record_manager::access($context, $this->second, (int) $this->agents['second']['Huet']->id, (int) $lenoir->id);
            $this->fail('Un agent n\'ouvre pas le dossier d\'un autre.');
        } catch (\required_capability_exception $error) {
            $this->assertSame('nopermissions', $error->errorcode);
        }
        $this->setAdminUser();
        $access = record_manager::access($context, $this->second, 0, (int) get_admin()->id);
        $this->assertNull($access->agent);
        $this->assertTrue($access->direction);
    }

    /**
     * Reprise de l'existant : les lignes d'une campagne versées au dossier, une seule fois, sans
     * doublon dans les sorties.
     */
    public function test_import_campaign(): void {
        global $DB;

        $old = $this->agents['first']['Lenoir'];
        $now = time();
        foreach (
            [['expertises', ['organisme' => 'Anses', 'heures' => '20', 'commentaire' => '']],
                ['formations', ['formation' => 'Gestes de premiers secours', 'date' => '2026-03-02', 'heures' => '7',
                    'realisee' => '', 'commentaire' => '']],
                ['enseignement', ['cursus' => 'A1', 'heures' => '2']]] as $i => [$rubric, $data]
        ) {
            $DB->insert_record('ose_line', (object) ['campaignid' => $this->first->id, 'agentid' => $old->id, 'rubric' => $rubric,
                'ref' => 'L' . $i, 'origin' => 'agent', 'data' => json_encode($data), 'origdata' => json_encode($data),
                'timecreated' => $now, 'timemodified' => $now]);
        }
        $this->assertSame(2, record_manager::import_campaign($this->first, $this->second, (int) get_admin()->id));
        $this->assertSame(0, record_manager::import_campaign($this->first, $this->second, (int) get_admin()->id));
        $records = array_values(record_manager::for_person((int) $this->ose->id, $old));
        $this->assertCount(2, $records);
        $byrubric = array_column($records, null, 'rubric');
        $this->assertSame(record_manager::ORIGIN_DIRECTION, $byrubric['expertises']->origin);
        // Sans champ date, l'expertise prend la période de la campagne ; la formation, sa date.
        $this->assertSame((int) $this->first->startdate, (int) $byrubric['expertises']->startdate);
        $this->assertSame((int) $this->first->enddate, (int) $byrubric['expertises']->enddate);
        $this->assertSame(make_timestamp(2026, 3, 2), (int) $byrubric['formations']->startdate);
        // La campagne lue compte chaque ligne une fois ; la suivante ne reprend pas l'expertise terminée.
        $this->assertCount(1, individual::declared($old, 'expertises'));
        $this->assertCount(1, individual::declared($old, 'formations'));
        $this->assertSame([], individual::declared($this->agents['second']['Lenoir'], 'expertises'));
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'record_imported', 'objectid' => $this->first->id]));
    }

    /**
     * Sans la variable dans le paramétrage, formations et expertises ; « aucune » : pas de dossier permanent.
     */
    public function test_rubrics_setting(): void {
        $content = $this->settings->content;
        $content['variables'] = array_values(array_filter($content['variables'], static function (array $item): bool {
            return $item['id'] !== 'rubriques_permanentes';
        }));
        $this->assertSame(['formations', 'expertises'], record_manager::rubrics(new settings((int) $this->second->id, $content)));
        $content['variables'][] = ['id' => 'rubriques_permanentes', 'label' => '', 'value' => 'aucune', 'unit' => '',
            'description' => ''];
        $this->assertSame([], record_manager::rubrics(new settings((int) $this->second->id, $content)));
    }
}
