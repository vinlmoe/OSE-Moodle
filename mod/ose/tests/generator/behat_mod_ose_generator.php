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
 * Générateur Behat de mod_ose.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Générateur Behat de mod_ose : campagnes, départements, responsables et sources attendues créés
 * depuis les tableaux « the following "mod_ose > ..." exist » des scénarios.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_ose_generator extends behat_generator_base {
    /**
     * Entités créables. L'activité est désignée par son nom ou son idnumber, la campagne par son
     * libellé, le département par son nom, les personnes par leur nom d'utilisateur.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'campaigns' => [
                'singular' => 'campaign',
                'datagenerator' => 'campaign',
                'required' => ['ose', 'label'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'departments' => [
                'singular' => 'department',
                'datagenerator' => 'dept',
                'required' => ['ose', 'campaign', 'name'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'department heads' => [
                'singular' => 'department head',
                'datagenerator' => 'dept_head',
                'required' => ['ose', 'campaign', 'department', 'user'],
                'switchids' => ['ose' => 'oseid', 'user' => 'userid'],
            ],
            'agents' => [
                'singular' => 'agent',
                'datagenerator' => 'agent',
                'required' => ['ose', 'campaign', 'lastname'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'unmatched names' => [
                'singular' => 'unmatched name',
                'datagenerator' => 'unmatched_name',
                'required' => ['ose', 'campaign', 'name'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'settings' => [
                'singular' => 'setting',
                'datagenerator' => 'config',
                'required' => ['ose', 'campaign'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'source definitions' => [
                'singular' => 'source definition',
                'datagenerator' => 'source_def',
                'required' => ['ose', 'campaign', 'title'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'source batches' => [
                'singular' => 'source batch',
                'datagenerator' => 'batch',
                'required' => ['ose', 'campaign', 'source', 'user', 'rows'],
                'switchids' => ['ose' => 'oseid', 'user' => 'userid'],
            ],
            'accepted source lines' => [
                'singular' => 'accepted source line',
                'datagenerator' => 'accepted_line',
                'required' => ['ose', 'campaign', 'source', 'agent', 'data'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'declaration lines' => [
                'singular' => 'declaration line',
                'datagenerator' => 'declaration_line',
                'required' => ['ose', 'campaign', 'agent', 'data'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'submitted declarations' => [
                'singular' => 'submitted declaration',
                'datagenerator' => 'submitted_declaration',
                'required' => ['ose', 'campaign', 'agent'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'validated lines' => [
                'singular' => 'validated line',
                'datagenerator' => 'validated_line',
                'required' => ['ose', 'campaign', 'agent', 'rubric', 'circuit', 'data'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'validated agents' => [
                'singular' => 'validated agent',
                'datagenerator' => 'validated_agent',
                'required' => ['ose', 'campaign', 'agent'],
                'switchids' => ['ose' => 'oseid'],
            ],
            'prefill proposals' => [
                'singular' => 'prefill proposal',
                'datagenerator' => 'prefill_proposal',
                'required' => ['ose', 'campaign', 'agent', 'kind', 'data'],
                'switchids' => ['ose' => 'oseid'],
            ],
        ];
    }

    /**
     * Identifiant d'une instance à partir du nom ou de l'idnumber de l'activité.
     *
     * @param string $identifier Nom ou idnumber.
     * @return int
     */
    protected function get_ose_id(string $identifier): int {
        return (int) $this->get_cm_by_activity_name('ose', $identifier)->instance;
    }

    /**
     * Identifiant d'une campagne à partir de son libellé.
     *
     * @param int $oseid Instance du module.
     * @param string $label Libellé.
     * @return int
     */
    private function campaign_id(int $oseid, string $label): int {
        global $DB;

        return (int) $DB->get_field('ose_campaign', 'id', ['oseid' => $oseid, 'label' => $label], MUST_EXIST);
    }

    /**
     * Crée une campagne.
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_campaign(array $data): void {
        $oseid = $data['oseid'];
        unset($data['oseid']);
        // La création journalise son auteur : sans session, c'est l'administrateur.
        $this->set_user_if_needed();
        $this->get_data_generator()->create_campaign($oseid, $data);
    }

    /**
     * Crée un département.
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_dept(array $data): void {
        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        unset($data['oseid'], $data['campaign']);
        $this->get_data_generator()->create_dept($campaignid, $data);
    }

    /**
     * Désigne un responsable de département.
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_dept_head(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        $deptid = $DB->get_field('ose_dept', 'id', ['campaignid' => $campaignid, 'name' => $data['department']], MUST_EXIST);
        $this->get_data_generator()->create_dept_head($deptid, $data['userid']);
    }

    /**
     * Crée une source attendue. Le déposant est désigné par « depositor » (nom d'utilisateur) ou
     * par « department » (nom du département dont les responsables déposent).
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_source_def(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        if (!empty($data['depositor'])) {
            $data['depositorid'] = $DB->get_field('user', 'id', ['username' => $data['depositor']], MUST_EXIST);
        }
        if (!empty($data['department'])) {
            $data['deptid'] = $DB->get_field('ose_dept', 'id', ['campaignid' => $campaignid,
                'name' => $data['department']], MUST_EXIST);
        }
        unset($data['oseid'], $data['campaign'], $data['depositor'], $data['department']);
        $this->get_data_generator()->create_source_def($campaignid, $data);
    }

    /**
     * Ouvre une session d'administrateur si aucune n'est ouverte.
     */
    private function set_user_if_needed(): void {
        global $USER;

        if (empty($USER->id)) {
            \core\session\manager::set_user(get_admin());
        }
    }

    /**
     * Générateur du module.
     *
     * @return mod_ose_generator
     */
    private function get_data_generator(): mod_ose_generator {
        return behat_util::get_data_generator()->get_plugin_generator('mod_ose');
    }

    /**
     * Crée un agent. Le compte Moodle est désigné par « user », le département par « department ».
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_agent(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        if (!empty($data['user'])) {
            $data['userid'] = $DB->get_field('user', 'id', ['username' => $data['user']], MUST_EXIST);
        }
        if (!empty($data['department'])) {
            $data['deptid'] = $DB->get_field(
                'ose_dept',
                'id',
                ['campaignid' => $campaignid, 'name' => $data['department']],
                MUST_EXIST
            );
        }
        unset($data['oseid'], $data['campaign'], $data['user'], $data['department']);
        $this->set_user_if_needed();
        $this->get_data_generator()->create_agent($campaignid, $data);
    }

    /**
     * Enregistre le paramétrage de test d'une campagne (colonne facultative « fixture »).
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_config(array $data): void {
        global $DB;

        $campaign = $DB->get_record(
            'ose_campaign',
            ['id' => $this->campaign_id($data['oseid'], $data['campaign'])],
            '*',
            MUST_EXIST
        );
        $this->set_user_if_needed();
        $generator = $this->get_data_generator();
        $generator->create_config($campaign, $generator->config_fixture($data['fixture'] ?? 'config_demo'));
    }

    /**
     * Met un nom non reconnu dans la file « noms à rapprocher » (colonnes facultatives : source, line).
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_unmatched_name(array $data): void {
        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        (new \mod_ose\local\matching\name_matcher($campaignid))->match_line(
            $data['name'],
            $data['source'] ?? '',
            $data['line'] ?? ''
        );
    }

    /**
     * Dépose un lot pour une source attendue, désignée par son intitulé. « rows » porte les lignes
     * en JSON : une liste d'objets champ => texte. « state » peut valoir « draft ».
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_batch(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        $sourcedef = $DB->get_record('ose_source_def', ['campaignid' => $campaignid, 'title' => $data['source']], '*', MUST_EXIST);
        $rows = json_decode($data['rows'], true);
        if (!is_array($rows)) {
            throw new Exception('The "rows" column must hold a JSON list of rows.');
        }
        \core\session\manager::set_user(\core_user::get_user($data['userid']));
        $this->get_data_generator()->create_batch($sourcedef, $rows, ['userid' => $data['userid'],
            'state' => $data['state'] ?? '']);
    }

    /**
     * Ajoute une ligne, telle que l'analyse l'aurait écrite, au lot accepté d'une source attendue
     * (créé à la première ligne). « agent » est le nom de l'agent, « data » les champs en JSON ;
     * « rawname » et « status » sont facultatifs.
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_accepted_line(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        $sourcedef = $DB->get_record('ose_source_def', ['campaignid' => $campaignid, 'title' => $data['source']], '*', MUST_EXIST);
        $fields = json_decode($data['data'], true);
        if (!is_array($fields)) {
            throw new Exception('The "data" column must hold a JSON object.');
        }
        $agentid = $data['agent'] === '' ? null : (int) $DB->get_field(
            'ose_agent',
            'id',
            ['campaignid' => $campaignid, 'lastname' => $data['agent']],
            MUST_EXIST
        );
        $this->set_user_if_needed();
        $generator = $this->get_data_generator();
        $batch = $DB->get_record('ose_source_batch', ['sourcedefid' => $sourcedef->id,
            'state' => \mod_ose\local\source\batch_manager::STATE_ACCEPTED]);
        if (!$batch) {
            $batch = $generator->create_accepted_batch($sourcedef, []);
        }
        $generator->create_source_line($batch, ['agentid' => $agentid, 'data' => $fields,
            'rawname' => $data['rawname'] ?? '', 'status' => $data['status'] ?? 'ok']);
    }

    /**
     * Ligne d'une déclaration publiée ; la déclaration de l'agent est ouverte au passage.
     * Colonnes : ose, campaign, agent (nom), data (objet JSON), rubric (enseignement par défaut),
     * origin (prefill par défaut), initial (objet JSON de la ligne initiale, « same » pour une
     * ligne initiale identique ; sans initiale par défaut).
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_declaration_line(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        $fields = json_decode($data['data'], true);
        if (!is_array($fields)) {
            throw new Exception('The "data" column must hold a JSON object.');
        }
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['campaignid' => $campaignid, 'lastname' => $data['agent']], '*', MUST_EXIST);
        $this->set_user_if_needed();
        $rubric = $data['rubric'] ?? 'enseignement';
        $line = $this->get_data_generator()->create_declaration_line(
            $campaign,
            $agent,
            $fields,
            $rubric,
            $data['origin'] ?? 'prefill'
        );
        $initial = trim((string) ($data['initial'] ?? ''));
        if ($initial !== '') {
            $values = $initial === 'same' ? $fields : json_decode($initial, true);
            if (!is_array($values)) {
                throw new Exception('The "initial" column must hold a JSON object or "same".');
            }
            $record = $this->get_data_generator()->create_initial_line($campaign, $agent, $values, $rubric);
            $DB->set_field('ose_line', 'initialid', $record->id, ['id' => $line->id]);
        }
    }

    /**
     * Déclaration déposée ; la validation d'office de l'agent est lancée aussitôt.
     * Colonnes : ose, campaign, agent (nom).
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_submitted_declaration(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['campaignid' => $campaignid, 'lastname' => $data['agent']], '*', MUST_EXIST);
        $this->set_user_if_needed();
        $this->get_data_generator()->submit_declaration($campaign, $agent);
    }
    /**
     * Ligne validée en vérification.
     * Colonnes : ose, campaign, agent (nom), rubric, circuit, data (objet JSON).
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_validated_line(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        $fields = json_decode($data['data'], true);
        if (!is_array($fields)) {
            throw new Exception('The "data" column must hold a JSON object.');
        }
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['campaignid' => $campaignid, 'lastname' => $data['agent']], '*', MUST_EXIST);
        $this->set_user_if_needed();
        $this->get_data_generator()->create_validated_line($campaign, $agent, $data['rubric'], $fields, $data['circuit']);
    }

    /**
     * Agent dont la vérification est close : son jeu validé et son bilan sont calculés.
     * Colonnes : ose, campaign, agent (nom).
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_validated_agent(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['campaignid' => $campaignid, 'lastname' => $data['agent']], '*', MUST_EXIST);
        $this->set_user_if_needed();
        $this->get_data_generator()->validate_agent($campaign, $agent);
    }

    /**
     * Repère P1 à P5 relevé au préremplissage.
     * Colonnes : ose, campaign, agent (nom), kind (p1 à p5), data (objet JSON), state (facultatif).
     *
     * @param array $data Ligne du tableau.
     */
    protected function process_prefill_proposal(array $data): void {
        global $DB;

        $campaignid = $this->campaign_id($data['oseid'], $data['campaign']);
        $fields = json_decode($data['data'], true);
        if (!is_array($fields)) {
            throw new Exception('The "data" column must hold a JSON object.');
        }
        $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['campaignid' => $campaignid, 'lastname' => $data['agent']], '*', MUST_EXIST);
        $state = $data['state'] ?? 'pending';
        $this->get_data_generator()->create_prefill_proposal($campaign, $agent, $data['kind'], $fields, $state);
    }
}
