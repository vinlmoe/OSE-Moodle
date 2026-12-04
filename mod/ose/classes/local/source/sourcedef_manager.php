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

namespace mod_ose\local\source;

use mod_ose\local\campaign_manager;
use mod_ose\local\journal;

/**
 * Sources attendues d'une campagne : qui dépose quoi, pour quand.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sourcedef_manager {
    /**
     * Sources attendues d'une campagne, dans l'ordre d'affichage.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function get_all(int $campaignid): array {
        global $DB;

        return $DB->get_records('ose_source_def', ['campaignid' => $campaignid], 'sortorder ASC, duedate ASC, id ASC');
    }

    /**
     * Une source attendue de la campagne.
     *
     * @param int $id Source attendue.
     * @param int $campaignid Campagne.
     * @return \stdClass
     */
    public static function get(int $id, int $campaignid): \stdClass {
        global $DB;

        return $DB->get_record('ose_source_def', ['id' => $id, 'campaignid' => $campaignid], '*', MUST_EXIST);
    }

    /**
     * Crée ou modifie une source attendue.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $data Données : id, sourcetype, title, depositorid, deptid, duedate, mandatory, sortorder.
     * @return \stdClass La source attendue.
     */
    public static function save(\stdClass $campaign, \stdClass $data): \stdClass {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        if (!in_array($data->sourcetype, array_merge(source_type::codes(), source_type::connector_codes()), true)) {
            throw new \moodle_exception('error:sourcetype', 'mod_ose', '', $data->sourcetype);
        }
        $now = time();
        $record = (object) [
            'campaignid' => $campaign->id,
            'sourcetype' => $data->sourcetype,
            'title' => trim($data->title),
            'depositorid' => !empty($data->depositorid) ? (int) $data->depositorid : null,
            'deptid' => !empty($data->deptid) ? (int) $data->deptid : null,
            'duedate' => (int) ($data->duedate ?? 0),
            'mandatory' => (int) !empty($data->mandatory),
            'sortorder' => (int) ($data->sortorder ?? 0),
            'timemodified' => $now,
        ];
        if (!empty($data->id)) {
            $existing = self::get((int) $data->id, (int) $campaign->id);
            // Le type ne change plus dès qu'un dépôt existe : ses lignes ont été lues avec ce type.
            $deposited = $DB->record_exists('ose_source_batch', ['sourcedefid' => $existing->id]);
            if ($existing->sourcetype !== $record->sourcetype && $deposited) {
                throw new \moodle_exception('error:sourcedeftypelocked', 'mod_ose');
            }
            $record->id = $existing->id;
            $DB->update_record('ose_source_def', $record);
            $action = 'sourcedef_updated';
        } else {
            $record->timecreated = $now;
            $record->id = $DB->insert_record('ose_source_def', $record);
            $action = 'sourcedef_created';
        }
        journal::add($campaign->oseid, $campaign->id, $action, 'source_def', $record->id, ['title' => $record->title,
            'sourcetype' => $record->sourcetype]);
        return self::get((int) $record->id, (int) $campaign->id);
    }

    /**
     * Supprime une source attendue qui n'a reçu aucun dépôt.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $sourcedef Source attendue.
     */
    public static function delete(\stdClass $campaign, \stdClass $sourcedef): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        if (
            $DB->record_exists_select('ose_source_batch', 'sourcedefid = :id AND state <> :draft', ['id' => $sourcedef->id,
            'draft' => batch_manager::STATE_DRAFT])
        ) {
            throw new \moodle_exception('error:sourcedefhasbatches', 'mod_ose');
        }
        $DB->delete_records('ose_source_batch', ['sourcedefid' => $sourcedef->id]);
        $DB->delete_records('ose_import_map', ['oseid' => $campaign->oseid,
            'importtype' => source_importer::type_for((int) $sourcedef->id)]);
        $DB->delete_records('ose_source_def', ['id' => $sourcedef->id]);
        journal::add($campaign->oseid, $campaign->id, 'sourcedef_deleted', 'source_def', $sourcedef->id, [
            'title' => $sourcedef->title]);
    }

    /**
     * Déposants désignés d'une source : l'utilisateur nommé, ou les responsables du département.
     *
     * @param \stdClass $sourcedef Source attendue.
     * @return int[] Identifiants d'utilisateurs.
     */
    public static function depositors(\stdClass $sourcedef): array {
        global $DB;

        $users = [];
        if ($sourcedef->depositorid) {
            $users[] = (int) $sourcedef->depositorid;
        }
        if ($sourcedef->deptid) {
            $users = array_merge($users, array_map('intval', $DB->get_fieldset_select('ose_dept_head', 'userid', 'deptid = ?', [
                $sourcedef->deptid])));
        }
        return array_values(array_unique($users));
    }

    /**
     * État d'une source au regard de son dépôt en vigueur.
     *
     * @param \stdClass $sourcedef Source attendue.
     * @param \stdClass|null $batch Dépôt en vigueur.
     * @return string « missing », « late », ou l'état du lot.
     */
    public static function status(\stdClass $sourcedef, ?\stdClass $batch): string {
        if ($batch) {
            return $batch->state;
        }
        return $sourcedef->duedate && $sourcedef->duedate < time() ? 'late' : 'missing';
    }
}
