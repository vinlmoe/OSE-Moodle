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

namespace mod_ose\local\calc;

/**
 * Ordre de calcul d'indicateurs qui se lisent les uns les autres : chacun après ceux qu'il lit,
 * et sinon dans l'ordre du paramétrage. Classe pure.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class order {
    /**
     * Range des indicateurs.
     *
     * @param string[] $ids Indicateurs, dans l'ordre du paramétrage.
     * @param array $reads Indicateur => indicateurs qu'il lit.
     * @return string[] Ordre de calcul.
     * @throws formula_exception Référence circulaire : le sujet nomme le cycle.
     */
    public static function sort(array $ids, array $reads): array {
        $sorted = [];
        $state = [];
        $visit = function (string $id, array $path) use (&$visit, &$sorted, &$state, $reads, $ids): void {
            if (($state[$id] ?? '') === 'done') {
                return;
            }
            if (($state[$id] ?? '') === 'active') {
                $cycle = array_slice($path, (int) array_search($id, $path, true));
                throw new formula_exception('circular', implode(' → ', array_merge($cycle, [$id])));
            }
            $state[$id] = 'active';
            foreach ($reads[$id] ?? [] as $next) {
                if (in_array($next, $ids, true)) {
                    $visit($next, array_merge($path, [$id]));
                }
            }
            $state[$id] = 'done';
            $sorted[] = $id;
        };
        foreach ($ids as $id) {
            $visit($id, []);
        }
        return $sorted;
    }
}
