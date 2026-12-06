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

namespace mod_ose\local;

/**
 * Départements d'une campagne et leurs responsables.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class department_manager {
    /** Nombre maximal de responsables d'un département. */
    const MAX_HEADS = 2;

    /**
     * Départements d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function get_all(int $campaignid): array {
        global $DB;

        return $DB->get_records('ose_dept', ['campaignid' => $campaignid], 'sortorder, name');
    }

    /**
     * Noms des départements, pour une liste déroulante.
     *
     * @param int $campaignid Campagne.
     * @return string[] Identifiant => nom.
     */
    public static function menu(int $campaignid): array {
        return array_map(static function (\stdClass $dept): string {
            return format_string($dept->name);
        }, self::get_all($campaignid));
    }

    /**
     * Responsables d'un département.
     *
     * @param int $deptid Département.
     * @return int[] Identifiants d'utilisateur.
     */
    public static function heads(int $deptid): array {
        global $DB;

        return array_map('intval', $DB->get_fieldset_select('ose_dept_head', 'userid', 'deptid = ? ORDER BY id', [$deptid]));
    }

    /**
     * Crée ou modifie un département et désigne ses responsables.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $data name, campus, sortorder ; « id » pour une modification.
     * @param int[] $heads Responsables (deux au plus).
     * @return \stdClass Le département.
     */
    public static function save(\stdClass $campaign, \stdClass $data, array $heads): \stdClass {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $name = trim((string) $data->name);
        $heads = array_values(array_unique(array_filter(array_map('intval', $heads))));
        if ($name === '') {
            throw new \moodle_exception('error:deptname', 'mod_ose');
        }
        if (count($heads) > self::MAX_HEADS) {
            throw new \moodle_exception('error:deptheads', 'mod_ose', '', self::MAX_HEADS);
        }
        $id = (int) ($data->id ?? 0);
        $select = 'campaignid = :campaignid AND ' . $DB->sql_like('name', ':name', false, false) . ' AND id <> :id';
        $params = ['campaignid' => $campaign->id, 'name' => $DB->sql_like_escape($name), 'id' => $id];
        if ($DB->record_exists_select('ose_dept', $select, $params)) {
            throw new \moodle_exception('error:deptduplicate', 'mod_ose');
        }
        $now = time();
        $record = (object) ['campaignid' => $campaign->id, 'name' => $name, 'campus' => trim((string) ($data->campus ?? '')),
            'sortorder' => (int) ($data->sortorder ?? 0), 'timemodified' => $now];
        // Le campus d'un département se choisit dans la liste de la campagne, comme celui d'un agent.
        $original = $id ? $DB->get_record('ose_dept', ['id' => $id, 'campaignid' => $campaign->id]) : null;
        $errors = agent_manager::check_lists(
            ['campus' => agent_manager::allowed_values((int) $campaign->id)['campus']],
            (object) ['campus' => $record->campus],
            $original ?: null
        );
        if ($errors) {
            throw new \moodle_exception('error:deptinvalid', 'mod_ose', '', implode(' ', $errors));
        }

        $transaction = $DB->start_delegated_transaction();
        if ($id) {
            $DB->get_record('ose_dept', ['id' => $id, 'campaignid' => $campaign->id], 'id', MUST_EXIST);
            $record->id = $id;
            $DB->update_record('ose_dept', $record);
        } else {
            $record->timecreated = $now;
            $record->id = $DB->insert_record('ose_dept', $record);
        }
        $current = self::heads($record->id);
        foreach (array_diff($current, $heads) as $userid) {
            responsibility::remove_department_head($record->id, $userid);
        }
        foreach (array_diff($heads, $current) as $userid) {
            responsibility::add_department_head($record->id, $userid);
        }
        journal::add($campaign->oseid, $campaign->id, $id ? 'dept_updated' : 'dept_created', 'dept', $record->id, [
            'name' => $name,
            'heads' => $heads,
        ]);
        $transaction->allow_commit();

        return $DB->get_record('ose_dept', ['id' => $record->id], '*', MUST_EXIST);
    }

    /**
     * Supprime un département. Refusé tant que des agents ou des sources attendues y sont
     * rattachés : on ne défait pas une affectation sans le voir.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département.
     */
    public static function delete(\stdClass $campaign, int $deptid): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $dept = $DB->get_record('ose_dept', ['id' => $deptid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        if ($DB->record_exists('ose_agent', ['deptid' => $deptid]) || $DB->record_exists('ose_source_def', ['deptid' => $deptid])) {
            throw new \moodle_exception('error:deptinuse', 'mod_ose');
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('ose_dept_head', ['deptid' => $deptid]);
        $DB->delete_records('ose_dept', ['id' => $deptid]);
        journal::add($campaign->oseid, $campaign->id, 'dept_deleted', 'dept', $deptid, ['name' => $dept->name]);
        $transaction->allow_commit();
    }
}
