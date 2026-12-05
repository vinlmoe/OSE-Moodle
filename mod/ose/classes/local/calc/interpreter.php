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
 * Évaluateur : calcule l'arbre d'une formule et en tient la trace.
 *
 * Les nombres sont des decimal exacts. Seules les fonctions de FUNCTIONS existent ; aucune
 * fonction PHP n'est jamais appelée par son nom. Le nombre d'étapes d'un calcul est borné,
 * lignes parcourues par les agrégats comprises. Classe pure : ni base de données ni état global.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class interpreter {
    /** Fonctions : nom => [arguments au moins, arguments au plus ou nul]. */
    const FUNCTIONS = [
        'si' => [3, 3],
        'min' => [1, null],
        'max' => [1, null],
        'abs' => [1, 1],
        'arrondi' => [1, 2],
        'plafond' => [2, 2],
        'vide' => [1, 1],
        'dans' => [2, null],
        'table' => [2, null],
        'liste' => [1, 1],
        'somme' => [1, 1],
        'nombre' => [0, null],
        'somme_si' => [3, null],
    ];

    /** Fonctions qui lisent les lignes de l'agent. */
    const AGGREGATES = ['somme', 'nombre', 'somme_si'];

    /** Nombre maximal d'étapes d'un calcul. */
    const MAX_STEPS = 500000;

    /** @var trace Trace du calcul en cours. */
    private $trace;

    /** @var scope Valeurs disponibles. */
    private $scope;

    /** @var int Étapes faites. */
    private $steps = 0;

    /**
     * Calcule un arbre.
     *
     * @param node $tree Racine.
     * @param scope $scope Valeurs, tables, listes et lignes.
     * @param trace $trace Trace, complétée.
     * @return mixed decimal, chaîne, booléen ou nul.
     * @throws formula_exception Calcul impossible.
     */
    public function run(node $tree, scope $scope, trace $trace) {
        $this->trace = $trace;
        $this->scope = $scope;
        $this->steps = 0;
        $value = $this->compute($tree);
        if ($value instanceof list_value) {
            throw new formula_exception('listnotallowed', $value->id, $tree->pos);
        }
        return $value;
    }

    /**
     * Compte une étape.
     */
    private function step(): void {
        if (++$this->steps > self::MAX_STEPS) {
            throw new formula_exception('toomanysteps', (string) self::MAX_STEPS);
        }
    }

    /**
     * Calcule un nœud.
     *
     * @param node $node Nœud.
     * @param bool $quiet Vrai pour lire un identifiant vide sans le compter comme manquant.
     * @return mixed
     */
    private function compute(node $node, bool $quiet = false) {
        $this->step();
        switch ($node->type) {
            case 'number':
            case 'string':
            case 'bool':
                return $node->value;
            case 'name':
                $raw = $this->scope->value($node->name);
                $this->trace->substitutions[$node->name] = $raw;
                if ($raw === null && !$quiet) {
                    $this->trace->missing[] = $node->name;
                }
                return self::normalise($raw);
            case 'negate':
                $value = $this->number($this->compute($node->operand), $node);
                return $value === null ? null : $value->neg();
            case 'not':
                return !$this->truth($this->compute($node->operand), $node);
            case 'logic':
                $left = $this->truth($this->compute($node->left), $node);
                if ($node->op === 'et') {
                    return $left && $this->truth($this->compute($node->right), $node);
                }
                return $left || $this->truth($this->compute($node->right), $node);
            case 'compare':
                return $this->compare($node->op, $this->compute($node->left), $this->compute($node->right), $node);
            case 'binary':
                return $this->arithmetic($node);
        }
        return $this->call($node);
    }

    /**
     * Valeur lue dans le paramétrage ou une ligne, rendue au type du langage.
     *
     * @param mixed $raw Valeur.
     * @return mixed decimal pour un nombre, sinon la valeur.
     */
    public static function normalise($raw) {
        if (is_int($raw) || is_float($raw)) {
            return decimal::of($raw);
        }
        // Un texte qui s'écrit comme un nombre, avec une virgule ou un point, est un nombre.
        if (is_string($raw) && preg_match('/^\s*-?\d+(?:[.,]\d+)?\s*$/', $raw)) {
            return decimal::of(trim($raw));
        }
        return $raw === '' ? null : $raw;
    }

    /**
     * Opération arithmétique.
     *
     * @param node $node Nœud binaire.
     * @return decimal|null
     */
    private function arithmetic(node $node): ?decimal {
        $left = $this->number($this->compute($node->left), $node);
        $right = $this->number($this->compute($node->right), $node);
        if ($left === null || $right === null) {
            return null;
        }
        switch ($node->op) {
            case '+':
                return $left->add($right);
            case '-':
                return $left->sub($right);
            case '*':
                return $left->mul($right);
        }
        if ($right->is_zero()) {
            throw new formula_exception('divisionbyzero', '', $node->pos);
        }
        return $left->div($right);
    }

    /**
     * Appel de fonction.
     *
     * @param node $node Nœud d'appel.
     * @return mixed
     */
    private function call(node $node) {
        $name = $node->name;
        $args = $node->args;
        if (!isset(self::FUNCTIONS[$name])) {
            throw new formula_exception('unknownfunction', mb_strtoupper($name), $node->pos);
        }
        if (!self::arity_ok($name, count($args))) {
            throw new formula_exception('argcount', mb_strtoupper($name), $node->pos);
        }
        switch ($name) {
            case 'si':
                // Seule la branche retenue est calculée : une valeur absente de l'autre branche
                // ne rend pas le résultat incomplet.
                return $this->truth($this->compute($args[0]), $node) ? $this->compute($args[1]) : $this->compute($args[2]);
            case 'vide':
                return $this->compute($args[0], true) === null;
            case 'dans':
                $needle = $this->compute(array_shift($args));
                foreach ($args as $arg) {
                    if ($this->matches($needle, $this->compute($arg), $node)) {
                        return true;
                    }
                }
                return false;
            case 'table':
                return $this->lookup($node);
            case 'liste':
                return $this->list($node);
            case 'somme':
            case 'nombre':
            case 'somme_si':
                return $this->aggregate($node);
        }
        $values = [];
        foreach ($args as $arg) {
            $value = $this->number($this->compute($arg), $node);
            if ($value === null) {
                return null;
            }
            $values[] = $value;
        }
        switch ($name) {
            case 'min':
            case 'plafond':
                return array_reduce($values, static function (?decimal $carry, decimal $value): decimal {
                    return $carry === null || $value->cmp($carry) < 0 ? $value : $carry;
                });
            case 'max':
                return array_reduce($values, static function (?decimal $carry, decimal $value): decimal {
                    return $carry === null || $value->cmp($carry) > 0 ? $value : $carry;
                });
            case 'abs':
                return $values[0]->abs();
        }
        $places = isset($values[1]) ? (int) $values[1]->to_string(0) : 0;
        return $values[0]->round($places);
    }

    /**
     * Le nombre d'arguments convient-il à la fonction ?
     *
     * @param string $name Fonction.
     * @param int $count Arguments.
     * @return bool
     */
    public static function arity_ok(string $name, int $count): bool {
        [$min, $max] = self::FUNCTIONS[$name];
        if ($count < $min || ($max !== null && $count > $max)) {
            return false;
        }
        // Les critères vont par paires : attribut ; valeur.
        if ($name === 'nombre') {
            return $count % 2 === 0;
        }
        if ($name === 'somme_si') {
            return $count % 2 === 1;
        }
        return true;
    }

    /**
     * LISTE(identifiant).
     *
     * @param node $node Nœud d'appel.
     * @return list_value
     */
    private function list(node $node): list_value {
        $id = $this->text($this->compute($node->args[0]), $node);
        $values = $this->scope->list($id);
        if ($values === null) {
            throw new formula_exception('unknownlist', $id, $node->pos);
        }
        return new list_value($id, $values);
    }

    /**
     * SOMME(attribut), NOMBRE(attribut ; valeur ; …), SOMME_SI(attribut ; attribut ; valeur ; …).
     *
     * @param node $node Nœud d'appel.
     * @return decimal
     */
    private function aggregate(node $node): decimal {
        $args = $node->args;
        $field = $node->name === 'nombre' ? null : mb_strtolower($this->text($this->compute(array_shift($args)), $node));
        $criteria = [];
        $described = [];
        for ($i = 0; $i < count($args); $i += 2) {
            $attribute = mb_strtolower($this->text($this->compute($args[$i]), $node));
            $expected = $this->compute($args[$i + 1]);
            $criteria[] = [$attribute, $expected];
            $described[] = $attribute . ' = ' . self::describe($expected);
        }
        $total = decimal::zero();
        $count = 0;
        foreach ($this->scope->lines() as $line) {
            $this->step();
            foreach ($criteria as [$attribute, $expected]) {
                if (!$this->matches(self::normalise($line[$attribute] ?? null), $expected, $node)) {
                    continue 2;
                }
            }
            $count++;
            if ($field !== null) {
                $value = self::normalise($line[$field] ?? null);
                if ($value instanceof decimal) {
                    $total = $total->add($value);
                }
            }
        }
        $result = $field === null ? decimal::of($count) : $total;
        $this->trace->aggregates[] = ['function' => mb_strtoupper($node->name), 'field' => (string) $field,
            'criteria' => implode(' ; ', $described), 'count' => $count, 'value' => $result->stored()];
        return $result;
    }

    /**
     * Une valeur convient-elle à un critère : égalité, ou appartenance à une liste ?
     *
     * @param mixed $value Valeur.
     * @param mixed $expected Valeur attendue ou liste.
     * @param node $node Nœud, pour situer une erreur.
     * @return bool
     */
    private function matches($value, $expected, node $node): bool {
        if ($expected instanceof list_value) {
            foreach ($expected->values as $item) {
                if ($this->compare('=', $value, self::normalise($item), $node)) {
                    return true;
                }
            }
            return false;
        }
        return $this->compare('=', $value, $expected, $node);
    }

    /**
     * Écriture d'une valeur pour la trace.
     *
     * @param mixed $value Valeur.
     * @return string
     */
    private static function describe($value): string {
        if ($value instanceof list_value) {
            return 'LISTE("' . $value->id . '")';
        }
        if ($value instanceof decimal) {
            return $value->to_string();
        }
        if (is_bool($value)) {
            return $value ? 'VRAI' : 'FAUX';
        }
        return $value === null ? '∅' : '"' . $value . '"';
    }

    /**
     * Consulte une table : TABLE(nom ; clé… [; valeur par défaut]).
     *
     * @param node $node Nœud d'appel.
     * @return mixed
     */
    private function lookup(node $node) {
        $args = $node->args;
        $table = self::table_name(array_shift($args));
        if ($table === null || !$this->scope->has_table($table)) {
            throw new formula_exception('unknowntable', (string) $table, $node->pos);
        }
        $keycount = $this->scope->key_count($table);
        if (count($args) !== $keycount && count($args) !== $keycount + 1) {
            throw new formula_exception('tablekeycount', $table, $node->pos);
        }
        $default = count($args) > $keycount ? array_pop($args) : null;
        $keys = [];
        foreach ($args as $arg) {
            $key = $this->compute($arg);
            if ($key instanceof list_value) {
                throw new formula_exception('listnotallowed', $key->id, $node->pos);
            }
            $keys[] = $key instanceof decimal ? $key->to_string() : (string) $key;
        }
        [$found, $value] = $this->scope->lookup($table, $keys);
        if (!$found && $default !== null) {
            $value = $this->compute($default);
        }
        $value = $value instanceof decimal ? $value : self::normalise($value);
        $this->trace->lookups[] = ['table' => $table, 'keys' => $keys, 'found' => $found,
            'value' => $value instanceof decimal ? $value->to_float() : $value];
        if (!$found && $default === null) {
            throw new formula_exception('tablekeynotfound', $table . ' [' . implode(' ; ', $keys) . ']', $node->pos);
        }
        return $value;
    }

    /**
     * Nom de table désigné par le premier argument de TABLE : un identifiant ou une chaîne.
     *
     * @param node $node Argument.
     * @return string|null
     */
    public static function table_name(node $node): ?string {
        if ($node->type === 'name') {
            return $node->name;
        }
        if ($node->type === 'string') {
            return mb_strtolower($node->value);
        }
        return null;
    }

    /**
     * Lit une valeur comme un nombre.
     *
     * @param mixed $value Valeur.
     * @param node $node Nœud, pour situer une erreur.
     * @return decimal|null Nul si la valeur est vide.
     */
    private function number($value, node $node): ?decimal {
        if ($value === null || $value instanceof decimal) {
            return $value;
        }
        if ($value instanceof list_value) {
            throw new formula_exception('listnotallowed', $value->id, $node->pos);
        }
        $number = decimal::of($value);
        if ($number === null) {
            throw new formula_exception('notanumber', (string) $value, $node->pos);
        }
        return $number;
    }

    /**
     * Lit une valeur comme un texte.
     *
     * @param mixed $value Valeur.
     * @param node $node Nœud, pour situer une erreur.
     * @return string
     */
    private function text($value, node $node): string {
        if ($value instanceof list_value) {
            throw new formula_exception('listnotallowed', $value->id, $node->pos);
        }
        return $value instanceof decimal ? $value->to_string() : (string) $value;
    }

    /**
     * Lit une valeur comme une condition.
     *
     * @param mixed $value Valeur.
     * @param node $node Nœud, pour situer une erreur.
     * @return bool
     */
    private function truth($value, node $node): bool {
        if ($value instanceof list_value) {
            throw new formula_exception('listnotallowed', $value->id, $node->pos);
        }
        if ($value instanceof decimal) {
            return !$value->is_zero();
        }
        if (is_string($value)) {
            return $value !== '';
        }
        return (bool) $value;
    }

    /**
     * Compare deux valeurs : en nombres si les deux en sont (au dix-millième, la précision des
     * valeurs enregistrées), en texte sinon.
     *
     * @param string $op Opérateur.
     * @param mixed $left Gauche.
     * @param mixed $right Droite.
     * @param node $node Nœud, pour situer une erreur.
     * @return bool
     */
    private function compare(string $op, $left, $right, node $node): bool {
        if ($left instanceof list_value || $right instanceof list_value) {
            throw new formula_exception('listnotallowed', ($left instanceof list_value ? $left : $right)->id, $node->pos);
        }
        $numeric = ($left instanceof decimal || is_bool($left)) && ($right instanceof decimal || is_bool($right));
        if ($numeric) {
            $diff = decimal::of($left)->sub(decimal::of($right))->round(decimal::STORED)->cmp(decimal::zero());
        } else {
            $diff = strcmp(trim($this->text($left, $node)), trim($this->text($right, $node))) <=> 0;
        }
        switch ($op) {
            case '=':
                return $diff === 0;
            case '<>':
                return $diff !== 0;
            case '<':
                return $diff < 0;
            case '<=':
                return $diff <= 0;
            case '>':
                return $diff > 0;
        }
        return $diff >= 0;
    }
}
