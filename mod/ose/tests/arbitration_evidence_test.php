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
use mod_ose\local\prefill\proposals;
use mod_ose\local\verification\arbitration_aid;
use mod_ose\local\verification\arbitration_evidence;
use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\vocabulary;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Aides à l'arbitrage et conservation des preuves : repères P1 à P5 rendus au validateur, aides
 * figées avec l'arbitrage, sceau chaîné, pièces justificatives ajoutées sans retrait, dossier de
 * preuve, sauvegarde et restauration qui se vérifient comme l'original.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\verification\arbitration_aid
 * @covers    \mod_ose\local\verification\arbitration_evidence
 * @covers    \mod_ose\local\verification\arbitration_manager
 * @covers    \mod_ose\output\arbitration_aids
 * @covers    \mod_ose\output\arbitration_dossier
 */
final class arbitration_evidence_test extends \advanced_testcase {
    /** @var \stdClass Cours. */
    private $course;

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \context_module Contexte du module. */
    private $context;

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Agent. */
    private $agent;

    /** @var \stdClass Second agent. */
    private $other;

    /**
     * Campagne au préréglage 2025-2026 en vérification, deux agents à la déclaration soumise.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        $this->redirectEmails();
        $this->course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $this->course]);
        $this->context = \context_module::instance($ose->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VERIFICATION, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $start = make_timestamp(2025, 11, 3);
        $this->agent = $this->generator->create_agent($this->campaign, ['lastname' => 'Hébrard', 'firstname' => 'Claire',
            'hrid' => 'RH1', 'onleave' => 1, 'leavestart' => $start, 'leaveend' => $start + 27 * DAYSECS]);
        $this->other = $this->generator->create_agent($this->campaign, ['lastname' => 'Vasseur', 'firstname' => 'Marc']);
        foreach ([$this->agent, $this->other] as $agent) {
            $this->generator->create_declaration_line($this->campaign, $agent, ['cursus' => 'IUT', 'module' => 'M1',
                'intitule' => 'Cours', 'date' => '2025-11-10', 'heures' => '4', 'type_heure' => 'TC',
                'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée', 'heures_deplacement' => '',
                'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''], 'enseignement');
            $declaration = $this->generator->create_declaration($this->campaign, $agent);
            $DB->set_field('ose_declaration', 'state', declaration_manager::STATE_SUBMITTED, ['id' => $declaration->id]);
            verification_manager::refresh_agent((int) $this->campaign->id, (int) $agent->id);
        }
    }

    /**
     * Enregistre un arbitrage de congé avec les aides du moment.
     *
     * @param \stdClass $agent Agent.
     * @param string $eqtd eqTD de congé.
     * @param string $reason Motif.
     * @return \stdClass
     */
    private function leave(\stdClass $agent, string $eqtd, string $reason = 'Arrêt maladie, certificat versé'): \stdClass {
        $tools = verification_manager::tools((int) $this->campaign->id);
        return arbitration_manager::record(
            $this->campaign,
            (int) $agent->id,
            vocabulary::ARBITRATION_LEAVE,
            ['eqtd' => $eqtd],
            $reason,
            (int) get_admin()->id,
            false,
            arbitration_aid::snapshot($tools, $this->campaign, $agent)
        );
    }

    /**
     * Proposition du préremplissage, comme la génération l'enregistre.
     *
     * @param \stdClass $agent Agent.
     * @param string $kind Règle.
     * @param array $data Repères.
     * @return \stdClass
     */
    private function proposal(\stdClass $agent, string $kind, array $data): \stdClass {
        global $DB;

        $id = $DB->insert_record('ose_prefill_proposal', (object) ['campaignid' => $this->campaign->id, 'runid' => 0,
            'agentid' => $agent->id, 'kind' => $kind, 'proposalkey' => $kind . ':' . $agent->id, 'data' => json_encode($data),
            'linecount' => count($data['refs'] ?? []), 'state' => proposals::STATE_PENDING, 'value' => null, 'reason' => '',
            'decidedby' => 0, 'timedecided' => 0, 'timecreated' => time(), 'timemodified' => time()]);
        return $DB->get_record('ose_prefill_proposal', ['id' => $id]);
    }

