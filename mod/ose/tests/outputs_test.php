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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/ose/lib.php');

use mod_ose\local\calc\decimal;
use mod_ose\local\campaign_manager;
use mod_ose\local\output\claim_manager;
use mod_ose\local\output\cneca;
use mod_ose\local\output\cneca_export;
use mod_ose\local\output\dashboard;
use mod_ose\local\output\export_manager;
use mod_ose\local\output\individual;
use mod_ose\local\output\individual_view;
use mod_ose\local\output\vocabulary;
use mod_ose\local\verification\verification_manager;

/**
 * Sorties : tableau CNECA (ventilation, édition, vérification, correction), OSE individuel
 * (accès, PDF fidèle à la page, mise à disposition, réclamations), exports groupés et tableaux
 * de bord.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\output\cneca
 * @covers    \mod_ose\local\output\cneca_export
 * @covers    \mod_ose\local\output\individual
 * @covers    \mod_ose\local\output\individual_view
 * @covers    \mod_ose\local\output\claim_manager
 * @covers    \mod_ose\local\output\export_manager
 * @covers    \mod_ose\local\output\dashboard
 * @covers    \mod_ose\pdf\ose_pdf
 * @covers    \mod_ose\pdf\cneca_pdf
 * @covers    \mod_ose\task\publish_individuals
 */
final class outputs_test extends \advanced_testcase {
    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Cours. */
    private $course;

    /** @var \stdClass Instance. */
    private $ose;

    /** @var \context_module Contexte. */
    private $context;

    /** @var \stdClass Campagne. */
    private $campaign;

    /**
     * Campagne au préréglage 2025-2026, validée.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $this->course]);
        $this->context = \context_module::instance($this->ose->cmid);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($this->ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
    }

    /**
     * Ligne de cours.
     *
     * @param string $type Type d'heure.
     * @param string $cursus Cursus.
     * @param float $hours Heures.
     * @return array
     */
    private static function course(string $type, string $cursus, float $hours = 10): array {
        return ['cursus' => $cursus, 'module' => 'M-' . $type, 'intitule' => 'Cours ' . $type, 'date' => '2025-10-01',
            'heures' => (string) $hours, 'type_heure' => $type, 'contexte' => "Heures de l'établissement ou d'une formation"
            . " co-accréditée", 'heures_deplacement' => '0', 'realise' => 'Oui', 'previsionnel' => '', 'commentaire' => ''];
    }

    /**
     * Ligne d'encadrement.
     *
     * @param string $type Type d'encadrement.
     * @return array
     */
    private static function supervision(string $type): array {
        return ['type_encadrement' => $type, 'etudiant' => 'Étudiant', 'titre' => 'Titre', 'date' => '2025-11-01',
            'nombre' => '1', 'realise' => 'Oui', 'previsionnel' => '', 'commentaire' => ''];
    }

    /**
     * Agent fictif couvrant chaque ligne et chaque colonne du tableau CNECA.
     *
     * @param array $record Champs de l'agent.
     * @return array [agent, lignes attendues : identifiant de la ligne en vérification => [ligne, colonne]].
     */
    private function cneca_agent(array $record = []): array {
        $agent = $this->generator->create_agent($this->campaign, $record);
        $cases = [
            ['enseignement', self::course('CM', 'Licence Pro'), 'ssp', 'cours', 'licence'],
            ['enseignement', self::course('TD', 'Master RAPC'), 'ssp', 'td_tp', 'master'],
            ['enseignement', self::course('TC', 'Cursus vétérinaire'), 'ssp', 'tc', 'master'],
            ['enseignement', self::course('CM', 'Cursus vétérinaire', 4), 'fc', 'cours', 'fc_remuneree'],
            ['enseignement', self::course('TP', 'Cursus vétérinaire', 6), 'ssp', 'td_tp', 'master'],
            ['visites', ['cursus' => 'IUT', 'module' => 'V', 'intitule' => 'Visite', 'date' => '2025-11-02',
                'demi_journees' => '2', 'realise' => 'Oui', 'previsionnel' => '', 'commentaire' => ''], 'ssp',
                'organisation_visites', 'licence'],
            ['visites', ['cursus' => 'Master RAPC', 'module' => 'V2', 'intitule' => 'Voyage', 'date' => '2025-11-03',
                'demi_journees' => '1', 'realise' => 'Oui', 'previsionnel' => '', 'commentaire' => ''], 'ssp',
                'organisation_visites', 'master'],
            ['innovation', ['type_innovation' => 'Conception de ressources numériques', 'intitule' => 'Innovation',
                'heures' => '10', 'realise' => 'Oui', 'previsionnel' => '', 'commentaire' => ''], 'ssp', 'innovations', 'master'],
            ['coordination', ['module' => 'Coord', 'annee' => 'A1', 'semestre' => 'S1', 'heures_etudiantes' => '100',
                'nb_enseignants' => '2', 'enseignant_exterieur' => 'Non', 'charge_edt' => 'Non', 'realise' => 'Oui',
                'previsionnel' => '', 'commentaire' => ''], 'ssp', 'coordination_module', 'master'],
            ['reunions', ['instance' => 'Conseil', 'date' => '2025-12-01', 'lieu' => 'Agro', 'heures' => '3',
                'statut_reunion' => 'Elu (titulaire ou suppléant)', 'heures_deplacement' => '0', 'presence' => 'Oui',
                'previsionnel' => '', 'commentaire' => ''], 'ssp', 'reunions_cneca', 'master'],
            ['missions', ['mission' => 'Mission', 'eqtd' => '12', 'renouveler' => 'Non', 'commentaire' => ''], 'ssp',
                'missions_cneca', 'master'],
        ];
        $encadrement = [
            'stages' => 'Stage pré-optionnel A2 cursus ingénieur',
            'memoires_theses' => "Directeur de thèse ou 1er assesseur de thèse d'exercice vétérinaire",
            'travaux_biblio' => 'Travaux de synthèse bibliographique',
            'travaux_non_biblio' => 'Projet collectif avec grande autonomie des étudiants',
            'tutorats' => 'Enseignant référent',
            'residents_desv' => "Encadrement individuel d'un résident ou d'un étudiant en DESV",
            'orientation' => "Activités d'orientation active et professionnelle",
            'jurys' => 'Jury licence',
        ];
        $columns = ['residents_desv' => 'doctorat', 'jurys' => 'licence'];
        foreach ($encadrement as $row => $type) {
            $cases[] = ['encadrement', self::supervision($type), 'ssp', $row, $columns[$row] ?? 'master'];
        }
        $expected = [];
        foreach ($cases as [$rubric, $data, $circuit, $row, $column]) {
            $line = $this->generator->create_validated_line($this->campaign, $agent, $rubric, $data, $circuit);
            $expected[(int) $line->id] = [$row, $column];
        }
        // Un congé n'entre jamais dans le tableau.
        $this->generator->create_validated_line($this->campaign, $agent, 'missions', ['mission' => 'Congé', 'eqtd' => '20',
            'renouveler' => 'Non', 'commentaire' => ''], 'conge_special');
        $this->generator->validate_agent($this->campaign, $agent);
        return [$agent, $expected];
    }

