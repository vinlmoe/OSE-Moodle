<?php
// Rejeu du préremplissage 2025-2026 sur les fichiers de la campagne. Voir README.md.
// Usage : php replay.php setup|agents|sources|resolve|generate|dump|controls|all
// Variables : MOODLE (racine de Moodle), OSE_SRC (dossier des fichiers sources),
// OSE_WORK (dossier de travail, hors du dépôt), HPRULES (règles Hyperplanning à charger).
define('CLI_SCRIPT', true);
require(getenv('MOODLE') . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\import\importer;
use mod_ose\local\import\preview;
use mod_ose\local\import\table_reader;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\source_importer;
use mod_ose\local\connector\hp_rules;
use mod_ose\local\connector\sync_manager;
use mod_ose\local\prefill\generator;

define('SRC', rtrim((string) getenv('OSE_SRC'), '/') . '/');
define('WORK', rtrim((string) getenv('OSE_WORK'), '/') . '/');
\core\session\manager::set_user(get_admin());
set_config('noemailever', 1);

$step = $argv[1] ?? 'all';

function out(string $s): void { echo $s, "\n"; }

/** Import d'un fichier par le parcours commun (aperçu puis confirmation). */
function run_import(\stdClass $campaign, importer $importer, string $path, ?array $mapping = null, bool $allsheets = false): array {
    $table = table_reader::read_file($path, basename($path), $allsheets);
    $record = preview::start($campaign, $importer, basename($path), $table);
    if ($mapping !== null) {
        $headers = (array) json_decode($record->headers, true);
        $map = [];
        foreach (array_keys($importer->fields()) as $field) {
            $map[$field] = -1;
            if (isset($mapping[$field])) {
                $idx = array_search($mapping[$field], $headers, true);
                if ($idx === false) {
                    throw new \Exception("Colonne introuvable {$mapping[$field]} parmi " . implode(' | ', $headers));
                }
                $map[$field] = $idx;
            }
        }
        $current = (array) json_decode($record->mapping, true);
        foreach ($current as $f => $i) {
            if (!isset($mapping[$f]) && $i >= 0) { $map[$f] = $i; }
        }
        $record = preview::set_mapping($record, $importer, $map);
    }
    $missing = preview::missing_required($importer, $record);
    if ($missing) {
        $headers = (array) json_decode($record->headers, true);
        throw new \Exception('Colonnes obligatoires non reconnues : ' . implode(', ', $missing) . ' ; en-têtes : '
            . implode(' | ', $headers));
    }
    $lines = preview::lines($record, $importer, $campaign);
    $summary = preview::summary($lines);
    $errors = [];
    foreach ($lines as $l) {
        if ($l['messages']) { $errors[] = $l['messages']; }
    }
    $result = preview::confirm($record, $importer, $campaign);
    return [$summary, $errors, $result];
}

/** Dépôt d'un fichier pour une source attendue, analyse comprise. */
function deposit(\stdClass $campaign, \stdClass $sourcedef, string $path, ?array $mapping = null): void {
    global $DB, $USER;
    $importer = new source_importer($sourcedef);
    $batch = batch_manager::create_draft($sourcedef, $USER->id, batch_manager::ORIGIN_FILE, basename($path));
    $importer = new source_importer($sourcedef, $batch);
    try {
        [$summary, $errors] = run_import($campaign, $importer, $path, $mapping, $importer->source_type()->all_sheets());
    } catch (\Throwable $e) {
        out("  ÉCHEC {$sourcedef->sourcetype} " . basename($path) . ' : ' . $e->getMessage());
        return;
    }
    // Analyse différée des gros lots : on la joue ici.
    batch_manager::analyse((int) $batch->id);
    $batch = $DB->get_record('ose_source_batch', ['id' => $batch->id]);
    out(sprintf("  %s %-60s état=%s aperçu=%s analyse=%s", $sourcedef->sourcetype, basename($path), $batch->state,
        json_encode($summary), $batch->report));
    if ($errors) {
        $flat = [];
        foreach ($errors as $m) { $flat[] = is_array($m) ? implode(' ; ', $m) : $m; }
        $counts = array_count_values($flat);
        arsort($counts);
        foreach (array_slice($counts, 0, 6, true) as $m => $n) { out("     [$n] $m"); }
    }
}

if ($step === 'setup' || $step === 'all') {
    // Site vierge de campagne : on repart de zéro.
    $course = $DB->get_record('course', ['shortname' => 'OSE2526']);
    if ($course) { delete_course($course, false); }
    $course = create_course((object) ['fullname' => 'OSE 2025-2026', 'shortname' => 'OSE2526', 'category' => 1]);
    $module = $DB->get_record('modules', ['name' => 'ose']);
    $moduleinfo = (object) ['modulename' => 'ose', 'module' => $module->id, 'course' => $course->id, 'section' => 0,
        'name' => 'OSE', 'introeditor' => ['text' => '', 'format' => 1, 'itemid' => 0], 'visible' => 1, 'cmidnumber' => ''];
    $moduleinfo = create_module($moduleinfo);
    $ose = $DB->get_record('ose', ['id' => $moduleinfo->instance]);
    $campaign = campaign_manager::create($ose, (object) ['label' => '2025-2026', 'startdate' => make_timestamp(2025, 9, 1),
        'enddate' => make_timestamp(2026, 8, 31)]);
    $preset = config_manager::import_json(file_get_contents($CFG->dirroot . '/mod/ose/db/presets/2025-2026.json'));
    config_manager::save_version($campaign, $preset, config_manager::current_version($campaign->id), 'Rejeu');
    out('Règles HP chargées : ' . (getenv('HPRULES') ? hp_rules::import_json($campaign, file_get_contents(getenv('HPRULES'))) : hp_rules::load_preset($campaign, '2025-2026')));
    $campaign = campaign_manager::transition($campaign->id, 'preparation', 'collecte');
    file_put_contents(WORK . 'ids.json', json_encode(['course' => $course->id, 'ose' => $ose->id, 'campaign' => $campaign->id]));
    out("Campagne {$campaign->id} en collecte.");
}

$ids = json_decode(file_get_contents(WORK . 'ids.json'), true);
$campaign = $DB->get_record('ose_campaign', ['id' => $ids['campaign']]);

if ($step === 'agents' || $step === 'all') {
    out('== Comptes');
    require_once($CFG->dirroot . '/user/lib.php');
    require_once($CFG->libdir . '/enrollib.php');
    $table = table_reader::read_file(WORK . 'in/agents.xlsx', 'agents.xlsx');
    $col = array_flip($table['headers']);
    $enrol = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $ids['course'], 'enrol' => 'manual']);
    $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
    $n = 0;
    foreach ($table['rows'] as $row) {
        $email = $row['cells'][$col['mail']];
        $user = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);
        if (!$user) {
            $id = user_create_user((object) ['username' => 'agent' . (++$n) . '_' . substr(md5($email), 0, 6), 'email' => $email,
                'firstname' => $row['cells'][$col['Prenom']], 'lastname' => $row['cells'][$col['Nom']], 'auth' => 'manual',
                'password' => 'Agent1234!', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id], false, false);
            $user = $DB->get_record('user', ['id' => $id]);
        }
        $enrol->enrol_user($instance, $user->id, $role);
    }
    out('== Agents');
    foreach (['Basic Science', 'Clinique', 'ESPV', 'D1', 'D2', 'D3', 'DEVE'] as $dname) {
        \mod_ose\local\department_manager::save($campaign, (object) ['name' => $dname, 'campus' => ''], []);
    }
    [$s, $e] = run_import($campaign, importer::create('teachers'), WORK . 'in/agents.xlsx');
    out('  enseignants : ' . json_encode($s) . ' erreurs=' . count($e));
    foreach (array_slice($e, 0, 5) as $m) { out('     ' . json_encode($m, JSON_UNESCAPED_UNICODE)); }
    if ($step === 'sle') {}
    try { [$s, $e] = run_import($campaign, importer::create('sle'), SRC . 'Fichier SLE juillet 26.xlsx'); } catch (\dml_exception $x) { out('SLE dml: ' . $x->getMessage() . ' ' . $x->debuginfo); $s = []; $e = []; }
    out('  SLE : ' . json_encode($s) . ' erreurs=' . count($e));
    foreach (array_slice($e, 0, 5) as $m) { out('     ' . json_encode($m, JSON_UNESCAPED_UNICODE)); }
    out('  agents en base : ' . $DB->count_records('ose_agent', ['campaignid' => $campaign->id]));
}

