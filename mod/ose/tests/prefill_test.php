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
use mod_ose\local\prefill\controls;
use mod_ose\local\prefill\generator;
use mod_ose\local\prefill\proposals;
use mod_ose\local\prefill\publisher;
use mod_ose\local\prefill\source_changes;

/**
 * Tests du préremplissage : génération, identifiants stables, reprise, propositions, contrôles,
 * publication et compléments.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\prefill\generator
 * @covers    \mod_ose\local\prefill\line_builder
 * @covers    \mod_ose\local\prefill\run_context
 * @covers    \mod_ose\local\prefill\proposals
 * @covers    \mod_ose\local\prefill\controls
 * @covers    \mod_ose\local\prefill\publisher
 * @covers    \mod_ose\local\prefill\source_changes
 * @covers    \mod_ose\local\prefill\line_keys
 */
final class prefill_test extends \advanced_testcase {
    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \stdClass Campagne en contrôle. */
    private $campaign;

    /** @var \stdClass Campagne précédente, validée. */
    private $previous;

    /** @var \stdClass[] Agents par nom de famille. */
    private $agents = [];

    /** @var \stdClass[] Comptes, par nom de famille. */
    private $users = [];

    /** @var \stdClass Responsable du département D1. */
    private $head;

    /** @var \stdClass[] Sources attendues, par type. */
    private $sources = [];

    /**
     * Prépare deux campagnes : la précédente, validée, et celle à préremplir, avec cinq agents.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        global $CFG, $DB;

        $course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $preset = config_manager::import_json(file_get_contents($CFG->dirroot . '/mod/ose/db/presets/2025-2026.json'));

        $this->previous = $this->generator->create_campaign($this->ose);
        $this->generator->create_config($this->previous, $preset);
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->previous->id]);

        $campaign = $this->generator->create_campaign($this->ose, ['previousid' => $this->previous->id]);
        // Ces tests couvrent la reprise de l'année précédente rubrique par rubrique : le dossier
        // permanent, qui la remplace pour les formations et les expertises, est désactivé ici
        // (test_permanent_rubrics_not_carried et record_test le couvrent).
        $this->generator->create_config($campaign, self::with_permanent($preset, 'aucune'));
        $d1 = $this->generator->create_dept($campaign, ['name' => 'D1']);
        $d2 = $this->generator->create_dept($campaign, ['name' => 'D2']);
        $this->head = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->generator->create_dept_head($d1, $this->head->id);
        $people = [
            ['Bélier', 'Arnaud', 'EC', 'Agro', $d1],
            ['Durand', 'Clémence', 'PCEA', 'Veto', $d1],
            ['Huet', 'Gaspard', 'EC', 'Veto', $d2],
            ['Joly', 'Inès', 'EC', 'Veto', $d2],
            ['Lenoir', 'Karim', 'PRAG', 'Agro', $d2],
        ];
        foreach ($people as $index => [$lastname, $firstname, $status, $campus, $dept]) {
            $this->users[$lastname] = $this->getDataGenerator()->create_and_enrol(
                $course,
                'student',
                ['firstname' => $firstname, 'lastname' => $lastname]
            );
            $this->agents[$lastname] = $this->generator->create_agent($campaign, ['lastname' => $lastname,
                'firstname' => $firstname, 'status' => $status, 'campus' => $campus, 'deptid' => $dept->id,
                'userid' => $this->users[$lastname]->id, 'email' => strtolower($lastname) . '@example.com',
                'hrid' => 'M' . ($index + 1)]);
        }
        $DB->update_record('ose_agent', (object) ['id' => $this->agents['Joly']->id, 'onleave' => 1,
            'leavestart' => make_timestamp(2026, 11, 2, 12), 'leaveend' => make_timestamp(2026, 11, 29, 12)]);
        foreach (['S1', 'S2', 'S3', 'S4', 'S5', 'S6', 'S7', 'S8', 'S9', 'S10', 'S11', 'S12', 'C1', 'C2'] as $type) {
            $this->sources[$type] = $this->generator->create_source_def($campaign, ['sourcetype' => $type, 'title' => $type]);
        }
        $this->campaign = $this->generator->transition($campaign, campaign_manager::STATE_CONTROLE);
        $this->previous_declarations();
    }

    /**
     * Paramétrage avec les rubriques du dossier permanent données.
     *
     * @param array $content Paramétrage.
     * @param string $rubrics Rubriques, séparées par des virgules.
     * @return array
     */
    private static function with_permanent(array $content, string $rubrics): array {
        foreach ($content['variables'] as $index => $variable) {
            if ($variable['id'] === 'rubriques_permanentes') {
                $content['variables'][$index]['value'] = $rubrics;
            }
        }
        return $content;
    }

    /**
     * Déclarations validées de la campagne précédente : celles de l'agent M5 (même matricule).
     */
    private function previous_declarations(): void {
        global $DB;

        $old = $this->generator->create_agent($this->previous, ['lastname' => 'Lenoir', 'firstname' => 'Karim',
            'hrid' => 'M5']);
        $oldhuet = $this->generator->create_agent($this->previous, ['lastname' => 'Huet', 'firstname' => 'Gaspard',
            'hrid' => 'M3']);
        $lines = [
            [$old, 'coordination', 'MOD_00001', ['module' => 'Chimie générale', 'annee' => 'A1', 'heures_etudiantes' => '40',
                'nb_enseignants' => '6', 'realise' => 'Oui']],
            [$old, 'coordination', 'MOD_00002', ['module' => 'Biologie  cellulaire', 'heures_etudiantes' => '30',
                'realise' => 'Oui']],
            [$old, 'visites', 'VIS_00001', ['intitule' => 'Ferme du lycée', 'demi_journees' => '2', 'realise' => 'Oui']],
            [$old, 'visites', 'VIS_00002', ['intitule' => 'Laiterie', 'demi_journees' => '1', 'realise' => 'Non']],
            [$old, 'formations', 'FOR_00001', ['formation' => 'Pédagogie active', 'heures' => '6']],
            [$oldhuet, 'expertises', 'EXP_00001', ['organisme' => 'Agence', 'heures' => '10']],
            [$old, 'enseignement', 'COURS_00001', ['intitule' => 'Cours ancien', 'heures' => '10', 'type_heure' => 'TD']],
        ];
        foreach ($lines as [$agent, $rubric, $ref, $data]) {
            $DB->insert_record('ose_line', (object) ['campaignid' => $this->previous->id, 'agentid' => $agent->id,
                'rubric' => $rubric, 'ref' => $ref, 'origin' => 'prefill', 'initialid' => null, 'runid' => 0,
                'data' => json_encode($data), 'eqtd' => $rubric === 'enseignement' ? 10 : null, 'flags' => '',
                'timecreated' => time(), 'timemodified' => time(), 'usermodified' => 0]);
        }
    }

