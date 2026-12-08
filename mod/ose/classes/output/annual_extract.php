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
 * Extrait annuel HTML d'un enseignant-chercheur (gabarit mod_ose/annual_extract) : document
 * autonome, sans ressource extérieure. Le contenu est préparé par
 * \mod_ose\local\output\annual_extract::context().
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annual_extract implements renderable, templatable {
    /** @var \stdClass Contenu de l'OSE individuel. */
    private $view;

    /** @var int Auteur d'une nouvelle édition conforme, 0 pour n'en éditer aucune. */
    private $userid;

    /**
     * Extrait.
     *
     * @param \stdClass $view Contenu de l'OSE individuel.
     * @param int $userid Auteur d'une nouvelle édition conforme, 0 pour aucune.
     */
    public function __construct(\stdClass $view, int $userid = 0) {
        $this->view = $view;
        $this->userid = $userid;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return \mod_ose\local\output\annual_extract::context($this->view, $this->userid);
    }
}
