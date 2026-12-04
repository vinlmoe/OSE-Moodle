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
use mod_ose\local\connector\hyperplanning_client;

/**
 * Faux client de l'emploi du temps : rend des séances dans la structure normalisée, ou tombe en
 * panne à la demande. Aucun appel réseau.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_hyperplanning_client extends hyperplanning_client {
    /** @var array Séances rendues par le faux service. */
    public $sessions = [];

    /** @var bool Vrai pour simuler une panne. */
    public $down = false;

    /**
     * Le faux service est toujours réglé.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return true;
    }

    /**
     * Le faux service répond toujours.
     *
     * @return int
     */
    public function ping(): int {
        return 200;
    }

    /**
     * Séances enregistrées.
     *
     * @param \stdClass $campaign Campagne.
     * @return string
     */
    public function sessions(\stdClass $campaign): string {
        if ($this->down) {
            throw new connector_exception('unreachable');
        }
        return json_encode(['sessions' => $this->sessions]);
    }
}
