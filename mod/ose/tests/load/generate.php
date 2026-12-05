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
 * Jeu de charge : un cours, une activité OSE et une campagne 2025-2026 en vérification, avec des
 * centaines d'agents ayant chacun une initiale, une déclaration déposée et corrigée, leur
 * vérification, une part validée (bilan, OSE individuels mis à disposition), des sources, des
 * missions et des instantanés de référents et de thèses. Réservé à un site de développement.
 *
 * php mod/ose/tests/load/generate.php --agents=300 --lines=100 [--reset]
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/ose/tests/generator/lib.php');

use mod_ose\local\activity\mission_manager;
use mod_ose\local\calc\recalc_manager;
use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\output\individual;
use mod_ose\local\verification\verification_manager;

[$options, $unrecognised] = cli_get_params(
    ['agents' => 300, 'lines' => 100, 'course' => 'OSELOAD', 'password' => 'Charge-2026!', 'state' => 'verification',
        'reset' => false,
        'help' => false],
    ['h' => 'help']
);
if ($options['help'] || $unrecognised) {
    echo "Jeu de charge mod_ose (site de développement uniquement).\n"
        . "  --agents=N   agents (300)\n  --lines=N    lignes d'enseignement par agent (100)\n"
        . "  --course=X   nom abrégé du cours (OSELOAD)\n  --password=X mot de passe des comptes de connexion\n"
        . "  --state=X    verification (deux agents sur trois validés) ou validee (tous validés, OSE individuels\n"
        . "               mis à disposition pour la moitié)\n  --reset      supprime d'abord le cours\n";
    exit(0);
}
if (!in_array($options['state'], [campaign_manager::STATE_VERIFICATION, campaign_manager::STATE_VALIDEE], true)) {
    cli_error('--state : verification ou validee.');
}
if (empty($CFG->debugdeveloper) && empty($CFG->allowloadgenerator)) {
    cli_error('Réservé à un site de développement (débogage DEVELOPER).');
}

\core\session\manager::set_user(get_admin());
$agents = max(1, (int) $options['agents']);
$lines = max(1, (int) $options['lines']);
$started = microtime(true);
$step = static function (string $text) use ($started): void {
    mtrace(sprintf('[%6.1f s] %s', microtime(true) - $started, $text));
};

if ($course = $DB->get_record('course', ['shortname' => $options['course']])) {
    if (!$options['reset']) {
        cli_error('Le cours ' . $options['course'] . ' existe : --reset pour le remplacer.');
    }
    delete_course($course, false);
    $step('Ancien cours supprimé');
}

$generator = new testing_data_generator();
/** @var mod_ose_generator $osegen */
$osegen = $generator->get_plugin_generator('mod_ose');
$course = $generator->create_course(['shortname' => $options['course'], 'fullname' => 'OSE — jeu de charge']);
foreach (['oseload_manager', 'oseload_validator'] as $username) {
    if ($old = $DB->get_record('user', ['username' => $username, 'deleted' => 0])) {
        delete_user($old);
    }
}
$manager = $generator->create_user(['username' => 'oseload_manager', 'firstname' => 'Gestion', 'lastname' => 'Charge',
    'password' => $options['password']]);
$validator = $generator->create_user(['username' => 'oseload_validator', 'firstname' => 'Valide', 'lastname' => 'Charge',
    'password' => $options['password']]);
$generator->enrol_user($manager->id, $course->id, 'editingteacher');
$generator->enrol_user($validator->id, $course->id, 'editingteacher');
$instance = $generator->create_module('ose', ['course' => $course->id, 'name' => 'Services (charge)']);
$campaign = $osegen->create_campaign($instance, ['label' => '2025-2026']);
$osegen->create_config($campaign, $osegen->config_fixture('preset:2025-2026'), 'Jeu de charge');
$step('Cours, activité et campagne');

// Départements et agents, chacun avec un compte.
$depts = [];
foreach (
    ['Anatomie', 'Biologie', 'Chirurgie', 'Clinique', 'Économie', 'Élevage', 'Hygiène', 'Médecine', 'Pathologie',
        'Physiologie'] as $name
) {
    $depts[] = $osegen->create_dept($campaign, ['name' => $name]);
}
$statuses = ['EC', 'EC', 'EC', 'PRAG', 'MCF', 'PR'];
$agentrecords = [];
for ($a = 1; $a <= $agents; $a++) {
    if ($old = $DB->get_record('user', ['username' => 'oseload_agent' . $a, 'deleted' => 0])) {
        delete_user($old);
    }
    // Seuls les premiers comptes servent à se connecter : un mot de passe chiffré coûte du temps.
    $login = $a <= 3 ? ['password' => $options['password']] : [];
    $user = $generator->create_user(['username' => 'oseload_agent' . $a, 'firstname' => 'Agent' . $a,
        'lastname' => 'Charge' . str_pad((string) $a, 4, '0', STR_PAD_LEFT)] + $login);
    $generator->enrol_user($user->id, $course->id, 'student');
    $agentrecords[] = $osegen->create_agent($campaign, ['userid' => $user->id, 'lastname' => $user->lastname,
        'firstname' => $user->firstname, 'email' => $user->email, 'hrid' => 'M' . (10000 + $a),
        'status' => $statuses[$a % count($statuses)], 'deptid' => $depts[$a % count($depts)]->id,
        'parttime' => $a % 17 === 0 ? 1 : 0, 'quota' => $a % 17 === 0 ? 80 : 100]);
}
$osegen->create_dept_head($depts[0], (int) $agentrecords[0]->userid);
$step($agents . ' agents');

