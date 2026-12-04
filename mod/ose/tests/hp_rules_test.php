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
use mod_ose\local\connector\hp_classifier;
use mod_ose\local\connector\hp_controls;
use mod_ose\local\connector\hp_rules;
use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;

/**
 * Moteur de règles de classement des séances, gestion des règles, simulation, import du fichier
 * d'extraction et contrôles livrés au gestionnaire.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\connector\hp_classifier
 * @covers    \mod_ose\local\connector\hp_rules
 * @covers    \mod_ose\local\connector\hp_controls
 * @covers    \mod_ose\local\source\c1
 */
final class hp_rules_test extends \advanced_testcase {
    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /**
     * Une campagne en collecte, paramétrée, avec le jeu de règles livré.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($this->ose, ['state' => campaign_manager::STATE_COLLECTE]);
        // Le jeu livré classe en types réels : le paramétrage de test les déclare décomptés.
        $config = $this->generator->config_fixture('config_sources');
        foreach ($config['lists'] as &$list) {
            if ($list['id'] === hp_rules::COUNTED_LIST) {
                $list['values'] = ['CM', 'TD', 'TP', 'TC'];
            }
        }
        foreach ($config['variables'] as &$variable) {
            if ($variable['id'] === hp_controls::SUMMER_TYPE) {
                $variable['value'] = 'TC';
            }
        }
        $this->generator->create_config($this->campaign, $config);
        hp_rules::load_preset($this->campaign, '2025-2026');
    }

    /**
     * Séances de la fixture.
     *
     * @return array
     */
    private function fixture(): array {
        global $CFG;

        return json_decode(file_get_contents($CFG->dirroot . '/mod/ose/tests/fixtures/hp_sessions.json'), true)['sessions'];
    }

    /**
     * Le jeu de règles 2025-2026 sur quarante séances couvrant chaque règle : résultat attendu ligne à ligne.
     */
    public function test_delivered_rules_on_forty_sessions(): void {
        $sessions = $this->fixture();
        $this->assertCount(40, $sessions);
        $classifier = hp_rules::classifier((int) $this->campaign->id);
        $classifier->prepare(array_column($sessions, 'public'));
        $used = [];
        foreach ($sessions as $session) {
            $result = $classifier->classify($session);
            $label = $session['id'] . ' ' . $session['subject'] . ' / ' . $session['memo'] . ' / ' . $session['public'];
            foreach ($session['expected'] as $field => $expected) {
                $this->assertSame($expected, $result[$field], $label . ' : ' . $field);
            }
            $this->assertSame('', $result['excluded'], $label);
            $used += array_flip($result['rules']);
        }
        // Chaque règle active du jeu a classé au moins une séance.
        foreach (hp_rules::get_all((int) $this->campaign->id) as $rule) {
            $this->assertSame((bool) $rule->enabled, isset($used[$rule->id]), $rule->name);
        }
    }

    /**
     * Ordre, effets cumulés, règle « sinon », règle désactivée, exclusion.
     */
    public function test_engine(): void {
        $rule = static function (int $id, string $effect, string $value, string $pattern, string $fields = 'subject'): \stdClass {
            return (object) ['id' => $id, 'effect' => $effect, 'value' => $value, 'pattern' => $pattern, 'fields' => $fields,
                'altvalue' => '', 'scopetypes' => '', 'scopecursus' => '', 'enabled' => 1];
        };
        $rules = [
            $rule(1, hp_classifier::EFFECT_TYPE, 'Premier', 'alpha'),
            $rule(2, hp_classifier::EFFECT_TYPE, 'Second', 'alpha|beta'),
            $rule(3, hp_classifier::EFFECT_CONTEXT, 'Externe', 'dehors', 'memo,room'),
            $rule(4, hp_classifier::EFFECT_EXCLUDE, 'Payant', 'payant', 'memo'),
            $rule(5, hp_classifier::EFFECT_SIGNAL, 'A', 'alpha'),
            $rule(6, hp_classifier::EFFECT_SIGNAL, 'B', 'ALPHA'),
            $rule(7, hp_classifier::EFFECT_CURSUS, 'Défaut', ''),
        ];
        $classifier = new hp_classifier($rules, ['premier']);

        $result = $classifier->classify(['subject' => 'Alpha', 'memo' => '', 'public' => '', 'room' => 'Dehors']);
        $this->assertSame('Premier', $result['hourtype']);
        $this->assertSame('Externe', $result['context']);
        $this->assertSame('A, B', $result['signal']);
        $this->assertSame('Défaut', $result['cursus']);
        $this->assertTrue($result['counted']);
        $this->assertSame([1, 3, 5, 6, 7], $result['rules']);

        // La seconde règle ne décide que si la première n'a pas reconnu la séance.
        $result = $classifier->classify(['subject' => 'Bêta beta', 'memo' => 'payant', 'public' => '', 'room' => '']);
        $this->assertSame('Second', $result['hourtype']);
        $this->assertSame('Payant', $result['excluded']);
        $this->assertFalse($result['counted']);

        // Une règle désactivée ne joue plus.
        $rules[0]->enabled = 0;
        $result = (new hp_classifier($rules, ['premier']))->classify(['subject' => 'alpha']);
        $this->assertSame('Second', $result['hourtype']);
        $this->assertFalse($result['counted']);

        // Sans liste des types décomptés, toute séance classée et non exclue est décomptée.
        $this->assertTrue((new hp_classifier($rules))->classify(['subject' => 'alpha'])['counted']);
        $this->assertFalse((new hp_classifier($rules))->classify(['subject' => 'gamma'])['counted']);

        $this->assertTrue(hp_classifier::valid_pattern('a|b~c'));
        $this->assertFalse(hp_classifier::valid_pattern('(a'));
    }

