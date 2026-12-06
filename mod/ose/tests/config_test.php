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

use mod_ose\local\agent_manager;
use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\calc\simulator;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\config\config_usage;
use mod_ose\local\config\config_validator;
use mod_ose\local\config\item_codec;

/**
 * Tests du paramétrage des calculs : validation, versions, concurrence, export et import.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\config\config_manager
 * @covers    \mod_ose\local\config\config_validator
 * @covers    \mod_ose\local\config\item_codec
 * @covers    \mod_ose\local\calc\agent_calculator
 * @covers    \mod_ose\local\calc\simulator
 * @covers    \mod_ose\local\config\config_usage
 * @covers    \mod_ose\form\parameter_item_form
 * @covers    \mod_ose\local\config\formula_bench
 * @covers    \mod_ose\output\formula_help
 */
final class config_test extends \advanced_testcase {
    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /**
     * Prépare une campagne.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($this->ose);
    }

    /**
     * Erreurs de validation d'un paramétrage.
     *
     * @param array $content Paramétrage.
     * @return string Messages mis bout à bout.
     */
    private function errors(array $content): string {
        return implode(' ', (new config_validator(new formula_evaluator()))->validate(config_manager::normalise($content)));
    }

    /**
     * Remplace la formule d'un indicateur de synthèse.
     *
     * @param array $content Paramétrage.
     * @param string $id Indicateur.
     * @param string $formula Formule.
     * @return array
     */
    private function with_formula(array $content, string $id, string $formula): array {
        $item = config_manager::get_item($content, 'synthesis', $id);
        $item['formula'] = $formula;
        return config_manager::set_item($content, 'synthesis', $item, $id);
    }

    /**
     * La fixture et le jeu livré sont valides.
     */
    public function test_delivered_sets_are_valid(): void {
        $this->assertSame('', $this->errors($this->generator->config_fixture()));
        $presets = config_manager::presets();
        $this->assertNotEmpty($presets);
        foreach ($presets as $name => $path) {
            $content = config_manager::import_json(file_get_contents($path));
            $this->assertSame('', $this->errors($content), $name);
            foreach (['lists', 'variables', 'tables', 'rubrics', 'synthesis'] as $section) {
                $this->assertNotEmpty($content[$section], $name . ' / ' . $section);
            }
        }
    }

    /**
     * Une formule invalide est refusée avec un message qui dit où et pourquoi.
     */
    public function test_invalid_formula_is_refused(): void {
        $content = $this->generator->config_fixture();

        $syntax = $this->errors($this->with_formula($content, 'double_demo', 'obligation_demo * (coef_demo'));
        $this->assertStringContainsString('double_demo', $syntax);
        $this->assertStringContainsString(get_string('formula:expected', 'mod_ose', ')'), $syntax);

        $unknown = $this->errors($this->with_formula($content, 'double_demo', 'obligation_demo * coef_absent'));
        $this->assertStringContainsString(get_string('formula:unknownidentifier', 'mod_ose', 'coef_absent'), $unknown);

        $table = $this->errors($this->with_formula($content, 'obligation_demo', 'TABLE(base_absente; statut)'));
        $this->assertStringContainsString(get_string('formula:unknowntable', 'mod_ose', 'base_absente'), $table);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('coef_absent');
        config_manager::save_version($this->campaign, $this->with_formula($content, 'double_demo', 'coef_absent + 1'), 0);
    }

    /**
     * Une référence circulaire est refusée, et le message nomme le cycle.
     */
    public function test_circular_reference_is_refused(): void {
        $content = $this->with_formula($this->generator->config_fixture(), 'obligation_demo', 'double_demo / 2');

        $errors = $this->errors($content);
        $this->assertStringContainsString('obligation_demo', $errors);
        $this->assertStringContainsString('double_demo', $errors);
        $this->assertStringContainsString('→', $errors);

        // Un indicateur qui se cite lui-même est le plus court des cycles.
        $self = $this->errors($this->with_formula($this->generator->config_fixture(), 'double_demo', 'double_demo + 1'));
        $this->assertStringContainsString('double_demo → double_demo', $self);

        $this->expectException(\moodle_exception::class);
        config_manager::save_version($this->campaign, $content, 0);
    }