// Sources : un lot accepté de réunions par département.
$sourcedef = $osegen->create_source_def($campaign, ['sourcetype' => 'S8', 'title' => 'Réunions (charge)',
    'depositorid' => $manager->id]);
$sourcelines = [];
foreach ($agentrecords as $index => $agent) {
    $sourcelines[] = ['agentid' => $agent->id, 'rawname' => $agent->lastname . ' ' . $agent->firstname,
        'data' => ['agent' => $agent->lastname . ' ' . $agent->firstname, 'title' => 'Conseil ' . ($index % 12),
            'date' => '2025-10-' . str_pad((string) (1 + $index % 28), 2, '0', STR_PAD_LEFT), 'hours' => '2']];
}
$osegen->create_accepted_batch($sourcedef, $sourcelines);
$step(count($sourcelines) . ' lignes de source');

// Initiale et déclaration : lignes insérées en masse, comme la publication les écrit.
$campaign = $osegen->transition($campaign, campaign_manager::STATE_DECLARATION);
$now = time();
// Valeurs admises du paramétrage : une valeur hors liste ferait signaler chaque ligne.
$preset = new \mod_ose\local\prefill\settings((int) $campaign->id);
$cursus = $preset->list((string) ($preset->field('enseignement', 'cursus')['list'] ?? 'cursus')) ?: [''];
$types = ['CM', 'TD', 'TP', 'TD', 'TP'];
foreach ($agentrecords as $a => $agent) {
    $publicationid = $DB->insert_record('ose_publication', (object) ['campaignid' => $campaign->id, 'agentid' => $agent->id,
        'runid' => 0, 'scope' => 'agent', 'linecount' => $lines + 1, 'userid' => $manager->id, 'timepublished' => $now]);
    declaration_manager::create((int) $campaign->id, (int) $agent->id, (int) $manager->id, $now);
    $initial = [];
    $working = [];
    for ($l = 0; $l < $lines; $l++) {
        $data = ['cursus' => $cursus[$l % count($cursus)], 'module' => 'UE' . ($l % 40), 'intitule' => 'Séance ' . $l,
            'date' => '', 'heures' => (string) (1 + $l % 4), 'type_heure' => $types[$l % count($types)],
            'contexte' => 'Heures de l\'établissement ou d\'une formation co-accréditée', 'heures_deplacement' => '',
            'realise' => 'Oui', 'previsionnel' => 'Non', 'commentaire' => ''];
        $ref = sprintf('ENS-%d-%d', $a, $l);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $initial[] = ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'publicationid' => $publicationid,
            'rubric' => 'enseignement', 'ref' => $ref, 'origin' => 'prefill', 'data' => $json, 'eqtd' => null, 'flags' => '',
            'timecreated' => $now];
        // Une ligne sur dix est corrigée par l'agent, une sur vingt n'a pas été réalisée.
        $declared = $data;
        if ($l % 10 === 3) {
            $declared['heures'] = (string) ((int) $data['heures'] + 1);
            $declared['commentaire'] = 'Séance supplémentaire';
        }
        if ($l % 20 === 7) {
            $declared['realise'] = 'Non';
            $declared['commentaire'] = 'Annulée';
        }
        $working[] = ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'rubric' => 'enseignement', 'ref' => $ref,
            'origin' => 'prefill', 'runid' => 0, 'data' => json_encode($declared, JSON_UNESCAPED_UNICODE), 'eqtd' => null,
            'flags' => '', 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => $agent->userid, 'origdata' => $json,
            'version' => 1, 'status' => '', 'changed' => $declared === $data ? 0 : 1];
    }
    $mission = ['mission' => 'Responsable UE' . ($a % 40), 'eqtd' => (string) (4 + $a % 9), 'renouveler' => 'Non'];
    $working[] = ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'rubric' => 'missions', 'ref' => 'MIS-' . $a,
        'origin' => 'agent', 'runid' => 0, 'data' => json_encode($mission, JSON_UNESCAPED_UNICODE), 'eqtd' => null,
        'flags' => '', 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => $agent->userid, 'origdata' => '',
        'version' => 1, 'status' => '', 'changed' => 1];
    $DB->insert_records('ose_line_initial', $initial);
    $DB->insert_records('ose_line', $working);
}
$step(($agents * ($lines + 1)) . ' lignes déclarées');

