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

use mod_ose\local\source\c1;

/**
 * Connecteur de l'emploi du temps. Le service web et le fichier d'extraction alimentent la même
 * structure : identifiant source, date, créneau, durée, matière, mémo, public, salle, enseignants.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hyperplanning_connector implements connector {
    /** @var hyperplanning_client Client du service. */
    private $client;

    /**
     * Constructeur.
     *
     * @param hyperplanning_client|null $client Client du service ; un faux client en test.
     */
    public function __construct(?hyperplanning_client $client = null) {
        $this->client = $client ?? new hyperplanning_client();
    }

    /**
     * Nom technique du connecteur.
     *
     * @return string
     */
    public function name(): string {
        return 'hyperplanning';
    }

    /**
     * Type de source alimenté.
     *
     * @return string
     */
    public function source_type(): ?string {
        return c1::CODE;
    }

    /**
     * Vrai si le service est réglé.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return $this->client->is_configured();
    }

    /**
     * Vérifie que le service répond.
     *
     * @return string
     */
    public function test_connection(): string {
        return get_string('connectortest:http', 'mod_ose', $this->client->ping());
    }

    /**
     * Interroge le service.
     *
     * @param \stdClass $campaign Campagne.
     * @return string
     */
    public function fetch(\stdClass $campaign): string {
        return $this->client->sessions($campaign);
    }

    /**
     * Traduit les séances en lignes du type C1, une par séance, sans doublon d'identifiant.
     *
     * @param string $raw Réponse brute.
     * @param \stdClass $campaign Campagne.
     * @return array
     */
    public function map(string $raw, \stdClass $campaign): array {
        $payload = json_decode($raw, true);
        if (!is_array($payload) || !isset($payload['sessions']) || !is_array($payload['sessions'])) {
            throw new connector_exception('invalid');
        }
        $rows = [];
        foreach ($payload['sessions'] as $session) {
            $id = trim((string) ($session['id'] ?? ''));
            if ($id === '' || isset($rows[$id])) {
                // L'identifiant source est la clé : une séance rendue deux fois ne compte qu'une fois.
                continue;
            }
            $rows[$id] = ['line' => count($rows) + 1, 'sheet' => '', 'data' => [
                'sessionid' => $id,
                'hpduration' => (string) ($session['duration'] ?? ''),
                'hpperiod' => (string) ($session['date'] ?? ''),
                'slot' => (string) ($session['slot'] ?? ''),
                'public' => (string) ($session['public'] ?? ''),
                'subject' => (string) ($session['subject'] ?? ''),
                'teacher' => implode(', ', (array) ($session['teachers'] ?? [])),
                'room' => (string) ($session['room'] ?? ''),
                'memo' => (string) ($session['memo'] ?? ''),
            ]];
        }
        return array_values($rows);
    }
}
