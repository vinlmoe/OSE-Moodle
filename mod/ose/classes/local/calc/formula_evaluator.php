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
 * Interpréteur de formules du paramétrage : assemble l'analyseur lexical (lexer), l'analyseur
 * syntaxique (parser), l'analyse statique (analyser) et l'évaluateur (interpreter).
 *
 * Il ne contient aucune règle métier et n'appelle jamais de fonction PHP nommée par la formule :
 * seules les fonctions de interpreter::FUNCTIONS existent. Longueur, profondeur et nombre
 * d'étapes sont bornés. Les nombres sont des décimaux exacts (decimal) ; le résultat est arrondi
 * au dix-millième.
 *
 * Langage : nombres (virgule ou point), chaînes entre guillemets, + − × ÷, parenthèses,
 * comparaisons, ET / OU / NON, VRAI / FAUX, et les fonctions SI, MIN, MAX, ABS, ARRONDI,
 * PLAFOND, VIDE, DANS, TABLE, LISTE, SOMME, NOMBRE et SOMME_SI. Les arguments se séparent par un
 * point-virgule.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_evaluator implements evaluator {
    /** @var node[] Arbres déjà construits, par formule : une même formule sert à des milliers de lignes. */
    private $trees = [];

    /** @var int|null Version du paramétrage, portée dans chaque trace. */
    private $version;

    /**
     * Constructeur.
     *
     * @param int|null $version Version du paramétrage dont les formules sont calculées.
     */
    public function __construct(?int $version = null) {
        $this->version = $version;
    }

    /**
     * Liste des fonctions du langage, pour l'aide à la saisie.
     *
     * @return string[] Noms en majuscules.
     */
    public static function function_names(): array {
        return array_map('mb_strtoupper', array_keys(interpreter::FUNCTIONS));
    }

    /**
     * Arbre d'une formule.
     *
     * @param string $formula Formule.
     * @return node
     */
    private function tree(string $formula): node {
        if (!isset($this->trees[$formula])) {
            if (count($this->trees) > 500) {
                $this->trees = [];
            }
            $this->trees[$formula] = (new parser())->parse($formula);
        }
        return $this->trees[$formula];
    }

    #[\Override]
    public function validate(string $formula, array $identifiers, array $tables): validation {
        return $this->analyse($formula, analysis_context::untyped($identifiers, $tables));
    }

    /**
     * Analyse une formule avec les types de ce qu'elle lit.
     *
     * @param string $formula Formule.
     * @param analysis_context $context Identifiants, tables, listes et attributs de ligne permis.
     * @return validation
     */
    public function analyse(string $formula, analysis_context $context): validation {
        $validation = new validation();
        try {
            $tree = $this->tree($formula);
        } catch (formula_exception $error) {
            $validation->errors[] = $error;
            return $validation;
        }
        (new analyser())->analyse($tree, $context, $validation);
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
        $trace->version = $this->version;
        try {
            $value = (new interpreter())->run($this->tree($formula), $scope, $trace);
            if ($value === null && $trace->missing) {
                // Un résultat vide parce qu'une valeur manque n'est pas un résultat : on dit ce
                // qui manque, et la ligne est incomplète.
                throw new formula_exception('missingvalues', implode(', ', array_unique($trace->missing)));
            }
            if ($value instanceof decimal) {
                $trace->exact = $value;
                $trace->decimal = $value->stored();
                $trace->value = $value->to_float();
            } else {
                $trace->value = $value;
            }
        } catch (formula_exception $error) {
            $trace->error = $error;
            $trace->value = null;
            $trace->decimal = null;
            $trace->exact = null;
        }
        return $trace;
    }
}
