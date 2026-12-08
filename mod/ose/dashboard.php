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
 * Tableaux de bord de la campagne validée : par département (responsable de département,
 * direction), direction générale, direction de la recherche. Chaque graphique est doublé du
 * tableau de ses valeurs ; la bascule eqTD / % est un paramètre d'URL ; chaque tableau
 * s'exporte par l'API dataformat.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\calc\decimal;
use mod_ose\local\department_manager;
use mod_ose\local\output\bilan;
use mod_ose\local\output\dashboard;
use mod_ose\local\responsibility;
use mod_ose\output\data_list;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$tab = optional_param('tab', 'department', PARAM_ALPHA);
$mode = optional_param('mode', 'eqtd', PARAM_ALPHA);
$deptid = optional_param('deptid', 0, PARAM_INT);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);
$download = optional_param('table', '', PARAM_ALPHA);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
$campaign = ose_require_campaign($ose, $cm, $campaignid);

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
$tabs = $all ? ['department', 'direction', 'research'] : ['department'];
$tab = in_array($tab, $tabs, true) ? $tab : 'department';
$mode = $mode === 'pct' ? 'pct' : 'eqtd';

$base = ['id' => $cm->id, 'campaignid' => $campaign->id];
$pageurl = new moodle_url('/mod/ose/dashboard.php', $base + ['tab' => $tab, 'mode' => $mode, 'deptid' => $deptid]);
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

// Tableaux de l'onglet : clé => [titre, en-têtes, lignes imprimées, lignes brutes, graphique].
$tables = [];
$pct = $mode === 'pct';
// Les congés spéciaux et arrêts ne sont lus que par le validateur et la RH.
$sensitive = has_any_capability(['mod/ose:managehr', 'mod/ose:verify'], $context);
$charges = array_map(static function (string $charge): string {
    return get_string('dashboardcharge_' . $charge, 'mod_ose');
}, array_combine(dashboard::CHARGES, dashboard::CHARGES));
if (!$sensitive) {
    unset($charges['leave']);
}
if ($tab === 'department') {
    $data = dashboard::department($campaign, $deptid, $sensitive);
    $head = [get_string('fullname'), get_string('agentstatus', 'mod_ose'), get_string('individualretained', 'mod_ose'),
        get_string('individualobligation', 'mod_ose'), get_string('individualtopay', 'mod_ose')];
    $printed = $raw = [];
    foreach ($data['agents'] as $row) {
        foreach ([false, true] as $israw) {
            $line = [$row->name, $row->status];
            foreach (['retained', 'obligation', 'topay'] as $key) {
                $line[] = ose_dashboard_cell($row->$key, null, $israw);
            }
            if ($israw) {
                $raw[] = $line;
            } else {
                $printed[] = $line;
            }
        }
    }
    $tables['teachers'] = [get_string('dashboardteachers', 'mod_ose', count($data['agents'])), $head, $printed, $raw, null];

    foreach (['charges' => array_values($charges), 'natures' => $data['natures']] as $key => $labels) {
        $printed = $raw = [];
        $series = array_fill_keys(array_keys($key === 'charges' ? $charges : array_flip($labels)), []);
        $names = [];
        foreach ($data['agents'] as $row) {
            $total = $pct ? $row->retained : null;
            $line = [$row->name];
            $rawline = [$row->name];
            foreach (array_keys($series) as $item) {
                $value = $row->$key[$item] ?? decimal::zero();
                $line[] = ose_dashboard_cell($value, $total, false);
                $rawline[] = ose_dashboard_cell($value, $total, true);
                $series[$item][] = (float) (ose_dashboard_cell($value, $total, true) ?? 0);
            }
            $names[] = $row->name;
            $printed[] = $line;
            $raw[] = $rawline;
        }
        $line = [get_string('total')];
        $rawline = [get_string('total')];
        $total = $pct ? $data['totals']['retained'] : null;
        foreach (array_keys($series) as $item) {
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
        $tables[$key] = [get_string('dashboardby_' . $key, 'mod_ose'), array_merge(
            [get_string('fullname')],
            $key === 'charges' ? array_values($charges) : $labels
        ), $printed, $raw, $chart];
    }
} else if ($tab === 'direction') {
    $rows = dashboard::direction($campaign);
    $head = [get_string('department', 'mod_ose'), get_string('dashboardteacherscount', 'mod_ose'),
        get_string('individualretained', 'mod_ose'), get_string('individualobligation', 'mod_ose'),
        get_string('individualtopay', 'mod_ose'), get_string('dashboardaverage', 'mod_ose'),
        get_string('dashboardmandatory', 'mod_ose'), get_string('dashboardtheses', 'mod_ose')];
    $grand = decimal::zero();
    foreach ($rows as $row) {
        $grand = $grand->add($row->retained);
    }
    $printed = $raw = [];
    $labels = $series = [];
    foreach ($rows as $row) {
        $dept = $row->dept !== '' ? $row->dept : get_string('dashboardnodept', 'mod_ose');
        foreach ([false, true] as $israw) {
            $line = [$dept, $row->teachers];
            foreach (['retained', 'obligation', 'topay'] as $key) {
                $line[] = ose_dashboard_cell($row->$key, $pct ? ($key === 'retained' ? $grand : $row->retained) : null, $israw);
            }
            $line[] = ose_dashboard_cell($row->average, null, $israw);
            $line[] = $row->mandatorydue ? $row->mandatory . ' / ' . $row->mandatorydue : '–';
            $line[] = $row->theses;
            if ($israw) {
                $raw[] = $line;
            } else {
                $printed[] = $line;
            }
        }
        $labels[] = $dept;
        foreach (['retained', 'obligation', 'topay'] as $key) {
            $series[$key][] = round($row->$key->to_float(), 2);
        }
    }
    $chart = null;
    if ($labels) {
        $chart = new \core\chart_bar();
        $chart->set_labels($labels);
        foreach (['retained', 'obligation', 'topay'] as $index => $key) {
            $chart->add_series(new \core\chart_series($head[$index + 2], $series[$key]));
        }
    }
    $tables['departments'] = [get_string('dashboarddepartments', 'mod_ose'), $head, $printed, $raw, $chart];
} else {
    $data = dashboard::research($campaign, $deptid);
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
            get_string('dashboardcount', 'mod_ose')], $printed, $rows, $chart];
    }
}