$run = recalc_manager::start((int) $campaign->id, 0, false);
recalc_manager::execute((int) $run->id);
$step('Recalcul des déclarations');

// Dépôt de toutes les déclarations sauf une sur quinze, puis vérification.
foreach ($agentrecords as $a => $agent) {
    if ($a % 15 !== 14) {
        $DB->set_field('ose_declaration', 'state', declaration_manager::STATE_SUBMITTED, ['campaignid' => $campaign->id,
            'agentid' => $agent->id]);
    }
}
$campaign = $osegen->transition($campaign, campaign_manager::STATE_VERIFICATION);
$tools = verification_manager::tools((int) $campaign->id);
foreach ($agentrecords as $agent) {
    verification_manager::refresh_agent((int) $campaign->id, (int) $agent->id, $tools);
}
$step('Vérification préparée');

// Agents validés (deux sur trois, ou tous) : bilan ; campagne validée : OSE individuels.
$validated = [];
$all = $options['state'] === campaign_manager::STATE_VALIDEE;
foreach ($agentrecords as $a => $agent) {
    if ($all || $a % 3 !== 2) {
        $osegen->validate_agent($campaign, $agent);
        $validated[] = $agent;
    }
}
$published = 0;
if ($all) {
    $campaign = $osegen->transition($campaign, campaign_manager::STATE_VALIDEE);
    $published = individual::publish(
        $campaign,
        array_slice($validated, 0, (int) ceil(count($validated) / 2)),
        (int) $manager->id
    );
}
$step(count($validated) . ' agents validés, ' . $published . ' OSE individuels mis à disposition');

// Missions (catalogue, quotes-parts, RIPEC C2).
// Une mission pour deux agents (50 % chacun), et une mission entière pour un agent sur cinq.
$mission = static function (int $m) use ($campaign, $manager): int {
    return mission_manager::save_mission($campaign, ['label' => 'Mission ' . $m, 'eqtd' => (string) (2 + $m % 10),
        'c2points' => (string) (5 * (1 + $m % 6)), 'c2group' => 'G' . (1 + $m % 3)], (int) $manager->id);
};
$shared = 0;
foreach ($agentrecords as $a => $agent) {
    if ($a % 2 === 0) {
        $shared = $mission(intdiv($a, 2));
    }
    mission_manager::assign($campaign, $shared, (int) $agent->id, '', '', (int) $manager->id, '50');
    if ($a % 5 === 0) {
        mission_manager::assign($campaign, $mission(1000 + $a), (int) $agent->id, '', '', (int) $manager->id);
    }
}
$step('Missions');

// Instantanés de référents de stage et de rôles de thèse, sans module lu.
$students = [];
for ($s = 1; $s <= 600; $s++) {
    $students[] = ['id' => 100000 + $s, 'name' => 'Étudiant ' . $s];
}
$referents = [];
$theses = [];
foreach ($students as $s => $student) {
    $agent = $agentrecords[$s % $agents];
    $referents[] = ['campaignid' => $campaign->id, 'stageid' => 1 + $s % 4, 'stagename' => 'A' . (1 + $s % 4) . ' 2025-2026',
        'studentid' => $student['id'], 'studentname' => $student['name'], 'teacherid' => $agent->userid,
        'teachername' => $agent->lastname . ' ' . $agent->firstname, 'agentid' => $agent->id, 'timesnapshot' => $now];
    if ($s % 3 === 0) {
        foreach (['director', 'president', 'member'] as $r => $role) {
            $holder = $agentrecords[($s + $r * 11) % $agents];
            $theses[] = ['campaignid' => $campaign->id, 'theseid' => 1, 'dossierid' => $s, 'studentid' => $student['id'],
                'studentname' => $student['name'], 'title' => $s % 30 === 0 ? '' : 'Thèse ' . $s,
                'confidential' => $s % 30 === 0 ? 1 : 0,
                'defensedate' => $now - $s * 3600, 'role' => $role, 'teacherid' => $holder->userid,
                'teachername' => $holder->lastname . ' ' . $holder->firstname, 'agentid' => $holder->id, 'timesnapshot' => $now];
        }
    }
}
$DB->insert_records('ose_referent', $referents);
$DB->insert_records('ose_thesis_role', $theses);
$step(count($referents) . ' référents, ' . count($theses) . ' rôles de thèse');

$cm = get_coursemodule_from_instance('ose', $instance->id, $course->id, false, MUST_EXIST);
mtrace('');
mtrace('cmid=' . $cm->id . ' campaignid=' . $campaign->id . ' agents=' . $agents . ' lignes=' . $DB->count_records(
    'ose_line',
    ['campaignid' => $campaign->id]
));
mtrace('Connexion : oseload_manager, oseload_validator, oseload_agent1 à 3 (mot de passe --password).');
