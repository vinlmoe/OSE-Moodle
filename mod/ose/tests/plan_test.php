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
use mod_ose\local\declaration\line_rules;
use mod_ose\local\plan\plan_manager;
use mod_ose\local\plan\plan_options;
use mod_ose\local\prefill\generator;
use mod_ose\local\prefill\settings;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\sourcedef_manager;

/**
 * Tests de la saisie par l'enseignant et du prévisionnel amont : lots par enseignant,
 * restrictions, acceptation d'office, validation par la direction, préremplissage sans doublon.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\plan\plan_manager
 * @covers    \mod_ose\local\plan\plan_matcher
 * @covers    \mod_ose\local\source\batch_manager
 * @covers    \mod_ose\local\source\sourcedef_manager
 * @covers    \mod_ose\local\prefill\generator
 * @covers    \mod_ose\local\plan\plan_options
 */
final class plan_test extends \advanced_testcase {
    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \stdClass Campagne précédente, validée. */
    private $previous;

    /** @var \stdClass[] Agents par nom de famille. */
    private $agents = [];

    /** @var \stdClass[] Comptes, par nom de famille. */
    private $users = [];

    /** @var \stdClass Agent Lenoir de la campagne précédente. */
    private $oldagent;

    /** @var \stdClass Source « Master extérieur » saisie par l'enseignant. */
    private $self;

    /**
     * Deux campagnes : la précédente validée, la courante avec deux enseignants qui ont un compte.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectMessages();
        global $CFG, $DB;

        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $preset = config_manager::import_json(file_get_contents($CFG->dirroot . '/mod/ose/db/presets/2025-2026.json'));

        $this->previous = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->previous, $preset);
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->previous->id]);
        $this->oldagent = $this->generator->create_agent($this->previous, ['lastname' => 'Lenoir', 'firstname' => 'Karim',
            'hrid' => 'M1']);

        $campaign = $this->generator->create_campaign($ose, ['previousid' => $this->previous->id]);
        $this->generator->create_config($campaign, $preset);
        foreach ([['Lenoir', 'Karim', 'M1'], ['Huet', 'Gaspard', 'M2']] as [$lastname, $firstname, $hrid]) {
            $this->users[$lastname] = $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => $firstname,
                'lastname' => $lastname]);
            $this->agents[$lastname] = $this->generator->create_agent($campaign, ['lastname' => $lastname,
                'firstname' => $firstname, 'hrid' => $hrid, 'userid' => $this->users[$lastname]->id]);
        }
        $this->self = sourcedef_manager::save($campaign, (object) ['sourcetype' => 'S1', 'title' => 'Master extérieur',
            'selfdeposit' => 1, 'restrictions' => "cursus = Master extérieur", 'mandatory' => 0]);
        $this->campaign = $this->generator->transition($campaign, campaign_manager::STATE_COLLECTE);
    }

    /**
     * Ligne de grille S1.
     *
     * @param string $cursus Cursus.
     * @param string $title Intitulé.
     * @param string $hours Heures.
     * @return array
     */
    private static function course(string $cursus, string $title, string $hours = '4'): array {
        return ['agent' => 'Nom saisi au hasard', 'cursus' => $cursus, 'module' => 'M1', 'title' => $title,
            'date' => '2026-10-12', 'hours' => $hours, 'hourtype' => 'CM',
            'context' => "Heures de l'établissement ou d'une formation co-accréditée"];
    }

    /**
     * Dépôt d'un enseignant pour lui-même.
     *
     * @param string $lastname Enseignant.
     * @param array $rows Lignes.
     * @return \stdClass Le lot après analyse.
     */
    private function deposit(string $lastname, array $rows): \stdClass {
        $this->setUser($this->users[$lastname]);
        $batch = $this->generator->create_batch($this->self, $rows, ['userid' => $this->users[$lastname]->id,
            'origin' => batch_manager::ORIGIN_GRID]);
        $this->setAdminUser();
        return $batch;
    }