    /**
     * Identifiants mal formés, en double ou ambigus ; tables et rubriques incohérentes.
     */
    public function test_structure_errors(): void {
        $content = $this->generator->config_fixture();

        $bad = $content;
        $bad['variables'][0]['id'] = 'Coef Demo';
        $this->assertStringContainsString(get_string('config:badid', 'mod_ose', 'Coef Demo'), $this->errors($bad));

        $duplicate = $content;
        $duplicate['variables'][1]['id'] = 'coef_demo';
        $this->assertStringContainsString(get_string('config:duplicateid', 'mod_ose', 'coef_demo'), $this->errors($duplicate));

        $ambiguous = $content;
        $ambiguous['variables'][1]['id'] = 'statut';
        $this->assertStringContainsString(get_string('config:ambiguousid', 'mod_ose', 'statut'), $this->errors($ambiguous));

        $table = $content;
        $table['tables'][0]['rows'][] = ['keys' => ['EC', 'en trop'], 'value' => 1];
        $this->assertStringContainsString('base_demo', $this->errors($table));

        $rubric = $content;
        $rubric['rubrics'][0]['fields'][0]['list'] = 'liste_absente';
        $this->assertStringContainsString('type_seance', $this->errors($rubric));
    }

    /**
     * L'export JSON suivi d'un import redonne un paramétrage identique.
     */
    public function test_export_then_import_is_identical(): void {
        $contents = [$this->generator->config_fixture()];
        foreach (config_manager::presets() as $path) {
            $contents[] = config_manager::import_json(file_get_contents($path));
        }
        foreach ($contents as $content) {
            $json = config_manager::export_json($content);
            $again = config_manager::import_json($json);
            $this->assertSame($content, $again);
            $this->assertSame($json, config_manager::export_json($again));
            $this->assertSame([], config_manager::diff($content, $again));
        }

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:configjson', 'mod_ose'));
        config_manager::import_json('{"lists": ');
    }

    /**
     * La saisie par formulaire d'un élément se relit telle quelle.
     */
    public function test_item_codec_roundtrip(): void {
        $content = $this->generator->config_fixture();
        foreach (config_manager::SECTIONS as $section) {
            foreach ($content[$section] as $item) {
                $this->assertSame($item, item_codec::from_form($section, item_codec::to_form($section, $item)), $item['id']);
            }
        }
    }

    /**
     * Chaque enregistrement crée une version ; les précédentes restent consultables.
     */
    public function test_versions(): void {
        global $DB, $USER;

        $first = $this->generator->create_config($this->campaign, null, 'Mise en place');
        $this->assertEquals(1, $first->version);
        $content = config_manager::content($this->campaign->id);

        $variable = config_manager::get_item($content, 'variables', 'coef_demo');
        $variable['value'] = 3;
        $changed = config_manager::set_item($content, 'variables', $variable, 'coef_demo');
        $second = config_manager::save_version($this->campaign, $changed, 1, 'Coefficient revu');

        $this->assertEquals(2, $second->version);
        $this->assertSame(2, config_manager::current_version($this->campaign->id));
        $this->assertEquals(3, config_manager::get_item(
            config_manager::content($this->campaign->id),
            'variables',
            'coef_demo'
        )['value']);
        $this->assertEquals(2, config_manager::get_item(
            config_manager::content($this->campaign->id, 1),
            'variables',
            'coef_demo'
        )['value']);
        $this->assertEquals($USER->id, $second->usermodified);
        $this->assertSame('Coefficient revu', $second->reason);
        $changes = json_decode($second->changes, true);
        $this->assertCount(1, $changes);
        $this->assertSame(
            ['section' => 'variables', 'id' => 'coef_demo', 'change' => 'modified'],
            array_intersect_key($changes[0], ['section' => 1, 'id' => 1, 'change' => 1])
        );
        $this->assertCount(2, config_manager::versions($this->campaign->id));
        $this->assertTrue($DB->record_exists('ose_log', ['campaignid' => $this->campaign->id, 'action' => 'config_saved',
            'objectid' => $second->id]));
    }

    /**
     * Enregistrer sans rien changer est refusé.
     */
    public function test_no_change_is_refused(): void {
        $this->generator->create_config($this->campaign);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:confignochange', 'mod_ose'));
        config_manager::save_version($this->campaign, config_manager::content($this->campaign->id), 1);
    }

