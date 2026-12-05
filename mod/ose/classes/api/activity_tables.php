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

namespace mod_ose\api;

/**
 * Lecture, par les autres modules de la plateforme, des tableaux d'activités tenus par mod_ose :
 * enseignants référents de stage (instantané lu dans mod_stage) et rôles de thèse (instantané lu
 * dans mod_these). Lecture seule ; les contrôles d'accès sont à la charge de l'appelant, sauf par
 * les services web mod_ose_get_referents et mod_ose_get_thesis_roles qui les font.
 *
 * Exemple : \mod_ose\api\activity_tables::students_of_teacher($USER->id) rend les étudiants dont
 * l'enseignant est référent dans le dernier instantané enregistré.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_tables {
    /** Tableau des référents de stage. */
    const REFERENTS = 'referents';
    /** Tableau des rôles de thèse. */
    const THESES = 'theses';
    /** Tableaux, avec leur table. */
    const TABLES = [self::REFERENTS => 'ose_referent', self::THESES => 'ose_thesis_role'];

    /**
     * Campagne dont l'instantané est le plus récent.
     *
     * @param string $table REFERENTS ou THESES.
     * @param int $oseid Instance de mod_ose, 0 pour toutes.
     * @return int Campagne, 0 si aucun instantané.
     */
    public static function latest_campaignid(string $table, int $oseid = 0): int {
        global $DB;

        $params = [];
        $where = '';
        if ($oseid) {
            $where = 'WHERE c.oseid = :oseid';
            $params['oseid'] = $oseid;
        }
        $sql = "SELECT t.campaignid, MAX(t.timesnapshot) AS latest
                  FROM {" . self::TABLES[$table] . "} t
                  JOIN {ose_campaign} c ON c.id = t.campaignid
                       $where
              GROUP BY t.campaignid
              ORDER BY MAX(t.timesnapshot) DESC, t.campaignid DESC";
        $records = $DB->get_records_sql($sql, $params, 0, 1);
        return $records ? (int) reset($records)->campaignid : 0;
    }

    /**
     * Lignes d'un tableau, filtrées.
     *
     * @param string $table REFERENTS ou THESES.
     * @param int $campaignid Campagne ; 0 pour la dernière.
     * @param array $filters teacherid, studentid, activityid (stageid ou theseid), role, agentid, search.
     * @param int $oseid Instance où chercher la dernière campagne, 0 pour toutes.
     * @return \stdClass[]
     */
    public static function rows(string $table, int $campaignid = 0, array $filters = [], int $oseid = 0): array {
        global $DB;

        if (!isset(self::TABLES[$table])) {
            throw new \coding_exception('Unknown activity table ' . $table);
        }
        $campaignid = $campaignid ?: self::latest_campaignid($table, $oseid);
        if (!$campaignid) {
            return [];
        }
        $where = ['campaignid = :campaignid'];
        $params = ['campaignid' => $campaignid];
        foreach (['teacherid', 'studentid', 'agentid'] as $field) {
            if (!empty($filters[$field])) {
                $where[] = "$field = :$field";
                $params[$field] = (int) $filters[$field];
            }
        }
        if (!empty($filters['activityid'])) {
            $field = $table === self::REFERENTS ? 'stageid' : 'theseid';
            $where[] = "$field = :activityid";
            $params['activityid'] = (int) $filters['activityid'];
        }
        if ($table === self::THESES && !empty($filters['role'])) {
            $where[] = 'role = :role';
            $params['role'] = (string) $filters['role'];
        }
        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $where[] = '(' . $DB->sql_like('studentname', ':s1', false, false) . ' OR '
                . $DB->sql_like('teachername', ':s2', false, false) . ')';
            $params['s1'] = $params['s2'] = '%' . $DB->sql_like_escape($search) . '%';
        }
        $sort = $table === self::REFERENTS ? 'stagename, teachername, studentname, id' : 'defensedate, dossierid, role, id';
        return array_values($DB->get_records_select(self::TABLES[$table], implode(' AND ', $where), $params, $sort));
    }

    /**
     * Référents d'un étudiant.
     *
     * @param int $studentid Compte de l'étudiant.
     * @param int $campaignid Campagne ; 0 pour la dernière.
     * @return \stdClass[] stageid, stagename, teacherid, teachername, agentid, timesnapshot.
     */
    public static function referents_of_student(int $studentid, int $campaignid = 0): array {
        return self::rows(self::REFERENTS, $campaignid, ['studentid' => $studentid]);
    }

    /**
     * Étudiants dont un enseignant est référent.
     *
     * @param int $teacherid Compte de l'enseignant.
     * @param int $campaignid Campagne ; 0 pour la dernière.
     * @return \stdClass[] stageid, stagename, studentid, studentname, timesnapshot.
     */
    public static function students_of_teacher(int $teacherid, int $campaignid = 0): array {
        return self::rows(self::REFERENTS, $campaignid, ['teacherid' => $teacherid]);
    }

    /**
     * Rôles de thèse d'un enseignant.
     *
     * @param int $teacherid Compte de l'enseignant.
     * @param int $campaignid Campagne ; 0 pour la dernière.
     * @return \stdClass[] dossierid, studentname, title (vide si confidentiel), defensedate, role, timesnapshot.
     */
    public static function thesis_roles_of_teacher(int $teacherid, int $campaignid = 0): array {
        return self::rows(self::THESES, $campaignid, ['teacherid' => $teacherid]);
    }
}
