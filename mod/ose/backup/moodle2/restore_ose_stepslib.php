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
            $prefill = [
                'ose_prefill_run' => 'prefillruns/prefillrun',
                'ose_line_key' => 'linekeys/linekey',
                'ose_prefill_proposal' => 'prefillproposals/prefillproposal',
                'ose_prefill_line' => 'prefilllines/prefillline',
                'ose_publication' => 'publications/publication',
                'ose_line_initial' => 'initials/initial',
                'ose_line' => 'worklines/workline',
                'ose_line_history' => 'linehistories/linehistory',
                'ose_declaration' => 'declarations/declaration',
                'ose_verif_agent' => 'verifagents/verifagent',
                'ose_arbitration' => 'arbitrations/arbitration',
                'ose_arbitration_piece' => 'arbitrations/arbitration/arbitrationpieces/arbitrationpiece',
                'ose_verif_line' => 'veriflines/verifline',
                'ose_verif_decision' => 'verifdecisions/verifdecision',
                'ose_confirm_request' => 'confirmrequests/confirmrequest',
                'ose_individual' => 'individuals/individual',
                'ose_claim' => 'claims/claim',
                'ose_claim_message' => 'claims/claim/claimmessages/claimmessage',
                'ose_cneca_edition' => 'cnecaeditions/cnecaedition',
                'ose_cneca_fix' => 'cnecafixes/cnecafix',
                'ose_mission' => 'missions/mission',
                'ose_mission_agent' => 'missionagents/missionagent',
                'ose_referent' => 'referents/referent',
                'ose_thesis_role' => 'thesisroles/thesisrole',
                'ose_plan' => 'plans/plan',
                'ose_plan_line' => 'planlines/planline',
                'ose_line_change' => 'linechanges/linechange',
            ];
            foreach ($prefill as $name => $path) {
                $paths[] = new restore_path_element($name, '/activity/ose/campaigns/campaign/' . $path);
            }
            $paths[] = new restore_path_element(
                'ose_notification',
                '/activity/ose/campaigns/campaign/notifications/notification'
            );
            $paths[] = new restore_path_element('ose_log', '/activity/ose/logs/log');
            $paths[] = new restore_path_element('ose_record', '/activity/ose/records/record');
            $paths[] = new restore_path_element('ose_record_history', '/activity/ose/records/record/recordhistories/recordhistory');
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
        $data->planstate = $data->planstate ?? 'ferme';
        // Sauvegarde antérieure à la 0.23.0 : la version figée est fixée après la restauration du
        // paramétrage (after_execute()).
        $data->frozenversion = (int) ($data->frozenversion ?? 0);
        foreach (['stateuser', 'forecastuser', 'planuser', 'usermodified'] as $field) {
            $data->$field = $this->mapped_user($data->$field ?? 0);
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
     * Entrée du dossier permanent.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_record($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->oseid = $this->get_new_parentid('ose');
        foreach (['userid', 'createdby', 'usermodified', 'validatedby'] as $field) {
            $data->$field = $this->mapped_user($data->$field ?? 0);
        }
        $data->validated = $data->validated ?? ($data->origin === 'direction' ? $data->timecreated : 0);
        $newid = $DB->insert_record('ose_record', $data);
        $this->set_mapping('ose_record', $oldid, $newid);
    }

    /**
     * Historique d'une entrée du dossier permanent.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_record_history($data) {
        global $DB;

        $data = (object) $data;
        $data->recordid = $this->get_new_parentid('ose_record');
        $data->userid = $this->mapped_user($data->userid);
        $DB->insert_record('ose_record_history', $data);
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
     * Clé d'origine d'une ligne préremplie, avec les identifiants de la copie : une régénération
     * de l'instance restaurée retrouve les mêmes identifiants de ligne.
     *
     * Formes : « TYPE:source:empreinte:agent[#n] », « PREV:identifiant:agent », « P2:clé de
     * proposition », « P4:clé d'origine d'une séance ».
     *
     * @param string $key Clé sauvegardée.
     * @return string
     */
    private function mapped_sourcekey(string $key): string {
        if (strpos($key, 'P2:') === 0) {
            return 'P2:' . $this->mapped_proposalkey(substr($key, 3));
        }
        if (strpos($key, 'P4:') === 0) {
            return 'P4:' . $this->mapped_sourcekey(substr($key, 3));
        }
        $parts = explode(':', $key);
        if ($parts[0] === 'PREV' && count($parts) === 3) {
            $parts[2] = (string) $this->get_mappingid('ose_agent', $parts[2], 0);
            return implode(':', $parts);
        }
        if (count($parts) === 4) {
            [$agentid, $suffix] = array_pad(explode('#', $parts[3], 2), 2, null);
            $parts[1] = (string) $this->get_mappingid('ose_source_def', $parts[1], 0);
            $parts[3] = $this->get_mappingid('ose_agent', $agentid, 0) . ($suffix !== null ? '#' . $suffix : '');
        }
        return implode(':', $parts);
    }

    /**
     * Clé d'une proposition d'arbitrage (« pN:agent[:empreinte] »), avec l'agent de la copie.
     *
     * @param string $key Clé sauvegardée.
     * @return string
     */
    private function mapped_proposalkey(string $key): string {
        $parts = explode(':', $key);
        if (count($parts) >= 2) {
            $parts[1] = (string) $this->get_mappingid('ose_agent', $parts[1], 0);
        }
        return implode(':', $parts);
    }

    /**
     * Génération du préremplissage : ses étapes désignent les sources et les lots de la copie.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_prefill_run($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->userid = $this->mapped_user($data->userid);
        $stages = (array) json_decode((string) $data->stages, true);
        foreach ($stages as &$stage) {
            if (isset($stage['sourcedefid'])) {
                $stage['sourcedefid'] = (int) $this->get_mappingid('ose_source_def', $stage['sourcedefid'], 0);
                $stage['batchid'] = (int) $this->get_mappingid('ose_source_batch', $stage['batchid'], 0);
            }
        }
        unset($stage);
        $data->stages = json_encode($stages);
        $this->set_mapping('ose_prefill_run', $oldid, $DB->insert_record('ose_prefill_run', $data));
    }

    /**
     * Identifiant de ligne attribué à une clé d'origine.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_line_key($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->sourcekey = $this->mapped_sourcekey((string) $data->sourcekey);
        $DB->insert_record('ose_line_key', $data);
    }

    /**
     * Proposition d'arbitrage du validateur.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_prefill_proposal($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->runid = (int) $this->get_mappingid('ose_prefill_run', $data->runid, 0);
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->proposalkey = $this->mapped_proposalkey((string) $data->proposalkey);
        $content = (array) json_decode((string) $data->data, true);
        foreach ((array) ($content['sessions'] ?? []) as $index => $session) {
            $content['sessions'][$index]['key'] = $this->mapped_sourcekey((string) $session['key']);
        }
        $data->data = json_encode($content, JSON_UNESCAPED_UNICODE);
        $data->decidedby = $this->mapped_user($data->decidedby);
        if ($data->agentid) {
            $this->set_mapping('ose_prefill_proposal', $oldid, $DB->insert_record('ose_prefill_proposal', $data));
        }
    }

    /**
     * Ligne préremplie.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_prefill_line($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->runid = (int) $this->get_mappingid('ose_prefill_run', $data->runid, 0);
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->sourcekey = $this->mapped_sourcekey((string) $data->sourcekey);
        $data->sourcelineid = null;
        $data->proposalid = $data->proposalid
            ? ($this->get_mappingid('ose_prefill_proposal', $data->proposalid, null) ?: null) : null;
        if ($data->agentid) {
            $DB->insert_record('ose_prefill_line', $data);
        }
    }

    /**
     * Publication de l'initiale d'un agent : restaurée, elle n'est pas refaite.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_publication($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->runid = (int) $this->get_mappingid('ose_prefill_run', $data->runid, 0);
        $data->userid = $this->mapped_user($data->userid);
        if ($data->agentid) {
            $this->set_mapping('ose_publication', $oldid, $DB->insert_record('ose_publication', $data));
        }
    }

    /**
     * Ligne de l'instantané initial, recopiée telle quelle.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_line_initial($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->publicationid = (int) $this->get_mappingid('ose_publication', $data->publicationid, 0);
        if ($data->agentid && $data->publicationid) {
            $this->set_mapping('ose_line_initial', $oldid, $DB->insert_record('ose_line_initial', $data));
        }
    }

    /**
     * Ligne de la copie de travail d'une déclaration.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_line($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->initialid = $data->initialid ? ($this->get_mappingid('ose_line_initial', $data->initialid, null) ?: null) : null;
        $data->runid = (int) $this->get_mappingid('ose_prefill_run', $data->runid, 0);
        $data->usermodified = $this->mapped_user($data->usermodified);
        if ($data->agentid) {
            $this->set_mapping('ose_line', $oldid, $DB->insert_record('ose_line', $data), true);
        }
    }

    /**
     * Version passée d'une ligne de déclaration.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_line_history($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        // Une ligne supprimée depuis n'a plus de correspondance : son historique garde l'identifiant 0.
        $data->lineid = (int) $this->get_mappingid('ose_line', $data->lineid, 0);
        $data->userid = $this->mapped_user($data->userid);
        if ($data->agentid) {
            $DB->insert_record('ose_line_history', $data);
        }
    }

    /**
     * État de la déclaration d'un agent.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_declaration($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->submittedby = $this->mapped_user($data->submittedby);
        $data->usermodified = $this->mapped_user($data->usermodified);
        if ($data->agentid) {
            $this->set_mapping('ose_declaration', $oldid, $DB->insert_record('ose_declaration', $data));
        }
    }

    /**
     * Vérification d'un agent.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_verif_agent($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->userid = $this->mapped_user($data->userid);
        $data->reopenedby = $this->mapped_user($data->reopenedby);
        if ($data->agentid) {
            $DB->insert_record('ose_verif_agent', $data);
        }
    }

    /**
     * Arbitrage manuel. Les lignes qu'il désigne sont rétablies après la restauration.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_arbitration($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->userid = $this->mapped_user($data->userid);
        $data->revokedby = $this->mapped_user($data->revokedby);
        // Une sauvegarde antérieure à la 0.16.2 nomme « lines » les lignes concernées.
        if (!isset($data->verifids) && isset($data->lines)) {
            $data->verifids = $data->lines;
        }
        unset($data->lines);
        // Sauvegarde antérieure à la 0.18.0 : ni aides figées, ni sceau ; l'arbitrage reste non scellé.
        $data->seal = (string) ($data->seal ?? '');
        // Sauvegarde antérieure à la 0.22.0 : contenu scellé de la version 1, annulation non scellée.
        $data->sealversion = (int) ($data->sealversion ?? 1);
        $data->revokeseal = (string) ($data->revokeseal ?? '');
        if ($data->agentid) {
            $this->set_mapping('ose_arbitration', $oldid, $DB->insert_record('ose_arbitration', $data), true);
        }
    }

    /**
     * Pièce justificative d'un arbitrage, avec son empreinte et sa place dans la chaîne : rien n'est
     * recalculé, la restauration se vérifie comme l'original.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_arbitration_piece($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->arbitrationid = (int) $this->get_new_parentid('ose_arbitration');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->userid = $this->mapped_user($data->userid);
        if ($data->arbitrationid) {
            $DB->insert_record('ose_arbitration_piece', $data);
        }
    }

    /**
     * Ligne en vérification. La ligne qui la remplace et la décision en vigueur sont rétablies
     * après la restauration.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_verif_line($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->lineid = $data->lineid ? (int) $this->get_mappingid('ose_line', $data->lineid, 0) : 0;
        $data->initialid = $data->initialid ? (int) $this->get_mappingid('ose_line_initial', $data->initialid, 0) : 0;
        $data->arbitrationid = $data->arbitrationid ? (int) $this->get_mappingid('ose_arbitration', $data->arbitrationid, 0) : 0;
        $data->usermodified = $this->mapped_user($data->usermodified);
        if ($data->agentid) {
            $this->set_mapping('ose_verif_line', $oldid, $DB->insert_record('ose_verif_line', $data));
        }
    }

    /**
     * Décision du validateur.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_verif_decision($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->verifid = $data->verifid ? (int) $this->get_mappingid('ose_verif_line', $data->verifid, 0) : 0;
        $data->arbitrationid = $data->arbitrationid ? (int) $this->get_mappingid('ose_arbitration', $data->arbitrationid, 0) : 0;
        $data->userid = $this->mapped_user($data->userid);
        $data->revokedby = $this->mapped_user($data->revokedby);
        if ($data->agentid) {
            $this->set_mapping('ose_verif_decision', $oldid, $DB->insert_record('ose_verif_decision', $data));
        }
    }

    /**
     * Demande de confirmation.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_confirm_request($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->verifid = (int) $this->get_mappingid('ose_verif_line', $data->verifid, 0);
        $data->decisionid = (int) $this->get_mappingid('ose_verif_decision', $data->decisionid, 0);
        $data->userid = $this->mapped_user($data->userid);
        $data->askedby = $this->mapped_user($data->askedby);
        if ($data->agentid && $data->verifid) {
            $this->set_mapping('ose_confirm_request', $oldid, $DB->insert_record('ose_confirm_request', $data));
        }
    }

    /**
     * OSE individuel mis à disposition.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_individual($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->userid = $this->mapped_user($data->userid);
        if ($data->agentid) {
            $this->set_mapping('ose_individual', $oldid, $DB->insert_record('ose_individual', $data));
        }
    }

    /**
     * Réclamation.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_claim($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->individualid = (int) $this->get_mappingid('ose_individual', $data->individualid, 0);
        $data->userid = $this->mapped_user($data->userid);
        $data->decidedby = $this->mapped_user($data->decidedby);
        $data->filedby = $this->mapped_user($data->filedby ?? 0);
        if ($data->agentid) {
            $this->set_mapping('ose_claim', $oldid, $DB->insert_record('ose_claim', $data));
        }
    }

    /**
     * Message du fil d'une réclamation.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_claim_message($data) {
        global $DB;

        $data = (object) $data;
        $data->claimid = (int) $this->get_new_parentid('ose_claim');
        $data->userid = $this->mapped_user($data->userid);
        if ($data->claimid) {
            $DB->insert_record('ose_claim_message', $data);
        }
    }

    /**
     * Tableau CNECA édité. Son code reste le même : celui qui est imprimé sur le PDF continue de
     * se vérifier, sauf s'il existe déjà sur ce site (restauration en double), auquel cas
     * l'édition n'est pas reprise.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_cneca_edition($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->userid = $this->mapped_user($data->userid);
        if ($data->agentid && !$DB->record_exists('ose_cneca_edition', ['token' => $data->token])) {
            $this->set_mapping('ose_cneca_edition', $oldid, $DB->insert_record('ose_cneca_edition', $data), true);
        }
    }

    /**
     * Correction de la ventilation CNECA.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_cneca_fix($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->verifid = (int) $this->get_mappingid('ose_verif_line', $data->verifid, 0);
        $data->userid = $this->mapped_user($data->userid);
        $data->revokedby = $this->mapped_user($data->revokedby);
        if ($data->agentid && $data->verifid) {
            $DB->insert_record('ose_cneca_fix', $data);
        }
    }

    /**
     * Mission du catalogue.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_mission($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->usermodified = $this->mapped_user($data->usermodified);
        // Une sauvegarde antérieure au justificatif de mission n'en demande aucun.
        $data->proofmode = (string) ($data->proofmode ?? '');
        $this->set_mapping('ose_mission', $oldid, $DB->insert_record('ose_mission', $data));
    }

    /**
     * Prévisionnel amont d'un agent.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_plan($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        foreach (['submittedby', 'decidedby'] as $field) {
            $data->$field = $this->mapped_user($data->$field);
        }
        if ($data->agentid) {
            $this->set_mapping('ose_plan', $oldid, $DB->insert_record('ose_plan', $data));
        }
    }

    /**
     * Ligne du prévisionnel amont.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_plan_line($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->planid = (int) $this->get_mappingid('ose_plan', $data->planid, 0);
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        foreach (['decidedby', 'usermodified'] as $field) {
            $data->$field = $this->mapped_user($data->$field);
        }
        if ($data->planid && $data->agentid) {
            $DB->insert_record('ose_plan_line', $data);
        }
    }

    /**
     * Changement des sources sur une ligne publiée.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_line_change($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->lineid = (int) $this->get_mappingid('ose_line', $data->lineid, 0);
        $data->runid = (int) $this->get_mappingid('ose_prefill_run', $data->runid, 0);
        $data->decidedby = $this->mapped_user($data->decidedby);
        if ($data->agentid) {
            $DB->insert_record('ose_line_change', $data);
        }
    }

    /**
     * Affectation d'une mission à un agent.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_mission_agent($data) {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->missionid = (int) $this->get_mappingid('ose_mission', $data->missionid, 0);
        $data->agentid = (int) $this->get_mappingid('ose_agent', $data->agentid, 0);
        $data->usermodified = $this->mapped_user($data->usermodified);
        if ($data->missionid && $data->agentid) {
            $DB->insert_record('ose_mission_agent', $data);
        }
    }

    /**
     * Ligne d'instantané des référents de stage. Les comptes absents de la sauvegarde restent
     * nommés ; l'activité mod_stage lue n'est pas restaurée avec mod_ose.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_referent($data) {
        $this->restore_snapshot_row('ose_referent', $data);
    }

    /**
     * Ligne d'instantané des rôles de thèse.
     *
     * @param array $data Données sauvegardées.
     */
    protected function process_ose_thesis_role($data) {
        $this->restore_snapshot_row('ose_thesis_role', $data);
    }

    /**
     * Ligne d'instantané : comptes et agent rapportés.
     *
     * @param string $table Table.
     * @param array $data Données sauvegardées.
     */
    private function restore_snapshot_row(string $table, array $data): void {
        global $DB;

        $data = (object) $data;
        $data->campaignid = $this->get_new_parentid('ose_campaign');
        $data->studentid = $this->mapped_user($data->studentid);
        $data->teacherid = $this->mapped_user($data->teacherid);
        $data->agentid = $data->agentid ? ($this->get_mappingid('ose_agent', $data->agentid, null) ?: null) : null;
        $DB->insert_record($table, $data);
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
        } else if (in_array($data->type, ['published', 'publishedcopy', 'declremindercopy'], true)) {
            $data->refkey = (int) $this->get_mappingid('ose_agent', $data->refkey, 0);
        } else if (in_array($data->type, ['confirmrequest', 'confirmreminder'], true)) {
            $data->refkey = (int) $this->get_mappingid('ose_confirm_request', $data->refkey, 0);
        } else if (in_array($data->type, ['individual', 'individualcopy'], true)) {
            $data->refkey = (int) $this->get_mappingid('ose_individual', $data->refkey, 0);
        } else if ($data->type === 'complement') {
            $data->refkey = (int) $this->get_mappingid('ose_prefill_run', $data->refkey, 0);
        }
        if ($data->userid) {
            $DB->insert_record('ose_notification', $data);
        }
    }

    /**
     * Fichiers de l'activité, liens entre lots et recalcul des résultats.
     */
    protected function after_execute() {
        global $DB;

        // Campagne validée ou clôturée venue d'une sauvegarde sans version figée : la dernière
        // version de son paramétrage, sur laquelle ses sorties ont été établies.
        $oseid = (int) $this->task->get_activityid();
        [$insql, $params] = $DB->get_in_or_equal(['validee', 'cloturee'], SQL_PARAMS_NAMED);
        $campaigns = $DB->get_records_select(
            'ose_campaign',
            "oseid = :oseid AND frozenversion = 0 AND state $insql",
            $params + ['oseid' => $oseid],
            '',
            'id'
        );
        foreach ($campaigns as $campaign) {
            $version = (int) $DB->get_field_sql(
                'SELECT MAX(version) FROM {ose_config} WHERE campaignid = :campaignid',
                ['campaignid' => $campaign->id]
            );
            $DB->set_field('ose_campaign', 'frozenversion', $version, ['id' => $campaign->id]);
        }

        $this->add_related_files('mod_ose', 'intro', null);
        $this->add_related_files('mod_ose', 'batchfile', 'ose_source_batch');
        $this->add_related_files('mod_ose', 'attachment', 'ose_source_batch');
        $this->add_related_files('mod_ose', 'cneca', 'ose_cneca_edition');
        $this->add_related_files('mod_ose', \mod_ose\local\activity\proof::AREA, 'ose_line');
        $this->add_related_files('mod_ose', \mod_ose\local\verification\arbitration_evidence::AREA, 'ose_arbitration');

        $sql = "SELECT b.id, b.replacedby
                  FROM {ose_source_batch} b
                  JOIN {ose_campaign} c ON c.id = b.campaignid
                 WHERE c.oseid = :oseid AND b.replacedby IS NOT NULL";
        foreach ($DB->get_records_sql($sql, ['oseid' => $this->task->get_activityid()]) as $batch) {
            $newid = $this->get_mappingid('ose_source_batch', $batch->replacedby, null);
            $DB->set_field('ose_source_batch', 'replacedby', $newid ?: null, ['id' => $batch->id]);
        }

        // Vérification : lignes remplaçantes, décisions en vigueur et lignes des arbitrages.
        $sql = "SELECT v.id, v.replacedby, v.decisionid
                  FROM {ose_verif_line} v
                  JOIN {ose_campaign} c ON c.id = v.campaignid
                 WHERE c.oseid = :oseid AND (v.replacedby <> 0 OR v.decisionid <> 0)";
        foreach ($DB->get_records_sql($sql, ['oseid' => $this->task->get_activityid()]) as $row) {
            $DB->update_record('ose_verif_line', (object) ['id' => $row->id,
                'replacedby' => $row->replacedby ? (int) $this->get_mappingid('ose_verif_line', $row->replacedby, 0) : 0,
                'decisionid' => $row->decisionid ? (int) $this->get_mappingid('ose_verif_decision', $row->decisionid, 0) : 0]);
        }
        $sql = "SELECT r.id, r.verifids
                  FROM {ose_arbitration} r
                  JOIN {ose_campaign} c ON c.id = r.campaignid
                 WHERE c.oseid = :oseid";
        foreach ($DB->get_records_sql($sql, ['oseid' => $this->task->get_activityid()]) as $row) {
            $lines = array_values(array_filter(array_map(function ($id) {
                return (int) $this->get_mappingid('ose_verif_line', $id, 0);
            }, (array) json_decode((string) $row->verifids, true))));
            $DB->set_field('ose_arbitration', 'verifids', json_encode($lines), ['id' => $row->id]);
        }
        // Les identifiants scellés (agent, auteur, lignes) ont changé : la chaîne de chaque campagne
        // restaurée est rescellée sur les nouveaux.
        $sql = "SELECT DISTINCT r.campaignid
                  FROM {ose_arbitration} r
                  JOIN {ose_campaign} c ON c.id = r.campaignid
                 WHERE c.oseid = :oseid";
        foreach ($DB->get_fieldset_sql($sql, ['oseid' => $this->task->get_activityid()]) as $campaignid) {
            \mod_ose\local\verification\arbitration_evidence::reseal_campaign((int) $campaignid);
        }

        // Les résultats calculés ne sont pas sauvegardés : un recalcul les reconstitue.
        $sql = "SELECT DISTINCT c.id
                  FROM {ose_campaign} c
                  JOIN {ose_agent} a ON a.campaignid = c.id
                 WHERE c.oseid = :oseid";
        foreach ($DB->get_fieldset_sql($sql, ['oseid' => $this->task->get_activityid()]) as $campaignid) {
            \mod_ose\local\calc\recalc_manager::start((int) $campaignid, 0, false);
        }
    }
}
