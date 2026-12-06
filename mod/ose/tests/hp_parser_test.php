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

use mod_ose\local\connector\hp_parser;

/**
 * Lecture des durées et des périodes de l'extraction d'emploi du temps.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\connector\hp_parser
 */
final class hp_parser_test extends \advanced_testcase {
    /**
     * Durées.
     *
     * @return array
     */
    public static function duration_provider(): array {
        return [
            '1h30' => ['1h30', 1.5],
            '2h' => ['2h', 2.0],
            '2h00' => ['2h00', 2.0],
            '0h45' => ['0h45', 0.75],
            'majuscule et espaces' => [' 1 H 15 ', 1.25],
            'deux-points' => ['1:30', 1.5],
            'minutes' => ['90 min', 1.5],
            'virgule' => ['1,5', 1.5],
            'point' => ['3.25', 3.25],
            'vide' => ['', null],
            'texte' => ['matin', null],
        ];
    }

    /**
     * Conversion des durées.
     *
     * @dataProvider duration_provider
     * @param string $text Cellule.
     * @param float|null $expected Heures.
     */
    public function test_duration(string $text, ?float $expected): void {
        $this->assertSame($expected, hp_parser::duration($text));
    }

    /**
     * Périodes.
     *
     * @return array
     */
    public static function dates_provider(): array {
        return [
            'date simple abrégée' => ['12 sept. 2025', ['2025-09-12']],
            'date simple en toutes lettres' => ['12 septembre 2025', ['2025-09-12']],
            'date simple avec le jour de la semaine' => ['ven. 12 sept. 2025', ['2025-09-12']],
            'premier du mois' => ['1er déc. 2025', ['2025-12-01']],
            'mois accentués' => ['3 févr. 2026', ['2026-02-03']],
            'août' => ['28 août 2026', ['2026-08-28']],
            'date chiffrée' => ['12/09/2025', ['2025-09-12']],
            'date ISO' => ['2025-09-12', ['2025-09-12']],
            'numéro de série' => ['45912', ['2025-09-12']],
            'numéro de série avec heure' => ['45912,5', ['2025-09-12']],
            'plage' => ['12 sept. au 3 oct. 2025', ['2025-09-12', '2025-09-19', '2025-09-26', '2025-10-03']],
            'plage introduite par du' => ['du 12 sept. au 26 sept. 2025', ['2025-09-12', '2025-09-19', '2025-09-26']],
            'plage dont la fin ne tombe pas sur une séance' => ['12 sept. au 30 sept. 2025', ['2025-09-12', '2025-09-19',
                '2025-09-26']],
            'plage sur deux années civiles' => ['12 déc. au 9 janv. 2026', ['2025-12-12', '2025-12-19', '2025-12-26',
                '2026-01-02', '2026-01-09']],
            'plage avec les deux années' => ['19 déc. 2025 au 2 janv. 2026', ['2025-12-19', '2025-12-26', '2026-01-02']],
            'plages multiples' => ['12 sept. au 19 sept. 2025 - 7 nov. au 21 nov. 2025', ['2025-09-12', '2025-09-19',
                '2025-11-07', '2025-11-14', '2025-11-21']],
            'plage et date simple' => ['12 sept. au 19 sept. 2025 - 5 déc. 2025', ['2025-09-12', '2025-09-19', '2025-12-05']],
            // Recette 2025-2026 : Hyperplanning n'écrit pas le mois du début d'une plage dans un même mois.
            'plage dans un même mois' => ['01 au 08 oct. 2025', ['2025-10-01', '2025-10-08']],
            'date simple puis plage dans un même mois' => ['03 déc. 2025 - 07 au 21 janv. 2026', ['2025-12-03', '2026-01-07',
                '2026-01-14', '2026-01-21']],
            'plage dans un même mois à l\'envers' => ['20 au 08 oct. 2025', []],
            'vide' => ['', []],
            'illisible' => ['semaine 37', []],
            'mois inconnu' => ['12 brumaire 2025', []],
            'jour impossible' => ['31 sept. 2025', []],
            'sans année' => ['12 sept.', []],
            'plage à l\'envers' => ['12 oct. 2025 au 3 sept. 2025', []],
            'une plage illisible invalide la cellule' => ['12 sept. au 19 sept. 2025 - bientôt', []],
        ];
    }

    /**
     * Développement des périodes : une séance tous les sept jours, du début à la fin.
     *
     * @dataProvider dates_provider
     * @param string $text Cellule.
     * @param string[] $expected Jours.
     */
    public function test_dates(string $text, array $expected): void {
        $this->assertSame($expected, hp_parser::dates($text));
    }

    /**
     * Un créneau n'est exploitable que s'il porte une heure.
     */
    public function test_has_time(): void {
        $this->assertTrue(hp_parser::has_time('lundi 08h00'));
        $this->assertTrue(hp_parser::has_time('14:30'));
        $this->assertTrue(hp_parser::has_time('mardi 9h'));
        $this->assertFalse(hp_parser::has_time('mardi'));
        $this->assertFalse(hp_parser::has_time(''));
    }
}
