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
 * Contrôle de cohérence d'une campagne volumineuse (après generate.php, ou sur une copie d'un
 * site réel) : chaque invariant est vérifié sur toutes les lignes et tous les agents, et chaque
 * écart est listé. Ne modifie rien.
 *
 * php mod/ose/tests/load/check.php --campaignid=7
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use mod_ose\local\activity\mission_manager;
use mod_ose\local\activity\ripec_c2;
use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\output\agent_output;
use mod_ose\local\output\bilan;
use mod_ose\local\output\individual;
use mod_ose\local\output\vocabulary;
use mod_ose\local\prefill\settings;

[$options] = cli_get_params(['campaignid' => 0, 'help' => false], ['h' => 'help']);
$campaign = $DB->get_record('ose_campaign', ['id' => (int) $options['campaignid']]);
if ($options['help'] || !$campaign) {
    echo "php mod/ose/tests/load/check.php --campaignid=N\n";
    exit($options['help'] ? 0 : 1);
}
$id = (int) $campaign->id;
$failures = 0;
$started = microtime(true);
$check = static function (string $label, array $errors) use (&$failures, $started): void {
    $failures += count($errors);
    mtrace(sprintf('[%6.1f s] %s %s', microtime(true) - $started, $errors ? 'ÉCART' : 'ok   ', $label)
        . ($errors ? ' : ' . count($errors) : ''));
    foreach (array_slice($errors, 0, 5) as $error) {
        mtrace('           - ' . $error);
    }
};

