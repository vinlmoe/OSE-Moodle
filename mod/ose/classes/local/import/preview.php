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

namespace mod_ose\local\import;

use mod_ose\local\campaign_manager;
use mod_ose\local\journal;

/**
 * Parcours commun des imports : dépôt, correspondance des colonnes, aperçu, confirmation,
 * compte rendu. Rien n'est écrit dans les référentiels avant la confirmation.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview {
    /** Fichier lu, en attente de correspondance ou de confirmation. */
    const STATUS_UPLOADED = 'uploaded';
    /** Import confirmé et appliqué. */
    const STATUS_DONE = 'done';

    /**
     * Enregistre un tableau lu et propose la correspondance de ses colonnes.
     *
     * @param \stdClass $campaign Campagne.
     * @param importer $importer Importeur.
     * @param string $filename Nom du fichier, ou vide pour un contenu collé.
     * @param array $table Tableau lu par table_reader.
     * @return \stdClass L'import.
     */
    public static function start(\stdClass $campaign, importer $importer, string $filename, array $table): \stdClass {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        $now = time();
        $record = (object) [
            'oseid' => $campaign->oseid,
            'campaignid' => $campaign->id,
            'userid' => $USER->id,
            'importtype' => $importer->type(),
            'filename' => \core_text::substr($filename, 0, 255),
            'headers' => json_encode($table['headers'], JSON_UNESCAPED_UNICODE),
            'content' => json_encode($table['rows'], JSON_UNESCAPED_UNICODE),
            'mapping' => json_encode(self::auto_map($importer, $table['headers'], $campaign->oseid)),
            'status' => self::STATUS_UPLOADED,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $record->id = $DB->insert_record('ose_import', $record);
        return $record;
    }

    /**
     * Retrouve un import de l'utilisateur courant.
     *
     * @param int $importid Import.
     * @param \stdClass $campaign Campagne.
     * @return \stdClass
     */
    public static function load(int $importid, \stdClass $campaign): \stdClass {
        global $DB, $USER;

        return $DB->get_record(
            'ose_import',
            ['id' => $importid, 'campaignid' => $campaign->id, 'userid' => $USER->id],
            '*',
            MUST_EXIST
        );
    }

    /**
     * Associe les colonnes d'un fichier aux champs de l'import : d'abord la correspondance
     * mémorisée lors d'un import précédent, puis les intitulés reconnus.
     *
     * @param importer $importer Importeur.
     * @param string[] $headers Intitulés du fichier.
     * @param int $oseid Instance du module.
     * @return array Champ => indice de colonne.
     */
    public static function auto_map(importer $importer, array $headers, int $oseid): array {
        global $DB;

        $normalised = array_map([table_reader::class, 'normalise_header'], $headers);
        $stored = $DB->get_field('ose_import_map', 'mapping', ['oseid' => $oseid, 'importtype' => $importer->type()]);
        $stored = $stored ? (array) json_decode($stored, true) : [];
        $mapping = [];
        foreach (array_keys($importer->fields()) as $field) {
            foreach ($normalised as $index => $header) {
                if ($header !== '' && ($stored[$header] ?? null) === $field && !in_array($index, $mapping, true)) {
                    $mapping[$field] = $index;
                    continue 2;
                }
            }
            $aliases = $importer->aliases($field);
            foreach ($normalised as $index => $header) {
                if (in_array($header, $aliases, true) && !in_array($index, $mapping, true)) {
                    $mapping[$field] = $index;
                    break;
                }
            }
        }
        return $mapping;
    }

    /**
     * Champs obligatoires auxquels aucune colonne n'est associée.
     *
     * @param importer $importer Importeur.
     * @param \stdClass $record Import.
     * @return string[]
     */
    public static function missing_required(importer $importer, \stdClass $record): array {
        $mapping = (array) json_decode($record->mapping, true);
        return array_keys(array_filter($importer->fields(), static function (bool $required, string $field) use ($mapping): bool {
            return $required && !isset($mapping[$field]);
        }, ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Enregistre la correspondance choisie à la main.
     *
     * @param \stdClass $record Import.
     * @param importer $importer Importeur.
     * @param array $mapping Champ => indice de colonne (ou -1 pour « aucune »).
     * @return \stdClass L'import à jour.
     */
    public static function set_mapping(\stdClass $record, importer $importer, array $mapping): \stdClass {
        global $DB;

        $count = count((array) json_decode($record->headers, true));
        $clean = [];
        foreach (array_keys($importer->fields()) as $field) {
            $index = (int) ($mapping[$field] ?? -1);
            if ($index >= 0 && $index < $count && !in_array($index, $clean, true)) {
                $clean[$field] = $index;
            }
        }
        $record->mapping = json_encode($clean);
        $record->timemodified = time();
        $DB->update_record('ose_import', $record);
        return $record;
    }

    /**
     * Aperçu : ce que chaque ligne du fichier ferait.
     *
     * @param \stdClass $record Import.
     * @param importer $importer Importeur.
     * @param \stdClass $campaign Campagne.
     * @return array Lignes d'aperçu.
     */
    public static function lines(\stdClass $record, importer $importer, \stdClass $campaign): array {
        $mapping = (array) json_decode($record->mapping, true);
        $rows = [];
        foreach ((array) json_decode($record->content, true) as $row) {
            $data = [];
            foreach (array_keys($importer->fields()) as $field) {
                $data[$field] = isset($mapping[$field]) ? (string) ($row['cells'][$mapping[$field]] ?? '') : '';
            }
            $rows[] = ['line' => $row['line'], 'sheet' => (string) ($row['sheet'] ?? ''), 'data' => $data];
        }
        return $importer->analyse($campaign, $rows);
    }

    /**
     * Nombre de lignes par action.
     *
     * @param array $lines Lignes d'aperçu.
     * @return int[] Action => nombre.
     */
    public static function summary(array $lines): array {
        $summary = array_fill_keys([importer::ACTION_CREATE, importer::ACTION_UPDATE, importer::ACTION_UNCHANGED,
            importer::ACTION_UNMATCHED, importer::ACTION_ERROR], 0);
        foreach ($lines as $line) {
            $summary[$line['action']]++;
        }
        return $summary;
    }

    /**
     * Applique l'import après confirmation, mémorise la correspondance des colonnes et garde le
     * compte rendu. Un import déjà appliqué ne l'est pas deux fois.
     *
     * @param \stdClass $record Import.
     * @param importer $importer Importeur.
     * @param \stdClass $campaign Campagne.
     * @return array Compte rendu.
     */
    public static function confirm(\stdClass $record, importer $importer, \stdClass $campaign): array {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $lines = self::lines($record, $importer, $campaign);

        // Sous verrou, l'état est relu : un double envoi du formulaire n'applique l'import qu'une fois.
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_import')->get_lock('ose_import_' . $record->id, 10);
        if (!$lock || $DB->get_field('ose_import', 'status', ['id' => $record->id]) !== self::STATUS_UPLOADED) {
            if ($lock) {
                $lock->release();
            }
            throw new \moodle_exception('error:importalreadydone', 'mod_ose');
        }
        try {
            $report = self::apply($record, $importer, $campaign, $lines);
        } finally {
            $lock->release();
        }

        \mod_ose\event\import_completed::create([
            'objectid' => $record->id,
            'context' => campaign_manager::context($campaign->oseid),
            'other' => ['label' => $campaign->label, 'importtype' => $importer->type()],
        ])->trigger();

        return $report;
    }

    /**
     * Écrit l'import : lignes, compte rendu, correspondance mémorisée, journal.
     *
     * @param \stdClass $record Import.
     * @param importer $importer Importeur.
     * @param \stdClass $campaign Campagne.
     * @param array $lines Lignes d'aperçu.
     * @return array Compte rendu.
     */
    private static function apply(\stdClass $record, importer $importer, \stdClass $campaign, array $lines): array {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $report = $importer->apply($campaign, $lines);
        $report['summary'] = self::summary($lines);
        $now = time();
        $DB->update_record('ose_import', (object) ['id' => $record->id, 'status' => self::STATUS_DONE,
            'report' => json_encode($report, JSON_UNESCAPED_UNICODE), 'content' => null, 'timemodified' => $now]);

        // La correspondance retenue servira au prochain fichier qui porte les mêmes intitulés.
        $headers = array_map([table_reader::class, 'normalise_header'], (array) json_decode($record->headers, true));
        $stored = [];
        foreach ((array) json_decode($record->mapping, true) as $field => $index) {
            if (($headers[$index] ?? '') !== '') {
                $stored[$headers[$index]] = $field;
            }
        }
        $map = $DB->get_record('ose_import_map', ['oseid' => $campaign->oseid, 'importtype' => $importer->type()]);
        $maprecord = (object) ['oseid' => $campaign->oseid, 'importtype' => $importer->type(),
            'mapping' => json_encode($stored, JSON_UNESCAPED_UNICODE), 'timemodified' => $now];
        if ($map) {
            $maprecord->id = $map->id;
            $DB->update_record('ose_import_map', $maprecord);
        } else {
            $DB->insert_record('ose_import_map', $maprecord);
        }
        journal::add($campaign->oseid, $campaign->id, 'import_completed', 'import', $record->id, [
            'importtype' => $importer->type(),
            'filename' => $record->filename,
            'summary' => $report['summary'],
        ]);
        $transaction->allow_commit();

        return $report;
    }

    /**
     * Dernier import appliqué d'un type, pour relire son compte rendu.
     *
     * @param int $campaignid Campagne.
     * @param string $type Type d'import.
     * @return \stdClass|null
     */
    public static function last_done(int $campaignid, string $type): ?\stdClass {
        global $DB;

        $records = $DB->get_records('ose_import', ['campaignid' => $campaignid, 'importtype' => $type,
            'status' => self::STATUS_DONE], 'timemodified DESC, id DESC', '*', 0, 1);
        return $records ? reset($records) : null;
    }
}
