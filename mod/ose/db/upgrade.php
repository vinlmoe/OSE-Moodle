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

    if ($oldversion < 2026120405) {
        // Réattributions proposées : confirmées par les collègues concernés, arbitrées en cas de refus.
        foreach (['ose_reassign_proposal', 'ose_reassign_ask'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        $table = new xmldb_table('ose_line_reassign');
        $fields = [
            new xmldb_field('proposalid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'timecreated'),
            new xmldb_field('coagentids', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '', 'proposalid'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $key = new xmldb_key('proposalid', XMLDB_KEY_FOREIGN, ['proposalid'], 'ose_reassign_proposal', ['id']);
        $dbman->add_key($table, $key);
        // Plusieurs propositions peuvent viser la même ligne : l'index n'est plus unique.
        $index = new xmldb_index('sourcedefid-linekey', XMLDB_INDEX_UNIQUE, ['sourcedefid', 'linekey']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $index = new xmldb_index('sourcedefid-linekey', XMLDB_INDEX_NOTUNIQUE, ['sourcedefid', 'linekey']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        // Les décisions déjà prises deviennent des propositions acceptées.
        $records = $DB->get_recordset_select('ose_line_reassign', 'proposalid IS NULL');
        foreach ($records as $record) {
            $record->proposalid = $DB->insert_record('ose_reassign_proposal', (object) [
                'campaignid' => $record->campaignid,
                'toagentid' => $record->toagentid,
                'coagentids' => '',
                'keepboth' => $record->keepboth,
                'reason' => $record->reason,
                'state' => 'accepted',
                'proposerid' => $record->usermodified,
                'arbiterid' => 0,
                'timecreated' => $record->timecreated,
                'timemodified' => $record->timecreated,
            ]);
            $DB->update_record('ose_line_reassign', $record);
        }
        $records->close();
        upgrade_mod_savepoint(true, 2026120405, 'ose');
    }

    if ($oldversion < 2026120500) {
        // Préremplissage : générations, registre des identifiants, propositions, publications et initiales.
        $tables = ['ose_prefill_run', 'ose_line_key', 'ose_prefill_line', 'ose_prefill_proposal', 'ose_publication',
            'ose_line_initial', 'ose_line'];
        foreach ($tables as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        upgrade_mod_savepoint(true, 2026120500, 'ose');
    }

    if ($oldversion < 2026120600) {
        // Déclaration de l'agent : version et état de chaque ligne, historique, état de la déclaration.
        $table = new xmldb_table('ose_line');
        $fields = [
            new xmldb_field('origdata', XMLDB_TYPE_TEXT, null, null, null, null, null, 'usermodified'),
            new xmldb_field('version', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'origdata'),
            new xmldb_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'ok', 'version'),
            new xmldb_field('changed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'status'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        foreach (['ose_line_history', 'ose_declaration'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        // Les lignes déjà publiées partent de leurs valeurs actuelles ; chaque agent publié reçoit
        // une déclaration à compléter.
        $DB->execute('UPDATE {ose_line} SET origdata = data WHERE origdata IS NULL');
        $now = time();
        $publications = $DB->get_recordset('ose_publication', null, 'id ASC', 'id, campaignid, agentid, userid');
        foreach ($publications as $publication) {
            if (
                !$DB->record_exists('ose_declaration', ['campaignid' => $publication->campaignid,
                    'agentid' => $publication->agentid])
            ) {
                $DB->insert_record('ose_declaration', (object) ['campaignid' => $publication->campaignid,
                    'agentid' => $publication->agentid, 'state' => 'tocomplete', 'timecreated' => $now,
                    'timemodified' => $now, 'usermodified' => $publication->userid]);
            }
        }
        $publications->close();
        // L'état de chaque ligne (à confirmer, incomplète) se calcule avec le paramétrage de sa campagne.
        foreach ($DB->get_fieldset_sql('SELECT DISTINCT campaignid FROM {ose_line}') as $campaignid) {
            $task = new \mod_ose\task\refresh_lines();
            $task->set_custom_data(['campaignid' => (int) $campaignid]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
        upgrade_mod_savepoint(true, 2026120600, 'ose');
    }

    if ($oldversion < 2026120700) {
        // Moteur de calcul : résultats des agents (trois jeux, réalisé et prévisionnel) et
        // recalcul complet avec rapport.
        foreach (['ose_result', 'ose_recalc_run', 'ose_recalc_item'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        // Les résultats des campagnes qui ont déjà des déclarations se calculent en tâche de fond.
        foreach ($DB->get_fieldset_sql('SELECT DISTINCT campaignid FROM {ose_line}') as $campaignid) {
            \mod_ose\local\calc\recalc_manager::start((int) $campaignid, 0, false);
        }
        upgrade_mod_savepoint(true, 2026120700, 'ose');
    }

    if ($oldversion < 2026120800) {
        // Vérification : lignes en vérification, décisions, agents, demandes de confirmation,
        // arbitrages manuels.
        foreach (['ose_verif_line', 'ose_verif_decision', 'ose_verif_agent', 'ose_confirm_request', 'ose_arbitration'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        // Une campagne déjà en vérification reçoit sa validation d'office en tâche de fond.
        foreach ($DB->get_fieldset_select('ose_campaign', 'id', 'state = :state', ['state' => 'verification']) as $campaignid) {
            \mod_ose\local\verification\verification_manager::queue((int) $campaignid);
        }
        upgrade_mod_savepoint(true, 2026120800, 'ose');
    }

    if ($oldversion < 2026120900) {
        // Sorties : exports, mises à disposition des OSE individuels, réclamations, éditions et
        // corrections de ventilation du tableau CNECA.
        $tables = ['ose_export', 'ose_individual', 'ose_claim', 'ose_claim_message', 'ose_cneca_edition', 'ose_cneca_fix'];
        foreach ($tables as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        // Le bilan de paiement s'ajoute aux résultats du jeu validé des campagnes en vérification.
        foreach ($DB->get_fieldset_sql('SELECT DISTINCT campaignid FROM {ose_verif_line}') as $campaignid) {
            \mod_ose\local\calc\recalc_manager::start((int) $campaignid, 0, false);
        }
        upgrade_mod_savepoint(true, 2026120900, 'ose');
    }

    if ($oldversion < 2026121000) {
        // Référentiels d'activités : missions et affectations, instantanés des référents de stage
        // et des rôles de thèse.
        foreach (['ose_mission', 'ose_mission_agent', 'ose_referent', 'ose_thesis_role'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        upgrade_mod_savepoint(true, 2026121000, 'ose');
    }

    if ($oldversion < 2026121100) {
        // Missions : quote-parts des titulaires et points RIPEC C2 (mission et affectation).
        $fields = [
            'ose_mission' => [
                new xmldb_field('c2points', XMLDB_TYPE_NUMBER, '12, 4', null, null, null, null, 'description'),
                new xmldb_field('c2group', XMLDB_TYPE_CHAR, '30', null, null, null, null, 'c2points'),
            ],
            'ose_mission_agent' => [
                new xmldb_field('share', XMLDB_TYPE_NUMBER, '7, 4', null, null, null, null, 'eqtd'),
                new xmldb_field('c2points', XMLDB_TYPE_NUMBER, '12, 4', null, null, null, null, 'share'),
            ],
        ];
        foreach ($fields as $name => $list) {
            $table = new xmldb_table($name);
            foreach ($list as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        upgrade_mod_savepoint(true, 2026121100, 'ose');
    }

    if ($oldversion < 2026121301) {
        // Saisie par l'enseignant : sources déposées par chaque agent, avec restrictions.
        $table = new xmldb_table('ose_source_def');
        $fields = [
            new xmldb_field('selfdeposit', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'sortorder'),
            new xmldb_field('restrictions', XMLDB_TYPE_TEXT, null, null, null, null, null, 'selfdeposit'),
            new xmldb_field('instructions', XMLDB_TYPE_TEXT, null, null, null, null, null, 'restrictions'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        // Prévisionnel amont : troisième machine d'états de la campagne, prévisionnels et lignes.
        $table = new xmldb_table('ose_campaign');
        $fields = [
            new xmldb_field('planstate', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'ferme', 'forecastuser'),
            new xmldb_field('plantime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'planstate'),
            new xmldb_field('planuser', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'plantime'),
            new xmldb_field('planoptions', XMLDB_TYPE_TEXT, null, null, null, null, null, 'planuser'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        foreach (['ose_plan', 'ose_plan_line'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $name);
            }
        }
        upgrade_mod_savepoint(true, 2026121301, 'ose');
    }

    if ($oldversion < 2026121500) {
        // Changements des sources sur les lignes déjà publiées, que l'agent reprend ou non.
        if (!$dbman->table_exists('ose_line_change')) {
            $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', 'ose_line_change');
        }
        upgrade_mod_savepoint(true, 2026121500, 'ose');
    }

    if ($oldversion < 2026121600) {
        // Dossier permanent : formations, expertises, hors campagne, et son historique.
        foreach (['ose_record', 'ose_record_history'] as $table) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file($CFG->dirroot . '/mod/ose/db/install.xml', $table);
            }
        }
        upgrade_mod_savepoint(true, 2026121600, 'ose');
    }

    if ($oldversion < 2026121700) {
        // Dossier permanent : validation par la direction, qui verrouille l'entrée pour l'agent.
        $table = new xmldb_table('ose_record');
        foreach (['validated', 'validatedby'] as $name) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        // Les entrées saisies par la direction sont validées de fait ; celles d'un agent que la
        // direction a déjà mises à jour le sont aussi, par sa dernière mise à jour.
        $DB->execute("UPDATE {ose_record} SET validated = timecreated, validatedby = createdby
                       WHERE origin = :origin AND validated = 0", ['origin' => 'direction']);
        $sql = "UPDATE {ose_record} SET validated = timemodified, validatedby = usermodified
                 WHERE validated = 0 AND state = :state AND usermodified <> 0 AND usermodified <> createdby";
        $DB->execute($sql, ['state' => 'active']);
        upgrade_mod_savepoint(true, 2026121700, 'ose');
    }

    if ($oldversion < 2026121800) {
        // Appels : déposé par le gestionnaire pour le compte de l'agent.
        $table = new xmldb_table('ose_claim');
        $field = new xmldb_field('filedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'userid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026121800, 'ose');
    }

    if ($oldversion < 2026121900) {
        // Gestionnaire et direction sont la même personne : chaque rôle qui gère la campagne
        // valide aussi le prévisionnel amont, sauf réglage déjà posé sur ce rôle.
        $system = context_system::instance();
        $roles = $DB->get_fieldset_select(
            'role_capabilities',
            'roleid',
            'contextid = :contextid AND capability = :capability AND permission = :permission',
            ['contextid' => $system->id, 'capability' => 'mod/ose:managecampaign', 'permission' => CAP_ALLOW]
        );
        foreach (array_unique($roles) as $roleid) {
            $set = $DB->record_exists('role_capabilities', ['contextid' => $system->id, 'roleid' => $roleid,
                'capability' => 'mod/ose:validateplan']);
            if (!$set) {
                assign_capability('mod/ose:validateplan', CAP_ALLOW, (int) $roleid, $system->id);
            }
        }
        upgrade_mod_savepoint(true, 2026121900, 'ose');
    }

    if ($oldversion < 2026122000) {
        // « lines » est un mot réservé de MariaDB : le champ des lignes concernées par un
        // arbitrage s'appelle désormais « verifids ».
        $table = new xmldb_table('ose_arbitration');
        $field = new xmldb_field('lines', XMLDB_TYPE_TEXT, null, null, null, null, null, 'ref');
        if ($dbman->field_exists($table, $field)) {
            $dbman->rename_field($table, $field, 'verifids');
        }
        upgrade_mod_savepoint(true, 2026122000, 'ose');
    }

    if ($oldversion < 2026122001) {
        // Mises à disposition des OSE individuels en tâche de fond, avec leur avancement.
        $table = new xmldb_table('ose_publish_run');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('campaignid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('deptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('state', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'queued');
        $table->add_field('total', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('position', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('published', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('message', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timestarted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timefinished', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('campaignid', XMLDB_KEY_FOREIGN, ['campaignid'], 'ose_campaign', ['id']);
        $table->add_index('campaignid-state', XMLDB_INDEX_NOTUNIQUE, ['campaignid', 'state']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Un export resté « en cours » après la panne de sa tâche est déclaré échoué au-delà
        // d'un délai compté depuis son début ; les exports anciens sont purgés par état et date.
        $table = new xmldb_table('ose_export');
        $field = new xmldb_field('timestarted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('state-timecreated', XMLDB_INDEX_NOTUNIQUE, ['state', 'timecreated']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_mod_savepoint(true, 2026122001, 'ose');
    }

    if ($oldversion < 2026122002) {
        // Conservation des preuves d'arbitrage : aides figées et sceau de chaque arbitrage, pièces
        // justificatives ajoutées sans jamais être retirées. Les arbitrages antérieurs restent sans
        // sceau : ils sont affichés comme tels, rien n'est scellé après coup.
        $table = new xmldb_table('ose_arbitration');
        $field = new xmldb_field('aids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'revokereason');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('seal', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, '', 'aids');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('ose_arbitration_piece');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('campaignid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('arbitrationid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('agentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('filename', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('filesize', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('mimetype', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('sha256', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('chain', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('campaignid', XMLDB_KEY_FOREIGN, ['campaignid'], 'ose_campaign', ['id']);
        $table->add_key('arbitrationid', XMLDB_KEY_FOREIGN, ['arbitrationid'], 'ose_arbitration', ['id']);
        $table->add_key('agentid', XMLDB_KEY_FOREIGN, ['agentid'], 'ose_agent', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026122002, 'ose');
    }

    if ($oldversion < 2026122005) {
        // Justificatif de mission : attendu par la mission du catalogue, versé sur la ligne de l'agent.
        $table = new xmldb_table('ose_mission');
        $field = new xmldb_field('proofmode', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null, 'c2group');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('ose_line');
        $field = new xmldb_field('proofnote', XMLDB_TYPE_TEXT, null, null, null, null, null, 'changed');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026122005, 'ose');
    }

    if ($oldversion < 2026122006) {
        // Sceau des arbitrages : version du contenu scellé et sceau de l'annulation.
        $table = new xmldb_table('ose_arbitration');
        $field = new xmldb_field('sealversion', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1', 'seal');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('revokeseal', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null, 'sealversion');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Pièces versées sur des lignes de déclaration supprimées avant la 0.22.0 : plus rien ne les
        // rattache, elles sont retirées.
        $sql = "SELECT f.id
                  FROM {files} f
             LEFT JOIN {ose_line} l ON l.id = f.itemid
                 WHERE f.component = :component AND f.filearea = :filearea AND l.id IS NULL";
        $fs = get_file_storage();
        $rs = $DB->get_recordset_sql($sql, ['component' => 'mod_ose', 'filearea' => 'proof']);
        foreach ($rs as $row) {
            $fs->get_file_by_id($row->id)->delete();
        }
        $rs->close();
        upgrade_mod_savepoint(true, 2026122006, 'ose');
    }

    if ($oldversion < 2026122007) {
        // Version du paramétrage figée à la validation (audit R5, option A).
        $table = new xmldb_table('ose_campaign');
        $field = new xmldb_field('frozenversion', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'planoptions');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Campagnes déjà validées ou clôturées : la version en vigueur au moment de leur validation,
        // lue au journal ; à défaut, la dernière version.
        [$insql, $params] = $DB->get_in_or_equal(['validee', 'cloturee'], SQL_PARAMS_NAMED);
        foreach ($DB->get_records_select('ose_campaign', "state $insql", $params, 'id', 'id, statetime') as $campaign) {
            $validated = (int) $DB->get_field_sql(
                "SELECT MAX(timecreated) FROM {ose_log}
                  WHERE campaignid = :campaignid AND action = :action AND " . $DB->sql_like('detail', ':to'),
                ['campaignid' => $campaign->id, 'action' => 'campaign_state_changed', 'to' => '%"to":"validee"%']
            );
            $version = $validated ? (int) $DB->get_field_sql(
                'SELECT MAX(version) FROM {ose_config} WHERE campaignid = :campaignid AND timecreated <= :time',
                ['campaignid' => $campaign->id, 'time' => $validated]
            ) : 0;
            if (!$version) {
                $version = (int) $DB->get_field_sql(
                    'SELECT MAX(version) FROM {ose_config} WHERE campaignid = :campaignid',
                    ['campaignid' => $campaign->id]
                );
            }
            $DB->set_field('ose_campaign', 'frozenversion', $version, ['id' => $campaign->id]);
        }
        upgrade_mod_savepoint(true, 2026122007, 'ose');
    }

    return true;
}
