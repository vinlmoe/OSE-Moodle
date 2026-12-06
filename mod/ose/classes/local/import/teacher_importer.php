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

namespace mod_ose\local\import;

use mod_ose\local\agent_manager;
use mod_ose\local\matching\name_matcher;

/**
 * Import de la liste des enseignants : crée les agents de la campagne ou complète leur fiche.
 *
 * Un agent existant est reconnu par son identifiant RH, sinon par son courriel, sinon par son
 * nom et son prénom. Une cellule vide laisse la valeur en place.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacher_importer extends importer {
    #[\Override]
    public function type(): string {
        return 'teachers';
    }

    #[\Override]
    public function capability(): string {
        return 'mod/ose:managehr';
    }

    #[\Override]
    public function fields(): array {
        return ['lastname' => true, 'firstname' => true, 'email' => false, 'hrid' => false, 'shortname' => false,
            'campus' => false, 'status' => false, 'corps' => false, 'discipline' => false, 'department' => false];
    }

    #[\Override]
    public function analyse(\stdClass $campaign, array $rows): array {
        global $DB;

        $agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id]);
        $index = self::index_agents($agents);
        $allowed = agent_manager::allowed_values((int) $campaign->id);
        $depts = [];
        foreach ($DB->get_records('ose_dept', ['campaignid' => $campaign->id]) as $dept) {
            $depts[table_reader::normalise_header($dept->name)] = (int) $dept->id;
        }

        $lines = [];
        $seen = [];
        foreach ($rows as $row) {
            $data = $row['data'];
            $line = ['line' => $row['line'], 'label' => trim($data['lastname'] . ' ' . $data['firstname']), 'messages' => [],
                'data' => [], 'targetid' => null, 'action' => self::ACTION_ERROR];
            if (trim($data['lastname']) === '' || trim($data['firstname']) === '') {
                $line['messages'][] = get_string('import:error:namerequired', 'mod_ose');
                $lines[] = $line;
                continue;
            }
            $key = name_matcher::sorted_key($data['lastname'] . ' ' . $data['firstname']);
            if (isset($seen[$key])) {
                $line['messages'][] = get_string('import:error:duplicateline', 'mod_ose', $seen[$key]);
                $lines[] = $line;
                continue;
            }
            $seen[$key] = $row['line'];

            $values = [];
            foreach (['lastname', 'firstname', 'email', 'hrid', 'shortname', 'campus', 'status', 'corps', 'discipline'] as $field) {
                if (trim($data[$field]) !== '') {
                    $values[$field] = trim($data[$field]);
                }
            }
            if (!agent_manager::match_lists($allowed, $values, $line['messages'])) {
                $lines[] = $line;
                continue;
            }
            if (trim($data['department']) !== '') {
                $deptkey = table_reader::normalise_header($data['department']);
                if (isset($depts[$deptkey])) {
                    $values['deptid'] = $depts[$deptkey];
                } else {
                    $line['messages'][] = get_string('import:warning:unknowndept', 'mod_ose', $data['department']);
                }
            }
            if (!empty($values['email'])) {
                $userid = $DB->get_field('user', 'id', ['email' => $values['email'], 'deleted' => 0], IGNORE_MULTIPLE);
                if ($userid) {
                    $values['userid'] = (int) $userid;
                } else {
                    $line['messages'][] = get_string('import:warning:nouser', 'mod_ose', $values['email']);
                }
            }

            $agentid = self::find($index, $values['hrid'] ?? '', $values['email'] ?? '', $key);
            if ($agentid) {
                $changes = array_filter($values, static function ($value, string $field) use ($agents, $agentid): bool {
                    return (string) $agents[$agentid]->$field !== (string) $value;
                }, ARRAY_FILTER_USE_BOTH);
                $line['targetid'] = $agentid;
                $line['data'] = $changes;
                $line['action'] = $changes ? self::ACTION_UPDATE : self::ACTION_UNCHANGED;
            } else {
                $line['data'] = $values;
                $line['action'] = self::ACTION_CREATE;
            }
            $lines[] = $line;
        }
        return $lines;
    }

    #[\Override]
    public function apply(\stdClass $campaign, array $lines): array {
        foreach ($lines as $line) {
            if ($line['action'] === self::ACTION_CREATE || $line['action'] === self::ACTION_UPDATE) {
                $data = (object) $line['data'];
                $data->id = $line['targetid'];
                agent_manager::save($campaign, $data, 'import');
            }
        }
        return [];
    }

    /**
     * Index des agents d'une campagne par identifiant RH, courriel et nom.
     *
     * @param \stdClass[] $agents Agents.
     * @return array ['hrid' => [...], 'email' => [...], 'name' => [clé => identifiants]].
     */
    public static function index_agents(array $agents): array {
        $index = ['hrid' => [], 'email' => [], 'name' => []];
        foreach ($agents as $agent) {
            if ($agent->hrid !== '') {
                $index['hrid'][\core_text::strtolower($agent->hrid)] = (int) $agent->id;
            }
            if ($agent->email !== '') {
                $index['email'][\core_text::strtolower($agent->email)] = (int) $agent->id;
            }
            $index['name'][name_matcher::sorted_key($agent->lastname . ' ' . $agent->firstname)][] = (int) $agent->id;
        }
        return $index;
    }

    /**
     * Cherche un agent dans l'index.
     *
     * @param array $index Index.
     * @param string $hrid Identifiant RH.
     * @param string $email Courriel.
     * @param string $key Clé « mots triés » du nom.
     * @return int|null
     */
    public static function find(array $index, string $hrid, string $email, string $key): ?int {
        if ($hrid !== '' && isset($index['hrid'][\core_text::strtolower($hrid)])) {
            return $index['hrid'][\core_text::strtolower($hrid)];
        }
        if ($email !== '' && isset($index['email'][\core_text::strtolower($email)])) {
            return $index['email'][\core_text::strtolower($email)];
        }
        // Deux homonymes ne se départagent pas par le nom : la ligne créerait alors un troisième
        // agent, ce que l'aperçu laisse voir.
        if (isset($index['name'][$key]) && count($index['name'][$key]) === 1) {
            return $index['name'][$key][0];
        }
        return null;
    }
}
