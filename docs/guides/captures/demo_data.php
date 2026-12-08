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

/**
 * Site de démonstration des guides : un établissement fictif, ses comptes, une campagne close et
 * une campagne en cours, amenée étape par étape le long du processus pour que les captures
 * montrent chaque écran dans l'état où l'utilisateur le trouve.
 *
 * Étapes, à jouer dans l'ordre sur un Moodle vide (aucune n'est prévue pour être rejouée) :
 *   base         comptes, cours, activité, campagne 2025-2026 close, campagne 2026-2027 en
 *                collecte avec ses sources attendues, des dépôts et les référentiels ;
 *   declaration  dépôts acceptés, préremplissage, publication, déclarations corrigées et soumises ;
 *   verification fermeture des déclarations, validation d'office, décisions, demande de
 *                confirmation, arbitrage ;
 *   validee      agents validés, OSE individuels mis à disposition, un appel.
 *
 * php docs/guides/captures/demo_data.php /chemin/vers/moodle/config.php --step=base [--ids=ids.json]
 *
 * Tous les noms sont fictifs. Mot de passe commun affiché à la fin.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

$configpath = $argv[1] ?? '';
if ($configpath === '' || !is_file($configpath)) {
    fwrite(STDERR, "Usage : php demo_data.php /chemin/vers/config.php --step=base|declaration|verification|validee\n");
    exit(1);
}
require($configpath);
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/ose/tests/generator/lib.php');

use mod_ose\local\activity\council_manager;
use mod_ose\local\activity\mission_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\line_editor;
use mod_ose\local\output\claim_manager;
use mod_ose\local\output\individual;
use mod_ose\local\prefill\generator;
use mod_ose\local\prefill\publisher;
use mod_ose\local\source\batch_manager;
use mod_ose\local\verification\arbitration_manager;
use mod_ose\local\verification\decision_manager;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\vocabulary;

[$options] = cli_get_params(['step' => '', 'ids' => '', 'password' => 'Demo-2026!'], []);
$steps = ['base', 'declaration', 'verification', 'validee'];
if (!in_array($options['step'], $steps, true)) {
    cli_error('--step : ' . implode(', ', $steps));
}
$idsfile = $options['ids'] !== '' ? $options['ids'] : $CFG->dataroot . '/ose_demo_ids.json';
$password = $options['password'];

// L'étape « base » crée les comptes : elle tourne en administrateur. Les suivantes agissent au
// nom de la gestionnaire, comme sur un vrai site : le journal le montre.
\core\session\manager::set_user($options['step'] === 'base' ? get_admin()
    : $DB->get_record('user', ['username' => 'gestion'], '*', MUST_EXIST));
// Aucun courriel ne part d'un site de démonstration.
set_config('noemailever', 1);
$data = new testing_data_generator();
/** @var mod_ose_generator $gen */
$gen = $data->get_plugin_generator('mod_ose');

/** Comptes : identifiant => [prénom, nom, rôle dans le cours, statut, campus, département]. */
const PEOPLE = [
    'gestion' => ['Camille', 'Martin', 'editingteacher', '', '', ''],
    'rh' => ['Hélène', 'Roux', 'editingteacher', '', '', ''],
    'direction' => ['Paul', 'Garnier', 'teacher', '', '', ''],
    'abelier' => ['Arnaud', 'Bélier', 'student', 'EC', 'Agro', 'D1'],
    'cdurand' => ['Clémence', 'Durand', 'student', 'PCEA', 'Veto', 'D2'],
    'ghuet' => ['Gaspard', 'Huet', 'student', 'EC', 'Veto', 'D2'],
    'ijoly' => ['Inès', 'Joly', 'student', 'EC', 'Veto', 'D2'],
    'klenoir' => ['Karim', 'Lenoir', 'student', 'PRAG', 'Agro', 'D1'],
    'lmoreau' => ['Laure', 'Moreau', 'student', 'EC', 'Agro', 'D1'],
    'mnavarro' => ['Mathis', 'Navarro', 'student', 'AERC', 'Veto', 'D2'],
    'nperrin' => ['Nora', 'Perrin', 'student', 'EC', 'Agro', 'D1'],
    'oquentin' => ['Olivier', 'Quentin', 'student', 'PCEA', 'Agro', 'D1'],
    'svidal' => ['Sarah', 'Vidal', 'student', 'EC', 'Veto', 'D2'],
];
/** Départements. */
const DEPTS = ['D1' => ['Productions animales', 'Agro'], 'D2' => ['Clinique des animaux de compagnie', 'Veto']];

