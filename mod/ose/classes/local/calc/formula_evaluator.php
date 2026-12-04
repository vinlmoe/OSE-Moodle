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
 * Interpréteur de formules : analyseur lexical, analyseur syntaxique et évaluateur.
 *
 * Il ne contient aucune règle métier et n'appelle jamais de fonction PHP nommée par la formule :
 * seules les fonctions de sa propre liste existent. Longueur et profondeur sont bornées.
 *
 * Langage : nombres (virgule ou point), chaînes entre guillemets, + − × ÷, parenthèses,
 * comparaisons, ET / OU / NON, VRAI / FAUX, et les fonctions SI, MIN, MAX, ABS, ARRONDI, PLAFOND,
 * VIDE, DANS et TABLE. Les arguments se séparent par un point-virgule.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_evaluator implements evaluator {
    /** Longueur maximale d'une formule. */
    const MAX_LENGTH = 2000;

    /** Profondeur maximale d'imbrication. */
    const MAX_DEPTH = 40;

    /** Fonctions du langage : nom => [nombre minimal d'arguments, nombre maximal ou nul]. */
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
    ];

    /** Mots réservés. */
    const KEYWORDS = ['et', 'ou', 'non', 'vrai', 'faux'];

    /** @var array Jetons de la formule en cours d'analyse. */
    private $tokens = [];

    /** @var int Indice du jeton courant. */
    private $index = 0;

    /** @var int Profondeur d'imbrication courante. */
    private $depth = 0;

    /** @var trace|null Trace du calcul en cours. */
    private $trace = null;

    /**
     * Liste des fonctions du langage, pour l'aide à la saisie.
     *
     * @return string[] Noms en majuscules.
     */
    public static function function_names(): array {
        return array_map('mb_strtoupper', array_keys(self::FUNCTIONS));
    }

    #[\Override]
    public function validate(string $formula, array $identifiers, array $tables): validation {
        $validation = new validation();
        try {
            $tree = $this->parse($formula);
        } catch (formula_exception $error) {
            $validation->errors[] = $error;
            return $validation;
        }
        $identifiers = array_map('mb_strtolower', $identifiers);
        $knowntables = [];
        foreach ($tables as $name => $keycount) {
            $knowntables[mb_strtolower((string) $name)] = (int) $keycount;
        }
        $this->check($tree, $identifiers, $knowntables, $validation);
        $validation->references = array_values(array_unique($validation->references));
        $validation->tables = array_values(array_unique($validation->tables));
        return $validation;
    }

    #[\Override]
    public function evaluate(string $formula, scope $scope) {
        $trace = $this->trace($formula, $scope);
        if ($trace->error) {
            throw $trace->error;
        }
        return $trace->value;
    }

    #[\Override]
    public function trace(string $formula, scope $scope): trace {
        $trace = new trace();
        $trace->formula = $formula;
        $this->trace = $trace;
        try {
            $value = $this->compute($this->parse($formula), $scope);
            if ($value === null && $trace->missing) {
                // Un résultat vide parce qu'une valeur manque n'est pas un résultat : la ligne
                // est incomplète, et on dit ce qui manque.
                throw new formula_exception('missingvalues', implode(', ', array_unique($trace->missing)));
            }
            $trace->value = is_float($value) ? round($value, 4) : $value;
        } catch (formula_exception $error) {
            $trace->error = $error;
        }
        $this->trace = null;
        return $trace;
    }

    /**
     * Transforme une formule en arbre.
     *
     * @param string $formula Formule.
     * @return array Nœud racine.
     */
    private function parse(string $formula): array {
        if (trim($formula) === '') {
            throw new formula_exception('empty');
        }
        if (mb_strlen($formula) > self::MAX_LENGTH) {
            throw new formula_exception('toolong', (string) self::MAX_LENGTH);
        }
        $this->tokens = $this->tokenize($formula);
        $this->index = 0;
        $this->depth = 0;
        $tree = $this->parse_or();
        $token = $this->peek();
        if ($token['type'] !== 'end') {
            throw new formula_exception('unexpected', $token['text'], $token['pos']);
        }
        return $tree;
    }

    /**
     * Découpe une formule en jetons.
     *
     * @param string $formula Formule.
     * @return array Jetons : ['type', 'text', 'pos'].
     */
    private function tokenize(string $formula): array {
        $tokens = [];
        $chars = preg_split('//u', $formula, -1, PREG_SPLIT_NO_EMPTY);
        $count = count($chars);
        $i = 0;
        while ($i < $count) {
            $char = $chars[$i];
            $pos = $i + 1;
            if (preg_match('/\s/u', $char)) {
                $i++;
                continue;
            }
            if (preg_match('/[0-9]/', $char)) {
                $text = '';
                while ($i < $count && preg_match('/[0-9]/', $chars[$i])) {
                    $text .= $chars[$i++];
                }
                if ($i + 1 < $count && ($chars[$i] === ',' || $chars[$i] === '.') && preg_match('/[0-9]/', $chars[$i + 1])) {
                    $text .= '.';
                    $i++;
                    while ($i < $count && preg_match('/[0-9]/', $chars[$i])) {
                        $text .= $chars[$i++];
                    }
                }
                $tokens[] = ['type' => 'number', 'text' => $text, 'pos' => $pos];
                continue;
            }
            if (preg_match('/[\p{L}_]/u', $char)) {
                $text = '';
                while ($i < $count && preg_match('/[\p{L}\p{N}_]/u', $chars[$i])) {
                    $text .= $chars[$i++];
                }
                $tokens[] = ['type' => 'name', 'text' => mb_strtolower($text), 'pos' => $pos];
                continue;
            }
            if ($char === '"') {
                $text = '';
                $i++;
                while ($i < $count && $chars[$i] !== '"') {
                    $text .= $chars[$i++];
                }
                if ($i >= $count) {
                    throw new formula_exception('unclosedstring', '', $pos);
                }
                $i++;
                $tokens[] = ['type' => 'string', 'text' => $text, 'pos' => $pos];
                continue;
            }
            $pair = $char . ($chars[$i + 1] ?? '');
            if (in_array($pair, ['<=', '>=', '<>'], true)) {
                $tokens[] = ['type' => 'op', 'text' => $pair, 'pos' => $pos];
                $i += 2;
                continue;
            }
            $aliases = ['×' => '*', '÷' => '/', '−' => '-'];
            $char = $aliases[$char] ?? $char;
            if (in_array($char, ['+', '-', '*', '/', '(', ')', ';', '=', '<', '>'], true)) {
                $tokens[] = ['type' => 'op', 'text' => $char, 'pos' => $pos];
                $i++;
                continue;
            }
            throw new formula_exception('unknownchar', $char, $pos);
        }
        $tokens[] = ['type' => 'end', 'text' => '', 'pos' => $count + 1];
        return $tokens;
    }

    /**
     * Jeton courant.
     *
     * @return array
     */
    private function peek(): array {
        return $this->tokens[$this->index];
    }

    /**
     * Consomme le jeton courant s'il est l'opérateur ou le mot attendu.
     *
     * @param string $type Type de jeton.
     * @param string[] $texts Textes acceptés.
     * @return array|null Le jeton consommé, ou nul.
     */
    private function accept(string $type, array $texts): ?array {
        $token = $this->peek();
        if ($token['type'] === $type && in_array($token['text'], $texts, true)) {
            $this->index++;
            return $token;
        }
        return null;
    }

    /**
     * Exige un opérateur.
     *
     * @param string $text Opérateur attendu.
     */
    private function expect(string $text): void {
        if (!$this->accept('op', [$text])) {
            $token = $this->peek();
            throw new formula_exception('expected', $text, $token['pos']);
        }
    }

    /**
     * Analyse une disjonction.
     *
     * @return array Nœud.
     */
    private function parse_or(): array {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new formula_exception('toodeep', (string) self::MAX_DEPTH);
        }
        $node = $this->parse_and();
        while ($this->accept('name', ['ou'])) {
            $node = ['type' => 'logic', 'op' => 'ou', 'left' => $node, 'right' => $this->parse_and()];
        }
        $this->depth--;
        return $node;
    }

    /**
     * Analyse une conjonction.
     *
     * @return array Nœud.
     */
    private function parse_and(): array {
        $node = $this->parse_not();
        while ($this->accept('name', ['et'])) {
            $node = ['type' => 'logic', 'op' => 'et', 'left' => $node, 'right' => $this->parse_not()];
        }
        return $node;
    }

    /**
     * Analyse une négation.
     *
     * @return array Nœud.
     */
    private function parse_not(): array {
        if ($this->accept('name', ['non'])) {
            if (++$this->depth > self::MAX_DEPTH) {
                throw new formula_exception('toodeep', (string) self::MAX_DEPTH);
            }
            $node = ['type' => 'not', 'operand' => $this->parse_not()];
            $this->depth--;
            return $node;
        }
        return $this->parse_comparison();
    }

    /**
     * Analyse une comparaison.
     *
     * @return array Nœud.
     */
    private function parse_comparison(): array {
        $node = $this->parse_sum();
        $token = $this->accept('op', ['=', '<>', '<', '<=', '>', '>=']);
        if ($token) {
            $node = ['type' => 'compare', 'op' => $token['text'], 'left' => $node, 'right' => $this->parse_sum()];
        }
        return $node;
    }

    /**
     * Analyse une somme.
     *
     * @return array Nœud.
     */
    private function parse_sum(): array {
        $node = $this->parse_product();
        while ($token = $this->accept('op', ['+', '-'])) {
            $node = ['type' => 'binary', 'op' => $token['text'], 'left' => $node, 'right' => $this->parse_product()];
        }
        return $node;
    }

    /**
     * Analyse un produit.
     *
     * @return array Nœud.
     */
    private function parse_product(): array {
        $node = $this->parse_unary();
        while ($token = $this->accept('op', ['*', '/'])) {
            $node = ['type' => 'binary', 'op' => $token['text'], 'left' => $node, 'right' => $this->parse_unary(),
                'pos' => $token['pos']];
        }
        return $node;
    }

    /**
     * Analyse un moins unaire.
     *
     * @return array Nœud.
     */
    private function parse_unary(): array {
        if ($this->accept('op', ['-'])) {
            if (++$this->depth > self::MAX_DEPTH) {
                throw new formula_exception('toodeep', (string) self::MAX_DEPTH);
            }
            $node = ['type' => 'negate', 'operand' => $this->parse_unary()];
            $this->depth--;
            return $node;
        }
        return $this->parse_primary();
    }

    /**
     * Analyse un terme : nombre, chaîne, identifiant, appel de fonction ou parenthèse.
     *
     * @return array Nœud.
     */
    private function parse_primary(): array {
        $token = $this->peek();
        $this->index++;
        if ($token['type'] === 'number') {
            return ['type' => 'number', 'value' => (float) $token['text']];
        }
        if ($token['type'] === 'string') {
            return ['type' => 'string', 'value' => $token['text']];
        }
        if ($token['type'] === 'op' && $token['text'] === '(') {
            $node = $this->parse_or();
            $this->expect(')');
            return $node;
        }
        if ($token['type'] === 'name') {
            if ($token['text'] === 'vrai' || $token['text'] === 'faux') {
                return ['type' => 'bool', 'value' => $token['text'] === 'vrai'];
            }
            if (in_array($token['text'], self::KEYWORDS, true)) {
                throw new formula_exception('unexpected', mb_strtoupper($token['text']), $token['pos']);
            }
            if ($this->accept('op', ['('])) {
                $args = [];
                if (!$this->accept('op', [')'])) {
                    do {
                        $args[] = $this->parse_or();
                    } while ($this->accept('op', [';']));
                    $this->expect(')');
                }
                return ['type' => 'call', 'name' => $token['text'], 'args' => $args, 'pos' => $token['pos']];
            }
            return ['type' => 'name', 'name' => $token['text'], 'pos' => $token['pos']];
        }
        if ($token['type'] === 'end') {
            throw new formula_exception('incomplete', '', $token['pos']);
        }
        throw new formula_exception('unexpected', $token['text'], $token['pos']);
    }

    /**
     * Contrôle un arbre : fonctions, nombre d'arguments, identifiants et tables connus.
     *
     * @param array $node Nœud.
     * @param string[] $identifiers Identifiants permis.
     * @param int[] $tables Tables permises : identifiant => nombre de clés.
     * @param validation $validation Résultat, complété.
     */
    private function check(array $node, array $identifiers, array $tables, validation $validation): void {
        switch ($node['type']) {
            case 'name':
                $validation->references[] = $node['name'];
                if (!in_array($node['name'], $identifiers, true)) {
                    $validation->errors[] = new formula_exception('unknownidentifier', $node['name'], $node['pos']);
                }
                return;
            case 'call':
                $name = $node['name'];
                if (!isset(self::FUNCTIONS[$name])) {
                    $validation->errors[] = new formula_exception('unknownfunction', mb_strtoupper($name), $node['pos']);
                    return;
                }
                [$min, $max] = self::FUNCTIONS[$name];
                $count = count($node['args']);
                if ($count < $min || ($max !== null && $count > $max)) {
                    $validation->errors[] = new formula_exception('argcount', mb_strtoupper($name), $node['pos']);
                    return;
                }
                $args = $node['args'];
                if ($name === 'table') {
                    $table = $this->table_name(array_shift($args));
                    if ($table === null || !isset($tables[$table])) {
                        $validation->errors[] = new formula_exception('unknowntable', (string) $table, $node['pos']);
                        return;
                    }
                    $validation->tables[] = $table;
                    $keys = count($args);
                    if ($keys !== $tables[$table] && $keys !== $tables[$table] + 1) {
                        $validation->errors[] = new formula_exception('tablekeycount', $table, $node['pos']);
                    }
                }
                foreach ($args as $arg) {
                    $this->check($arg, $identifiers, $tables, $validation);
                }
                return;
            case 'binary':
            case 'compare':
            case 'logic':
                $this->check($node['left'], $identifiers, $tables, $validation);
                $this->check($node['right'], $identifiers, $tables, $validation);
                return;
            case 'negate':
            case 'not':
                $this->check($node['operand'], $identifiers, $tables, $validation);
                return;
        }
    }

    /**
     * Nom de table désigné par le premier argument de TABLE : un identifiant ou une chaîne.
     *
     * @param array $node Nœud de l'argument.
     * @return string|null
     */
    private function table_name(array $node): ?string {
        if ($node['type'] === 'name') {
            return $node['name'];
        }
        if ($node['type'] === 'string') {
            return mb_strtolower($node['value']);
        }
        return null;
    }

    /**
     * Calcule un nœud.
     *
     * @param array $node Nœud.
     * @param scope $scope Valeurs et tables.
     * @param bool $quiet Vrai pour lire un identifiant sans le compter parmi les valeurs manquantes.
     * @return mixed
     */
    private function compute(array $node, scope $scope, bool $quiet = false) {
        switch ($node['type']) {
            case 'number':
            case 'string':
            case 'bool':
                return $node['value'];
            case 'name':
                $value = $scope->value($node['name']);
                $this->trace->substitutions[$node['name']] = $value;
                if ($value === null && !$quiet) {
                    $this->trace->missing[] = $node['name'];
                }
                return is_numeric($value) ? (float) $value : $value;
            case 'negate':
                $value = $this->number($this->compute($node['operand'], $scope));
                return $value === null ? null : -$value;
            case 'not':
                return !$this->truth($this->compute($node['operand'], $scope));
            case 'logic':
                $left = $this->truth($this->compute($node['left'], $scope));
                if ($node['op'] === 'et') {
                    return $left && $this->truth($this->compute($node['right'], $scope));
                }
                return $left || $this->truth($this->compute($node['right'], $scope));
            case 'compare':
                return $this->compare($node['op'], $this->compute($node['left'], $scope), $this->compute($node['right'], $scope));
            case 'binary':
                $left = $this->number($this->compute($node['left'], $scope));
                $right = $this->number($this->compute($node['right'], $scope));
                if ($left === null || $right === null) {
                    return null;
                }
                switch ($node['op']) {
                    case '+':
                        return $left + $right;
                    case '-':
                        return $left - $right;
                    case '*':
                        return $left * $right;
                }
                if ($right == 0) {
                    throw new formula_exception('divisionbyzero', '', $node['pos'] ?? 0);
                }
                return $left / $right;
        }
        return $this->call($node, $scope);
    }

    /**
     * Calcule un appel de fonction.
     *
     * @param array $node Nœud d'appel.
     * @param scope $scope Valeurs et tables.
     * @return mixed
     */
    private function call(array $node, scope $scope) {
        $name = $node['name'];
        $args = $node['args'];
        if (!isset(self::FUNCTIONS[$name])) {
            throw new formula_exception('unknownfunction', mb_strtoupper($name), $node['pos']);
        }
        [$min, $max] = self::FUNCTIONS[$name];
        if (count($args) < $min || ($max !== null && count($args) > $max)) {
            throw new formula_exception('argcount', mb_strtoupper($name), $node['pos']);
        }
        switch ($name) {
            case 'si':
                // Seule la branche retenue est calculée : une valeur absente de l'autre branche
                // ne rend pas la ligne incomplète.
                return $this->truth($this->compute($args[0], $scope))
                    ? $this->compute($args[1], $scope) : $this->compute($args[2], $scope);
            case 'vide':
                return $this->compute($args[0], $scope, true) === null;
            case 'dans':
                $needle = $this->compute(array_shift($args), $scope);
                foreach ($args as $arg) {
                    if ($this->compare('=', $needle, $this->compute($arg, $scope))) {
                        return true;
                    }
                }
                return false;
            case 'table':
                return $this->lookup($node, $scope);
        }
        $values = [];
        foreach ($args as $arg) {
            $value = $this->number($this->compute($arg, $scope));
            if ($value === null) {
                return null;
            }
            $values[] = $value;
        }
        switch ($name) {
            case 'min':
            case 'plafond':
                return min($values);
            case 'max':
                return max($values);
            case 'abs':
                return abs($values[0]);
        }
        return round($values[0], (int) ($values[1] ?? 0));
    }

    /**
     * Consulte une table : TABLE(nom; clé…[; valeur par défaut]).
     *
     * @param array $node Nœud d'appel.
     * @param scope $scope Valeurs et tables.
     * @return mixed
     */
    private function lookup(array $node, scope $scope) {
        $args = $node['args'];
        $table = $this->table_name(array_shift($args));
        if ($table === null || !$scope->has_table($table)) {
            throw new formula_exception('unknowntable', (string) $table, $node['pos']);
        }
        $keycount = $scope->key_count($table);
        if (count($args) !== $keycount && count($args) !== $keycount + 1) {
            throw new formula_exception('tablekeycount', $table, $node['pos']);
        }
        $default = count($args) > $keycount ? array_pop($args) : null;
        $keys = [];
        foreach ($args as $arg) {
            $key = $this->compute($arg, $scope);
            $keys[] = is_float($key) ? rtrim(rtrim(sprintf('%.4F', $key), '0'), '.') : (string) $key;
        }
        [$found, $value] = $scope->lookup($table, $keys);
        if (!$found && $default !== null) {
            $value = $this->compute($default, $scope);
        }
        $this->trace->lookups[] = ['table' => $table, 'keys' => $keys, 'found' => $found, 'value' => $value];
        if (!$found && $default === null) {
            throw new formula_exception('tablekeynotfound', $table . ' [' . implode(' ; ', $keys) . ']', $node['pos']);
        }
        return is_numeric($value) ? (float) $value : $value;
    }

    /**
     * Lit une valeur comme un nombre.
     *
     * @param mixed $value Valeur.
     * @return float|null Nul si la valeur est vide.
     */
    private function number($value): ?float {
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? 1.0 : 0.0;
        }
        if (is_string($value)) {
            $text = str_replace(',', '.', trim($value));
            if (!is_numeric($text)) {
                throw new formula_exception('notanumber', $value);
            }
            return (float) $text;
        }
        return (float) $value;
    }

    /**
     * Lit une valeur comme une condition.
     *
     * @param mixed $value Valeur.
     * @return bool
     */
    private function truth($value): bool {
        if (is_string($value)) {
            return $value !== '';
        }
        return (bool) $value;
    }

    /**
     * Compare deux valeurs : en nombres si les deux en sont, en texte sinon.
     *
     * @param string $op Opérateur.
     * @param mixed $left Valeur de gauche.
     * @param mixed $right Valeur de droite.
     * @return bool
     */
    private function compare(string $op, $left, $right): bool {
        $numeric = (is_float($left) || is_int($left) || is_bool($left)) && (is_float($right) || is_int($right) || is_bool($right));
        if ($numeric) {
            // Comparaison au dix-millième : c'est la précision des valeurs stockées.
            $diff = round((float) $left - (float) $right, 4);
        } else {
            $diff = strcmp(trim((string) $left), trim((string) $right));
        }
        switch ($op) {
            case '=':
                return $diff == 0;
            case '<>':
                return $diff != 0;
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
