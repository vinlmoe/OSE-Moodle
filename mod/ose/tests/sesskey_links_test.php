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
 * Aucun lien ne porte la clé de session : une action qui écrit passe par un formulaire POST
 * (bouton, page de confirmation). Une clé dans une adresse finit dans l'historique du
 * navigateur, les journaux du serveur et l'en-tête Referer, et un lien suivi deux fois rejoue
 * l'action.
 *
 * Le test lit le code des pages et des gabarits : chaque instruction PHP qui appelle sesskey()
 * ne doit ni fabriquer un lien, ni rediriger ; aucun gabarit ne met la clé dans un href.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class sesskey_links_test extends \basic_testcase {
    /**
     * Appels qui reçoivent la clé de session et fabriquent un lien : lien, redirection, bouton
     * « get », balise munie d'un href.
     *
     * Chaque parenthèse ouverte est rattachée à la fonction appelée ; à sa fermeture, l'appel
     * est jugé s'il contient un appel à sesskey(). Un bouton d'annulation « get » voisin d'un
     * bouton POST n'est donc pas mis en cause.
     *
     * @param string $code Code PHP.
     * @return string[] Appels fautifs.
     */
    private static function offending(string $code): array {
        $found = [];
        $stack = [];
        $previous = '';
        $tokens = token_get_all($code);
        foreach ($tokens as $index => $token) {
            $text = is_array($token) ? $token[1] : $token;
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML, T_WHITESPACE], true)) {
                foreach ($stack as &$entry) {
                    $entry['text'] .= ' ';
                }
                unset($entry);
                continue;
            }
            foreach ($stack as &$entry) {
                $entry['text'] .= $text;
            }
            unset($entry);
            if (
                is_array($token) && $token[0] === T_STRING && strtolower($text) === 'sesskey'
                    && ($tokens[$index + 1] ?? '') === '(' && $previous !== '->' && $previous !== 'function'
            ) {
                foreach ($stack as &$entry) {
                    $entry['sesskey'] = true;
                }
                unset($entry);
            }
            if ($text === '(') {
                $stack[] = ['name' => strtolower($previous), 'text' => '(', 'sesskey' => false];
            } else if ($text === ')' && $stack) {
                $call = array_pop($stack);
                $link = in_array($call['name'], ['link', 'action_link', 'redirect'], true)
                    || ($call['name'] === 'single_button' && preg_match("/'get'\\s*\\)$/", $call['text']))
                    || (in_array($call['name'], ['tag', 'start_tag', 'empty_tag'], true)
                        && preg_match('/[\'"]href[\'"]/i', $call['text']));
                if ($call['sesskey'] && $link) {
                    $found[] = $call['name'] . preg_replace('/\s+/', ' ', $call['text']);
                }
            }
            $previous = $text;
        }
        return $found;
    }

    /**
     * Le contrôle repère bien un lien, une redirection et un bouton « get » qui portent la clé,
     * et laisse passer un bouton POST et un champ caché.
     */
    public function test_detector(): void {
        $this->assertCount(4, self::offending('<?php
            echo html_writer::link(new moodle_url("/x.php", ["sesskey" => sesskey()]), "x");
            redirect(new moodle_url("/x.php", ["a" => 1, "sesskey" => sesskey()]));
            echo $OUTPUT->single_button(new moodle_url("/x.php", ["sesskey" => sesskey()]), "x", \'get\');
            echo $OUTPUT->single_button(new moodle_url("/x.php", ["sesskey" => sesskey()]), "x", \'post\');
            echo html_writer::empty_tag("input", ["type" => "hidden", "name" => "sesskey", "value" => sesskey()]);
            echo html_writer::tag("a", "x", ["href" => (new moodle_url("/x.php", ["sesskey" => sesskey()]))->out()]);
            echo $OUTPUT->confirm("?", new single_button(new moodle_url("/x.php", ["sesskey" => sesskey()]), "x", \'post\'),
                new single_button($url, "Annuler", \'get\'));
            if (!confirm_sesskey()) { redirect($url); }
        '));
    }

    /**
     * Aucune page ni classe du module ne met la clé de session dans un lien.
     */
    public function test_no_sesskey_in_links(): void {
        global $CFG;

        $root = $CFG->dirroot . '/mod/ose';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $found = [];
        foreach ($files as $file) {
            $path = $file->getPathname();
            $relative = substr($path, strlen($root) + 1);
            if (strpos($relative, 'tests/') === 0) {
                continue;
            }
            if (substr($path, -4) === '.php') {
                foreach (self::offending(file_get_contents($path)) as $statement) {
                    $found[] = $relative . ' : ' . $statement;
                }
            } else if (substr($path, -9) === '.mustache' && preg_match('/href="[^"]*sesskey/i', file_get_contents($path))) {
                $found[] = $relative;
            }
        }
        $this->assertSame([], $found);
    }
}
