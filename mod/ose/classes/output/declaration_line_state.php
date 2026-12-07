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
use mod_ose\local\declaration\line_presenter;

/**
 * État d'une ligne de la déclaration (gabarit mod_ose/declaration_line_state) : badges
 * (incomplète, modifiée, ajoutée, arbitrée…) ou un tiret. Le même contexte est renvoyé par le
 * service web d'enregistrement en place, d'où sa préparation dans line_presenter.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_line_state implements renderable, templatable {
    /** @var line_presenter Présentation des lignes. */
    private $presenter;

    /** @var \stdClass Ligne. */
    private $line;

    /** @var mixed Agent de la ligne. */
    private $agent;

    /**
     * État.
     *
     * @param line_presenter $presenter Présentation des lignes de la campagne.
     * @param \stdClass $line Ligne.
     * @param mixed $agent Agent de la ligne.
     */
    public function __construct(line_presenter $presenter, \stdClass $line, $agent) {
        $this->presenter = $presenter;
        $this->line = $line;
        $this->agent = $agent;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return $this->presenter->state($this->line, $this->agent);
    }
}
