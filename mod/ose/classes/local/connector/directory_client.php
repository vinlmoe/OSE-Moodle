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

namespace mod_ose\local\connector;

/**
 * Point d'extension : export automatisé des données RH. Un établissement qui dispose d'un tel
 * export écrit une classe qui implémente cette interface et la nomme dans le réglage
 * « directoryclient » du module ; à défaut, l'import par fichier reste la référence.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface directory_client {
    /**
     * Vérifie que le service répond.
     *
     * @return string Message à afficher.
     * @throws connector_exception Si le service ne répond pas.
     */
    public function ping(): string;

    /**
     * Export RH de la campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @return string Texte tabulé ou CSV, première ligne d'intitulés, aux colonnes de l'import du SLE.
     * @throws connector_exception Si le service est indisponible.
     */
    public function export(\stdClass $campaign): string;
}
