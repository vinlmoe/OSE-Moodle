@mod @mod_ose
Feature: Upstream forecast administration
  In order to prepare the forecast of the next year
  As a manager
  I need to prefill every staff member's forecast after a confirmation

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Anne      | Durand   | manager1@example.com |
      | agent1   | Luc       | Bernard  | agent1@example.com   |
    And the following "courses" exist:
      | fullname      | shortname |
      | Service space | OSE       |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | manager1 | OSE    | editingteacher |
      | agent1   | OSE    | student        |
    And the following "activities" exist:
      | activity | course | name               | idnumber |
      | ose      | OSE    | Service statements | ose1     |
    And the following "mod_ose > campaigns" exist:
      | ose  | label     | state    |
      | ose1 | 2025-2026 | controle |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture          |
      | ose1 | 2025-2026 | preset:2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |

  Scenario: The forecast prefill asks for a confirmation that says how many staff members it touches
    Given I am on the "Service statements" "mod_ose > Upstream forecast" page logged in as manager1
    When I press "Prefill the forecast"
    Then I should see "Prefill the forecast of the 1 staff members of the campaign?"
    When I press "Cancel"
    Then I should not see "lines proposed"
    When I press "Prefill the forecast"
    And I press "Prefill the forecast"
    Then I should see "0 lines proposed"