    /**
     * Une ligne de source attribuée.
     *
     * @param string $agent Nom de l'agent, vide pour une ligne sans agent.
     * @param array $data Champs.
     * @param array $date [année, mois, jour], vide pour une ligne sans date.
     * @param array $extra Autres champs de la ligne.
     * @return array
     */
    private function line(string $agent, array $data, array $date = [], array $extra = []): array {
        return array_merge([
            'agentid' => $agent !== '' ? $this->agents[$agent]->id : null,
            'rawname' => $agent,
            'data' => $data,
            'linedate' => $date ? make_timestamp($date[0], $date[1], $date[2], 12) : 0,
            'nodate' => $date ? 0 : 1,
        ], $extra);
    }

    /**
     * Dépose les sources de la campagne : chaque rubrique est représentée.
     */
    private function deposit_sources(): void {
        $g = $this->generator;
        $g->create_accepted_batch($this->sources['S1'], [
            $this->line('Bélier', ['cursus' => '', 'module' => 'M1', 'title' => 'Anatomie', 'hours' => '2', 'hourtype' => 'CM',
                'context' => ''], [2026, 10, 5]),
            $this->line('Bélier', ['cursus' => 'IUT', 'module' => 'M2', 'title' => 'Statistiques', 'hours' => '3',
                'hourtype' => 'TD', 'context' => ''], [2026, 10, 6]),
            $this->line('Lenoir', ['cursus' => '', 'title' => 'Travaux d\'été', 'hours' => '4', 'hourtype' => 'TC',
                'context' => ''], [2027, 7, 6]),
            $this->line('Lenoir', ['cursus' => '', 'title' => 'Hors période', 'hours' => '1', 'hourtype' => 'TD',
                'context' => ''], [2027, 9, 15], ['outofperiod' => 1]),
            $this->line(
                '',
                ['title' => 'Nom inconnu', 'hours' => '1', 'hourtype' => 'TD'],
                [2026, 10, 7],
                ['status' => 'unmatched', 'rawname' => 'Inconnu Zoé']
            ),
        ]);
        $g->create_accepted_batch($this->sources['S2'], [
            $this->line('Huet', ['activity' => 'Clinique équine', 'hours' => '30', 'hourtype' => 'TC', 'service' => 'Équine']),
            $this->line('Joly', ['activity' => 'Clinique équine', 'hours' => '10', 'hourtype' => 'TC', 'service' => 'Équine']),
        ]);
        $g->create_accepted_batch($this->sources['S3'], [
            $this->line('Durand', ['training' => 'Formation éleveurs', 'title' => 'Bien-être', 'hours' => '5', 'hourtype' => 'TD',
                'funder' => 'CHELS', 'paidelsewhere' => '0'], [2026, 12, 1]),
        ]);
        $g->create_accepted_batch($this->sources['S4'], [
            $this->line('Huet', ['student' => 'Élève A', 'title' => 'Thèse', 'role' => 'director',
                'supervisiontype' => 'Directeur de thèse ou 1er assesseur de thèse d\'exercice vétérinaire'], [2027, 3, 1]),
        ]);
        $g->create_accepted_batch($this->sources['S5'], [
            $this->line('Huet', ['supervisiontype' => 'Enseignant référent', 'student' => 'Élève B', 'count' => '2']),
        ]);
        $g->create_accepted_batch($this->sources['S6'], [
            $this->line('', ['instance' => 'Conseil des études', 'place' => 'Agro', 'duration' => '3'], [2026, 10, 12]),
            $this->line('', ['instance' => 'Conseil des études', 'place' => 'Distanciel', 'duration' => '2'], [2027, 2, 8]),
            $this->line('', ['instance' => 'Autre instance', 'place' => 'Veto', 'duration' => '2'], [2027, 2, 9]),
        ]);
        $g->create_accepted_batch($this->sources['S7'], [
            $this->line('Durand', ['instance' => 'conseil des Études', 'meetingstatus' => 'Elu (titulaire ou suppléant)',
                'campus' => '']),
        ]);
        $g->create_accepted_batch($this->sources['S8'], [
            $this->line(
                'Bélier',
                ['meeting' => 'Assemblée', 'place' => 'Veto', 'duration' => '2', 'presence' => 'Oui'],
                [2026, 11, 3]
            ),
        ]);
        $g->create_accepted_batch($this->sources['S9'], [
            $this->line('Lenoir', ['module' => 'Chimie Générale', 'year' => 'A1', 'semester' => 'S1', 'studenthours' => '50']),
            $this->line('Bélier', ['module' => 'Anatomie', 'year' => 'A2', 'semester' => 'S3', 'studenthours' => '20']),
        ]);
        $g->create_accepted_batch($this->sources['S10'], [
            $this->line('Huet', ['mission' => 'Référent handicap', 'eqtd' => '12']),
        ]);
        $g->create_accepted_batch($this->sources['S11'], [
            $this->line(
                'Huet',
                ['cursus' => '', 'module' => 'M5', 'title' => 'Visite d\'élevage', 'halfdays' => '3'],
                [2027, 4, 2]
            ),
        ]);
        $g->create_accepted_batch($this->sources['S12'], [
            $this->line('Durand', ['group' => 'GT Maquette', 'duration' => '', 'presence' => 'A confirmer']),
            $this->line('Durand', ['group' => 'Conseil des études', 'duration' => '', 'presence' => 'A confirmer']),
        ]);
        $session = ['retained' => '1', 'counted' => '1', 'excluded' => '', 'signal' => '', 'cursus' => '', 'context' => '',
            'room' => 'Amphi 1', 'slot' => '08h00 - 10h00', 'hourtype' => 'CM', 'hours' => '2'];
        $g->create_accepted_batch($this->sources['C1'], [
            $this->line('Bélier', ['sessionid' => 'H1', 'date' => '2026-10-05', 'subject' => 'Physiologie',
                'teacher' => 'Bélier Arnaud'] + $session, [2026, 10, 5]),
            $this->line('Bélier', ['sessionid' => 'H2', 'date' => '2026-10-05', 'subject' => 'Histologie',
                'teacher' => 'Bélier Arnaud, Durand Clémence'] + $session, [2026, 10, 5], ['cointervention' => 1]),
            $this->line('Durand', ['sessionid' => 'H2', 'date' => '2026-10-05', 'subject' => 'Histologie',
                'teacher' => 'Bélier Arnaud, Durand Clémence'] + $session, [2026, 10, 5], ['cointervention' => 1]),
            $this->line('Durand', ['sessionid' => 'H3', 'date' => '2027-01-20', 'subject' => 'Soutenance',
                'teacher' => 'Durand Clémence', 'counted' => '0', 'signal' => 'Soutenance'] + $session, [2027, 1, 20]),
        ]);
        $g->create_accepted_batch($this->sources['C2'], [
            $this->line('Bélier', ['halid' => 'hal-001', 'title' => 'Étude', 'authors' => 'A. Bélier', 'journal' => 'Revue',
                'year' => '2026', 'doi' => '10.1/x', 'agentid' => (string) $this->agents['Bélier']->id, 'tocheck' => '0']),
            $this->line('Bélier', ['halid' => 'hal-002', 'title' => 'À vérifier', 'year' => '2026', 'tocheck' => '1',
                'agentid' => (string) $this->agents['Bélier']->id], [], ['status' => 'tocheck']),
        ]);
    }

