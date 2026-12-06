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
 * Connecteur dont les réglages désignent des objets propres à une campagne (agents, dates) :
 * il dit lui-même comment les reprendre dans la campagne suivante. Un connecteur qui ne
 * l'implémente pas voit ses réglages recopiés tels quels.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface carries_options {
    /**
     * Réglages repris dans une nouvelle campagne.
     *
     * @param array $options Réglages de la campagne reprise.
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @param int[] $agentmap Ancien identifiant d'agent => nouvel identifiant (vide sans reprise des agents).
     * @return array Réglages de la nouvelle campagne ; vide pour n'en reprendre aucun.
     */
    public function carry_options(array $options, \stdClass $campaign, \stdClass $previous, array $agentmap): array;
}
