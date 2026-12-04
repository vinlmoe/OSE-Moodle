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
 * Structure de la restauration de mod_ose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restauration d'une activité OSE. La copie désigne ses propres campagnes et départements : les
 * identifiants sont tous remis en correspondance.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_ose_activity_structure_step extends restore_activity_structure_step {
    /**
     * Chemins de la structure.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $paths = [
            new restore_path_element('ose', '/activity/ose'),
            new restore_path_element('ose_campaign', '/activity/ose/campaigns/campaign'),
            new restore_path_element('ose_dept', '/activity/ose/campaigns/campaign/depts/dept'),
            new restore_path_element('ose_source_def', '/activity/ose/campaigns/campaign/sourcedefs/sourcedef'),
            new restore_path_element('ose_config', '/activity/ose/campaigns/campaign/configs/config'),
            new restore_path_element('ose_import_map', '/activity/ose/importmaps/importmap'),
        ];
        if ($userinfo) {
            $paths[] = new restore_path_element('ose_agent', '/activity/ose/campaigns/campaign/agents/agent');
            $paths[] = new restore_path_element('ose_alias', '/activity/ose/campaigns/campaign/aliases/alias');
            $paths[] = new restore_path_element('ose_unmatched', '/activity/ose/campaigns/campaign/unmatcheds/unmatched');
            $paths[] = new restore_path_element('ose_dept_head', '/activity/ose/campaigns/campaign/depts/dept/heads/head');
            $paths[] = new restore_path_element('ose_reopening', '/activity/ose/campaigns/campaign/reopenings/reopening');
            $paths[] = new restore_path_element('ose_log', '/activity/ose/logs/log');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Instance du module.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose($data) {
        global $DB;

        $data = (object) $data;
        $data->course = $this->get_courseid();
        $newid = $DB->insert_record('ose', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * Utilisateur restauré, ou 0 s'il ne l'est pas (sauvegarde sans données utilisateur).
     *
     * @param mixed $userid Identifiant sauvegardé.
     * @return int
     */
    private function mapped_user($userid): int {
        return $userid ? (int) $this->get_mappingid('user', $userid, 0) : 0;
    }

    /**
     * Campagne. Les campagnes arrivent dans l'ordre de leur création : celle qu'une campagne
     * reprend est déjà restaurée.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_campaign($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->oseid = $this->get_new_parentid('ose');
        $data->previousid = $data->previousid ? ($this->get_mappingid('ose_campaign', $data->previousid, null) ?: null) : null;
        foreach (['stateuser', 'forecastuser', 'usermodified'] as $field) {
            $data->$field = $this->mapped_user($data->$field);
        }
        $newid = $DB->insert_record('ose_campaign', $data);
        $this->set_mapping('ose_campaign', $oldid, $newid);
    }

    /**
     * Département.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_dept($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $newid = $DB->insert_record('ose_dept', $data);
        $this->set_mapping('ose_dept', $oldid, $newid);
    }

    /**
     * Responsable de département.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_dept_head($data) {
        global $DB;

        $data = (object) $data;
        $data->deptid = $this->get_new_parentid('ose_dept');
        $data->userid = $this->mapped_user($data->userid);
        if ($data->userid) {
            $DB->insert_record('ose_dept_head', $data);
        }
    }

    /**
     * Source attendue. Les départements de la campagne sont restaurés avant ses sources.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_source_def($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->deptid = $data->deptid ? ($this->get_mappingid('ose_dept', $data->deptid, null) ?: null) : null;
        $data->depositorid = $this->mapped_user($data->depositorid) ?: null;
        $DB->insert_record('ose_source_def', $data);
    }

    /**
     * Réouverture individuelle.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_reopening($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->userid = $this->mapped_user($data->userid);
        $data->createdby = $this->mapped_user($data->createdby);
        if ($data->userid) {
            $DB->insert_record('ose_reopening', $data);
        }
    }

    /**
     * Version du paramétrage.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_config($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->usermodified = $this->mapped_user($data->usermodified);
        $this->set_mapping('ose_config', $oldid, $DB->insert_record('ose_config', $data));
    }

    /**
     * Correspondance des colonnes mémorisée pour un type d'import.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_import_map($data) {
        global $DB;

        $data = (object) $data;
        $data->oseid = $this->get_new_parentid('ose');
        $DB->insert_record('ose_import_map', $data);
    }

    /**
     * Agent. Les départements de la campagne sont restaurés avant ses agents.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_agent($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->deptid = $data->deptid ? ($this->get_mappingid('ose_dept', $data->deptid, null) ?: null) : null;
        $data->userid = $this->mapped_user($data->userid) ?: null;
        $data->usermodified = $this->mapped_user($data->usermodified);
        $this->set_mapping('ose_agent', $oldid, $DB->insert_record('ose_agent', $data));
    }

    /**
     * Alias de nom. Les agents de la campagne sont restaurés avant ses alias.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_alias($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = $data->agentid ? ($this->get_mappingid('ose_agent', $data->agentid, null) ?: null) : null;
        $data->usermodified = $this->mapped_user($data->usermodified);
        $DB->insert_record('ose_alias', $data);
    }

    /**
     * Nom à rapprocher.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_unmatched($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $DB->insert_record('ose_unmatched', $data);
    }

    /**
     * Ligne du journal.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_log($data) {
        global $DB;

        $data = (object) $data;
        $data->oseid = $this->get_new_parentid('ose');
        $data->campaignid = $data->campaignid ? (int) $this->get_mappingid('ose_campaign', $data->campaignid, 0) : 0;
        $data->userid = $this->mapped_user($data->userid);
        if ($data->objecttype === 'campaign') {
            $data->objectid = (int) $this->get_mappingid('ose_campaign', $data->objectid, 0);
        } else if (in_array($data->objecttype, ['agent', 'config', 'dept'], true)) {
            $data->objectid = (int) $this->get_mappingid('ose_' . $data->objecttype, $data->objectid, 0);
        } else if ($data->objecttype === 'user') {
            $data->objectid = $this->mapped_user($data->objectid);
        }
        $DB->insert_record('ose_log', $data);
    }

    /**
     * Fichiers de l'activité.
     */
    protected function after_execute() {
        $this->add_related_files('mod_ose', 'intro', null);
    }
}
