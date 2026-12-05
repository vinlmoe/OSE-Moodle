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
 * Analyseur syntaxique : construit l'arbre d'une formule à partir de ses jetons.
 *
 * Priorités, de la plus faible à la plus forte : OU, ET, NON, comparaison, + et -, * et /,
 * moins unaire, terme. Longueur et profondeur d'imbrication sont bornées. Classe pure.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class parser {
    /** Longueur maximale d'une formule. */
    const MAX_LENGTH = 2000;

    /** Profondeur maximale d'imbrication. */
    const MAX_DEPTH = 40;

    /** Mots réservés. */
    const KEYWORDS = ['et', 'ou', 'non', 'vrai', 'faux'];

    /** @var array Jetons. */
    private $tokens = [];

    /** @var int Jeton courant. */
    private $index = 0;

    /** @var int Profondeur courante. */
    private $depth = 0;

    /**
     * Construit l'arbre d'une formule.
     *
     * @param string $formula Formule.
     * @return node Racine.
     * @throws formula_exception Formule fautive.
     */
    public function parse(string $formula): node {
        if (trim($formula) === '') {
            throw new formula_exception('empty');
        }
        if (mb_strlen($formula) > self::MAX_LENGTH) {
            throw new formula_exception('toolong', (string) self::MAX_LENGTH);
        }
        $this->tokens = (new lexer())->tokenize($formula);
        $this->index = 0;
        $this->depth = 0;
        $tree = $this->parse_or();
        $token = $this->peek();
        if ($token['type'] !== lexer::END) {
            throw new formula_exception('unexpected', $token['text'], $token['pos']);
        }
        return $tree;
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
     * Consomme le jeton courant s'il est attendu.
     *
     * @param string $type Type.
     * @param string[] $texts Textes acceptés.
     * @return array|null Jeton consommé.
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
     * @param string $text Opérateur.
     */
    private function expect(string $text): void {
        if (!$this->accept(lexer::OP, [$text])) {
            throw new formula_exception('expected', $text, $this->peek()['pos']);
        }
    }

    /**
     * Entre dans un niveau d'imbrication.
     */
    private function enter(): void {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new formula_exception('toodeep', (string) self::MAX_DEPTH);
        }
    }

    /**
     * Disjonction.
     *
     * @return node
     */
    private function parse_or(): node {
        $this->enter();
        $node = $this->parse_and();
        while ($token = $this->accept(lexer::NAME, ['ou'])) {
            $node = new node('logic', $token['pos'], ['op' => 'ou', 'left' => $node, 'right' => $this->parse_and()]);
        }
        $this->depth--;
        return $node;
    }

    /**
     * Conjonction.
     *
     * @return node
     */
    private function parse_and(): node {
        $node = $this->parse_not();
        while ($token = $this->accept(lexer::NAME, ['et'])) {
            $node = new node('logic', $token['pos'], ['op' => 'et', 'left' => $node, 'right' => $this->parse_not()]);
        }
        return $node;
    }

    /**
     * Négation.
     *
     * @return node
     */
    private function parse_not(): node {
        if ($token = $this->accept(lexer::NAME, ['non'])) {
            $this->enter();
            $node = new node('not', $token['pos'], ['operand' => $this->parse_not()]);
            $this->depth--;
            return $node;
        }
        return $this->parse_comparison();
    }

    /**
     * Comparaison.
     *
     * @return node
     */
    private function parse_comparison(): node {
        $node = $this->parse_sum();
        if ($token = $this->accept(lexer::OP, ['=', '<>', '<', '<=', '>', '>='])) {
            $node = new node('compare', $token['pos'], ['op' => $token['text'], 'left' => $node,
                'right' => $this->parse_sum()]);
        }
        return $node;
    }

    /**
     * Somme.
     *
     * @return node
     */
    private function parse_sum(): node {
        $node = $this->parse_product();
        while ($token = $this->accept(lexer::OP, ['+', '-'])) {
            $node = new node('binary', $token['pos'], ['op' => $token['text'], 'left' => $node,
                'right' => $this->parse_product()]);
        }
        return $node;
    }

    /**
     * Produit.
     *
     * @return node
     */
    private function parse_product(): node {
        $node = $this->parse_unary();
        while ($token = $this->accept(lexer::OP, ['*', '/'])) {
            $node = new node('binary', $token['pos'], ['op' => $token['text'], 'left' => $node,
                'right' => $this->parse_unary()]);
        }
        return $node;
    }

    /**
     * Moins unaire.
     *
     * @return node
     */
    private function parse_unary(): node {
        if ($token = $this->accept(lexer::OP, ['-'])) {
            $this->enter();
            $node = new node('negate', $token['pos'], ['operand' => $this->parse_unary()]);
            $this->depth--;
            return $node;
        }
        return $this->parse_primary();
    }

    /**
     * Terme : nombre, chaîne, booléen, identifiant, appel ou parenthèse.
     *
     * @return node
     */
    private function parse_primary(): node {
        $token = $this->peek();
        $this->index++;
        switch ($token['type']) {
            case lexer::NUMBER:
                return new node('number', $token['pos'], ['value' => decimal::of($token['text'])]);
            case lexer::STRING:
                return new node('string', $token['pos'], ['value' => $token['text']]);
            case lexer::END:
                throw new formula_exception('incomplete', '', $token['pos']);
        }
        if ($token['type'] === lexer::OP && $token['text'] === '(') {
            $node = $this->parse_or();
            $this->expect(')');
            return $node;
        }
        if ($token['type'] === lexer::NAME) {
            if ($token['text'] === 'vrai' || $token['text'] === 'faux') {
                return new node('bool', $token['pos'], ['value' => $token['text'] === 'vrai']);
            }
            if (in_array($token['text'], self::KEYWORDS, true)) {
                throw new formula_exception('unexpected', mb_strtoupper($token['text']), $token['pos']);
            }
            if ($this->accept(lexer::OP, ['('])) {
                $this->enter();
                $args = [];
                if (!$this->accept(lexer::OP, [')'])) {
                    do {
                        $args[] = $this->parse_or();
                    } while ($this->accept(lexer::OP, [';']));
                    $this->expect(')');
                }
                $this->depth--;
                return new node('call', $token['pos'], ['name' => $token['text'], 'args' => $args]);
            }
            return new node('name', $token['pos'], ['name' => $token['text']]);
        }
        throw new formula_exception('unexpected', $token['text'], $token['pos']);
    }
}
