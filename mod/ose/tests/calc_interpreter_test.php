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

use mod_ose\local\calc\analyser;
use mod_ose\local\calc\analysis_context;
use mod_ose\local\calc\array_line_source;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\calc\formula_exception;
use mod_ose\local\calc\interpreter;
use mod_ose\local\calc\line_source;
use mod_ose\local\calc\order;
use mod_ose\local\calc\parser;
use mod_ose\local\calc\scope;

/**
 * Tests de l'interpréteur indépendants de toute règle métier : les noms et valeurs sont inventés.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\calc\lexer
 * @covers    \mod_ose\local\calc\parser
 * @covers    \mod_ose\local\calc\interpreter
 * @covers    \mod_ose\local\calc\analyser
 * @covers    \mod_ose\local\calc\order
 * @covers    \mod_ose\local\calc\decimal
 * @covers    \mod_ose\local\calc\array_line_source
 */
final class calc_interpreter_test extends \advanced_testcase {
    /**
     * Rétablit le choix automatique du calcul décimal.
     */
    protected function tearDown(): void {
        decimal::$usebcmath = null;
        parent::tearDown();
    }

    /**
     * Portée d'exemple : valeurs, une table, une liste et des lignes.
     *
     * @return scope
     */
    private function scope(): scope {
        $lines = [
            ['genre' => 'A', 'poids' => '1,5', 'actif' => true],
            ['genre' => 'B', 'poids' => 2, 'actif' => true],
            ['genre' => 'A', 'poids' => 3.25, 'actif' => false],
            ['genre' => 'C', 'poids' => null, 'actif' => true],
            ['genre' => 'C', 'poids' => 4, 'actif' => true],
        ];
        return new scope(
            ['x' => 7, 'y' => '0,1', 'z' => 0, 'mot' => 'alpha', 'rien' => null, 'oui' => true, 'indicateur' => '12.5'],
            ['grille' => ['id' => 'grille', 'keys' => ['k1', 'k2'], 'rows' => [
                ['keys' => ['alpha', 'un'], 'value' => 10],
                ['keys' => ['alpha', '*'], 'value' => 20],
                ['keys' => ['*', '*'], 'value' => 30],
            ]], 'stricte' => ['id' => 'stricte', 'keys' => ['k'], 'rows' => [['keys' => ['alpha'], 'value' => 1]]]],
            ['groupe' => ['A', 'C']],
            new array_line_source($lines)
        );
    }

    /**
     * Valeur enregistrée d'une formule.
     *
     * @param string $formula Formule.
     * @return mixed Texte au dix-millième pour un nombre, sinon la valeur.
     */
    private function value(string $formula) {
        $trace = (new formula_evaluator())->trace($formula, $this->scope());
        if ($trace->error) {
            $this->fail($formula . ' : ' . $trace->error->errorkey . ' ' . $trace->error->subject);
        }
        return $trace->decimal ?? $trace->value;
    }

    /**
     * Calculs corrects : priorités, fonctions, tables, agrégats filtrés.
     *
     * @dataProvider value_provider
     * @param string $formula Formule.
     * @param mixed $expected Résultat attendu.
     */
    public function test_values(string $formula, $expected): void {
        foreach ([false, true] as $bcmath) {
            if ($bcmath && !function_exists('bcadd')) {
                continue;
            }
            decimal::$usebcmath = $bcmath;
            $this->assertSame($expected, $this->value($formula), $formula);
        }
    }