    /**
     * Fichier déposé dans une zone de brouillon de l'administrateur.
     *
     * @param string $filename Nom.
     * @param string $content Contenu.
     * @param int $draftitemid Zone existante, ou 0 pour une nouvelle.
     * @return int Zone de brouillon.
     */
    private function draft(string $filename, string $content, int $draftitemid = 0): int {
        $draftitemid = $draftitemid ?: file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance(get_admin()->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
        return $draftitemid;
    }

    /**
     * Les repères P1 à P5 du préremplissage, la situation de l'agent et les arbitrages précédents
     * sont rendus au validateur ; rien n'est appliqué.
     */
    public function test_aids_for_the_validator(): void {
        global $DB, $PAGE;

        $this->proposal($this->agent, proposals::P1, ['start' => '2025-11-03', 'end' => '2025-11-30', 'days' => 28,
            'planned' => 12.5, 'weekly' => 24.0]);
        $ref = (string) $DB->get_field('ose_verif_line', 'ref', ['agentid' => $this->agent->id], MUST_EXIST);
        $p3 = $this->proposal($this->agent, proposals::P3, ['refs' => [$ref], 'hours' => 4.0, 'from' => 'TC', 'to' => 'TC été']);

        $found = arbitration_aid::proposals((int) $this->campaign->id, (int) $this->agent->id);
        $this->assertSame([proposals::P1, proposals::P3], array_values(array_column($found, 'kind')));
        $this->assertSame(
            [vocabulary::ARBITRATION_LEAVE, vocabulary::ARBITRATION_CONVERT],
            array_values(array_column($found, 'arbitrationtype'))
        );
        // Le repère P3 désigne les lignes à convertir ; la valeur, elle, reste à saisir.
        $lineid = (int) $DB->get_field('ose_verif_line', 'id', ['agentid' => $this->agent->id, 'ref' => $ref]);
        $this->assertSame([$lineid], arbitration_aid::proposal_lines((int) $this->campaign->id, (int) $this->agent->id, $p3));
        $this->assertSame(0, $DB->count_records('ose_arbitration'));

        $situation = arbitration_aid::situation($this->campaign, $this->agent);
        $this->assertSame('Hébrard Claire', $situation['name']);
        $this->assertSame('28', $situation['leavedays']);
        $this->assertSame('2025-11-03', $situation['leavestart']);

        // Jurisprudence : les arbitrages des autres agents, jamais ceux de l'agent ni les annulés.
        // Un seul eqTD de congé en vigueur par agent : l'erreur est annulée avant la bonne saisie.
        $revoked = $this->leave($this->other, '6', 'Erreur de saisie');
        arbitration_manager::revoke($this->campaign, (int) $revoked->id, 'Doublon', (int) get_admin()->id);
        $this->leave($this->other, '24', 'Congé de maladie de quatre semaines');
        $mine = $this->leave($this->agent, '12');
        $precedents = arbitration_aid::precedents((int) $this->campaign->id, (int) $this->agent->id);
        $this->assertSame(['Congé de maladie de quatre semaines'], array_values(array_column($precedents, 'reason')));
        $this->assertNotContains((int) $mine->id, array_map('intval', array_keys($precedents)));

        // Le rendu donne le lien d'arbitrage depuis chaque repère, et le figé n'en donne aucun.
        $PAGE->set_url('/mod/ose/arbitration_edit.php');
        $output = $PAGE->get_renderer('core');
        $aids = arbitration_aid::snapshot(verification_manager::tools((int) $this->campaign->id), $this->campaign, $this->agent);
        $live = (new output\arbitration_aids(
            $aids,
            false,
            $precedents,
            new \moodle_url('/mod/ose/arbitration_edit.php'),
            array_keys($found)
        ))->export_for_template($output);
        $this->assertTrue($live['proposals'][0]['hasaction']);
        $this->assertStringContainsString('proposalid=' . array_keys($found)[0], $live['proposals'][0]['actionurl']);
        $frozen = (new output\arbitration_aids($aids, true))->export_for_template($output);
        $this->assertFalse($frozen['proposals'][0]['hasaction']);
        $this->assertFalse($frozen['hasprecedents']);
    }

    /**
     * Les aides sont figées avec l'arbitrage, qui est scellé et chaîné au précédent ; une
     * modification hors du module se voit, à l'arbitrage modifié ou au suivant.
     */
    public function test_seal_chain_detects_tampering(): void {
        global $DB;

        $this->proposal($this->agent, proposals::P1, ['start' => '2025-11-03', 'end' => '2025-11-30', 'days' => 28,
            'planned' => 12.5, 'weekly' => 24.0]);
        $first = $this->leave($this->agent, '24');
        $second = $this->leave($this->other, '6');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first->seal);
        $aids = json_decode($first->aids, true);
        $this->assertSame('Hébrard Claire', $aids['situation']['name']);
        $this->assertSame(proposals::P1, $aids['proposals'][0]['kind']);
        $this->assertNotSame('', $aids['configversion']);
        $this->assertSame($first->seal, arbitration_evidence::previous_seal((int) $this->campaign->id, (int) $second->id));
        $this->assertSame(arbitration_evidence::INTACT, arbitration_evidence::check($first));
        $this->assertSame(
            [(int) $first->id => arbitration_evidence::INTACT, (int) $second->id => arbitration_evidence::INTACT],
            arbitration_evidence::check_campaign((int) $this->campaign->id)
        );

        // Une annulation ne touche pas au contenu scellé.
        arbitration_manager::revoke($this->campaign, (int) $first->id, 'Certificat illisible', (int) get_admin()->id);
        $this->assertSame(arbitration_evidence::INTACT, arbitration_evidence::check(
            $DB->get_record('ose_arbitration', ['id' => $first->id])
        ));

        // Un motif réécrit en base : l'arbitrage est altéré.
        $DB->set_field('ose_arbitration', 'reason', 'Autre motif', ['id' => $first->id]);
        $tampered = $DB->get_record('ose_arbitration', ['id' => $first->id]);
        $this->assertSame(arbitration_evidence::ALTERED, arbitration_evidence::check($tampered));

        // Son sceau recalculé pour masquer la réécriture : le sceau de son annulation, qui reprend
        // l'ancien sceau, ne correspond plus, et le suivant rompt la chaîne.
        $DB->set_field('ose_arbitration', 'seal', arbitration_evidence::compute_seal('', $tampered), ['id' => $first->id]);
        $states = arbitration_evidence::check_campaign((int) $this->campaign->id);
        $this->assertSame(arbitration_evidence::ALTERED, $states[(int) $first->id]);
        $this->assertSame(arbitration_evidence::ALTERED, $states[(int) $second->id]);

        // Un arbitrage enregistré avant le scellement reste lisible, signalé comme tel.
        $DB->set_field('ose_arbitration', 'seal', '', ['id' => $first->id]);
        $this->assertSame(arbitration_evidence::UNSEALED, arbitration_evidence::check(
            $DB->get_record('ose_arbitration', ['id' => $first->id])
        ));
    }