if ($dataformat !== '' && isset($tables[$download])) {
    [$title, $head, , $raw] = $tables[$download];
    $filename = clean_filename(get_string('dashboardfile', 'mod_ose', (object) ['campaign' => $campaign->label,
        'table' => $download]));
    \core\dataformat::download_data(
        $filename,
        $dataformat,
        $head,
        new ArrayIterator($raw),
        [\mod_ose\local\output\spreadsheet_text::class, 'row']
    );
    die();
}

echo ose_page_header($cm, $context, get_string('dashboardsof', 'mod_ose', format_string($campaign->label)));
if (!in_array($campaign->state, ['validee', 'cloturee'], true)) {
    echo $OUTPUT->notification(get_string('dashboardnotvalidated', 'mod_ose'), 'info');
}

// Onglets, périmètre et bascule eqTD / % : tout passe par l'URL.
$tabrow = [];
foreach ($tabs as $name) {
    $tabrow[] = new tabobject($name, new moodle_url($pageurl, ['tab' => $name]), get_string('dashboardtab_' . $name, 'mod_ose'));
}
echo $OUTPUT->tabtree($tabrow, $tab);
$controls = [];
if ($tab !== 'direction') {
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
    if (!$chart && in_array($key, ['teachers', 'publications'], true)) {
        // Listes d'agents, sans graphique à doubler : filtre, tri et pagination. Les valeurs de
        // tri sont celles de l'export (nombres bruts), l'affichage reste celui du tableau.
        $raw = $tables[$key][3];
        $columns = [];
        foreach (array_values($head) as $index => $label) {
            $columns['c' . $index] = (string) $label;
        }
        $selects = [];
        if ($key === 'teachers') {
            $statuses = array_unique(array_map(static function (array $row): string {
                return (string) $row[1];
            }, $printed));
            sort($statuses);
            $selects['status'] = ['label' => get_string('agentstatus', 'mod_ose'), 'options' => ['' => get_string('all')]
                + array_combine($statuses, $statuses)];
        }
        $list = new data_list($pageurl, $columns, [
            'class' => 'ose-dashboard',
            'caption' => $title,
            'search' => get_string('bilansearch', 'mod_ose'),
            'selects' => $selects,
        ]);
        foreach ($printed as $index => $row) {
            $sort = [];
            foreach (array_values($raw[$index]) as $column => $value) {
                $sort['c' . $column] = is_int($value) || is_float($value) ? $value
                    : ($value === null ? -INF : (string) $value);
            }
            $list->add($row, $sort, (string) $row[0], $key === 'teachers' ? ['status' => (string) $row[1]] : []);
        }
        $list->cells(static function (array $row): array {
            $cells = [];
            foreach (array_values($row) as $column => $cell) {
                $cells['c' . $column] = s((string) $cell);
            }
            return $cells;
        });
        echo html_writer::div($list->out($OUTPUT), 'table-responsive');
        echo $OUTPUT->download_dataformat_selector(
            get_string('dashboarddownload', 'mod_ose'),
            $pageurl->out_omit_querystring(),
            'dataformat',
            $pageurl->params() + ['table' => $key]
        );
        continue;
    }
    $table = new html_table();
    $table->attributes['class'] = 'generaltable ose-dashboard';
    $table->attributes['data-table'] = $key;
    $table->head = array_map('s', $head);
    foreach ($printed as $row) {
        $table->data[] = array_map(static function ($cell): string {
            return s((string) $cell);
        }, $row);
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
    echo $OUTPUT->download_dataformat_selector(
        get_string('dashboarddownload', 'mod_ose'),
        $pageurl->out_omit_querystring(),
        'dataformat',
        $pageurl->params() + ['table' => $key]
    );
}

echo $OUTPUT->footer();
