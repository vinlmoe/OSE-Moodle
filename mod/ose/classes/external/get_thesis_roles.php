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

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_ose\api\activity_tables;

/**
 * mod_ose_get_thesis_roles : rôles tenus dans les thèses (direction, présidence, membre du
 * jury) du dernier instantané (ou d'une campagne), filtrés par enseignant.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_thesis_roles extends activity_table_base {
    /**
     * Paramètres.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::common_parameters());
    }

    /**
     * Lit le tableau.
     *
     * @param int $cmid Module de cours.
     * @param int $campaignid Campagne, 0 pour la dernière.
     * @param int $teacherid Enseignant, 0 pour tous.
     * @return array
     */
    public static function execute(int $cmid, int $campaignid = 0, int $teacherid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'campaignid' => $campaignid,
            'teacherid' => $teacherid]);
        $campaignid = self::check_access(
            activity_tables::THESES,
            $params['cmid'],
            $params['campaignid'],
            $params['teacherid']
        );
        $rows = [];
        if ($campaignid) {
            foreach (activity_tables::rows(activity_tables::THESES, $campaignid, ['teacherid' => $params['teacherid']]) as $row) {
                $rows[] = ['dossierid' => (int) $row->dossierid, 'studentid' => (int) $row->studentid,
                    'studentname' => (string) $row->studentname, 'title' => (string) $row->title,
                    'confidential' => (int) $row->confidential, 'defensedate' => (int) $row->defensedate,
                    'role' => (string) $row->role, 'teacherid' => (int) $row->teacherid,
                    'teachername' => (string) $row->teachername, 'agentid' => (int) $row->agentid,
                    'timesnapshot' => (int) $row->timesnapshot];
            }
        }
        return ['campaignid' => $campaignid, 'roles' => $rows];
    }

    /**
     * Résultat.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'campaignid' => new external_value(PARAM_INT, 'Campagne lue, 0 si aucun instantané'),
            'roles' => new external_multiple_structure(new external_single_structure([
                'dossierid' => new external_value(PARAM_INT, 'Dossier mod_these'),
                'studentid' => new external_value(PARAM_INT, 'Étudiant'),
                'studentname' => new external_value(PARAM_TEXT, 'Nom de l\'étudiant'),
                'title' => new external_value(PARAM_TEXT, 'Titre ; vide si le dossier est confidentiel'),
                'confidential' => new external_value(PARAM_INT, '1 si le dossier est confidentiel'),
                'defensedate' => new external_value(PARAM_INT, 'Date de soutenance'),
                'role' => new external_value(PARAM_ALPHA, 'director, president ou member'),
                'teacherid' => new external_value(PARAM_INT, 'Teacher user id'),
                'teachername' => new external_value(PARAM_TEXT, 'Teacher name'),
                'agentid' => new external_value(PARAM_INT, 'Fiche d\'agent, 0 si aucune'),
                'timesnapshot' => new external_value(PARAM_INT, 'Date de l\'instantané'),
            ])),
        ]);
    }
}