// 1. Déclarations : chaque ligne a son eqTD calculé, et n'appartient qu'à un agent de la campagne.
$check('lignes déclarées sans eqTD', array_map(static function ($row) {
    return "ligne {$row->id} ({$row->ref}, agent {$row->agentid})";
}, $DB->get_records_select('ose_line', 'campaignid = ? AND eqtd IS NULL', [$id], 'id', 'id, ref, agentid', 0, 50)));
$check('lignes d\'un agent inconnu', array_map(static function ($row) {
    return "ligne {$row->id}";
}, $DB->get_records_sql("SELECT l.id FROM {ose_line} l LEFT JOIN {ose_agent} a ON a.id = l.agentid AND a.campaignid = l.campaignid
                          WHERE l.campaignid = ? AND a.id IS NULL", [$id], 0, 50)));
$check('références de ligne en double chez un agent', array_map(static function ($row) {
    return "agent {$row->agentid} : {$row->ref} × {$row->n}";
}, $DB->get_records_sql("SELECT MIN(id) AS id, agentid, ref, COUNT(1) AS n FROM {ose_line} WHERE campaignid = ?
                          GROUP BY agentid, ref HAVING COUNT(1) > 1", [$id], 0, 50)));

// Valeurs de liste : chaque valeur saisie dans un champ de liste est admise par le paramétrage (sinon la
// ligne est signalée « valeur non admise » à l'agent et au validateur).
$settings = new settings($id);
$allowed = [];
foreach ($settings->rubrics() as $rubric) {
    foreach ($rubric['fields'] as $field) {
        if ($field['type'] === 'list') {
            $allowed[$rubric['id']][$field['id']] = array_flip($settings->list((string) $field['list']));
        }
    }
}
$outside = [];
$rs = $DB->get_recordset('ose_line', ['campaignid' => $id], 'id', 'id, agentid, rubric, ref, data');
foreach ($rs as $row) {
    foreach ((array) json_decode((string) $row->data, true) as $fieldid => $value) {
        if (
            is_scalar($value) && (string) $value !== '' && isset($allowed[$row->rubric][$fieldid])
                && !isset($allowed[$row->rubric][$fieldid][(string) $value])
        ) {
            $outside[] = "ligne {$row->id} ({$row->ref}) : {$fieldid} = « {$value} »";
        }
    }
}
$rs->close();
$check('valeurs hors des listes du paramétrage', $outside);

// 2. Vérification : chaque déclaration déposée a son suivi, et ses lignes renvoient à des lignes existantes.
$check('déclarations déposées sans suivi de vérification', array_map(static function ($row) {
    return "agent {$row->agentid}";
}, $DB->get_records_sql("SELECT d.id, d.agentid FROM {ose_declaration} d
                    LEFT JOIN {ose_verif_agent} v ON v.agentid = d.agentid AND v.campaignid = d.campaignid
                        WHERE d.campaignid = ? AND d.state = ? AND v.id IS NULL", [$id, declaration_manager::STATE_SUBMITTED])));
$check('lignes de vérification orphelines', array_map(static function ($row) {
    return "ligne de vérification {$row->id} → ligne {$row->lineid}";
}, $DB->get_records_sql("SELECT v.id, v.lineid FROM {ose_verif_line} v LEFT JOIN {ose_line} l ON l.id = v.lineid
                          WHERE v.campaignid = ? AND v.lineid > 0 AND l.id IS NULL", [$id], 0, 50)));
$check('lignes de vérification en double', array_map(static function ($row) {
    return "agent {$row->agentid} : {$row->ref} × {$row->n}";
}, $DB->get_records_sql("SELECT MIN(id) AS id, agentid, ref, COUNT(1) AS n FROM {ose_verif_line}
                          WHERE campaignid = ? AND replacedby = 0 GROUP BY agentid, ref HAVING COUNT(1) > 1", [$id], 0, 50)));

// 3. Bilan : un bilan par agent validé, et ses colonnes de base se somment au retenu, égal aux lignes retenues.
$validated = $DB->get_fieldset_select('ose_verif_agent', 'agentid', 'campaignid = ? AND state = ?', [$id, 'validated']);
$agents = bilan::agents($id);
$check('agents validés sans bilan', array_map(static function ($agentid) {
    return "agent $agentid";
}, array_values(array_diff($validated, array_keys($agents)))));
$values = bilan::values($id);
$calculator = new campaign_calculator($settings);
$parts = [];
$retained = [];
$charges = \mod_ose\local\output\dashboard::stored_charges($id, array_keys($agents));
$dashes = [];
$nodash = [];
foreach ($agents as $agent) {
    $stored = $values[$agent->id] ?? [];
    $sum = 0.0;
    foreach (vocabulary::BILAN_BASE as $item) {
        if ($item !== vocabulary::BILAN_RETAINED) {
            $sum += (float) ($stored[vocabulary::RESULT_BILAN . $item] ?? 0);
        }
    }
    $total = (float) ($stored[vocabulary::RESULT_BILAN . vocabulary::BILAN_RETAINED] ?? 0);
    if (abs($sum - $total) > 0.01) {
        $parts[] = "agent {$agent->id} : colonnes $sum, retenu $total";
    }
    $record = $DB->get_record('ose_verif_agent', ['campaignid' => $id, 'agentid' => $agent->id], 'leaveeqtd');
    $lines = decimal::of((string) ($record->leaveeqtd ?? 0));
    foreach (agent_output::compute($calculator, $agent)->retained() as $line) {
        $lines = $lines->add($line->eqtd);
    }
    if (abs($lines->to_float() - $total) > 0.01) {
        $retained[] = "agent {$agent->id} : lignes retenues {$lines->to_float()}, bilan $total";
    }
    // Charges du tableau de bord enregistrées avec le bilan : leur somme est celle des lignes retenues.
    $dash = $charges[(int) $agent->id] ?? null;
    if ($dash !== null) {
        $sum = decimal::zero();
        foreach ($dash as $item => $value) {
            if (strpos($item, vocabulary::RESULT_DASH_CHARGE) === 0) {
                $sum = $sum->add($value);
            }
        }
        $expected = $lines->sub(decimal::of((string) ($record->leaveeqtd ?? 0)));
        if (abs($sum->to_float() - $expected->to_float()) > 0.01) {
            $dashes[] = "agent {$agent->id} : charges {$sum->to_float()}, lignes retenues {$expected->to_float()}";
        }
    } else {
        $nodash[] = "agent {$agent->id}";
    }
}
$check('colonnes du bilan ≠ retenu (' . count($agents) . ' agents)', $parts);
$check('lignes retenues ≠ retenu du bilan', $retained);
$check('charges du tableau de bord ≠ lignes retenues', $dashes);
mtrace(sprintf(
    '[%6.1f s] info  %d agent(s) sans charges enregistrées (calculées à l\'affichage ; un recalcul les enregistre)',
    microtime(true) - $started,
    count($nodash)
));

// 4. OSE individuels mis à disposition : la dernière version de chaque agent porte les chiffres du
// moment ; sinon elle est à remettre à disposition (signalé, ce n'est pas une erreur).
$stale = [];
$latest = [];
foreach ($DB->get_records('ose_individual', ['campaignid' => $id], 'id ASC') as $published) {
    $latest[(int) $published->agentid] = $published;
}
foreach ($latest as $agentid => $published) {
    $agent = $DB->get_record('ose_agent', ['id' => $agentid]);
    if ($published->hash !== individual::hash(individual::figures(agent_output::compute($calculator, $agent)))) {
        $stale[] = "agent $agentid";
    }
}
$elapsed = microtime(true) - $started;
mtrace(sprintf(
    '[%6.1f s] info  %d OSE individuel(s) mis à disposition, %d à remettre à disposition',
    $elapsed,
    count($latest),
    count($stale)
));

// 5. Missions et RIPEC C2.
$over = [];
foreach (mission_manager::shares($id) as $missionid => $share) {
    if ($share > 100.00005) {
        $over[] = "mission $missionid : $share %";
    }
}
$check('missions attribuées au-delà de 100 % (signalées sur la page)', $over);
$ripec = new ripec_c2($id);
$distribution = $ripec->distribution();
$sums = [];
foreach ($distribution->agents as $agent) {
    $groups = abs(array_sum($agent->groups) - $agent->total) > 0.0001;
    $over = $agent->ceiling > 0 && $agent->amount > $agent->ceiling + 0.005;
    $expected = $agent->total * $distribution->pointvalue;
    $amount = $agent->capped ? abs($agent->amount - $agent->ceiling) > 0.005 : abs($agent->amount - $expected) > 0.01;
    if ($groups || $over || $amount) {
        $sums[] = "agent {$agent->agentid} : {$agent->total} points, {$agent->amount} €, plafond {$agent->ceiling} €";
    }
}
// Enveloppe : ce qui est réparti et le reliquat la font, à l'arrondi au centime près de chaque agent.
$rounding = 0.01 + 0.005 * count($distribution->agents);
if ($distribution->budget > 0 && abs($distribution->distributed + $distribution->leftover - $distribution->budget) > $rounding) {
    $sums[] = "enveloppe {$distribution->budget} € : réparti {$distribution->distributed} €, reliquat {$distribution->leftover} €";
}
$check('RIPEC C2 : points, plafonds ou enveloppe incohérents', $sums);

// 6. Instantanés : l'agent rattaché est bien celui du compte de l'enseignant.
foreach (['ose_referent', 'ose_thesis_role'] as $table) {
    $check("$table : agent ≠ compte de l'enseignant", array_map(static function ($row) {
        return "ligne {$row->id}";
    }, $DB->get_records_sql("SELECT t.id FROM {{$table}} t JOIN {ose_agent} a ON a.id = t.agentid
                              WHERE t.campaignid = ? AND a.userid <> t.teacherid", [$id], 0, 50)));
}

mtrace('');
mtrace($failures ? "$failures écart(s)." : 'Aucun écart.');
exit($failures ? 1 : 0);
