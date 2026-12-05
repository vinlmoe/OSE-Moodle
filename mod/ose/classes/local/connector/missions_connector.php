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

use mod_ose\local\activity\mission_manager;
use mod_ose\local\activity\ripec_c2;
use mod_ose\local\source\c5;

/**
 * Connecteur interne « missions » : verse au préremplissage le tableau missions × agents tenu
 * dans le module. Une ligne par affectation, attribuée à l'agent sans rapprochement de nom.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class missions_connector implements connector {
    /**
     * Nom technique.
     *
     * @return string
     */
    public function name(): string {
        return 'missions';
    }

    /**
     * Type de source alimenté.
     *
     * @return string|null
     */
    public function source_type(): ?string {
        return c5::CODE;
    }

    /**
     * Toujours disponible : le tableau est dans le module.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return true;
    }

    /**
     * Rien à joindre.
     *
     * @return string
     */
    public function test_connection(): string {
        return get_string('connectorinternal', 'mod_ose');
    }

    /**
     * Affectations de la campagne, en JSON.
     *
     * @param \stdClass $campaign Campagne.
     * @return string
     */
    public function fetch(\stdClass $campaign): string {
        $rows = [];
        foreach (mission_manager::assignments((int) $campaign->id) as $assignment) {
            // Une quote-part se lit dans le commentaire de la ligne préremplie.
            $share = mission_manager::share($assignment);
            $comment = trim((string) $assignment->comment);
            if (abs($share - 100) >= 0.00005) {
                $comment = trim(get_string('missionsharenote', 'mod_ose', ripec_c2::format($share)) . ' ' . $comment);
            }
            $rows[] = ['mission' => (string) $assignment->label, 'eqtd' => mission_manager::eqtd($assignment),
                'comment' => $comment, 'agentid' => (string) $assignment->agentid,
                'agentname' => trim($assignment->lastname . ' ' . $assignment->firstname)];
        }
        return json_encode(['assignments' => $rows], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Une ligne de source par affectation.
     *
     * @param string $raw Réponse de fetch().
     * @param \stdClass $campaign Campagne.
     * @return array
     */
    public function map(string $raw, \stdClass $campaign): array {
        $payload = json_decode($raw, true);
        if (!is_array($payload) || !isset($payload['assignments']) || !is_array($payload['assignments'])) {
            throw new connector_exception('invalid');
        }
        $rows = [];
        foreach ($payload['assignments'] as $data) {
            $rows[] = ['line' => count($rows) + 1, 'sheet' => '', 'data' => array_map('strval', (array) $data)];
        }
        return $rows;
    }
}
