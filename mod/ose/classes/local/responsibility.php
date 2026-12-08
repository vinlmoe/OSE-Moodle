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

/**
 * Responsabilités d'un agent : déposer une source, suivre un département.
 *
 * Ce ne sont pas des rôles Moodle. Un enseignant-chercheur est d'abord un agent ; il peut en plus
 * être le déposant désigné d'une source ou le responsable d'un département, et cela se règle dans
 * l'administration du module. Les capacités mod/ose:deposit et mod/ose:viewdepartment sont données
 * à tous les agents : seules, elles n'ouvrent rien. Toute page et toute fonction externe passe par
 * cette classe, qui borne le droit aux sources et au département attribués à la personne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class responsibility {
    /**
     * Départements d'une campagne dont la personne est responsable.
     *
     * @param int $campaignid Campagne.
     * @param int $userid Personne.
     * @return \stdClass[] Départements, indexés par identifiant.
     */
    public static function departments_headed(int $campaignid, int $userid): array {
        global $DB;

        $sql = "SELECT d.*
                  FROM {ose_dept} d
                  JOIN {ose_dept_head} h ON h.deptid = d.id
                 WHERE d.campaignid = :campaignid AND h.userid = :userid
              ORDER BY d.sortorder, d.name";
        return $DB->get_records_sql($sql, ['campaignid' => $campaignid, 'userid' => $userid]);
    }

    /**
     * Sources d'une campagne que la personne doit déposer : celles dont elle est le déposant
     * désigné, et celles confiées à un département dont elle est responsable.
     *
     * @param int $campaignid Campagne.
     * @param int $userid Personne.
     * @return \stdClass[] Définitions de source, indexées par identifiant.
     */
    public static function sources_to_deposit(int $campaignid, int $userid): array {
        global $DB;

        // Les sources saisies par l'enseignant concernent chaque agent retenu de la campagne qui a un compte.
        $self = \mod_ose\local\source\sourcedef_manager::self_agent($campaignid, $userid) ? 1 : 0;
        $sql = "SELECT s.*
                  FROM {ose_source_def} s
                 WHERE s.campaignid = :campaignid
                       AND (s.depositorid = :userid
                            OR s.deptid IN (SELECT h.deptid FROM {ose_dept_head} h WHERE h.userid = :headid)
                            OR (s.selfdeposit = 1 AND 1 = :self))
              ORDER BY s.duedate, s.sortorder, s.id";
        return $DB->get_records_sql($sql, ['campaignid' => $campaignid, 'userid' => $userid, 'headid' => $userid,
            'self' => $self]);
    }

    /**
     * La personne peut-elle déposer cette source ?
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $sourcedef Définition de la source (ose_source_def).
     * @param int $userid Personne.
     * @return bool
     */
    public static function can_deposit(\context_module $context, \stdClass $sourcedef, int $userid): bool {
        global $DB;

        if (!has_capability('mod/ose:deposit', $context, $userid)) {
            return false;
        }
        if (!empty($sourcedef->selfdeposit)) {
            return \mod_ose\local\source\sourcedef_manager::self_agent((int) $sourcedef->campaignid, $userid) !== null;
        }
        if (!empty($sourcedef->depositorid) && (int) $sourcedef->depositorid === $userid) {
            return true;
        }
        return !empty($sourcedef->deptid)
            && $DB->record_exists('ose_dept_head', ['deptid' => $sourcedef->deptid, 'userid' => $userid]);
    }

    /**
     * La personne peut-elle lire les déclarations de ce département ?
     *
     * Celui qui lit toutes les déclarations (mod/ose:viewall) lit aussi celles-ci ; sinon il faut
     * être responsable du département.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param int $deptid Département.
     * @param int $userid Personne.
     * @return bool
     */
    public static function can_view_department(\context_module $context, int $deptid, int $userid): bool {
        global $DB;

        if (has_capability('mod/ose:viewall', $context, $userid)) {
            return true;
        }
        return has_capability('mod/ose:viewdepartment', $context, $userid)
            && $DB->record_exists('ose_dept_head', ['deptid' => $deptid, 'userid' => $userid]);
    }

    /**
     * Désigne une personne responsable d'un département. Sans effet si elle l'est déjà.
     *
     * @param int $deptid Département.
     * @param int $userid Personne.
     */
    public static function add_department_head(int $deptid, int $userid): void {
        global $DB;

        if (!$DB->record_exists('ose_dept_head', ['deptid' => $deptid, 'userid' => $userid])) {
            $DB->insert_record('ose_dept_head', (object) ['deptid' => $deptid, 'userid' => $userid, 'timecreated' => time()]);
        }
    }

    /**
     * Retire à une personne la responsabilité d'un département.
     *
     * @param int $deptid Département.
     * @param int $userid Personne.
     */
    public static function remove_department_head(int $deptid, int $userid): void {
        global $DB;

        $DB->delete_records('ose_dept_head', ['deptid' => $deptid, 'userid' => $userid]);
    }

    /**
     * Personnes inscrites à l'activité, parmi lesquelles choisir un responsable (déposant,
     * responsable de département, auteur d'une proposition).
     *
     * @param \context $context Contexte de l'activité.
     * @return string[] Identifiant d'utilisateur => nom complet.
     */
    public static function user_menu(\context $context): array {
        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $menu = [];
        foreach (get_enrolled_users($context, 'mod/ose:view', 0, 'u.id, ' . $fields, 'u.lastname, u.firstname') as $user) {
            $menu[$user->id] = fullname($user);
        }
        return $menu;
    }
}
