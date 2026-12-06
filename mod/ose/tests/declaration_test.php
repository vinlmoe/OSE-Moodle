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

use core_external\external_api;
use mod_ose\external\save_line;
use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\declaration_view;
use mod_ose\local\declaration\declaration_xlsx;
use mod_ose\local\declaration\line_editor;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\declaration\synthesis;
use mod_ose\local\notification\mailer;
use mod_ose\local\prefill\settings;

/**
 * Déclaration des agents : règles d'édition (grille, fonction externe, import), soumission,
 * rappel, accès, export et import xlsx, volume.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\declaration\line_editor
 * @covers    \mod_ose\local\declaration\line_rules
 * @covers    \mod_ose\local\declaration\declaration_manager
 * @covers    \mod_ose\external\save_line
 * @covers    \mod_ose\local\declaration\declaration_view
 * @covers    \mod_ose\local\declaration\synthesis
 * @covers    \mod_ose\local\declaration\line_store
 * @covers    \mod_ose\local\declaration\line_presenter
 * @covers    \mod_ose\local\declaration\declaration_xlsx
 */
final class declaration_test extends \advanced_testcase {
    /** @var \stdClass Instance. */
    private $ose;

    /** @var \stdClass Module de cours. */
    private $cm;

    /** @var \stdClass Campagne, au dépôt des déclarations. */
    private $campaign;

    /** @var \stdClass[] Comptes, par nom. */
    private $users = [];

    /** @var \stdClass[] Agents, par nom. */
    private $agents = [];

    /** @var \stdClass[] Lignes de l'agent A, par nom. */
    private $lines = [];

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Responsable du département. */
    private $head;

    /**
     * Une campagne au dépôt des déclarations, échéance dans trente jours ; deux agents, et deux
     * lignes préremplies pour le premier : l'une complète, l'autre à confirmer.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        $course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->cm = get_coursemodule_from_instance('ose', $this->ose->id);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $campaign = $this->generator->create_campaign($this->ose);
        $this->generator->create_config($campaign, $this->generator->config_fixture('preset:2025-2026'));
        $dept = $this->generator->create_dept($campaign, ['name' => 'D1']);
        $this->head = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->generator->create_dept_head($dept, $this->head->id);
        foreach (['A', 'B'] as $name) {
            $this->users[$name] = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $this->agents[$name] = $this->generator->create_agent($campaign, ['lastname' => 'Agent' . $name,
                'userid' => $this->users[$name]->id, 'deptid' => $dept->id]);
        }
        $DB->update_record('ose_campaign', (object) ['id' => $campaign->id, 'state' => campaign_manager::STATE_DECLARATION,
            'declarationsdue' => time() + 30 * DAYSECS]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $campaign->id]);
        $this->lines['done'] = $this->generator->create_declaration_line(
            $this->campaign,
            $this->agents['A'],
            $this->teaching(['heures' => '10', 'realise' => 'Oui'])
        );
        $this->lines['confirm'] = $this->generator->create_declaration_line(
            $this->campaign,
            $this->agents['A'],
            $this->teaching(['heures' => '4', 'realise' => 'A confirmer'])
        );
        $this->generator->create_declaration_line(
            $this->campaign,
            $this->agents['B'],
            $this->teaching(['heures' => '6', 'realise' => 'Oui'])
        );
    }

    /**
     * Valeurs d'une ligne d'enseignement.
     *
     * @param array $values Valeurs à changer.
     * @return array
     */
    private function teaching(array $values): array {
        return $values + ['cursus' => 'IUT', 'module' => 'M1', 'intitule' => 'Cours', 'date' => '', 'heures' => '2',
            'type_heure' => 'TD', 'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée',
            'heures_deplacement' => '', 'realise' => 'Oui', 'previsionnel' => 'Oui', 'commentaire' => ''];
    }

    /**
     * Appelle la fonction externe comme le fait la grille.
     *
     * @param \stdClass $line Ligne.
     * @param array $values Champ => valeur.
     * @param int|null $version Version, par défaut celle de la ligne.
     * @return array Réponse nettoyée.
     */
    private function call(\stdClass $line, array $values, ?int $version = null): array {
        $sent = [];
        foreach ($values as $field => $value) {
            $sent[] = ['field' => $field, 'value' => $value];
        }
        $result = save_line::execute((int) $this->cm->id, (int) $line->id, $version ?? (int) $line->version, $sent);
        return external_api::clean_returnvalue(save_line::execute_returns(), $result);
    }

