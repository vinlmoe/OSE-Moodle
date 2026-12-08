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

namespace mod_ose\output;

use renderable;
use renderer_base;
use templatable;

/**
 * Recherche des lignes à réattribuer et choix du destinataire (gabarit mod_ose/reassign_search).
 * Les états d'une ligne sont des badges du gabarit commun : le libellé dit l'état.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reassign_search implements renderable, templatable {
    /** @var array Contexte préparé par la page (voir le gabarit). */
    private $data;

    /**
     * Recherche.
     *
     * @param array $data Contexte du gabarit ; chaque ligne porte statuslabel, statusclass,
     *                    unmatched et reassigned, traduits ici en badges.
     */
    public function __construct(array $data) {
        $this->data = $data;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $data = $this->data;
        foreach ($data['lines'] as &$line) {
            $line['unmatchedbadge'] = !empty($line['unmatched'])
                ? [(new status_badge(get_string('reassignunmatched', 'mod_ose'), 'badge-warning'))->export_for_template($output)]
                : [];
            $line['badges'] = [(new status_badge($line['statuslabel'], $line['statusclass']))->export_for_template($output)];
            if (!empty($line['reassigned'])) {
                $line['badges'][] = (new status_badge(get_string('reassignedbadge', 'mod_ose'), 'badge-info'))
                    ->export_for_template($output);
            }
        }
        unset($line);
        return $data;
    }
}
