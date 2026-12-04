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
 * Structure de la sauvegarde de mod_ose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure d'une activité OSE : l'instance, ses campagnes, leurs départements et sources
 * attendues. Avec les données utilisateur : responsables, déposants, réouvertures et journal.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_ose_activity_structure_step extends backup_activity_structure_step {
    /**
     * Définit la structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $ose = new backup_nested_element('ose', ['id'], ['name', 'intro', 'introformat', 'timecreated', 'timemodified']);

        $campaigns = new backup_nested_element('campaigns');
        $campaign = new backup_nested_element('campaign', ['id'], [
            'label', 'startdate', 'enddate', 'state', 'forecaststate', 'sourcesdue', 'declarationsdue', 'verificationdue',
            'previousid', 'seedoptions', 'statetime', 'stateuser', 'forecasttime', 'forecastuser', 'timecreated',
            'timemodified', 'usermodified',
        ]);

        $depts = new backup_nested_element('depts');
        $dept = new backup_nested_element('dept', ['id'], ['name', 'campus', 'sortorder', 'timecreated', 'timemodified']);
        $heads = new backup_nested_element('heads');
        $head = new backup_nested_element('head', ['id'], ['userid', 'timecreated']);

        $sourcedefs = new backup_nested_element('sourcedefs');
        $sourcedef = new backup_nested_element('sourcedef', ['id'], [
            'sourcetype', 'title', 'depositorid', 'deptid', 'duedate', 'mandatory', 'sortorder', 'timecreated', 'timemodified',
        ]);

        $reopenings = new backup_nested_element('reopenings');
        $reopening = new backup_nested_element('reopening', ['id'], ['userid', 'deadline', 'reason', 'createdby', 'timecreated']);

        $logs = new backup_nested_element('logs');
        $log = new backup_nested_element('log', ['id'], [
            'campaignid', 'userid', 'action', 'objecttype', 'objectid', 'detail', 'timecreated',
        ]);

        $ose->add_child($campaigns);
        $campaigns->add_child($campaign);
        $campaign->add_child($depts);
        $depts->add_child($dept);
        $dept->add_child($heads);
        $heads->add_child($head);
        $campaign->add_child($sourcedefs);
        $sourcedefs->add_child($sourcedef);
        $campaign->add_child($reopenings);
        $reopenings->add_child($reopening);
        $ose->add_child($logs);
        $logs->add_child($log);

        $ose->set_source_table('ose', ['id' => backup::VAR_ACTIVITYID]);
        // Dans l'ordre de création : une campagne est restaurée après celle qu'elle reprend.
        $campaign->set_source_table('ose_campaign', ['oseid' => backup::VAR_PARENTID], 'id ASC');
        $dept->set_source_table('ose_dept', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
        $sourcedef->set_source_table('ose_source_def', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
        if ($userinfo) {
            $head->set_source_table('ose_dept_head', ['deptid' => backup::VAR_PARENTID], 'id ASC');
            $reopening->set_source_table('ose_reopening', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $log->set_source_table('ose_log', ['oseid' => backup::VAR_PARENTID], 'id ASC');
        }

        $campaign->annotate_ids('user', 'stateuser');
        $campaign->annotate_ids('user', 'forecastuser');
        $campaign->annotate_ids('user', 'usermodified');
        $head->annotate_ids('user', 'userid');
        $sourcedef->annotate_ids('user', 'depositorid');
        $reopening->annotate_ids('user', 'userid');
        $reopening->annotate_ids('user', 'createdby');
        $log->annotate_ids('user', 'userid');

        $ose->annotate_files('mod_ose', 'intro', null);

        return $this->prepare_activity_structure($ose);
    }
}
