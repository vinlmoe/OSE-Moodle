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
 * Analyse statique d'une formule : fonctions et nombre d'arguments, identifiants, tables et
 * listes connus, attributs de ligne des agrégats, types compatibles. Classe pure.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analyser {
    /** Nombre. */
    const NUMBER = 'number';

    /** Texte. */
    const STRING = 'string';

    /** Booléen. */
    const BOOL = 'bool';

    /** Liste de valeurs. */
    const LIST = 'list';

    /** Type inconnu : tout est permis. */
    const ANY = 'any';

    /** @var analysis_context Contexte. */
    private $context;

    /** @var validation Résultat. */
    private $validation;

    /**
     * Analyse un arbre.
     *
     * @param node $tree Racine.
     * @param analysis_context $context Ce que la formule peut lire.
     * @param validation $validation Résultat, complété.
     */
    public function analyse(node $tree, analysis_context $context, validation $validation): void {
        $this->context = $context;
        $this->validation = $validation;
        $validation->type = $this->type($tree);
        if ($validation->type === self::LIST) {
            $this->error('listnotallowed', 'LISTE', $tree->pos);
        }
        $validation->references = array_values(array_unique($validation->references));
        $validation->tables = array_values(array_unique($validation->tables));
    }

    /**
     * Ajoute une erreur.
     *
     * @param string $key Clé.
     * @param string $subject Élément en cause.
     * @param int $pos Position.
     */
    private function error(string $key, string $subject, int $pos): void {
        $this->validation->errors[] = new formula_exception($key, $subject, $pos);
    }

    /**
     * Le type peut-il servir de nombre ?
     *
     * @param string $type Type.
     * @return bool
     */
    private static function numeric(string $type): bool {
        return in_array($type, [self::NUMBER, self::BOOL, self::ANY], true);
    }

    /**
     * Exige un opérande numérique.
     *
     * @param node $operand Opérande.
     * @param string $type Son type.
     * @param node $at Opération.
     */
    private function require_number(node $operand, string $type, node $at): void {
        if ($type === self::LIST) {
            $this->error('listnotallowed', 'LISTE', $operand->pos ?: $at->pos);
        } else if (!self::numeric($type)) {
            $this->error('typemismatch', self::subject($operand), $operand->pos ?: $at->pos);
        }
    }

    /**
     * Ce qu'un nœud désigne, pour un message.
     *
     * @param node $node Nœud.
     * @return string
     */
    private static function subject(node $node): string {
        switch ($node->type) {
            case 'name':
                return $node->name;
            case 'string':
                return '"' . $node->value . '"';
            case 'call':
                return mb_strtoupper($node->name);
        }
        return $node->op !== '' ? $node->op : $node->type;
    }

    /**
     * Type d'un nœud, en relevant les erreurs.
     *
     * @param node $node Nœud.
     * @return string
     */
    private function type(node $node): string {
        switch ($node->type) {
            case 'number':
                return self::NUMBER;
            case 'string':
                return self::STRING;
            case 'bool':
                return self::BOOL;
            case 'name':
                $this->validation->references[] = $node->name;
                if (!array_key_exists($node->name, $this->context->identifiers)) {
                    $this->error('unknownidentifier', $node->name, $node->pos);
                    return self::ANY;
                }
                return $this->context->identifiers[$node->name];
            case 'negate':
                $this->require_number($node->operand, $this->type($node->operand), $node);
                return self::NUMBER;
            case 'binary':
                $this->require_number($node->left, $this->type($node->left), $node);
                $this->require_number($node->right, $this->type($node->right), $node);
                return self::NUMBER;
            case 'not':
                $this->no_list($node->operand, $this->type($node->operand));
                return self::BOOL;
            case 'logic':
                $this->no_list($node->left, $this->type($node->left));
                $this->no_list($node->right, $this->type($node->right));
                return self::BOOL;
            case 'compare':
                $left = $this->type($node->left);
                $right = $this->type($node->right);
                $this->no_list($node->left, $left);
                $this->no_list($node->right, $right);
                $this->comparable($node->left, $left, $node->right, $right, $node);
                return self::BOOL;
        }
        return $this->call($node);
    }

    /**
     * Refuse une liste là où une valeur est attendue.
     *
     * @param node $node Nœud.
     * @param string $type Son type.
     */
    private function no_list(node $node, string $type): void {
        if ($type === self::LIST) {
            $this->error('listnotallowed', 'LISTE', $node->pos);
        }
    }

    /**
     * Contrôle qu'un nombre n'est pas comparé à un texte écrit dans la formule ou lu d'un champ texte.
     *
     * @param node $left Gauche.
     * @param string $lefttype Type.
     * @param node $right Droite.
     * @param string $righttype Type.
     * @param node $at Comparaison.
     */
    private function comparable(node $left, string $lefttype, node $right, string $righttype, node $at): void {
        $pair = [$lefttype, $righttype];
        if (in_array(self::NUMBER, $pair, true) && in_array(self::STRING, $pair, true)) {
            $text = $lefttype === self::STRING ? $left : $right;
            // Un texte écrit dans la formule et qui est un nombre (« "4" ») reste comparable.
            if (!($text->type === 'string' && is_numeric(str_replace(',', '.', $text->value)))) {
                $this->error('typemismatch', self::subject($text), $text->pos ?: $at->pos);
            }
        }
    }

    /**
     * Type d'un appel de fonction.
     *
     * @param node $node Nœud d'appel.
     * @return string
     */
    private function call(node $node): string {
        $name = $node->name;
        if (!isset(interpreter::FUNCTIONS[$name])) {
            $this->error('unknownfunction', mb_strtoupper($name), $node->pos);
            return self::ANY;
        }
        if (!interpreter::arity_ok($name, count($node->args))) {
            $this->error('argcount', mb_strtoupper($name), $node->pos);
            return self::ANY;
        }
        $args = $node->args;
        switch ($name) {
            case 'si':
                $this->no_list($args[0], $this->type($args[0]));
                $then = $this->type($args[1]);
                $else = $this->type($args[2]);
                $this->no_list($args[1], $then);
                $this->no_list($args[2], $else);
                if ($then === $else) {
                    return $then;
                }
                return self::ANY;
            case 'vide':
                $this->no_list($args[0], $this->type($args[0]));
                return self::BOOL;
            case 'dans':
                $needle = array_shift($args);
                $this->no_list($needle, $this->type($needle));
                foreach ($args as $arg) {
                    $this->type($arg);
                }
                return self::BOOL;
            case 'table':
                return $this->table($node);
            case 'liste':
                $arg = $args[0];
                if ($arg->type !== 'string') {
                    $this->error('unknownlist', self::subject($arg), $arg->pos ?: $node->pos);
                } else if ($this->context->lists !== null && !in_array($arg->value, $this->context->lists, true)) {
                    $this->error('unknownlist', $arg->value, $arg->pos);
                }
                return self::LIST;
            case 'somme':
            case 'nombre':
            case 'somme_si':
                return $this->aggregate($node);
        }
        foreach ($args as $arg) {
            $this->require_number($arg, $this->type($arg), $node);
        }
        return self::NUMBER;
    }

    /**
     * Type d'une consultation de table.
     *
     * @param node $node Nœud d'appel.
     * @return string
     */
    private function table(node $node): string {
        $args = $node->args;
        $table = interpreter::table_name(array_shift($args));
        if ($table === null || !isset($this->context->tables[$table])) {
            $this->error('unknowntable', (string) $table, $node->pos);
            return self::ANY;
        }
        $this->validation->tables[] = $table;
        $keycount = $this->context->tables[$table]['keys'];
        if (count($args) !== $keycount && count($args) !== $keycount + 1) {
            $this->error('tablekeycount', $table, $node->pos);
        }
        foreach ($args as $arg) {
            $this->no_list($arg, $this->type($arg));
        }
        return $this->context->tables[$table]['type'];
    }

    /**
     * Type d'un agrégat : attributs écrits en toutes lettres et connus.
     *
     * @param node $node Nœud d'appel.
     * @return string
     */
    private function aggregate(node $node): string {
        $this->validation->aggregates = true;
        if (!$this->context->aggregates) {
            $this->error('aggregatenotallowed', mb_strtoupper($node->name), $node->pos);
            return self::NUMBER;
        }
        $args = $node->args;
        if ($node->name !== 'nombre') {
            $type = $this->attribute(array_shift($args), $node);
            if ($type === self::STRING || $type === self::BOOL) {
                $this->error('typemismatch', self::subject($node->args[0]), $node->args[0]->pos);
            }
        }
        for ($i = 0; $i < count($args); $i += 2) {
            $attribute = $this->attribute($args[$i], $node);
            $value = $this->type($args[$i + 1]);
            if ($value !== self::LIST) {
                $this->comparable($args[$i], $attribute, $args[$i + 1], $value, $node);
            }
        }
        return self::NUMBER;
    }

    /**
     * Attribut de ligne nommé dans un agrégat.
     *
     * @param node $arg Argument.
     * @param node $at Agrégat.
     * @return string Type de l'attribut.
     */
    private function attribute(node $arg, node $at): string {
        if ($arg->type !== 'string') {
            $this->error('unknownlineattribute', self::subject($arg), $arg->pos ?: $at->pos);
            return self::ANY;
        }
        $name = mb_strtolower($arg->value);
        if ($this->context->lineattributes === null) {
            return self::ANY;
        }
        if (!array_key_exists($name, $this->context->lineattributes)) {
            $this->error('unknownlineattribute', $arg->value, $arg->pos);
            return self::ANY;
        }
        return $this->context->lineattributes[$name];
    }
}
