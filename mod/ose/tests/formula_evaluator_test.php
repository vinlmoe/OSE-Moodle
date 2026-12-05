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

namespace mod_ose;

use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\calc\formula_exception;
use mod_ose\local\calc\scope;

/**
 * Tests de l'interpréteur de formules du paramétrage.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\calc\formula_evaluator
 * @covers    \mod_ose\local\calc\scope
 * @covers    \mod_ose\local\calc\formula_exception
 */
final class formula_evaluator_test extends \advanced_testcase {
    /**
     * Valeurs et tables d'exemple.
     *
     * @return scope
     */
    private function scope(): scope {
        return new scope(
            ['heures' => 4, 'coef' => 1.5, 'statut' => 'EC', 'instance' => 'Conseil', 'actif' => true, 'vide' => null],
            [
                'base' => ['id' => 'base', 'keys' => ['statut'],
                    'rows' => [['keys' => ['EC'], 'value' => 100], ['keys' => ['*'], 'value' => 50]]],
                'diviseur' => ['id' => 'diviseur', 'keys' => ['statut', 'instance'],
                    'rows' => [['keys' => ['EC', 'Conseil'], 'value' => 3], ['keys' => ['EC', '*'], 'value' => 6]]],
            ]
        );
    }

    /**
     * Calculs corrects.
     *
     * @dataProvider evaluate_provider
     * @param string $formula Formule.
     * @param mixed $expected Résultat attendu.
     */
    public function test_evaluate(string $formula, $expected): void {
        $value = (new formula_evaluator())->evaluate($formula, $this->scope());
        if (is_float($expected) || is_int($expected)) {
            // Un résultat décimal est rendu à quatre décimales.
            $this->assertEqualsWithDelta($expected, $value, 0.00005);
        } else {
            $this->assertSame($expected, $value);
        }
    }

    /**
     * Formules et résultats.
     *
     * @return array
     */
    public static function evaluate_provider(): array {
        return [
            'priorité des opérateurs' => ['1 + 2 * 3', 7],
            'parenthèses' => ['(1 + 2) * 3', 9],
            'virgule décimale' => ['1,5 * 2', 3],
            'point décimal' => ['1.5 * 2', 3],
            'moins unaire' => ['-heures + 10', 6],
            'signes typographiques' => ['heures × 3 ÷ 2 − 1', 5],
            'identifiant sans casse' => ['HEURES * Coef', 6],
            'comparaison' => ['heures >= 4', true],
            'différent' => ['statut <> "PRAG"', true],
            'logique' => ['actif ET NON (heures > 10) OU FAUX', true],
            'si' => ['SI(statut = "EC"; heures * coef; 0)', 6],
            'min max' => ['MIN(heures; 3) + MAX(1; 2; heures)', 7],
            'abs' => ['ABS(2 - heures)', 2],
            'arrondi' => ['ARRONDI(10 / 3; 2)', 3.33],
            'plafond' => ['PLAFOND(heures * 10; 25)', 25],
            'vide' => ['VIDE(vide)', true],
            'dans' => ['DANS(statut; "PRAG"; "EC")', true],
            'table à une clé' => ['TABLE(base; statut)', 100],
            'table, ligne générique' => ['TABLE(base; "AUTRE")', 50],
            'table à deux clés' => ['heures / TABLE(diviseur; statut; instance)', 4 / 3],
            'table, joker en seconde clé' => ['TABLE(diviseur; statut; "Autre")', 6],
            'table, valeur par défaut' => ['TABLE(diviseur; "PRAG"; "Conseil"; 9)', 9],
            'chaîne' => ['"a"', 'a'],
        ];
    }

    /**
     * Formules fautives : chacune est refusée pour la bonne raison.
     *
     * @dataProvider error_provider
     * @param string $formula Formule.
     * @param string $errorkey Erreur attendue.
     */
    public function test_errors(string $formula, string $errorkey): void {
        try {
            (new formula_evaluator())->evaluate($formula, $this->scope());
            $this->fail('La formule aurait dû être refusée : ' . $formula);
        } catch (formula_exception $exception) {
            $this->assertSame($errorkey, $exception->errorkey);
            $this->assertNotEmpty($exception->get_message());
        }
    }

