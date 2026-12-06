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
 * Tableaux de bord : avancement de la campagne (avant la validation), puis, sur le jeu validé,
 * par département (responsable de département, direction), direction générale, direction de la
 * recherche. Chaque graphique est doublé du tableau de ses valeurs ; le département, le statut
 * des agents et la bascule eqTD / % sont des paramètres d'URL ; chaque tableau s'exporte par
 * l'API dataformat.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\calc\decimal;
use mod_ose\local\campaign_manager;
use mod_ose\local\department_manager;
use mod_ose\local\output\bilan;
use mod_ose\local\output\dashboard;
use mod_ose\local\responsibility;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$tab = optional_param('tab', '', PARAM_ALPHA);
$mode = optional_param('mode', 'eqtd', PARAM_ALPHA);
$deptid = optional_param('deptid', 0, PARAM_INT);
$status = optional_param('status', '', PARAM_TEXT);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);
$download = optional_param('table', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);
$validated = in_array($campaign->state, [campaign_manager::STATE_VALIDEE, campaign_manager::STATE_CLOTUREE], true);

// La direction voit tout ; un responsable de département ne voit que le tableau de ses départements.
$all = has_capability('mod/ose:viewdashboard', $context);
$depts = department_manager::menu((int) $campaign->id);
if (!$all) {
    $headed = has_capability('mod/ose:viewdepartment', $context)
        ? responsibility::departments_headed((int) $campaign->id, (int) $USER->id) : [];
    if (!$headed) {
        require_capability('mod/ose:viewdashboard', $context);
    }
    $depts = array_intersect_key($depts, $headed);
    $tab = 'department';
    $deptid = isset($depts[$deptid]) ? $deptid : (int) array_key_first($depts);
} else {
    $deptid = isset($depts[$deptid]) ? $deptid : 0;
}
core_collator::asort($depts);
// L'avancement se suit avant la validation : c'est l'onglet ouvert d'office tant qu'elle n'est pas faite.
$tabs = $all ? ['progress', 'department', 'direction', 'research'] : ['department'];
if (!in_array($tab, $tabs, true)) {
    $tab = $all && !$validated ? 'progress' : 'department';
}
$mode = $mode === 'pct' ? 'pct' : 'eqtd';
$statuses = dashboard::statuses((int) $campaign->id);
$status = isset($statuses[$status]) ? $status : '';

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/dashboard.php', $base + ['tab' => $tab, 'mode' => $mode, 'deptid' => $deptid,
    'status' => $status]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('dashboards', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));

/**
 * Valeur d'une cellule : eqTD, ou part du total en pourcentage.
 *
 * @param decimal|null $value Valeur.
 * @param decimal|null $total Total de référence (mode %).
 * @param bool $raw Valeur brute (export) plutôt qu'imprimée.
 * @return mixed
 */
function ose_dashboard_cell(?decimal $value, ?decimal $total, bool $raw) {
    if ($value === null) {
        return $raw ? null : '–';
    }
    if ($total !== null) {
        $value = dashboard::percent($value, $total);
        if ($value === null) {
            return $raw ? null : '–';
        }
        return $raw ? round($value->to_float(), 1) : bilan::format($value, 1) . ' %';
    }
    return $raw ? round($value->to_float(), 2) : bilan::format($value);
}

/**
 * En-tête d'une colonne : en mode %, l'unité est dite, pour que le fichier exporté se lise seul.
 *
 * @param string $label Libellé.
 * @param bool $pct Colonne en pourcentage.
 * @return string
 */
function ose_dashboard_head(string $label, bool $pct): string {
    return $pct ? get_string('dashboardpctheader', 'mod_ose', $label) : $label;
}