    /**
     * Enregistrement, contrôles, ordre, activation, suppression, export et reprise.
     */
    public function test_rule_management(): void {
        $campaignid = (int) $this->campaign->id;
        $count = count(hp_rules::get_all($campaignid));

        $this->assertArrayHasKey('pattern', hp_rules::validate(['name' => 'X', 'effect' => 'type', 'value' => 'V',
            'pattern' => '(', 'fields' => 'memo']));
        $this->assertArrayHasKey('fields', hp_rules::validate(['name' => 'X', 'effect' => 'type', 'value' => 'V',
            'pattern' => 'a']));
        $this->assertArrayHasKey('altvalue', hp_rules::validate(['name' => 'X', 'effect' => 'promotion', 'value' => 'V']));
        $this->assertSame([], hp_rules::validate(['name' => 'X', 'effect' => 'cursus', 'value' => 'V']));
        try {
            hp_rules::save($this->campaign, ['name' => '', 'effect' => 'type', 'value' => 'V']);
            $this->fail('Une règle sans nom est refusée.');
        } catch (\moodle_exception $error) {
            $this->assertSame('error:hpruleinvalid', $error->errorcode);
        }

        // Le formulaire envoie les champs cochés ; une règle nouvelle prend la dernière place.
        $rule = hp_rules::save($this->campaign, ['name' => 'Essai', 'effect' => 'type', 'value' => 'Essai',
            'pattern' => 'essai', 'fields' => ['subject' => 1, 'memo' => 0, 'room' => 1], 'enabled' => 1]);
        $this->assertSame('subject,room', $rule->fields);
        $ids = array_keys(hp_rules::get_all($campaignid));
        $this->assertCount($count + 1, $ids);
        $this->assertSame((int) $rule->id, (int) end($ids));

        hp_rules::move($this->campaign, (int) $rule->id, -1);
        $ids = array_keys(hp_rules::get_all($campaignid));
        $this->assertSame((int) $rule->id, (int) $ids[$count - 1]);
        // Au bout de la liste, une règle ne bouge plus.
        hp_rules::move($this->campaign, (int) $ids[0], -1);
        $this->assertSame($ids, array_keys(hp_rules::get_all($campaignid)));

        hp_rules::set_enabled($this->campaign, (int) $rule->id, false);
        $this->assertSame('0', (string) hp_rules::get_all($campaignid)[$rule->id]->enabled);
        hp_rules::save($this->campaign, ['id' => $rule->id, 'name' => 'Essai bis', 'effect' => 'type', 'value' => 'Essai',
            'pattern' => 'essai', 'fields' => 'memo', 'enabled' => 1]);
        $this->assertSame('Essai bis', hp_rules::get_all($campaignid)[$rule->id]->name);

        // L'export relu redonne les mêmes règles, dans le même ordre.
        $export = hp_rules::export_json($campaignid);
        hp_rules::delete($this->campaign, (int) $rule->id);
        $this->assertCount($count, hp_rules::get_all($campaignid));
        $this->assertSame($count + 1, hp_rules::import_json($this->campaign, $export));
        $this->assertSame($export, hp_rules::export_json($campaignid));
        try {
            hp_rules::import_json($this->campaign, '{"rules": [{"name": "X", "effect": "type", "value": "V", "pattern": "("}]}');
            $this->fail('Un fichier dont une règle est fautive est refusé en entier.');
        } catch (\moodle_exception $error) {
            $this->assertCount($count + 1, hp_rules::get_all($campaignid));
        }

        // La campagne suivante reprend les règles ; une campagne clôturée ne se modifie plus.
        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_VALIDEE);
        $next = $this->generator->create_campaign($this->ose, ['previousid' => $this->campaign->id], ['hprules']);
        $this->assertSame($export, hp_rules::export_json((int) $next->id));
        $closed = $this->generator->transition($this->campaign, campaign_manager::STATE_CLOTUREE);
        $this->expectException(\moodle_exception::class);
        hp_rules::set_enabled($closed, (int) array_key_first(hp_rules::get_all($campaignid)), false);
    }

    /**
     * Lignes d'une extraction : agents, séances simples, périodes, lignes non retenues.
     *
     * @return array
     */
    private function extraction(): array {
        return [
            ['hpduration' => '1h30', 'hpperiod' => '12 sept. 2025', 'slot' => 'vendredi 08h00', 'public' => 'A1',
                'subject' => 'Anatomie', 'teacher' => 'Hébrard Élodie', 'room' => 'Amphi 1', 'memo' => 'CM'],
            ['hpduration' => '2h', 'hpperiod' => '3 oct. au 17 oct. 2025', 'slot' => 'vendredi 10h00', 'public' => 'A1 Gr1',
                'subject' => 'Physiologie', 'teacher' => 'Hébrard Élodie, Vasseur Joséphine', 'room' => 'Salle 3', 'memo' => 'TD1'],
            ['hpduration' => '2h', 'hpperiod' => '10 oct. 2025', 'slot' => 'vendredi 10h00', 'public' => 'A1 Gr2',
                'subject' => 'Biochimie', 'teacher' => 'Hébrard Élodie', 'room' => 'Labo 1', 'memo' => 'TP'],
            ['hpduration' => '4h', 'hpperiod' => '15 juil. 2026', 'slot' => 'mercredi 09h00', 'public' => 'A4',
                'subject' => 'Consultation clinique', 'teacher' => 'Vasseur Joséphine', 'room' => 'Clinique', 'memo' => ''],
            ['hpduration' => '1h', 'hpperiod' => '20 juin 2026', 'slot' => 'samedi 09h00', 'public' => 'A6',
                'subject' => 'Soutenance de thèse', 'teacher' => 'Marchand Paul', 'room' => 'Salle 13', 'memo' => ''],
            ['hpduration' => '1h', 'hpperiod' => '21 nov. 2025', 'slot' => 'vendredi 14h00', 'public' => 'A2',
                'subject' => 'Zootechnie', 'teacher' => 'Inconnu Total', 'room' => 'Amphi 2', 'memo' => 'CM'],
            ['hpduration' => '1h', 'hpperiod' => 'semaine 40', 'slot' => 'lundi 08h00', 'subject' => 'Sans date',
                'teacher' => 'Hébrard Élodie'],
            ['hpduration' => '25h', 'hpperiod' => '12 sept. 2025', 'slot' => 'lundi 08h00', 'subject' => 'Trop long',
                'teacher' => 'Hébrard Élodie'],
            ['hpduration' => 'matin', 'hpperiod' => '12 sept. 2025', 'slot' => 'lundi 08h00', 'subject' => 'Sans durée',
                'teacher' => 'Hébrard Élodie'],
            ['hpduration' => '1h', 'hpperiod' => '12 sept. 2025', 'slot' => 'lundi', 'subject' => 'Sans heure',
                'teacher' => 'Hébrard Élodie'],
        ];
    }

    /**
     * Dépose l'extraction de test.
     *
     * @return \stdClass Le lot.
     */
    private function deposit(): \stdClass {
        $this->generator->create_agent($this->campaign, ['lastname' => 'Hébrard', 'firstname' => 'Élodie', 'status' => 'Premier']);
        $this->generator->create_agent($this->campaign, ['lastname' => 'Vasseur', 'firstname' => 'Joséphine',
            'status' => 'Premier']);
        $this->generator->create_agent($this->campaign, ['lastname' => 'Marchand', 'firstname' => 'Paul', 'status' => 'Second']);
        $sourcedef = $this->generator->create_source_def($this->campaign, ['sourcetype' => 'C1', 'title' => 'Emploi du temps']);
        return $this->generator->create_batch($sourcedef, $this->extraction(), ['filename' => 'extraction.xlsx']);
    }

    /**
     * Le fichier d'extraction : durées, périodes développées, lignes non retenues avec leur motif, classement.
     */
    public function test_extraction_file(): void {
        global $DB;

        $batch = $this->deposit();
        $this->assertSame(batch_manager::STATE_CHECKED, $batch->state);
        $lines = [];
        foreach ($DB->get_records('ose_source_line', ['batchid' => $batch->id], 'id ASC') as $line) {
            $line->data = json_decode($line->data, true);
            $lines[] = $line;
        }
        // Séance simple, 3 séances × 2 enseignants, quatre séances simples, quatre lignes non retenues.
        $this->assertCount(1 + 6 + 4 + 4, $lines);

        $this->assertSame('2025-09-12', $lines[0]->data['date']);
        $this->assertSame('1.5', $lines[0]->data['hours']);
        $this->assertSame('CM', $lines[0]->data['hourtype']);
        $this->assertSame('Veto', $lines[0]->data['cursus']);
        $this->assertSame('1', $lines[0]->data['counted']);
        $this->assertSame('0', $lines[0]->data['expanded']);
        $this->assertSame(analyser::STATUS_OK, $lines[0]->status);
        $this->assertNotEmpty($lines[0]->agentid);

        // La période donne une séance par semaine, pour chacun des deux enseignants.
        $expanded = array_slice($lines, 1, 6);
        $this->assertSame(['2025-10-03', '2025-10-03', '2025-10-10', '2025-10-10', '2025-10-17', '2025-10-17'], array_map(
            static function (\stdClass $line): string {
                return $line->data['date'];
            },
            $expanded
        ));
        foreach ($expanded as $line) {
            $this->assertSame('1', $line->data['expanded']);
            $this->assertSame('1', (string) $line->cointervention);
            $this->assertSame('TD', $line->data['hourtype']);
            $this->assertStringEndsWith('@' . $line->data['date'], $line->data['sessionid']);
        }
        $this->assertSame($expanded[0]->data['sessionid'], $expanded[1]->data['sessionid']);
        $this->assertNotSame($expanded[0]->data['sessionid'], $expanded[2]->data['sessionid']);

        // Une séance non classée n'est pas décomptée ; un nom inconnu attend son rapprochement.
        $this->assertSame('', $lines[9]->data['hourtype']);
        $this->assertSame('0', $lines[9]->data['counted']);
        $this->assertSame('P4', $lines[9]->data['signal']);
        $this->assertSame(analyser::STATUS_UNMATCHED, $lines[10]->status);

        $reasons = ['Date not extracted', 'Duration not usable', 'Duration not usable', 'Slot without a time'];
        foreach (array_slice($lines, 11) as $index => $line) {
            $this->assertSame(analyser::STATUS_ANOMALY, $line->status);
            $this->assertSame($reasons[$index], $line->messages);
            $this->assertSame('0', $line->data['retained']);
            $this->assertNull($line->agentid);
        }
    }

    /**
     * Les contrôles livrés au gestionnaire, et les deux listes de signalement.
     */
    public function test_controls(): void {
        $batch = $this->deposit();
        $controls = hp_controls::build($this->campaign, (int) $batch->id);
        $this->assertSame(hp_controls::CONTROLS, array_keys($controls));

        // Avant, après, par agent : une ligne de période pour chacun des deux enseignants.
        $this->assertCount(2, $controls['expanded']);
        $this->assertSame(['agent' => 'Hébrard Élodie', 'period' => '3 oct. au 17 oct. 2025', 'subject' => 'Physiologie',
            'duration' => '2h', 'sessions' => 3, 'hours' => 6.0], $controls['expanded'][0]);

        $this->assertSame(
            ['Date not extracted', 'Duration not usable', 'Duration not usable', 'Slot without a time'],
            array_column($controls['rejected'], 'reason')
        );
        $this->assertCount(3, $controls['multiple']);
        $this->assertSame('Hébrard Élodie, Vasseur Joséphine', $controls['multiple'][0]['teachers']);

        // Même agent, même jour, même créneau : la séance de la période et la séance simple du 10 octobre.
        $this->assertCount(1, $controls['overlaps']);
        $this->assertSame('Hébrard Élodie', $controls['overlaps'][0]['agent']);
        $this->assertSame('2025-10-10', $controls['overlaps'][0]['date']);
        $this->assertSame('Physiologie ; Biochimie', $controls['overlaps'][0]['subjects']);

        $this->assertSame([['name' => 'Inconnu Total', 'sessions' => 1]], $controls['unmatched']);

        // P3 et P4 : de simples listes, rien n'est modifié dans les lignes.
        $this->assertCount(1, $controls['summer']);
        $this->assertSame('2026-07-15', $controls['summer'][0]['date']);
        $this->assertSame('Vasseur Joséphine', $controls['summer'][0]['agent']);
        $this->assertCount(1, $controls['signalled']);
        $this->assertSame('Marchand Paul', $controls['signalled'][0]['agent']);
        $this->assertSame('P4', $controls['signalled'][0]['signal']);
    }

    /**
     * Compteurs par règle, simulation sans écriture, puis application au lot en attente de décision.
     */
    public function test_hits_simulation_and_reclassification(): void {
        global $DB;

        $batch = $this->deposit();
        $campaignid = (int) $this->campaign->id;
        $rules = hp_rules::get_all($campaignid);
        $byname = array_column($rules, 'id', 'name');
        $hits = hp_rules::hits($campaignid);
        // Huit séances retenues, dont une seule a un mémo qui commence par CM avec une salle… deux en fait.
        $this->assertSame(2, $hits[$byname['1. Mémo commençant par CM']]);
        $this->assertSame(3, $hits[$byname['1. Mémo mentionnant TD ou TDn']]);
        $this->assertSame(8, $hits[$byname['6. Sinon']]);
        $this->assertArrayNotHasKey($byname['6. Mention Master'], $hits);

        // Simulation : la Biochimie en TP passerait en « Atelier », non décompté.
        $before = $DB->get_records('ose_source_line', ['batchid' => $batch->id], 'id ASC', 'id, data');
        $candidates = array_values($rules);
        array_unshift($candidates, (object) ['id' => -1, 'effect' => 'type', 'value' => 'Atelier', 'pattern' => 'biochimie',
            'fields' => 'subject', 'altvalue' => '', 'scopetypes' => '', 'scopecursus' => '', 'enabled' => 1]);
        $simulation = hp_rules::simulate($this->campaign, $candidates);
        $this->assertSame(8, $simulation['total']);
        $this->assertSame(1, $simulation['typechanged']);
        $this->assertSame(0, $simulation['cursuschanged']);
        $this->assertSame(1, $simulation['countedchanged']);
        $this->assertSame([['date' => '2025-10-10', 'subject' => 'Biochimie', 'memo' => 'TP', 'before' => 'TP / Veto',
            'after' => 'Atelier / Veto']], $simulation['sample']);
        $this->assertEquals($before, $DB->get_records('ose_source_line', ['batchid' => $batch->id], 'id ASC', 'id, data'));
        $this->assertCount(count($rules), hp_rules::get_all($campaignid));

        // Les mêmes règles ne changent rien.
        $this->assertSame(0, hp_rules::simulate($this->campaign, array_values($rules))['typechanged']);

        // Une fois la règle enregistrée, le lot encore à contrôler est reclassé.
        $rule = hp_rules::save($this->campaign, ['name' => 'Atelier', 'effect' => 'type', 'value' => 'Atelier',
            'pattern' => 'biochimie', 'fields' => 'subject', 'enabled' => 1]);
        for ($i = 1; $i < count($rules) + 1; $i++) {
            hp_rules::move($this->campaign, (int) $rule->id, -1);
        }
        $this->assertTrue(hp_rules::reclassify($this->campaign));
        $this->assertSame(1, hp_rules::hits($campaignid)[$rule->id]);
        $this->assertSame(batch_manager::STATE_CHECKED, $DB->get_field('ose_source_batch', 'state', ['id' => $batch->id]));

        // Un lot déjà accepté n'est plus touché : les règles vaudront pour le lot suivant.
        batch_manager::accept((int) $batch->id);
        $this->assertFalse(hp_rules::reclassify($this->campaign));
    }
}