    /**
     * Deux gestionnaires partis de la même version : le second est refusé et ne recouvre pas le premier.
     */
    public function test_concurrent_save_is_refused(): void {
        $this->generator->create_config($this->campaign);
        $manager1 = $this->getDataGenerator()->create_user();
        $manager2 = $this->getDataGenerator()->create_user();
        $edit = function (int $userid, float $value): void {
            [$content] = config_manager::working($this->campaign->id, $userid);
            $variable = config_manager::get_item($content, 'variables', 'coef_demo');
            $variable['value'] = $value;
            config_manager::save_draft($this->campaign, $userid, config_manager::set_item(
                $content,
                'variables',
                $variable,
                'coef_demo'
            ));
        };
        $edit($manager1->id, 3);
        $edit($manager2->id, 4);

        $this->setUser($manager1);
        [$content, $base] = config_manager::working($this->campaign->id, $manager1->id);
        config_manager::save_version($this->campaign, $content, $base);

        $this->setUser($manager2);
        [$content, $base, $isdraft] = config_manager::working($this->campaign->id, $manager2->id);
        $this->assertTrue($isdraft);
        $this->assertSame(1, $base);
        try {
            config_manager::save_version($this->campaign, $content, $base);
            $this->fail('Le second enregistrement aurait dû être refusé.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('error:configstale', $exception->errorcode);
            $this->assertStringContainsString(get_string('error:configstale', 'mod_ose'), $exception->getMessage());
        }
        $this->assertSame(2, config_manager::current_version($this->campaign->id));
        $this->assertEquals(3, config_manager::get_item(
            config_manager::content($this->campaign->id),
            'variables',
            'coef_demo'
        )['value']);
    }

    /**
     * À partir de l'état « declaration », un motif est exigé et le recalcul est journalisé.
     */
    public function test_reason_required_from_declaration(): void {
        global $DB;

        $this->generator->create_config($this->campaign);
        $campaign = $this->generator->create_campaign($this->ose, ['state' => campaign_manager::STATE_DECLARATION]);
        $content = $this->generator->config_fixture();
        try {
            config_manager::save_version($campaign, $content, 0, '  ');
            $this->fail('Un motif aurait dû être exigé.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('error:configreasonrequired', $exception->errorcode);
        }
        $version = config_manager::save_version($campaign, $content, 0, 'Correction du barème');
        $log = $DB->get_record('ose_log', ['campaignid' => $campaign->id, 'action' => 'config_saved',
            'objectid' => $version->id], '*', MUST_EXIST);
        $this->assertTrue(json_decode($log->detail, true)['recalculation']);
    }

    /**
     * Une campagne clôturée garde sa version : plus aucune modification.
     */
    public function test_closed_campaign_keeps_its_version(): void {
        $campaign = $this->generator->create_campaign($this->ose, ['state' => campaign_manager::STATE_CLOTUREE]);
        $this->expectException(\moodle_exception::class);
        config_manager::save_version($campaign, $this->generator->config_fixture(), 0, 'Trop tard');
    }

    /**
     * Le brouillon est propre à chacun et s'abandonne.
     */
    public function test_draft(): void {
        global $USER;

        $this->generator->create_config($this->campaign);
        [$content, $base, $isdraft] = config_manager::working($this->campaign->id, $USER->id);
        $this->assertFalse($isdraft);
        config_manager::save_draft($this->campaign, $USER->id, config_manager::delete_item($content, 'lists', 'presence_demo'));

        [$draft, , $isdraft] = config_manager::working($this->campaign->id, $USER->id);
        $this->assertTrue($isdraft);
        $this->assertNull(config_manager::get_item($draft, 'lists', 'presence_demo'));
        $other = $this->getDataGenerator()->create_user();
        $this->assertFalse(config_manager::working($this->campaign->id, $other->id)[2]);

        config_manager::discard_draft($this->campaign->id, $USER->id);
        $this->assertFalse(config_manager::working($this->campaign->id, $USER->id)[2]);
        $this->assertSame(1, $base);
    }

    /**
     * Le jeu livré se charge dans une campagne et la campagne suivante le reprend.
     */
    public function test_preset_and_copy(): void {
        global $DB, $USER;

        $presets = config_manager::presets();
        $name = array_key_first($presets);
        // La page de confirmation dit ce qui va être créé.
        $summary = config_manager::preset_summary($this->campaign, $name);
        $this->assertSame($name, $summary['name']);
        $this->assertGreaterThan(0, $summary['rubrics']);
        $this->assertGreaterThan(0, $summary['departments']);
        $version = config_manager::apply_preset($this->campaign, $name);
        $this->assertEquals(1, $version->version);
        $this->assertSame($summary['departments'], $DB->count_records('ose_dept', ['campaignid' => $this->campaign->id]));
        $this->assertSame(0, config_manager::preset_summary($this->campaign, $name)['departments']);

        $next = $this->generator->create_campaign($this->ose, ['previousid' => $this->campaign->id], ['settings']);
        $this->assertSame(1, config_manager::current_version($next->id));
        $this->assertSame(config_manager::content($this->campaign->id), config_manager::content($next->id));

        // Un paramétrage qui ne passe plus les contrôles n'est pas mis en vigueur à la copie : il
        // devient le brouillon de la personne qui crée la campagne (audit R6).
        $content = config_manager::content($next->id);
        foreach ($content['variables'] as $index => $variable) {
            if ($variable['id'] === 'circuit_defaut') {
                $content['variables'][$index]['value'] = 'circuit_disparu';
            }
        }
        $DB->set_field('ose_config', 'content', json_encode($content, JSON_UNESCAPED_UNICODE), ['campaignid' => $next->id]);
        $third = $this->generator->create_campaign($this->ose, ['previousid' => $next->id], ['settings']);
        $this->assertSame(0, config_manager::current_version($third->id));
        [$draft, , $isdraft] = config_manager::working($third->id, $USER->id);
        $this->assertTrue($isdraft);
        $this->assertSame('circuit_disparu', array_column($draft['variables'], 'value', 'id')['circuit_defaut']);
        $this->assertTrue($DB->record_exists('ose_log', ['campaignid' => $third->id, 'action' => 'config_copy_invalid']));
    }

    /**
     * Une variable qui désigne un élément du paramétrage (rubrique, champ, circuit, indicateur,
     * valeur de liste) est contrôlée : une faute de frappe y désactiverait une règle sans bruit.
     */
    public function test_variable_targets(): void {
        $content = $this->generator->config_fixture('preset:2025-2026');
        $this->assertSame('', $this->errors($content));
        $broken = [
            'rubrique_formations' => 'formation',
            'champ_contexte' => 'context',
            'circuit_conge' => 'conges',
            'indicateur_total_realise' => 'total',
            'contexte_surcharge' => 'Heures en surcharge',
            'tc_ete_type' => 'TC ete',
            'realise_a_confirmer' => 'À confirmer',
        ];
        foreach ($broken as $id => $value) {
            $altered = $content;
            foreach ($altered['variables'] as $index => $variable) {
                if ($variable['id'] === $id) {
                    $altered['variables'][$index]['value'] = $value;
                }
            }
            $this->assertStringContainsString(
                get_string('config:variabletarget', 'mod_ose', (object) ['variable' => $id, 'value' => $value]),
                $this->errors($altered),
                $id
            );
        }
    }

    /**
     * Synthèse d'un agent et simulation d'un changement sur la campagne.
     */
    public function test_synthesis_and_simulation(): void {
        $content = $this->generator->config_fixture();
        $this->generator->create_agent($this->campaign, ['status' => 'EC', 'quota' => 50]);
        $other = $this->generator->create_agent($this->campaign, ['status' => 'PRAG']);
        $this->generator->create_agent($this->campaign, ['status' => 'EC', 'included' => 0, 'exclusionreason' => 'Retraite']);
        $evaluator = new formula_evaluator();

        $this->assertEquals(
            ['obligation_demo' => 50, 'double_demo' => 100],
            agent_calculator::synthesis($evaluator, $content, $other)
        );

        // La base des « EC » passe de 100 à 120 : un seul agent inclus est touché, sur deux indicateurs.
        $this->generator->create_config($this->campaign, $content);
        foreach (agent_manager::get_list($this->campaign->id) as $agent) {
            $this->generator->create_declaration_line(
                $this->campaign,
                $agent,
                ['type_seance' => 'Dirigé', 'heures' => 1],
                'seances_demo'
            );
        }
        $new = $content;
        $new['tables'][0]['rows'][0]['value'] = 120;
        $report = simulator::run($this->campaign->id, $content, $new);
        $this->assertSame(2, $report['agents']);
        $this->assertSame(1, $report['agentschanged']);
        $this->assertSame(0, $report['lineschanged']);
        $indicators = array_column($report['indicators'], null, 'item');
        $this->assertSame(1, $indicators['obligation_demo']['count']);
        // Obligation : 100 × 50 % → 120 × 50 % ; chaque indicateur garde son propre écart.
        $this->assertSame('10.0000', $indicators['obligation_demo']['diff']);
        $this->assertSame('20.0000', $indicators['double_demo']['diff']);

        $same = simulator::run($this->campaign->id, $content, $content);
        $this->assertSame(0, $same['agentschanged']);
    }

    /**
     * La simulation compte les lignes de déclaration : un coefficient changé dans la formule d'une
     * rubrique déplace l'eqTD de chaque ligne, que la page annonce avant l'enregistrement. Rien
     * n'est écrit, et la simulation annonce ce que le recalcul fera ensuite.
     */
    public function test_simulation_counts_declaration_lines(): void {
        global $DB;

        $content = $this->generator->config_fixture();
        $this->generator->create_config($this->campaign, $content);
        $ec = $this->generator->create_agent($this->campaign, ['status' => 'EC', 'lastname' => 'Hébrard']);
        $prag = $this->generator->create_agent($this->campaign, ['status' => 'PRAG', 'lastname' => 'Vasseur']);
        $this->generator->create_agent($this->campaign, ['status' => 'EC', 'lastname' => 'Marchand']);
        foreach ([[$ec, 3], [$ec, 2], [$prag, 1]] as [$agent, $hours]) {
            $this->generator->create_declaration_line($this->campaign, $agent, ['type_seance' => 'Magistral',
                'heures' => $hours], 'seances_demo');
        }
        $stored = $DB->get_records_menu('ose_line', [], 'id', 'id, eqtd');

        // Le coefficient passe de 2 à 2,5 : toutes les lignes bougent, de 0,5 h par heure.
        $new = $content;
        $new['variables'][0]['value'] = 2.5;
        $report = simulator::run($this->campaign->id, $content, $new);
        $this->assertSame(3, $report['agents']);
        // Marchand n'a aucune ligne, mais un indicateur de sa situation dépend du coefficient :
        // lui aussi est touché, sans ligne changée.
        $this->assertSame(3, $report['agentschanged']);
        $this->assertSame(3, $report['lineschanged']);
        $this->assertSame('3.0000', $report['linediff']);
        $this->assertGreaterThan(0, $report['resultschanged']);
        // Le plus fort écart en tête : 5 heures × 0,5.
        $this->assertSame((int) $ec->id, $report['top'][0]['agentid']);
        $this->assertSame('2.5000', $report['top'][0]['linediff']);
        $this->assertSame((int) $prag->id, $report['top'][1]['agentid']);
        // À blanc : rien n'a changé en base.
        $this->assertEquals($stored, $DB->get_records_menu('ose_line', [], 'id', 'id, eqtd'));

        // Le recalcul confirme ce que la simulation annonçait.
        config_manager::save_version($this->campaign, $new, config_manager::current_version($this->campaign->id), 'Coef');
        $run = \mod_ose\local\calc\recalc_manager::start($this->campaign->id, 0, true);
        \mod_ose\local\calc\recalc_manager::execute((int) $run->id);
        $run = $DB->get_record('ose_recalc_run', ['id' => $run->id]);
        $this->assertSame(3, json_decode($run->report, true)['lineschanged']);
    }

    /**
     * Une version mal faite se défait : la version restaurée devient le brouillon, part de la
     * version en vigueur, et ne s'applique qu'en passant par l'enregistrement (simulation, motif).
     * Les changements se lisent valeur par valeur.
     */
    public function test_restore_version_and_describe_changes(): void {
        global $USER;

        $content = $this->generator->config_fixture();
        $this->generator->create_config($this->campaign, $content);
        $new = $content;
        $new['variables'][0]['value'] = 2.5;
        $new['tables'][0]['rows'][0]['value'] = 120;
        $new['lists'][0]['values'][] = 'Pratique';
        $this->generator->create_config($this->campaign, $new);
        $this->assertSame(2, config_manager::current_version($this->campaign->id));

        $details = [];
        foreach (config_manager::describe_changes($content, $new) as $change) {
            foreach ($change['details'] as $detail) {
                $details[$change['id'] . ':' . $detail['field']] = [$detail['old'], $detail['new']];
            }
        }
        $this->assertSame(['2', '2' . get_string('decsep', 'langconfig') . '5'], $details['coef_demo:value']);
        $this->assertSame(['100', '120'], $details['base_demo:rows[EC].value']);
        $this->assertSame(['Magistral · Dirigé', 'Magistral · Dirigé · Pratique'], $details['types_demo:values']);

        // Un brouillon en cours est remplacé par la version restaurée.
        config_manager::save_draft($this->campaign, $USER->id, config_manager::delete_item($new, 'lists', 'presence_demo'));
        config_manager::restore_to_draft($this->campaign, $USER->id, 1);
        [$draft, $base, $isdraft] = config_manager::working($this->campaign->id, $USER->id);
        $this->assertTrue($isdraft);
        $this->assertSame(2, $base);
        $this->assertSame(config_manager::content($this->campaign->id, 1), $draft);
        // Rien n'est appliqué avant l'enregistrement.
        $this->assertSame(2, config_manager::current_version($this->campaign->id));

        $version = config_manager::save_version($this->campaign, $draft, $base, 'Retour à la version 1');
        $this->assertEquals(3, $version->version);
        $this->assertSame(config_manager::content($this->campaign->id, 1), config_manager::content($this->campaign->id));
        $this->assertFalse(config_manager::working($this->campaign->id, $USER->id)[2]);
    }

    /**
     * Avant de supprimer ou de renommer un élément, on sait ce qui l'emploie ; « Renommer
     * partout » reporte le nouvel identifiant dans les formules et réglages, sans toucher un nom
     * nu du même texte quand l'élément ne se nomme qu'entre guillemets. Une rubrique qui a des
     * lignes ne se renomme pas.
     */
    public function test_usage_and_rename_everywhere(): void {
        $content = $this->generator->config_fixture();
        $this->generator->create_config($this->campaign, $content);
        $agent = $this->generator->create_agent($this->campaign, ['status' => 'EC']);
        foreach (['Magistral', 'Magistral', 'Dirigé'] as $type) {
            $this->generator->create_declaration_line(
                $this->campaign,
                $agent,
                ['type_seance' => $type, 'heures' => 1],
                'seances_demo'
            );
        }

        // La variable est nommée par la formule de la rubrique et par un indicateur.
        $this->assertSame(['formulas' => 2, 'settings' => 0], config_usage::count_references(
            $content,
            'coef_demo',
            'variables'
        ));
        // La liste est nommée par un champ de la rubrique, et trois lignes en emploient les valeurs.
        $this->assertSame(['formulas' => 0, 'settings' => 1], config_usage::count_references(
            $content,
            'types_demo',
            'lists'
        ));
        $this->assertSame(['Magistral' => 2, 'Dirigé' => 1], config_usage::list_value_lines(
            $this->campaign->id,
            $content,
            'types_demo'
        ));
        $this->assertSame(3, config_usage::count_lines($this->campaign->id, $content, 'lists', 'types_demo'));
        $this->assertSame(3, config_usage::count_lines($this->campaign->id, $content, 'rubrics', 'seances_demo'));

        // Renommer partout : les deux formules suivent, le reste est intact.
        $renamed = config_usage::rename($content, 'coef_demo', 'coefficient', 'variables');
        $this->assertSame('heures * coefficient', $renamed['rubrics'][0]['formula']);
        $this->assertSame('obligation_demo * coefficient', config_manager::get_item(
            $renamed,
            'synthesis',
            'double_demo'
        )['formula']);
        $this->assertSame('coef_demo', $renamed['variables'][0]['id']);

        // Une liste se nomme entre guillemets : le nom nu « statut » d'une formule n'est pas elle.
        $this->assertSame([], config_usage::references($content, 'statut', 'lists'));
        $this->assertCount(2, config_usage::references($content, 'statut', 'variables'));

        // Par le formulaire : l'élément et ce qui le nomme changent ensemble, et le tout reste valide.
        $form = new \mod_ose\form\parameter_item_form(null, ['section' => 'variables', 'content' => $content,
            'item' => 'coef_demo', 'campaignid' => $this->campaign->id]);
        $data = item_codec::to_form('variables', $content['variables'][0]);
        $data = ['itemid' => 'coefficient', 'item' => 'coef_demo', 'renameeverywhere' => 1] + $data;
        $new = $form->content_with($data);
        $this->assertNotNull(config_manager::get_item($new, 'variables', 'coefficient'));
        $this->assertSame('heures * coefficient', $new['rubrics'][0]['formula']);
        $this->assertSame('', $this->errors($new));
        // Sans la case, la formule nomme encore l'ancien identifiant : le contrôle le refuse.
        $this->assertNotSame('', $this->errors($form->content_with(['renameeverywhere' => 0] + $data)));

        // Une rubrique qui a des lignes garde son identifiant.
        $form = new \mod_ose\form\parameter_item_form(null, ['section' => 'rubrics', 'content' => $content,
            'item' => 'seances_demo', 'campaignid' => $this->campaign->id]);
        $data = ['itemid' => 'seances', 'item' => 'seances_demo', 'renameeverywhere' => 1]
            + item_codec::to_form('rubrics', $content['rubrics'][0]);
        $this->assertArrayHasKey('itemid', $form->validation($data, []));
    }

    /**
     * L'aide des formules a une fiche par fonction de l'interpréteur, avec ses arguments, sa
     * description et son exemple ; et chaque exemple est une formule que l'analyseur lit.
     */
    public function test_formula_help_covers_every_function(): void {
        $strings = get_string_manager();
        $cards = \mod_ose\output\formula_help::functions();
        $this->assertCount(count(\mod_ose\local\calc\interpreter::FUNCTIONS), $cards);
        foreach (array_keys(\mod_ose\local\calc\interpreter::FUNCTIONS) as $name) {
            foreach (['args', 'desc', 'example'] as $part) {
                $this->assertTrue($strings->string_exists('formulafn_' . $name . '_' . $part, 'mod_ose'), $name . ' ' . $part);
            }
        }
        $this->assertSame(get_string('formulafnarity_exact', 'mod_ose', 3), $cards[0]['arity']);
        $this->assertSame(get_string('formulafnarity_atleast', 'mod_ose', 1), \mod_ose\output\formula_help::arity(1, null));
        foreach ($cards as $card) {
            $trace = (new formula_evaluator())->trace($card['example'], new \mod_ose\local\calc\scope());
            $this->assertStringNotContainsString('syntax', (string) $trace->error, $card['example']);
        }
    }

    /**
     * Essai sur une ligne réelle : les valeurs de l'agent et de la ligne sont recopiées dans les
     * valeurs d'exemple, et les agrégats lisent les lignes de l'agent comme le calcul.
     */
    public function test_formula_bench_on_real_line(): void {
        $content = $this->generator->config_fixture();
        $this->generator->create_config($this->campaign, $content);
        $agent = $this->generator->create_agent($this->campaign, ['status' => 'EC', 'quota' => 80]);
        $line = $this->generator->create_declaration_line($this->campaign, $agent, ['type_seance' => 'Magistral',
            'heures' => 3], 'seances_demo');
        $this->generator->create_declaration_line(
            $this->campaign,
            $agent,
            ['type_seance' => 'Dirigé', 'heures' => 2],
            'seances_demo'
        );

        $examples = \mod_ose\local\config\formula_bench::examples($content, $agent, $line);
        $values = \mod_ose\local\config\formula_bench::parse_examples($examples);
        $this->assertSame('EC', $values['statut']);
        $this->assertEquals(80, $values['quotite']);
        $this->assertEquals(3, $values['heures']);
        $this->assertSame('seances_demo', $values['rubrique']);
        $this->assertEquals(6, $values['eqtd']);

        $evaluator = new formula_evaluator();
        $scope = \mod_ose\local\config\formula_bench::scope($content, $values, $agent);
        $this->assertEquals(6, $evaluator->trace('heures * coef_demo', $scope)->value);
        // Les agrégats voient les deux lignes de l'agent.
        $this->assertEquals(10, $evaluator->trace('SOMME("eqtd")', $scope)->value);
        $this->assertEquals(1, $evaluator->trace('NOMBRE("type_seance"; "Dirigé")', $scope)->value);
        // Une valeur modifiée à la main l'emporte, pour essayer un cas.
        $scope = \mod_ose\local\config\formula_bench::scope($content, ['heures' => 5] + $values, $agent);
        $this->assertEquals(10, $evaluator->trace('heures * coef_demo', $scope)->value);
        $this->assertSame(
            ['x' => true, 'y' => false, 'z' => 'texte'],
            \mod_ose\local\config\formula_bench::parse_examples("x = VRAI\ny = faux\nz = texte\nsans signe")
        );
    }
}