// Tableaux de l'onglet : clé => [titre, en-têtes, lignes imprimées, lignes brutes, graphique].
$tables = [];
$pct = $mode === 'pct';
$charges = array_map(static function (string $charge): string {
    return get_string('dashboardcharge_' . $charge, 'mod_ose');
}, array_combine(dashboard::CHARGES, dashboard::CHARGES));
$nodept = get_string('dashboardnodept', 'mod_ose');
if ($tab === 'progress') {
    $data = dashboard::progress($campaign, $status);
    $counts = ['published', 'submitted', 'verified', 'validated'];
    $head = [get_string('department', 'mod_ose'), get_string('dashboardteacherscount', 'mod_ose')];
    foreach ($counts as $key) {
        $head[] = ose_dashboard_head(get_string('dashboardprogress_' . $key, 'mod_ose'), $pct);
    }
    $head[] = get_string('dashboardprogress_initial', 'mod_ose');
    $head[] = get_string('dashboardprogress_declared', 'mod_ose');
    $printed = $raw = [];
    $labels = [];
    $series = array_fill_keys($counts, []);
    foreach (array_merge($data['rows'], [$data['totals']]) as $index => $row) {
        $istotal = $index === count($data['rows']);
        $name = $istotal ? get_string('total') : ($row->dept !== '' ? $row->dept : $nodept);
        foreach ([false, true] as $israw) {
            $line = [$name, $row->agents];
            foreach ($counts as $key) {
                // En mode %, part des agents du département ; sinon le nombre de déclarations.
                $line[] = $pct ? ose_dashboard_cell(decimal::of((string) $row->$key), decimal::of((string) $row->agents), $israw)
                    : $row->$key;
            }
            $line[] = ose_dashboard_cell($row->initial, null, $israw);
            $line[] = ose_dashboard_cell($row->declared, null, $israw);
            if ($israw) {
                $raw[] = $line;
            } else {
                $printed[] = $line;
            }
        }
        if (!$istotal) {
            $labels[] = $name;
            foreach ($counts as $key) {
                $series[$key][] = (float) $row->$key;
            }
        }
    }
    $chart = null;
    if ($labels) {
        $chart = new \core\chart_bar();
        $chart->set_labels($labels);
        foreach ($counts as $key) {
            $chart->add_series(new \core\chart_series(get_string('dashboardprogress_' . $key, 'mod_ose'), $series[$key]));
        }
    }
    $tables['progress'] = [get_string('dashboardprogress', 'mod_ose'), $head, $printed, $raw, $chart];
} else if ($tab === 'department') {
    $data = dashboard::department($campaign, $deptid, $status);
    $head = [get_string('fullname'), get_string('agentstatus', 'mod_ose'), get_string('individualretained', 'mod_ose'),
        get_string('individualobligation', 'mod_ose'), get_string('individualtopay', 'mod_ose')];
    $withprevious = $data['previous'] !== '';
    if ($withprevious) {
        $head[] = get_string('dashboardprevious', 'mod_ose', format_string($data['previous']));
    }
    $printed = $raw = [];
    foreach ($data['agents'] as $row) {
        foreach ([false, true] as $israw) {
            $line = [$row->name, $row->status];
            foreach (['retained', 'obligation', 'topay'] as $key) {
                $line[] = ose_dashboard_cell($row->$key, null, $israw);
            }
            if ($withprevious) {
                $line[] = ose_dashboard_cell($row->previous, null, $israw);
            }
            if ($israw) {
                $raw[] = $line;
            } else {
                $printed[] = $line;
            }
        }
    }
    $tables['teachers'] = [get_string('dashboardteachers', 'mod_ose', count($data['agents'])), $head, $printed, $raw, null];

    // À l'échelle de l'établissement, une ligne et une barre par département ; dans un
    // département, par enseignant.
    $bydept = $all && !$deptid;
    foreach (['charges' => array_values($charges), 'natures' => $data['natures']] as $key => $labels) {
        $items = $key === 'charges' ? array_keys($charges) : $labels;
        $rows = [];
        if ($bydept) {
            foreach (dashboard::by_department($data['agents'], $key) as $group) {
                $rows[] = [$group->dept !== '' ? $group->dept : $nodept, $group->retained, $group->values];
            }
        } else {
            foreach ($data['agents'] as $agent) {
                $rows[] = [$agent->name, $agent->retained, $agent->$key];
            }
        }
        $printed = $raw = [];
        $series = array_fill_keys($items, []);
        $names = [];
        foreach ($rows as [$name, $retained, $values]) {
            $total = $pct ? $retained : null;
            $line = [$name];
            $rawline = [$name];
            foreach ($items as $item) {
                $value = $values[$item] ?? decimal::zero();
                $line[] = ose_dashboard_cell($value, $total, false);
                $rawline[] = ose_dashboard_cell($value, $total, true);
                $series[$item][] = (float) (ose_dashboard_cell($value, $total, true) ?? 0);
            }
            $names[] = $name;
            $printed[] = $line;
            $raw[] = $rawline;
        }
        $line = [get_string('total')];
        $rawline = [get_string('total')];
        $total = $pct ? $data['totals']['retained'] : null;
        foreach ($items as $item) {
            $value = $data['totals'][$key][$item] ?? decimal::zero();
            $line[] = ose_dashboard_cell($value, $total, false);
            $rawline[] = ose_dashboard_cell($value, $total, true);
        }
        $printed[] = $line;
        $raw[] = $rawline;
        $chart = null;
        if ($names) {
            $chart = new \core\chart_bar();
            $chart->set_stacked(true);
            $chart->set_horizontal(true);
            $chart->set_labels($names);
            foreach ($series as $item => $values) {
                $chart->add_series(new \core\chart_series($key === 'charges' ? $charges[$item] : (string) $item, $values));
            }
        }
        $head = [get_string($bydept ? 'department' : 'fullname', $bydept ? 'mod_ose' : 'moodle')];
        foreach ($labels as $label) {
            $head[] = ose_dashboard_head((string) $label, $pct);
        }
        $tables[$key] = [get_string('dashboardby_' . $key, 'mod_ose'), $head, $printed, $raw, $chart];
    }
} else if ($tab === 'direction') {
    $rows = dashboard::direction($campaign, $status);
    $amounts = ['retained' => 'individualretained', 'obligation' => 'individualobligation', 'topay' => 'individualtopay'];
    $head = [get_string('department', 'mod_ose'), get_string('dashboardteacherscount', 'mod_ose')];
    foreach ($amounts as $string) {
        $head[] = ose_dashboard_head(get_string($string, 'mod_ose'), $pct);
    }
    array_push(
        $head,
        get_string('dashboardaverage', 'mod_ose'),
        get_string('dashboardmandatory', 'mod_ose'),
        get_string('dashboardtheses', 'mod_ose')
    );
    $withprevious = $rows && reset($rows)->previous !== null;
    if ($withprevious) {
        $previouslabel = dashboard::previous_retained($campaign, [])['label'];
        $head[] = get_string('dashboardprevious', 'mod_ose', format_string($previouslabel));
    }
    $grand = decimal::zero();
    foreach ($rows as $row) {
        $grand = $grand->add($row->retained);
    }
    $printed = $raw = [];
    $labels = $series = [];
    foreach ($rows as $row) {
        $dept = $row->dept !== '' ? $row->dept : $nodept;
        foreach ([false, true] as $israw) {
            $line = [$dept, $row->teachers];
            foreach (array_keys($amounts) as $key) {
                $line[] = ose_dashboard_cell($row->$key, $pct ? ($key === 'retained' ? $grand : $row->retained) : null, $israw);
            }
            $line[] = ose_dashboard_cell($row->average, null, $israw);
            $line[] = $row->mandatorydue ? $row->mandatory . ' / ' . $row->mandatorydue : '–';
            $line[] = $row->theses;
            if ($withprevious) {
                $line[] = ose_dashboard_cell($row->previous, null, $israw);
            }
            if ($israw) {
                $raw[] = $line;
            } else {
                $printed[] = $line;
            }
        }
        $labels[] = $dept;
        foreach (array_keys($amounts) as $key) {
            $series[$key][] = round($row->$key->to_float(), 2);
        }
    }
    $chart = null;
    if ($labels) {
        $chart = new \core\chart_bar();
        $chart->set_labels($labels);
        foreach ($amounts as $key => $string) {
            $chart->add_series(new \core\chart_series(get_string($string, 'mod_ose'), $series[$key]));
        }
    }
    $tables['departments'] = [get_string('dashboarddepartments', 'mod_ose'), $head, $printed, $raw, $chart];
} else {
    $data = dashboard::research($campaign, $deptid, $status);
    $head = [get_string('fullname'), get_string('department', 'mod_ose'), get_string('dashboarddeclared', 'mod_ose'),
        get_string('dashboardnothal', 'mod_ose'), get_string('dashboardhalonly', 'mod_ose'),
        get_string('individualexpertises', 'mod_ose')];
    $rows = [];
    foreach ($data['agents'] as $row) {
        $rows[] = [$row->name, $row->dept, $row->declared, $row->nothal, $row->halonly, $row->expertises];
    }
    $tables['publications'] = [get_string('individualpublications', 'mod_ose'), $head, $rows, $rows, null];
    foreach (['years' => 'dashboardyear', 'positions' => 'individualposition'] as $key => $label) {
        $rows = [];
        $sum = array_sum($data[$key]);
        foreach ($data[$key] as $item => $count) {
            $rows[] = [(string) $item, $pct ? ($sum ? round(100 * $count / $sum, 1) : null) : $count];
        }
        $chart = null;
        if ($rows) {
            $chart = new \core\chart_bar();
            $chart->set_labels(array_map('strval', array_keys($data[$key])));
            $chart->add_series(new \core\chart_series(get_string('dashboardcount', 'mod_ose'), array_map(static function ($row) {
                return (float) ($row[1] ?? 0);
            }, $rows)));
        }
        $printed = array_map(static function (array $row) use ($pct): array {
            return [$row[0], $row[1] === null ? '–' : ($pct ? format_float($row[1], 1, true, false) . ' %' : $row[1])];
        }, $rows);
        $tables[$key] = [get_string('dashboardby_' . $key, 'mod_ose'), [get_string($label, 'mod_ose'),
            ose_dashboard_head(get_string('dashboardcount', 'mod_ose'), $pct)], $printed, $rows, $chart];
    }
}