/**
 * Identifiants enregistrés d'une étape à l'autre.
 *
 * @param string $file Fichier.
 * @return array
 */
function demo_ids(string $file): array {
    return is_file($file) ? json_decode(file_get_contents($file), true) : [];
}

/**
 * Relit une campagne.
 *
 * @param int $id Campagne.
 * @return stdClass
 */
function demo_campaign(int $id): stdClass {
    global $DB;
    return $DB->get_record('ose_campaign', ['id' => $id], '*', MUST_EXIST);
}

/**
 * Agents d'une campagne, par identifiant de connexion.
 *
 * @param int $campaignid Campagne.
 * @return stdClass[]
 */
function demo_agents(int $campaignid): array {
    global $DB;
    $agents = [];
    foreach ($DB->get_records('ose_agent', ['campaignid' => $campaignid]) as $agent) {
        $username = $DB->get_field('user', 'username', ['id' => $agent->userid]);
        $agents[$username] = $agent;
    }
    return $agents;
}

/**
 * Ligne de source telle que l'analyse l'aurait écrite.
 *
 * @param stdClass|null $agent Agent, nul pour une ligne qui ne désigne personne.
 * @param array $fields Champs.
 * @param array $date [année, mois, jour] ou vide.
 * @param array $extra Autres champs de ose_source_line.
 * @return array
 */
function demo_line(?stdClass $agent, array $fields, array $date = [], array $extra = []): array {
    return array_merge(['agentid' => $agent ? $agent->id : null, 'rawname' => $agent ? $agent->lastname . ' '
        . $agent->firstname : '', 'data' => $fields, 'linedate' => $date ? make_timestamp($date[0], $date[1], $date[2], 12) : 0,
        'nodate' => $date ? 0 : 1], $extra);
}

/**
 * Exécute les tâches ad hoc en attente (génération, validation d'office, envois…).
 */
function demo_run_tasks(): void {
    $now = time();
    while ($task = \core\task\manager::get_next_adhoc_task($now)) {
        try {
            $task->execute();
            \core\task\manager::adhoc_task_complete($task);
        } catch (Throwable $e) {
            \core\task\manager::adhoc_task_failed($task);
            mtrace('Tâche en échec : ' . get_class($task) . ' : ' . $e->getMessage());
        }
    }
}

/**
 * L'agent confirme ses lignes « A confirmer » (réalisé ou présence) avant de soumettre, comme il
 * le ferait dans sa déclaration.
 *
 * @param line_editor $editor Éditeur de la campagne.
 * @param stdClass $agent Agent.
 */
function demo_confirm_lines(line_editor $editor, stdClass $agent): void {
    global $DB;
    foreach ($DB->get_records('ose_line', ['campaignid' => $agent->campaignid, 'agentid' => $agent->id]) as $line) {
        $values = json_decode($line->data, true);
        $changed = false;
        foreach ($values as $field => $value) {
            if ($value === 'A confirmer') {
                $values[$field] = 'Oui';
                $changed = true;
            }
        }
        if ($changed) {
            // Une valeur préremplie modifiée se justifie en commentaire.
            $values['commentaire'] = trim(($values['commentaire'] ?? '') . ' Présent.');
            $result = $editor->save((int) $line->id, (int) $line->version, $values, (int) $agent->userid);
            if (!$result->saved) {
                mtrace('Ligne ' . $line->ref . ' non confirmée : ' . json_encode($result->errors, JSON_UNESCAPED_UNICODE));
            }
        }
    }
}