    /**
     * Lance et termine une génération.
     *
     * @return \stdClass La génération.
     */
    private function generate(): \stdClass {
        $run = generator::queue($this->campaign, (int) $GLOBALS['USER']->id);
        $this->assertTrue(generator::process((int) $run->id));
        return generator::latest((int) $this->campaign->id);
    }

    /**
     * Lignes préremplies, par agent puis par identifiant : [rubrique, champs choisis, eqTD, signalements].
     *
     * @return array
     */
    private function lines(): array {
        global $DB;

        $names = [];
        foreach ($this->agents as $name => $agent) {
            $names[$agent->id] = $name;
        }
        $result = [];
        foreach ($DB->get_records('ose_prefill_line', ['campaignid' => $this->campaign->id], 'ref') as $line) {
            $data = json_decode($line->data, true);
            unset($data['_info']);
            $result[$names[$line->agentid]][$line->ref] = [$line->rubric, array_filter($data, 'strlen'),
                $line->eqtd === null ? null : round((float) $line->eqtd, 2), $line->flags];
        }
        ksort($result);
        return $result;
    }

    /**
     * Identifiants des lignes préremplies, par clé d'origine.
     *
     * @return array
     */
    private function refs(): array {
        global $DB;

        return $DB->get_records_menu('ose_prefill_line', ['campaignid' => $this->campaign->id], 'sourcekey', 'sourcekey, ref');
    }

    /**
     * Propositions en attente, par agent puis par règle.
     *
     * @return array Nom => règles.
     */
    private function pending(): array {
        global $DB;

        $result = [];
        $pending = $DB->get_records('ose_prefill_proposal', ['campaignid' => $this->campaign->id, 'state' => 'pending'], 'kind');
        foreach ($pending as $proposal) {
            foreach ($this->agents as $name => $agent) {
                if ((int) $agent->id === (int) $proposal->agentid) {
                    $result[$name][] = $proposal->kind;
                }
            }
        }
        ksort($result);
        return $result;
    }

    /**
     * Proposition en attente d'une règle pour un agent.
     *
     * @param string $kind Règle.
     * @param string $agent Nom.
     * @return \stdClass
     */
    private function proposal(string $kind, string $agent): \stdClass {
        global $DB;

        return $DB->get_record('ose_prefill_proposal', ['campaignid' => $this->campaign->id, 'kind' => $kind,
            'agentid' => $this->agents[$agent]->id, 'state' => 'pending'], '*', MUST_EXIST);
    }