if ($dataformat !== '' && isset($tables[$download])) {
    [$title, $head, , $raw] = $tables[$download];
    $filename = clean_filename(get_string('dashboardfile', 'mod_ose', (object) ['campaign' => $campaign->label,
        'table' => $download]));
    \core\dataformat::download_data($filename, $dataformat, $head, new ArrayIterator($raw));
    die();
}

echo ose_page_header($cm, $context, get_string('dashboardsof', 'mod_ose', format_string($campaign->label)));
echo ose_render_stale_results($cm, $context, $campaign);
$unvalidated = $tab !== 'progress' ? bilan::unvalidated((int) $campaign->id) : 0;
if (!$validated && $tab !== 'progress') {
    echo $OUTPUT->notification(get_string('dashboardnotvalidated', 'mod_ose'), 'info');
} else if ($unvalidated) {
    echo $OUTPUT->notification(get_string('dashboardunvalidated', 'mod_ose', $unvalidated), 'warning');
}

// Onglets, périmètre, statut et bascule eqTD / % : tout passe par l'URL.
$tabrow = [];
foreach ($tabs as $name) {
    $tabrow[] = new tabobject($name, new moodle_url($pageurl, ['tab' => $name]), get_string('dashboardtab_' . $name, 'mod_ose'));
}
echo $OUTPUT->tabtree($tabrow, $tab);
// Le prévisionnel de l'année suivante se pilote aussi d'ici ; les arbitrages manuels et leurs
// dossiers de preuve se lisent depuis le pilotage.
$related = $all ? [get_string('forecastsummary', 'mod_ose') => new moodle_url('/mod/ose/forecast.php', $base)] : [];
if ($all && has_capability('mod/ose:viewall', $context)) {
    $related[get_string('arbitrations', 'mod_ose')] = new moodle_url('/mod/ose/arbitrations.php', $base);
}
if ($related) {
    echo html_writer::div(ose_render_actions($related, 'btn btn-secondary mr-1 mb-1'), 'mb-3');
}
$controls = [];
if ($tab === 'department' || $tab === 'research') {
    $select = $all ? [0 => get_string('exportwhole', 'mod_ose')] + $depts : $depts;
    $controls[] = $OUTPUT->single_select(
        new moodle_url($pageurl),
        'deptid',
        $select,
        $deptid,
        null,
        null,
        ['label' => get_string('department', 'mod_ose')]
    );
}
if ($statuses) {
    $controls[] = html_writer::div($OUTPUT->single_select(
        new moodle_url($pageurl),
        'status',
        ['' => get_string('dashboardallstatuses', 'mod_ose')] + $statuses,
        $status,
        null,
        null,
        ['label' => get_string('agentstatus', 'mod_ose')]
    ), 'ml-3');
}
$links = [];
foreach (['eqtd', 'pct'] as $value) {
    $links[] = html_writer::link(
        new moodle_url($pageurl, ['mode' => $value]),
        get_string('dashboardmode_' . $value, 'mod_ose'),
        ['class' => 'btn btn-sm ' . ($mode === $value ? 'btn-primary' : 'btn-secondary') . ' mr-1',
        'aria-current' => $mode === $value ? 'true' : 'false']
    );
}
$controls[] = html_writer::div(implode('', $links), 'ml-3', ['role' => 'group',
    'aria-label' => get_string('dashboardmode', 'mod_ose')]);