/** Source attendue d'un type (créée à la demande). */
function sourcedef(\stdClass $campaign, string $type, string $title): \stdClass {
    global $DB;
    if ($r = $DB->get_record('ose_source_def', ['campaignid' => $campaign->id, 'title' => $title])) { return $r; }
    $id = $DB->insert_record('ose_source_def', (object) ['campaignid' => $campaign->id, 'sourcetype' => $type,
        'title' => $title, 'depositorid' => null, 'deptid' => null, 'duedate' => 0, 'mandatory' => 1, 'sortorder' => 0,
        'timecreated' => time(), 'timemodified' => time()]);
    return $DB->get_record('ose_source_def', ['id' => $id]);
}

if ($step === 'sources' || $step === 'all') {
    out('== Sources');
    $plan = json_decode(file_get_contents(WORK . 'plan.json'), true);
    foreach ($plan as $item) {
        if (($argv[2] ?? '') !== '' && $item['title'] !== $argv[2]) { continue; }
        if ($item['type'] === 'C1') {
            $def = sync_manager::sourcedef($campaign, sync_manager::get('hyperplanning'));
        } else {
            $def = sourcedef($campaign, $item['type'], $item['title']);
        }
        deposit($campaign, $def, $item['file'], $item['mapping'] ?? null);
    }
}

