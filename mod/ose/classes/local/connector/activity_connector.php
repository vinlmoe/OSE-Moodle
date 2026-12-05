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

use mod_ose\local\prefill\settings;

/**
 * Connecteur qui lit les tables d'un autre module de la plateforme (mod_stage, mod_these),
 * sans rien y écrire ni appeler son code. Il n'est disponible que si le module est installé.
 * Chaque synchronisation fraîche enregistre un instantané daté, consultable par les autres
 * modules (\mod_ose\api\activity_tables).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class activity_connector implements connector {
    /**
     * Composant lu, par exemple « mod_stage ».
     *
     * @return string
     */
    abstract public function component(): string;

    /**
     * Tables lues : toutes doivent exister.
     *
     * @return string[]
     */
    abstract protected function tables(): array;

    /**
     * Enregistre l'instantané tiré d'une réponse fraîche.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $raw Réponse de fetch().
     * @param int $time Date de l'instantané.
     * @return array count (lignes enregistrées), unmatched (enseignants sans fiche d'agent),
     *               ignored (personnes écartées faute de compte).
     */
    abstract public function snapshot(\stdClass $campaign, string $raw, int $time): array;

    /**
     * Le module lu est-il installé ?
     *
     * @return bool
     */
    public function is_configured(): bool {
        global $DB;

        if (\core_component::get_component_directory($this->component()) === null) {
            return false;
        }
        $dbman = $DB->get_manager();
        foreach ($this->tables() as $table) {
            if (!$dbman->table_exists($table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Compte les activités du module lu.
     *
     * @return string
     */
    public function test_connection(): string {
        global $DB;

        if (!$this->is_configured()) {
            throw new connector_exception('moduleabsent', $this->component());
        }
        $module = substr($this->component(), 4);
        return get_string('connectoractivities', 'mod_ose', $DB->count_records($module));
    }

    /**
     * Activités du module lu, pour le choix du gestionnaire.
     *
     * @return string[] Identifiant => « cours : nom ».
     */
    public function activities(): array {
        global $DB;

        if (!$this->is_configured()) {
            return [];
        }
        $module = substr($this->component(), 4);
        $sql = "SELECT m.id, m.name, c.shortname
                  FROM {" . $module . "} m
                  JOIN {course} c ON c.id = m.course
              ORDER BY c.shortname, m.name, m.id";
        $menu = [];
        foreach ($DB->get_records_sql($sql) as $record) {
            $menu[(int) $record->id] = format_string($record->shortname) . ' : ' . format_string($record->name);
        }
        return $menu;
    }

    /**
     * Une activité au moins est-elle choisie pour la campagne ?
     *
     * @param int $campaignid Campagne.
     * @return bool
     */
    public function has_activities(int $campaignid): bool {
        return (bool) array_filter(array_map(
            'intval',
            (array) (sync_manager::options($campaignid, $this->name())['activities'] ?? [])
        ));
    }

    /**
     * Activités choisies pour la campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @return int[]
     * @throws connector_exception Si aucune activité n'est choisie.
     */
    protected function chosen(\stdClass $campaign): array {
        $ids = array_values(array_filter(array_map(
            'intval',
            (array) (sync_manager::options((int) $campaign->id, $this->name())['activities'] ?? [])
        )));
        if (!$ids) {
            throw new connector_exception('noactivity');
        }
        return $ids;
    }

    /**
     * Agents de la campagne, par compte.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[] Compte => agent (id, lastname, firstname).
     */
    protected static function agents_by_user(int $campaignid): array {
        global $DB;

        $agents = [];
        $records = $DB->get_records_select(
            'ose_agent',
            'campaignid = :campaignid AND userid > 0',
            ['campaignid' => $campaignid],
            'id',
            'id, userid, lastname, firstname'
        );
        foreach ($records as $agent) {
            $agents[(int) $agent->userid] = $agents[(int) $agent->userid] ?? $agent;
        }
        return $agents;
    }

    /**
     * Noms complets de comptes.
     *
     * @param int[] $userids Comptes.
     * @return string[] Compte => nom (« Nom Prénom »).
     */
    protected static function user_names(array $userids): array {
        global $DB;

        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids);
        $names = [];
        foreach ($DB->get_records_select('user', "id $insql", $params, '', 'id, lastname, firstname') as $user) {
            $names[(int) $user->id] = trim($user->lastname . ' ' . $user->firstname);
        }
        return $names;
    }

    /**
     * Valeur d'une variable du paramétrage de la campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $id Variable.
     * @return string
     */
    protected static function variable(\stdClass $campaign, string $id): string {
        return (new settings((int) $campaign->id))->text($id);
    }

    /**
     * Décode une réponse de fetch().
     *
     * @param string $raw Réponse.
     * @param string $key Clé de la liste attendue.
     * @return array
     */
    protected static function decode(string $raw, string $key): array {
        $payload = json_decode($raw, true);
        if (!is_array($payload) || !isset($payload[$key]) || !is_array($payload[$key])) {
            throw new connector_exception('invalid');
        }
        return $payload[$key];
    }
}
