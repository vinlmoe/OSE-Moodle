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
 * Nœud de l'arbre d'une formule.
 *
 * Types : number (value : decimal), string (value), bool (value), name (name), negate et not
 * (operand), binary, compare et logic (op, left, right), call (name, args).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class node {
    /** @var string Type du nœud. */
    public $type;

    /** @var mixed Valeur d'une constante. */
    public $value = null;

    /** @var string Identifiant ou nom de fonction. */
    public $name = '';

    /** @var string Opérateur. */
    public $op = '';

    /** @var node|null Opérande de gauche. */
    public $left = null;

    /** @var node|null Opérande de droite. */
    public $right = null;

    /** @var node|null Opérande d'un opérateur unaire. */
    public $operand = null;

    /** @var node[] Arguments d'un appel. */
    public $args = [];

    /** @var int Position dans la formule, à partir de 1. */
    public $pos = 0;

    /**
     * Constructeur.
     *
     * @param string $type Type.
     * @param int $pos Position.
     * @param array $properties Propriétés.
     */
    public function __construct(string $type, int $pos, array $properties = []) {
        $this->type = $type;
        $this->pos = $pos;
        foreach ($properties as $name => $value) {
            $this->$name = $value;
        }
    }

    /**
     * Le nœud est-il une chaîne écrite dans la formule ?
     *
     * @return bool
     */
    public function is_string_literal(): bool {
        return $this->type === 'string';
    }
}
