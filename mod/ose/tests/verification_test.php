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

use mod_ose\local\activity\mission_manager;
use mod_ose\local\activity\proof;
use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\classifier;
use mod_ose\local\verification\decision_manager;
use mod_ose\local\verification\request_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\vocabulary;

/**
 * Vérification des déclarations : rapprochement, validation d'office, décisions, demandes de
 * confirmation, arbitrages manuels et clôture d'un agent.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\verification\verification_manager
 * @covers    \mod_ose\local\verification\decision_manager
 * @covers    \mod_ose\local\verification\request_manager
 * @covers    \mod_ose\local\verification\arbitration_manager
 * @covers    \mod_ose\local\verification\auto_validator
 * @covers    \mod_ose\local\verification\classifier
 * @covers    \mod_ose\local\verification\line_matcher
 * @covers    \mod_ose\task\auto_validate
 * @covers    \mod_ose\local\activity\proof
 */
final class verification_test extends \advanced_testcase {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Compte de l'agent. */
    private $user;

    /** @var \stdClass Agent. */
    private $agent;

    /** @var int Compteur des identifiants de lignes initiales. */
    private $counter = 0;

    /**
     * Campagne au préréglage 2025-2026 en vérification et un agent.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        $this->redirectEmails();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VERIFICATION, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->agent = $this->generator->create_agent($this->campaign, ['userid' => $this->user->id, 'hrid' => 'RH1']);
    }

    /**
     * Valeurs d'un cours : 4 h de TD dans l'établissement, réalisé.
     *
     * @param array $values Valeurs à changer.
     * @return array
     */
    private function teaching(array $values = []): array {
        return $values + ['cursus' => 'IUT', 'module' => 'M1', 'intitule' => 'Cours', 'date' => '', 'heures' => '4',
            'type_heure' => 'TD', 'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée',
            'heures_deplacement' => '', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''];
    }

