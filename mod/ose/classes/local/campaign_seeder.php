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

namespace mod_ose\local;

use mod_ose\local\activity\mission_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\connector\hp_rules;
use mod_ose\local\connector\sync_manager;
use mod_ose\local\source\source_importer;

/**
 * Reprises d'une campagne sur la suivante, choisies dans l'assistant de création.
 *
 * Chaque reprise est une option nommée, rattachée à une étape de l'assistant. Une option dont les
 * données n'existent pas encore dans le module est annoncée mais indisponible : elle le deviendra
 * quand la partie correspondante sera livrée, sans changer l'assistant.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_seeder {
    /** Étape de l'assistant : copie des barèmes et des listes. */
    const STEP_SETTINGS = 2;
    /** Étape de l'assistant : reprise des référentiels. */
    const STEP_REFERENTIALS = 3;
    /** Étape de l'assistant : reprise de données d'amorçage. */
    const STEP_SEEDDATA = 4;

    /**
     * Options de reprise, dans l'ordre d'affichage.
     *
     * @return array clé => ['step' => étape, 'available' => bool, 'default' => bool].
     */
    public static function options(): array {
        return [
            'settings' => ['step' => self::STEP_SETTINGS, 'available' => true, 'default' => true],
            'agents' => ['step' => self::STEP_REFERENTIALS, 'available' => true, 'default' => true],
            'departments' => ['step' => self::STEP_REFERENTIALS, 'available' => true, 'default' => true],
            'sourcedefs' => ['step' => self::STEP_REFERENTIALS, 'available' => true, 'default' => true],
            'instances' => ['step' => self::STEP_REFERENTIALS, 'available' => false, 'default' => true],
            'aliases' => ['step' => self::STEP_REFERENTIALS, 'available' => true, 'default' => true],
            'importtemplates' => ['step' => self::STEP_REFERENTIALS, 'available' => false, 'default' => true],
            'hprules' => ['step' => self::STEP_REFERENTIALS, 'available' => true, 'default' => true],
            'connectors' => ['step' => self::STEP_REFERENTIALS, 'available' => true, 'default' => true],
            'coordinations' => ['step' => self::STEP_SEEDDATA, 'available' => false, 'default' => false],
            'visits' => ['step' => self::STEP_SEEDDATA, 'available' => false, 'default' => false],
            'missions' => ['step' => self::STEP_SEEDDATA, 'available' => true, 'default' => true],
            'forecast' => ['step' => self::STEP_SEEDDATA, 'available' => false, 'default' => false],
        ];
    }

    /**
     * Ce que chaque reprise demandée copierait de la campagne reprise : le récapitulatif de
     * l'assistant le montre avant la création.
     *
     * @param \stdClass $previous Campagne reprise.
     * @param string[] $selected Clés des options cochées.
     * @return int[] Clé => nombre d'éléments de la campagne reprise, pour les options disponibles cochées.
     */
    public static function preview(\stdClass $previous, array $selected): array {
        global $DB;

        $options = self::options();
        $counts = [];
        foreach ($selected as $key) {
            if (empty($options[$key]['available'])) {
                continue;
            }
            switch ($key) {
                case 'settings':
                    $counts[$key] = config_manager::current_version((int) $previous->id) ? 1 : 0;
                    break;
                case 'agents':
                    $counts[$key] = $DB->count_records('ose_agent', ['campaignid' => $previous->id, 'included' => 1]);
                    break;
                case 'departments':
                    $counts[$key] = $DB->count_records('ose_dept', ['campaignid' => $previous->id]);
                    break;
                case 'sourcedefs':
                    $counts[$key] = $DB->count_records('ose_source_def', ['campaignid' => $previous->id]);
                    break;
                case 'aliases':
                    $counts[$key] = $DB->count_records('ose_alias', ['campaignid' => $previous->id]);
                    break;
                case 'hprules':
                    $counts[$key] = count(hp_rules::get_all((int) $previous->id));
                    break;
                case 'missions':
                    $counts[$key] = $DB->count_records('ose_mission', ['campaignid' => $previous->id]);
                    break;
                case 'connectors':
                    $counts[$key] = $DB->count_records_select(
                        'ose_connector_state',
                        'campaignid = ? AND options IS NOT NULL',
                        [$previous->id]
                    );
                    break;
            }
        }
        return $counts;
    }

    /**
     * Options d'une étape de l'assistant.
     *
     * @param int $step Étape.
     * @return array clé => définition.
     */
    public static function options_for_step(int $step): array {
        return array_filter(self::options(), static function (array $option) use ($step): bool {
            return $option['step'] === $step;
        });
    }

    /**
     * Applique à une nouvelle campagne les reprises demandées. À appeler dans la transaction qui
     * crée la campagne.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @param string[] $selected Clés des options cochées.
     * @return array clé => nombre d'éléments repris, pour les seules options appliquées.
     */
    public static function apply(\stdClass $campaign, \stdClass $previous, array $selected): array {
        global $USER;

        $options = self::options();
        $selected = array_values(array_filter($selected, static function (string $key) use ($options): bool {
            return !empty($options[$key]['available']);
        }));
        $done = [];
        if (in_array('settings', $selected, true)) {
            $done['settings'] = config_manager::copy($campaign, $previous);
        }
        // L'ordre compte : les agents et les sources attendues désignent la copie des
        // départements, les alias la copie des agents — jamais un objet de l'an passé.
        $deptmap = [];
        if (in_array('departments', $selected, true)) {
            $deptmap = self::copy_departments($campaign, $previous);
            $done['departments'] = count($deptmap);
        }
        $agentmap = [];
        if (in_array('agents', $selected, true)) {
            $agentmap = agent_manager::copy($campaign, $previous, $deptmap);
            $done['agents'] = count($agentmap);
        }
        if (in_array('aliases', $selected, true)) {
            $done['aliases'] = agent_manager::copy_aliases($campaign, $previous, $agentmap);
        }
        if (in_array('sourcedefs', $selected, true)) {
            $done['sourcedefs'] = self::copy_source_definitions($campaign, $previous, $deptmap);
        }
        if (in_array('hprules', $selected, true)) {
            $done['hprules'] = hp_rules::copy($campaign, $previous);
        }
        // Les affectations aux missions et les options des connecteurs (décisions par agent)
        // suivent la copie des agents : sans elle, seul le catalogue et les réglages généraux passent.
        if (in_array('missions', $selected, true)) {
            $done['missions'] = mission_manager::copy_catalogue($campaign, $previous, $agentmap, (int) $USER->id);
        }
        if (in_array('connectors', $selected, true)) {
            $done['connectors'] = sync_manager::copy_options($campaign, $previous, $agentmap);
        }
        return $done;
    }

    /**
     * Copie les départements et leurs responsables.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @return int[] Ancien identifiant de département => nouvel identifiant.
     */
    private static function copy_departments(\stdClass $campaign, \stdClass $previous): array {
        global $DB;

        $map = [];
        $now = time();
        foreach ($DB->get_records('ose_dept', ['campaignid' => $previous->id], 'sortorder, id') as $dept) {
            $oldid = $dept->id;
            unset($dept->id);
            $dept->campaignid = $campaign->id;
            $dept->timecreated = $now;
            $dept->timemodified = $now;
            $map[$oldid] = $DB->insert_record('ose_dept', $dept);
            foreach ($DB->get_records('ose_dept_head', ['deptid' => $oldid], 'id') as $head) {
                responsibility::add_department_head($map[$oldid], $head->userid);
            }
        }
        return $map;
    }

    /**
     * Copie les sources attendues, en décalant leur échéance de l'écart entre les deux campagnes.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @param int[] $deptmap Ancien identifiant de département => nouvel identifiant.
     * @return int Nombre de sources copiées.
     */
    private static function copy_source_definitions(\stdClass $campaign, \stdClass $previous, array $deptmap): int {
        global $DB;

        $count = 0;
        $now = time();
        $shift = $campaign->startdate - $previous->startdate;
        foreach ($DB->get_records('ose_source_def', ['campaignid' => $previous->id], 'sortorder, id') as $def) {
            $def->campaignid = $campaign->id;
            if ($def->deptid) {
                // Sans copie des départements, la source reste à réattribuer : mieux vaut aucun
                // déposant qu'un département d'une autre campagne.
                $def->deptid = $deptmap[$def->deptid] ?? null;
            }
            $def->duedate = $def->duedate ? $def->duedate + $shift : 0;
            $def->timecreated = $now;
            $def->timemodified = $now;
            $oldid = $def->id;
            unset($def->id);
            $newid = $DB->insert_record('ose_source_def', $def);
            // La correspondance des colonnes est mémorisée par définition de source : elle suit la copie.
            $map = $DB->get_record('ose_import_map', ['oseid' => $campaign->oseid,
                'importtype' => source_importer::type_for($oldid)]);
            if ($map) {
                unset($map->id);
                $map->importtype = source_importer::type_for($newid);
                $map->timemodified = $now;
                $DB->insert_record('ose_import_map', $map);
            }
            $count++;
        }
        return $count;
    }
}
