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

namespace mod_ose;

use mod_ose\local\connector\connector_exception;
use mod_ose\local\connector\hal_client;

/**
 * Faux client de l'archive ouverte : rejoue des réponses enregistrées et anonymisées, compte les
 * appels, et peut tomber en panne à la demande. Aucun appel réseau.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_hal_client extends hal_client {
    /** @var array Appels reçus : [requête, filtres, paramètres]. */
    public $calls = [];

    /** @var string Fichier rejoué pour la requête sur la collection. */
    public $collection = 'collection';

    /** @var int|null Numéro de l'appel à partir duquel le service tombe en panne ; nul s'il répond. */
    public $failfrom = null;

    /** @var string|null Réponse à rendre telle quelle, pour simuler une réponse illisible. */
    public $garbage = null;

    /**
     * Le faux service est toujours réglé.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return true;
    }

    /**
     * Rejoue la réponse enregistrée qui correspond à la requête.
     *
     * @param string $query Requête.
     * @param string[] $filters Filtres.
     * @param array $params Autres paramètres.
     * @return string
     */
    public function search(string $query, array $filters, array $params): string {
        $this->calls[] = [$query, $filters, $params];
        if ($this->failfrom !== null && count($this->calls) >= $this->failfrom) {
            throw new connector_exception('http', 503);
        }
        if ($this->garbage !== null) {
            return $this->garbage;
        }
        $file = $this->collection;
        if (strpos($query, 'authFullName_t:') === 0) {
            $file = 'author_none';
            foreach (['marchand', 'hebrard'] as $name) {
                if (stripos(\core_text::specialtoascii($query), $name) !== false) {
                    $file = 'author_' . $name;
                }
            }
        }
        return file_get_contents(__DIR__ . '/hal/' . $file . '.json');
    }
}