    /**
     * Génération complète sur cinq agents : chaque rubrique, ligne à ligne, avec les propositions
     * et les contrôles qui en découlent.
     */
    public function test_full_generation(): void {
        $this->deposit_sources();
        $run = $this->generate();
        $this->assertSame(generator::STATE_DONE, $run->state);
        $this->assertEquals(26, $run->linecount);

        $previous = get_string('prefill:previouscomment', 'mod_ose');
        $content = config_manager::content((int) $this->campaign->id);
        $default = config_manager::get_item($content, 'variables', 'contexte_defaut')['value'];
        $expected = [
            'Bélier' => [
                'COURS_00001' => ['enseignement', [
                    'module' => 'M1', 'intitule' => 'Anatomie', 'date' => '2026-10-05', 'heures' => '2',
                    'type_heure' => 'CM', 'contexte' => $default, 'realise' => 'Oui',
                ], 3, ''],
                'COURS_00002' => ['fc_chels', [
                    'formation' => 'IUT', 'intitule' => 'Statistiques', 'date' => '2026-10-06', 'heures' => '3',
                    'type_heure' => 'TD', 'contexte' => 'FC', 'realise' => 'Oui',
                ], 3, ''],
                'COURS_00008' => ['enseignement', [
                    'intitule' => 'Physiologie', 'date' => '2026-10-05', 'heures' => '2', 'type_heure' => 'CM',
                    'contexte' => $default, 'realise' => 'Oui',
                ], 3, 'overlap'],
                'COURS_00009' => ['enseignement', [
                    'intitule' => 'Histologie', 'date' => '2026-10-05', 'heures' => '2', 'type_heure' => 'CM',
                    'contexte' => $default, 'realise' => 'A confirmer',
                ], 3, 'multiple,overlap'],
                'MOD_00002' => ['coordination', [
                    'module' => 'Anatomie', 'annee' => 'A2', 'semestre' => 'S3', 'heures_etudiantes' => '20',
                    'realise' => 'Oui',
                ], 1, ''],
                'PUB_00001' => ['publications', [
                    'reference' => 'A. Bélier. Étude. Revue. 2026 (doi:10.1/x)', 'annee' => '2026',
                ], null, ''],
                'REU_00003' => ['reunions', [
                    'instance' => 'Assemblée', 'date' => '2026-11-03', 'lieu' => 'Veto', 'heures' => '2',
                    'heures_deplacement' => '3', 'presence' => 'Oui',
                ], 3.49, ''],
            ],
            'Durand' => [
                'COURS_00007' => ['fc_chels', [
                    'formation' => 'Formation éleveurs', 'intitule' => 'Bien-être', 'date' => '2026-12-01', 'heures' => '5',
                    'type_heure' => 'TD', 'contexte' => 'CHELS', 'financeur' => 'CHELS', 'remuneree' => 'Non',
                    'realise' => 'Oui',
                ], 5, ''],
                'COURS_00010' => ['enseignement', [
                    'intitule' => 'Histologie', 'date' => '2026-10-05', 'heures' => '2', 'type_heure' => 'CM',
                    'contexte' => $default, 'realise' => 'A confirmer',
                ], 3, 'multiple'],
                'REU_00001' => ['reunions', [
                    'instance' => 'Conseil des études', 'date' => '2026-10-12', 'lieu' => 'Agro', 'heures' => '3',
                    'statut_reunion' => 'Elu (titulaire ou suppléant)', 'heures_deplacement' => '3',
                    'presence' => 'A confirmer',
                ], 4.43, ''],
                'REU_00002' => ['reunions', [
                    'instance' => 'Conseil des études', 'date' => '2027-02-08', 'lieu' => 'Distanciel', 'heures' => '2',
                    'statut_reunion' => 'Elu (titulaire ou suppléant)', 'presence' => 'A confirmer',
                ], 0.95, ''],
                'REU_00004' => ['reunions', [
                    'instance' => 'GT Maquette', 'presence' => 'A confirmer',
                ], null, 'nomeeting'],
                'REU_00005' => ['reunions', [
                    'instance' => 'Conseil des études', 'presence' => 'A confirmer',
                ], null, ''],
            ],
            'Huet' => [
                'COURS_00005' => ['enseignement', [
                    'intitule' => 'Clinique équine', 'heures' => '30', 'type_heure' => 'TC', 'contexte' => $default,
                    'realise' => 'Oui',
                ], 22.5, ''],
                'ENC_00001' => ['encadrement', [
                    'type_encadrement' => 'Directeur de thèse ou 1er assesseur de thèse d\'exercice vétérinaire',
                    'etudiant' => 'Élève A', 'titre' => 'Thèse', 'date' => '2027-03-01', 'realise' => 'Oui',
                ], 6, ''],
                'ENC_00002' => ['encadrement', [
                    'type_encadrement' => 'Enseignant référent', 'etudiant' => 'Élève B', 'nombre' => '2',
                    'realise' => 'Oui',
                ], 1, ''],
                'EXP_00001' => ['expertises', [
                    'organisme' => 'Agence', 'heures' => '10',
                ], null, 'previous'],
                'MIS_00001' => ['missions', [
                    'mission' => 'Référent handicap', 'eqtd' => '12',
                ], 12, ''],
                'VIS_00001' => ['visites', [
                    'module' => 'M5', 'intitule' => 'Visite d\'élevage', 'date' => '2027-04-02', 'demi_journees' => '3',
                    'realise' => 'Oui',
                ], 1.5, ''],
            ],
            'Joly' => [
                'COURS_00006' => ['enseignement', [
                    'intitule' => 'Clinique équine', 'heures' => '10', 'type_heure' => 'TC', 'contexte' => $default,
                    'realise' => 'Oui',
                ], 7.5, ''],
            ],
            'Lenoir' => [
                'COURS_00003' => ['enseignement', [
                    'intitule' => 'Travaux d\'été', 'date' => '2027-07-06', 'heures' => '4', 'type_heure' => 'TC',
                    'contexte' => $default, 'realise' => 'Oui',
                ], 3, ''],
                'COURS_00004' => ['enseignement', [
                    'intitule' => 'Hors période', 'date' => '2027-09-15', 'heures' => '1', 'type_heure' => 'TD',
                    'contexte' => $default, 'realise' => 'Oui',
                ], 1, 'outofperiod'],
                'FOR_00001' => ['formations', [
                    'formation' => 'Pédagogie active', 'heures' => '6',
                ], null, 'previous'],
                'MOD_00001' => ['coordination', [
                    'module' => 'Chimie Générale', 'annee' => 'A1', 'semestre' => 'S1', 'heures_etudiantes' => '50',
                    'realise' => 'Oui',
                ], 2.5, ''],
                'MOD_00003' => ['coordination', [
                    'module' => 'Biologie  cellulaire', 'heures_etudiantes' => '30', 'realise' => 'Oui',
                ], 1.5, 'previous'],
                'VIS_00002' => ['visites', [
                    'intitule' => 'Ferme du lycée', 'demi_journees' => '2', 'realise' => 'A confirmer',
                    'commentaire' => $previous,
                ], 1, 'previous'],
            ],
        ];
        $this->assertEquals($expected, $this->lines());

        // Aucune règle particulière n'est appliquée : elles sont proposées au validateur.
        $this->assertSame(['Bélier' => ['p5'], 'Durand' => ['p4', 'p5'], 'Huet' => ['p2'], 'Joly' => ['p1', 'p5'],
            'Lenoir' => ['p3', 'p5']], $this->pending());
        $p2 = json_decode($this->proposal('p2', 'Huet')->data, true);
        $this->assertEquals(['service' => 'Équine', 'hours' => 30, 'mean' => 20, 'excess' => 10, 'benchmark' => 7.5], $p2);
        $p1 = json_decode($this->proposal('p1', 'Joly')->data, true);
        $this->assertEquals(28, $p1['days']);
        $this->assertEquals(24, $p1['weekly']);

        $counts = [];
        foreach ((new controls($this->campaign))->all() as $control) {
            $counts[$control->id] = [$control->count, $control->status];
        }
        $this->assertSame([
            'unmatched' => [1, 'blocking'],
            'lowactivity' => [4, 'warning'],
            'proposals' => [4, 'warning'],
            'multiple' => [2, 'warning'],
            'overlap' => [2, 'warning'],
            'outofperiod' => [1, 'warning'],
            'nomeeting' => [1, 'warning'],
            'nopublication' => [2, 'warning'],
            'nodept' => [0, 'none'],
            'noemail' => [0, 'none'],
            'nostatus' => [0, 'none'],
        ], $counts);
        [$count, $cases] = (new controls($this->campaign))->cases('unmatched');
        $this->assertSame(1, $count);
        $this->assertSame(['name' => 'Inconnu Zoé', 'source' => 'S1', 'lines' => 1], $cases[0]);

        // Synthèse par agent et comparaison avec le total validé de la campagne précédente.
        [$summary] = (new controls($this->campaign))->summary();
        $lenoir = array_values(array_filter($summary, static function (\stdClass $row): bool {
            return $row->name === 'Lenoir Karim';
        }))[0];
        $this->assertEquals(9, $lenoir->total);
        $this->assertEquals(10, $lenoir->previous);
        $this->assertEquals(-1, $lenoir->diff);
        $this->assertEquals(-10, $lenoir->percent);
        $this->assertSame([2, 4.0], $lenoir->rubrics['coordination']);
    }

    /**
     * Deux générations donnent les mêmes identifiants ; une ligne disparue puis revenue retrouve le sien.
     */
    public function test_regeneration_keeps_identifiers(): void {
        global $DB;

        $this->deposit_sources();
        $this->generate();
        $first = $this->refs();
        $lines = $this->lines();
        $this->generate();
        $this->assertSame($first, $this->refs());
        $this->assertEquals($lines, $this->lines());
        $this->assertSame(2, $DB->count_records('ose_prefill_run', ['campaignid' => $this->campaign->id, 'state' => 'done']));

        // Une ligne de source retirée disparaît ; les autres gardent leur identifiant.
        $line = $DB->get_record_select('ose_source_line', $DB->sql_like('data', ':title'), ['title' => '%M1%Anatomie%']);
        $DB->set_field('ose_source_line', 'agentid', null, ['id' => $line->id]);
        $this->generate();
        $without = $this->refs();
        $this->assertCount(count($first) - 1, $without);
        $this->assertSame(array_intersect_key($first, $without), $without);
        // Revenue, elle retrouve son identifiant ; aucun identifiant n'est réutilisé.
        $DB->set_field('ose_source_line', 'agentid', $this->agents['Bélier']->id, ['id' => $line->id]);
        $this->generate();
        $this->assertSame($first, $this->refs());
        $this->assertSame(count($first), $DB->count_records('ose_line_key', ['campaignid' => $this->campaign->id]));
    }

