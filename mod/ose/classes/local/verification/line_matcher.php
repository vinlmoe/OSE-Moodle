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

/**
 * Appariement des lignes déclarées et des lignes initiales d'un agent. Chaque ligne déclarée porte
 * l'identifiant de sa ligne initiale ; à défaut (déclaration importée sans identifiants), une clé
 * de secours par rubrique (champs nommés par le paramétrage) les rapproche, par rang si la clé
 * n'est pas unique, avec un drapeau « appariement incertain ».
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_matcher {
    /**
     * Apparie.
     *
     * @param array[] $declared Lignes déclarées : id, initialid, rubric, data.
     * @param array[] $initial Lignes initiales : id, rubric, data.
     * @param callable $keyfields fonction(string $rubric): string[] — champs de la clé de secours.
     * @return array[] Paires [declared|null, initial|null, uncertain (bool)], dans l'ordre des
     *      lignes déclarées puis des lignes initiales restées seules.
     */
    public static function pair(array $declared, array $initial, callable $keyfields): array {
        $byid = [];
        foreach ($initial as $line) {
            $byid[(int) $line['id']] = $line;
        }
        $pairs = [];
        $unpaired = [];
        foreach ($declared as $index => $line) {
            $initialid = (int) ($line['initialid'] ?? 0);
            if ($initialid && isset($byid[$initialid])) {
                $pairs[$index] = [$line, $byid[$initialid], false];
                unset($byid[$initialid]);
            } else {
                $unpaired[$index] = $line;
            }
        }

        // Clé de secours : rubrique + champs de la clé, sur les seules lignes restées seules.
        $key = static function (array $line) use ($keyfields): string {
            $parts = [$line['rubric']];
            foreach ($keyfields((string) $line['rubric']) as $field) {
                $parts[] = \core_text::strtolower(trim((string) ($line['data'][$field] ?? '')));
            }
            return implode("\x1f", $parts);
        };
        $declaredbykey = [];
        foreach ($unpaired as $index => $line) {
            $declaredbykey[$key($line)][] = $index;
        }
        $initialbykey = [];
        foreach ($byid as $id => $line) {
            $initialbykey[$key($line)][] = $id;
        }
        foreach ($declaredbykey as $k => $indexes) {
            $ids = $initialbykey[$k] ?? [];
            $uncertain = count($indexes) > 1 || count($ids) > 1;
            foreach ($indexes as $rank => $index) {
                if (isset($ids[$rank])) {
                    $pairs[$index] = [$unpaired[$index], $byid[$ids[$rank]], $uncertain];
                    unset($byid[$ids[$rank]]);
                } else {
                    $pairs[$index] = [$unpaired[$index], null, false];
                }
            }
        }
        ksort($pairs);
        $result = array_values($pairs);
        foreach ($byid as $line) {
            $result[] = [null, $line, false];
        }
        return $result;
    }
}
