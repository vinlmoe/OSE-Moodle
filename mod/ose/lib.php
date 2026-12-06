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
        $DB->delete_records_select('ose_recalc_item', "runid IN (SELECT id FROM {ose_recalc_run}
            WHERE campaignid $insql)", $params);
        $DB->delete_records_select('ose_reassign_ask', "proposalid IN (SELECT id FROM {ose_reassign_proposal}
            WHERE campaignid $insql)", $params);
        $tables = ['ose_alias', 'ose_agent', 'ose_unmatched', 'ose_config', 'ose_config_draft', 'ose_import', 'ose_source_line',
            'ose_source_batch', 'ose_notification', 'ose_hp_rule', 'ose_connector_state',
            'ose_line_reassign', 'ose_reassign_proposal', 'ose_prefill_run', 'ose_line_key', 'ose_prefill_line',
            'ose_prefill_proposal', 'ose_line', 'ose_line_initial', 'ose_publication', 'ose_line_history', 'ose_declaration',
            'ose_result', 'ose_recalc_run', 'ose_verif_decision', 'ose_verif_line', 'ose_verif_agent', 'ose_confirm_request',
            'ose_arbitration_piece', 'ose_arbitration', 'ose_export', 'ose_individual', 'ose_cneca_edition', 'ose_cneca_fix',
            'ose_mission_agent', 'ose_mission', 'ose_referent', 'ose_thesis_role', 'ose_plan_line', 'ose_plan', 'ose_line_change',
            'ose_publish_run'];
        $DB->delete_records_select('ose_claim_message', "claimid IN (SELECT id FROM {ose_claim} WHERE campaignid $insql)", $params);
        $DB->delete_records_select('ose_claim', "campaignid $insql", $params);
        foreach ($tables as $table) {
            $DB->delete_records_select($table, "campaignid $insql", $params);
        }
    }
    $DB->delete_records_select('ose_record_history', 'recordid IN (SELECT id FROM {ose_record} WHERE oseid = ?)', [$id]);
    $DB->delete_records('ose_record', ['oseid' => $id]);
    $DB->delete_records('ose_campaign', ['oseid' => $id]);
    $DB->delete_records('ose_log', ['oseid' => $id]);
    $DB->delete_records('ose_import', ['oseid' => $id]);
    $DB->delete_records('ose_import_map', ['oseid' => $id]);
    $DB->delete_records('ose_notification', ['oseid' => $id]);
    $DB->delete_records('ose_mail_template', ['oseid' => $id]);
    $DB->delete_records('ose', ['id' => $id]);
    $transaction->allow_commit();

    return true;
}

/**
 * Sert les fichiers d'un lot de dépôt : le fichier déposé et ses pièces jointes. Seuls les lisent
 * le gestionnaire des sources et les déposants désignés pour la source du lot.
 *
 * @param stdClass $course Cours.
 * @param stdClass $cm Module de cours.
 * @param context $context Contexte.
 * @param string $filearea Zone de fichiers.
 * @param array $args Reste du chemin : identifiant du lot, puis nom du fichier.
 * @param bool $forcedownload Vrai pour forcer le téléchargement.
 * @param array $options Options d'envoi.
 * @return bool Faux si le fichier n'est pas servi.
 */
function ose_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB, $USER;

    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }
    require_login($course, true, $cm);
    if ($filearea === \mod_ose\local\output\export_manager::AREA) {
        // Exports : réservés à qui peut exporter, et seulement ceux de cette activité.
        $exportid = (int) array_shift($args);
        $sql = "SELECT e.*
                  FROM {ose_export} e
                  JOIN {ose_campaign} c ON c.id = e.campaignid
                 WHERE e.id = :id AND c.oseid = :oseid";
        $export = $DB->get_record_sql($sql, ['id' => $exportid, 'oseid' => $cm->instance]);
        if (!$export || !\mod_ose\local\output\export_manager::can_download($context)) {
            return false;
        }
        $file = get_file_storage()->get_file($context->id, 'mod_ose', $filearea, $exportid, '/', (string) array_pop($args));
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, true, $options);
    }
    if ($filearea === \mod_ose\local\output\cneca::AREA) {
        // Tableau CNECA édité : l'agent lui-même, ou qui peut voir ses sorties.
        $editionid = (int) array_shift($args);
        $sql = "SELECT e.*
                  FROM {ose_cneca_edition} e
                  JOIN {ose_campaign} c ON c.id = e.campaignid
                 WHERE e.id = :id AND c.oseid = :oseid";
        $edition = $DB->get_record_sql($sql, ['id' => $editionid, 'oseid' => $cm->instance]);
        $agent = $edition ? $DB->get_record('ose_agent', ['id' => $edition->agentid]) : null;
        if (!$agent || !\mod_ose\local\output\individual::can_view($context, $agent, (int) $USER->id)) {
            return false;
        }
        $file = get_file_storage()->get_file($context->id, 'mod_ose', $filearea, $editionid, '/', (string) array_pop($args));
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, true, $options);
    }
    if ($filearea === \mod_ose\local\activity\proof::AREA) {
        // Preuve de formation : l'agent, le gestionnaire de campagne, le validateur, la direction.
        $lineid = (int) array_shift($args);
        $sql = "SELECT a.*
                  FROM {ose_line} l
                  JOIN {ose_agent} a ON a.id = l.agentid
                  JOIN {ose_campaign} c ON c.id = l.campaignid
                 WHERE l.id = :id AND c.oseid = :oseid";
        $agent = $DB->get_record_sql($sql, ['id' => $lineid, 'oseid' => $cm->instance]);
        if (!$agent || !\mod_ose\local\activity\proof::can_view($context, $agent, (int) $USER->id)) {
            return false;
        }
        $file = get_file_storage()->get_file($context->id, 'mod_ose', $filearea, $lineid, '/', (string) array_pop($args));
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, true, $options);
    }
    if ($filearea === \mod_ose\local\verification\arbitration_evidence::AREA) {
        // Pièce d'un arbitrage : le validateur et la direction, comme le dossier.
        $arbitrationid = (int) array_shift($args);
        $sql = "SELECT r.id
                  FROM {ose_arbitration} r
                  JOIN {ose_campaign} c ON c.id = r.campaignid
                 WHERE r.id = :id AND c.oseid = :oseid";
        if (
            !$DB->record_exists_sql($sql, ['id' => $arbitrationid, 'oseid' => $cm->instance])
                || !has_any_capability(['mod/ose:verify', 'mod/ose:viewall'], $context)
        ) {
            return false;
        }
        $file = get_file_storage()->get_file($context->id, 'mod_ose', $filearea, $arbitrationid, '/', (string) array_pop($args));
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, true, $options);
    }
    $areas = [\mod_ose\local\source\batch_manager::AREA_FILE, \mod_ose\local\source\batch_manager::AREA_ATTACHMENT];
    if (!in_array($filearea, $areas, true) || !has_capability('mod/ose:view', $context)) {
        return false;
    }
    $batchid = (int) array_shift($args);
    $filename = array_pop($args);
    $sql = "SELECT b.*
              FROM {ose_source_batch} b
              JOIN {ose_campaign} c ON c.id = b.campaignid
             WHERE b.id = :id AND c.oseid = :oseid";
    $batch = $DB->get_record_sql($sql, ['id' => $batchid, 'oseid' => $cm->instance]);
    if (!$batch || !\mod_ose\local\source\batch_manager::can_view($context, $batch, $USER->id)) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'mod_ose', $filearea, $batchid, '/', $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, true, $options);
}