    /**
     * Une génération interrompue au milieu reprend où elle s'était arrêtée, sans doublon.
     */
    public function test_resume_after_crash(): void {
        global $DB;

        $this->deposit_sources();
        $this->generate();
        $reference = $this->lines();
        $refs = $this->refs();
        $DB->delete_records('ose_prefill_line', ['campaignid' => $this->campaign->id]);
        $DB->delete_records('ose_prefill_proposal', ['campaignid' => $this->campaign->id]);

        generator::$chunksize = 2;
        try {
            $run = generator::queue($this->campaign, 0);
            // Panne au milieu : trois paquets écrits, puis l'exécution s'arrête.
            $this->assertFalse(generator::process((int) $run->id, 3));
            $state = $DB->get_record('ose_prefill_run', ['id' => $run->id]);
            $this->assertSame(generator::STATE_RUNNING, $state->state);
            $this->assertGreaterThan(0, $DB->count_records('ose_prefill_line', ['runid' => $run->id]));
            generator::failed((int) $run->id, 'Serveur arrêté');
            $this->assertTrue(generator::is_active((int) $this->campaign->id));
            // Relancée, elle reprend la même génération.
            $again = generator::queue($this->campaign, 0);
            $this->assertSame((int) $run->id, (int) $again->id);
            $this->assertFalse(generator::process((int) $run->id, 1));
            $this->assertTrue(generator::process((int) $run->id));
        } finally {
            generator::$chunksize = 200;
        }
        $this->assertSame(generator::STATE_DONE, $DB->get_field('ose_prefill_run', 'state', ['id' => $run->id]));
        $this->assertEquals($reference, $this->lines());
        $this->assertSame($refs, $this->refs());
        $this->assertSame(['Bélier' => ['p5'], 'Durand' => ['p4', 'p5'], 'Huet' => ['p2'], 'Joly' => ['p1', 'p5'],
            'Lenoir' => ['p3', 'p5']], $this->pending());
    }

    /**
     * Les propositions acceptées créent ou modifient des lignes avec la mention d'arbitrage, et le
     * restent après une nouvelle génération ; les propositions écartées ne reviennent pas.
     */
    public function test_proposals_are_decided_by_the_validator(): void {
        global $DB;

        $this->deposit_sources();
        $this->generate();
        try {
            proposals::decide($this->campaign, [$this->proposal('p3', 'Lenoir')->id], 'accept', ' ');
            $this->fail('A reason is required.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reasonrequired', $e->errorcode);
        }
        $decide = function (string $kind, string $agent, string $reason, ?float $value = null): int {
            $proposal = $this->proposal($kind, $agent);
            return proposals::decide(
                $this->campaign,
                [$proposal->id],
                'accept',
                $reason,
                $value === null ? [] : [$proposal->id => $value]
            );
        };
        // P1 et P2 : sans valeur saisie, le repère n'est jamais retenu, même en lot.
        foreach ([['p2', 'Huet'], ['p1', 'Joly']] as [$kind, $agent]) {
            try {
                $decide($kind, $agent, 'Repère');
                $this->fail('Proposition ' . $kind . ' acceptée sans valeur.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:prefillvaluerequired', $e->errorcode);
            }
        }
        try {
            $decide('p2', 'Huet', 'Repère', 0.0);
            $this->fail('Surcharge nulle acceptée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:prefillvaluerequired', $e->errorcode);
        }
        $this->assertSame('pending', $this->proposal('p2', 'Huet')->state);
        $this->assertSame(1, $decide('p3', 'Lenoir', 'Stage d\'été'));
        $this->assertSame(1, $decide('p2', 'Huet', 'Garde de nuit', 8.0));
        $this->assertSame(1, proposals::decide($this->campaign, [$this->proposal('p4', 'Durand')->id], 'accept', 'Jury PCEA'));
        $this->assertSame(1, $decide('p1', 'Joly', 'Arrêt', 5.0));
        $this->assertSame(1, proposals::decide($this->campaign, [$this->proposal('p5', 'Joly')->id], 'accept', 'Retraite'));
        $others = $DB->get_fieldset_select(
            'ose_prefill_proposal',
            'id',
            'campaignid = ? AND kind = ? AND state = ?',
            [$this->campaign->id, 'p5', 'pending']
        );
        $this->assertSame(3, proposals::decide($this->campaign, $others, 'dismiss', 'Service complet'));

        $check = function (): void {
            global $DB;

            $mention = static function (string $reason): string {
                return get_string('prefill:arbitrated', 'mod_ose', $reason);
            };
            $lines = $this->lines();
            $this->assertSame('TC été', $lines['Lenoir']['COURS_00003'][1]['type_heure']);
            $this->assertSame($mention('Stage d\'été'), $lines['Lenoir']['COURS_00003'][1]['commentaire']);
            $this->assertStringContainsString('arbitrated', $lines['Lenoir']['COURS_00003'][3]);
            $surcharge = array_values(array_filter($lines['Huet'], static function (array $line): bool {
                return ($line[1]['contexte'] ?? '') === 'Heures Réalisées en surcharge RH';
            }));
            $this->assertCount(1, $surcharge);
            $expected = ['intitule' => 'Équine', 'heures' => '8', 'type_heure' => 'TC',
                'contexte' => 'Heures Réalisées en surcharge RH', 'realise' => 'Oui', 'commentaire' => $mention('Garde de nuit')];
            $this->assertSame($expected, $surcharge[0][1]);
            $this->assertEquals(6, $surcharge[0][2]);
            $defense = array_values(array_filter($lines['Durand'], static function (array $line): bool {
                return ($line[1]['intitule'] ?? '') === 'Soutenance';
            }));
            $this->assertCount(1, $defense);
            $this->assertSame($mention('Jury PCEA'), $defense[0][1]['commentaire']);
            $this->assertArrayNotHasKey('Joly', $lines);
            $this->assertSame([], $this->pending());
            $this->assertEquals(5, $DB->get_field('ose_agent', 'leaveeqtd', ['id' => $this->agents['Joly']->id]));
            $this->assertSame('0', (string) $DB->get_field('ose_agent', 'included', ['id' => $this->agents['Joly']->id]));
        };
        $check();
        // Une nouvelle génération réapplique les décisions et ne repropose rien.
        $this->generate();
        $check();
        $this->assertSame(0, $DB->count_records('ose_prefill_proposal', ['campaignid' => $this->campaign->id,
            'state' => 'pending']));
    }