    /**
     * Formules fautives.
     *
     * @return array
     */
    public static function error_provider(): array {
        return [
            'vide' => ['   ', 'empty'],
            'trop longue' => [str_repeat('1+', 1500) . '1', 'toolong'],
            'caractère inconnu' => ['heures # 2', 'unknownchar'],
            'guillemet ouvert' => ['"abc', 'unclosedstring'],
            'incomplète' => ['heures +', 'incomplete'],
            'parenthèse manquante' => ['(heures + 1', 'expected'],
            'reste inattendu' => ['heures 2', 'unexpected'],
            'fonction inconnue' => ['MOYENNE(1; 2)', 'unknownfunction'],
            'identifiant sans valeur' => ['heures * inconnu', 'missingvalues'],
            'table inconnue' => ['TABLE(absente; statut)', 'unknowntable'],
            'nombre de clés' => ['TABLE(diviseur; statut)', 'tablekeycount'],
            'clé absente' => ['TABLE(diviseur; "PRAG"; "Conseil")', 'tablekeynotfound'],
            'arguments' => ['SI(actif; 1)', 'argcount'],
            'division par zéro' => ['heures / (4 - heures)', 'divisionbyzero'],
            'non numérique' => ['statut * 2', 'notanumber'],
            'valeur manquante' => ['vide * 2', 'missingvalues'],
        ];
    }

    /**
     * Un texte n'est jamais exécuté comme du code.
     */
    public function test_no_code_execution(): void {
        $this->expectException(formula_exception::class);
        (new formula_evaluator())->evaluate('phpinfo()', $this->scope());
    }

    /**
     * La validation signale la syntaxe, les identifiants et les tables, et rend les références.
     */
    public function test_validate(): void {
        $evaluator = new formula_evaluator();

        $valid = $evaluator->validate(
            'SI(statut = "EC"; heures * coef; TABLE(base; statut))',
            ['statut', 'heures', 'coef'],
            ['base' => 1]
        );
        $this->assertTrue($valid->is_valid());
        $this->assertEqualsCanonicalizing(['statut', 'heures', 'coef'], $valid->references);
        $this->assertSame(['base'], $valid->tables);

        $unknown = $evaluator->validate('heures * inconnu', ['heures'], []);
        $this->assertFalse($unknown->is_valid());
        $this->assertStringContainsString('inconnu', implode(' ', $unknown->messages()));

        $this->assertFalse($evaluator->validate('heures +', ['heures'], [])->is_valid());
        $this->assertFalse($evaluator->validate('TABLE(base; statut; heures; 1)', ['statut', 'heures'], ['base' => 1])->is_valid());
        $this->assertFalse($evaluator->validate('TABLE(absente; statut)', ['statut'], ['base' => 1])->is_valid());
    }

    /**
     * La trace donne le résultat et le détail, et ne lève jamais d'exception.
     */
    public function test_trace(): void {
        $evaluator = new formula_evaluator();

        $trace = $evaluator->trace('heures * coef / TABLE(diviseur; statut; instance)', $this->scope());
        $this->assertNull($trace->error);
        $this->assertEqualsWithDelta(2, $trace->value, 0.000001);
        $this->assertEquals(['heures' => 4, 'coef' => 1.5, 'statut' => 'EC', 'instance' => 'Conseil'], $trace->substitutions);
        $this->assertCount(1, $trace->lookups);

        $failed = $evaluator->trace('heures / 0', $this->scope());
        $this->assertNull($failed->value);
        $this->assertNotEmpty($failed->error);

        $missing = $evaluator->trace('vide + 1', $this->scope());
        $this->assertSame(['vide'], $missing->missing);
        $this->assertNotEmpty($missing->error);
    }
}