    /**
     * Chaque ligne et chaque colonne du tableau reçoit ce que le paramétrage lui destine ; les
     * sous-totaux et totaux s'en déduisent ; les congés sont exclus. « Autres heures
     * d'enseignement » et « Accompagnement de visites », qu'aucune condition du préréglage ne
     * remplit, le sont par la correction du validateur.
     */
    public function test_cneca_every_row_and_column(): void {
        [$agent, $expected] = $this->cneca_agent();
        $table = cneca::for_agent($agent);
        $eqtd = [];
        foreach ($table['output']->retained() as $line) {
            $eqtd[$line->id] = $line->eqtd;
            if (isset($expected[$line->id])) {
                $this->assertNotNull($line->eqtd, $line->ref);
                $this->assertFalse($line->eqtd->is_zero(), $line->ref);
            }
        }
        foreach ($expected as $verifid => $place) {
            $this->assertSame($place, array_slice($table['lines'][$verifid], 0, 2), (string) $verifid);
        }
        $this->assertCount(count($expected), $table['lines'], 'Le congé est exclu du tableau.');

        // Correction du validateur : deux lignes vers les lignes que rien d'autre ne remplit.
        $ids = array_keys($expected);
        cneca::fix($this->campaign, $agent, $ids[1], 'autres_enseignement', 'master', 'TD hors maquette', 2);
        cneca::fix($this->campaign, $agent, $ids[6], 'accompagnement_visites', 'licence', 'Accompagnement', 2);
        $expected[$ids[1]] = ['autres_enseignement', 'master'];
        $expected[$ids[6]] = ['accompagnement_visites', 'licence'];
        $table = cneca::for_agent($agent);
        $this->assertTrue($table['lines'][$ids[1]][2]);

        // Cellules : somme des lignes qu'on y attend.
        $cells = [];
        foreach ($expected as $verifid => [$row, $column]) {
            $cells[$row][$column] = ($cells[$row][$column] ?? decimal::zero())->add($eqtd[$verifid]);
        }
        $grand = decimal::zero();
        foreach ($table['rows'] as $row => [$label, $axis]) {
            if ($axis !== vocabulary::AXIS_ROW) {
                continue;
            }
            foreach ($table['columns'] as $column => $columnlabel) {
                if ($column === vocabulary::CNECA_TOTAL) {
                    continue;
                }
                $want = $cells[$row][$column] ?? decimal::zero();
                $this->assertSame(0, $want->cmp($table['cells'][$row][$column]), "$row|$column");
                $grand = $grand->add($want);
            }
            if ($row !== vocabulary::CNECA_UNCLASSIFIED) {
                $this->assertFalse($table['cells'][$row][vocabulary::CNECA_TOTAL]->is_zero(), "Ligne $row vide");
            }
        }
        foreach (['licence', 'master', 'doctorat', 'fc_remuneree'] as $column) {
            $this->assertFalse($table['cells'][vocabulary::CNECA_TOTAL][$column]->is_zero(), "Colonne $column vide");
        }
        $this->assertTrue($table['cells'][vocabulary::CNECA_UNCLASSIFIED][vocabulary::CNECA_TOTAL]->is_zero());
        $this->assertSame(0, $grand->cmp($table['cells'][vocabulary::CNECA_TOTAL][vocabulary::CNECA_TOTAL]));
        $subtotal = decimal::zero();
        foreach (['cours', 'td_tp', 'tc', 'autres_enseignement'] as $row) {
            $subtotal = $subtotal->add($table['cells'][$row][vocabulary::CNECA_TOTAL]);
        }
        $this->assertSame(0, $subtotal->cmp($table['cells']['sous_total_enseignement'][vocabulary::CNECA_TOTAL]));

        // Impression : une décimale, « – » pour zéro.
        $this->assertSame('–', cneca::format(decimal::zero()));
        $this->assertSame('12,5', str_replace('.', ',', cneca::format(decimal::of('12.46'))));
    }

