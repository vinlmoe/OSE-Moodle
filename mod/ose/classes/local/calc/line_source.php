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

namespace mod_ose\local\calc;

/**
 * Les lignes d'un agent, telles que les agrégats SOMME, NOMBRE et SOMME_SI les lisent.
 *
 * La couche d'exécution l'implémente à partir de la base ; les tests la remplacent par des
 * lignes écrites à la main (array_line_source).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface line_source {
    /**
     * Lignes de l'agent.
     *
     * Chaque ligne est un tableau identifiant => valeur, identifiants en minuscules : les champs
     * de la ligne, et les attributs que la couche d'exécution y ajoute (voir
     * line_attributes::NAMES).
     *
     * @return iterable
     */
    public function lines(): iterable;
}
