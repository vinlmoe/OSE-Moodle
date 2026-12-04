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
 * Contrat de l'interpréteur de formules du paramétrage.
 *
 * Le paramétrage, son banc d'essai et, plus tard, le moteur de calcul ne connaissent que ces
 * trois opérations. L'implémentation peut s'enrichir (agrégats, calcul décimal exact) sans que
 * ses appelants changent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface evaluator {
    /**
     * Analyse une formule sans l'exécuter : syntaxe, fonctions, identifiants et tables connus.
     *
     * @param string $formula Formule.
     * @param string[] $identifiers Identifiants permis (variables, champs, attributs, indicateurs).
     * @param int[] $tables Tables permises : identifiant => nombre de clés.
     * @return validation Erreurs relevées et références faites.
     */
    public function validate(string $formula, array $identifiers, array $tables): validation;

    /**
     * Calcule une formule.
     *
     * @param string $formula Formule.
     * @param scope $scope Valeurs et tables disponibles.
     * @return mixed Nombre, chaîne, booléen, ou nul si le résultat est vide.
     * @throws formula_exception Si la formule est fautive ou non calculable.
     */
    public function evaluate(string $formula, scope $scope);

    /**
     * Calcule une formule et rend, avec le résultat, le détail du calcul. Ne lève jamais
     * d'exception : une formule non calculable donne une trace qui dit pourquoi.
     *
     * @param string $formula Formule.
     * @param scope $scope Valeurs et tables disponibles.
     * @return trace
     */
    public function trace(string $formula, scope $scope): trace;
}
