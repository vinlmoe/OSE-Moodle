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

namespace mod_ose\local\declaration;

use mod_ose\local\prefill\settings;

/**
 * Lignes de travail des déclarations (ose_line) : insertion, recalcul de l'eqTD et de l'état,
 * compteurs. Toute écriture d'une ligne passe par ici, qu'elle vienne de la publication, d'un
 * complément ou de l'agent : l'état d'une ligne est toujours celui que donnent les règles.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_store {
    /**
     * eqTD, état, signalements et « modifiée » d'une ligne, d'après ses valeurs.
     *
     * @param line_rules $rules Règles de la campagne.
     * @param \stdClass $line Ligne : rubric, origin, data, origdata, flags.
     * @param \stdClass|array $agent Agent.
     * @return array [eqtd, status, changed, flags].
     */
    public static function derive(line_rules $rules, \stdClass $line, $agent): array {
        $rubricid = (string) $line->rubric;
        $data = (array) json_decode((string) $line->data, true);
        $original = (array) json_decode((string) ($line->origdata ?? ''), true);
        $values = $rules->settings->fields($rubricid, $data) ?? $data;
        $eqtd = $rules->settings->eqtd($rubricid, $values, $agent);
        $status = $rules->settings->rubric($rubricid) ? $rules->status($rubricid, $values, $agent) : line_rules::STATUS_OK;
        $changed = line_rules::is_prefilled($line) && $rules->changed(
            $rubricid,
            $values,
            $rules->settings->fields($rubricid, $original) ?? $original
        );
        // Un eqTD saisi par l'agent (rubrique à saisie directe) reste soumis à validation.
        $flags = array_diff(array_filter(explode(',', (string) ($line->flags ?? ''))), [line_rules::FLAG_EQTD_ENTERED]);
        $rubric = $rules->settings->rubric($rubricid);
        if ($rubric && !empty($rubric['direct'])) {
            $base = (string) $rubric['base'];
            if (!line_rules::is_prefilled($line) || (string) ($values[$base] ?? '') !== (string) ($original[$base] ?? '')) {
                $flags[] = line_rules::FLAG_EQTD_ENTERED;
            }
        }
        return [$eqtd, $status, $changed ? 1 : 0, implode(',', array_values(array_unique($flags)))];
    }

    /**
     * Insère une ligne dans la déclaration d'un agent.
     *
     * @param line_rules $rules Règles de la campagne.
     * @param \stdClass $agent Agent.
     * @param array $record Champs de ose_line : rubric, ref, origin, data (texte JSON), initialid,
     *      runid, flags.
     * @param int $userid Auteur.
     * @param int $now Instant.
     * @return \stdClass La ligne.
     */
    public static function insert(line_rules $rules, \stdClass $agent, array $record, int $userid, int $now): \stdClass {
        global $DB;

        $line = (object) ($record + ['initialid' => null, 'runid' => 0, 'flags' => '']);
        $line->campaignid = $agent->campaignid;
        $line->agentid = $agent->id;
        $line->origdata = $line->data;
        [$line->eqtd, $line->status, $line->changed, $line->flags] = self::derive($rules, $line, $agent);
        $line->version = 1;
        $line->timecreated = $now;
        $line->timemodified = $now;
        $line->usermodified = $userid;
        $line->id = $DB->insert_record('ose_line', $line);
        return $line;
    }

    /**
     * Recalcule les lignes d'une campagne (après une mise à niveau ou un changement de
     * paramétrage), sans toucher à leurs valeurs ni à leur version.
     *
     * @param int $campaignid Campagne.
     * @return int Nombre de lignes dont l'eqTD ou l'état a changé.
     */
    public static function refresh_campaign(int $campaignid): int {
        global $DB;

        $rules = new line_rules(new settings($campaignid));
        $changed = 0;
        $agents = $DB->get_records('ose_agent', ['campaignid' => $campaignid]);
        $lines = $DB->get_recordset('ose_line', ['campaignid' => $campaignid], 'id ASC');
        foreach ($lines as $line) {
            if (!isset($agents[$line->agentid])) {
                continue;
            }
            if ($line->origdata === null) {
                $line->origdata = $line->data;
            }
            [$eqtd, $status, $modified, $flags] = self::derive($rules, $line, $agents[$line->agentid]);
            $sameeqtd = $eqtd === null ? $line->eqtd === null : $line->eqtd !== null && round((float) $line->eqtd, 4) == $eqtd;
            if ($sameeqtd && $status === $line->status && $modified == $line->changed && $flags === $line->flags) {
                continue;
            }
            $DB->update_record('ose_line', (object) ['id' => $line->id, 'eqtd' => $eqtd, 'status' => $status,
                'changed' => $modified, 'flags' => $flags, 'origdata' => $line->origdata]);
            $changed++;
        }
        $lines->close();
        return $changed;
    }

    /**
     * Lignes à confirmer et incomplètes d'un agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return array État => nombre (toconfirm, incomplete).
     */
    public static function counts(int $campaignid, int $agentid): array {
        $counts = [line_rules::STATUS_TOCONFIRM => 0, line_rules::STATUS_INCOMPLETE => 0];
        foreach (self::counts_by_rubric($campaignid, $agentid) as $rubric) {
            foreach ($rubric as $status => $count) {
                $counts[$status] += $count;
            }
        }
        return $counts;
    }

    /**
     * Lignes à confirmer et incomplètes d'un agent, par rubrique.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return array Rubrique => [toconfirm => n, incomplete => n].
     */
    public static function counts_by_rubric(int $campaignid, int $agentid): array {
        global $DB;

        $rows = $DB->get_recordset_sql("SELECT rubric, status, COUNT(1) AS n FROM {ose_line}
             WHERE campaignid = :campaignid AND agentid = :agentid AND status <> :ok
          GROUP BY rubric, status", ['campaignid' => $campaignid, 'agentid' => $agentid, 'ok' => line_rules::STATUS_OK]);
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->rubric] = ($counts[$row->rubric] ?? [line_rules::STATUS_TOCONFIRM => 0,
                line_rules::STATUS_INCOMPLETE => 0]);
            $counts[$row->rubric][$row->status] = (int) $row->n;
        }
        $rows->close();
        return $counts;
    }

    /**
     * Inscrit une version d'une ligne dans son historique.
     *
     * @param \stdClass|null $before Ligne avant, nul pour un ajout.
     * @param \stdClass|null $after Ligne après, nul pour une suppression.
     * @param string $action add, update ou delete.
     * @param int $userid Auteur.
     * @param int $now Instant.
     */
    public static function history(?\stdClass $before, ?\stdClass $after, string $action, int $userid, int $now): void {
        global $DB;

        $line = $after ?? $before;
        $DB->insert_record('ose_line_history', (object) ['campaignid' => $line->campaignid, 'agentid' => $line->agentid,
            'lineid' => $line->id, 'ref' => $line->ref, 'action' => $action, 'olddata' => $before->data ?? null,
            'newdata' => $after->data ?? null, 'oldeqtd' => $before->eqtd ?? null, 'neweqtd' => $after->eqtd ?? null,
            'userid' => $userid, 'timecreated' => $now]);
    }
}
