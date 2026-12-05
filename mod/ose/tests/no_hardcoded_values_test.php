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

/**
 * Vérifie qu'aucune valeur ni aucun libellé métier du paramétrage livré ne figure dans le code :
 * ils ne vivent que dans le fichier de paramétrage initial et dans les fixtures de test.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class no_hardcoded_values_test extends \advanced_testcase {
    /** @var int Longueur à partir de laquelle un libellé est assez distinctif pour être cherché. */
    private const MIN_LABEL_LENGTH = 4;

    /** @var string[] Valeurs du jeu livré qui sont aussi des constantes techniques banales. */
    private const NEUTRAL_NUMBERS = ['100'];

    /**
     * Fichiers PHP et gabarits du module, hors tests et hors langues, sans leurs commentaires.
     *
     * @return string[] Chemin relatif => code.
     */
    private function sources(): array {
        global $CFG;

        $root = $CFG->dirroot . '/mod/ose';
        $sources = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if (preg_match('#^(tests|lang|db/presets)/#', $path) || !in_array($file->getExtension(), ['php', 'mustache'], true)) {
                continue;
            }
            $code = '';
            if ($file->getExtension() === 'php') {
                foreach (token_get_all(file_get_contents($file->getPathname())) as $token) {
                    if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                        $code .= is_array($token) ? $token[1] : $token;
                    }
                }
            } else {
                $code = preg_replace('/\{\{!.*?\}\}/s', '', file_get_contents($file->getPathname()));
            }
            $sources[$path] = $code;
        }
        return $sources;
    }

    /**
     * Valeurs et libellés des jeux livrés.
     *
     * @return array [libellés, nombres]
     */
    private function business_values(): array {
        global $CFG;

        $labels = [];
        $numbers = [];
        $ids = [];
        // Un identifiant de rubrique, de champ ou d'indicateur peut être nommé par le code, même
        // quand il sert de clé dans une table (clé d'appariement par rubrique, par exemple).
        $collect = static function ($value) use (&$labels, &$numbers, &$ids): void {
            if (is_string($value) && !is_numeric($value)) {
                if (\core_text::strlen($value) >= self::MIN_LABEL_LENGTH && !in_array($value, $ids, true)) {
                    $labels[$value] = true;
                }
            } else if ((is_int($value) || is_float($value) || is_numeric($value)) && !is_bool($value)) {
                $text = rtrim(rtrim(sprintf('%.6F', (float) $value), '0'), '.');
                // Les petits entiers sont partout dans un programme : seuls les nombres distinctifs sont cherchés.
                if (!in_array($text, self::NEUTRAL_NUMBERS, true) && (strpos($text, '.') !== false || strlen($text) >= 3)) {
                    $numbers[$text] = true;
                }
            }
        };
        foreach (glob($CFG->dirroot . '/mod/ose/db/presets/*.json') as $file) {
            $content = json_decode(file_get_contents($file), true);
            $this->assertIsArray($content, $file);
            // Identifiants de rubrique, de champ, d'indicateur et de case du tableau CNECA : le code peut les nommer. Une
            // variable qui ne contient que de tels identifiants désigne des champs, pas une valeur métier.
            $ids = array_merge(
                array_column($content['rubrics'], 'id'),
                array_column($content['synthesis'], 'id'),
                array_column($content['payment'] ?? [], 'id'),
                array_column($content['cneca'] ?? [], 'id')
            );
            foreach ($content['rubrics'] as $rubric) {
                $ids = array_merge($ids, array_column($rubric['fields'], 'id'));
            }
            foreach ($content['variables'] as $index => $variable) {
                $words = array_map('trim', explode(',', (string) $variable['value']));
                if (!array_diff($words, $ids)) {
                    unset($content['variables'][$index]);
                }
            }
            // De même pour une liste d'identifiants (les rubriques de cours, par exemple) : ses valeurs ne sont pas des libellés.
            foreach ($content['lists'] as $index => $list) {
                if ($list['values'] && !array_diff($list['values'], $ids)) {
                    $content['lists'][$index]['values'] = [];
                }
            }
            foreach (['lists', 'variables', 'tables'] as $section) {
                foreach ($content[$section] as $item) {
                    $collect($item['label']);
                    // Les noms des clés d'une table sont des identifiants de formule, pas des libellés.
                    unset($item['keys']);
                    array_walk_recursive($item, static function ($value, $key) use ($collect): void {
                        if (!in_array($key, ['id', 'unit', 'description'], true)) {
                            $collect($value);
                        }
                    });
                }
            }
            foreach (array_merge($content['rubrics'], $content['synthesis'], $content['departments']) as $item) {
                $collect($item['label'] ?? $item['name']);
            }
        }
        return [array_keys($labels), array_keys($numbers)];
    }

    /**
     * Aucun libellé ni nombre du paramétrage livré dans le code.
     */
    public function test_no_business_value_in_code(): void {
        [$labels, $numbers] = $this->business_values();
        $this->assertGreaterThan(20, count($labels));
        $this->assertGreaterThan(5, count($numbers));

        $found = [];
        foreach ($this->sources() as $path => $code) {
            foreach ($labels as $label) {
                if (preg_match('/(?<![\p{L}\p{N}_])' . preg_quote($label, '/') . '(?![\p{L}\p{N}_])/u', $code)) {
                    $found[] = $path . ' : « ' . $label . ' »';
                }
            }
            foreach ($numbers as $number) {
                $pattern = str_replace('\.', '[.,]', preg_quote($number, '/'));
                if (preg_match('/(?<![\w.,])' . $pattern . '(?![\w]|[.,]\d)/', $code)) {
                    $found[] = $path . ' : ' . $number;
                }
            }
        }
        $this->assertSame([], $found, "Valeurs métier trouvées dans le code :\n" . implode("\n", $found));
    }

    /**
     * Les formules du jeu livré ne se retrouvent pas non plus dans le code.
     */
    public function test_no_business_formula_in_code(): void {
        global $CFG;

        $formulas = [];
        foreach (glob($CFG->dirroot . '/mod/ose/db/presets/*.json') as $file) {
            $content = json_decode(file_get_contents($file), true);
            array_walk_recursive($content, static function ($value, $key) use (&$formulas): void {
                // Une formule réduite à un identifiant le nomme seulement : le code peut le nommer aussi.
                if ($key === 'formula' && is_string($value) && trim($value) !== '' && !preg_match('/^\s*\w+\s*$/u', $value)) {
                    $formulas[$value] = true;
                }
            });
        }
        $this->assertNotEmpty($formulas);
        foreach ($this->sources() as $path => $code) {
            foreach (array_keys($formulas) as $formula) {
                $this->assertStringNotContainsString($formula, $code, $path);
            }
        }
    }
}
