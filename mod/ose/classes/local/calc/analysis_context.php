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
 * Ce qu'une formule a le droit de lire, pour son analyse avant enregistrement.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analysis_context {
    /** @var array Identifiant => type (analyser::NUMBER, STRING, BOOL ou ANY). */
    public $identifiers = [];

    /** @var array Table => ['keys' => nombre de clés, 'type' => type des valeurs]. */
    public $tables = [];

    /** @var string[]|null Listes connues ; nul pour ne pas les contrôler. */
    public $lists = null;

    /** @var bool Les agrégats sont-ils permis ? */
    public $aggregates = true;

    /** @var array|null Attributs de ligne lisibles par un agrégat (identifiant => type) ; nul pour ne pas les contrôler. */
    public $lineattributes = null;

    /**
     * Contexte sans type : chaque identifiant peut tout contenir.
     *
     * @param string[] $identifiers Identifiants.
     * @param int[] $tables Table => nombre de clés.
     * @return self
     */
    public static function untyped(array $identifiers, array $tables): self {
        $context = new self();
        foreach ($identifiers as $name) {
            $context->identifiers[mb_strtolower((string) $name)] = analyser::ANY;
        }
        foreach ($tables as $name => $keys) {
            $context->tables[mb_strtolower((string) $name)] = ['keys' => (int) $keys, 'type' => analyser::ANY];
        }
        return $context;
    }
}