$ids = demo_ids($idsfile);
$started = microtime(true);
$step = static function (string $text) use ($started): void {
    mtrace(sprintf('[%5.1f s] %s', microtime(true) - $started, $text));
};

switch ($options['step']) {
    case 'base':
        if ($DB->record_exists('course', ['shortname' => 'OSE-DEMO'])) {
            cli_error('Le site est déjà peuplé : partez d\'un Moodle vide.');
        }
        set_config('forcetimezone', 'Europe/Paris');
        set_config('lang', 'fr');
        $course = $data->create_course(['shortname' => 'OSE-DEMO', 'fullname' => 'Service d\'enseignement 2026-2027']);
        $users = [];
        foreach (PEOPLE as $username => [$firstname, $lastname, $role]) {
            $users[$username] = $data->create_user(['username' => $username, 'firstname' => $firstname,
                'lastname' => $lastname, 'email' => $username . '@example.com', 'password' => $password, 'lang' => 'fr']);
            $data->enrol_user($users[$username]->id, $course->id, $role);
        }
        $ose = $data->create_module('ose', ['course' => $course->id, 'name' => 'Obligations de service',
            'intro' => 'Collecte des sources, déclarations et vérification des obligations de service d\'enseignement.']);
        $preset = $gen->config_fixture('preset:2025-2026');
        $step('Comptes, cours et activité');

        // Campagne 2025-2026 : validée, OSE individuels mis à disposition, puis close.
        $old = $gen->create_campaign($ose, ['label' => '2025-2026', 'startdate' => make_timestamp(2025, 9, 1),
            'enddate' => make_timestamp(2026, 8, 31)]);
        $gen->create_config($old, $preset, 'Jeu de paramètres 2025-2026');
        $olddepts = [];
        foreach (DEPTS as $code => [$name, $deptcampus]) {
            $olddepts[$code] = $gen->create_dept($old, ['name' => $name, 'campus' => $deptcampus]);
        }
        $oldagents = [];
        foreach (PEOPLE as $username => [$firstname, $lastname, , $status, $campus, $dept]) {
            if ($status === '') {
                continue;
            }
            $oldagents[$username] = $gen->create_agent($old, ['userid' => $users[$username]->id, 'lastname' => $lastname,
                'firstname' => $firstname, 'email' => $username . '@example.com', 'status' => $status, 'campus' => $campus,
                'deptid' => $olddepts[$dept]->id, 'hrid' => 'M' . (1000 + count($oldagents))]);
        }
        $old = $gen->transition($old, campaign_manager::STATE_VERIFICATION);
        foreach ($oldagents as $index => $agent) {
            $hours = 120 + 7 * strlen($index);
            $gen->create_validated_line($old, $agent, 'enseignement', ['intitule' => 'Enseignements de l\'année',
                'heures' => (string) $hours, 'type_heure' => 'TD', 'contexte' => 'Heures de l\'établissement ou d\'une '
                . 'formation co-accréditée', 'realise' => 'Oui'], 'ssp');
            $gen->create_validated_line($old, $agent, 'reunions', ['instance' => 'Conseil des études', 'heures' => '6',
                'presence' => 'Oui', 'statut_reunion' => 'Membre du département'], 'ssp');
            $gen->validate_agent($old, $agent);
        }
        $old = $gen->transition($old, campaign_manager::STATE_VALIDEE);
        individual::publish($old, array_values($oldagents), (int) $users['gestion']->id);
        // Délais d'appel échus : la campagne peut être close.
        $DB->set_field('ose_individual', 'timepublished', time() - 120 * DAYSECS, ['campaignid' => $old->id]);
        $DB->set_field('ose_individual', 'claimdue', time() - 60 * DAYSECS, ['campaignid' => $old->id]);
        $old = $gen->transition($old, campaign_manager::STATE_CLOTUREE);
        $step('Campagne 2025-2026 close');

        // Campagne 2026-2027 : en collecte.
        $campaign = $gen->create_campaign($ose, ['label' => '2026-2027', 'startdate' => make_timestamp(2026, 9, 1),
            'enddate' => make_timestamp(2027, 8, 31), 'previousid' => $old->id,
            'sourcesdue' => make_timestamp(2026, 12, 18), 'declarationsdue' => make_timestamp(2027, 1, 29),
            'verificationdue' => make_timestamp(2027, 3, 12)]);
        $gen->create_config($campaign, $preset, 'Reprise du jeu 2025-2026');
        $depts = [];
        foreach (DEPTS as $code => [$name, $deptcampus]) {
            $depts[$code] = $gen->create_dept($campaign, ['name' => $name, 'campus' => $deptcampus]);
        }
        $agents = [];
        foreach (PEOPLE as $username => [$firstname, $lastname, , $status, $campus, $dept]) {
            if ($status === '') {
                continue;
            }
            $agents[$username] = $gen->create_agent($campaign, ['userid' => $users[$username]->id, 'lastname' => $lastname,
                'firstname' => $firstname, 'email' => $username . '@example.com', 'status' => $status, 'campus' => $campus,
                'deptid' => $depts[$dept]->id, 'hrid' => 'M' . (1000 + count($agents))]);
        }
        $DB->update_record('ose_agent', (object) ['id' => $agents['ijoly']->id, 'onleave' => 1,
            'leavestart' => make_timestamp(2026, 11, 2, 12), 'leaveend' => make_timestamp(2026, 11, 29, 12)]);
        $gen->create_dept_head($depts['D1'], (int) $users['abelier']->id);
        $gen->create_dept_head($depts['D2'], (int) $users['ghuet']->id);

        $sources = [
            'S1' => ['Cours hors emploi du temps — Productions animales', 'abelier', 'D1'],
            'S2' => ['Planning clinique — Animaux de compagnie', 'ghuet', 'D2'],
            'S5' => ['Encadrements d\'étudiants', 'gestion', ''],
            'S6' => ['Calendrier des instances', 'gestion', ''],
            'S7' => ['Composition des groupes de travail', 'gestion', ''],
            'S8' => ['Réunions de département', 'abelier', 'D1'],
            'S9' => ['Offre de formation', 'gestion', ''],
            'C1' => ['Emploi du temps (Hyperplanning)', 'gestion', ''],
        ];
        $defs = [];
        foreach ($sources as $type => [$title, $depositor, $dept]) {
            $defs[$type] = $gen->create_source_def($campaign, ['sourcetype' => $type, 'title' => $title,
                'depositorid' => $users[$depositor]->id, 'deptid' => $dept !== '' ? $depts[$dept]->id : null,
                'duedate' => make_timestamp(2026, 12, 18)]);
        }
        $campaign = $gen->transition($campaign, campaign_manager::STATE_COLLECTE);

        // Sources déjà acceptées.
        $session = ['retained' => '1', 'counted' => '1', 'excluded' => '', 'signal' => '', 'cursus' => '', 'context' => '',
            'room' => 'Amphi 1', 'slot' => '08h00 - 10h00', 'hourtype' => 'CM', 'hours' => '2'];
        $c1 = [];
        $subjects = ['Physiologie', 'Anatomie', 'Zootechnie', 'Nutrition', 'Génétique', 'Pathologie'];
        $n = 0;
        foreach ($agents as $username => $agent) {
            for ($k = 0; $k < 4; $k++) {
                $n++;
                $day = 5 + ($n % 20);
                $c1[] = demo_line($agent, ['sessionid' => 'H' . $n, 'date' => sprintf('2026-10-%02d', $day),
                    'subject' => $subjects[$n % 6], 'teacher' => $agent->lastname . ' ' . $agent->firstname,
                    'hourtype' => ['CM', 'TD', 'TP', 'TD'][$k]] + $session, [2026, 10, $day]);
            }
        }
        $gen->create_accepted_batch($defs['C1'], $c1);
        $gen->create_accepted_batch($defs['S6'], [
            demo_line(null, ['instance' => 'Conseil des études', 'place' => 'Agro', 'duration' => '3'], [2026, 10, 12]),
            demo_line(null, ['instance' => 'Conseil des études', 'place' => 'Veto', 'duration' => '3'], [2027, 2, 8]),
            demo_line(null, ['instance' => 'Conseil d\'administration', 'place' => 'Agro', 'duration' => '4'], [2026, 11, 26]),
        ]);
        $gen->create_accepted_batch($defs['S7'], [
            demo_line($agents['cdurand'], ['instance' => 'Conseil des études', 'meetingstatus' => 'Elu (titulaire ou '
                . 'suppléant)', 'campus' => '']),
            demo_line($agents['lmoreau'], ['instance' => 'Conseil des études', 'meetingstatus' => 'Membre du GT', 'campus' => '']),
        ]);
        $gen->create_accepted_batch($defs['S5'], [
            demo_line($agents['ghuet'], ['supervisiontype' => 'Enseignant référent', 'student' => 'Élève A', 'count' => '3']),
            demo_line($agents['svidal'], ['supervisiontype' => 'Directeur de thèse ou 1er assesseur de thèse d\'exercice '
                . 'vétérinaire', 'student' => 'Élève B']),
        ]);
        $gen->create_accepted_batch($defs['S9'], [
            demo_line($agents['klenoir'], ['module' => 'Chimie générale', 'year' => 'A1', 'semester' => 'S1',
                'studenthours' => '50']),
            demo_line($agents['abelier'], ['module' => 'Anatomie', 'year' => 'A2', 'semester' => 'S3',
                'studenthours' => '20']),
        ]);
        // Dépôt du chef de service D1, analysé et en attente de décision : un nom n'est pas reconnu.
        $gen->create_batch($defs['S1'], [
            ['agent' => 'Bélier Arnaud', 'module' => 'M12', 'title' => 'Travaux pratiques de dissection',
                'date' => '2026-11-05', 'hours' => '4', 'hourtype' => 'TP'],
            ['agent' => 'Moreau Laure', 'module' => 'M14', 'title' => 'Visite d\'exploitation', 'date' => '2026-11-12',
                'hours' => '3', 'hourtype' => 'TD'],
            ['agent' => 'Perrin N.', 'module' => 'M14', 'title' => 'Visite d\'exploitation', 'date' => '2026-11-12',
                'hours' => '3', 'hourtype' => 'TD'],
        ], ['userid' => $users['abelier']->id, 'filename' => 'cours-hors-edt.xlsx']);
        // Dépôt du chef de service D2 rejeté : il doit le corriger.
        $rejected = $gen->create_batch($defs['S2'], [
            ['agent' => 'Huet Gaspard', 'activity' => 'Consultations', 'hours' => '120', 'service' => 'Médecine'],
            ['agent' => 'Vidal Sarah', 'activity' => 'Urgences', 'hours' => '', 'service' => 'Urgences'],
        ], ['userid' => $users['ghuet']->id, 'filename' => 'planning-clinique.xlsx']);
        batch_manager::reject((int) $rejected->id, 'Les heures de la deuxième ligne manquent : complétez la colonne '
            . '« Heures » et redéposez.');

        // Référentiels : missions et conseils.
        $mission = mission_manager::save_mission($campaign, ['label' => 'Direction des études', 'eqtd' => '48'],
            (int) $users['gestion']->id);
        mission_manager::assign($campaign, $mission, (int) $agents['nperrin']->id, '', 'Lettre de mission du 2 septembre',
            (int) $users['gestion']->id);
        $council = council_manager::save_council($campaign, ['name' => 'Conseil d\'administration', 'aliases' => 'CA'],
            (int) $users['gestion']->id);
        council_manager::save_member($campaign, $council, (int) $agents['oquentin']->id, 'Elu (titulaire ou suppléant)',
            make_timestamp(2025, 1, 1), make_timestamp(2028, 12, 31), '', (int) $users['gestion']->id);
        demo_run_tasks();

        $cm = get_coursemodule_from_instance('ose', $ose->id, $course->id, false, MUST_EXIST);
        $ids = ['cmid' => (int) $cm->id, 'courseid' => (int) $course->id, 'campaignid' => (int) $campaign->id,
            'oldcampaignid' => (int) $old->id, 'rejectedbatchid' => (int) $rejected->id,
            'pendingbatchid' => (int) batch_manager::current((int) $defs['S1']->id)->id];
        // Identifiants nommés pour les adresses du plan de captures : {agent_cdurand}, {def_S8}…
        foreach ($agents as $username => $agent) {
            $ids['agent_' . $username] = (int) $agent->id;
        }
        foreach ($defs as $code => $def) {
            $ids['def_' . $code] = (int) $def->id;
        }
        $step('Campagne 2026-2027 en collecte');
        break;

    case 'declaration':
        $campaign = demo_campaign($ids['campaignid']);
        $agents = demo_agents((int) $campaign->id);
        // Le nom non reconnu du dépôt S1 est rattaché, puis le dépôt accepté.
        $DB->set_field('ose_source_line', 'agentid', $agents['nperrin']->id, ['batchid' => $ids['pendingbatchid'],
            'status' => 'unmatched']);
        $DB->set_field('ose_source_line', 'status', 'ok', ['batchid' => $ids['pendingbatchid'], 'status' => 'unmatched']);
        batch_manager::accept((int) $ids['pendingbatchid']);
        $campaign = $gen->transition($campaign, campaign_manager::STATE_CONTROLE);
        $run = generator::queue($campaign, (int) $USER->id);
        generator::process((int) $run->id);
        demo_run_tasks();
        // Les propositions encore ouvertes et les noms non rattachés ne bloquent pas la démonstration.
        $DB->set_field('ose_source_line', 'status', 'ignored', ['campaignid' => $campaign->id, 'status' => 'unmatched']);
        $campaign = $gen->transition($campaign, campaign_manager::STATE_DECLARATION);
        $result = publisher::publish($campaign, publisher::SCOPE_ALL);
        demo_run_tasks();
        $step($result->published . ' déclarations publiées');

        // Déclarations : Durand corrige une ligne, en ajoute une et soumet ; Bélier et Huet soumettent.
        $editor = new line_editor($campaign);
        $durand = $agents['cdurand'];
        $userid = (int) $durand->userid;
        $line = $DB->get_records('ose_line', ['campaignid' => $campaign->id, 'agentid' => $durand->id,
            'rubric' => 'enseignement'], 'ref', '*', 0, 1);
        if ($line = reset($line)) {
            $values = json_decode($line->data, true);
            $values['heures'] = (string) ((float) ($values['heures'] ?? 2) + 1);
            $values['commentaire'] = 'Séance prolongée d\'une heure (examen pratique).';
            $editor->save((int) $line->id, (int) $line->version, $values, $userid);
        }
        $editor->add($userid, 'encadrement', ['type_encadrement' => 'Jury licence', 'etudiant' => 'Promotion LP 2027',
            'nombre' => '6', 'realise' => 'Oui'], false);
        foreach (['cdurand', 'abelier', 'ghuet', 'lmoreau'] as $username) {
            demo_confirm_lines($editor, $agents[$username]);
            declaration_manager::submit($campaign, $agents[$username], true, (int) $agents[$username]->userid);
        }
        demo_run_tasks();
        $step('Déclarations corrigées et soumises');
        break;

    case 'verification':
        $campaign = demo_campaign($ids['campaignid']);
        $agents = demo_agents((int) $campaign->id);
        $editor = new line_editor($campaign);
        foreach (['klenoir', 'oquentin', 'svidal'] as $username) {
            demo_confirm_lines($editor, $agents[$username]);
            declaration_manager::submit($campaign, $agents[$username], true, (int) $agents[$username]->userid);
        }
        $campaign = $gen->transition($campaign, campaign_manager::STATE_VERIFICATION);
        $gestion = (int) $DB->get_field('user', 'id', ['username' => 'gestion']);
        // Les déclarations non déposées sont traitées sur la base de l'initiale, comme le ferait le
        // gestionnaire depuis la liste des déclarations.
        foreach (['ijoly', 'mnavarro', 'nperrin'] as $username) {
            declaration_manager::treat_as_initial($campaign, $agents[$username], $gestion);
        }
        verification_manager::run_campaign((int) $campaign->id);
        demo_run_tasks();
        // Une ligne en attente de Durand lui est soumise par une demande de confirmation ; une
        // ligne d'un autre agent est validée telle que déclarée.
        $tools = verification_manager::tools((int) $campaign->id);
        $circuit = static function (stdClass $row) use ($tools): string {
            foreach ([(string) $row->circuit, (string) $row->autocircuit] as $value) {
                if ($value !== '' && isset($tools->circuits[$value])) {
                    return $value;
                }
            }
            return (string) array_key_first($tools->circuits);
        };
        $pending = array_values(verification_manager::pending((int) $campaign->id, (int) $agents['cdurand']->id));
        if (isset($pending[0])) {
            decision_manager::decide($campaign, [(int) $pending[0]->id => (int) $pending[0]->version],
                vocabulary::ACTION_CONFIRM, '', ['recipient' => vocabulary::RECIPIENT_AGENT,
                'userid' => (int) $agents['cdurand']->userid, 'question' => 'L\'emploi du temps indique 2 h de CM : '
                . 'pouvez-vous confirmer les 3 h déclarées ?'], 'Effectif à confirmer.', $gestion);
            $ids['requestid'] = (int) $DB->get_field_sql('SELECT MAX(id) FROM {ose_confirm_request} WHERE campaignid = ?',
                [$campaign->id]);
        }
        foreach (['abelier', 'ghuet', 'klenoir'] as $username) {
            $rows = array_values(verification_manager::pending((int) $campaign->id, (int) $agents[$username]->id));
            if ($rows) {
                decision_manager::decide($campaign, [(int) $rows[0]->id => (int) $rows[0]->version],
                    vocabulary::ACTION_VALIDATE, $circuit($rows[0]), [], 'Conforme au planning du service.', $gestion);
                break;
            }
        }
        // Congé de Joly : eqTD fixé par le validateur (règle P1, jamais automatique).
        try {
            arbitration_manager::record($campaign, (int) $agents['ijoly']->id, vocabulary::ARBITRATION_LEAVE,
                ['eqtd' => '24'], 'Arrêt maladie du 2 au 29 novembre : quatre semaines, 6 eqTD par semaine.', $gestion);
        } catch (moodle_exception $e) {
            mtrace('Arbitrage non enregistré : ' . $e->getMessage());
        }
        $step('Vérification engagée');
        break;

    case 'validee':
        $campaign = demo_campaign($ids['campaignid']);
        $agents = demo_agents((int) $campaign->id);
        $gestion = (int) $DB->get_field('user', 'id', ['username' => 'gestion']);
        foreach ($agents as $agent) {
            try {
                verification_manager::validate_agent($campaign, (int) $agent->id, true, $gestion);
            } catch (moodle_exception $e) {
                mtrace('Validation de ' . $agent->lastname . ' : ' . $e->getMessage());
            }
        }
        demo_run_tasks();
        $campaign = $gen->transition($campaign, campaign_manager::STATE_VALIDEE);
        $count = individual::publish($campaign, array_values(demo_agents((int) $campaign->id)), $gestion);
        demo_run_tasks();
        $agents = demo_agents((int) $campaign->id);
        claim_manager::open($campaign, $agents['cdurand'], 'Les heures de jury de licence n\'apparaissent pas dans mon OSE : '
            . 'pouvez-vous vérifier ?', (int) $agents['cdurand']->userid);
        $step($count . ' OSE individuels mis à disposition, un appel déposé');
        break;
}

file_put_contents($idsfile, json_encode($ids, JSON_PRETTY_PRINT));
mtrace('');
mtrace('Étape « ' . $options['step'] . ' » terminée. Identifiants : ' . $idsfile);
mtrace('Comptes : ' . implode(', ', array_keys(PEOPLE)) . ' ; mot de passe commun : ' . $password);
