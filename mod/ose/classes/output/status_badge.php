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
 * Badge d'état (gabarit mod_ose/status_badge). Le libellé dit l'état en clair : la couleur
 * ne fait que l'appuyer.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class status_badge implements renderable, templatable {
    /** @var string Libellé. */
    private $label;

    /** @var string Classe de couleur : badge-success, badge-warning, badge-secondary… */
    private $class;

    /**
     * Badge.
     *
     * @param string $label Libellé.
     * @param string $class Classe de couleur.
     */
    public function __construct(string $label, string $class = 'badge-secondary') {
        $this->label = $label;
        $this->class = $class;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return ['label' => $this->label, 'class' => $this->class];
    }
}
