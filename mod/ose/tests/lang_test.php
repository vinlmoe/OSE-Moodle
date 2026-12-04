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
 * Tests des chaînes de langue : le français et l'anglais ont les mêmes clés, dans le même ordre.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    ::ose_state_label
 * @covers    ::ose_forecast_label
 */
final class lang_test extends \advanced_testcase {
    /**
     * Charge les chaînes d'une langue telles que le fichier les donne.
     *
     * @param string $lang Code de la langue.
     * @return string[]
     */
    private function strings(string $lang): array {
        global $CFG;

        $string = [];
        include($CFG->dirroot . '/mod/ose/lang/' . $lang . '/ose.php');
        return $string;
    }

    /**
     * Mêmes clés, même ordre, aucune chaîne vide, mêmes variables de part et d'autre.
     */
    public function test_french_and_english_match(): void {
        $fr = $this->strings('fr');
        $en = $this->strings('en');

        $this->assertSame(array_keys($en), array_keys($fr));
        foreach ($en as $key => $value) {
            $this->assertNotSame('', trim($value), $key);
            $this->assertNotSame('', trim($fr[$key]), $key);
            preg_match_all('/\{\$a(->\w+)?\}/', $value, $envars);
            preg_match_all('/\{\$a(->\w+)?\}/', $fr[$key], $frvars);
            $this->assertEqualsCanonicalizing($envars[0], $frvars[0], $key);
        }
    }

    /**
     * Chaque état des deux machines a son libellé, sa description, et son message à l'agent.
     */
    public function test_every_state_is_labelled(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/ose/locallib.php');

        $manager = get_string_manager();
        foreach (\mod_ose\local\campaign_manager::STATES as $state) {
            $this->assertNotSame('', ose_state_label($state));
            $this->assertTrue($manager->string_exists('state_' . $state . '_desc', 'mod_ose'));
            $this->assertTrue($manager->string_exists('agentstate_' . $state, 'mod_ose'));
        }
        foreach (\mod_ose\local\campaign_manager::FORECAST_STATES as $state) {
            $this->assertNotSame('', ose_forecast_label($state));
            $this->assertTrue($manager->string_exists('forecast_' . $state . '_desc', 'mod_ose'));
        }
    }
}
