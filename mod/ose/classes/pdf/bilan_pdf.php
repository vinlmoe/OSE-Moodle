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

use mod_ose\local\output\bilan;

/**
 * Bilan de paiement d'un agent : colonnes du bilan et détail du calcul du paiement.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bilan_pdf extends base_pdf {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \stdClass Ligne du bilan (bilan::rows()). */
    private $row;

    /** @var array Colonnes. */
    private $columns;

    /** @var \mod_ose\local\output\agent_output Jeu validé. */
    private $output;

    /**
     * Constructeur.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $row Ligne du bilan.
     * @param array $columns Colonnes.
     * @param \mod_ose\local\output\agent_output $output Jeu validé.
     */
    public function __construct(\stdClass $campaign, \stdClass $row, array $columns, \mod_ose\local\output\agent_output $output) {
        parent::__construct(get_string('bilanpdftitle', 'mod_ose', format_string($campaign->label)));
        $this->campaign = $campaign;
        $this->row = $row;
        $this->columns = $columns;
        $this->output = $output;
    }

    /**
     * Contenu.
     */
    protected function build(): void {
        $agent = $this->row->agent;
        $this->SetFont('helvetica', 'B', 11);
        $this->MultiCell(0, 0, trim($agent->lastname . ' ' . $agent->firstname), 0, 'L');
        $this->SetFont('helvetica', '', 9);
        $rows = [];
        foreach ($this->columns as $key => $label) {
            $rows[] = [$label, $this->figure($key, bilan::format($this->row->values[$key] ?? null)),
                $this->row->previous !== null ? bilan::format($this->row->previous[$key] ?? null) : '–'];
        }
        $this->table(['', get_string('bilancurrent', 'mod_ose'), get_string('bilanprevious', 'mod_ose')], $rows, ['L', 'R', 'R']);
        $this->heading(get_string('individuallines', 'mod_ose'));
        $rows = [];
        foreach ($this->output->retained() as $line) {
            [$status] = $this->output->status_label($line);
            $rows[] = [$line->ref, \mod_ose\local\output\individual_view::describe($this->output->settings, $line), $status,
                bilan::format($line->eqtd)];
        }
        $this->table([get_string('verifref', 'mod_ose'), get_string('individualline', 'mod_ose'), get_string('status'),
            get_string('bilaneqtd', 'mod_ose')], $rows, ['L', 'L', 'L', 'R']);
    }
}