    /**
     * Formules et résultats.
     *
     * @return array
     */
    public static function value_provider(): array {
        return [
            'priorité' => ['1 + 2 * 3', '7.0000'],
            'parenthèses' => ['(1 + 2) * 3', '9.0000'],
            'moins unaire' => ['-2 * -3 - -1', '7.0000'],
            'division puis multiplication' => ['8 / 4 * 2', '4.0000'],
            'virgule décimale' => ['1,5 + 0.25', '1.7500'],
            'signes typographiques' => ['6 × 2 ÷ 4 − 1', '2.0000'],
            'décimal exact' => ['0,1 + 0,2', '0.3000'],
            'tiers' => ['1 / 3 * 3', '1.0000'],
            'arrondi au dix-millième' => ['3 / 2,1', '1.4286'],
            'variable texte décimal' => ['y * 3', '0.3000'],
            'comparaison' => ['x > 5 ET x <= 7', true],
            'différent' => ['mot <> "beta"', true],
            'NON et OU' => ['NON(oui) OU x = 7', true],
            'égalité décimale' => ['0,1 * 3 = 0,3', true],
            'SI' => ['SI(x > 10; 1; 2)', '2.0000'],
            'SI imbriqué' => ['SI(x > 10; 1; SI(x > 5; 3; 4))', '3.0000'],
            'MIN MAX' => ['MIN(4; x; 9) + MAX(1; 2)', '6.0000'],
            'ARRONDI' => ['ARRONDI(2,345; 2)', '2.3500'],
            'ARRONDI négatif' => ['ARRONDI(-2,345; 2)', '-2.3500'],
            'PLAFOND atteint' => ['PLAFOND(27; 12)', '12.0000'],
            'PLAFOND non atteint' => ['PLAFOND(6; 12)', '6.0000'],
            'VIDE' => ['SI(VIDE(rien); 0; rien)', '0.0000'],
            'DANS' => ['DANS(mot; "beta"; "alpha")', true],
            'DANS une liste' => ['DANS("C"; LISTE("groupe"))', true],
            'TABLE exacte' => ['TABLE(grille; mot; "un")', '10.0000'],
            'TABLE joker' => ['TABLE(grille; mot; "deux")', '20.0000'],
            'TABLE défaut' => ['TABLE(grille; "gamma"; "deux")', '30.0000'],
            'SOMME' => ['SOMME("poids")', '10.7500'],
            'SOMME_SI filtrée' => ['SOMME_SI("poids"; "genre"; "A")', '4.7500'],
            'SOMME_SI par liste' => ['SOMME_SI("poids"; "genre"; LISTE("groupe"); "actif"; VRAI)', '5.5000'],
            'NOMBRE' => ['NOMBRE("genre"; "C")', '2.0000'],
            'NOMBRE sans critère' => ['NOMBRE()', '5.0000'],
            'SOMME_SI' => ['SOMME_SI("poids"; "actif"; VRAI)', '7.5000'],
            'SOMME_SI deux critères' => ['SOMME_SI("poids"; "actif"; VRAI; "genre"; "C")', '4.0000'],
            'indicateur déjà calculé' => ['indicateur * 2', '25.0000'],
        ];
    }

    /**
     * Erreurs non bloquantes : la trace dit pourquoi, sans exception.
     *
     * @dataProvider error_provider
     * @param string $formula Formule.
     * @param string $key Clé d'erreur.
     * @param string $subject Sujet attendu.
     */
    public function test_errors(string $formula, string $key, string $subject): void {
        $trace = (new formula_evaluator())->trace($formula, $this->scope());
        $this->assertNotNull($trace->error, $formula);
        $this->assertSame($key, $trace->error->errorkey, $formula);
        $this->assertSame($subject, $trace->error->subject, $formula);
        $this->assertNull($trace->value);
        $this->assertNull($trace->decimal);
        $this->assertNotSame('', $trace->error->get_message());
    }

    /**
     * Formules en erreur.
     *
     * @return array
     */
    public static function error_provider(): array {
        return [
            'valeurs manquantes' => ['rien + absent * 2', 'missingvalues', 'rien, absent'],
            'clé absente sans défaut' => ['TABLE(stricte; "beta")', 'tablekeynotfound', 'stricte [beta]'],
            'division par zéro' => ['x / z', 'divisionbyzero', ''],
            'fonction inconnue' => ['MOYENNE(1; 2)', 'unknownfunction', 'MOYENNE'],
            'parenthèse' => ['(1 + 2', 'expected', ')'],
            'texte non numérique' => ['mot * 2', 'notanumber', 'alpha'],
        ];
    }

    /**
     * La position de l'erreur dans la formule est donnée, et le message la reprend.
     */
    public function test_error_position(): void {
        try {
            (new parser())->parse('1 + 2 $ 3');
            $this->fail('Caractère inattendu accepté');
        } catch (formula_exception $error) {
            $this->assertSame('unknownchar', $error->errorkey);
            $this->assertSame(7, $error->position);
            $this->assertStringContainsString('7', $error->get_message());
        }
    }