    /**
     * Restrictions : lecture du texte saisi et contrôle d'une ligne.
     */
    public function test_restrictions(): void {
        $parsed = sourcedef_manager::parse_restrictions("cursus = Master extérieur ; IUT\nsans égal\nmodule=\n hourtype = CM");
        $this->assertSame(['cursus' => ['Master extérieur', 'IUT'], 'hourtype' => ['CM']], $parsed);
        $this->assertSame("cursus = Master extérieur ; IUT\nhourtype = CM", sourcedef_manager::format_restrictions($parsed));
        $this->assertSame([], sourcedef_manager::outside($parsed, ['cursus' => 'master EXTERIEUR', 'hourtype' => 'CM']));
        $this->assertSame(['cursus'], sourcedef_manager::outside($parsed, ['cursus' => 'Licence Pro', 'hourtype' => 'CM']));
        $this->assertNull($this->self->depositorid);
        $this->assertTrue(sourcedef_manager::is_self($this->self));
    }

    /**
     * Un lot par enseignant : aucun ne remplace l'autre ; conforme, il est accepté d'office ;
     * hors restriction, il attend le gestionnaire ; la ligne est toujours celle du déposant.
     */
    public function test_self_deposit_batches(): void {
        global $DB;

        $lenoir = $this->deposit('Lenoir', [self::course('Master extérieur', 'Pharmacologie')]);
        $this->assertSame(batch_manager::STATE_ACCEPTED, $lenoir->state);
        $this->assertSame('0', (string) $lenoir->decidedby);
        $line = $DB->get_record('ose_source_line', ['batchid' => $lenoir->id], '*', MUST_EXIST);
        $this->assertEquals($this->agents['Lenoir']->id, $line->agentid);
        $this->assertSame('ok', $line->status);

        $huet = $this->deposit('Huet', [self::course('Master extérieur', 'Anatomie'), self::course('Licence Pro', 'Chimie')]);
        $this->assertSame(batch_manager::STATE_CHECKED, $huet->state);
        $lines = array_values($DB->get_records('ose_source_line', ['batchid' => $huet->id], 'linenum'));
        $this->assertSame(['ok', 'anomaly'], array_column($lines, 'status'));
        $this->assertStringContainsString('Master extérieur', $lines[1]->messages);

        // Deux lots en vigueur : un par enseignant.
        $current = batch_manager::current_batches([$this->self->id]);
        $this->assertEqualsCanonicalizing([$lenoir->id, $huet->id], array_column($current, 'id'));

        // Le nouveau dépôt de Lenoir ne remplace que le sien.
        $again = $this->deposit('Lenoir', [self::course('Master extérieur', 'Pharmacologie', '6')]);
        $this->assertSame(batch_manager::STATE_REPLACED, $DB->get_field('ose_source_batch', 'state', ['id' => $lenoir->id]));
        $this->assertSame(batch_manager::STATE_CHECKED, $DB->get_field('ose_source_batch', 'state', ['id' => $huet->id]));
        $this->assertEquals($again->id, batch_manager::current_own((int) $this->self->id, (int) $this->users['Lenoir']->id)->id);

        // Chacun ne voit que son lot ; la source lui est proposée parce qu'il est agent.
        $context = \context_module::instance($this->get_cmid());
        $this->assertFalse(batch_manager::can_view($context, $huet, (int) $this->users['Lenoir']->id));
        $this->assertTrue(batch_manager::can_view($context, $again, (int) $this->users['Lenoir']->id));
        $this->assertArrayHasKey($this->self->id, \mod_ose\local\responsibility::sources_to_deposit(
            (int) $this->campaign->id,
            (int) $this->users['Huet']->id
        ));
        $outsider = $this->getDataGenerator()->create_user();
        $this->assertArrayNotHasKey($this->self->id, \mod_ose\local\responsibility::sources_to_deposit(
            (int) $this->campaign->id,
            (int) $outsider->id
        ));
    }

    /**
     * Module de cours de l'instance.
     *
     * @return int
     */
    private function get_cmid(): int {
        global $DB;

        $oseid = $DB->get_field('ose_campaign', 'oseid', ['id' => $this->campaign->id]);
        return (int) get_coursemodule_from_instance('ose', $oseid)->id;
    }