    /**
     * Valeurs d'une ligne de chaque rubrique d'activité.
     *
     * @param string $rubric Rubrique.
     * @param array $values Valeurs à changer.
     * @return array
     */
    private function activity(string $rubric, array $values = []): array {
        $defaults = [
            'reunions' => ['instance' => 'Conseil', 'date' => '', 'lieu' => '', 'heures' => '3',
                'statut_reunion' => 'Elu (titulaire ou suppléant)', 'heures_deplacement' => '', 'presence' => 'Oui',
                'previsionnel' => 'Non', 'commentaire' => ''],
            'encadrement' => ['type_encadrement' => 'Enseignant référent', 'etudiant' => 'Dupont', 'titre' => 'Suivi',
                'date' => '', 'nombre' => '2', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''],
            'coordination' => ['module' => 'M1', 'annee' => 'A1', 'semestre' => 'S1', 'heures_etudiantes' => '100',
                'nb_enseignants' => '2', 'enseignant_exterieur' => 'Non', 'charge_edt' => 'Non', 'realise' => 'Oui',
                'previsionnel' => 'Non', 'commentaire' => ''],
            'visites' => ['cursus' => 'IUT', 'module' => 'M1', 'intitule' => 'Visite', 'date' => '', 'demi_journees' => '2',
                'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''],
            'innovation' => ['type_innovation' => 'Conception de ressources numériques', 'intitule' => 'Ressource',
                'heures' => '10', 'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''],
            'missions' => ['mission' => 'Référent', 'eqtd' => '5', 'renouveler' => 'Non', 'commentaire' => ''],
            'fc_chels' => ['formation' => 'FC1', 'intitule' => 'Module FC', 'date' => '', 'heures' => '4', 'type_heure' => 'TD',
                'contexte' => 'FC', 'financeur' => '', 'remuneree' => 'Oui', 'heures_deplacement' => '', 'realise' => 'Oui',
                'previsionnel' => 'Non', 'commentaire' => ''],
        ];
        return $values + $defaults[$rubric];
    }

    /**
     * Ligne initiale, comme la publication l'enregistre.
     *
     * @param array $data Valeurs.
     * @param string $rubric Rubrique.
     * @param \stdClass|null $agent Agent.
     * @return \stdClass
     */
    private function initial(array $data, string $rubric = 'enseignement', ?\stdClass $agent = null): \stdClass {
        global $DB;

        $agent = $agent ?? $this->agent;
        $id = $DB->insert_record('ose_line_initial', (object) ['campaignid' => $this->campaign->id, 'agentid' => $agent->id,
            'publicationid' => 0, 'rubric' => $rubric, 'ref' => 'INI-' . (++$this->counter), 'origin' => 'prefill',
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'eqtd' => null, 'flags' => '', 'timecreated' => time()]);
        return $DB->get_record('ose_line_initial', ['id' => $id]);
    }

    /**
     * Ligne déclarée, rattachée ou non à une ligne initiale.
     *
     * @param array $data Valeurs.
     * @param string $rubric Rubrique.
     * @param \stdClass|null $initial Ligne initiale.
     * @param \stdClass|null $agent Agent.
     * @return \stdClass
     */
    private function declared(
        array $data,
        string $rubric = 'enseignement',
        ?\stdClass $initial = null,
        ?\stdClass $agent = null
    ): \stdClass {
        global $DB;

        $agent = $agent ?? $this->agent;
        $line = $this->generator->create_declaration_line($this->campaign, $agent, $data, $rubric);
        if ($initial) {
            $DB->set_field('ose_line', 'initialid', $initial->id, ['id' => $line->id]);
        }
        return $DB->get_record('ose_line', ['id' => $line->id]);
    }

    /**
     * Ligne initiale et sa ligne déclarée.
     *
     * @param array $initial Valeurs initiales.
     * @param array $declared Valeurs déclarées.
     * @param string $rubric Rubrique.
     * @return \stdClass La ligne déclarée.
     */
    private function pair(array $initial, array $declared, string $rubric = 'enseignement'): \stdClass {
        return $this->declared($declared, $rubric, $this->initial($initial, $rubric));
    }

    /**
     * Dépose la déclaration de l'agent et lance la validation d'office.
     *
     * @param \stdClass|null $agent Agent.
     */
    private function submit(?\stdClass $agent = null): void {
        global $DB;

        $agent = $agent ?? $this->agent;
        $declaration = $this->generator->create_declaration($this->campaign, $agent);
        $DB->set_field('ose_declaration', 'state', declaration_manager::STATE_SUBMITTED, ['id' => $declaration->id]);
        $this->assertTrue(verification_manager::refresh_agent((int) $this->campaign->id, (int) $agent->id));
    }

    /**
     * Ligne en vérification d'une ligne déclarée.
     *
     * @param \stdClass $line Ligne déclarée.
     * @return \stdClass
     */
    private function row(\stdClass $line): \stdClass {
        global $DB;
        return $DB->get_record('ose_verif_line', ['lineid' => $line->id], '*', MUST_EXIST);
    }

    /**
     * Décide d'une ligne à sa version courante.
     *
     * @param \stdClass $line Ligne déclarée.
     * @param string $action Action.
     * @param string $circuit Circuit.
     * @param array $data Données.
     * @param string $reason Motif.
     * @return array Résultat de la décision.
     */
    private function decide(
        \stdClass $line,
        string $action,
        string $circuit = '',
        array $data = [],
        string $reason = 'Motif'
    ): array {
        $row = $this->row($line);
        return decision_manager::decide(
            $this->campaign,
            [$row->id => $row->version],
            $action,
            $circuit,
            $data,
            $reason,
            (int) get_admin()->id
        );
    }

    /**
     * Lignes comptées du jeu validé de l'agent, par identifiant de ligne en vérification.
     *
     * @return array[]
     */
    private function counted(): array {
        $counted = [];
        foreach (verification_manager::validated_lines((int) $this->campaign->id, (int) $this->agent->id) ?? [] as $line) {
            if ($line['counted']) {
                $counted[$line['id']] = $line;
            }
        }
        return $counted;
    }

    /**
     * Chaque nature d'écart, avec la clé de secours et le drapeau d'appariement incertain.
     */
    public function test_natures(): void {
        $identical = $this->pair($this->teaching(), $this->teaching());
        $base = $this->pair($this->teaching(), $this->teaching(['heures' => '2']));
        $type = $this->pair($this->teaching(), $this->teaching(['type_heure' => 'TP']));
        $typebase = $this->pair($this->teaching(), $this->teaching(['type_heure' => 'CM', 'heures' => '2']));
        $notrealised = $this->pair($this->teaching(), $this->teaching(['realise' => 'Par un autre enseignant']));
        $notthisyear = $this->pair($this->teaching(), $this->teaching(['realise' => 'Pas cette année (pour le prévisionnel)']));
        $added = $this->declared($this->teaching(['intitule' => 'Nouveau']));
        $deleted = $this->initial($this->teaching(['intitule' => 'Disparu']));
        // Déclaration importée sans identifiants : clé de secours module + intitulé + date.
        $this->initial($this->teaching(['intitule' => 'Clé']));
        $bykey = $this->declared($this->teaching(['intitule' => 'Clé', 'heures' => '3']));
        // Clé non unique : appariement par rang, signalé incertain.
        $this->initial($this->teaching(['intitule' => 'Double']));
        $this->initial($this->teaching(['intitule' => 'Double']));
        $double1 = $this->declared($this->teaching(['intitule' => 'Double']));
        $double2 = $this->declared($this->teaching(['intitule' => 'Double']));
        $this->submit();

        $this->assertSame(classifier::NATURE_IDENTICAL, $this->row($identical)->nature);
        $this->assertSame(classifier::NATURE_BASE, $this->row($base)->nature);
        $this->assertSame(classifier::NATURE_TYPE, $this->row($type)->nature);
        $this->assertSame(classifier::NATURE_TYPEBASE, $this->row($typebase)->nature);
        $this->assertSame(classifier::NATURE_NOTREALISED, $this->row($notrealised)->nature);
        $this->assertSame(classifier::NATURE_NOTREALISED, $this->row($notthisyear)->nature);
        $this->assertSame(classifier::NATURE_ADDED, $this->row($added)->nature);
        global $DB;
        $row = $DB->get_record('ose_verif_line', ['initialid' => $deleted->id, 'lineid' => 0], '*', MUST_EXIST);
        $this->assertSame(classifier::NATURE_DELETED, $row->nature);
        $this->assertSame(vocabulary::STATUS_NOTCOUNTED, $row->status);
        $this->assertSame(classifier::NATURE_BASE, $this->row($bykey)->nature);
        $this->assertEquals(0, $this->row($bykey)->uncertain);
        $this->assertEquals(1, $this->row($double1)->uncertain);
        $this->assertEquals(1, $this->row($double2)->uncertain);
        $this->assertSame(classifier::NATURE_IDENTICAL, $this->row($double1)->nature);
    }

    /**
     * Classement des lignes de cours.
     */
    public function test_categories(): void {
        $ssp = $this->declared($this->teaching());
        $summer = $this->declared($this->teaching(['type_heure' => 'TC été', 'intitule' => 'Été']));
        $surcharge = $this->declared($this->teaching(['contexte' => 'Heures Réalisées en surcharge RH', 'intitule' => 'RH']));
        $outside = $this->declared($this->teaching(['intitule' => 'Ailleurs',
            'contexte' => 'Heures pour une formation hors établissement rémunérées (pour informations)']));
        $notrealised = $this->declared($this->teaching(['realise' => 'Non', 'intitule' => 'Non']));
        $this->submit();

        $this->assertSame(vocabulary::CATEGORY_SSP, $this->row($ssp)->category);
        $this->assertSame(vocabulary::CATEGORY_SUMMER, $this->row($summer)->category);
        $this->assertSame(vocabulary::CATEGORY_SURCHARGE, $this->row($surcharge)->category);
        $this->assertSame(vocabulary::CATEGORY_OUTSIDE, $this->row($outside)->category);
        $this->assertSame(vocabulary::CATEGORY_NOTREALISED, $this->row($notrealised)->category);
    }

    /**
     * Heures d'enseignement : total SSP déclaré au plus égal à l'initial hors TC été — toutes les
     * lignes SSP validées « SSP » ; hors établissement « NonVerif », pour information.
     */
    public function test_teaching_rule_within_total(): void {
        $identical = $this->pair($this->teaching(), $this->teaching());
        $lower = $this->pair($this->teaching(['intitule' => 'B']), $this->teaching(['intitule' => 'B', 'heures' => '2']));
        $type = $this->pair($this->teaching(['intitule' => 'C']), $this->teaching(['intitule' => 'C', 'type_heure' => 'TP']));
        $elsewhere = $this->teaching(['intitule' => 'Ailleurs',
            'contexte' => 'Heures pour une formation hors établissement rémunérées (pour informations)']);
        $outside = $this->pair($elsewhere, $elsewhere);
        // Hors établissement mais absente de l'initiale : ligne ajoutée, donc « A vérifier ».
        $addedoutside = $this->declared(['intitule' => 'Ailleurs 2'] + $elsewhere);
        $this->submit();

        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($addedoutside)->status);
        foreach ([$identical, $lower, $type] as $line) {
            $row = $this->row($line);
            $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status, $row->nature);
            $this->assertSame('ssp', $row->circuit);
            $this->assertSame(vocabulary::SOURCE_AUTO, $row->source);
        }
        $row = $this->row($outside);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status);
        $this->assertSame('non_verif', $row->circuit);
        $counted = $this->counted();
        $this->assertArrayHasKey($this->row($identical)->id, $counted);
        $this->assertArrayNotHasKey($row->id, $counted);
    }

    /**
     * Au-delà du total initial : seules les lignes identiques sont validées ; une ligne ajoutée
     * ou en hausse reste « A vérifier ».
     */
    public function test_teaching_rule_beyond_total(): void {
        $identical = $this->pair($this->teaching(), $this->teaching());
        $higher = $this->pair($this->teaching(['intitule' => 'B']), $this->teaching(['intitule' => 'B', 'heures' => '8']));
        $added = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();

        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($identical)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($higher)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($added)->status);
        // Le déclaré dépasse l'initial de plus de 10 % : l'agent est signalé.
        $record = verification_manager::agent_record((int) $this->campaign->id, (int) $this->agent->id);
        $this->assertEquals(1, $record->alert);
    }

    /**
     * Rubriques d'activité : présentes dans l'initiale avec une valeur non supérieure → « SSP » ;
     * en hausse ou ajoutées → « A vérifier ».
     *
     * @return array
     */
    public static function activity_provider(): array {
        return [
            'réunion' => ['reunions', 'heures', '2', '5'],
            'encadrement' => ['encadrement', 'nombre', '1', '4'],
            'coordination' => ['coordination', 'heures_etudiantes', '80', '200'],
            'visite' => ['visites', 'demi_journees', '1', '4'],
            'mission' => ['missions', 'eqtd', '3', '8'],
        ];
    }

    /**
     * Règles des rubriques d'activité comparées ligne à ligne.
     *
     * @dataProvider activity_provider
     * @param string $rubric Rubrique.
     * @param string $field Champ de base.
     * @param string $lower Valeur inférieure à l'initiale.
     * @param string $higher Valeur supérieure.
     */
    public function test_activity_rules(string $rubric, string $field, string $lower, string $higher): void {
        $same = $this->pair($this->activity($rubric), $this->activity($rubric), $rubric);
        $down = $this->pair($this->activity($rubric), $this->activity($rubric, [$field => $lower]), $rubric);
        $up = $this->pair($this->activity($rubric), $this->activity($rubric, [$field => $higher]), $rubric);
        $added = $this->declared($this->activity($rubric), $rubric);
        $this->submit();

        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($same)->status);
        $this->assertSame('ssp', $this->row($same)->circuit);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($down)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($up)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($added)->status);
    }

    /**
     * Mission à justifier : sans lettre ni description de l'activité, la ligne n'est validée ni
     * d'office ni par le validateur, seule ou en groupe ; le refus reste possible. Une fois le
     * justificatif versé, elle se valide comme les autres. Une mission sans justificatif exigé
     * n'est pas concernée.
     */
    public function test_mission_justification(): void {
        global $DB;

        $context = \context_module::instance(get_coursemodule_from_instance('ose', $this->campaign->oseid)->id);
        $letter = mission_manager::save_mission($this->campaign, ['label' => 'Référent',
            'proofmode' => proof::MISSION_LETTER], 2);
        mission_manager::save_mission($this->campaign, ['label' => 'Tutorat', 'proofmode' => proof::MISSION_ACTIVITY], 2);
        mission_manager::save_mission($this->campaign, ['label' => 'Jury', 'proofmode' => proof::MISSION_EITHER], 2);
        mission_manager::save_mission($this->campaign, ['label' => 'Forfait'], 2);
        $this->assertSame(proof::MISSION_LETTER, $DB->get_field('ose_mission', 'proofmode', ['id' => $letter]));
        try {
            mission_manager::save_mission($this->campaign, ['label' => 'Autre', 'proofmode' => 'photo'], 2);
            $this->fail('Justificatif inconnu accepté.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:missionproofmode', $e->errorcode);
        }

        $referent = $this->pair($this->activity('missions'), $this->activity('missions'), 'missions');
        $tutorat = $this->pair(
            $this->activity('missions', ['mission' => 'tutorat']),
            $this->activity('missions', ['mission' => 'tutorat']),
            'missions'
        );
        $jury = $this->pair(
            $this->activity('missions', ['mission' => 'Jury']),
            $this->activity('missions', ['mission' => 'Jury']),
            'missions'
        );
        $forfait = $this->pair(
            $this->activity('missions', ['mission' => 'Forfait']),
            $this->activity('missions', ['mission' => 'Forfait']),
            'missions'
        );
        $this->submit();

        // Le libellé est rapproché sans tenir compte de la casse.
        $this->assertSame(proof::MISSION_ACTIVITY, proof::mission_mode($tutorat));
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($referent)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($tutorat)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($jury)->status);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($forfait)->status);
        $this->assertEqualsCanonicalizing([(int) $referent->id => $referent->ref, (int) $tutorat->id => $tutorat->ref,
            (int) $jury->id => $jury->ref], proof::missions_missing(
                (int) $this->campaign->id,
                [$referent->id, $tutorat->id, $jury->id, $forfait->id]
            ));

        try {
            $this->decide($referent, vocabulary::ACTION_VALIDATE, 'ssp');
            $this->fail('Mission validée sans sa lettre.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:missionproofmissing', $e->errorcode);
            $this->assertStringContainsString($referent->ref, $e->getMessage());
        }
        try {
            $rows = $DB->get_records('ose_verif_line', ['agentid' => $this->agent->id, 'rubric' => 'missions']);
            decision_manager::decide_group($this->campaign, (int) $this->agent->id, 'missions', array_map(static function ($row) {
                return (int) $row->version;
            }, $rows), vocabulary::ACTION_VALIDATE, 'ssp', '', (int) get_admin()->id);
            $this->fail('Groupe validé avec des missions sans justificatif.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:missionproofmissing', $e->errorcode);
        }
        $this->decide($jury, vocabulary::ACTION_REFUSE, '', [], 'Mission non reconduite');
        $this->assertSame(vocabulary::STATUS_REFUSED, $this->row($jury)->status);

        // Une description ne vaut pas lettre ; la lettre lève le blocage, et la validation d'office
        // rejouée valide la ligne.
        $DB->set_field('ose_line', 'proofnote', 'Accueil des étudiants', ['id' => $referent->id]);
        $DB->set_field('ose_line', 'proofnote', '   ', ['id' => $tutorat->id]);
        verification_manager::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($referent)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($tutorat)->status);
        get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'mod_ose',
            'filearea' => proof::AREA, 'itemid' => $referent->id, 'filepath' => '/', 'filename' => 'lettre.pdf'], '%PDF');
        $DB->set_field('ose_line', 'proofnote', 'Suivi de six étudiants', ['id' => $tutorat->id]);
        verification_manager::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($referent)->status);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($tutorat)->status);
        $this->assertSame([], proof::missions_missing((int) $this->campaign->id, [$referent->id, $tutorat->id]));
        $record = $DB->get_record('ose_line', ['id' => $tutorat->id]);
        $html = proof::html(
            $context,
            verification_manager::tools((int) $this->campaign->id)->settings,
            $record,
            proof::lines_with_files((int) $context->id)
        );
        $this->assertStringContainsString('Suivi de six étudiants', $html);

        // Le justificatif exigé se retire du catalogue : la ligne n'en attend plus.
        mission_manager::save_mission($this->campaign, ['id' => $letter, 'label' => 'Référent'], 2);
        $this->assertSame(proof::MISSION_NONE, proof::mission_mode($referent));
    }

    /**
     * Innovation : comparaison sur le total plafonné de l'agent.
     */
    public function test_innovation_rule(): void {
        global $DB;

        // Ressources numériques : 3 eqTD par heure, plafonnées à 12 par agent.
        $initial = $this->initial($this->activity('innovation', ['heures' => '2']), 'innovation');
        $line = $this->declared($this->activity('innovation', ['heures' => '1']), 'innovation', $initial);
        $this->submit();
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($line)->status);

        $update = function (string $table, int $id, string $hours): void {
            global $DB;
            $DB->set_field($table, 'data', json_encode(
                $this->activity('innovation', ['heures' => $hours]),
                JSON_UNESCAPED_UNICODE
            ), ['id' => $id]);
            verification_manager::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        };
        // En hausse : 9 eqTD déclarés pour 6 initiaux.
        $update('ose_line', (int) $line->id, '3');
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($line)->status);
        // Les deux totaux atteignent le plafond : la hausse ne change pas le total plafonné.
        $DB->set_field('ose_line_initial', 'data', json_encode(
            $this->activity('innovation', ['heures' => '10']),
            JSON_UNESCAPED_UNICODE
        ), ['id' => $initial->id]);
        $update('ose_line', (int) $line->id, '400');
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($line)->status);
    }

    /**
     * FC / CHELS : groupe agent + cursus, circuit de financement reconnu ; un circuit inconnu
     * n'est jamais validé d'office.
     */
    public function test_fc_chels_rule(): void {
        $known = $this->pair($this->activity('fc_chels'), $this->activity('fc_chels', ['heures' => '3']), 'fc_chels');
        $notrealised = $this->pair(
            $this->activity('fc_chels', ['intitule' => 'B']),
            $this->activity('fc_chels', ['intitule' => 'B', 'realise' => 'Non']),
            'fc_chels'
        );
        $unknown = $this->pair(
            $this->activity('fc_chels', ['formation' => 'FC2', 'contexte' => 'Heure d\'une formation co-accréditée rémunérée']),
            $this->activity('fc_chels', ['formation' => 'FC2', 'contexte' => 'Heure d\'une formation co-accréditée rémunérée']),
            'fc_chels'
        );
        $over = $this->pair(
            $this->activity('fc_chels', ['formation' => 'FC3']),
            $this->activity('fc_chels', ['formation' => 'FC3', 'heures' => '9']),
            'fc_chels'
        );
        $this->submit();

        $row = $this->row($known);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status);
        $this->assertSame('fc', $row->circuit);
        $this->assertSame(vocabulary::STATUS_NOTCOUNTED, $this->row($notrealised)->status);
        $this->assertNotSame(vocabulary::STATUS_VALIDATED, $this->row($unknown)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($over)->status);
    }

    /**
     * TC été, surcharge RH et congé ne sont jamais validés sans action du validateur.
     */
    public function test_summer_surcharge_leave_need_validator(): void {
        global $DB;

        $DB->set_field('ose_agent', 'leaveeqtd', 48, ['id' => $this->agent->id]);
        $summer = $this->pair($this->teaching(['type_heure' => 'TC été']), $this->teaching(['type_heure' => 'TC été']));
        $surcharge = $this->pair(
            $this->teaching(['contexte' => 'Heures Réalisées en surcharge RH']),
            $this->teaching(['contexte' => 'Heures Réalisées en surcharge RH'])
        );
        $this->submit();
        verification_manager::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);

        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($summer)->status);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($surcharge)->status);
        $agent = $DB->get_record('ose_agent', ['id' => $this->agent->id]);
        $this->assertNull(verification_manager::validated_agent($agent)->leaveeqtd);
        $this->assertSame([], $this->counted());

        // Le validateur fixe l'eqTD de congé (P1) et décide des lignes.
        arbitration_manager::record(
            $this->campaign,
            (int) $this->agent->id,
            vocabulary::ARBITRATION_LEAVE,
            ['eqtd' => '40'],
            'Congé de maternité',
            (int) get_admin()->id
        );
        $this->assertEquals(40, verification_manager::validated_agent($agent)->leaveeqtd);
        $this->decide($summer, vocabulary::ACTION_VALIDATE, 'tc_ete', [], '');
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($summer)->status);
        $this->assertSame('tc_ete', $this->row($summer)->circuit);
        $this->assertSame(vocabulary::SOURCE_LINE, $this->row($summer)->source);
    }

    /**
     * Une ligne dont l'eqTD n'est pas calculable est « Incomplète » et ne peut pas être validée.
     */
    public function test_incomplete_never_validated(): void {
        $line = $this->pair($this->teaching(), $this->teaching(['heures' => '']));
        $this->submit();
        $row = $this->row($line);
        $this->assertNull($row->declaredeqtd);
        $this->assertSame(vocabulary::STATUS_INCOMPLETE, $row->status);

        $this->decide($line, vocabulary::ACTION_VALIDATE, 'ssp', [], '');
        $this->assertSame(vocabulary::STATUS_INCOMPLETE, $this->row($line)->status);
        $this->assertSame([], $this->counted());

        // Corrigée, elle peut l'être.
        $this->decide($line, vocabulary::ACTION_CORRECT, '', ['base' => '3']);
        $row = $this->row($line);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status);
        $this->assertNotNull($row->eqtd);
        $this->assertSame('3', json_decode($row->data, true)['values']['heures']);
    }

    /**
     * Rubriques dont une ligne non réalisée n'est jamais comptée.
     *
     * @return array
     */
    public static function notrealised_provider(): array {
        return [
            'enseignement' => ['enseignement', 'realise'],
            'fc_chels' => ['fc_chels', 'realise'],
            'réunion' => ['reunions', 'presence'],
            'encadrement' => ['encadrement', 'realise'],
            'coordination' => ['coordination', 'realise'],
            'visite' => ['visites', 'realise'],
            'innovation' => ['innovation', 'realise'],
        ];
    }

    /**
     * Une ligne non réalisée n'est jamais comptée, même validée, même ramenée à l'initiale,
     * même par une décision de groupe.
     *
     * @dataProvider notrealised_provider
     * @param string $rubric Rubrique.
     * @param string $field Champ de réalisation.
     */
    public function test_notrealised_never_counted(string $rubric, string $field): void {
        $data = $rubric === 'enseignement' ? $this->teaching() : $this->activity($rubric);
        $line = $this->pair($data, [$field => 'Non'] + $data, $rubric);
        $this->submit();
        $row = $this->row($line);
        $this->assertSame(classifier::NATURE_NOTREALISED, $row->nature);
        $this->assertSame(vocabulary::STATUS_NOTCOUNTED, $row->status);

        decision_manager::decide_group(
            $this->campaign,
            (int) $this->agent->id,
            $rubric,
            [$row->id => $row->version],
            vocabulary::ACTION_VALIDATE,
            'ssp',
            '',
            (int) get_admin()->id
        );
        $this->assertSame(vocabulary::STATUS_NOTCOUNTED, $this->row($line)->status);
        foreach ([vocabulary::ACTION_VALIDATE, vocabulary::ACTION_INITIAL] as $action) {
            $this->decide($line, $action, 'ssp');
            $this->assertSame(vocabulary::STATUS_NOTCOUNTED, $this->row($line)->status, $action);
            $this->assertSame([], $this->counted(), $action);
        }
    }

    /**
     * Décision de ligne > décision de groupe > validation d'office, et retour en arrière par
     * annulation.
     */
    public function test_priority(): void {
        global $DB;

        $auto = $this->pair($this->teaching(), $this->teaching());
        $other = $this->pair($this->teaching(['intitule' => 'B']), $this->teaching(['intitule' => 'B']));
        $this->submit();
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($auto)->status);

        $versions = [];
        foreach ([$auto, $other] as $line) {
            $versions[$this->row($line)->id] = $this->row($line)->version;
        }
        // Une ligne du groupe que la page n'a pas montrée fait refuser la décision groupée (audit G10).
        $partial = decision_manager::decide_group(
            $this->campaign,
            (int) $this->agent->id,
            'enseignement',
            array_slice($versions, 0, 1, true),
            vocabulary::ACTION_REFUSE,
            '',
            'Service non fait',
            (int) get_admin()->id
        );
        $this->assertSame([(int) $this->row($other)->id], array_keys($partial['refused']));
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($auto)->status, 'Rien n\'est décidé.');

        $group = decision_manager::decide_group(
            $this->campaign,
            (int) $this->agent->id,
            'enseignement',
            $versions,
            vocabulary::ACTION_REFUSE,
            '',
            'Service non fait',
            (int) get_admin()->id
        );
        $this->assertSame([], $group['refused']);
        $this->assertSame(vocabulary::STATUS_REFUSED, $this->row($auto)->status);
        $this->assertSame(vocabulary::SOURCE_GROUP, $this->row($auto)->source);
        $this->assertSame('non_valid', $this->row($auto)->circuit);

        $result = $this->decide($auto, vocabulary::ACTION_VALIDATE, 'fc', [], '');
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($auto)->status);
        $this->assertSame(vocabulary::SOURCE_LINE, $this->row($auto)->source);
        $this->assertSame(vocabulary::STATUS_REFUSED, $this->row($other)->status);

        // Annuler la décision de ligne rend la main au groupe, annuler le groupe à l'office.
        decision_manager::revoke($this->campaign, (int) $result['applied'][0], 'Erreur', (int) get_admin()->id);
        $this->assertSame(vocabulary::STATUS_REFUSED, $this->row($auto)->status);
        $groupid = (int) $DB->get_field('ose_verif_decision', 'id', ['scope' => vocabulary::DECISION_GROUP]);
        decision_manager::revoke($this->campaign, $groupid, 'Erreur', (int) get_admin()->id);
        $row = $this->row($auto);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status);
        $this->assertSame(vocabulary::SOURCE_AUTO, $row->source);
        $this->assertSame('ssp', $row->circuit);

        // Chaque décision garde son auteur, sa date et la valeur précédente.
        $decision = $DB->get_record('ose_verif_decision', ['id' => $result['applied'][0]]);
        $this->assertEquals(1, $decision->revoked);
        $this->assertSame(vocabulary::STATUS_REFUSED, json_decode($decision->previous, true)['status']);
    }

    /**
     * « Initiale » : une ligne modifiée reprend les valeurs de l'initiale, une ligne ajoutée est
     * refusée.
     */
    public function test_initial_action(): void {
        $modified = $this->pair($this->teaching(), $this->teaching(['heures' => '9', 'type_heure' => 'CM']));
        $added = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();

        $this->expect_reason_required(function () use ($modified): void {
            $this->decide($modified, vocabulary::ACTION_INITIAL, '', [], '');
        });
        $this->decide($modified, vocabulary::ACTION_INITIAL, '', [], 'Modification non justifiée');
        $row = $this->row($modified);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status);
        $values = json_decode($row->data, true)['values'];
        $this->assertSame('4', (string) $values['heures']);
        $this->assertSame('TD', $values['type_heure']);
        $this->assertEquals((float) $row->initialeqtd, (float) $row->eqtd);

        $this->decide($added, vocabulary::ACTION_INITIAL, '', [], 'Absente de l\'initiale');
        $row = $this->row($added);
        $this->assertSame(vocabulary::STATUS_REFUSED, $row->status);
        $this->assertSame('non_valid', $row->circuit);
        $this->assertArrayNotHasKey($row->id, $this->counted());
    }

    /**
     * Le motif est obligatoire pour toute décision autre que la validation simple.
     *
     * @param callable $call Décision sans motif.
     */
    private function expect_reason_required(callable $call): void {
        try {
            $call();
            $this->fail('Motif manquant accepté');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reasonrequired', $e->errorcode);
        }
    }

    /**
     * Destinations d'une ligne déplacée.
     *
     * @return array
     */
    public static function move_provider(): array {
        return [
            'encadrement' => ['encadrement', '2', 'Enseignant référent', 'nombre'],
            'visite' => ['visites', '3', '', 'demi_journees'],
            'réunion' => ['reunions', '2', 'Elu (titulaire ou suppléant)', 'heures'],
            'coordination' => ['coordination', '120', '', 'heures_etudiantes'],
            'innovation' => ['innovation', '6', 'Conception de ressources numériques', 'heures'],
        ];
    }

    /**
     * « Déplacée » vers une rubrique d'activité : eqTD recalculé avec le barème de la destination.
     *
     * @dataProvider move_provider
     * @param string $rubric Destination.
     * @param string $base Valeur de base.
     * @param string $type Type.
     * @param string $field Champ de base de la destination.
     */
    public function test_move_to_rubric(string $rubric, string $base, string $type, string $field): void {
        $line = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();

        $this->decide(
            $line,
            vocabulary::ACTION_MOVE,
            '',
            ['rubric' => $rubric, 'base' => $base, 'type' => $type],
            'Mauvaise rubrique'
        );
        $row = $this->row($line);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status);
        $data = json_decode($row->data, true);
        $this->assertSame($rubric, $data['rubric']);
        $this->assertSame($base, (string) $data['values'][$field]);
        $this->assertNotNull($row->eqtd);
        $this->assertNotEquals((float) $row->declaredeqtd, (float) $row->eqtd);
        $this->assertSame('ssp', $row->circuit);
        $this->assertArrayHasKey($row->id, $this->counted());
    }

    /**
     * « Déplacée » vers un autre circuit : la ligne garde sa rubrique et ses valeurs.
     */
    public function test_move_to_circuit(): void {
        $line = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();
        $this->decide($line, vocabulary::ACTION_MOVE, 'rapc', [], 'Financement RAPC');
        $row = $this->row($line);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status);
        $this->assertSame('rapc', $row->circuit);
        $this->assertSame('enseignement', json_decode($row->data, true)['rubric']);
        $this->assertEquals((float) $row->declaredeqtd, (float) $row->eqtd);
    }

    /**
     * Deux décisions concurrentes sur la même ligne : la seconde est refusée sans rien écraser.
     */
    public function test_concurrent_decisions(): void {
        $line = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();
        $row = $this->row($line);
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();

        $result = decision_manager::decide(
            $this->campaign,
            [$row->id => $row->version],
            vocabulary::ACTION_VALIDATE,
            'ssp',
            [],
            '',
            (int) $first->id
        );
        $this->assertCount(1, $result['applied']);
        $result = decision_manager::decide(
            $this->campaign,
            [$row->id => $row->version],
            vocabulary::ACTION_REFUSE,
            '',
            [],
            'Non',
            (int) $second->id
        );
        $this->assertSame([], $result['applied']);
        $this->assertSame((int) $first->id, (int) $result['refused'][$row->id]['userid']);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($line)->status);
    }

    /**
     * La validation d'office rejouée deux fois donne le même résultat, ne touche pas une ligne
     * décidée et retire une validation qui ne tient plus.
     */
    public function test_auto_validation_is_idempotent(): void {
        global $DB;

        $identical = $this->pair($this->teaching(), $this->teaching());
        $decided = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();
        $this->decide($decided, vocabulary::ACTION_REFUSE, '', [], 'Non justifiée');

        $before = $DB->get_records('ose_verif_line', null, 'id');
        verification_manager::queue((int) $this->campaign->id);
        $this->runAdhocTasks('\mod_ose\task\auto_validate');
        verification_manager::queue((int) $this->campaign->id, (int) $this->agent->id);
        $this->runAdhocTasks('\mod_ose\task\auto_validate');
        $this->assertEquals($before, $DB->get_records('ose_verif_line', null, 'id'));

        // L'agent déclare plus d'heures : la ligne n'est plus validée d'office ; la ligne décidée
        // garde sa décision.
        $DB->set_field(
            'ose_line',
            'data',
            json_encode($this->teaching(['heures' => '12']), JSON_UNESCAPED_UNICODE),
            ['id' => $identical->id]
        );
        verification_manager::refresh_agent((int) $this->campaign->id, (int) $this->agent->id);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($identical)->status);
        $this->assertSame(vocabulary::STATUS_REFUSED, $this->row($decided)->status);
        $this->assertSame(vocabulary::SOURCE_LINE, $this->row($decided)->source);
    }

    /**
     * Demande de confirmation : la réponse ne vaut pas décision ; une relance par 24 heures.
     */
    public function test_confirmation_request(): void {
        global $DB;

        $line = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();
        $this->assertArrayHasKey(vocabulary::RECIPIENT_AGENT, request_manager::recipients($this->campaign, $this->agent));
        $this->decide($line, vocabulary::ACTION_CONFIRM, '', ['recipient' => vocabulary::RECIPIENT_AGENT,
            'userid' => $this->user->id, 'question' => 'Avez-vous assuré ce cours ?'], 'Cours inconnu');
        $this->assertSame(vocabulary::STATUS_WAITING, $this->row($line)->status);
        $request = $DB->get_record('ose_confirm_request', ['verifid' => $this->row($line)->id], '*', MUST_EXIST);
        $this->assertSame(vocabulary::REQUEST_OPEN, $request->state);
        $this->assertCount(1, request_manager::for_user((int) $this->campaign->id, (int) $this->user->id));

        $now = time();
        request_manager::remind($this->campaign, (int) $request->id, $now);
        try {
            request_manager::remind($this->campaign, (int) $request->id, $now + HOURSECS);
            $this->fail('Deux relances en moins de 24 heures');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:verifreminded', $e->errorcode);
        }
        request_manager::remind($this->campaign, (int) $request->id, $now + DAYSECS + 1);

        try {
            request_manager::answer(
                $this->campaign,
                (int) $request->id,
                vocabulary::ANSWER_CONFIRMED,
                '',
                (int) get_admin()->id
            );
            $this->fail('Réponse d\'un autre que le destinataire');
        } catch (\required_capability_exception $e) {
            $this->assertInstanceOf(\required_capability_exception::class, $e);
        }
        request_manager::answer(
            $this->campaign,
            (int) $request->id,
            vocabulary::ANSWER_CONFIRMED,
            'Oui, en mai',
            (int) $this->user->id
        );
        $this->assertSame(vocabulary::REQUEST_ANSWERED, $DB->get_field('ose_confirm_request', 'state', ['id' => $request->id]));
        $this->assertSame(vocabulary::STATUS_WAITING, $this->row($line)->status);

        // Le validateur tranche : la demande est close.
        $this->decide($line, vocabulary::ACTION_VALIDATE, 'ssp', [], '');
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($line)->status);
        $this->assertSame(vocabulary::REQUEST_CLOSED, $DB->get_field('ose_confirm_request', 'state', ['id' => $request->id]));
    }

    /**
     * Arbitrages manuels : ligne MANUEL-…, remplacement, reclassement, ajustement, forçage ;
     * registre ; annulation ; modèle proposé l'année suivante, jamais rejoué.
     */
    public function test_arbitrations(): void {
        global $DB;

        $a = $this->pair($this->teaching(), $this->teaching(['heures' => '30']));
        $b = $this->pair($this->teaching(['intitule' => 'B']), $this->teaching(['intitule' => 'B', 'heures' => '30']));
        $c = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();
        $admin = (int) get_admin()->id;
        $agentid = (int) $this->agent->id;

        try {
            arbitration_manager::record($this->campaign, $agentid, vocabulary::ARBITRATION_MANUAL, [], '', $admin);
            $this->fail('Arbitrage sans motif');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reasonrequired', $e->errorcode);
        }

        // Ligne manuelle.
        $manual = arbitration_manager::record($this->campaign, $agentid, vocabulary::ARBITRATION_MANUAL, [
            'rubric' => 'missions', 'values' => ['mission' => 'Forfait de service', 'eqtd' => '12'], 'circuit' => 'ssp',
        ], 'Forfait sans dépôt', $admin, true);
        $this->assertStringStartsWith(vocabulary::MANUAL_PREFIX, $manual->ref);
        $row = $DB->get_record('ose_verif_line', ['arbitrationid' => $manual->id], '*', MUST_EXIST);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $row->status);
        $this->assertSame(vocabulary::SOURCE_ARBITRATION, $row->source);
        $this->assertEquals(12, (float) $row->eqtd);

        // Plafonnement : deux lignes remplacées par une ligne arbitrée, toujours visibles.
        $replace = arbitration_manager::record($this->campaign, $agentid, vocabulary::ARBITRATION_REPLACE, [
            'lines' => [$this->row($a)->id, $this->row($b)->id], 'rubric' => 'enseignement',
            'values' => $this->teaching(['intitule' => 'Plafond', 'heures' => '40']), 'circuit' => 'ssp',
        ], 'Volume plafonné', $admin);
        $this->assertSame(vocabulary::STATUS_REPLACED, $this->row($a)->status);
        $this->assertSame(vocabulary::STATUS_REPLACED, $this->row($b)->status);
        $counted = $this->counted();
        $this->assertArrayNotHasKey($this->row($a)->id, $counted);
        $arbitrated = $DB->get_record('ose_verif_line', ['arbitrationid' => $replace->id], '*', MUST_EXIST);
        $this->assertArrayHasKey($arbitrated->id, $counted);

        // Reclassement du circuit, puis forçage du refus.
        arbitration_manager::record($this->campaign, $agentid, vocabulary::ARBITRATION_RECLASS, [
            'lines' => [$this->row($c)->id], 'circuit' => 'ensv'], 'Financement ENSV', $admin);
        $this->assertSame('ensv', $this->row($c)->circuit);
        $this->assertSame(vocabulary::STATUS_VALIDATED, $this->row($c)->status);
        arbitration_manager::record($this->campaign, $agentid, vocabulary::ARBITRATION_FORCE, [
            'lines' => [$this->row($c)->id], 'action' => vocabulary::ACTION_REFUSE], 'Doublon', $admin);
        $this->assertSame(vocabulary::STATUS_REFUSED, $this->row($c)->status);

        // Plus d'ajustement global : chaque ligne doit être prévue.
        try {
            arbitration_manager::record($this->campaign, $agentid, vocabulary::ARBITRATION_ADJUST, [
                'eqtd' => '-3.5', 'label' => 'Ajustement', 'circuit' => 'ssp'], 'Total arbitré', $admin);
            $this->fail('Un ajustement global ne doit plus s\'enregistrer.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:verifarbitration', $e->errorcode);
        }

        // Registre, puis annulation du remplacement : les lignes d'origine reviennent.
        $register = arbitration_manager::register((int) $this->campaign->id, $agentid);
        $this->assertCount(4, $register);
        $this->assertSame('Forfait de service', $register[$manual->id]->title);
        arbitration_manager::revoke($this->campaign, (int) $replace->id, 'Erreur', $admin);
        $this->assertNotSame(vocabulary::STATUS_REPLACED, $this->row($a)->status);
        $this->assertCount(4, arbitration_manager::register((int) $this->campaign->id, $agentid));

        // L'année suivante, le modèle est proposé, pas rejoué.
        $next = $this->generator->create_campaign($DB->get_record('ose', ['id' => $this->campaign->oseid]), [
            'previousid' => $this->campaign->id, 'label' => '2026-2027']);
        $nextagent = $this->generator->create_agent($next, ['userid' => $this->user->id]);
        $models = arbitration_manager::models($next, $nextagent);
        $this->assertCount(1, $models);
        $this->assertSame((int) $manual->id, (int) reset($models)->id);
        $this->assertSame(0, $DB->count_records('ose_arbitration', ['campaignid' => $next->id]));
    }

    /**
     * Clôture d'un agent : validation forcée malgré des lignes en attente, exclues du paiement ;
     * réouverture avec motif.
     */
    public function test_validate_and_reopen_agent(): void {
        global $DB;

        $ok = $this->pair($this->teaching(), $this->teaching());
        $pending = $this->declared($this->teaching(['intitule' => 'Ajout', 'heures' => '1']));
        $this->submit();
        $admin = (int) get_admin()->id;
        $agentid = (int) $this->agent->id;

        try {
            verification_manager::validate_agent($this->campaign, $agentid, false, $admin);
            $this->fail('Agent validé malgré une ligne en attente');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:verifpending', $e->errorcode);
        }
        $excluded = verification_manager::validate_agent($this->campaign, $agentid, true, $admin);
        $this->assertSame([(int) $this->row($pending)->id], array_map('intval', array_keys($excluded)));
        $this->assertEquals(1, $this->row($pending)->excluded);
        $this->assertSame(vocabulary::AGENT_VALIDATED, verification_manager::agent_record(
            (int) $this->campaign->id,
            $agentid
        )->state);
        $this->assertSame(declaration_manager::STATE_VALIDATED, declaration_manager::get(
            (int) $this->campaign->id,
            $agentid
        )->state);
        $this->assertSame([(int) $this->row($ok)->id], array_keys($this->counted()));
        // Le jeu validé est calculé.
        $this->assertTrue($DB->record_exists('ose_result', ['campaignid' => $this->campaign->id, 'agentid' => $agentid,
            'kind' => campaign_calculator::KIND_VALIDATED]));

        // Agent validé : plus de décision ni de passe d'office.
        $this->assertFalse(verification_manager::refresh_agent((int) $this->campaign->id, $agentid));
        try {
            $this->decide($ok, vocabulary::ACTION_REFUSE, '', [], 'Non');
            $this->fail('Décision sur un agent validé');
        } catch (\moodle_exception $e) {
            $this->assertNotEmpty($e->errorcode);
        }

        try {
            verification_manager::reopen_agent($this->campaign, $agentid, ' ', $admin);
            $this->fail('Réouverture sans motif');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reasonrequired', $e->errorcode);
        }
        verification_manager::reopen_agent($this->campaign, $agentid, 'Pièce reçue', $admin);
        $this->assertSame(vocabulary::AGENT_PENDING, verification_manager::agent_record(
            (int) $this->campaign->id,
            $agentid
        )->state);
        $this->assertEquals(0, $this->row($pending)->excluded);
        $this->assertSame(vocabulary::STATUS_TOCHECK, $this->row($pending)->status);
    }

    /**
     * Campagne close : plus aucune décision.
     */
    public function test_closed_campaign(): void {
        global $DB;

        $line = $this->declared($this->teaching(['intitule' => 'Ajout']));
        $this->submit();
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_CLOTUREE, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->expectException(\moodle_exception::class);
        $this->decide($line, vocabulary::ACTION_VALIDATE, 'ssp', [], '');
    }
}