    /**
     * La trace dit tout : formule, substitutions, tables lues, agrégats, version.
     */
    public function test_trace(): void {
        $trace = (new formula_evaluator(42))->trace(
            'x * TABLE(grille; mot; "un") + SOMME_SI("poids"; "genre"; "A")',
            $this->scope()
        );
        $this->assertNull($trace->error);
        $this->assertSame('74.7500', $trace->decimal);
        $this->assertSame(42, $trace->version);
        $this->assertArrayHasKey('x', $trace->substitutions);
        $this->assertNotEmpty($trace->lookups);
        $this->assertCount(1, $trace->aggregates);
        $this->assertSame(2, $trace->aggregates[0]['count']);
        $this->assertSame('4.7500', $trace->aggregates[0]['value']);
    }

    /**
     * Aucune fonction PHP n'est accessible : une tentative d'injection est une formule invalide,
     * sans effet.
     *
     * @dataProvider injection_provider
     * @param string $formula Formule.
     */
    public function test_injection(string $formula): void {
        $before = $GLOBALS;
        ob_start();
        $trace = (new formula_evaluator())->trace($formula, $this->scope());
        $output = ob_get_clean();
        $this->assertSame('', $output);
        $this->assertNotNull($trace->error, $formula);
        $this->assertSame(array_keys($before), array_keys($GLOBALS));
    }

    /**
     * Tentatives d'injection.
     *
     * @return array
     */
    public static function injection_provider(): array {
        return [
            ['system("id")'],
            ['phpinfo()'],
            ['exec("ls") + 1'],
            ['$CFG'],
            ["\x60id\x60"],
            ['x; system("id")'],
            ['"a" . "b"'],
            ['strlen("abc")'],
            ['interpreter::run(x)'],
            ['TABLE(grille; system("id"); "un")'],
        ];
    }

    /**
     * Profondeur, longueur et nombre d'étapes sont bornés.
     */
    public function test_bounds(): void {
        $deep = str_repeat('(', parser::MAX_DEPTH + 5) . '1' . str_repeat(')', parser::MAX_DEPTH + 5);
        $trace = (new formula_evaluator())->trace($deep, $this->scope());
        $this->assertSame('toodeep', $trace->error->errorkey);

        $long = implode(' + ', array_fill(0, parser::MAX_LENGTH, '1'));
        $trace = (new formula_evaluator())->trace($long, $this->scope());
        $this->assertSame('toolong', $trace->error->errorkey);

        $lines = new class implements line_source {
            /**
             * Lignes en nombre excessif, produites à la demande.
             *
             * @return iterable
             */
            public function lines(): iterable {
                for ($i = 0; $i <= interpreter::MAX_STEPS; $i++) {
                    yield ['n' => 1];
                }
            }
        };
        $trace = (new formula_evaluator())->trace('SOMME("n")', new scope([], [], [], $lines));
        $this->assertSame('toomanysteps', $trace->error->errorkey);
    }

    /**
     * Analyse statique : identifiants inconnus, types incompatibles, agrégats interdits.
     */
    public function test_analysis(): void {
        $context = new analysis_context();
        $context->identifiers = ['x' => analyser::NUMBER, 'mot' => analyser::STRING, 'oui' => analyser::BOOL];
        $context->tables = ['grille' => ['keys' => 2, 'type' => analyser::NUMBER]];
        $context->lists = ['groupe'];
        $context->lineattributes = ['poids' => analyser::NUMBER, 'genre' => analyser::STRING];
        $evaluator = new formula_evaluator();

        $ok = $evaluator->analyse('x * TABLE(grille; mot; "un") + SOMME_SI("poids"; "genre"; LISTE("groupe"))', $context);
        $this->assertTrue($ok->is_valid(), implode(' ', $ok->messages()));
        $this->assertSame(analyser::NUMBER, $ok->type);
        $this->assertTrue($ok->aggregates);
        $this->assertSame(['x', 'mot'], array_values(array_unique($ok->references)));

        $keys = function (string $formula, ?analysis_context $other = null) use ($evaluator, $context): array {
            return array_map(static function (formula_exception $error): string {
                return $error->errorkey;
            }, $evaluator->analyse($formula, $other ?? $context)->errors);
        };
        $this->assertContains('unknownidentifier', $keys('x + inconnu'));
        $this->assertContains('typemismatch', $keys('mot * 2'));
        $this->assertContains('unknowntable', $keys('TABLE(autre; x)'));
        $this->assertContains('tablekeycount', $keys('TABLE(grille; x)'));
        $this->assertContains('unknownlist', $keys('DANS(mot; LISTE("autre"))'));
        $this->assertContains('listnotallowed', $keys('LISTE("groupe") + 1'));
        $this->assertContains('unknownlineattribute', $keys('SOMME("taille")'));
        $this->assertContains('argcount', $keys('SI(oui; 1)'));
        $noaggregate = clone $context;
        $noaggregate->aggregates = false;
        $this->assertContains('aggregatenotallowed', $keys('SOMME("poids")', $noaggregate));
    }

