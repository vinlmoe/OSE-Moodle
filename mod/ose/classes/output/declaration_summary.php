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
use mod_ose\local\declaration\declaration_view;

/**
 * Synthèse d'une déclaration en lecture seule (gabarit mod_ose/declaration_summary) :
 * situation de l'agent, indicateurs du paramétrage, tableaux de l'année et du prévisionnel.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_summary implements renderable, templatable {
    /** @var \stdClass Accès rendu par declaration_access. */
    private $access;

    /** @var bool La personne lit-elle les dates d'absence ? */
    private $sensitive;

    /** @var \moodle_url|null Page du détail d'un calcul. */
    private $detail;

    /**
     * Synthèse.
     *
     * @param \stdClass $access Accès à la déclaration.
     * @param bool $sensitive La personne lit-elle les dates d'absence ?
     * @param \moodle_url|null $detail Page du détail d'un calcul, nulle pour aucun lien.
     */
    public function __construct(\stdClass $access, bool $sensitive, ?\moodle_url $detail = null) {
        $this->access = $access;
        $this->sensitive = $sensitive;
        $this->detail = $detail;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return declaration_view::summary($this->access, $this->sensitive, $this->detail);
    }
}
