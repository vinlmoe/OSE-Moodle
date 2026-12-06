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
 * Générateur de données de test de mod_ose.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\declaration\line_store;
use mod_ose\local\prefill\line_builder;
use mod_ose\local\prefill\line_keys;
use mod_ose\local\prefill\settings;
use mod_ose\local\responsibility;

/**
 * Générateur de mod_ose : campagnes, transitions, départements, responsables et sources attendues.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_ose_generator extends testing_module_generator {
    /**
     * Crée une campagne, à l'état « preparation » ou amenée à l'état demandé.
     *
     * @param stdClass|int $ose Instance du module (ou son identifiant).
     * @param array $record Champs à surcharger : label, startdate, enddate, échéances, previousid, state.
     * @param string[] $seedoptions Reprises demandées (voir campaign_seeder).
     * @return stdClass La campagne.
     */
    public function create_campaign($ose, array $record = [], array $seedoptions = []): stdClass {
        global $DB;

        $ose = is_object($ose) ? $ose : $DB->get_record('ose', ['id' => $ose], '*', MUST_EXIST);
        $count = $DB->count_records('ose_campaign', ['oseid' => $ose->id]);
        $year = 2025 + $count;
        $record = array_merge([
            'label' => $year . '-' . ($year + 1),
            'startdate' => make_timestamp($year, 9, 1),
            'enddate' => make_timestamp($year + 1, 8, 31),
            'state' => campaign_manager::STATE_PREPARATION,
        ], $record);

        $campaign = campaign_manager::create($ose, (object) $record, $seedoptions);
        return $this->transition($campaign, $record['state']);
    }

    /**
     * Fait avancer le réalisé d'une campagne, étape par étape, jusqu'à l'état demandé.
     *
     * @param stdClass $campaign Campagne.
     * @param string $to État à atteindre, au-delà de l'état en cours.
     * @return stdClass La campagne à jour.
     */
    public function transition(stdClass $campaign, string $to): stdClass {
        $target = array_search($to, campaign_manager::STATES, true);
        $current = array_search($campaign->state, campaign_manager::STATES, true);
        if ($target === false || $target < $current) {
            throw new coding_exception('The generator only moves a campaign forward to a known state.');
        }
        for ($index = $current; $index < $target; $index++) {
            $campaign = campaign_manager::transition(
                $campaign->id,
                campaign_manager::STATES[$index],
                campaign_manager::STATES[$index + 1]
            );
        }
        return $campaign;
    }

    /**
     * Crée un département dans une campagne.
     *
     * @param stdClass|int $campaign Campagne (ou son identifiant).
     * @param array $record Champs à surcharger : name, campus, sortorder.
     * @return stdClass Le département.
     */
    public function create_dept($campaign, array $record = []): stdClass {
        global $DB;

        $campaignid = is_object($campaign) ? $campaign->id : $campaign;
        $record = array_merge([
            'campaignid' => $campaignid,
            'name' => 'Département ' . ($DB->count_records('ose_dept', ['campaignid' => $campaignid]) + 1),
            'campus' => 'Veto',
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ], $record);
        $id = $DB->insert_record('ose_dept', (object) $record);
        return $DB->get_record('ose_dept', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Désigne une personne responsable d'un département.
     *
     * @param stdClass|int $dept Département (ou son identifiant).
     * @param int $userid Personne.
     */
    public function create_dept_head($dept, int $userid): void {
        responsibility::add_department_head(is_object($dept) ? $dept->id : $dept, $userid);
    }

    /**
     * Crée une source attendue dans une campagne.
     *
     * @param stdClass|int $campaign Campagne (ou son identifiant).
     * @param array $record Champs à surcharger : sourcetype, title, depositorid, deptid, duedate, mandatory.
     * @return stdClass La définition de source.
     */
    public function create_source_def($campaign, array $record = []): stdClass {
        global $DB;

        $campaignid = is_object($campaign) ? $campaign->id : $campaign;
        $record = array_merge([
            'campaignid' => $campaignid,
            'sourcetype' => 'S8',
            'title' => 'Source ' . ($DB->count_records('ose_source_def', ['campaignid' => $campaignid]) + 1),
            'depositorid' => null,
            'deptid' => null,
            'duedate' => 0,
            'mandatory' => 1,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ], $record);
        $id = $DB->insert_record('ose_source_def', (object) $record);
        return $DB->get_record('ose_source_def', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Crée un lot de dépôt pour une source attendue et le dépose : il est alors analysé.
     *
     * @param stdClass $sourcedef Source attendue.
     * @param array $rows Lignes déposées : [champ => texte], dans l'ordre du fichier.
     * @param array $record Options : userid (déposant), origin, filename, state (« draft » pour ne pas déposer).
     * @return stdClass Le lot.
     */
    public function create_batch(stdClass $sourcedef, array $rows, array $record = []): stdClass {
        global $DB, $USER;

        $userid = $record['userid'] ?? ($sourcedef->depositorid ?: $USER->id);
        $content = [];
        foreach (array_values($rows) as $index => $row) {
            // La première ligne d'un fichier porte les intitulés : les données commencent à la ligne 2.
            $content[] = ['line' => $index + 2, 'sheet' => '', 'data' => $row];
        }
        $batch = \mod_ose\local\source\batch_manager::create_draft(
            $sourcedef,
            (int) $userid,
            $record['origin'] ?? \mod_ose\local\source\batch_manager::ORIGIN_FILE,
            $record['filename'] ?? 'source.csv'
        );
        if (($record['state'] ?? '') === \mod_ose\local\source\batch_manager::STATE_DRAFT) {
            \mod_ose\local\source\batch_manager::save_rows($batch, $content);
            return $DB->get_record('ose_source_batch', ['id' => $batch->id], '*', MUST_EXIST);
        }
        return \mod_ose\local\source\batch_manager::submit((int) $batch->id, $content);
    }

    /**
     * Crée un lot accepté dont les lignes sont données telles que l'analyse les aurait écrites.
     *
     * @param stdClass $sourcedef Source attendue.
     * @param array $lines Lignes : champs de ose_source_line à surcharger (« data » est un tableau).
     * @return stdClass Le lot.
     */
    public function create_accepted_batch(stdClass $sourcedef, array $lines): stdClass {
        global $DB;

        $batch = $this->create_batch($sourcedef, [], ['state' => \mod_ose\local\source\batch_manager::STATE_DRAFT]);
        foreach ($lines as $line) {
            $this->create_source_line($batch, $line);
        }
        $DB->update_record('ose_source_batch', (object) ['id' => $batch->id,
            'state' => \mod_ose\local\source\batch_manager::STATE_ACCEPTED, 'timesubmitted' => time(),
            'timedecided' => time(), 'timemodified' => time()]);
        return $DB->get_record('ose_source_batch', ['id' => $batch->id], '*', MUST_EXIST);
    }

    /**
     * Ajoute une ligne à un lot, sans passer par l'analyse.
     *
     * @param stdClass $batch Lot.
     * @param array $record Champs à surcharger (ceux de la table ose_source_line ; « data » est un tableau).
     * @return stdClass La ligne.
     */
    public function create_source_line(stdClass $batch, array $record = []): stdClass {
        global $DB;

        $record = array_merge([
            'batchid' => $batch->id,
            'campaignid' => $batch->campaignid,
            'sourcetype' => $DB->get_field('ose_source_def', 'sourcetype', ['id' => $batch->sourcedefid]),
            'sheet' => '',
            'linenum' => $DB->count_records('ose_source_line', ['batchid' => $batch->id]) + 2,
            'agentid' => null,
            'rawname' => '',
            'status' => 'ok',
            'outofperiod' => 0,
            'nodate' => 0,
            'cointervention' => 0,
            'linedate' => 0,
            'data' => [],
            'messages' => '',
            'timecreated' => time(),
        ], $record);
        $record['data'] = json_encode($record['data'], JSON_UNESCAPED_UNICODE);
        $id = $DB->insert_record('ose_source_line', (object) $record);
        return $DB->get_record('ose_source_line', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Crée un agent dans une campagne.
     *
     * @param stdClass|int $campaign Campagne (ou son identifiant).
     * @param array $record Champs à surcharger (ceux de la table ose_agent).
     * @return stdClass L'agent.
     */
    public function create_agent($campaign, array $record = []): stdClass {
        global $DB, $USER;

        $campaignid = is_object($campaign) ? $campaign->id : $campaign;
        $rank = $DB->count_records('ose_agent', ['campaignid' => $campaignid]) + 1;
        $record = array_merge([
            'campaignid' => $campaignid,
            'userid' => null,
            'hrid' => '',
            'lastname' => 'Agent' . $rank,
            'firstname' => 'Test',
            'shortname' => '',
            'email' => '',
            'campus' => '',
            'status' => 'EC',
            'corps' => '',
            'discipline' => '',
            'deptid' => null,
            'parttime' => 0,
            'quota' => 100,
            'januaryentry' => 0,
            'onleave' => 0,
            'leavestart' => 0,
            'leaveend' => 0,
            'leaveeqtd' => null,
            'included' => 1,
            'exclusionreason' => '',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $USER->id,
        ], $record);
        $id = $DB->insert_record('ose_agent', (object) $record);
        return $DB->get_record('ose_agent', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Paramétrage de test livré avec les fixtures.
     *
     * @param string $fixture Nom du fichier, sans extension, ou « preset:<nom> ».
     * @return array
     */
    public function config_fixture(string $fixture = 'config_demo'): array {
        global $CFG;

        // « preset:<nom> » désigne un préréglage livré avec le module.
        $path = strpos($fixture, 'preset:') === 0 ? '/mod/ose/db/presets/' . substr($fixture, 7)
            : '/mod/ose/tests/fixtures/' . $fixture;
        return config_manager::import_json(file_get_contents($CFG->dirroot . $path . '.json'));
    }

    /**
     * Enregistre une version du paramétrage d'une campagne.
     *
     * @param stdClass $campaign Campagne.
     * @param array|null $content Paramétrage ; par défaut, la fixture de démonstration.
     * @param string $reason Motif.
     * @return stdClass La version.
     */
    public function create_config(stdClass $campaign, ?array $content = null, string $reason = 'Test'): stdClass {
        return config_manager::save_version(
            $campaign,
            $content ?? $this->config_fixture(),
            config_manager::current_version($campaign->id),
            $reason
        );
    }

    /**
     * Ouvre la déclaration d'un agent, comme le fait la publication de son initiale.
     *
     * @param stdClass $campaign Campagne.
     * @param stdClass $agent Agent.
     * @return stdClass La déclaration.
     */
    public function create_declaration(stdClass $campaign, stdClass $agent): stdClass {
        global $USER;

        if (!declaration_manager::get((int) $campaign->id, (int) $agent->id)) {
            declaration_manager::create((int) $campaign->id, (int) $agent->id, (int) $USER->id, time());
        }
        return declaration_manager::get((int) $campaign->id, (int) $agent->id);
    }

    /**
     * Ajoute une ligne à la déclaration d'un agent, comme le ferait la publication.
     *
     * @param stdClass $campaign Campagne.
     * @param stdClass $agent Agent.
     * @param array $data Champ => valeur.
     * @param string $rubric Rubrique.
     * @param string $origin Origine de la ligne.
     * @return stdClass La ligne.
     */
    public function create_declaration_line(
        stdClass $campaign,
        stdClass $agent,
        array $data,
        string $rubric = 'enseignement',
        string $origin = 'prefill'
    ): stdClass {
        global $USER, $DB;

        $this->create_declaration($campaign, $agent);
        $rules = new line_rules(new settings((int) $campaign->id));
        $key = 'TEST:' . $agent->id . ':' . $DB->count_records('ose_line', ['campaignid' => $campaign->id]);
        $ref = line_keys::ref((int) $campaign->id, $key, line_builder::PREFIXES[$rubric] ?? 'TST');
        return line_store::insert($rules, $agent, ['rubric' => $rubric, 'ref' => $ref, 'origin' => $origin,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE)], (int) $USER->id, time());
    }

    /**
     * Ligne initiale d'un agent, comme la publication l'enregistre (la publication de l'agent est
     * créée au besoin).
     *
     * @param stdClass $campaign Campagne.
     * @param stdClass $agent Agent.
     * @param array $data Champ => valeur.
     * @param string $rubric Rubrique.
     * @return stdClass La ligne initiale.
     */
    public function create_initial_line(
        stdClass $campaign,
        stdClass $agent,
        array $data,
        string $rubric = 'enseignement'
    ): stdClass {
        global $DB, $USER;

        $publicationid = $DB->get_field('ose_publication', 'id', ['campaignid' => $campaign->id, 'agentid' => $agent->id]);
        if (!$publicationid) {
            $publicationid = $DB->insert_record('ose_publication', (object) ['campaignid' => $campaign->id,
                'agentid' => $agent->id, 'runid' => 0, 'scope' => 'agent', 'linecount' => 0, 'userid' => $USER->id,
                'timepublished' => time()]);
        }
        $DB->set_field('ose_publication', 'linecount', $DB->count_records('ose_line_initial', ['campaignid' => $campaign->id,
            'agentid' => $agent->id]) + 1, ['id' => $publicationid]);
        $rank = $DB->count_records('ose_line_initial', ['campaignid' => $campaign->id]) + 1;
        $id = $DB->insert_record('ose_line_initial', (object) [
            'campaignid' => $campaign->id,
            'agentid' => $agent->id,
            'publicationid' => $publicationid,
            'rubric' => $rubric,
            'ref' => 'INI-' . $rank,
            'origin' => 'prefill',
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'eqtd' => null,
            'flags' => '',
            'timecreated' => time(),
        ]);
        return $DB->get_record('ose_line_initial', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Dépose la déclaration d'un agent et lance aussitôt sa validation d'office.
     *
     * @param stdClass $campaign Campagne.
     * @param stdClass $agent Agent.
     */
    public function submit_declaration(stdClass $campaign, stdClass $agent): void {
        global $DB;

        $declaration = $this->create_declaration($campaign, $agent);
        // Comme une vraie soumission : l'état, mais aussi le compte et la date, que d'autres
        // règles lisent (retour au contrôle interdit, rappel).
        $DB->update_record('ose_declaration', (object) ['id' => $declaration->id,
            'state' => declaration_manager::STATE_SUBMITTED, 'submitcount' => $declaration->submitcount + 1,
            'timesubmitted' => time(), 'attestation' => 1]);
        \mod_ose\local\verification\verification_manager::refresh_agent((int) $campaign->id, (int) $agent->id);
    }
    /**
     * Ligne en vérification déjà décidée (jeu validé), sans passer par une déclaration : pour
     * éprouver les sorties.
     *
     * @param stdClass $campaign Campagne.
     * @param stdClass $agent Agent.
     * @param string $rubric Rubrique.
     * @param array $data Valeurs de la ligne.
     * @param string $circuit Circuit.
     * @param string $status État (validated par défaut).
     * @param array $record Champs à changer (category, nature, excluded…).
     * @return stdClass
     */
    public function create_validated_line(
        stdClass $campaign,
        stdClass $agent,
        string $rubric,
        array $data,
        string $circuit,
        string $status = 'validated',
        array $record = []
    ): stdClass {
        global $DB, $USER;

        $rank = $DB->count_records('ose_verif_line', ['campaignid' => $campaign->id]) + 1;
        $settings = new \mod_ose\local\prefill\settings((int) $campaign->id);
        $eqtd = $settings->eqtd($rubric, $settings->fields($rubric, $data) ?? $data, $agent);
        $record = array_merge([
            'campaignid' => $campaign->id, 'agentid' => $agent->id, 'lineid' => 0, 'initialid' => 0, 'arbitrationid' => 0,
            'ref' => 'VAL-' . $rank, 'rubric' => $rubric, 'nature' => 'identical', 'category' => 'ssp', 'uncertain' => 0,
            'declaredeqtd' => $eqtd, 'initialeqtd' => $eqtd, 'autostatus' => $status, 'autocircuit' => $circuit,
            'autorule' => '', 'status' => $status, 'circuit' => $circuit, 'source' => 'auto', 'decisionid' => 0,
            'data' => json_encode(['rubric' => $rubric, 'values' => $data], JSON_UNESCAPED_UNICODE), 'eqtd' => $eqtd,
            'replacedby' => 0, 'excluded' => 0, 'version' => 1, 'timemodified' => time(), 'usermodified' => $USER->id,
        ], $record);
        $id = $DB->insert_record('ose_verif_line', (object) $record);
        return $DB->get_record('ose_verif_line', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Clôt la vérification d'un agent (état validé) et recalcule son jeu validé, bilan compris.
     *
     * @param stdClass $campaign Campagne.
     * @param stdClass $agent Agent.
     * @param float|null $leaveeqtd eqTD de congé fixé par le validateur.
     */
    public function validate_agent(stdClass $campaign, stdClass $agent, ?float $leaveeqtd = null): void {
        global $DB, $USER;

        $record = \mod_ose\local\verification\verification_manager::agent_record((int) $campaign->id, (int) $agent->id);
        $DB->update_record('ose_verif_agent', (object) ['id' => $record->id, 'state' => 'validated', 'leaveeqtd' => $leaveeqtd,
            'userid' => $USER->id, 'timevalidated' => time(), 'timemodified' => time()]);
        \mod_ose\local\calc\result_store::refresh_agent(
            (int) $campaign->id,
            (int) $agent->id,
            [\mod_ose\local\calc\campaign_calculator::KIND_VALIDATED]
        );
    }

    /**
     * Repère P1 à P5, tel que la génération du préremplissage l'enregistre.
     *
     * @param stdClass $campaign Campagne.
     * @param stdClass $agent Agent.
     * @param string $kind Règle (p1 à p5).
     * @param array $data Repères.
     * @param string $state État au préremplissage.
     * @return stdClass
     */
    public function create_prefill_proposal(
        stdClass $campaign,
        stdClass $agent,
        string $kind,
        array $data,
        string $state = 'pending'
    ): stdClass {
        global $DB;

        $id = $DB->insert_record('ose_prefill_proposal', (object) ['campaignid' => $campaign->id, 'runid' => 0,
            'agentid' => $agent->id, 'kind' => $kind, 'proposalkey' => $kind . ':' . $agent->id, 'data' => json_encode($data),
            'linecount' => count($data['refs'] ?? []), 'state' => $state, 'value' => null, 'reason' => '',
            'decidedby' => 0, 'timedecided' => 0, 'timecreated' => time(), 'timemodified' => time()]);
        return $DB->get_record('ose_prefill_proposal', ['id' => $id]);
    }
}