use mod_ose\local\matching\name_matcher;
if ($step === 'resolve' || $step === 'all') {
    out('== Rapprochement des noms');
    $m = new name_matcher((int) $campaign->id);
    $agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id]);
    $done = [];
    $log = [];
    foreach ($DB->get_records('ose_unmatched', ['campaignid' => $campaign->id, 'status' => 'pending']) as $u) {
        if (isset($done[$u->normkey])) { continue; }
        $done[$u->normkey] = 1;
        $p = $m->proposals($u->rawname);
        $best = null;
        $words = explode(' ', name_matcher::normalise($u->rawname));
        foreach ($p as $id => $dist) {
            $first = explode(' ', name_matcher::normalise($agents[$id]->firstname));
            if ($dist <= 2 && (!array_diff($first, $words) || levenshtein(name_matcher::sorted_key($u->rawname),
                    name_matcher::sorted_key($agents[$id]->lastname . ' ' . $agents[$id]->firstname)) <= 2)) { $best = $id; break; }
        }
        if ($best) {
            $m->resolve((int) $u->id, name_matcher::OUTCOME_AGENT, $best);
            $log[] = "  agent   {$u->rawname} -> {$agents[$best]->lastname} {$agents[$best]->firstname} (" . $p[$best] . ')';
        } else {
            $m->resolve((int) $u->id, name_matcher::OUTCOME_EXTERNAL);
        }
    }
    sort($log);
    foreach ($log as $l) { out($l); }
    out('  noms traités : ' . count($done));
    foreach ($DB->get_records('ose_source_batch', ['campaignid' => $campaign->id, 'state' => 'checked']) as $b) {
        batch_manager::reanalyse((int) $b->id);
        $b = $DB->get_record('ose_source_batch', ['id' => $b->id]);
        out("  lot {$b->id} réanalysé : {$b->report}");
    }
}

if ($step === 'generate' || $step === 'all') {
    out('== Génération');
    foreach ($DB->get_records('ose_source_batch', ['campaignid' => $campaign->id, 'state' => 'checked']) as $b) {
        batch_manager::accept((int) $b->id);
    }
    if ($campaign->state === 'collecte') {
        $campaign = campaign_manager::transition($campaign->id, 'collecte', 'controle');
    }
    $t = microtime(true);
    $run = generator::queue($campaign, (int) $USER->id);
    $ok = generator::process((int) $run->id);
    $run = generator::latest((int) $campaign->id);
    out('  terminé=' . (int) $ok . ' état=' . $run->state . ' ' . round(microtime(true) - $t, 1) . ' s ' . ($run->message ?? ''));
    out('  lignes : ' . $DB->count_records('ose_prefill_line', ['campaignid' => $campaign->id]));
}

if ($step === 'dump' || $step === 'all') {
    $rs = $DB->get_recordset_sql("SELECT l.id, l.rubric, l.ref, l.data, l.eqtd, l.flags, a.lastname, a.firstname
        FROM {ose_prefill_line} l JOIN {ose_agent} a ON a.id = l.agentid WHERE l.campaignid = ?", [$campaign->id]);
    $fh = fopen(WORK . 'lines.jsonl', 'w');
    foreach ($rs as $r) { fwrite($fh, json_encode($r, JSON_UNESCAPED_UNICODE) . "\n"); }
    $rs->close();
    fclose($fh);
    out('  lignes écrites dans lines.jsonl');
}

use mod_ose\local\prefill\controls;
use mod_ose\local\prefill\publisher;
if ($step === 'controls' || $step === 'all') {
    out('== Contrôles');
    $c = new controls($campaign);
    foreach ($c->all() as $ctl) {
        $ctl = (array) $ctl;
        out(sprintf('  %-40s %6s %s', $ctl['id'] ?? $ctl['key'] ?? '?', $ctl['count'] ?? '?', json_encode(array_diff_key($ctl, array_flip(['id', 'count', 'label'])), JSON_UNESCAPED_UNICODE)));
    }
    $props = $DB->get_records_sql("SELECT kind, state, COUNT(*) n FROM {ose_prefill_proposal} WHERE campaignid = ? GROUP BY kind, state", [$campaign->id]);
    foreach ($props as $p) { out("  proposition {$p->kind} {$p->state} : {$p->n}"); }
    $t = microtime(true);
    try {
        $pv = publisher::preview($campaign, publisher::SCOPE_ALL);
        out('  aperçu publication : ' . json_encode(array_diff_key((array) $pv, ['message' => 1, 'body' => 1]), JSON_UNESCAPED_UNICODE));
        $r = publisher::publish($campaign, publisher::SCOPE_ALL);
        out('  publication : ' . json_encode($r, JSON_UNESCAPED_UNICODE) . ' ' . round(microtime(true) - $t, 1) . ' s');
    } catch (\Throwable $e) {
        out('  publication refusée : ' . $e->getMessage());
    }
    out('  initiales : ' . $DB->count_records('ose_line_initial', ['campaignid' => $campaign->id]) . ' ; lignes de travail : '
        . $DB->count_records('ose_line', ['campaignid' => $campaign->id]));
}
