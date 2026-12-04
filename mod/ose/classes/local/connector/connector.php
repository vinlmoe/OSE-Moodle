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
 * Ce qu'un connecteur sait faire : vérifier qu'il joint son service, en tirer une réponse brute,
 * et traduire cette réponse en lignes de source. L'appel réseau vit dans un client séparé ;
 * l'écriture du lot, le cache et la reprise sont le travail de sync_manager.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface connector {
    /**
     * Nom technique du connecteur, qui nomme ses chaînes de langue et son état.
     *
     * @return string
     */
    public function name(): string;

    /**
     * Code du type de source que ses synchronisations alimentent.
     *
     * @return string|null Nul si le connecteur ne crée pas de lot.
     */
    public function source_type(): ?string;

    /**
     * Vrai si les réglages du site permettent d'appeler le service.
     *
     * @return bool
     */
    public function is_configured(): bool;

    /**
     * Vérifie que le service répond.
     *
     * @return string Message à afficher, sans identifiant ni contenu de réponse.
     * @throws connector_exception Si le service ne répond pas comme attendu.
     */
    public function test_connection(): string;

    /**
     * Interroge le service.
     *
     * @param \stdClass $campaign Campagne.
     * @return string Réponse brute, telle qu'elle sera gardée en cache.
     * @throws connector_exception Si le service est indisponible.
     */
    public function fetch(\stdClass $campaign): string;

    /**
     * Traduit une réponse brute en lignes de source.
     *
     * @param string $raw Réponse brute.
     * @param \stdClass $campaign Campagne.
     * @return array Lignes : ['line' => int, 'sheet' => string, 'data' => [champ => texte]].
     * @throws connector_exception Si la réponse n'a pas la forme attendue.
     */
    public function map(string $raw, \stdClass $campaign): array;
}
