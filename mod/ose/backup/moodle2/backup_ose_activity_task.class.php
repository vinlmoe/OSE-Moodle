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

/**
 * Tâche de sauvegarde de mod_ose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/ose/backup/moodle2/backup_ose_stepslib.php');

/**
 * Tâche de sauvegarde d'une activité OSE.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_ose_activity_task extends backup_activity_task {
    /**
     * Aucun réglage propre à l'activité.
     */
    protected function define_my_settings() {
    }

    /**
     * Une seule étape : la structure de l'activité.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_ose_activity_structure_step('ose_structure', 'ose.xml'));
    }

    /**
     * Encode les liens vers l'activité dans les contenus sauvegardés.
     *
     * @param string $content Contenu.
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, '/');
        $content = preg_replace('/(' . $base . '\/mod\/ose\/index.php\?id\=)([0-9]+)/', '$@OSEINDEX*$2@$', $content);
        return preg_replace('/(' . $base . '\/mod\/ose\/view.php\?id\=)([0-9]+)/', '$@OSEVIEWBYID*$2@$', $content);
    }
}