    /**
     * Garde-fous des arbitrages (audit G3, G5, G7) : un seul eqTD de congé en vigueur par agent ;
     * une annulation ne se rejoue pas ; l'annulation est scellée, et un motif d'annulation réécrit
     * en base se voit.
     */
    public function test_leave_revocation_and_revocation_seal(): void {
        global $DB;

        $first = $this->leave($this->agent, '12');
        $this->assertSame(2, (int) $first->sealversion);
        $this->assertSame('', (string) $first->revokeseal);
        try {
            $this->leave($this->agent, '18');
            $this->fail('Un second eqTD de congé en vigueur est refusé.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:leaveactive', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records('ose_arbitration', ['agentid' => $this->agent->id]));

        arbitration_manager::revoke($this->campaign, (int) $first->id, 'Certificat illisible', (int) get_admin()->id);
        try {
            arbitration_manager::revoke($this->campaign, (int) $first->id, 'Encore', (int) get_admin()->id);
            $this->fail('Une annulation ne se rejoue pas.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:statechanged', $e->errorcode);
        }
        $revoked = $DB->get_record('ose_arbitration', ['id' => $first->id]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $revoked->revokeseal);
        $this->assertSame(arbitration_evidence::INTACT, arbitration_evidence::check($revoked));

        // Annulé, le congé peut être saisi de nouveau.
        $second = $this->leave($this->agent, '18', 'Certificat rectifié');
        $this->assertSame(0, (int) $second->revoked);

        // Le motif d'annulation réécrit : l'arbitrage est altéré, sans toucher à son contenu.
        $DB->set_field('ose_arbitration', 'revokereason', 'Autre motif', ['id' => $first->id]);
        $this->assertSame(arbitration_evidence::ALTERED, arbitration_evidence::check(
            $DB->get_record('ose_arbitration', ['id' => $first->id])
        ));
        // Une annulation sans son sceau sur un arbitrage récent l'est aussi.
        $DB->set_field('ose_arbitration', 'revokereason', 'Certificat illisible', ['id' => $first->id]);
        $DB->set_field('ose_arbitration', 'revokeseal', '', ['id' => $first->id]);
        $this->assertSame(arbitration_evidence::ALTERED, arbitration_evidence::check(
            $DB->get_record('ose_arbitration', ['id' => $first->id])
        ));
    }

    /**
     * Les pièces s'ajoutent sans jamais en remplacer une autre ; chaque fichier garde son empreinte,
     * et un fichier changé ou disparu se voit.
     */
    public function test_pieces_are_kept_and_checked(): void {
        global $DB;

        $arbitration = $this->leave($this->agent, '24');
        $count = arbitration_evidence::attach($this->context, $this->campaign, $arbitration, $this->draft(
            'certificat.pdf',
            'certificat médical'
        ), 'Certificat d\'arrêt', (int) get_admin()->id);
        $this->assertSame(1, $count);
        // Même nom : la nouvelle pièce est renommée, la première reste.
        arbitration_evidence::attach($this->context, $this->campaign, $arbitration, $this->draft(
            'certificat.pdf',
            'prolongation'
        ), 'Prolongation', (int) get_admin()->id);

        $pieces = array_values(arbitration_evidence::pieces((int) $arbitration->id));
        $this->assertSame(['certificat.pdf', 'certificat (2).pdf'], array_column($pieces, 'filename'));
        $this->assertSame(hash('sha256', 'certificat médical'), $pieces[0]->sha256);
        $this->assertSame(
            arbitration_evidence::compute_chain($arbitration->seal, $pieces[0]->chain, $pieces[1]),
            $pieces[1]->chain
        );
        $states = arbitration_evidence::check_pieces(
            $this->context,
            $arbitration,
            arbitration_evidence::pieces((int) $arbitration->id)
        );
        $this->assertSame([arbitration_evidence::INTACT, arbitration_evidence::INTACT], array_values($states));
        $logged = ['action' => 'verif_arbitration_evidence', 'objectid' => $arbitration->id];
        $this->assertTrue($DB->record_exists('ose_log', $logged));

        // Le contenu d'un fichier remplacé hors du module : la pièce est altérée.
        $file = arbitration_evidence::file($this->context, $pieces[0]);
        $record = ['contextid' => $file->get_contextid(), 'component' => 'mod_ose', 'filearea' => arbitration_evidence::AREA,
            'itemid' => $file->get_itemid(), 'filepath' => '/', 'filename' => $file->get_filename()];
        $file->delete();
        get_file_storage()->create_file_from_string($record, 'faux certificat');
        // Le second fichier disparu : la pièce est signalée manquante.
        arbitration_evidence::file($this->context, $pieces[1])->delete();
        $states = arbitration_evidence::check_pieces(
            $this->context,
            $arbitration,
            arbitration_evidence::pieces((int) $arbitration->id)
        );
        $this->assertSame([arbitration_evidence::ALTERED, arbitration_evidence::MISSING], array_values($states));
    }

    /**
     * Une campagne clôturée est en lecture seule : plus aucune pièce ne s'ajoute.
     */
    public function test_no_piece_after_closing(): void {
        global $DB;

        $arbitration = $this->leave($this->agent, '24');
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_CLOTUREE, ['id' => $this->campaign->id]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->expectException(\moodle_exception::class);
        $draft = $this->draft('a.pdf', 'x');
        arbitration_evidence::attach($this->context, $campaign, $arbitration, $draft, '', (int) get_admin()->id);
    }

    /**
     * Le dossier de preuve est une archive autonome : récapitulatif, manifeste des empreintes et
     * pièces.
     */
    public function test_dossier_archive(): void {
        $arbitration = $this->leave($this->agent, '24');
        arbitration_evidence::attach($this->context, $this->campaign, $arbitration, $this->draft(
            'certificat.pdf',
            'certificat médical'
        ), 'Certificat', (int) get_admin()->id);

        $summary = '<html><body>Récapitulatif</body></html>';
        $path = arbitration_evidence::dossier($this->context, $this->campaign, $arbitration, $summary);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $this->assertSame('certificat médical', $zip->getFromName('pieces/certificat.pdf'));
        $this->assertStringContainsString('Récapitulatif', $zip->getFromName('recapitulatif.html'));
        $manifest = json_decode($zip->getFromName('manifeste.json'), true);
        $zip->close();
        $this->assertSame($arbitration->seal, $manifest['seal']);
        $this->assertSame(arbitration_evidence::INTACT, $manifest['state']);
        $this->assertSame(hash('sha256', 'certificat médical'), $manifest['pieces'][0]['sha256']);
        // Le manifeste suffit à recalculer le sceau hors de Moodle.
        $this->assertSame($arbitration->seal, hash('sha256', $manifest['previousseal'] . "\n"
            . json_encode($manifest['sealed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }

    /**
     * Une sauvegarde restaurée ailleurs se vérifie comme l'original : sceaux, pièces et fichiers.
     */
    public function test_backup_restore_keeps_the_evidence(): void {
        global $DB, $USER, $CFG;

        $first = $this->leave($this->agent, '24');
        $this->leave($this->other, '6');
        arbitration_evidence::attach(
            $this->context,
            $this->campaign,
            $first,
            $this->draft('certificat.pdf', 'certificat'),
            'Certificat',
            (int) get_admin()->id
        );

        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $CFG->keeptempdirectoriesonbackup = true;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        $newcourseid = \restore_dbops::create_new_course('Copie', 'copie', $this->course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value(true);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $cm = get_coursemodules_in_course('ose', $newcourseid);
        $cm = reset($cm);
        $campaign = $DB->get_record('ose_campaign', ['oseid' => $cm->instance], '*', MUST_EXIST);
        $states = arbitration_evidence::check_campaign((int) $campaign->id);
        $this->assertSame([arbitration_evidence::INTACT, arbitration_evidence::INTACT], array_values($states));
        // La restauration rescelle la chaîne (les identifiants ont changé) : l'arbitrage se retrouve
        // par son rang, sous un nouveau sceau.
        $restoredall = $DB->get_records('ose_arbitration', ['campaignid' => $campaign->id], 'id');
        $restored = reset($restoredall);
        $this->assertSame($first->reason, $restored->reason);
        $this->assertNotSame($first->seal, $restored->seal);
        $pieces = arbitration_evidence::pieces((int) $restored->id);
        $this->assertCount(1, $pieces);
        $this->assertSame(
            [arbitration_evidence::INTACT],
            array_values(arbitration_evidence::check_pieces(\context_module::instance($cm->id), $restored, $pieces))
        );
    }
}
