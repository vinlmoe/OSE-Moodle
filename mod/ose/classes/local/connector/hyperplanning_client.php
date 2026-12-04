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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/filelib.php');

/**
 * Appels au service web de l'emploi du temps. Les opérations du service dépendent de la version
 * installée dans l'établissement : tant qu'elles n'ont pas été relevées dans sa documentation,
 * ce client sait seulement vérifier que l'adresse répond, et le fichier d'extraction reste la
 * voie d'alimentation.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hyperplanning_client {
    /** @var int Délai d'attente d'une réponse, en secondes. */
    const TIMEOUT = 30;

    /**
     * Vrai si l'adresse du service et le compte technique sont renseignés.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return trim((string) get_config('mod_ose', 'hpurl')) !== '' && trim((string) get_config('mod_ose', 'hpuser')) !== '';
    }

    /**
     * Vérifie que l'adresse du service répond.
     *
     * @return int Code HTTP de la réponse.
     * @throws connector_exception Si l'adresse ne répond pas.
     */
    public function ping(): int {
        // La classe curl de Moodle applique les restrictions du site (hôtes et ports bloqués).
        $curl = new \curl();
        $curl->head(trim((string) get_config('mod_ose', 'hpurl')), ['CURLOPT_TIMEOUT' => self::TIMEOUT,
            'CURLOPT_CONNECTTIMEOUT' => self::TIMEOUT]);
        if ($curl->get_errno()) {
            throw new connector_exception('unreachable');
        }
        return (int) ($curl->get_info()['http_code'] ?? 0);
    }

    /**
     * Séances de la campagne, dans la structure normalisée que le connecteur traduit.
     *
     * @param \stdClass $campaign Campagne.
     * @return string JSON : {"sessions": [{"id", "date", "slot", "duration", "subject", "memo", "public", "room",
     *                "teachers": []}]}.
     * @throws connector_exception Tant que les opérations du service ne sont pas connues.
     */
    public function sessions(\stdClass $campaign): string {
        throw new connector_exception('hpoperations');
    }
}