    /**
     * Ligne telle qu'en base.
     *
     * @param \stdClass $line Ligne.
     * @return \stdClass
     */
    private function reload(\stdClass $line): \stdClass {
        global $DB;

        return $DB->get_record('ose_line', ['id' => $line->id], '*', MUST_EXIST);
    }

    /**
     * Une valeur préremplie corrigée exige un commentaire ; l'eqTD et l'état suivent.
     */
    public function test_save_line_requires_comment(): void {
        $this->setUser($this->users['A']);
        $before = $this->reload($this->lines['done']);
        $result = $this->call($before, ['heures' => '12']);
        $this->assertFalse($result['saved']);
        $this->assertSame('commentaire', $result['errors'][0]['field']);
        $this->assertSame(get_string('error:linecommentrequired', 'mod_ose'), $result['errors'][0]['message']);
        $this->assertSame($before->data, $this->reload($before)->data);

        $result = $this->call($before, ['heures' => '12', 'commentaire' => 'Deux heures de plus']);
        $this->assertTrue($result['saved']);
        $this->assertSame(2, $result['version']);
        $after = $this->reload($before);
        $this->assertEqualsWithDelta((float) $before->eqtd * 12 / 10, (float) $after->eqtd, 0.0001);
        $this->assertSame('1', (string) $after->changed);
        $this->assertSame([['rubric' => 'enseignement', 'toconfirm' => 1, 'incomplete' => 0]], $result['counts']);
        $this->assertSame(1, $result['toconfirm']);
    }

    /**
     * La ligne d'un autre agent est refusée, même par la fonction externe.
     */
    public function test_save_line_refuses_another_agent(): void {
        $this->setUser($this->users['B']);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:linenotyours', 'mod_ose'));
        $this->call($this->lines['done'], ['commentaire' => 'Pas à moi']);
    }

    /**
     * Un champ descriptif d'une ligne préremplie n'est pas modifiable.
     */
    public function test_save_line_refuses_locked_field(): void {
        $this->setUser($this->users['A']);
        $result = $this->call($this->lines['done'], ['intitule' => 'Autre cours', 'commentaire' => 'Renommé']);
        $this->assertFalse($result['saved']);
        $fields = array_column($result['errors'], 'message', 'field');
        $this->assertSame(get_string('error:linefieldlocked', 'mod_ose', 'Intitulé'), $fields['intitule']);
        $this->assertSame($this->lines['done']->data, $this->reload($this->lines['done'])->data);
    }

    /**
     * Une rubrique fermée par le paramétrage refuse toute modification.
     */
    public function test_save_line_refuses_closed_rubric(): void {
        $content = config_manager::content((int) $this->campaign->id);
        foreach ($content['rubrics'] as &$rubric) {
            if ($rubric['id'] === 'enseignement') {
                $rubric['enabled'] = false;
            }
        }
        unset($rubric);
        $this->generator->create_config($this->campaign, $content);
        $this->setUser($this->users['A']);
        $result = $this->call($this->lines['done'], ['realise' => 'Non', 'commentaire' => 'Pas fait']);
        $this->assertFalse($result['saved']);
        $this->assertSame(['_line' => get_string('error:rubricclosed', 'mod_ose')], array_column(
            $result['errors'],
            'message',
            'field'
        ));
    }

    /**
     * Une ligne modifiée ailleurs depuis l'affichage est refusée sans être écrasée ; la valeur
     * actuelle est rendue.
     */
    public function test_save_line_refuses_stale_version(): void {
        $this->setUser($this->users['A']);
        $line = $this->lines['done'];
        $this->assertTrue($this->call($line, ['realise' => 'Non', 'commentaire' => 'Annulé'])['saved']);
        $result = $this->call($line, ['realise' => 'Oui', 'commentaire' => 'Fait finalement'], 1);
        $this->assertFalse($result['saved']);
        $this->assertTrue($result['stale']);
        $this->assertSame(2, $result['version']);
        $this->assertSame('Non', array_column($result['values'], 'value', 'field')['realise']);
        $this->assertSame('Non', json_decode($this->reload($line)->data, true)['realise']);
        $this->assertSame(2, (int) $this->reload($line)->version);
    }