    /**
     * Publication : refusée tant qu'un contrôle bloquant subsiste ; l'initiale est figée, la copie de
     * travail créée, l'agent notifié avec copie aux responsables, une seule fois.
     */
    public function test_publication(): void {
        global $DB;

        $this->deposit_sources();
        $this->generate();
        $belier = $this->agents['Bélier'];
        try {
            publisher::publish($this->campaign, publisher::SCOPE_AGENT, (int) $belier->id);
            $this->fail('A blocking control remains.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:publishrefused', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('ose_line_initial'));

        // Contrôle bloquant levé : le nom inconnu est écarté.
        $DB->set_field('ose_source_line', 'status', 'ignored', ['status' => 'unmatched']);
        $DB->set_field('ose_campaign', 'declarationsdue', make_timestamp(2027, 1, 31), ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $sink = $this->redirectMessages();
        $result = publisher::publish($this->campaign, publisher::SCOPE_AGENT, (int) $belier->id);
        $this->assertSame(1, $result->published);
        $prefill = $DB->get_records_menu('ose_prefill_line', ['agentid' => $belier->id], 'ref', 'ref, data');
        $this->assertSame($prefill, $DB->get_records_menu('ose_line_initial', ['agentid' => $belier->id], 'ref', 'ref, data'));
        $this->assertSame($prefill, $DB->get_records_menu('ose_line', ['agentid' => $belier->id], 'ref', 'ref, data'));
        $expected = ['published' => [(int) $belier->userid], 'publishedcopy' => [(int) $this->head->id]];
        $this->assertSame($expected, $this->notifications());
        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $mine = array_values(array_filter($messages, static function (\stdClass $message) use ($belier): bool {
            return (int) $message->useridto === (int) $belier->userid;
        }))[0];
        $this->assertStringContainsString('7', $mine->fullmessage);
        $due = userdate(make_timestamp(2027, 1, 31), get_string('strftimedate', 'langconfig'));
        $this->assertStringContainsString($due, $mine->fullmessage);
        $this->assertSame('declarationnotice', $mine->eventtype);

        // Déjà publié : jamais deux fois, ni seul ni dans une publication générale.
        try {
            publisher::publish($this->campaign, publisher::SCOPE_AGENT, (int) $belier->id);
            $this->fail('Already published.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(get_string('error:publishnoagent', 'mod_ose'), $e->getMessage());
        }
        // Un destinataire sans courriel bloque l'envoi général.
        $DB->set_field('ose_agent', 'email', '', ['id' => $this->agents['Huet']->id]);
        $DB->set_field('user', 'email', '', ['id' => $this->agents['Huet']->userid]);
        $preview = publisher::preview($this->campaign, publisher::SCOPE_ALL);
        $this->assertSame([(int) $this->agents['Huet']->id => 'Huet Gaspard'], $preview->recipients);
        $this->assertNotEmpty($preview->errors);
        $DB->set_field('user', 'email', 'huet@example.com', ['id' => $this->agents['Huet']->userid]);
        $result = publisher::publish($this->campaign, publisher::SCOPE_ALL);
        $this->assertSame(4, $result->published);
        $this->assertSame(5, $DB->count_records('ose_publication', ['campaignid' => $this->campaign->id]));
        $notifications = $this->notifications();
        $this->assertCount(5, $notifications['published']);
        $this->assertSame(1, count(array_keys($notifications['published'], (int) $belier->userid)));
        // Copies aux responsables du département D1 : Bélier et Durand.
        $this->assertSame([(int) $this->head->id, (int) $this->head->id], $notifications['publishedcopy']);
    }

    /**
     * Envois en file, par type : destinataires.
     *
     * @return array
     */
    private function notifications(): array {
        global $DB;

        $result = [];
        foreach ($DB->get_records('ose_notification', ['campaignid' => $this->campaign->id], 'id') as $notification) {
            $result[$notification->type][] = (int) $notification->userid;
        }
        return $result;
    }

    /**
     * L'initiale ne peut être modifiée par aucune API : seule la publication y écrit, et ni une
     * nouvelle génération ni une nouvelle publication ne la change.
     */
    public function test_initial_is_immutable(): void {
        global $CFG, $DB;

        $this->deposit_sources();
        $this->generate();
        $DB->set_field('ose_source_line', 'status', 'ignored', ['status' => 'unmatched']);
        publisher::publish($this->campaign, publisher::SCOPE_AGENT, (int) $this->agents['Bélier']->id);
        $initial = $DB->get_records('ose_line_initial', null, 'id');

        // Une source modifiée et une régénération ne touchent pas l'initiale.
        $DB->execute("UPDATE {ose_source_line} SET data = REPLACE(data, 'Anatomie', 'Anatomie comparée')");
        $this->generate();
        $this->assertNotSame($initial, $DB->get_records('ose_prefill_line', ['agentid' => $this->agents['Bélier']->id]));
        $this->assertEquals($initial, $DB->get_records('ose_line_initial', null, 'id'));

        // La classe de publication n'offre aucune méthode d'écriture sur l'initiale.
        $methods = array_map(static function (\ReflectionMethod $method): string {
            return $method->getName();
        }, (new \ReflectionClass(publisher::class))->getMethods(\ReflectionMethod::IS_PUBLIC));
        sort($methods);
        $this->assertSame(['complement', 'initial_lines', 'preview', 'publish', 'published_agents', 'targets'], $methods);

        // Dans tout le module, seules la publication et la restauration d'une sauvegarde créent des
        // lignes initiales ; la suppression d'une instance et l'effacement des données personnelles
        // les suppriment ; le calcul des résultats, la vérification et le contrôle des justificatifs
        // de mission les lisent ; rien ne les modifie.
        $mentions = [];
        $root = $CFG->dirroot . '/mod/ose';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            $candidate = $file->getExtension() === 'php' && strpos($path, 'tests/') !== 0 && strpos($path, 'lang/') !== 0;
            if ($candidate && strpos(file_get_contents($file->getPathname()), 'ose_line_initial') !== false) {
                $mentions[] = $path;
            }
        }
        sort($mentions);
        $this->assertSame(['backup/moodle2/backup_ose_stepslib.php', 'backup/moodle2/restore_ose_stepslib.php',
            'classes/local/activity/mission_manager.php', 'classes/local/activity/proof.php',
            'classes/local/calc/result_store.php', 'classes/local/notification/mailer.php',
            'classes/local/prefill/publisher.php',
            'classes/local/verification/verification_manager.php', 'classes/local/verification/verification_view.php',
            'classes/privacy/provider.php', 'db/upgrade.php', 'lib.php'], $mentions);
        $update = '/(update_record|set_field\w*|execute)\(\s*[\'"]?(UPDATE\s+\{)?ose_line_initial/i';
        foreach ($mentions as $path) {
            $code = file_get_contents($root . '/' . $path);
            $this->assertDoesNotMatchRegularExpression($update, $code, $path);
            $inserts = substr_count($code, "insert_record('ose_line_initial'");
            $writers = ['classes/local/prefill/publisher.php', 'backup/moodle2/restore_ose_stepslib.php'];
            $this->assertSame(in_array($path, $writers, true) ? 1 : 0, $inserts, $path);
        }
        $publisher = file_get_contents($root . '/classes/local/prefill/publisher.php');
        $this->assertStringContainsString('private static function freeze(', $publisher);
    }

    /**
     * Deux publications lancées en même temps pour le même agent ne créent qu'une initiale et qu'un envoi.
     */
    public function test_concurrent_publication(): void {
        global $DB;

        $this->deposit_sources();
        $this->generate();
        $DB->set_field('ose_source_line', 'status', 'ignored', ['status' => 'unmatched']);
        $agent = $this->agents['Huet'];

        // Les verrous de la base sont réentrants dans une même connexion : ceux par fichier
        // tiennent lieu de deux processus distincts.
        global $CFG;
        $CFG->lock_factory = '\\core\\lock\\file_lock_factory';
        // La première publication tient le verrou de l'agent : la seconde ne fait rien.
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_prefill')->get_lock('ose_publish_' . $agent->id, 1);
        $this->assertNotFalse($lock);
        try {
            $result = publisher::publish($this->campaign, publisher::SCOPE_AGENT, (int) $agent->id);
            $this->assertSame(0, $result->published);
            $this->assertSame(1, $result->skipped);
        } finally {
            $lock->release();
        }
        $this->assertSame(0, $DB->count_records('ose_line_initial', ['agentid' => $agent->id]));
        $result = publisher::publish($this->campaign, publisher::SCOPE_AGENT, (int) $agent->id);
        $this->assertSame(1, $result->published);
        $count = $DB->count_records('ose_line_initial', ['agentid' => $agent->id]);
        $this->assertGreaterThan(0, $count);

        // Même sans verrou, la base refuse une seconde publication du même agent.
        try {
            $DB->insert_record('ose_publication', (object) ['campaignid' => $this->campaign->id, 'agentid' => $agent->id,
                'runid' => 0, 'scope' => 'agent', 'linecount' => 0, 'userid' => 0, 'timepublished' => time()]);
            $this->fail('The unique index must refuse a second publication.');
        } catch (\dml_write_exception $e) {
            $this->assertSame(1, $DB->count_records('ose_publication', ['agentid' => $agent->id]));
        }
        $this->assertSame($count, $DB->count_records('ose_line_initial', ['agentid' => $agent->id]));
        $this->assertSame(1, $DB->count_records('ose_notification', ['type' => 'published', 'userid' => $agent->userid]));
    }

    /**
     * Un complément de source après publication ajoute des lignes « ajoutées par l'établissement »,
     * notifiées une fois, sans écraser les modifications de l'agent.
     */
    public function test_complement_after_publication(): void {
        global $DB;

        $this->deposit_sources();
        $this->generate();
        $DB->set_field('ose_source_line', 'status', 'ignored', ['status' => 'unmatched']);
        $belier = $this->agents['Bélier'];
        publisher::publish($this->campaign, publisher::SCOPE_AGENT, (int) $belier->id);
        $initial = $DB->get_records('ose_line_initial', null, 'id');
        // L'agent corrige une ligne.
        $mine = $DB->get_record('ose_line', ['agentid' => $belier->id, 'ref' => 'COURS_00001']);
        $mine->data = json_encode(['intitule' => 'Anatomie', 'heures' => '3', 'commentaire' => 'Une heure de plus']);
        $DB->update_record('ose_line', $mine);

        // Nouveau dépôt de la source des cours : une ligne de plus pour l'agent, une ligne modifiée.
        $this->generator->create_accepted_batch($this->sources['S1'], [
            $this->line('Bélier', ['cursus' => '', 'module' => 'M1', 'title' => 'Anatomie', 'hours' => '2', 'hourtype' => 'CM',
                'context' => ''], [2026, 10, 5]),
            $this->line('Bélier', ['cursus' => '', 'module' => 'M3', 'title' => 'Embryologie', 'hours' => '1',
                'hourtype' => 'TD', 'context' => ''], [2027, 3, 10]),
        ]);
        $this->assertTrue(generator::requeue_if_needed($this->campaign));
        $run = generator::latest((int) $this->campaign->id);
        $this->assertTrue(generator::process((int) $run->id));

        $added = $DB->get_records('ose_line', ['agentid' => $belier->id, 'origin' => 'establishment']);
        $this->assertCount(1, $added);
        $this->assertSame('Embryologie', json_decode(reset($added)->data, true)['intitule']);
        $this->assertSame($mine->data, $DB->get_field('ose_line', 'data', ['id' => $mine->id]));
        // La ligne de la source précédente qui a disparu reste dans la déclaration de l'agent.
        $this->assertTrue($DB->record_exists('ose_line', ['agentid' => $belier->id, 'ref' => 'COURS_00002']));
        $this->assertEquals($initial, $DB->get_records('ose_line_initial', null, 'id'));
        $this->assertSame(1, $DB->count_records('ose_notification', ['type' => 'complement', 'userid' => $belier->userid]));

        // Une nouvelle génération n'ajoute ni ne notifie rien de plus.
        $this->generate();
        $this->assertCount(1, $DB->get_records('ose_line', ['agentid' => $belier->id, 'origin' => 'establishment']));
        $this->assertSame(1, $DB->count_records('ose_notification', ['type' => 'complement', 'userid' => $belier->userid]));
    }

    /**
     * Un document réimporté après la publication ne réécrit ni ne double une ligne de l'agent :
     * le changement est consigné, l'agent reprend les nouvelles valeurs sauf les siennes, ou les
     * garde ; tout est tracé (changement, historique de la ligne, journal).
     */
    public function test_reimport_keeps_agent_changes(): void {
        global $DB;

        $this->deposit_sources();
        $this->generate();
        $DB->set_field('ose_source_line', 'status', 'ignored', ['status' => 'unmatched']);
        $belier = $this->agents['Bélier'];
        publisher::publish($this->campaign, publisher::SCOPE_AGENT, (int) $belier->id);
        // L'agent corrige ses heures et commente.
        $mine = $DB->get_record('ose_line', ['agentid' => $belier->id, 'ref' => 'COURS_00001']);
        $data = json_decode($mine->data, true);
        $this->assertSame('Anatomie', $data['intitule']);
        $data['heures'] = '3';
        $data['commentaire'] = 'Une heure de plus';
        $mine->data = json_encode($data, JSON_UNESCAPED_UNICODE);
        $DB->update_record('ose_line', $mine);
        $before = $DB->count_records('ose_line', ['agentid' => $belier->id]);

        // Le document des cours est réimporté corrigé : même cours, autres heures, autre date.
        $this->generator->create_accepted_batch($this->sources['S1'], [
            $this->line('Bélier', ['cursus' => '', 'module' => 'M1', 'title' => 'Anatomie', 'hours' => '4', 'hourtype' => 'CM',
                'context' => ''], [2026, 10, 12]),
            $this->line('Bélier', ['cursus' => 'IUT', 'module' => 'M2', 'title' => 'Statistiques', 'hours' => '3',
                'hourtype' => 'TD', 'context' => ''], [2026, 10, 6]),
        ]);
        $this->generate();

        // Rien n'est ajouté ni réécrit : la ligne de l'agent est intacte, le changement est consigné.
        $this->assertSame($before, $DB->count_records('ose_line', ['agentid' => $belier->id]));
        $this->assertSame($mine->data, $DB->get_field('ose_line', 'data', ['id' => $mine->id]));
        $changes = source_changes::for_agent((int) $this->campaign->id, (int) $belier->id, true);
        $this->assertCount(1, $changes);
        $change = reset($changes);
        $this->assertSame(source_changes::KIND_CHANGED, $change->kind);
        $this->assertEquals($mine->id, $change->lineid);
        $this->assertNotSame('COURS_00001', $change->newref);
        $preview = source_changes::preview($change, $DB->get_record('ose_line', ['id' => $mine->id]));
        $this->assertSame(['line' => '3', 'source' => '4', 'kept' => true], $preview['heures']);
        $this->assertFalse($preview['date']['kept']);
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'line_source_changed', 'objectid' => $change->id]));

