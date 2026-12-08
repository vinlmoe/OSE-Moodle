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

namespace mod_ose\local\prefill;

use mod_ose\local\campaign_manager;
use mod_ose\local\source\batch_manager;

/**
 * Ce qu'une génération en cours partage entre ses étapes : campagne, paramétrage, agents inclus,
 * et l'écriture d'une ligne préremplie.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_context {
    /** @var \stdClass Campagne. */
    public $campaign;

    /** @var \stdClass Génération. */
    public $run;

    /** @var settings Paramétrage. */
    public $settings;

    /** @var line_builder Traduction des lignes de source. */
    public $builder;

    /** @var \stdClass[]|null Agents inclus, par identifiant. */
    private $agents = null;

    /** @var array|null Agents de la campagne précédente vers ceux de la campagne. */
    private $previousmap = null;

    /** @var \stdClass|false|null Campagne précédente validée. */
    private $previous = null;

    /** @var array|null Lignes de la campagne précédente reprises au prévisionnel amont. */
    private $planrefs = null;

    /** @var bool|null Vrai si un lot des conseils du module (C6) est accepté. */
    private $councils = null;

    /**
     * Constructeur.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $run Génération (ose_prefill_run) ; un enregistrement fictif suffit hors génération.
     * @param settings|null $settings Paramétrage, lu s'il n'est pas donné.
     */
    public function __construct(\stdClass $campaign, \stdClass $run, ?settings $settings = null) {
        $this->campaign = $campaign;
        $this->run = $run;
        $this->settings = $settings ?? new settings((int) $campaign->id);
        $this->builder = new line_builder($this->settings);
        $this->builder->set_councils(\mod_ose\local\activity\council_manager::index((int) $campaign->id));
    }

    /**
     * Agent inclus.
     *
     * @param int $agentid Agent.
     * @return \stdClass|null Nul si l'agent n'est pas inclus dans la campagne.
     */
    public function agent(int $agentid): ?\stdClass {
        global $DB;

        if ($this->agents === null) {
            $this->agents = $DB->get_records('ose_agent', ['campaignid' => $this->campaign->id, 'included' => 1], 'id');
        }
        return $this->agents[$agentid] ?? null;
    }

    /**
     * Parcourt les agents inclus par paquets.
     *
     * @param int $position Dernier agent traité.
     * @param callable $callback Reçoit les identifiants d'un paquet.
     * @return array [étape terminée, nouvelle position].
     */
    public function each_agents(int $position, callable $callback): array {
        global $DB;

        $ids = array_map('intval', array_keys($DB->get_records_select(
            'ose_agent',
            'campaignid = :campaignid AND included = 1 AND id > :position',
            ['campaignid' => $this->campaign->id, 'position' => $position],
            'id ASC',
            'id',
            0,
            generator::$chunksize
        )));
        $callback($ids);
        return [count($ids) < generator::$chunksize, $ids ? end($ids) : $position];
    }

    /**
     * Écrit une ligne préremplie : mise à jour si sa clé d'origine existe, création sinon.
     *
     * @param \stdClass $agent Agent.
     * @param string $rubric Rubrique.
     * @param string $sourcekey Clé d'origine.
     * @param string $sourcetype Type de source.
     * @param int|null $sourcelineid Ligne de source.
     * @param string $origin Origine.
     * @param array $data Champs.
     * @param string[] $flags Signalements.
     * @param array $info Informations hors champs.
     * @param int|null $proposalid Proposition acceptée à l'origine de la ligne.
     * @return \stdClass|null La ligne, nulle si la rubrique n'est pas active.
     */
    public function store(
        \stdClass $agent,
        string $rubric,
        string $sourcekey,
        string $sourcetype,
        ?int $sourcelineid,
        string $origin,
        array $data,
        array $flags,
        array $info,
        ?int $proposalid = null
    ): ?\stdClass {
        global $DB;

        $fields = $this->settings->fields($rubric, $data);
        if ($fields === null) {
            return null;
        }
        $eqtd = $this->settings->eqtd($rubric, $fields, $agent);
        if ($info) {
            $fields['_info'] = $info;
        }
        $now = time();
        $record = (object) [
            'campaignid' => $this->campaign->id,
            'runid' => $this->run->id,
            'agentid' => $agent->id,
            'rubric' => $rubric,
            'sourcekey' => $sourcekey,
            'sourcetype' => $sourcetype,
            'sourcelineid' => $sourcelineid,
            'origin' => $origin,
            'data' => json_encode($fields, JSON_UNESCAPED_UNICODE),
            'eqtd' => $eqtd,
            'flags' => implode(',', array_values(array_unique($flags))),
            'proposalid' => $proposalid,
            'timemodified' => $now,
        ];
        $existing = $DB->get_record('ose_prefill_line', ['campaignid' => $this->campaign->id, 'sourcekey' => $sourcekey]);
        if ($existing) {
            $record->id = $existing->id;
            $record->ref = $existing->ref;
            $DB->update_record('ose_prefill_line', $record);
        } else {
            $record->ref = line_keys::ref((int) $this->campaign->id, $sourcekey, $this->builder->prefix($rubric));
            $record->timecreated = $now;
            $record->id = $DB->insert_record('ose_prefill_line', $record);
        }
        return $record;
    }

    /**
     * Vrai si les conseils du module ont été versés (lot C6 accepté) : leurs membres n'ont alors
     * plus à être lus dans la composition déposée (S7).
     *
     * @return bool
     */
    public function has_councils(): bool {
        global $DB;

        if ($this->councils === null) {
            $this->councils = false;
            $sourcedefs = $DB->get_records('ose_source_def', ['campaignid' => $this->campaign->id, 'sourcetype' => 'C6'], '', 'id');
            foreach (batch_manager::current_for(array_keys($sourcedefs)) as $batch) {
                $this->councils = $this->councils || $batch->state === batch_manager::STATE_ACCEPTED;
            }
        }
        return $this->councils;
    }

    /**
     * Calendrier des instances (S6) des lots acceptés, par instance normalisée.
     *
     * @return array Instance => lignes.
     */
    public function calendar(): array {
        global $DB;

        $sourcedefs = $DB->get_records('ose_source_def', ['campaignid' => $this->campaign->id, 'sourcetype' => 'S6'], '', 'id');
        $calendar = [];
        foreach (batch_manager::current_for(array_keys($sourcedefs)) as $batch) {
            if ($batch->state !== batch_manager::STATE_ACCEPTED) {
                continue;
            }
            $lines = $DB->get_recordset('ose_source_line', ['batchid' => $batch->id], 'id ASC');
            foreach ($lines as $line) {
                if (
                    $line->status === \mod_ose\local\source\analyser::STATUS_OK
                        || $line->status === \mod_ose\local\source\analyser::STATUS_ANOMALY
                ) {
                    $data = (array) json_decode((string) $line->data, true);
                    $calendar[line_builder::normalise((string) ($data['instance'] ?? ''))][] = $line;
                }
            }
            $lines->close();
        }
        return $calendar;
    }

    /**
     * Campagne précédente, si sa déclaration est validée.
     *
     * @return \stdClass|null
     */
    public function previous_campaign(): ?\stdClass {
        global $DB;

        if ($this->previous === null) {
            $this->previous = false;
            if (!empty($this->campaign->previousid)) {
                $previous = $DB->get_record('ose_campaign', ['id' => $this->campaign->previousid]);
                if (
                    $previous && in_array(
                        $previous->state,
                        [campaign_manager::STATE_VALIDEE, campaign_manager::STATE_CLOTUREE],
                        true
                    )
                ) {
                    $this->previous = $previous;
                }
            }
        }
        return $this->previous ?: null;
    }

    /**
     * Agent inclus correspondant à un agent de la campagne précédente.
     *
     * Rapprochement par matricule, puis par compte, puis par nom et prénom.
     *
     * @param int $previousagentid Agent de la campagne précédente.
     * @return \stdClass|null
     */
    public function agent_from_previous(int $previousagentid): ?\stdClass {
        global $DB;

        if ($this->previousmap === null) {
            $this->previousmap = [];
            $previous = $this->previous_campaign();
            if ($previous) {
                $this->agent(0);
                $keys = [];
                foreach ($this->agents as $agent) {
                    foreach (self::identity_keys($agent) as $key) {
                        $keys[$key] = $keys[$key] ?? (int) $agent->id;
                    }
                }
                $old = $DB->get_records('ose_agent', ['campaignid' => $previous->id], '', 'id, hrid, userid, lastname, firstname');
                foreach ($old as $agent) {
                    foreach (self::identity_keys($agent) as $key) {
                        if (isset($keys[$key])) {
                            $this->previousmap[(int) $agent->id] = $keys[$key];
                            break;
                        }
                    }
                }
            }
        }
        $id = $this->previousmap[$previousagentid] ?? 0;
        return $id ? $this->agent($id) : null;
    }

    /**
     * Une ligne de la campagne précédente a-t-elle été reprise au prévisionnel amont en vigueur ?
     *
     * @param int $agentid Agent de la campagne.
     * @param string $ref Référence de la ligne de la campagne précédente.
     * @return bool
     */
    public function planned(int $agentid, string $ref): bool {
        global $DB;

        if ($this->planrefs === null) {
            $this->planrefs = [];
            if (\mod_ose\local\plan\plan_manager::in_force($this->campaign)) {
                $rs = $DB->get_recordset_select('ose_plan_line', 'campaignid = :campaignid AND prevref IS NOT NULL', [
                    'campaignid' => $this->campaign->id], '', 'id, agentid, prevref');
                foreach ($rs as $line) {
                    $this->planrefs[$line->agentid . '|' . $line->prevref] = true;
                }
                $rs->close();
            }
        }
        return isset($this->planrefs[$agentid . '|' . $ref]);
    }

    /**
     * Clés d'identité d'un agent, de la plus sûre à la moins sûre.
     *
     * @param \stdClass $agent Agent.
     * @return string[]
     */
    public static function identity_keys(\stdClass $agent): array {
        $keys = [];
        if (trim((string) $agent->hrid) !== '') {
            $keys[] = 'hr:' . trim((string) $agent->hrid);
        }
        if (!empty($agent->userid)) {
            $keys[] = 'user:' . (int) $agent->userid;
        }
        $keys[] = 'name:' . line_builder::normalise($agent->lastname . ' ' . $agent->firstname);
        return $keys;
    }

    /**
     * Modules coordonnés par un agent d'après l'offre de formation de l'année.
     *
     * @param int $agentid Agent.
     * @return array Module normalisé => vrai.
     */
    public function coordination_modules(int $agentid): array {
        global $DB;

        $modules = [];
        $lines = $DB->get_records('ose_prefill_line', ['campaignid' => $this->campaign->id, 'agentid' => $agentid,
            'rubric' => line_builder::COORDINATION, 'sourcetype' => 'S9', 'runid' => $this->run->id], '', 'id, data');
        foreach ($lines as $line) {
            $data = (array) json_decode((string) $line->data, true);
            $modules[line_builder::normalise((string) ($data['module'] ?? ''))] = true;
        }
        return $modules;
    }

    /**
     * Langue des textes écrits dans les lignes : celle du site.
     *
     * @return string
     */
    public function lang(): string {
        global $CFG;

        return (string) $CFG->lang;
    }

    /**
     * Signalements d'une ligne.
     *
     * @param string $flags Texte stocké.
     * @return string[]
     */
    public static function split_flags(string $flags): array {
        return array_values(array_filter(explode(',', $flags), 'strlen'));
    }
}