    /**
     * Quand seul le prévisionnel est ouvert, seules ses colonnes et le commentaire se modifient.
     */
    public function test_forecast_mode(): void {
        global $DB;

        $DB->update_record('ose_campaign', (object) ['id' => $this->campaign->id, 'state' => campaign_manager::STATE_VERIFICATION,
            'forecaststate' => campaign_manager::FORECAST_OUVERT]);
        $this->setUser($this->users['A']);
        $result = $this->call($this->lines['done'], ['heures' => '11', 'commentaire' => 'Plus']);
        $this->assertArrayHasKey('heures', array_column($result['errors'], 'message', 'field'));
        $result = $this->call($this->lines['done'], ['previsionnel' => 'Par un autre enseignant', 'commentaire' => 'Je pars']);
        $this->assertTrue($result['saved']);
    }

    /**
     * Ajout d'une ligne : commentaire exigé, marquée « ajoutée par l'agent » ; seule une ligne
     * ajoutée se supprime.
     */
    public function test_add_and_delete(): void {
        $this->setUser($this->users['A']);
        $editor = new line_editor($this->campaign);
        $values = $this->teaching(['heures' => '3']);
        $result = $editor->add((int) $this->users['A']->id, 'enseignement', $values, false);
        $this->assertFalse($result->saved);
        $this->assertArrayHasKey('commentaire', $result->errors);

        $result = $editor->add((int) $this->users['A']->id, 'enseignement', ['commentaire' => 'Oublié'] + $values, false);
        $this->assertTrue($result->saved);
        $this->assertSame(line_rules::ORIGIN_AGENT, $result->line->origin);
        $this->assertSame(line_rules::STATUS_OK, $result->line->status);

        // Une ligne incomplète est acceptée, mais elle bloque la soumission.
        $result = $editor->add(
            (int) $this->users['A']->id,
            'enseignement',
            ['commentaire' => 'À finir', 'heures' => ''] + $values,
            false
        );
        $this->assertSame(line_rules::STATUS_INCOMPLETE, $result->line->status);

        // Ligne du seul prévisionnel.
        $result = $editor->add((int) $this->users['A']->id, 'enseignement', ['commentaire' => 'L\'an prochain'] + $values, true);
        $data = json_decode($result->line->data, true);
        $this->assertSame('Pas cette année (pour le prévisionnel)', $data['realise']);
        $this->assertSame('Oui', $data['previsionnel']);

        $added = $this->reload($result->line);
        // Les pièces versées sur une ligne supprimée partent avec elle (audit A5).
        $modulecontext = \mod_ose\local\campaign_manager::context((int) $this->campaign->oseid);
        get_file_storage()->create_file_from_string(['contextid' => $modulecontext->id, 'component' => 'mod_ose',
            'filearea' => \mod_ose\local\activity\proof::AREA, 'itemid' => $added->id, 'filepath' => '/',
            'filename' => 'lettre.pdf'], '%PDF-1.4');
        $editor->delete((int) $added->id, (int) $added->version, (int) $this->users['A']->id);
        $this->assertTrue(get_file_storage()->is_area_empty(
            $modulecontext->id,
            'mod_ose',
            \mod_ose\local\activity\proof::AREA,
            (int) $added->id
        ));
        try {
            $editor->delete((int) $this->lines['done']->id, 1, (int) $this->users['A']->id);
            $this->fail('A pre-filled line cannot be deleted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:lineprefilleddelete', $e->errorcode);
        }
    }

