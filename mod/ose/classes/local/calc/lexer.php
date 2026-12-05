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
 * Analyseur lexical du langage de formules : découpe une formule en jetons.
 *
 * Nombres (virgule ou point décimal), chaînes entre guillemets, noms (lettres, chiffres,
 * soulignés ; sans casse), opérateurs + - * / et leurs signes typographiques × ÷ −,
 * comparaisons, parenthèses et point-virgule. Classe pure : ni base de données ni état global.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lexer {
    /** Jeton nombre. */
    const NUMBER = 'number';

    /** Jeton chaîne. */
    const STRING = 'string';

    /** Jeton nom : identifiant, fonction ou mot réservé. */
    const NAME = 'name';

    /** Jeton opérateur ou ponctuation. */
    const OP = 'op';

    /** Fin de la formule. */
    const END = 'end';

    /** Signes typographiques acceptés. */
    const ALIASES = ['×' => '*', '÷' => '/', '−' => '-'];

    /** Opérateurs d'un caractère. */
    const OPERATORS = ['+', '-', '*', '/', '(', ')', ';', '=', '<', '>'];

    /** Opérateurs de deux caractères. */
    const PAIRS = ['<=', '>=', '<>'];

    /**
     * Découpe une formule.
     *
     * @param string $formula Formule.
     * @return array Jetons : ['type' => …, 'text' => …, 'pos' => position à partir de 1].
     * @throws formula_exception Caractère inconnu ou chaîne non fermée.
     */
    public function tokenize(string $formula): array {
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
                $decimal = $i + 1 < $count && ($chars[$i] === ',' || $chars[$i] === '.');
                if ($decimal && preg_match('/[0-9]/', $chars[$i + 1])) {
                    $text .= '.';
                    $i++;
                    while ($i < $count && preg_match('/[0-9]/', $chars[$i])) {
                        $text .= $chars[$i++];
                    }
                }
                $tokens[] = ['type' => self::NUMBER, 'text' => $text, 'pos' => $pos];
                continue;
            }
            if (preg_match('/[\p{L}_]/u', $char)) {
                $text = '';
                while ($i < $count && preg_match('/[\p{L}\p{N}_]/u', $chars[$i])) {
                    $text .= $chars[$i++];
                }
                $tokens[] = ['type' => self::NAME, 'text' => mb_strtolower($text), 'pos' => $pos];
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
                $tokens[] = ['type' => self::STRING, 'text' => $text, 'pos' => $pos];
                continue;
            }
            $pair = $char . ($chars[$i + 1] ?? '');
            if (in_array($pair, self::PAIRS, true)) {
                $tokens[] = ['type' => self::OP, 'text' => $pair, 'pos' => $pos];
                $i += 2;
                continue;
            }
            $char = self::ALIASES[$char] ?? $char;
            if (in_array($char, self::OPERATORS, true)) {
                $tokens[] = ['type' => self::OP, 'text' => $char, 'pos' => $pos];
                $i++;
                continue;
            }
            throw new formula_exception('unknownchar', $char, $pos);
        }
        $tokens[] = ['type' => self::END, 'text' => '', 'pos' => $count + 1];
        return $tokens;
    }
}
