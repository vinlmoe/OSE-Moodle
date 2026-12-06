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
 * Toute écriture passe par POST : aucun lien ni aucune redirection ne porte le sesskey.
 *
 * Un sesskey dans un lien finit dans l'historique du navigateur, les journaux du serveur et
 * l'en-tête Referer ; l'audit par acteur en avait trouvé sur des pages d'écriture. Le test lit le
 * code du module : chaque sesskey mis dans une adresse doit partir dans un formulaire POST
 * (single_button en 'post', champs cachés d'un formulaire), et aucun gabarit ne le met dans un
 * href.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class sesskey_test extends \advanced_testcase {
    /**
     * Fichiers du module à lire, hors tests.
     *
     * @param string $extension Extension.
     * @return string[]
     */
    private function files(string $extension): array {
        global $CFG;

        $root = $CFG->dirroot . '/mod/ose';
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if ($file->getExtension() === $extension && strpos($path, 'tests/') !== 0) {
                $files[$path] = $file->getPathname();
            }
        }
        ksort($files);
        return $files;
    }

    /**
     * Un sesskey placé dans une adresse part toujours dans un formulaire POST.
     */
    public function test_php_sesskey_only_in_post_forms(): void {
        $offenders = [];
        foreach ($this->files('php') as $path => $file) {
            $lines = file($file);
            foreach ($lines as $index => $line) {
                if (strpos($line, '=sesskey') !== false || strpos($line, "sesskey=' . sesskey()") !== false) {
                    $offenders[] = $path . ':' . ($index + 1);
                    continue;
                }
                if (!preg_match("/'sesskey'\\s*=>\\s*sesskey\\(\\)/", $line)) {
                    continue;
                }
                // Seule sur sa ligne, c'est une variable de gabarit : le second test vérifie que les
                // gabarits ne la mettent que dans un champ caché.
                if (preg_match("/^\\s*'sesskey' => sesskey\\(\\),?\\s*$/", $line)) {
                    continue;
                }
                // L'appel qui reçoit l'adresse est écrit autour de la ligne : il doit dire POST ou
                // produire des champs cachés de formulaire.
                $window = implode('', array_slice($lines, max(0, $index - 4), 11));
                if (!preg_match("/'post'|single_button|input_hidden_params|'hidden'|\\\$hidden\\b|'type' => 'hidden'/", $window)) {
                    $offenders[] = $path . ':' . ($index + 1);
                }
            }
        }
        $this->assertSame([], $offenders, 'Sesskey hors d\'un formulaire POST.');
    }

    /**
     * Aucun gabarit ne met le sesskey dans un lien : seulement dans un champ caché.
     */
    public function test_templates_never_put_sesskey_in_a_link(): void {
        $offenders = [];
        foreach ($this->files('mustache') as $path => $file) {
            foreach (file($file) as $index => $line) {
                if (strpos($line, '{{sesskey}}') !== false && !preg_match('/type="hidden"/', $line)) {
                    $offenders[] = $path . ':' . ($index + 1);
                } else if (preg_match('/href="[^"]*sesskey/', $line)) {
                    $offenders[] = $path . ':' . ($index + 1);
                }
            }
        }
        $this->assertSame([], $offenders, 'Sesskey dans un lien de gabarit.');
    }
}