    /**
     * Soumission refusée tant qu'une ligne est à confirmer ; un seul accusé même si la
     * soumission est envoyée deux fois ; rappel avant l'échéance.
     */
    public function test_submit_and_recall(): void {
        global $DB;

        $this->setUser($this->users['A']);
        $agent = $this->agents['A'];
        try {
            declaration_manager::submit($this->campaign, $agent, true, (int) $this->users['A']->id);
            $this->fail('A line is still to confirm.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:declarationnotready', $e->errorcode);
        }
        $editor = new line_editor($this->campaign);
        $line = $this->reload($this->lines['confirm']);
        $this->assertTrue($editor->save(
            (int) $line->id,
            (int) $line->version,
            ['realise' => 'Oui', 'commentaire' => 'Fait'],
            (int) $this->users['A']->id
        )->saved);

        $sink = $this->redirectEvents();
        $declaration = declaration_manager::submit($this->campaign, $agent, true, (int) $this->users['A']->id);
        $this->assertSame(declaration_manager::STATE_SUBMITTED, $declaration->state);
        try {
            declaration_manager::submit($this->campaign, $agent, true, (int) $this->users['A']->id);
            $this->fail('Already submitted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:declarationnotopen', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records('ose_notification', ['type' => mailer::TYPE_SUBMITTED,
            'userid' => $this->users['A']->id]));
        $events = array_map('get_class', $sink->get_events());
        $this->assertContains(\mod_ose\event\declaration_submitted::class, $events);

        // Soumise, elle n'est plus modifiable ; rappelée, elle l'est de nouveau.
        $line = $this->reload($this->lines['done']);
        $this->assertArrayHasKey('_line', $editor->save(
            (int) $line->id,
            (int) $line->version,
            ['realise' => 'Non'],
            (int) $this->users['A']->id
        )->errors);
        $this->assertTrue(declaration_manager::can_recall($this->campaign, declaration_manager::get(
            (int) $this->campaign->id,
            (int) $agent->id
        )));
        $declaration = declaration_manager::recall($this->campaign, $agent, (int) $this->users['A']->id);
        $this->assertSame(declaration_manager::STATE_TOCOMPLETE, $declaration->state);
        $this->assertContains(\mod_ose\event\declaration_recalled::class, array_map('get_class', $sink->get_events()));

        // Échéance passée : plus de modification ni de rappel ; à la fermeture, « non déposée ».
        $DB->set_field('ose_campaign', 'declarationsdue', time() - 2 * DAYSECS, ['id' => $this->campaign->id]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->assertSame(declaration_manager::MODE_READONLY, declaration_manager::mode(
            $campaign,
            declaration_manager::get((int) $campaign->id, (int) $agent->id)
        ));
        $this->assertSame(2, declaration_manager::close($campaign));
        declaration_manager::treat_as_initial($campaign, $agent, 2);
        $this->assertSame(declaration_manager::STATE_INREVIEW, declaration_manager::get(
            (int) $campaign->id,
            (int) $agent->id
        )->state);
    }

    /**
     * Un agent ne lit pas la déclaration d'un autre ; le responsable du département la lit,
     * sans les rubriques confidentielles.
     */
    public function test_access(): void {
        $context = \context_module::instance($this->cm->id);
        try {
            declaration_view::access($context, $this->campaign, (int) $this->users['B']->id, (int) $this->agents['A']->id);
            $this->fail('An agent cannot read a colleague\'s declaration.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $access = declaration_view::access($context, $this->campaign, (int) $this->head->id, (int) $this->agents['A']->id);
        $this->assertFalse($access->own);
        $this->assertSame(['formations', 'expertises', 'publications'], $access->hidden);
        $access = declaration_view::access($context, $this->campaign, (int) $this->users['A']->id, 0);
        $this->assertTrue($access->own);
        $this->assertSame((int) $this->agents['A']->id, (int) $access->agent->id);
    }

    /**
     * Réouverture individuelle (régression : l'agent n'en était pas averti) : un courriel avec
     * le motif et la nouvelle échéance, et le motif rappelé en tête de sa déclaration.
     */
    public function test_individual_reopening_notifies(): void {
        global $DB;

        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VERIFICATION, ['id' => $this->campaign->id]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $sink = $this->redirectMessages();
        campaign_manager::reopen_declaration(
            (int) $campaign->id,
            (int) $this->users['A']->id,
            time() + 5 * DAYSECS,
            'Ligne de TP oubliée'
        );
        $this->assertTrue($DB->record_exists('ose_notification', ['type' => mailer::TYPE_REOPENED,
            'userid' => $this->users['A']->id]));
        mailer::send_pending((int) $campaign->id);
        $messages = array_values(array_filter($sink->get_messages(), function ($message): bool {
            return (int) $message->useridto === (int) $this->users['A']->id;
        }));
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Ligne de TP oubliée', $messages[0]->fullmessage);
        $this->assertStringNotContainsString('{', $messages[0]->fullmessage);

        $declaration = declaration_manager::get((int) $campaign->id, (int) $this->agents['A']->id);
        $this->assertSame(declaration_manager::STATE_REOPENED, $declaration->state);
        $this->assertSame('Ligne de TP oubliée', declaration_view::reopen_reason($campaign, $this->agents['A'], $declaration));
        $other = declaration_manager::get((int) $campaign->id, (int) $this->agents['B']->id);
        $this->assertSame('', declaration_view::reopen_reason($campaign, $this->agents['B'], $other));
    }

    /**
     * Filtre « ajoutées par l'établissement » : seules les lignes venues après la publication.
     */
    public function test_establishment_filter(): void {
        $lines = [
            (object) ['ref' => 'A1', 'origin' => 'prefill', 'status' => 'ok', 'data' => '{}', 'eqtd' => 1, 'changed' => 0],
            (object) ['ref' => 'A2', 'origin' => 'establishment', 'status' => 'ok', 'data' => '{}', 'eqtd' => 1, 'changed' => 0],
            (object) ['ref' => 'A3', 'origin' => line_rules::ORIGIN_AGENT, 'status' => 'ok', 'data' => '{}', 'eqtd' => 1,
                'changed' => 0],
        ];
        $this->assertArrayHasKey('establishment', declaration_view::filters());
        $kept = declaration_view::filter_lines($lines, 'establishment', '', 'ref', 'ASC');
        $this->assertSame(['A2'], array_column($kept, 'ref'));
        $kept = declaration_view::filter_lines($lines, line_rules::ORIGIN_AGENT, '', 'ref', 'ASC');
        $this->assertSame(['A3'], array_column($kept, 'ref'));
    }

    /**
     * La synthèse totalise l'année, met à part ce qui est à confirmer, et compte le prévisionnel.
     */
    public function test_synthesis(): void {
        $rules = new line_rules(new settings((int) $this->campaign->id));
        $result = synthesis::compute($rules, $this->agents['A']);
        $this->assertSame(['TD'], $result->types);
        $this->assertEqualsWithDelta(10.0, $result->realised->total['hours']['TD'], 0.001);
        $this->assertEqualsWithDelta((float) $this->lines['done']->eqtd, $result->realised->total['eqtd'], 0.001);
        $this->assertEqualsWithDelta((float) $this->lines['confirm']->eqtd, $result->realised->total['toconfirm'], 0.001);
        $this->assertEqualsWithDelta(14.0, $result->forecast->total['hours']['TD'], 0.001);
        $this->assertNotEmpty($result->indicators);
    }

    /**
     * Export puis réimport du classeur : aucun écart.
     */
    public function test_xlsx_round_trip(): void {
        global $CFG;

        $rules = new line_rules(new settings((int) $this->campaign->id));
        $xlsx = new declaration_xlsx($rules);
        $path = make_request_directory() . '/declaration.xlsx';
        declaration_xlsx::save($xlsx->build($this->agents['A']), $path);
        $parsed = $xlsx->parse($path, 'declaration.xlsx', $this->agents['A']);
        $this->assertSame(['changes' => [], 'added' => [], 'errors' => [], 'ignored' => []], $parsed);

        // Une valeur changée et une colonne calculée changée : seule la première compte.
        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
        $workbook = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $sheet = $workbook->getSheetByName(declaration_xlsx::sheet_title($rules->settings->rubric('enseignement')));
        $sheet->setCellValue('J2', 'Non');
        $sheet->setCellValue('M2', 999);
        $sheet = $workbook->createSheet();
        $sheet->setTitle('Inconnue');
        $sheet->setCellValue('A1', 'x');
        declaration_xlsx::save($workbook, $path);
        $parsed = $xlsx->parse($path, 'declaration.xlsx', $this->agents['A']);
        $this->assertCount(1, $parsed['changes']);
        $this->assertSame(['realise' => 'Non'], $parsed['changes'][0]['values']);
        $this->assertSame([get_string('xlsxunknownsheet', 'mod_ose', 'Inconnue')], $parsed['errors']);
    }

    /**
     * Huit cents lignes s'affichent, se filtrent et s'enregistrent dans les limites de PHP par défaut.
     */
    public function test_eight_hundred_lines(): void {
        global $DB;

        $rules = new line_rules(new settings((int) $this->campaign->id));
        $agent = $this->agents['B'];
        $now = time();
        $records = [];
        for ($i = 0; $i < 800; $i++) {
            $data = json_encode(
                $this->teaching(['heures' => (string) ($i % 7 + 1), 'realise' => $i % 10 ? 'Oui' : 'A confirmer']),
                JSON_UNESCAPED_UNICODE
            );
            $records[] = (object) ['campaignid' => $this->campaign->id, 'agentid' => $agent->id, 'rubric' => 'enseignement',
                'ref' => sprintf('BIG_%05d', $i), 'origin' => 'prefill', 'data' => $data, 'origdata' => $data, 'eqtd' => 1,
                'flags' => '', 'version' => 1, 'status' => $i % 10 ? 'ok' : 'toconfirm', 'changed' => 0, 'runid' => 0,
                'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 0];
        }
        $DB->insert_records('ose_line', $records);
        $memory = memory_get_usage();
        $start = microtime(true);
        $all = $DB->get_records('ose_line', ['campaignid' => $this->campaign->id, 'agentid' => $agent->id,
            'rubric' => 'enseignement']);
        $toconfirm = declaration_view::filter_lines($all, line_rules::STATUS_TOCONFIRM, '', 'heures', 'DESC');
        $this->assertCount(80, $toconfirm);
        $perpage = declaration_view::per_page(count($rules->editable_fields(
            'enseignement',
            'prefill',
            declaration_manager::MODE_FULL
        )));
        $this->assertSame(100, $perpage);
        // Une page de la grille, champs et versions compris, reste sous max_input_vars (1000 par défaut).
        $this->assertLessThan(1000, $perpage * (count($rules->editable_fields(
            'enseignement',
            'prefill',
            declaration_manager::MODE_FULL
        )) + 1) + 20);
        $presenter = new \mod_ose\local\declaration\line_presenter($rules);
        foreach (array_slice($toconfirm, 0, $perpage) as $line) {
            $presenter->row($line, $agent, declaration_manager::MODE_FULL);
        }
        $this->setUser($this->users['B']);
        $line = reset($toconfirm);
        $result = (new line_editor($this->campaign, $rules))->save(
            (int) $line->id,
            1,
            ['realise' => 'Oui', 'commentaire' => 'Fait'],
            (int) $this->users['B']->id
        );
        $this->assertTrue($result->saved);
        $this->assertLessThan(30, microtime(true) - $start);
        $this->assertLessThan(64 * 1024 * 1024, memory_get_usage() - $memory);
    }

    /**
     * Rappels : un seul envoi par agent et par palier, copie aux responsables au dernier palier,
     * rien pour une déclaration soumise.
     */
    public function test_reminders(): void {
        global $DB;

        set_config('declarationreminderdays', '14,7,1', 'mod_ose');
        $due = make_timestamp(2027, 3, 15, 12);
        $DB->set_field('ose_campaign', 'declarationsdue', $due, ['id' => $this->campaign->id]);
        $DB->set_field('ose_declaration', 'state', declaration_manager::STATE_SUBMITTED, ['agentid' => $this->agents['B']->id]);
        $count = function (string $type, int $userid) use ($DB): int {
            return $DB->count_records('ose_notification', ['type' => $type, 'userid' => $userid]);
        };
        mailer::queue_declaration_reminders($due - 20 * DAYSECS);
        $this->assertSame(0, $count(mailer::TYPE_DECLREMINDER, (int) $this->users['A']->id));
        mailer::queue_declaration_reminders($due - 10 * DAYSECS);
        mailer::queue_declaration_reminders($due - 9 * DAYSECS);
        $this->assertSame(1, $count(mailer::TYPE_DECLREMINDER, (int) $this->users['A']->id));
        mailer::queue_declaration_reminders($due - 3 * DAYSECS);
        $this->assertSame(2, $count(mailer::TYPE_DECLREMINDER, (int) $this->users['A']->id));
        $this->assertSame(0, $count(mailer::TYPE_DECLREMINDERCOPY, (int) $this->head->id));
        mailer::queue_declaration_reminders($due - HOURSECS);
        mailer::queue_declaration_reminders($due - 60);
        $this->assertSame(3, $count(mailer::TYPE_DECLREMINDER, (int) $this->users['A']->id));
        $this->assertSame(1, $count(mailer::TYPE_DECLREMINDERCOPY, (int) $this->head->id));
        $this->assertSame(0, $count(mailer::TYPE_DECLREMINDER, (int) $this->users['B']->id));
    }
}