    /**
     * Ordre de calcul et références circulaires.
     */
    public function test_order_and_circular(): void {
        $this->assertSame(['a', 'b', 'c'], order::sort(['c', 'b', 'a'], ['c' => ['b'], 'b' => ['a']]));
        try {
            order::sort(['a', 'b', 'c'], ['a' => ['c'], 'c' => ['b'], 'b' => ['a']]);
            $this->fail('Référence circulaire acceptée');
        } catch (formula_exception $error) {
            $this->assertSame('circular', $error->errorkey);
            $this->assertSame('a → c → b → a', $error->subject);
        }
    }

    /**
     * Arithmétique décimale exacte, identique par entiers et par BCMath.
     */
    public function test_decimal(): void {
        $cases = [
            ['192', '0,8', 'mul', '153.6000'],
            ['3', '2.1', 'div', '1.4286'],
            ['0.1', '0.2', 'add', '0.3000'],
            ['1', '3', 'div', '0.3333'],
            ['-2.5', '0.00005', 'sub', '-2.5001'],
            ['123456789012.3456', '98765.4321', 'mul', '12193263112482845.4185'],
        ];
        foreach ([false, true] as $bcmath) {
            if ($bcmath && !function_exists('bcadd')) {
                continue;
            }
            decimal::$usebcmath = $bcmath;
            foreach ($cases as [$a, $b, $op, $expected]) {
                $this->assertSame($expected, decimal::of($a)->$op(decimal::of($b))->stored(), "$a $op $b");
            }
            $this->assertSame('0.0001', decimal::of('0.00005')->stored());
            $this->assertSame('-0.0001', decimal::of('-0.00005')->stored());
            $this->assertNull(decimal::of('abc'));
            $this->assertSame(0, decimal::of('1,50')->cmp(decimal::of(1.5)));
        }
        $this->expectException(\DivisionByZeroError::class);
        decimal::of(1)->div(decimal::zero());
    }

    /**
     * Les classes de l'interpréteur sont pures : ni base de données, ni globales de Moodle, ni
     * exécution dynamique de code.
     */
    public function test_pure_classes(): void {
        global $CFG;

        $classes = ['lexer', 'parser', 'node', 'interpreter', 'analyser', 'analysis_context', 'order', 'decimal', 'trace',
            'list_value', 'line_source', 'array_line_source', 'line_attributes', 'scope', 'validation', 'formula_exception'];
        foreach ($classes as $class) {
            $code = '';
            $path = $CFG->dirroot . '/mod/ose/classes/local/calc/' . $class . '.php';
            foreach (token_get_all(file_get_contents($path)) as $token) {
                if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $code .= is_array($token) ? $token[1] : $token;
                }
            }
            $this->assertDoesNotMatchRegularExpression('/\bglobal\s+\$|\$(DB|CFG|USER|PAGE|OUTPUT|SESSION)\b/', $code, $class);
            $dynamic = '/\b(eval|call_user_func\w*|create_function|assert)\s*\(|\$\$/';
            $this->assertDoesNotMatchRegularExpression($dynamic, $code, $class);
        }
    }

    /**
     * L'affichage arrondit par une seule fonction.
     */
    public function test_format(): void {
        $separator = get_string('decsep', 'langconfig');
        $this->assertSame('1' . $separator . '43', decimal::format('1.4286'));
        $this->assertSame('6', decimal::format(decimal::of('6.0000')));
        $this->assertSame('0' . $separator . '7875', decimal::format('0.7875', 4));
        $this->assertSame('', decimal::format(null));
    }
}