    /**
     * Lignes de la campagne précédente : deux reprises au prévisionnel, une non.
     *
     * @return \stdClass[] Lignes par clé.
     */
    private function previous_lines(): array {
        $lines = [];
        $lines['forecast'] = $this->generator->create_declaration_line($this->previous, $this->oldagent, ['cursus' => 'Master RAPC',
            'module' => 'R1', 'intitule' => 'Chimie', 'date' => '2025-03-01', 'heures' => '12', 'type_heure' => 'TD',
            'contexte' => "Heures de l'établissement ou d'une formation co-accréditée", 'realise' => 'Oui',
            'previsionnel' => 'Oui']);
        $lines['done'] = $this->generator->create_declaration_line($this->previous, $this->oldagent, ['cursus' => 'IUT',
            'module' => 'I1', 'intitule' => 'Fini', 'heures' => '2', 'type_heure' => 'CM', 'realise' => 'Oui',
            'previsionnel' => 'Non']);
        $lines['coordination'] = $this->generator->create_declaration_line($this->previous, $this->oldagent, [
            'module' => 'Chimie générale', 'annee' => 'A1', 'heures_etudiantes' => '40', 'realise' => 'Oui'], 'coordination');
        $lines['coordination2'] = $this->generator->create_declaration_line($this->previous, $this->oldagent, [
            'module' => 'Biochimie', 'annee' => 'A2', 'heures_etudiantes' => '30', 'realise' => 'Oui'], 'coordination');
        return $lines;
    }

    /**
     * Préremplissage administratif, saisie de l'enseignant, validation par la direction.
     */
    public function test_plan_workflow(): void {
        global $DB;

        $old = $this->previous_lines();
        campaign_manager::plan_transition((int) $this->campaign->id, campaign_manager::PLAN_FERME, campaign_manager::PLAN_SAISIE);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->assertSame(3, plan_manager::prefill($campaign));
        $this->assertSame(0, plan_manager::prefill($campaign), 'Relancé, il n\'ajoute rien.');

        $agent = $this->agents['Lenoir'];
        $lines = plan_manager::lines((int) $campaign->id, (int) $agent->id);
        $byref = [];
        foreach ($lines as $line) {
            $byref[$line->prevref] = $line;
            $this->assertSame(plan_manager::LINE_ADMIN, $line->state);
        }
        $this->assertEqualsCanonicalizing(
            [$old['forecast']->ref, $old['coordination']->ref, $old['coordination2']->ref],
            array_keys($byref)
        );
        $data = (array) json_decode($byref[$old['forecast']->ref]->data, true);
        $this->assertSame('', $data['date'], 'La date de l\'an passé ne vaut pas.');
        $this->assertArrayNotHasKey('realise', $data);
        $this->assertArrayNotHasKey('previsionnel', $data);

        $rules = new line_rules(new settings((int) $campaign->id));
        $this->setUser($this->users['Lenoir']);
        // Modifiée puis rendue à l'origine : redevient la proposition.
        $line = $byref[$old['forecast']->ref];
        [$saved] = plan_manager::update($campaign, $line, $rules, ['heures' => '20'] + $data);
        $this->assertSame(plan_manager::LINE_PENDING, $saved->state);
        [$saved] = plan_manager::update($campaign, $saved, $rules, $data);
        $this->assertSame(plan_manager::LINE_ADMIN, $saved->state);
        [$modified] = plan_manager::update($campaign, $saved, $rules, ['heures' => '20'] + $data);
        [$added, $errors] = plan_manager::add($campaign, $agent, $rules, 'enseignement', ['cursus' => 'Master extérieur',
            'module' => 'M1', 'intitule' => 'Pharmacologie', 'heures' => '10', 'type_heure' => 'CM',
            'contexte' => "Heures de l'établissement ou d'une formation co-accréditée"]);
        $this->assertSame([], $errors);
        [, $errors] = plan_manager::add($campaign, $agent, $rules, 'enseignement', ['cursus' => 'Inconnu', 'heures' => 'x']);
        $this->assertArrayHasKey('cursus', $errors);
        $this->assertArrayHasKey('heures', $errors);
        plan_manager::delete($campaign, $byref[$old['coordination2']->ref]);
        // eqTD prévu : la formule de la rubrique, l'activité comptée comme réalisée.
        $eqtd = plan_manager::eqtd($rules, 'enseignement', (array) json_decode($added->data, true), $agent);
        $this->assertNotNull($eqtd);
        $this->assertGreaterThan(0, $eqtd);

        $plan = plan_manager::submit($campaign, $agent);
        $this->assertSame(plan_manager::PLAN_SUBMITTED, $plan->state);
        try {
            plan_manager::add($campaign, $agent, $rules, 'enseignement', ['heures' => '1']);
            $this->fail('Un prévisionnel soumis ne se modifie plus.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:plannotopen', $e->errorcode);
        }
        $this->assertSame(3, $DB->count_records('ose_plan_line', ['planid' => $plan->id, 'state' => plan_manager::LINE_PENDING]));

        // La direction : refuser la modification rend la proposition ; valider l'ajout et la suppression.
        $this->setAdminUser();
        $back = plan_manager::decide($campaign, $DB->get_record('ose_plan_line', ['id' => $modified->id]), false, 'Trop');
        $this->assertSame(plan_manager::LINE_ADMIN, $back->state);
        $this->assertSame($back->origdata, $back->data);
        try {
            plan_manager::decide($campaign, $back, true);
            $this->fail('Une ligne décidée ne se décide plus.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:plandecided', $e->errorcode);
        }
        plan_manager::decide($campaign, $DB->get_record('ose_plan_line', ['id' => $added->id]), true);
        $this->assertSame(plan_manager::PLAN_SUBMITTED, $DB->get_field('ose_plan', 'state', ['id' => $plan->id]));
        plan_manager::decide($campaign, $DB->get_record('ose_plan_line', ['id' => $byref[$old['coordination2']->ref]->id]), true);
        $this->assertSame(plan_manager::PLAN_VALIDATED, $DB->get_field('ose_plan', 'state', ['id' => $plan->id]));

        $retained = plan_manager::retained((int) $campaign->id);
        $this->assertEqualsCanonicalizing(
            [$modified->id, $byref[$old['coordination']->ref]->id, $added->id],
            array_keys($retained)
        );
    }

