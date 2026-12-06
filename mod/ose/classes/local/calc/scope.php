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
 * Ce qu'une formule peut lire : des valeurs nommées, des tables de correspondance, des listes de
 * valeurs et, pour les agrégats, les lignes d'un agent.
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

    /** @var array Identifiant de liste => valeurs. */
    private $lists = [];

    /** @var line_source|null Lignes de l'agent, pour les agrégats. */
    private $lines = null;

    /**
     * Constructeur.
     *
     * @param array $values Identifiant => valeur.
     * @param array $tables Tables, telles que le paramétrage les décrit.
     * @param array $lists Identifiant de liste => valeurs.
     * @param line_source|null $lines Lignes de l'agent ; sans elles, un agrégat ne voit aucune ligne.
     */
    public function __construct(array $values = [], array $tables = [], array $lists = [], ?line_source $lines = null) {
        foreach ($values as $name => $value) {
            $this->values[mb_strtolower((string) $name)] = $value;
        }
        foreach ($tables as $name => $table) {
            $this->tables[mb_strtolower((string) $name)] = $table;
        }
        foreach ($lists as $name => $list) {
            $this->lists[mb_strtolower((string) $name)] = array_values((array) $list);
        }
        $this->lines = $lines;
    }

    /**
     * Valeurs d'une liste.
     *
     * @param string $name Identifiant de liste.
     * @return array|null Nul si la liste n'existe pas.
     */
    public function list(string $name): ?array {
        return $this->lists[mb_strtolower($name)] ?? null;
    }

    /**
     * Lignes de l'agent.
     *
     * @return iterable
     */
    public function lines(): iterable {
        return $this->lines ? $this->lines->lines() : [];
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
     * ligne « sinon ». La première ligne qui convient l'emporte. Les clés se comparent sans
     * casse, sans accents ni espaces multiples : un fichier déposé écrit « AE veto » quand le
     * paramétrage dit « AE Veto », et la ligne doit être trouvée.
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
                if ($rowkey !== '*' && self::table_key($rowkey) !== self::table_key((string) $key)) {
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

    /**
     * Forme comparable d'une clé de table.
     *
     * @param string $key Clé.
     * @return string
     */
    private static function table_key(string $key): string {
        return \core_text::strtolower(\core_text::specialtoascii(trim(preg_replace('/\s+/u', ' ', $key))));
    }
}
