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
 * Ce qu'une formule peut lire : des valeurs nommées et des tables de correspondance.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope {
    /** @var array Identifiant => valeur (nombre, chaîne, booléen ou nul). */
    private $values = [];

    /** @var array Identifiant de table => ['keys' => string[], 'rows' => [['keys' => string[], 'value' => mixed]]]. */
    private $tables = [];

    /**
     * Constructeur.
     *
     * @param array $values Identifiant => valeur.
     * @param array $tables Tables, telles que le paramétrage les décrit.
     */
    public function __construct(array $values = [], array $tables = []) {
        foreach ($values as $name => $value) {
            $this->values[mb_strtolower((string) $name)] = $value;
        }
        foreach ($tables as $name => $table) {
            $this->tables[mb_strtolower((string) $name)] = $table;
        }
    }

    /**
     * Valeur d'un identifiant.
     *
     * @param string $name Identifiant.
     * @return mixed Nul si l'identifiant est absent ou vide.
     */
    public function value(string $name) {
        $value = $this->values[$name] ?? null;
        return $value === '' ? null : $value;
    }

    /**
     * Dit si une table existe.
     *
     * @param string $name Identifiant de table.
     * @return bool
     */
    public function has_table(string $name): bool {
        return isset($this->tables[$name]);
    }

    /**
     * Nombre de clés d'une table.
     *
     * @param string $name Identifiant de table.
     * @return int
     */
    public function key_count(string $name): int {
        return count($this->tables[$name]['keys'] ?? []);
    }

    /**
     * Cherche une ligne de table. Une clé « * » dans la table convient à toute valeur : c'est la
     * ligne « sinon ». La première ligne qui convient l'emporte.
     *
     * @param string $name Identifiant de table.
     * @param array $keys Clés cherchées.
     * @return array [trouvée, valeur].
     */
    public function lookup(string $name, array $keys): array {
        foreach ($this->tables[$name]['rows'] ?? [] as $row) {
            $match = true;
            foreach ($keys as $index => $key) {
                $rowkey = trim((string) ($row['keys'][$index] ?? ''));
                if ($rowkey !== '*' && $rowkey !== trim((string) $key)) {
                    $match = false;
                    break;
                }
            }
            if ($match) {
                $value = $row['value'] ?? null;
                return [true, $value === '' ? null : $value];
            }
        }
        return [false, null];
    }
}
