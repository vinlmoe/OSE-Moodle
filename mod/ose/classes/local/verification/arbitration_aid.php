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

namespace mod_ose\local\verification;

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\result_store;
use mod_ose\local\config\config_manager;
use mod_ose\local\prefill\proposals;

/**
 * Aides à l'arbitrage : ce que le validateur a sous les yeux quand il arbitre un agent.
 *
 * Rien n'est appliqué ni prérempli en valeur : les règles particulières restent à la main du
 * validateur. La classe rassemble la situation de l'agent, les repères P1 à P5 relevés au
 * préremplissage et leur décision éventuelle, les repères du paramétrage et les arbitrages déjà
 * rendus dans la campagne, pour que deux cas semblables soient tranchés de la même façon. Au moment
 * de l'arbitrage, ces aides sont figées avec lui (snapshot), et scellées avec lui.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class arbitration_aid {
    /** Nombre d'arbitrages précédents montrés. */
    const PRECEDENTS = 10;

    /**
     * Type d'arbitrage qui répond à chaque règle particulière. P5 (exclusion d'un agent) n'est pas
     * un arbitrage de lignes : il se décide sur la page de l'agent.
     */
    const TYPE_FOR = [
        proposals::P1 => vocabulary::ARBITRATION_LEAVE,
        proposals::P2 => vocabulary::ARBITRATION_SURCHARGE,
        proposals::P3 => vocabulary::ARBITRATION_CONVERT,
        proposals::P4 => vocabulary::ARBITRATION_MANUAL,
        proposals::P5 => '',
    ];

    /**
     * Situation de l'agent utile à l'arbitrage, en valeurs lisibles.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return array Clé => valeur (textes).
     */
    public static function situation(\stdClass $campaign, \stdClass $agent): array {
        global $DB;

        $dept = $agent->deptid ? (string) $DB->get_field('ose_dept', 'name', ['id' => $agent->deptid]) : '';
        $record = $DB->get_record('ose_verif_agent', ['campaignid' => $campaign->id, 'agentid' => $agent->id]);
        $situation = [
            'name' => trim($agent->lastname . ' ' . $agent->firstname),
            'hrid' => (string) ($agent->hrid ?? ''),
            'status' => (string) $agent->status,
            'department' => $dept,
            'quota' => $agent->quota !== null ? (string) (float) $agent->quota : '',
            'parttime' => (string) (int) $agent->parttime,
            'januaryentry' => (string) (int) $agent->januaryentry,
            'onleave' => (string) (int) $agent->onleave,
            'leavestart' => $agent->onleave && $agent->leavestart ? self::day((int) $agent->leavestart) : '',
            'leaveend' => $agent->onleave && $agent->leaveend ? self::day((int) $agent->leaveend) : '',
            'leavedays' => '',
            'leaveeqtd' => $record && $record->leaveeqtd !== null ? verification_view::number($record->leaveeqtd) : '',
        ];
        if ($agent->onleave && $agent->leavestart && $agent->leaveend >= $agent->leavestart) {
            $situation['leavedays'] = (string) (intdiv((int) $agent->leaveend - (int) $agent->leavestart, DAYSECS) + 1);
        }
        return $situation;
    }

    /**
     * Repères du paramétrage (section « hints ») calculés sur la déclaration de l'agent.
     *
     * @param \stdClass $tools Outils de la vérification.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return array[] Identifiant, libellé, valeur (texte, vide si non calculable).
     */
    public static function hints(\stdClass $tools, \stdClass $campaign, \stdClass $agent): array {
        $declared = result_store::lines(campaign_calculator::KIND_DECLARED, (int) $campaign->id, (int) $agent->id);
        if ($declared === null) {
            return [];
        }
        $hints = [];
        foreach ($tools->calculator->hints($agent, $tools->calculator->prepare($declared, $agent)) as $id => $trace) {
            $hints[] = ['id' => (string) $id, 'label' => (string) $trace->label,
                'value' => $trace->error ? '' : verification_view::number($trace->decimal ?? $trace->value)];
        }
        return $hints;
    }

    /**
     * Repères P1 à P5 relevés au préremplissage pour l'agent, avec leur décision éventuelle.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return \stdClass[] Propositions, avec summary (texte), type (arbitrage qui y répond).
     */
    public static function proposals(int $campaignid, int $agentid): array {
        global $DB;

        $records = $DB->get_records('ose_prefill_proposal', ['campaignid' => $campaignid, 'agentid' => $agentid], 'kind, id');
        foreach ($records as $record) {
            $record->summary = proposals::describe($record);
            $record->arbitrationtype = self::TYPE_FOR[$record->kind] ?? '';
        }
        return $records;
    }

    /**
     * Lignes en vérification que vise une proposition : les lignes P3 à convertir.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param \stdClass $proposal Proposition.
     * @return int[] Identifiants de lignes en vérification encore en vigueur.
     */
    public static function proposal_lines(int $campaignid, int $agentid, \stdClass $proposal): array {
        global $DB;

        $data = (array) json_decode((string) $proposal->data, true);
        $refs = array_values(array_filter(array_map('strval', (array) ($data['refs'] ?? []))));
        if (!$refs) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($refs, SQL_PARAMS_NAMED);
        $params += ['campaignid' => $campaignid, 'agentid' => $agentid];
        return array_map('intval', $DB->get_fieldset_select(
            'ose_verif_line',
            'id',
            "campaignid = :campaignid AND agentid = :agentid AND replacedby = 0 AND ref $insql",
            $params
        ));
    }

    /**
     * Arbitrages déjà rendus dans la campagne pour d'autres agents, les plus récents d'abord : la
     * jurisprudence de la campagne, pour traiter de même les cas semblables.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent arbitré, exclu de la liste.
     * @param string $type Type d'arbitrage ; vide pour tous.
     * @return \stdClass[]
     */
    public static function precedents(int $campaignid, int $agentid, string $type = ''): array {
        global $DB;

        $where = 'r.campaignid = :campaignid AND r.agentid <> :agentid AND r.revoked = 0';
        $params = ['campaignid' => $campaignid, 'agentid' => $agentid];
        if ($type !== '') {
            $where .= ' AND r.type = :type';
            $params['type'] = $type;
        }
        return $DB->get_records_sql("SELECT r.id, r.type, r.ref, r.eqtd, r.reason, r.timecreated, a.lastname, a.firstname,
                                            a.status
                                       FROM {ose_arbitration} r
                                       JOIN {ose_agent} a ON a.id = r.agentid
                                      WHERE $where
                                   ORDER BY r.timecreated DESC, r.id DESC", $params, 0, self::PRECEDENTS);
    }

    /**
     * Aides figées avec un arbitrage : ce que le validateur avait sous les yeux quand il a décidé.
     *
     * @param \stdClass $tools Outils de la vérification.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return array situation, hints, proposals, configversion.
     */
    public static function snapshot(\stdClass $tools, \stdClass $campaign, \stdClass $agent): array {
        $proposals = [];
        foreach (self::proposals((int) $campaign->id, (int) $agent->id) as $proposal) {
            $proposals[] = ['kind' => (string) $proposal->kind, 'summary' => $proposal->summary,
                'state' => (string) $proposal->state,
                'value' => $proposal->value !== null ? verification_view::number($proposal->value) : '',
                'reason' => (string) $proposal->reason];
        }
        return [
            'situation' => self::situation($campaign, $agent),
            'hints' => self::hints($tools, $campaign, $agent),
            'proposals' => $proposals,
            'configversion' => (string) config_manager::current_version((int) $campaign->id),
        ];
    }

    /**
     * Jour d'un horodatage, dans le fuseau du site : les dates d'absence sont des jours.
     *
     * @param int $time Horodatage.
     * @return string AAAA-MM-JJ.
     */
    private static function day(int $time): string {
        return (new \DateTime('@' . $time))->setTimezone(\core_date::get_server_timezone_object())->format('Y-m-d');
    }
}
