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

namespace mod_ose\local\connector;

use mod_ose\local\source\c3;

/**
 * Connecteur « stage » : lit dans mod_stage (StageCompagnon) les enseignants référents
 * attribués aux étudiants des activités choisies. Une ligne d'encadrement par couple
 * enseignant-étudiant, attribuée à l'agent dont le compte est celui de l'enseignant.
 *
 * Lecture seule des tables stage et stage_entry_teacher.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stage_connector extends activity_connector {
    /** Variable du paramétrage : type d'encadrement attribué. */
    const TYPE_VARIABLE = 'referent_type_encadrement';

    /**
     * Nom technique.
     *
     * @return string
     */
    public function name(): string {
        return 'stage';
    }

    /**
     * Type de source alimenté.
     *
     * @return string|null
     */
    public function source_type(): ?string {
        return c3::CODE;
    }

    /**
     * Composant lu.
     *
     * @return string
     */
    public function component(): string {
        return 'mod_stage';
    }

    /**
     * Tables lues.
     *
     * @return string[]
     */
    protected function tables(): array {
        return ['stage', 'stage_entry_teacher'];
    }

    /**
     * Couples enseignant-étudiant des activités choisies, à cet instant.
     *
     * @param \stdClass $campaign Campagne.
     * @return string
     */
    public function fetch(\stdClass $campaign): string {
        global $DB;

        if (!$this->is_configured()) {
            throw new connector_exception('moduleabsent', $this->component());
        }
        [$insql, $params] = $DB->get_in_or_equal($this->chosen($campaign), SQL_PARAMS_NAMED);
        $sql = "SELECT t.id, t.stageid, s.name AS stagename, t.studentid, t.teacherid
                  FROM {stage_entry_teacher} t
                  JOIN {stage} s ON s.id = t.stageid
                 WHERE t.stageid $insql
              ORDER BY s.name, t.stageid, t.teacherid, t.studentid";
        $records = $DB->get_records_sql($sql, $params);
        $names = self::user_names(array_merge(array_column($records, 'studentid'), array_column($records, 'teacherid')));
        $pairs = [];
        foreach ($records as $record) {
            $pairs[] = ['stageid' => (int) $record->stageid, 'stagename' => (string) $record->stagename,
                'studentid' => (int) $record->studentid, 'studentname' => $names[(int) $record->studentid] ?? '',
                'teacherid' => (int) $record->teacherid, 'teachername' => $names[(int) $record->teacherid] ?? ''];
        }
        return json_encode(['pairs' => $pairs], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Une ligne de source par couple.
     *
     * @param string $raw Réponse de fetch().
     * @param \stdClass $campaign Campagne.
     * @return array
     */
    public function map(string $raw, \stdClass $campaign): array {
        $agents = self::agents_by_user((int) $campaign->id);
        $type = self::variable($campaign, self::TYPE_VARIABLE);
        $rows = [];
        foreach (self::decode($raw, 'pairs') as $pair) {
            $agent = $agents[(int) ($pair['teacherid'] ?? 0)] ?? null;
            $rows[] = ['line' => count($rows) + 1, 'sheet' => '', 'data' => [
                'supervisiontype' => $type,
                'student' => (string) ($pair['studentname'] ?? ''),
                'title' => (string) ($pair['stagename'] ?? ''),
                'agentid' => $agent ? (string) $agent->id : '',
                'agentname' => (string) ($pair['teachername'] ?? ''),
                'teacherid' => (string) (int) ($pair['teacherid'] ?? 0),
            ]];
        }
        return $rows;
    }

    /**
     * Instantané des référents : remplace le précédent de la campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $raw Réponse de fetch().
     * @param int $time Date de l'instantané.
     * @return array
     */
    public function snapshot(\stdClass $campaign, string $raw, int $time): array {
        global $DB;

        $agents = self::agents_by_user((int) $campaign->id);
        $DB->delete_records('ose_referent', ['campaignid' => $campaign->id]);
        $count = 0;
        $unmatched = [];
        foreach (self::decode($raw, 'pairs') as $pair) {
            $agent = $agents[(int) $pair['teacherid']] ?? null;
            $DB->insert_record('ose_referent', (object) ['campaignid' => $campaign->id, 'stageid' => (int) $pair['stageid'],
                'stagename' => \core_text::substr((string) $pair['stagename'], 0, 255), 'studentid' => (int) $pair['studentid'],
                'studentname' => \core_text::substr((string) $pair['studentname'], 0, 255),
                'teacherid' => (int) $pair['teacherid'],
                'teachername' => \core_text::substr((string) $pair['teachername'], 0, 255),
                'agentid' => $agent ? (int) $agent->id : null, 'timesnapshot' => $time]);
            $count++;
            if (!$agent) {
                $unmatched[(int) $pair['teacherid']] = true;
            }
        }
        \mod_ose\event\referents_snapshot_saved::create([
            'objectid' => $campaign->id,
            'context' => \mod_ose\local\campaign_manager::context((int) $campaign->oseid),
            'other' => ['label' => $campaign->label, 'count' => $count, 'unmatched' => count($unmatched)],
        ])->trigger();
        return ['count' => $count, 'unmatched' => count($unmatched), 'ignored' => 0];
    }
}
