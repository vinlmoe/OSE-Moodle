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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Pas Behat propres à mod_ose : navigation vers les pages d'une activité.
 *
 * Usage : « I am on the "Nom de l'activité" "mod_ose > Campaign" page logged in as manager1 ».
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_ose extends behat_base {
    /**
     * Pages d'une activité, désignée par son nom ou son idnumber.
     *
     * Types reconnus : Activity (page d'arrivée), Campaign (suivi de la campagne), New campaign,
     * Administration, Dashboards, Log, Agents, Departments, Parameters, Parameter versions, Names,
     * My deposits, Sources, Expected sources, Emails, Connectors, Timetable rules, Timetable checks,
     * Publications, Reassign, Pre-filling, My declaration, Declarations, My department, Forecast summary,
     * Full recalculation, Verification, Verification queue, Confirmation requests, My confirmation requests,
     * Manual arbitrations, Arbitration by rule, Decision history, My individual OSE, Individual OSE publication, Payment bilan,
     * Exports, Framework, Claims, Missions, Shared tables, Upstream forecast.
     *
     * @param string $type Type de page.
     * @param string $identifier Nom ou idnumber de l'activité.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $pages = [
            'activity' => 'view.php',
            'campaign' => 'campaign.php',
            'new campaign' => 'campaign_new.php',
            'administration' => 'administration.php',
            'dashboards' => 'dashboard.php',
            'log' => 'journal.php',
            'agents' => 'agents.php',
            'departments' => 'departments.php',
            'parameters' => 'parameters.php',
            'parameter versions' => 'parameters_versions.php',
            'names' => 'names.php',
            'my deposits' => 'deposits.php',
            'sources' => 'sources.php',
            'expected sources' => 'source_definitions.php',
            'emails' => 'notifications.php',
            'connectors' => 'connectors.php',
            'timetable rules' => 'hp_rules.php',
            'timetable checks' => 'hp_controls.php',
            'publications' => 'hal_review.php',
            'reassign' => 'reassign.php',
            'pre-filling' => 'prefill.php',
            'my declaration' => 'declaration.php',
            'declarations' => 'declarations.php',
            'my department' => 'department.php',
            'forecast summary' => 'forecast.php',
            'full recalculation' => 'recalc.php',
            'verification' => 'verification.php',
            'verification queue' => 'verify_queue.php',
            'ready agents' => 'verify_ready.php',
            'confirmation requests' => 'verify_requests.php',
            'my confirmation requests' => 'confirm_answer.php',
            'manual arbitrations' => 'arbitrations.php',
            'arbitration by rule' => 'arbitrate_rule.php',
            'decision history' => 'verify_history.php',
            'my individual ose' => 'individual.php',
            'individual ose publication' => 'individual_publish.php',
            'payment bilan' => 'bilan.php',
            'exports' => 'exports.php',
            'framework' => 'referential.php',
            'claims' => 'claims.php',
            'missions' => 'missions.php',
            'shared tables' => 'activity_tables.php',
            'upstream forecast' => 'plan_admin.php',
        ];
        $key = strtolower($type);
        if (!isset($pages[$key])) {
            throw new Exception('Unrecognised mod_ose page type "' . $type . '"');
        }
        $cm = $this->get_cm_by_activity_name('ose', $identifier);
        return new moodle_url('/mod/ose/' . $pages[$key], ['id' => $cm->id]);
    }
}
