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

use mod_ose\local\activity\council_manager;
use mod_ose\local\source\c6;

/**
 * Connecteur interne « conseils » : verse au préremplissage la liste des membres des conseils
 * tenue dans le module. Une ligne par membre, attribuée à l'agent sans rapprochement de nom.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class councils_connector implements connector {
    /**
     * Nom technique.
     *
     * @return string
     */
    public function name(): string {
        return 'councils';
    }

    /**
     * Type de source alimenté.
     *
     * @return string|null
     */
    public function source_type(): ?string {
        return c6::CODE;
    }

    /**
     * Toujours disponible : la liste est dans le module.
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
     * Membres de la campagne, en JSON.
     *
     * @param \stdClass $campaign Campagne.
     * @return string
     */
    public function fetch(\stdClass $campaign): string {
        $rows = [];
        foreach (council_manager::members((int) $campaign->id) as $member) {
            $rows[] = ['instance' => (string) $member->name, 'meetingstatus' => (string) $member->meetingstatus,
                'mandatestart' => council_manager::day((int) $member->mandatestart),
                'mandateend' => council_manager::day((int) $member->mandateend),
                'agentid' => (string) $member->agentid, 'agentname' => trim($member->lastname . ' ' . $member->firstname)];
        }
        return json_encode(['members' => $rows], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Une ligne de source par membre.
     *
     * @param string $raw Réponse de fetch().
     * @param \stdClass $campaign Campagne.
     * @return array
     */
    public function map(string $raw, \stdClass $campaign): array {
        $payload = json_decode($raw, true);
        if (!is_array($payload) || !isset($payload['members']) || !is_array($payload['members'])) {
            throw new connector_exception('invalid');
        }
        $rows = [];
        foreach ($payload['members'] as $data) {
            $rows[] = ['line' => count($rows) + 1, 'sheet' => '', 'data' => array_map('strval', (array) $data)];
        }
        return $rows;
    }
}