    /**
     * Une ligne qu'aucune condition ne place va en « Non classé » ; la correction du validateur
     * est tracée et remplace la précédente ; une ligne inconnue du tableau est refusée.
     */
    public function test_cneca_unclassified_and_fix(): void {
        global $DB;

        $content = $this->generator->config_fixture('preset:2025-2026');
        foreach ($content['cneca'] as &$item) {
            if ($item['id'] === 'missions_cneca') {
                $item['formula'] = 'FAUX';
            }
        }
        unset($item);
        $this->generator->create_config($this->campaign, $content);
        $agent = $this->generator->create_agent($this->campaign);
        $line = $this->generator->create_validated_line($this->campaign, $agent, 'missions', ['mission' => 'M', 'eqtd' => '7',
            'renouveler' => 'Non', 'commentaire' => ''], 'ssp');
        $this->generator->validate_agent($this->campaign, $agent);
        $table = cneca::for_agent($agent);
        $this->assertSame(vocabulary::CNECA_UNCLASSIFIED, $table['lines'][$line->id][0]);
        $this->assertSame('7.0', $table['cells'][vocabulary::CNECA_UNCLASSIFIED]['master']->round(1)->to_string(1));

        cneca::fix($this->campaign, $agent, (int) $line->id, 'cours', 'licence', 'Premier motif', 2);
        cneca::fix($this->campaign, $agent, (int) $line->id, 'missions_cneca', 'master', 'Second motif', 2);
        $this->assertSame(1, $DB->count_records('ose_cneca_fix', ['verifid' => $line->id, 'revoked' => 0]));
        $this->assertSame(2, $DB->count_records('ose_log', ['action' => 'cneca_fixed', 'objectid' => $agent->id]));
        $table = cneca::for_agent($agent);
        $this->assertSame(['missions_cneca', 'master', true], $table['lines'][$line->id]);
        $this->assertTrue($table['cells'][vocabulary::CNECA_UNCLASSIFIED][vocabulary::CNECA_TOTAL]->is_zero());

        $places = [['total', 'master'], ['cours', 'total'], ['sous_total_enseignement', 'master'], ['inconnue', 'master']];
        foreach ($places as $place) {
            try {
                cneca::fix($this->campaign, $agent, (int) $line->id, $place[0], $place[1], 'Motif', 2);
                $this->fail(implode('|', $place));
            } catch (\moodle_exception $e) {
                $this->assertSame('error:cnecaplace', $e->errorcode);
            }
        }
        $this->expectException(\moodle_exception::class);
        cneca::fix($this->campaign, $agent, (int) $line->id, 'cours', 'master', ' ', 2);
    }

    /**
     * La vérification d'un tableau édité : rien pour un code inconnu ou malformé ; nom,
     * campagne, date et conformité pour un code connu ; « modifié » dès que les chiffres
     * changent. Le PDF édité est conservé et porte les chiffres du tableau.
     */
    public function test_cneca_issue_and_check(): void {
        global $DB;

        [$agent] = $this->cneca_agent(['lastname' => 'Durand', 'firstname' => 'Alice']);
        $edition = cneca::issue($this->campaign, $agent, 2);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $edition->token);
        $filename = cneca::filename($this->campaign, $agent);
        $file = get_file_storage()->get_file($this->context->id, 'mod_ose', cneca::AREA, $edition->id, '/', $filename);
        $this->assertNotFalse($file);
        $this->assertStringStartsWith('%PDF', $file->get_content());
        // Le tableau conforme, toutes lignes remplies, tient sur une page, code de vérification compris.
        $issued = new \mod_ose\pdf\cneca_pdf($this->campaign, $agent, cneca::for_agent($agent), $edition);
        $issued->ensure_built();
        $this->assertSame(1, $issued->getNumPages());

        $this->assertNull(cneca::check(''));
        $this->assertNull(cneca::check('nimportequoi'));
        $this->assertNull(cneca::check(str_repeat('0', 32)));
        $this->assertNull(cneca::check("' OR 1=1 --"));
        $check = cneca::check(strtoupper($edition->token));
        $this->assertSame(['name', 'campaign', 'timecreated', 'conform'], array_keys((array) $check));
        $this->assertSame('Alice Durand', $check->name);
        $this->assertSame($this->campaign->label, $check->campaign);
        $this->assertTrue($check->conform);

        // Mêmes chiffres, même édition : éditer de nouveau ne met pas un second code en circulation.
        $again = cneca::issue($this->campaign, $agent, 2);
        $this->assertEquals($edition->id, $again->id);
        $this->assertSame($edition->token, $again->token);
        $this->assertSame(1, $DB->count_records('ose_cneca_edition', ['agentid' => $agent->id]));

        // Une ligne validée de plus : les chiffres ne sont plus ceux de l'édition.
        $DB->set_field('ose_verif_agent', 'state', 'pending', ['agentid' => $agent->id]);
        $this->generator->create_validated_line($this->campaign, $agent, 'missions', ['mission' => 'Ajout', 'eqtd' => '3',
            'renouveler' => 'Non', 'commentaire' => ''], 'ssp');
        $this->generator->validate_agent($this->campaign, $agent);
        $this->assertFalse(cneca::check($edition->token)->conform);
        // Les nouveaux chiffres font une nouvelle édition, avec un autre code.
        $second = cneca::issue($this->campaign, $agent, 2);
        $this->assertNotSame($edition->token, $second->token);
        $this->assertTrue(cneca::check($second->token)->conform);