        // Une génération de plus ne consigne ni n'ajoute rien de nouveau.
        $this->generate();
        $this->assertSame(1, $DB->count_records('ose_line_change', ['agentid' => $belier->id]));
        $this->assertSame($before, $DB->count_records('ose_line', ['agentid' => $belier->id]));

        // Seul l'agent décide, et seulement déclaration ouverte.
        try {
            source_changes::decide($this->campaign, (int) $change->id, true, (int) $this->users['Lenoir']->id);
            $this->fail('Seul l\'agent décide.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:linenotyours', $e->errorcode);
        }
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_DECLARATION, ['id' => $this->campaign->id]);
        $DB->set_field('ose_campaign', 'declarationsdue', time() + WEEKSECS, ['id' => $this->campaign->id]);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->setUser($this->users['Bélier']);
        $sink = $this->redirectEvents();
        $decided = source_changes::decide($campaign, (int) $change->id, true, (int) $this->users['Bélier']->id);
        $this->assertSame(source_changes::STATE_APPLIED, $decided->state);
        $events = array_filter($sink->get_events(), static function ($event): bool {
            return $event instanceof \mod_ose\event\line_source_decided;
        });
        $sink->close();
        $this->assertCount(1, $events, 'La décision est un événement Moodle.');
        $applied = $DB->get_field('ose_line', 'data', ['id' => $mine->id]);
        // Double clic, ou second onglet : la décision n'est pas rejouée (audit T1).
        try {
            source_changes::decide($campaign, (int) $change->id, false, (int) $this->users['Bélier']->id);
            $this->fail('Un changement déjà décidé ne se décide pas deux fois.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:changedecided', $e->errorcode);
        }
        $this->assertSame($applied, $DB->get_field('ose_line', 'data', ['id' => $mine->id]));
        $after = $DB->get_record('ose_line', ['id' => $mine->id]);
        $values = json_decode($after->data, true);
        $this->assertSame('3', $values['heures'], 'Une valeur modifiée par l\'agent est gardée.');
        $this->assertSame('Une heure de plus', $values['commentaire']);
        $this->assertSame('2026-10-12', $values['date'], 'Une valeur que l\'agent n\'avait pas touchée est reprise.');
        $this->assertSame($change->sourcedata, $after->origdata);
        $this->assertEqualsCanonicalizing(['heures', 'commentaire'], source_changes::agent_fields($after));
        $this->assertTrue($DB->record_exists('ose_line_history', ['lineid' => $mine->id, 'action' => 'source',
            'userid' => $this->users['Bélier']->id]));
        $this->assertSame(0, source_changes::pending_count((int) $campaign->id, (int) $belier->id));

        // Le cours disparaît de la source : signalé une fois, la ligne reste.
        $this->setAdminUser();
        $this->generator->create_accepted_batch($this->sources['S1'], [
            $this->line('Bélier', ['cursus' => 'IUT', 'module' => 'M2', 'title' => 'Statistiques', 'hours' => '3',
                'hourtype' => 'TD', 'context' => ''], [2026, 10, 6]),
        ]);
        $this->generate();
        $this->generate();
        $removed = $DB->get_records('ose_line_change', ['lineid' => $mine->id, 'kind' => source_changes::KIND_REMOVED]);
        $this->assertCount(1, $removed);
        $this->assertTrue($DB->record_exists('ose_line', ['id' => $mine->id]));
        $this->setUser($this->users['Bélier']);
        $noted = source_changes::decide($campaign, (int) reset($removed)->id, true, (int) $this->users['Bélier']->id);
        $this->assertSame(source_changes::STATE_KEPT, $noted->state, 'Une disparition se prend en note, sans rien changer.');
        $this->assertSame($after->data, $DB->get_field('ose_line', 'data', ['id' => $mine->id]));
    }

    /**
     * Dossier permanent activé : les formations et expertises de l'an passé ne sont pas reprises
     * dans la déclaration (le dossier les garde), les autres rubriques reprises le sont toujours.
     */
    public function test_permanent_rubrics_not_carried(): void {
        global $CFG;

        $preset = config_manager::import_json(file_get_contents($CFG->dirroot . '/mod/ose/db/presets/2025-2026.json'));
        $this->generator->create_config($this->campaign, self::with_permanent($preset, 'formations,expertises'));
        $this->deposit_sources();
        $run = $this->generate();
        $this->assertSame(generator::STATE_DONE, $run->state);
        $this->assertEquals(24, $run->linecount);
        $carried = [];
        foreach ($this->lines() as $agentlines) {
            foreach ($agentlines as [$rubric, , , $flags]) {
                if (strpos((string) $flags, 'previous') !== false) {
                    $carried[$rubric] = ($carried[$rubric] ?? 0) + 1;
                }
            }
        }
        $this->assertArrayNotHasKey('formations', $carried);
        $this->assertArrayNotHasKey('expertises', $carried);
        $this->assertArrayHasKey('coordination', $carried);
    }

    /**
     * Une ligne de source dont la rubrique n'est pas au paramétrage n'est pas écrite, mais elle est
     * comptée par rubrique et rapportée par la génération (audit R3), sans compte double à la reprise.
     */
    public function test_lines_without_rubric_are_counted(): void {
        global $DB;

        $run = generator::queue($this->campaign, (int) $GLOBALS['USER']->id);
        $context = new \mod_ose\local\prefill\run_context($this->campaign, $run);
        $agent = $DB->get_record('ose_agent', ['campaignid' => $this->campaign->id], '*', IGNORE_MULTIPLE);
        $before = $DB->count_records('ose_line');
        foreach ([1, 2] as $position) {
            $this->assertNull($context->store(
                $agent,
                'rubrique_absente',
                'test:' . $position,
                'S1',
                null,
                'source',
                ['intitule' => 'Ligne ' . $position],
                [],
                []
            ));
        }
        $this->assertSame($before, $DB->count_records('ose_line'));
        $this->assertSame(['rubrique_absente' => 2], $context->skipped);
        $this->assertSame([], generator::skipped($run));

        $this->assertTrue(generator::process((int) $run->id));
        $this->assertSame([], generator::skipped(generator::latest((int) $this->campaign->id)), 'Jeu livré : rien d\'écarté.');
    }
}
