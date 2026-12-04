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
 * Mises à niveau de mod_ose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Met le schéma et les données à niveau depuis une version antérieure.
 *
 * @param int $oldversion Version installée.
 * @return bool
 */
function xmldb_ose_upgrade($oldversion) {
    global $CFG, $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026120401) {
        // Référentiels (prompt 2) : agents, alias de noms, noms à rapprocher, paramétrage
        // versionné et son brouillon, imports et correspondance des colonnes mémorisée.
        $tables = ['ose_agent', 'ose_alias', 'ose_unmatched', 'ose_config', 'ose_config_draft', 'ose_import', 'ose_import_map'];
        foreach ($tables as $table) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $table);
            }
        }
        upgrade_mod_savepoint(true, 2026120401, 'ose');
    }

    if ($oldversion < 2026120402) {
        // Collecte des sources : lots, lignes, envois aux déposants, textes des courriels.
        foreach (['ose_source_batch', 'ose_source_line', 'ose_notification', 'ose_mail_template'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        upgrade_mod_savepoint(true, 2026120402, 'ose');
    }

    if ($oldversion < 2026120403) {
        // Connecteurs : règles de classement de l'emploi du temps, état de chaque connecteur.
        foreach (['ose_hp_rule', 'ose_connector_state'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        upgrade_mod_savepoint(true, 2026120403, 'ose');
    }

    if ($oldversion < 2026120404) {
        // Lignes réattribuées : la décision est gardée et réappliquée à chaque nouvelle analyse.
        if (!$dbman->table_exists('ose_line_reassign')) {
            $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', 'ose_line_reassign');
        }
        $table = new xmldb_table('ose_source_line');
        $field = new xmldb_field('reassignid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'messages');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026120404, 'ose');
    }

    return true;
}
