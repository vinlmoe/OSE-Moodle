@mod @mod_ose
Feature: Activity referentials kept in the module
  In order to prefill missions, internship referents and thesis roles without re-typing them
  As a manager
  I need to keep the missions × agents table, feed it into prefilling and read the shared tables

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
      | ose1 | 2025-2026 | collecte |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture          |
      | ose1 | 2025-2026 | preset:2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
      | ose1 | 2025-2026 | Petit    | Nina      | PRAG   |        |

  Scenario: A manager builds the missions table and feeds it into prefilling
    Given I am on the "Service statements" "mod_ose > Administration" page logged in as manager1
    When I follow "Missions"
    Then I should see "No mission in the catalogue."
    When I set the field "id_missionlabel" to "Direction of studies"
    And I set the field "id_missioneqtd" to "48"
    And I press "Add mission"
    Then I should see "Mission saved."
    And I should see "Direction of studies" in the ".ose-missions" "css_element"
    When I set the field "id_assignagent" to "Bernard Luc"
    And I press "Assign"
    Then I should see "Assignment saved."
    And I should see "Bernard Luc" in the ".ose-mission-agents" "css_element"
    And I should see "48" in the ".ose-mission-agents" "css_element"
    When I set the field "id_assignagent" to "Petit Nina"
    And I set the field "id_assigneqtd" to "12"
    And I set the field "id_assigncomment" to "Half year"
    And I press "Assign"
    Then I should see "Petit Nina" in the ".ose-mission-agents" "css_element"
    And I should see "Half year" in the ".ose-mission-agents" "css_element"
    When I press "Feed into prefilling"
    Then I should see "Synchronisation done: a batch was created and awaits your review."
    When I press "Feed into prefilling"
    Then I should see "Synchronisation done: nothing changed since the current batch, no batch was created."

  Scenario: A manager reads the shared tables and a staff member sees only their own rows
    Given I am on the "Service statements" "mod_ose > Shared tables" page logged in as manager1
    Then I should see "Internship referent teachers"
    And I should see "No rows: run the connector synchronisation from the connectors page."
    When I follow "Thesis roles"
    Then I should see "The title of a confidential file is not copied."
    When I am on the "Service statements" "mod_ose > Shared tables" page logged in as agent1
    Then I should see "Internship referent teachers"
    And I should see "You only see your own rows."

  Scenario: A staff member does not reach the missions page
    Given I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    Then I should not see "Missions"
    And I should not see "Feed into prefilling"
