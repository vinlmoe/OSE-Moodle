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
            new restore_path_element('ose_hp_rule', '/activity/ose/campaigns/campaign/hprules/hprule'),
            new restore_path_element('ose_import_map', '/activity/ose/importmaps/importmap'),
            new restore_path_element('ose_mail_template', '/activity/ose/mailtemplates/mailtemplate'),
        ];
        if ($userinfo) {
            $paths[] = new restore_path_element('ose_agent', '/activity/ose/campaigns/campaign/agents/agent');
            $paths[] = new restore_path_element('ose_alias', '/activity/ose/campaigns/campaign/aliases/alias');
            $paths[] = new restore_path_element('ose_unmatched', '/activity/ose/campaigns/campaign/unmatcheds/unmatched');
            $paths[] = new restore_path_element('ose_reassign_proposal', '/activity/ose/campaigns/campaign/proposals/proposal');
            $paths[] = new restore_path_element('ose_reassign_ask', '/activity/ose/campaigns/campaign/proposals/proposal/asks/ask');
            $paths[] = new restore_path_element('ose_line_reassign', '/activity/ose/campaigns/campaign/reassigns/reassign');
            $paths[] = new restore_path_element('ose_dept_head', '/activity/ose/campaigns/campaign/depts/dept/heads/head');
            $paths[] = new restore_path_element('ose_reopening', '/activity/ose/campaigns/campaign/reopenings/reopening');
            $paths[] = new restore_path_element('ose_source_batch', '/activity/ose/campaigns/campaign/batches/batch');
            $paths[] = new restore_path_element('ose_source_line', '/activity/ose/campaigns/campaign/batches/batch/lines/line');
            $paths[] = new restore_path_element(
                'ose_notification',
                '/activity/ose/campaigns/campaign/notifications/notification'
            );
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
        $oldid = $data->id;
        $this->set_mapping('ose_source_def', $oldid, $DB->insert_record('ose_source_def', $data));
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
        // La correspondance d'une source attendue porte son identifiant : il suit la restauration.
        if (preg_match('/^def(\d+)$/', $data->importtype, $match)) {
            $newid = (int) $this->get_mappingid('ose_source_def', (int) $match[1], 0);
            if (!$newid) {
                return;
            }
            $data->importtype = \mod_ose\local\source\source_importer::type_for($newid);
        }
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
     * Agents d'une liste « 1,2,3 », restaurés ; ceux qui ne le sont pas disparaissent.
     *
     * @param string $ids Liste sauvegardée.
     * @return string
     */
    private function mapped_agents(string $ids): string {
        $mapped = [];
        foreach (array_filter(array_map('intval', explode(',', $ids))) as $id) {
            $new = (int) $this->get_mappingid('ose_agent', $id, 0);
            if ($new) {
                $mapped[] = $new;
            }
        }
        return implode(',', $mapped);
    }

    /**
     * Proposition de réattribution ; sans l'agent désigné, elle n'a plus d'objet.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_reassign_proposal($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->toagentid = (int) $this->get_mappingid('ose_agent', $data->toagentid, 0);
        $data->coagentids = $this->mapped_agents((string) ($data->coagentids ?? ''));
        $data->proposerid = $this->mapped_user($data->proposerid);
        $data->arbiterid = $this->mapped_user($data->arbiterid);
        if (!$data->toagentid) {
            return;
        }
        $this->set_mapping('ose_reassign_proposal', $oldid, $DB->insert_record('ose_reassign_proposal', $data));
    }

    /**
     * Demande de confirmation à un collègue.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_reassign_ask($data) {
        global $DB;

        $data = (object) $data;
        $data->proposalid = (int) $this->get_new_parentid('ose_reassign_proposal');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->userid = $this->mapped_user($data->userid);
        if ($data->proposalid && $data->agentid) {
            $DB->insert_record('ose_reassign_ask', $data);
        }
    }

    /**
     * Réattribution d'une ligne. Les sources attendues et les agents sont restaurés avant elle ;
     * sans son agent, elle n'a plus d'objet et n'est pas restaurée.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_line_reassign($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->sourcedefid = (int) $this->get_mappingid('ose_source_def', $data->sourcedefid, 0);
        $data->toagentid = (int) $this->get_mappingid('ose_agent', $data->toagentid, 0);
        $data->fromagentid = $data->fromagentid ? ($this->get_mappingid('ose_agent', $data->fromagentid, null) ?: null) : null;
        $data->usermodified = $this->mapped_user($data->usermodified);
        $data->coagentids = $this->mapped_agents((string) ($data->coagentids ?? ''));
        $data->proposalid = !empty($data->proposalid)
            ? ($this->get_mappingid('ose_reassign_proposal', $data->proposalid, null) ?: null) : null;
        if (!$data->sourcedefid || !$data->toagentid || !$data->proposalid) {
            return;
        }
        $this->set_mapping('ose_line_reassign', $oldid, $DB->insert_record('ose_line_reassign', $data));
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
        } else if (in_array($data->objecttype, ['agent', 'config', 'dept', 'source_def', 'source_batch'], true)) {
            $data->objectid = (int) $this->get_mappingid('ose_' . $data->objecttype, $data->objectid, 0);
        } else if ($data->objecttype === 'user') {
            $data->objectid = $this->mapped_user($data->objectid);
        }
        $DB->insert_record('ose_log', $data);
    }

    /**
     * Règle de classement des séances.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_hp_rule($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->usermodified = $this->mapped_user($data->usermodified);
        $DB->insert_record('ose_hp_rule', $data);
    }

    /**
     * Texte de courriel personnalisé.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_mail_template($data) {
        global $DB;

        $data = (object) $data;
        $data->oseid = $this->get_new_parentid('ose');
        $data->usermodified = $this->mapped_user($data->usermodified);
        $DB->insert_record('ose_mail_template', $data);
    }

    /**
     * Lot de dépôt. Les sources attendues et les agents de la campagne sont restaurés avant ses lots.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_source_batch($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->sourcedefid = (int) $this->get_mappingid('ose_source_def', $data->sourcedefid, 0);
        $data->userid = $this->mapped_user($data->userid);
        $data->decidedby = $this->mapped_user($data->decidedby);
        // Le lot remplaçant est restauré après celui-ci : le lien est refait à la fin.
        $this->set_mapping('ose_source_batch', $oldid, $DB->insert_record('ose_source_batch', $data), true);
    }

    /**
     * Ligne d'un lot.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_source_line($data) {
        global $DB;

        $data = (object) $data;
        $data->batchid = $this->get_new_parentid('ose_source_batch');
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = $data->agentid ? ($this->get_mappingid('ose_agent', $data->agentid, null) ?: null) : null;
        $data->reassignid = !empty($data->reassignid)
            ? ($this->get_mappingid('ose_line_reassign', $data->reassignid, null) ?: null) : null;
        $DB->insert_record('ose_source_line', $data);
    }

    /**
     * Envoi déjà inscrit : restauré, il n'est pas refait.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_notification($data) {
        global $DB;

        $data = (object) $data;
        $data->oseid = $this->get_new_parentid('ose');
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->userid = $this->mapped_user($data->userid);
        $data->sourcedefid = $data->sourcedefid ? (int) $this->get_mappingid('ose_source_def', $data->sourcedefid, 0) : 0;
        if (in_array($data->type, ['accepted', 'rejected'], true)) {
            $data->refkey = (int) $this->get_mappingid('ose_source_batch', $data->refkey, 0);
        }
        if ($data->userid) {
            $DB->insert_record('ose_notification', $data);
        }
    }

    /**
     * Fichiers de l'activité, et liens entre lots.
     */
    protected function after_execute() {
        global $DB;

        $this->add_related_files('mod_ose', 'intro', null);
        $this->add_related_files('mod_ose', 'batchfile', 'ose_source_batch');
        $this->add_related_files('mod_ose', 'attachment', 'ose_source_batch');

        $sql = "SELECT b.id, b.replacedby
                  FROM {ose_source_batch} b
                  JOIN {ose_campaign} c ON c.id = b.campaignid
                 WHERE c.oseid = :oseid AND b.replacedby IS NOT NULL";
        foreach ($DB->get_records_sql($sql, ['oseid' => $this->task->get_activityid()]) as $batch) {
            $newid = $this->get_mappingid('ose_source_batch', $batch->replacedby, null);
            $DB->set_field('ose_source_batch', 'replacedby', $newid ?: null, ['id' => $batch->id]);
        }
    }
}
