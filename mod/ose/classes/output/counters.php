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
 * Compteurs (gabarit mod_ose/counters) : un libellé et sa valeur par ligne, dans un tableau
 * dont la légende est lue par les lecteurs d'écran.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class counters implements renderable, templatable {
    /** @var string Légende. */
    private $caption;

    /** @var array Libellé => valeur. */
    private $items;

    /**
     * Compteurs.
     *
     * @param string $caption Légende du tableau.
     * @param array $items Libellé => valeur (texte ou nombre).
     */
    public function __construct(string $caption, array $items) {
        $this->caption = $caption;
        $this->items = $items;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $items = [];
        foreach ($this->items as $label => $value) {
            $items[] = ['label' => $label, 'value' => (string) $value];
        }
        return ['caption' => $this->caption, 'items' => $items];
    }
}
