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

namespace mod_ose\pdf;

use mod_ose\local\output\vocabulary;

/**
 * OSE individuel validé : les mêmes blocs que la page, lus dans le même contenu
 * (individual_view).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ose_pdf extends base_pdf {
    /** @var \stdClass Contenu (individual_view::build()). */
    private $view;

    /**
     * Constructeur.
     *
     * @param \stdClass $view Contenu.
     */
    public function __construct(\stdClass $view) {
        parent::__construct(get_string('individualpdftitle', 'mod_ose', format_string($view->campaign->label)));
        $this->view = $view;
    }

    /**
     * Contenu.
     */
    protected function build(): void {
        $view = $this->view;
        $this->SetFont('helvetica', 'B', 11);
        $this->MultiCell(0, 0, $view->name, 0, 'L');
        $this->SetFont('helvetica', '', 9);
        $identity = array_filter([$view->department, $view->status,
            $view->januaryentry ? get_string('individualjanuaryentry', 'mod_ose') : '']);
        $this->MultiCell(0, 0, implode(' — ', $identity), 0, 'L');

        $this->heading(get_string('individualindicators', 'mod_ose'));
        $rows = [];
        foreach ($view->cards as $key => [$label, $value, $detail]) {
            $rows[] = [$label, $this->figure('card:' . $key, $value), $detail];
        }
        $this->table(['', get_string('bilaneqtd', 'mod_ose'), ''], $rows, ['L', 'R', 'L']);

        $this->heading(get_string('individualtopayment', 'mod_ose'));
        $this->print_bar();
        $rows = [];
        foreach ($view->bar as $key => [$label, $decimal, $value]) {
            $rows[] = [$label, $this->figure('bar:' . $key, $value)];
        }
        $this->table(['', get_string('bilaneqtd', 'mod_ose')], $rows, ['L', 'R']);
        $this->heading(get_string('individualcalculation', 'mod_ose'), 2);
        $rows = [];
        foreach ($view->calculation as $key => [$label, $value]) {
            $rows[] = [$label, $this->figure('calc:' . $key, $value)];
        }
        $this->table(['', get_string('bilaneqtd', 'mod_ose')], $rows, ['L', 'R']);

        $this->heading(get_string('individualbreakdowns', 'mod_ose'));
        foreach (['nature', 'type', 'month'] as $key) {
            $rows = [];
            foreach ($view->breakdowns[$key] as $label => $value) {
                $rows[] = [$label, \mod_ose\local\output\bilan::format($value)];
            }
            $this->heading(get_string('individualby_' . $key, 'mod_ose'), 2);
            $this->table(['', get_string('bilaneqtd', 'mod_ose')], $rows, ['L', 'R']);
        }
        $rows = [];
        foreach ($view->breakdowns['module'] as $module => [$hours, $eqtd]) {
            $rows[] = [$module, \mod_ose\local\output\bilan::format($hours), \mod_ose\local\output\bilan::format($eqtd)];
        }
        $this->heading(get_string('individualby_module', 'mod_ose'), 2);
        $this->table(
            [get_string('bilanmodule', 'mod_ose'), get_string('bilanhours', 'mod_ose'), get_string('bilaneqtd', 'mod_ose')],
            $rows,
            ['L', 'R', 'R']
        );

        $this->heading(get_string('individuallines', 'mod_ose'));
        foreach ($view->activities as $activity => $lines) {
            $this->heading($activity, 2);
            $rows = [];
            foreach ($lines as [$ref, $description, $status, $badge, $eqtd, $paid]) {
                $rows[] = [$ref, $description, $status, $eqtd, $paid ? get_string('yes') : get_string('no')];
            }
            $this->table(
                [get_string('verifref', 'mod_ose'), get_string('individualline', 'mod_ose'),
                get_string('status'), get_string('bilaneqtd', 'mod_ose'), get_string('individualpaid', 'mod_ose')],
                $rows,
                ['L', 'L', 'L', 'R', 'C']
            );
        }
        $this->heading(get_string('individualnotcounted', 'mod_ose'));
        $rows = array_map(static function (array $row): array {
            return [$row[0], $row[1], $row[2], $row[3]];
        }, $view->notcounted);
        $this->table([get_string('verifref', 'mod_ose'), get_string('individualline', 'mod_ose'),
            get_string('individualreason', 'mod_ose'), get_string('individualvalidatorcomment', 'mod_ose')], $rows);

        $this->heading(get_string('individualarbitrations', 'mod_ose'));
        $this->table([get_string('verifref', 'mod_ose'), get_string('arbitrationtype', 'mod_ose'),
            get_string('bilaneqtd', 'mod_ose'), get_string('verifreason', 'mod_ose'), get_string('date')], $view->arbitrations);
        $this->heading(get_string('individualtheses', 'mod_ose'));
        $this->table(
            [get_string('campaign', 'mod_ose'), get_string('individualrole', 'mod_ose'),
            get_string('individualstudent', 'mod_ose'), get_string('bilantitle', 'mod_ose'), get_string('bilaneqtd', 'mod_ose')],
            $view->theses
        );
        // Rubriques confidentielles pour le lecteur : ni leurs sections, ni « aucun » trompeur.
        $hidden = $view->hidden ?? [];
        if (!empty($view->masked)) {
            $this->MultiCell(0, 0, get_string('individualconfidential', 'mod_ose'), 0, 'L');
        }
        if (empty($hidden['trainings'])) {
            $this->heading(get_string('individualtrainings', 'mod_ose'));
            $this->table($view->trainings['head'], $view->trainings['rows']);
            $rows = [];
            foreach ($view->mandatory as $label => $done) {
                $rows[] = [$label, $done ? get_string('yes') : get_string('no')];
            }
            $this->heading(get_string('individualmandatory', 'mod_ose'), 2);
            $this->table(['', get_string('individualdone', 'mod_ose')], $rows);
        }
        if (empty($hidden['expertises'])) {
            $this->heading(get_string('individualexpertises', 'mod_ose'));
            $this->table($view->expertises['head'], $view->expertises['rows']);
        }
        if (empty($hidden['publications'])) {
            $this->heading(get_string('individualpublications', 'mod_ose'));
            $rows = [];
            foreach ($view->publications['declared'] as $publication) {
                $rows[] = [$publication->reference, $publication->year, $publication->hal !== '' ? $publication->hal
                    : get_string('individualnothal', 'mod_ose')];
            }
            $this->table([get_string('individualreference', 'mod_ose'), get_string('individualyear', 'mod_ose'),
                get_string('individualinhal', 'mod_ose')], $rows);
            $rows = [];
            foreach ($view->publications['hal'] as $doc) {
                $rows[] = [$doc->title, $doc->year, $doc->doctype, $doc->position];
            }
            $this->heading(get_string('individualhalnotdeclared', 'mod_ose'), 2);
            $this->table([get_string('bilantitle', 'mod_ose'), get_string('individualyear', 'mod_ose'),
                get_string('individualdoctype', 'mod_ose'), get_string('individualposition', 'mod_ose')], $rows);
        }

        if ($view->cneca) {
            $this->AddPage('L');
            $this->heading(get_string('cneca', 'mod_ose'));
            $head = array_merge([get_string('cnecaactivity', 'mod_ose')], array_values($view->cneca['columns']));
            $rows = [];
            foreach ($view->cneca['rows'] as $row => [$label]) {
                if ($row === vocabulary::CNECA_UNCLASSIFIED && $view->cneca['cells'][$row][vocabulary::CNECA_TOTAL]->is_zero()) {
                    continue;
                }
                $cells = [$label];
                foreach (array_keys($view->cneca['columns']) as $column) {
                    $cells[] = \mod_ose\local\output\cneca::format($view->cneca['cells'][$row][$column]);
                }
                $rows[] = $cells;
            }
            $this->table($head, $rows, array_merge(['L'], array_fill(0, count($view->cneca['columns']), 'R')));
        }
    }

    /**
     * Barre empilée « Du réalisé au paiement ».
     */
    private function print_bar(): void {
        $colours = [[40, 120, 200], [40, 170, 90], [200, 200, 200], [240, 160, 40], [250, 210, 140], [150, 150, 150]];
        $total = 0.0;
        foreach ($this->view->bar as [$label, $decimal]) {
            $total += max(0.0, $decimal->to_float());
        }
        if ($total <= 0) {
            return;
        }
        $x = 15;
        $y = $this->GetY();
        $index = 0;
        foreach ($this->view->bar as [$label, $decimal]) {
            $width = 180 * max(0.0, $decimal->to_float()) / $total;
            if ($width > 0) {
                $this->Rect($x, $y, $width, 6, 'F', [], $colours[$index % count($colours)]);
                $x += $width;
            }
            $index++;
        }
        $this->SetY($y + 8);
    }
}
