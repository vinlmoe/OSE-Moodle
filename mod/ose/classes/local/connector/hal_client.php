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
 * Appels à l'interface de recherche de l'archive ouverte. Seul ce client parle au réseau ; il ne
 * rend que la réponse brute et ne laisse rien fuir d'autre qu'un code HTTP en cas d'échec.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hal_client {
    /** @var int Délai d'attente d'une réponse, en secondes. */
    const TIMEOUT = 60;

    /** @var int Délai d'attente de la connexion, en secondes. */
    const CONNECT_TIMEOUT = 10;

    /**
     * Vrai si la collection de l'établissement est renseignée.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return trim((string) get_config('mod_ose', 'halurl')) !== ''
            && trim((string) get_config('mod_ose', 'halcollection')) !== '';
    }

    /**
     * Recherche dans une collection.
     *
     * @param string $query Requête (paramètre q).
     * @param string[] $filters Filtres (paramètres fq).
     * @param array $params Autres paramètres : fl, sort, rows.
     * @return string Réponse brute, en JSON.
     * @throws connector_exception Si le service ne répond pas, ou pas avec un succès.
     */
    public function search(string $query, array $filters, array $params): string {
        $parts = ['q=' . rawurlencode($query)];
        foreach ($filters as $filter) {
            $parts[] = 'fq=' . rawurlencode($filter);
        }
        foreach ($params + ['wt' => 'json'] as $name => $value) {
            $parts[] = rawurlencode($name) . '=' . rawurlencode((string) $value);
        }
        $url = rtrim(trim((string) get_config('mod_ose', 'halurl')), '/') . '/'
            . rawurlencode(trim((string) get_config('mod_ose', 'halcollection'))) . '/?' . implode('&', $parts);

        // La classe curl de Moodle applique les restrictions du site (hôtes et ports bloqués).
        $curl = new \curl();
        $body = $curl->get($url, null, ['CURLOPT_TIMEOUT' => self::TIMEOUT, 'CURLOPT_CONNECTTIMEOUT' => self::CONNECT_TIMEOUT]);
        if ($curl->get_errno()) {
            throw new connector_exception('unreachable');
        }
        $status = (int) ($curl->get_info()['http_code'] ?? 0);
        if ($status !== 200) {
            throw new connector_exception('http', $status);
        }
        return (string) $body;
    }
}
