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

namespace mod_ose\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use mod_ose\api\activity_tables;

/**
 * Socle des services web qui lisent les tableaux d'activités : accès réservé à qui a la
 * capacité mod/ose:viewall, ou à l'enseignant qui ne lit que ses propres lignes.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class activity_table_base extends external_api {
    /**
     * Paramètres communs.
     *
     * @return array
     */
    protected static function common_parameters(): array {
        return [
            'cmid' => new external_value(PARAM_INT, 'Module de cours de l\'activité OSE'),
            'campaignid' => new external_value(PARAM_INT, 'Campagne ; 0 pour le dernier instantané', VALUE_DEFAULT, 0),
            'teacherid' => new external_value(PARAM_INT, 'Teacher user id; 0 for all', VALUE_DEFAULT, 0),
        ];
    }

    /**
     * Contrôle l'accès et rend la campagne lue.
     *
     * @param string $table Tableau (activity_tables::REFERENTS ou THESES).
     * @param int $cmid Module de cours.
     * @param int $campaignid Campagne demandée.
     * @param int $teacherid Enseignant demandé.
     * @return int Campagne lue (0 si aucun instantané).
     */
    protected static function check_access(string $table, int $cmid, int $campaignid, int $teacherid): int {
        global $DB, $USER;

        $cm = get_coursemodule_from_id('ose', $cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        if (!has_capability('mod/ose:viewall', $context) && (!$teacherid || $teacherid !== (int) $USER->id)) {
            throw new \required_capability_exception($context, 'mod/ose:viewall', 'nopermissions', '');
        }
        if ($campaignid) {
            $DB->get_record('ose_campaign', ['id' => $campaignid, 'oseid' => $cm->instance], 'id', MUST_EXIST);
            return $campaignid;
        }
        return activity_tables::latest_campaignid($table, (int) $cm->instance);
    }
}
