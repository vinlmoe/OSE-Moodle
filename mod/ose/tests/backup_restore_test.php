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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests de l'aller-retour sauvegarde / restauration d'une activité qui porte deux campagnes.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \backup_ose_activity_structure_step
 * @covers    \restore_ose_activity_structure_step
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Sauvegarde un cours et le restaure dans un nouveau cours.
     *
     * @param \stdClass $course Cours à copier.
     * @param bool $userinfo Avec les données utilisateur.
     * @return int Identifiant du nouveau cours.
     */
    private function backup_and_restore(\stdClass $course, bool $userinfo): int {
        global $USER, $CFG;

        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        // Le dossier de la sauvegarde est gardé pour être restauré tel quel.
        $CFG->keeptempdirectoriesonbackup = true;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($userinfo);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Copie', 'copie' . $course->id, $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value($userinfo);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * Prépare une activité à deux campagnes, la seconde reprenant la première.
     *
     * @return array [cours, instance, agent].
     */
    private function prepare(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $agent = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course, 'name' => 'OSE']);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');

        $first = $generator->create_campaign($ose, ['label' => '2024-2025', 'state' => 'verification']);
        $dept = $generator->create_dept($first, ['name' => 'Clinique']);
        $generator->create_dept_head($dept, $agent->id);
        $generator->create_source_def($first, ['title' => 'Planning', 'deptid' => $dept->id]);
        $generator->create_source_def($first, ['title' => 'Missions', 'depositorid' => $agent->id]);
        \mod_ose\local\campaign_manager::reopen_declaration($first->id, $agent->id, time() + DAYSECS, 'Oubli');
        $first = $generator->transition($first, 'validee');
        \mod_ose\local\campaign_manager::forecast_transition($first->id, 'ferme', 'ouvert');
        $generator->create_campaign(
            $ose,
            ['label' => '2025-2026', 'previousid' => $first->id, 'state' => 'collecte'],
            ['departments', 'sourcedefs']
        );

        return [$course, $ose, $agent];
    }

    /**
     * Avec les données utilisateur : rien ne se perd, et la copie désigne ses propres objets.
     */
    public function test_roundtrip_with_user_data(): void {
        global $DB;

        [$course, $ose, $agent] = $this->prepare();
        $newcourseid = $this->backup_and_restore($course, true);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertNotEquals($ose->id, $copy->id);
        $campaigns = $DB->get_records('ose_campaign', ['oseid' => $copy->id], 'startdate');
        $this->assertCount(2, $campaigns);
        [$first, $second] = array_values($campaigns);

        $this->assertSame('2024-2025', $first->label);
        $this->assertSame('validee', $first->state);
        $this->assertSame('ouvert', $first->forecaststate);
        $this->assertSame('collecte', $second->state);
        // La seconde campagne reprend la copie de la première, pas l'originale.
        $this->assertEquals($first->id, $second->previousid);

        foreach ([$first, $second] as $campaign) {
            $dept = $DB->get_record('ose_dept', ['campaignid' => $campaign->id], '*', MUST_EXIST);
            $this->assertTrue($DB->record_exists('ose_dept_head', ['deptid' => $dept->id, 'userid' => $agent->id]));
            $planning = $DB->get_record('ose_source_def', ['campaignid' => $campaign->id, 'title' => 'Planning'], '*', MUST_EXIST);
            $this->assertEquals($dept->id, $planning->deptid);
            $this->assertEquals($agent->id, $DB->get_field('ose_source_def', 'depositorid', ['campaignid' => $campaign->id,
                'title' => 'Missions']));
        }
        $this->assertTrue($DB->record_exists('ose_reopening', ['campaignid' => $first->id, 'userid' => $agent->id]));

        // Le journal suit, rattaché aux campagnes de la copie.
        $this->assertSame(
            $DB->count_records('ose_log', ['oseid' => $ose->id]),
            $DB->count_records('ose_log', ['oseid' => $copy->id])
        );
        $this->assertSame(0, $DB->count_records_select(
            'ose_log',
            'oseid = ? AND campaignid NOT IN (?, ?)',
            [$copy->id, $first->id, $second->id]
        ));

        // L'original n'a pas bougé.
        $this->assertSame(2, $DB->count_records('ose_campaign', ['oseid' => $ose->id]));
    }

    /**
     * Sans les données utilisateur : la structure seule, sans personne.
     */
    public function test_roundtrip_without_user_data(): void {
        global $DB;

        [$course] = $this->prepare();
        $newcourseid = $this->backup_and_restore($course, false);

        $copy = $DB->get_record('ose', ['course' => $newcourseid], '*', MUST_EXIST);
        $campaignids = $DB->get_fieldset_select('ose_campaign', 'id', 'oseid = ?', [$copy->id]);
        $this->assertCount(2, $campaignids);
        [$insql, $params] = $DB->get_in_or_equal($campaignids);

        $this->assertSame(2, $DB->count_records_select('ose_dept', "campaignid $insql", $params));
        $this->assertSame(4, $DB->count_records_select('ose_source_def', "campaignid $insql", $params));
        $this->assertSame(0, $DB->count_records_select('ose_source_def', "campaignid $insql AND depositorid IS NOT NULL", $params));
        $this->assertSame(0, $DB->count_records_select('ose_reopening', "campaignid $insql", $params));
        $this->assertSame(0, $DB->count_records('ose_log', ['oseid' => $copy->id]));
        $this->assertSame(0, $DB->count_records_select(
            'ose_dept_head',
            "deptid IN (SELECT id FROM {ose_dept} WHERE campaignid $insql)",
            $params
        ));
        $this->assertSame(0, $DB->count_records_select(
            'ose_campaign',
            "id $insql AND (stateuser <> 0 OR usermodified <> 0)",
            $params
        ));
    }

    /**
     * Supprimer l'activité emporte tout ce qu'elle porte.
     */
    public function test_delete_instance(): void {
        global $DB;

        [, $ose] = $this->prepare();
        course_delete_module($ose->cmid);

        foreach (['ose', 'ose_campaign', 'ose_dept', 'ose_dept_head', 'ose_source_def', 'ose_reopening', 'ose_log'] as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
    }
}
