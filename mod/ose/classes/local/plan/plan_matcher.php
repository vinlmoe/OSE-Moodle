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

namespace mod_ose\local\plan;

use mod_ose\local\declaration\line_rules;
use mod_ose\local\prefill\line_builder;

/**
 * Appariement des lignes du prévisionnel amont avec les lignes préremplies des sources : même
 * agent, même rubrique, et chaque champ d'identification renseigné au prévisionnel égal, à la
 * casse et aux accents près.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_matcher {
    /** @var line_rules Règles. */
    private $rules;

    /** @var array Rubrique => champs d'identification. */
    private $idfields = [];

    /**
     * Appariement d'une campagne.
     *
     * @param line_rules $rules Règles.
     */
    public function __construct(line_rules $rules) {
        $this->rules = $rules;
    }

    /**
     * Champs d'identification d'une rubrique : texte ou liste, hors commentaire.
     *
     * @param string $rubricid Rubrique.
     * @return string[]
     */
    public function idfields(string $rubricid): array {
        if (!isset($this->idfields[$rubricid])) {
            $comment = $this->rules->comment_field($rubricid);
            $this->idfields[$rubricid] = [];
            foreach (plan_manager::fields($this->rules, $rubricid) as $field) {
                if (in_array($field['type'], ['text', 'list'], true) && $field['id'] !== $comment) {
                    $this->idfields[$rubricid][] = $field['id'];
                }
            }
        }
        return $this->idfields[$rubricid];
    }

    /**
     * La ligne d'une source correspond-elle à la ligne prévue ?
     *
     * @param string $rubricid Rubrique.
     * @param array $plan Champs de la ligne prévue.
     * @param array $source Champs de la ligne de source.
     * @return bool
     */
    public function matches(string $rubricid, array $plan, array $source): bool {
        $compared = 0;
        foreach ($this->idfields($rubricid) as $fieldid) {
            $value = line_builder::normalise((string) ($plan[$fieldid] ?? ''));
            if ($value === '') {
                continue;
            }
            if ($value !== line_builder::normalise((string) ($source[$fieldid] ?? ''))) {
                return false;
            }
            $compared++;
        }
        return $compared > 0;
    }

    /**
     * Rapproche les lignes prévues d'un agent des lignes préremplies.
     *
     * @param \stdClass[] $planlines Lignes prévues retenues.
     * @param \stdClass[] $prefilled Lignes préremplies (data en JSON, rubric).
     * @return array Par ligne prévue : ['line' => ..., 'matches' => lignes préremplies].
     *     Et sous la clé « unplanned » les lignes préremplies qu'aucune ligne prévue n'apparie.
     */
    public function compare(array $planlines, array $prefilled): array {
        $decoded = [];
        foreach ($prefilled as $line) {
            $decoded[$line->id] = (array) json_decode((string) $line->data, true);
        }
        $result = ['planned' => [], 'unplanned' => []];
        $used = [];
        foreach ($planlines as $planline) {
            $data = (array) json_decode((string) $planline->data, true);
            $matches = [];
            foreach ($prefilled as $line) {
                $same = $line->rubric === $planline->rubric && (int) $line->agentid === (int) $planline->agentid;
                if ($same && $this->matches((string) $planline->rubric, $data, $decoded[$line->id])) {
                    $matches[] = $line;
                    $used[$line->id] = true;
                }
            }
            $result['planned'][] = ['line' => $planline, 'data' => $data, 'matches' => $matches];
        }
        foreach ($prefilled as $line) {
            if (!isset($used[$line->id])) {
                $result['unplanned'][] = $line;
            }
        }
        return $result;
    }

    /**
     * Somme des heures (ou du nombre) des lignes : le premier champ numérique renseigné.
     *
     * @param string $rubricid Rubrique.
     * @param array[] $datas Champs des lignes.
     * @return float|null Nul si la rubrique n'a pas de champ numérique.
     */
    public function volume(string $rubricid, array $datas): ?float {
        $numeric = null;
        foreach (plan_manager::fields($this->rules, $rubricid) as $field) {
            if ($field['type'] === 'number') {
                $numeric = $field['id'];
                break;
            }
        }
        if ($numeric === null) {
            return null;
        }
        $total = 0.0;
        foreach ($datas as $data) {
            $total += (float) str_replace(',', '.', (string) ($data[$numeric] ?? '0'));
        }
        return $total;
    }
}