    /**
     * Rappel par l'enseignant tant que la direction n'a rien décidé ; retour par la direction
     * avec un motif obligatoire, affiché et envoyé ; courriel à chaque ligne refusée.
     */
    public function test_plan_recall_and_give_back(): void {
        global $DB;

        $old = $this->previous_lines();
        campaign_manager::plan_transition((int) $this->campaign->id, campaign_manager::PLAN_FERME, campaign_manager::PLAN_SAISIE);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        plan_manager::prefill($campaign);
        $agent = $this->agents['Lenoir'];
        $user = $this->users['Lenoir'];
        $byref = [];
        foreach (plan_manager::lines((int) $campaign->id, (int) $agent->id) as $line) {
            $byref[$line->prevref] = $line;
        }
        $rules = new line_rules(new settings((int) $campaign->id));

        $this->setUser($user);
        $forecast = $byref[$old['forecast']->ref];
        $data = (array) json_decode($forecast->data, true);
        [$modified] = plan_manager::update($campaign, $forecast, $rules, ['heures' => '20'] + $data);
        plan_manager::delete($campaign, $byref[$old['coordination2']->ref]);
        $plan = plan_manager::submit($campaign, $agent);
        $this->assertTrue(plan_manager::can_recall($campaign, $plan));
        $plan = plan_manager::recall($campaign, $agent);
        $this->assertSame(plan_manager::PLAN_DRAFT, $plan->state);
        $this->assertSame('', plan_manager::given_back_reason($campaign, $plan), 'Un rappel n\'a pas de motif.');
        $this->assertSame(plan_manager::LINE_PENDING, $DB->get_field('ose_plan_line', 'state', ['id' => $modified->id]));
        $plan = plan_manager::submit($campaign, $agent);

        // Une ligne refusée : l'enseignant en reçoit le motif, et ne peut plus rappeler.
        $this->setAdminUser();
        $sink = $this->redirectMessages();
        plan_manager::decide($campaign, $DB->get_record('ose_plan_line', ['id' => $modified->id]), false, 'Volume trop élevé');
        $this->assertTrue($DB->record_exists('ose_notification', ['type' => 'planrefused', 'userid' => $user->id,
            'refkey' => $modified->id]));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Volume trop élevé', $messages[0]->fullmessage);
        $plan = $DB->get_record('ose_plan', ['id' => $plan->id]);
        $this->assertSame(plan_manager::PLAN_SUBMITTED, $plan->state);
        $this->assertFalse(plan_manager::can_recall($campaign, $plan));
        $this->setUser($user);
        try {
            plan_manager::recall($campaign, $agent);
            $this->fail('Rappel après une décision de la direction.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:plannotrecallable', $e->errorcode);
        }

        // Rendre exige un motif ; le motif est lu en tête du prévisionnel et part par courriel.
        $this->setAdminUser();
        try {
            plan_manager::give_back($campaign, $plan, '  ');
            $this->fail('Retour sans motif.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reasonrequired', $e->errorcode);
        }
        $this->assertSame(plan_manager::PLAN_SUBMITTED, $DB->get_field('ose_plan', 'state', ['id' => $plan->id]));
        $sink->clear();
        plan_manager::give_back($campaign, $plan, 'Ajoutez vos missions.');
        $plan = $DB->get_record('ose_plan', ['id' => $plan->id]);
        $this->assertSame(plan_manager::PLAN_DRAFT, $plan->state);
        $this->assertSame('Ajoutez vos missions.', plan_manager::given_back_reason($campaign, $plan));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int) $user->id, (int) $messages[0]->useridto);
        $this->assertStringContainsString('Ajoutez vos missions.', $messages[0]->fullmessage);
        // Un prévisionnel déjà rendu ne se rend pas deux fois (mise à jour conditionnelle).
        try {
            plan_manager::give_back($campaign, (object) ['id' => $plan->id, 'state' => plan_manager::PLAN_SUBMITTED,
                'agentid' => $agent->id], 'Encore');
            $this->fail('Retour d\'un prévisionnel déjà rendu.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:planstate', $e->errorcode);
        }
    }

    /**
     * Paramètres du gestionnaire : rubriques, droits, proposition, validation, date limite.
     */
    public function test_plan_options(): void {
        global $DB;

        $this->previous_lines();
        campaign_manager::plan_transition((int) $this->campaign->id, campaign_manager::PLAN_FERME, campaign_manager::PLAN_SAISIE);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $this->assertSame(plan_options::DEFAULTS, plan_options::get($campaign));

        // Proposition : seulement les lignes annoncées au prévisionnel, et la rubrique enseignement seule ouverte.
        plan_options::save($campaign, ['rubrics' => ['enseignement'], 'prefillrecurring' => 0, 'canadd' => 0, 'canedit' => 0,
            'validation' => 'bogus']);
        $options = plan_options::get($campaign);
        $this->assertSame(plan_options::VALIDATION_CHANGES, $options['validation'], 'Valeur inconnue : celle par défaut.');
        $this->assertSame(1, plan_manager::prefill($campaign));
        $agent = $this->agents['Lenoir'];
        $line = array_values(plan_manager::lines((int) $campaign->id, (int) $agent->id))[0];
        $this->assertSame('enseignement', $line->rubric);

        $rules = new line_rules(new settings((int) $campaign->id));
        $this->setUser($this->users['Lenoir']);
        $data = (array) json_decode($line->data, true);
        $forbiddens = [
            static function () use ($campaign, $agent, $rules): void {
                plan_manager::add($campaign, $agent, $rules, 'enseignement', ['heures' => '1']);
            },
            static function () use ($campaign, $line, $rules, $data): void {
                plan_manager::update($campaign, $line, $rules, ['heures' => '30'] + $data);
            },
        ];
        foreach ($forbiddens as $forbidden) {
            try {
                $forbidden();
                $this->fail('Interdit par les paramètres.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:plannotallowed', $e->errorcode);
            }
        }
        $this->assertFalse(plan_manager::allowed($campaign, 'add', 'coordination'));
        $this->assertTrue(plan_manager::allowed($campaign, 'delete', 'enseignement', $line));
        // Ses propres lignes, l'enseignant les reprend toujours.
        $this->assertTrue(plan_manager::allowed($campaign, 'edit', 'enseignement', (object) ['origin' => 'agent']));

        // Date limite passée et saisie fermée : plus rien ne se modifie.
        plan_options::save($campaign, ['deadline' => time() - DAYSECS, 'lockafterdeadline' => 1]);
        $this->assertFalse(plan_manager::editable($campaign, null));
        plan_options::save($campaign, ['deadline' => time() - DAYSECS]);
        $this->assertTrue(plan_manager::editable($campaign, null), 'Annoncée seulement, la date ne ferme rien.');

        // Toutes les lignes à valider : la proposition laissée telle quelle passe par la direction ; refusée, elle est écartée.
        plan_options::save($campaign, ['validation' => plan_options::VALIDATION_ALL]);
        $plan = plan_manager::submit($campaign, $agent);
        $this->assertSame(plan_manager::PLAN_SUBMITTED, $plan->state);
        $this->setAdminUser();
        $line = plan_manager::decide($campaign, $DB->get_record('ose_plan_line', ['id' => $line->id]), false, 'Non');
        $this->assertSame(plan_manager::LINE_REJECTED, $line->state);
        $this->assertSame(plan_manager::PLAN_VALIDATED, $DB->get_field('ose_plan', 'state', ['id' => $plan->id]));
        $this->assertSame([], plan_manager::retained((int) $campaign->id));

        // Aucune validation : l'ajout d'un autre enseignant est retenu dès la soumission.
        plan_options::save($campaign, ['validation' => plan_options::VALIDATION_NONE]);
        $other = $this->agents['Huet'];
        $this->setUser($this->users['Huet']);
        [$added] = plan_manager::add($campaign, $other, $rules, 'enseignement', ['cursus' => 'Master extérieur', 'module' => 'M2',
            'intitule' => 'Toxicologie', 'heures' => '6', 'type_heure' => 'CM',
            'contexte' => "Heures de l'établissement ou d'une formation co-accréditée"]);
        $this->assertSame(plan_manager::PLAN_VALIDATED, plan_manager::submit($campaign, $other)->state);
        $this->assertEquals([$added->id], array_keys(plan_manager::retained((int) $campaign->id)));

        // Fin d'année : sans « préremplit la déclaration », le prévisionnel validé ne sert pas.
        campaign_manager::plan_transition((int) $campaign->id, campaign_manager::PLAN_SAISIE, campaign_manager::PLAN_VALIDATION);
        campaign_manager::plan_transition((int) $campaign->id, campaign_manager::PLAN_VALIDATION, campaign_manager::PLAN_VALIDE);
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaign->id]);
        $this->assertTrue(plan_manager::in_force($campaign));
        plan_options::save($campaign, ['useinprefill' => 0]);
        $this->assertFalse(plan_manager::in_force($campaign));

        // Les paramètres suivent sur la campagne suivante, sans la date limite.
        plan_options::save($campaign, ['deadline' => time(), 'canadd' => 0, 'instructions' => 'Avant juin.']);
        $this->setAdminUser();
        $ose = $DB->get_record('ose', ['id' => $campaign->oseid], '*', MUST_EXIST);
        $next = $this->generator->create_campaign($ose, ['label' => '2027-2028', 'startdate' => make_timestamp(2027, 9, 1),
            'enddate' => make_timestamp(2028, 8, 31), 'previousid' => $campaign->id]);
        $carried = plan_options::get($next);
        $this->assertSame(0, $carried['deadline']);
        $this->assertSame(0, $carried['canadd']);
        $this->assertSame('Avant juin.', $carried['instructions']);
    }

    /**
     * Préremplissage de fin d'année : la source l'emporte sur la ligne prévue qu'elle retrouve,
     * la ligne prévue non retrouvée est préremplie, la reprise ne double pas le prévisionnel.
     */
    public function test_prefill_uses_plan(): void {
        global $DB;

        $old = $this->previous_lines();
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        campaign_manager::plan_transition((int) $campaign->id, campaign_manager::PLAN_FERME, campaign_manager::PLAN_SAISIE);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        plan_manager::prefill($campaign);
        $agent = $this->agents['Lenoir'];
        $rules = new line_rules(new settings((int) $campaign->id));
        $this->setUser($this->users['Lenoir']);
        [$added] = plan_manager::add($campaign, $agent, $rules, 'enseignement', ['cursus' => 'Master extérieur',
            'module' => 'M1', 'intitule' => 'Pharmacologie', 'heures' => '10', 'type_heure' => 'CM',
            'contexte' => "Heures de l'établissement ou d'une formation co-accréditée"]);
        $deleted = $DB->get_record('ose_plan_line', ['agentid' => $agent->id, 'prevref' => $old['coordination2']->ref]);
        plan_manager::delete($campaign, $deleted);
        plan_manager::submit($campaign, $agent);
        $this->setAdminUser();
        foreach ($DB->get_records('ose_plan_line', ['state' => plan_manager::LINE_PENDING]) as $line) {
            plan_manager::decide($campaign, $line, true);
        }
        foreach (
            [campaign_manager::PLAN_SAISIE => campaign_manager::PLAN_VALIDATION,
                campaign_manager::PLAN_VALIDATION => campaign_manager::PLAN_VALIDE] as $from => $to
        ) {
            campaign_manager::plan_transition((int) $campaign->id, $from, $to);
        }

        // Continuité : la grille de Lenoir reprend sa ligne prévue de Master extérieur.
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $rows = plan_manager::grid_rows($campaign, $this->self, $agent);
        $this->assertCount(1, $rows);
        $this->assertSame('Pharmacologie', $rows[0]['data']['title']);
        $this->assertSame('10', $rows[0]['data']['hours']);

        // Saisie de Lenoir : la même activité, avec sa date et ses heures réelles.
        $this->deposit('Lenoir', [self::course('Master extérieur', 'Pharmacologie', '4')]);
        $campaign = $this->generator->transition($campaign, campaign_manager::STATE_CONTROLE);
        $run = generator::queue($campaign, 0);
        $this->assertTrue(generator::process((int) $run->id));
        $lines = $DB->get_records('ose_prefill_line', ['campaignid' => $campaign->id, 'agentid' => $agent->id]);
        $byorigin = [];
        foreach ($lines as $line) {
            $data = (array) json_decode($line->data, true);
            $byorigin[$line->origin][] = [$line->rubric, $data['intitule'] ?? ($data['module'] ?? ''), $line->flags,
                $data['realise'] ?? ''];
        }
        // Source : Pharmacologie, une seule fois.
        $this->assertSame([['enseignement', 'Pharmacologie', '', 'Oui']], $byorigin[generator::ORIGIN_SOURCE]);
        // Prévisionnel : Chimie, non retrouvée alors que la rubrique est rechargée ; la coordination gardée.
        $this->assertEqualsCanonicalizing([
            ['enseignement', 'Chimie', 'plan,planmissing', 'A confirmer'],
            ['coordination', 'Chimie générale', 'plan', 'A confirmer'],
        ], $byorigin[generator::ORIGIN_PLAN]);
        // Reprise : rien, les deux coordinations sont portées par le prévisionnel (l'une supprimée).
        $this->assertArrayNotHasKey(generator::ORIGIN_PREVIOUS, $byorigin);
    }

    /**
     * Sans prévisionnel validé, la reprise de l'année précédente reste ce qu'elle était.
     */
    public function test_prefill_without_plan(): void {
        global $DB;

        $this->previous_lines();
        $campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_CONTROLE);
        $run = generator::queue($campaign, 0);
        $this->assertTrue(generator::process((int) $run->id));
        $origins = $DB->get_fieldset_select('ose_prefill_line', 'origin', 'campaignid = ?', [$campaign->id]);
        $this->assertSame([generator::ORIGIN_PREVIOUS, generator::ORIGIN_PREVIOUS], $origins);
        $this->assertNotContains('plan', array_column((array) json_decode($run->stages, true), 'kind'));
    }

    /**
     * Machine d'états du prévisionnel amont : avance, retour motivé, rien après la clôture.
     */
    public function test_plan_transitions(): void {
        $id = (int) $this->campaign->id;
        $this->assertSame(campaign_manager::PLAN_FERME, $this->campaign->planstate);
        try {
            campaign_manager::plan_transition($id, campaign_manager::PLAN_FERME, campaign_manager::PLAN_VALIDE);
            $this->fail('Pas de saut d\'état.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:transitionnotallowed', $e->errorcode);
        }
        campaign_manager::plan_transition($id, campaign_manager::PLAN_FERME, campaign_manager::PLAN_SAISIE);
        try {
            campaign_manager::plan_transition($id, campaign_manager::PLAN_SAISIE, campaign_manager::PLAN_FERME);
            $this->fail('Un retour en arrière demande un motif.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reasonrequired', $e->errorcode);
        }
        $campaign = campaign_manager::plan_transition($id, campaign_manager::PLAN_SAISIE, campaign_manager::PLAN_FERME, 'Erreur');
        $this->assertSame(campaign_manager::PLAN_FERME, $campaign->planstate);
        $this->assertGreaterThan(0, (int) $campaign->plantime);
    }

    /**
     * Version des lignes du prévisionnel : l'agent et la direction peuvent agir sur la même ligne ;
     * un envoi fait sur une version périmée est refusé, une décision sur une ligne changée aussi.
     */
    public function test_plan_line_stamp(): void {
        global $DB;

        campaign_manager::plan_transition((int) $this->campaign->id, campaign_manager::PLAN_FERME, campaign_manager::PLAN_SAISIE);
        $campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
        $agent = $this->agents['Lenoir'];
        $rules = new line_rules(new settings((int) $campaign->id));
        $values = ['cursus' => 'Master extérieur', 'module' => 'M1', 'intitule' => 'Pharmacologie', 'heures' => '10',
            'type_heure' => 'CM', 'contexte' => "Heures de l'établissement ou d'une formation co-accréditée"];
        $this->setUser($this->users['Lenoir']);
        [$line] = plan_manager::add($campaign, $agent, $rules, 'enseignement', $values);
        $shown = plan_manager::stamp($line);

        // Premier envoi sur la version affichée : accepté ; le second, parti du même affichage, refusé.
        [$saved] = plan_manager::update($campaign, $line, $rules, ['heures' => '12'] + $values, $shown);
        $this->assertNotSame($shown, plan_manager::stamp($saved));
        try {
            plan_manager::update($campaign, $line, $rules, ['heures' => '14'] + $values, $shown);
            $this->fail('Une version périmée ne doit pas recouvrir la ligne.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:planlinestale', $e->errorcode);
        }
        $this->assertStringContainsString('"12"', $DB->get_field('ose_plan_line', 'data', ['id' => $line->id]));
        try {
            plan_manager::delete($campaign, $line, $shown);
            $this->fail('Une suppression sur une version périmée est refusée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:planlinestale', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists('ose_plan_line', ['id' => $line->id]));

        // La direction décide sur ce qu'elle a vu : la ligne changée entre-temps n'est pas décidée.
        plan_manager::submit($campaign, $agent);
        $this->setAdminUser();
        campaign_manager::plan_transition((int) $campaign->id, campaign_manager::PLAN_SAISIE, campaign_manager::PLAN_VALIDATION);
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaign->id]);
        $pending = $DB->get_record('ose_plan_line', ['id' => $line->id]);
        try {
            plan_manager::decide($campaign, $pending, true, '', $shown);
            $this->fail('Une décision sur une version périmée est refusée.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:planlinestale', $e->errorcode);
        }
        $decided = plan_manager::decide($campaign, $pending, true, '', plan_manager::stamp($pending));
        $this->assertSame(plan_manager::LINE_VALIDATED, $decided->state);
    }
}
