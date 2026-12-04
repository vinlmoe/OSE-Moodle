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
 * Générateur de données de test de mod_ose.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\responsibility;

/**
 * Générateur de mod_ose : campagnes, transitions, départements, responsables et sources attendues.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_ose_generator extends testing_module_generator {
    /**
     * Crée une campagne, à l'état « preparation » ou amenée à l'état demandé.
     *
     * @param stdClass|int $ose Instance du module (ou son identifiant).
     * @param array $record Champs à surcharger : label, startdate, enddate, échéances, previousid, state.
     * @param string[] $seedoptions Reprises demandées (voir campaign_seeder).
     * @return stdClass La campagne.
     */
    public function create_campaign($ose, array $record = [], array $seedoptions = []): stdClass {
        global $DB;

        $ose = is_object($ose) ? $ose : $DB->get_record('ose', ['id' => $ose], '*', MUST_EXIST);
        $count = $DB->count_records('ose_campaign', ['oseid' => $ose->id]);
        $year = 2025 + $count;
        $record = array_merge([
            'label' => $year . '-' . ($year + 1),
            'startdate' => make_timestamp($year, 9, 1),
            'enddate' => make_timestamp($year + 1, 8, 31),
            'state' => campaign_manager::STATE_PREPARATION,
        ], $record);

        $campaign = campaign_manager::create($ose, (object) $record, $seedoptions);
        return $this->transition($campaign, $record['state']);
    }

    /**
     * Fait avancer le réalisé d'une campagne, étape par étape, jusqu'à l'état demandé.
     *
     * @param stdClass $campaign Campagne.
     * @param string $to État à atteindre, au-delà de l'état en cours.
     * @return stdClass La campagne à jour.
     */
    public function transition(stdClass $campaign, string $to): stdClass {
        $target = array_search($to, campaign_manager::STATES, true);
        $current = array_search($campaign->state, campaign_manager::STATES, true);
        if ($target === false || $target < $current) {
            throw new coding_exception('The generator only moves a campaign forward to a known state.');
        }
        for ($index = $current; $index < $target; $index++) {
            $campaign = campaign_manager::transition(
                $campaign->id,
                campaign_manager::STATES[$index],
                campaign_manager::STATES[$index + 1]
            );
        }
        return $campaign;
    }

    /**
     * Crée un département dans une campagne.
     *
     * @param stdClass|int $campaign Campagne (ou son identifiant).
     * @param array $record Champs à surcharger : name, campus, sortorder.
     * @return stdClass Le département.
     */
    public function create_dept($campaign, array $record = []): stdClass {
        global $DB;

        $campaignid = is_object($campaign) ? $campaign->id : $campaign;
        $record = array_merge([
            'campaignid' => $campaignid,
            'name' => 'Département ' . ($DB->count_records('ose_dept', ['campaignid' => $campaignid]) + 1),
            'campus' => 'Veto',
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ], $record);
        $id = $DB->insert_record('ose_dept', (object) $record);
        return $DB->get_record('ose_dept', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Désigne une personne responsable d'un département.
     *
     * @param stdClass|int $dept Département (ou son identifiant).
     * @param int $userid Personne.
     */
    public function create_dept_head($dept, int $userid): void {
        responsibility::add_department_head(is_object($dept) ? $dept->id : $dept, $userid);
    }

    /**
     * Crée une source attendue dans une campagne.
     *
     * @param stdClass|int $campaign Campagne (ou son identifiant).
     * @param array $record Champs à surcharger : sourcetype, title, depositorid, deptid, duedate, mandatory.
     * @return stdClass La définition de source.
     */
    public function create_source_def($campaign, array $record = []): stdClass {
        global $DB;

        $campaignid = is_object($campaign) ? $campaign->id : $campaign;
        $record = array_merge([
            'campaignid' => $campaignid,
            'sourcetype' => 'S8',
            'title' => 'Source ' . ($DB->count_records('ose_source_def', ['campaignid' => $campaignid]) + 1),
            'depositorid' => null,
            'deptid' => null,
            'duedate' => 0,
            'mandatory' => 1,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ], $record);
        $id = $DB->insert_record('ose_source_def', (object) $record);
        return $DB->get_record('ose_source_def', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Crée un agent dans une campagne.
     *
     * @param stdClass|int $campaign Campagne (ou son identifiant).
     * @param array $record Champs à surcharger (ceux de la table ose_agent).
     * @return stdClass L'agent.
     */
    public function create_agent($campaign, array $record = []): stdClass {
        global $DB, $USER;

        $campaignid = is_object($campaign) ? $campaign->id : $campaign;
        $rank = $DB->count_records('ose_agent', ['campaignid' => $campaignid]) + 1;
        $record = array_merge([
            'campaignid' => $campaignid,
            'userid' => null,
            'hrid' => '',
            'lastname' => 'Agent' . $rank,
            'firstname' => 'Test',
            'shortname' => '',
            'email' => '',
            'campus' => '',
            'status' => 'EC',
            'corps' => '',
            'discipline' => '',
            'deptid' => null,
            'parttime' => 0,
            'quota' => 100,
            'januaryentry' => 0,
            'onleave' => 0,
            'leavestart' => 0,
            'leaveend' => 0,
            'leaveeqtd' => null,
            'included' => 1,
            'exclusionreason' => '',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $USER->id,
        ], $record);
        $id = $DB->insert_record('ose_agent', (object) $record);
        return $DB->get_record('ose_agent', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Paramétrage de test livré avec les fixtures.
     *
     * @param string $fixture Nom du fichier, sans extension.
     * @return array
     */
    public function config_fixture(string $fixture = 'config_demo'): array {
        global $CFG;

        return config_manager::import_json(file_get_contents($CFG->dirroot . '/mod/ose/tests/fixtures/' . $fixture . '.json'));
    }

    /**
     * Enregistre une version du paramétrage d'une campagne.
     *
     * @param stdClass $campaign Campagne.
     * @param array|null $content Paramétrage ; par défaut, la fixture de démonstration.
     * @param string $reason Motif.
     * @return stdClass La version.
     */
    public function create_config(stdClass $campaign, ?array $content = null, string $reason = 'Test'): stdClass {
        return config_manager::save_version(
            $campaign,
            $content ?? $this->config_fixture(),
            config_manager::current_version($campaign->id),
            $reason
        );
    }
}
