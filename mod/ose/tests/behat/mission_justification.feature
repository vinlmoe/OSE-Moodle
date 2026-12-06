@mod @mod_ose
Feature: Missions that require a justification before they can be validated
  In order to validate mission hours on solid grounds
  As a manager
  I need some missions to require their mission letter or a description of the activity from the agent

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Marie     | Durand   | manager1@example.com |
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
      | ose  | label     | state       | declarationsdue |
      | ose1 | 2025-2026 | declaration | ##+30 days##    |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture          |
      | ose1 | 2025-2026 | preset:2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
    And the following "mod_ose > declaration lines" exist:
      | ose  | campaign  | agent   | rubric   | data                                   |
      | ose1 | 2025-2026 | Bernard | missions | {"mission": "Tutoring", "eqtd": "4"}   |
      | ose1 | 2025-2026 | Bernard | missions | {"mission": "Open days", "eqtd": "2"}  |

  Scenario: The agent describes the activity required by the mission catalogue
    Given I am on the "Service statements" "mod_ose > Missions" page logged in as manager1
    When I set the following fields to these values:
      | id_missionlabel        | Tutoring                    |
      | id_missioneqtd         | 4                           |
      | Justification required | Description of the activity |
    And I press "Add mission"
    Then I should see "Mission saved."
    And I should see "Description of the activity" in the "Tutoring" "table_row"
    When I am on the "Service statements" "mod_ose > My declaration" page logged in as agent1
    And I click on "Missions" "link" in the ".nav-tabs" "css_element"
    Then I should see "Missing proof" in the "Tutoring" "table_row"
    And I should not see "Missing proof" in the "Open days" "table_row"
    When I click on "Details" "link" in the "Tutoring" "table_row"
    Then I should see "Mission justification"
    And I should see "Until it is written, the line cannot be validated."
    When I set the field "Activity carried out" to "Weekly follow-up of six first-year students"
    And I press "Save proof"
    Then I should see "Proof saved."
    And I should see "Proof provided"
    And I should see "Activity: Weekly follow-up of six first-year students"
    And the field "Activity carried out" matches value "Weekly follow-up of six first-year students"