        // Le PDF dit ce que dit la page.
        $table = cneca::for_agent($agent);
        $pdf = new \mod_ose\pdf\cneca_pdf($this->campaign, $agent, $table);
        $pdf->ensure_built();
        $template = $this->template_values($table);
        $this->assertNotEmpty($template);
        foreach ($template as $key => $value) {
            $this->assertSame($value, $pdf->figures[$key] ?? null, $key);
        }
    }

    /**
     * L'OSE individuel : l'agent ne lit le sien qu'une fois mis à disposition, jamais celui d'un
     * autre ; même règle pour les tableaux CNECA édités, par l'adresse directe des fichiers ;
     * les exports restent réservés à qui peut exporter.
     */
    public function test_access(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        foreach ([$user, $other] as $person) {
            $this->getDataGenerator()->enrol_user($person->id, $this->course->id, 'student');
        }
        [$mine] = $this->cneca_agent(['userid' => $user->id]);
        [$theirs] = $this->cneca_agent(['userid' => $other->id]);
        $editions = [cneca::issue($this->campaign, $mine, 2), cneca::issue($this->campaign, $theirs, 2)];
        $export = export_manager::request($this->campaign, export_manager::KIND_CNECA, 0, 2);
        $this->assertSame(export_manager::STATE_DONE, $export->state);

        $cm = get_coursemodule_from_instance('ose', $this->ose->id);
        $serve = function (string $area, int $itemid, string $filename) use ($cm) {
            return ose_pluginfile($this->course, $cm, $this->context, $area, [$itemid, $filename], true);
        };
        $this->assertFalse(individual::can_view($this->context, $mine, (int) $user->id), 'Pas encore mis à disposition.');
        $this->setUser($user);
        $this->assertFalse($serve(cneca::AREA, (int) $editions[0]->id, cneca::filename($this->campaign, $mine)));

        individual::publish($this->campaign, [$mine, $theirs], 2);
        $this->assertTrue(individual::can_view($this->context, $mine, (int) $user->id));
        $this->assertFalse(individual::can_view($this->context, $theirs, (int) $user->id));
        $this->assertFalse($serve(cneca::AREA, (int) $editions[1]->id, cneca::filename($this->campaign, $theirs)));
        // Le numéro d'une édition d'autrui ne se contourne pas par le nom du fichier.
        $this->assertFalse($serve(cneca::AREA, (int) $editions[1]->id, cneca::filename($this->campaign, $mine)));
        $this->assertFalse($serve(export_manager::AREA, (int) $export->id, $export->filename));

        // Le validateur et le responsable du département lisent ceux qu'ils suivent.
        $this->setAdminUser();
        $this->assertTrue(individual::can_view($this->context, $theirs, 2));
        $dept = $this->generator->create_dept($this->campaign);
        $DB->set_field('ose_agent', 'deptid', $dept->id, ['id' => $theirs->id]);
        $theirs = $DB->get_record('ose_agent', ['id' => $theirs->id]);
        $this->generator->create_dept_head($dept, (int) $user->id);
        $this->assertTrue(individual::can_view($this->context, $theirs, (int) $user->id));
    }

    /**
     * Le responsable de département lit l'OSE d'un collègue après lui, sans ses congés ni les
     * motifs des arbitrages, et n'en édite pas le tableau conforme ; son tableau de bord ne
     * montre pas la charge « congés ».
     */
    public function test_department_head_reads_less(): void {
        global $DB;

        $head = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($head->id, $this->course->id, 'student');
        $dept = $this->generator->create_dept($this->campaign);
        [$agent] = $this->cneca_agent(['deptid' => $dept->id]);
        $this->generator->create_dept_head($dept, (int) $head->id);
        $DB->insert_record('ose_arbitration', (object) ['campaignid' => $this->campaign->id, 'agentid' => $agent->id,
            'type' => \mod_ose\local\verification\vocabulary::ARBITRATION_LEAVE, 'ref' => 'ARB-1', 'rubric' => 'missions',
            'eqtd' => 6, 'circuit' => 'conge_special', 'reason' => 'Arrêt maladie', 'model' => 0, 'userid' => 2,
            'timecreated' => time(), 'revoked' => 0, 'revokedby' => 0, 'timerevoked' => 0]);
        $DB->insert_record('ose_arbitration', (object) ['campaignid' => $this->campaign->id, 'agentid' => $agent->id,
            'type' => \mod_ose\local\verification\vocabulary::ARBITRATION_MANUAL, 'ref' => 'ARB-2', 'rubric' => 'missions',
            'eqtd' => 2, 'circuit' => 'ssp', 'reason' => 'Situation familiale', 'model' => 0, 'userid' => 2,
            'timecreated' => time(), 'revoked' => 0, 'revokedby' => 0, 'timerevoked' => 0]);

        $this->assertFalse(individual::can_view($this->context, $agent, (int) $head->id), 'Pas avant l\'agent.');
        individual::publish($this->campaign, [$agent], 2);
        $this->assertTrue(individual::can_view($this->context, $agent, (int) $head->id));
        $this->assertFalse(cneca::can_issue($this->context, $agent, (int) $head->id));
        $this->assertTrue(cneca::can_issue($this->context, $agent, 2));
        $this->assertFalse(\mod_ose\local\agent_manager::can_view_sensitive($this->context, $agent, (int) $head->id));

        $full = individual_view::build($this->campaign, $agent);
        $partial = individual_view::build($this->campaign, $agent, false);
        $text = static function (\stdClass $view): string {
            return json_encode([$view->activities, $view->arbitrations, $view->breakdowns], JSON_UNESCAPED_UNICODE);
        };
        $this->assertStringContainsString('Congé', $text($full));
        $this->assertStringContainsString('Arrêt maladie', $text($full));
        $this->assertStringNotContainsString('Congé', $text($partial));
        $this->assertStringNotContainsString('Arrêt maladie', $text($partial));
        $this->assertStringNotContainsString('Situation familiale', $text($partial));
        $this->assertCount(2, $full->arbitrations);
        $this->assertCount(1, $partial->arbitrations, 'L\'arbitrage ordinaire reste, sans son motif.');

        $sensitive = dashboard::department($this->campaign, (int) $dept->id)['agents'][0];
        $row = dashboard::department($this->campaign, (int) $dept->id, false)['agents'][0];
        $this->assertArrayNotHasKey('leave', $row->charges);
        $this->assertFalse($sensitive->charges['leave']->is_zero());
        $charges = decimal::zero();
        foreach ($row->charges as $value) {
            $charges = $charges->add($value);
        }
        $this->assertSame(
            $sensitive->retained->sub($sensitive->charges['leave'])->to_string(4),
            $charges->to_string(4)
        );
    }

    /**
     * Un export resté « en cours » au-delà du délai (processus mort sans pouvoir noter son échec)
     * est affiché en échec ; un export récent, ou terminé, n'est pas touché.
     */
    public function test_stale_export_is_failed(): void {
        global $DB;

        $now = time();
        $record = ['campaignid' => $this->campaign->id, 'kind' => export_manager::KIND_BILAN, 'deptid' => 0,
            'state' => export_manager::STATE_RUNNING, 'filename' => '', 'filesize' => 0, 'agents' => 0, 'userid' => 2,
            'timefinished' => 0, 'error' => null];
        $stale = $DB->insert_record('ose_export', (object) ($record + ['timecreated' => $now - export_manager::STALE_AFTER - 60]));
        $recent = $DB->insert_record('ose_export', (object) ($record + ['timecreated' => $now - 60]));
        $done = $DB->insert_record('ose_export', (object) (['state' => export_manager::STATE_DONE]
            + $record + ['timecreated' => $now - 2 * export_manager::STALE_AFTER]));

        $list = export_manager::list((int) $this->campaign->id);
        $this->assertSame(export_manager::STATE_FAILED, $list[$stale]->state);
        $this->assertSame(get_string('exportstale', 'mod_ose'), $list[$stale]->error);
        $this->assertSame(export_manager::STATE_RUNNING, $list[$recent]->state);
        $this->assertSame(export_manager::STATE_DONE, $list[$done]->state);
    }

    /**
     * Le PDF de l'OSE individuel imprime les chiffres de la page : indicateurs, barre et calcul.
     */
    public function test_individual_pdf_matches_page(): void {
        [$agent] = $this->cneca_agent();
        $view = individual_view::build($this->campaign, $agent);
        $figures = individual_view::figures($view);
        $this->assertArrayHasKey('card:topay', $figures);
        $this->assertArrayHasKey('bar:covered', $figures);
        $pdf = new \mod_ose\pdf\ose_pdf($view);
        $pdf->ensure_built();
        foreach ($figures as $key => $value) {
            $this->assertSame($value, $pdf->figures[$key] ?? null, $key);
        }
        $this->assertStringStartsWith('%PDF', $pdf->render_string());
        $this->assertNotEmpty($view->cneca);
    }

    /**
     * Délai d'appel : appel déposé par le gestionnaire pour le compte de l'agent, rejet, un seul
     * appel par mise à disposition, prolongation tant que le délai court ; délai échu : OSE
     * définitif, plus d'appel, de réouverture ni de republication ; clôture alors permise.
     */
    public function test_appeal_period_and_final(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        [$agent] = $this->cneca_agent(['userid' => $user->id]);
        $campaignid = (int) $this->campaign->id;
        $this->assertSame(claim_manager::STATUS_UNPUBLISHED, claim_manager::status($agent));
        $this->assertSame(1, individual::publish($this->campaign, [$agent], 2));
        $published = individual::published($campaignid, (int) $agent->id);
        $this->assertSame((int) $published->timepublished + 60 * DAYSECS, (int) $published->claimdue, 'Délai de 60 jours.');
        $this->assertSame(claim_manager::STATUS_WINDOW, claim_manager::status($agent));
        $this->assertSame(['window' => 1], claim_manager::pending($campaignid));

        // Clôture refusée tant que le délai court.
        try {
            campaign_manager::transition($campaignid, campaign_manager::STATE_VALIDEE, campaign_manager::STATE_CLOTUREE);
            $this->fail('Clôture pendant le délai d\'appel.');
        } catch (\moodle_exception $error) {
            $this->assertSame('error:appealspending', $error->errorcode);
        }

        // Le gestionnaire dépose l'appel reçu par courrier, pour le compte de l'agent.
        $claim = claim_manager::open($this->campaign, $agent, 'Courrier du 3 janvier.', 2, true);
        $this->assertSame(2, (int) $DB->get_field('ose_claim', 'filedby', ['id' => $claim->id]));
        $this->assertSame(claim_manager::STATUS_APPEAL, claim_manager::status($agent));
        $this->assertFalse(claim_manager::can_open($agent));
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'appeal_opened', 'objectid' => $agent->id]));
        // Hors de ce cas, nul ne dépose pour un autre.
        $other = $this->getDataGenerator()->create_user();
        [$second] = $this->cneca_agent(['userid' => $other->id]);
        individual::publish($this->campaign, [$second], 2);
        try {
            claim_manager::open($this->campaign, $second, 'Pour un collègue.', (int) $user->id);
            $this->fail('Appel déposé pour un autre agent.');
        } catch (\moodle_exception $error) {
            $this->assertSame('error:claimclosed', $error->errorcode);
        }

        // Rejet : le délai court encore, mais un seul appel par mise à disposition.
        claim_manager::decide($this->campaign, $DB->get_record('ose_claim', ['id' => $claim->id]), false, 'Non fondé.', 2);
        $this->assertSame(claim_manager::STATUS_WINDOW, claim_manager::status($agent));
        $this->assertFalse(claim_manager::can_open($agent));
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'appeal_decided', 'objectid' => $agent->id]));

        // Prolongation motivée, plus tard seulement.
        $due = (int) $published->claimdue + 10 * DAYSECS;
        claim_manager::extend($this->campaign, $agent, $due, 'Congé de maladie.', 2);
        $this->assertSame($due, (int) individual::published($campaignid, (int) $agent->id)->claimdue);
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'appeal_extended', 'objectid' => $agent->id]));
        try {
            claim_manager::extend($this->campaign, $agent, $due - DAYSECS, 'Erreur.', 2);
            $this->fail('Prolongation vers une date antérieure.');
        } catch (\moodle_exception $error) {
            $this->assertSame('error:appealextend', $error->errorcode);
        }

        // Délai échu : définitif, aucun retour possible.
        $DB->set_field('ose_individual', 'claimdue', time() - 1, ['campaignid' => $campaignid]);
        $this->assertTrue(claim_manager::is_final($agent));
        $this->assertFalse(claim_manager::can_open($agent));
        $this->assertSame(claim_manager::STATUS_FINAL, claim_manager::deadlines($campaignid)[(int) $agent->id]->status);
        foreach (['extend', 'reopen', 'declaration'] as $gesture) {
            try {
                if ($gesture === 'extend') {
                    claim_manager::extend($this->campaign, $agent, time() + DAYSECS, 'Trop tard.', 2);
                } else if ($gesture === 'reopen') {
                    verification_manager::reopen_agent($this->campaign, (int) $agent->id, 'Correction.', 2);
                } else {
                    $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VERIFICATION, ['id' => $campaignid]);
                    try {
                        campaign_manager::reopen_declaration($campaignid, (int) $user->id, time() + DAYSECS, 'Correction.');
                    } finally {
                        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $campaignid]);
                    }
                }
                $this->fail('Retour sur un OSE définitif (' . $gesture . ').');
            } catch (\moodle_exception $error) {
                $this->assertSame('error:individualfinal', $error->errorcode, $gesture);
            }
        }
        // Republication refusée, même si les chiffres ont changé.
        $DB->set_field('ose_individual', 'hash', 'autre', ['campaignid' => $campaignid, 'agentid' => $agent->id]);
        $this->assertSame(0, individual::publish($this->campaign, [$agent, $second], 2));
        $this->assertSame(1, $DB->count_records('ose_individual', ['campaignid' => $campaignid, 'agentid' => $agent->id]));

        // Tout est définitif : la campagne se clôture.
        $this->assertSame([], claim_manager::pending($campaignid));
        $closed = campaign_manager::transition($campaignid, campaign_manager::STATE_VALIDEE, campaign_manager::STATE_CLOTUREE);
        $this->assertSame(campaign_manager::STATE_CLOTUREE, $closed->state);
    }

    /**
     * Fin du délai d'appel : en jours, à défaut en mois, nul : définitif dès la mise à disposition.
     */
    public function test_appeal_due(): void {
        $settings = new \mod_ose\local\prefill\settings((int) $this->campaign->id);
        $now = make_timestamp(2026, 7, 1, 12);
        $this->assertSame($now + 60 * DAYSECS, claim_manager::due($settings, $now));
        $published = (object) ['id' => 1, 'claimdue' => $now];
        $this->assertSame(claim_manager::STATUS_WINDOW, claim_manager::status_of($published, [], $now));
        $this->assertSame(claim_manager::STATUS_FINAL, claim_manager::status_of($published, [], $now + 1));
        $rejected = (object) ['state' => claim_manager::STATE_REJECTED, 'individualid' => 1];
        $this->assertSame(claim_manager::STATUS_FINAL, claim_manager::status_of($published, [$rejected], $now + 1));
        $accepted = (object) ['state' => claim_manager::STATE_ACCEPTED, 'individualid' => 1];
        $this->assertSame(claim_manager::STATUS_REOPENED, claim_manager::status_of($published, [$accepted], $now + 1));
        // Un appel accepté sur une mise à disposition antérieure ne retient plus la nouvelle.
        $accepted->individualid = 0;
        $this->assertSame(claim_manager::STATUS_FINAL, claim_manager::status_of($published, [$accepted], $now + 1));
        // Délai hérité sans date : jamais définitif.
        $this->assertSame(claim_manager::STATUS_WINDOW, claim_manager::status_of(
            (object) ['id' => 1, 'claimdue' => 0],
            [],
            $now
        ));
    }

    /**
     * Mise à disposition : une notification à l'agent et une copie au responsable, une seule
     * fois par version des chiffres ; réclamation : fil, acceptation qui rouvre l'agent.
     */
    public function test_publish_and_claim(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $head = $this->getDataGenerator()->create_user();
        $dept = $this->generator->create_dept($this->campaign);
        $this->generator->create_dept_head($dept, (int) $head->id);
        [$agent] = $this->cneca_agent(['userid' => $user->id, 'deptid' => $dept->id]);

        $this->assertSame(1, individual::publish($this->campaign, individual::publishable((int) $this->campaign->id), 2));
        $this->assertSame(0, individual::publish($this->campaign, [$agent], 2), 'Une seule fois par version.');
        $this->assertSame(1, $DB->count_records('ose_notification', ['type' => 'individual', 'userid' => $user->id]));
        $this->assertSame(1, $DB->count_records('ose_notification', ['type' => 'individualcopy', 'userid' => $head->id]));
        $published = individual::published((int) $this->campaign->id, (int) $agent->id);
        $this->assertGreaterThan(time(), (int) $published->claimdue);

        $this->assertTrue(claim_manager::can_open($agent));
        $claim = claim_manager::open($this->campaign, $agent, 'Il manque une mission.', (int) $user->id);
        $this->assertFalse(claim_manager::can_open($agent), 'Une réclamation à la fois.');
        claim_manager::reply($claim, 2, 'Pouvez-vous préciser ?');
        claim_manager::reply($claim, (int) $user->id, 'Mission du 3 mars.');
        $this->assertCount(3, claim_manager::messages((int) $claim->id));
        claim_manager::decide($this->campaign, $DB->get_record('ose_claim', ['id' => $claim->id]), true, 'Mission ajoutée', 2);
        $this->assertSame(claim_manager::STATE_ACCEPTED, $DB->get_field('ose_claim', 'state', ['id' => $claim->id]));
        $verif = $DB->get_record('ose_verif_agent', ['agentid' => $agent->id]);
        $this->assertNotSame('validated', $verif->state);
        $this->assertStringContainsString('Mission ajoutée', (string) $verif->reopenreason);
        // Appel accepté : l'OSE attend une nouvelle mise à disposition, la clôture aussi.
        $this->assertSame(claim_manager::STATUS_REOPENED, claim_manager::status($agent));
        $this->assertSame(['reopened' => 1], claim_manager::pending((int) $this->campaign->id));

        // Hors délai, plus de réclamation.
        $this->assertFalse(claim_manager::can_open($agent, (int) $published->claimdue + 1));
        // Mise à disposition refusée avant la validation de la campagne.
        $campaign = clone $this->campaign;
        $campaign->state = campaign_manager::STATE_VERIFICATION;
        $this->expectException(\moodle_exception::class);
        individual::publish($campaign, [$agent], 2);
    }

    /**
     * Mise à disposition en tâche de fond : une seule tâche pour deux demandes identiques ; la
     * tâche relancée ne republie rien ; une campagne clôturée entre-temps n'est pas touchée.
     */
    public function test_publish_in_background(): void {
        global $DB;

        $this->redirectMessages();
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        [$agent] = $this->cneca_agent(['userid' => $user->id]);
        \mod_ose\task\publish_individuals::queue($this->campaign, 0, 2);
        \mod_ose\task\publish_individuals::queue($this->campaign, 0, 2);
        $this->assertSame(1, $DB->count_records('task_adhoc', ['classname' => '\\mod_ose\\task\\publish_individuals']));

        ob_start();
        $this->runAdhocTasks(\mod_ose\task\publish_individuals::class);
        ob_end_clean();
        $this->assertNotNull(individual::published((int) $this->campaign->id, (int) $agent->id));
        $this->assertSame(1, $DB->count_records('ose_individual', ['agentid' => $agent->id]));
        $this->assertSame(1, $DB->count_records('ose_notification', ['type' => 'individual', 'userid' => $user->id]));

        // Reprise après une panne : la même tâche ne refait rien.
        \mod_ose\task\publish_individuals::queue($this->campaign, 0, 2);
        ob_start();
        $this->runAdhocTasks(\mod_ose\task\publish_individuals::class);
        ob_end_clean();
        $this->assertSame(1, $DB->count_records('ose_individual', ['agentid' => $agent->id]));

        // Campagne clôturée avant le passage de la tâche : rien n'est publié, rien n'échoue.
        [$other] = $this->cneca_agent();
        \mod_ose\task\publish_individuals::queue($this->campaign, 0, 2);
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_CLOTUREE, ['id' => $this->campaign->id]);
        ob_start();
        $this->runAdhocTasks(\mod_ose\task\publish_individuals::class);
        ob_end_clean();
        $this->assertNull(individual::published((int) $this->campaign->id, (int) $other->id));
        $this->assertSame(0, $DB->count_records('task_adhoc', ['classname' => '\\mod_ose\\task\\publish_individuals']));
    }

    /**
     * Un appel ne se décide qu'une fois, même quand la page envoie un appel lu avant qu'un autre
     * validateur ne le tranche : l'état est relu en base, pas sur l'objet reçu.
     */
    public function test_claim_decided_once(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        [$agent] = $this->cneca_agent(['userid' => $user->id]);
        individual::publish($this->campaign, individual::publishable((int) $this->campaign->id), 2);
        $claim = claim_manager::open($this->campaign, $agent, 'Il manque une mission.', (int) $user->id);
        $stale = clone $claim;

        claim_manager::decide($this->campaign, $DB->get_record('ose_claim', ['id' => $claim->id]), false, 'Rien ne manque', 2);
        try {
            claim_manager::decide($this->campaign, $stale, true, 'Mission ajoutée', 3);
            $this->fail('Le second validateur doit être refusé.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:claimclosed', $e->errorcode);
        }
        $this->assertSame(claim_manager::STATE_REJECTED, $DB->get_field('ose_claim', 'state', ['id' => $claim->id]));
        $this->assertSame('validated', $DB->get_field('ose_verif_agent', 'state', ['agentid' => $agent->id]));
        try {
            claim_manager::open($this->campaign, $agent, 'Encore', (int) $user->id);
            $this->fail('Un seul appel par mise à disposition.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:claimclosed', $e->errorcode);
        }
    }

    /**
     * Exports groupés CNECA : l'extrait ne compte que les enseignants-chercheurs, une ligne par
     * cellule non nulle ; l'archive réunit leurs tableaux édités.
     */
    public function test_cneca_exports(): void {
        global $CFG;

        $this->cneca_agent();
        $this->cneca_agent();
        $this->cneca_agent(['status' => 'PRAG']);
        $dir = make_request_directory();
        $this->assertSame(2, cneca_export::xlsx($this->campaign, 0, $dir . '/extrait.xlsx'));
        $reader = new \OpenSpout\Reader\XLSX\Reader();
        $reader->open($dir . '/extrait.xlsx');
        $rows = 0;
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows++;
            }
        }
        $reader->close();
        $this->assertGreaterThan(2 * 20, $rows);

        $this->assertSame(2, cneca_export::archive($this->campaign, 0, $dir . '/tableaux.zip', 2));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($dir . '/tableaux.zip'));
        $this->assertSame(2, $zip->numFiles);
        $zip->close();
    }

    /**
     * Export du bilan d'une campagne de 300 agents : confié à une tâche au-delà du seuil, écrit
     * en flux dans les limites de mémoire par défaut, horodaté, jamais écrasé.
     */
    public function test_bilan_export_300_agents(): void {
        global $DB;

        $this->resetAfterTest();
        for ($i = 1; $i <= 300; $i++) {
            $agent = $this->generator->create_agent($this->campaign);
            foreach ([['ssp', 150 + $i % 80], ['fc', 10], ['chels', 5]] as [$circuit, $eqtd]) {
                $this->generator->create_validated_line($this->campaign, $agent, 'missions', ['mission' => 'M',
                    'eqtd' => (string) $eqtd, 'renouveler' => 'Non', 'commentaire' => ''], $circuit);
            }
            $this->generator->validate_agent($this->campaign, $agent);
        }
        $export = export_manager::request($this->campaign, export_manager::KIND_BILAN, 0, 2);
        $this->assertSame(export_manager::STATE_PENDING, $export->state, 'Au-delà du seuil : tâche ad hoc.');
        gc_collect_cycles();
        $before = memory_get_usage();
        \core\cron::setup_user();
        $this->setAdminUser();
        $task = \core\task\manager::get_next_adhoc_task(time());
        $this->assertInstanceOf(\mod_ose\task\generate_export::class, $task);
        ob_start();
        $task->execute();
        ob_end_clean();
        \core\task\manager::adhoc_task_complete($task);
        $peak = memory_get_peak_usage() - $before;
        $export = $DB->get_record('ose_export', ['id' => $export->id]);
        $this->assertSame(export_manager::STATE_DONE, $export->state, (string) $export->error);
        $this->assertSame(300, (int) $export->agents);
        $this->assertLessThan(get_real_size('128M') / 2, $peak, 'Mémoire de l\'export : ' . display_size($peak));

        $again = export_manager::run((int) export_manager::request($this->campaign, export_manager::KIND_BILAN, 0, 2)->id);
        $this->assertNotSame($export->filename, $again->filename ?: $export->filename . '-');
        $files = get_file_storage()->get_area_files($this->context->id, 'mod_ose', export_manager::AREA, false, 'itemid', false);
        $this->assertCount(2, $files);
    }

    /**
     * Tableaux de bord : la charge par type et par nature d'un enseignant somme ses heures
     * retenues ; la synthèse par département compte ses enseignants.
     */
    public function test_dashboards(): void {
        $dept = $this->generator->create_dept($this->campaign);
        [$agent] = $this->cneca_agent(['deptid' => $dept->id]);
        $this->cneca_agent(['deptid' => $dept->id, 'status' => 'PRAG']);
        $data = dashboard::department($this->campaign, (int) $dept->id);
        $this->assertCount(2, $data['agents']);
        foreach ($data['agents'] as $row) {
            $charges = decimal::zero();
            foreach ($row->charges as $value) {
                $charges = $charges->add($value);
            }
            $natures = decimal::zero();
            foreach ($row->natures as $value) {
                $natures = $natures->add($value);
            }
            $this->assertEqualsWithDelta($row->retained->to_float(), $charges->to_float(), 0.01);
            $this->assertEqualsWithDelta($row->retained->to_float(), $natures->to_float(), 0.01);
            $this->assertFalse($row->charges['fc']->is_zero());
            $this->assertFalse($row->charges['leave']->is_zero());
        }
        $direction = dashboard::direction($this->campaign);
        $this->assertCount(1, $direction);
        $this->assertSame(2, $direction[0]->teachers);
        $this->assertSame(1, $direction[0]->ec);
        $research = dashboard::research($this->campaign, 0);
        $this->assertCount(2, $research['agents']);
        $this->assertSame('50.0', dashboard::percent(decimal::of('5'), decimal::of('10'))->to_string(1));
        $this->assertNull(dashboard::percent(decimal::of('5'), decimal::zero()));
    }

    /**
     * Lecture d'avance des tableaux de bord : thèses, formations obligatoires, publications et
     * lignes déclarées de chaque agent sont celles de la lecture agent par agent.
     */
    public function test_individual_preload(): void {
        $dept = $this->generator->create_dept($this->campaign);
        [$first] = $this->cneca_agent(['deptid' => $dept->id]);
        [$second] = $this->cneca_agent(['deptid' => $dept->id, 'status' => 'PRAG']);
        $settings = new \mod_ose\local\prefill\settings((int) $this->campaign->id);
        $read = function (\stdClass $agent) use ($settings): array {
            return [individual::theses($this->campaign, $agent, $settings), individual::mandatory($agent, $settings),
                individual::publications($this->campaign, $agent, $settings),
                individual::declared($agent, $settings->text('rubrique_expertises'))];
        };
        $agents = [(int) $first->id => $first, (int) $second->id => $second];
        $alone = array_map($read, $agents);
        $this->assertNotEmpty($alone[(int) $first->id][0]);
        individual::preload($this->campaign, $agents, $settings);
        try {
            $this->assertEquals($alone, array_map($read, $agents));
        } finally {
            individual::release();
        }
    }

    /**
     * Tableau de bord du département : les charges enregistrées avec le bilan donnent les mêmes
     * chiffres que le calcul de chaque agent, qui reste le repli des résultats plus anciens.
     */
    public function test_dashboard_stored_charges(): void {
        global $DB;

        $dept = $this->generator->create_dept($this->campaign);
        [$agent] = $this->cneca_agent(['deptid' => $dept->id]);
        $this->cneca_agent(['deptid' => $dept->id, 'status' => 'PRAG']);
        $stored = dashboard::stored_charges((int) $this->campaign->id, [(int) $agent->id]);
        $this->assertArrayHasKey((int) $agent->id, $stored);
        $types = array_filter(array_keys($stored[(int) $agent->id]), static function (string $item): bool {
            return strpos($item, vocabulary::RESULT_DASH_CHARGE) === 0;
        });
        $this->assertCount(count(dashboard::CHARGES), $types);
        $fast = dashboard::department($this->campaign, (int) $dept->id);

        $DB->delete_records_select('ose_result', $DB->sql_like('item', ':dash'), ['dash' => 'dash:%']);
        $this->assertSame([], dashboard::stored_charges((int) $this->campaign->id, [(int) $agent->id]));
        $slow = dashboard::department($this->campaign, (int) $dept->id);

        $this->assertEqualsCanonicalizing($slow['natures'], $fast['natures']);
        foreach ($slow['agents'] as $index => $row) {
            foreach ($row->charges as $charge => $value) {
                $this->assertSame($value->to_string(4), $fast['agents'][$index]->charges[$charge]->to_string(4), $charge);
            }
            $this->assertEqualsCanonicalizing(array_keys($row->natures), array_keys($fast['agents'][$index]->natures));
            foreach ($row->natures as $nature => $value) {
                $this->assertSame($value->to_string(4), $fast['agents'][$index]->natures[$nature]->to_string(4), $nature);
            }
        }
    }

    /**
     * Cellules imprimées du tableau sur la page (gabarit), par clé « ligne|colonne ».
     *
     * @param array $table Tableau.
     * @return string[]
     */
    private function template_values(array $table): array {
        global $CFG;

        require_once($CFG->dirroot . '/mod/ose/locallib.php');
        $values = [];
        foreach ((new \mod_ose\output\cneca_table($table))->export_for_template()['rows'] as $row) {
            foreach ($row['cells'] as $cell) {
                $values[$cell['key']] = $cell['value'];
            }
        }
        return $values;
    }
}
