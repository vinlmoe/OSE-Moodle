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

/**
 * Fonctions attendues par Moodle pour le module d'activité mod_ose. Rien d'autre ne vit ici : la
 * logique est dans les classes de \mod_ose\local, les aides de rendu dans locallib.php.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Nombre de lignes par page des listes paginées. */
define('OSE_LIST_PERPAGE', 40);

/**
 * Fonctionnalités de Moodle prises en charge par le module.
 *
 * @param string $feature Constante FEATURE_xx.
 * @return mixed Vrai si la fonctionnalité est prise en charge, null si elle est inconnue.
 */
function ose_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_ADMINISTRATION;
        default:
            return null;
    }
}

/**
 * Crée une instance du module.
 *
 * @param stdClass $data Données du formulaire de l'activité.
 * @param mod_ose_mod_form|null $mform Formulaire.
 * @return int Identifiant de l'instance.
 */
function ose_add_instance($data, $mform = null) {
    global $DB;

    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    return $DB->insert_record('ose', $data);
}

/**
 * Met à jour une instance du module.
 *
 * @param stdClass $data Données du formulaire de l'activité.
 * @param mod_ose_mod_form|null $mform Formulaire.
 * @return bool
 */
function ose_update_instance($data, $mform = null) {
    global $DB;

    $data->id = $data->instance;
    $data->timemodified = time();
    return $DB->update_record('ose', $data);
}

/**
 * Supprime une instance du module et tout ce qu'elle porte : campagnes, référentiels, journal.
 *
 * @param int $id Identifiant de l'instance.
 * @return bool
 */
function ose_delete_instance($id) {
    global $DB;

    if (!$DB->record_exists('ose', ['id' => $id])) {
        return false;
    }

    $transaction = $DB->start_delegated_transaction();
    $campaignids = $DB->get_fieldset_select('ose_campaign', 'id', 'oseid = ?', [$id]);
    if ($campaignids) {
        [$insql, $params] = $DB->get_in_or_equal($campaignids);
        $deptids = $DB->get_fieldset_select('ose_dept', 'id', "campaignid $insql", $params);
        if ($deptids) {
            [$deptsql, $deptparams] = $DB->get_in_or_equal($deptids);
            $DB->delete_records_select('ose_dept_head', "deptid $deptsql", $deptparams);
        }
        $DB->delete_records_select('ose_dept', "campaignid $insql", $params);
        $DB->delete_records_select('ose_source_def', "campaignid $insql", $params);
        $DB->delete_records_select('ose_reopening', "campaignid $insql", $params);
        foreach (['ose_alias', 'ose_agent', 'ose_unmatched', 'ose_config', 'ose_config_draft', 'ose_import'] as $table) {
            $DB->delete_records_select($table, "campaignid $insql", $params);
        }
    }
    $DB->delete_records('ose_campaign', ['oseid' => $id]);
    $DB->delete_records('ose_log', ['oseid' => $id]);
    $DB->delete_records('ose_import', ['oseid' => $id]);
    $DB->delete_records('ose_import_map', ['oseid' => $id]);
    $DB->delete_records('ose', ['id' => $id]);
    $transaction->allow_commit();

    return true;
}