echo html_writer::div(implode('', $controls), 'd-flex flex-wrap align-items-center mb-3');

// Chaque graphique est suivi du tableau de ses valeurs : on ne montre jamais l'un sans l'autre.
foreach ($tables as $key => [$title, $head, $printed, , $chart]) {
    echo $OUTPUT->heading(s($title), 3);
    if (!$printed) {
        echo html_writer::tag('p', get_string('none'), ['class' => 'text-muted']);
        continue;
    }
    if ($chart) {
        $chart->set_title($title);
        echo html_writer::div($OUTPUT->render($chart), 'ose-chart');
    }
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-dashboard';
    $table->attributes['data-table'] = $key;
    $table->head = array_map('s', $head);
    // Les listes d'enseignants sont paginées, chaque tableau dans son propre paramètre ; le
    // graphique et le téléchargement portent sur toutes les lignes.
    $pagevar = 'page' . $key;
    $page = optional_param($pagevar, 0, PARAM_INT);
    foreach (array_slice($printed, $page * OSE_LIST_PERPAGE, OSE_LIST_PERPAGE) as $row) {
        $table->data[] = array_map(static function ($cell): string {
            return s((string) $cell);
        }, $row);
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
    echo $OUTPUT->paging_bar(count($printed), $page, OSE_LIST_PERPAGE, $pageurl, $pagevar);
    echo $OUTPUT->download_dataformat_selector(
        get_string('dashboarddownload', 'mod_ose'),
        $pageurl->out_omit_querystring(),
        'dataformat',
        $pageurl->params() + ['table' => $key]
    );
}

echo $OUTPUT->footer();
