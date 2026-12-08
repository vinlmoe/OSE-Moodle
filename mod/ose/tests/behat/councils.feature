@mod @mod_ose
Feature: Bodies and elected members kept in the module
  In order to count each meeting with the divisor of the member's status
  As a manager
  I need to list the bodies, their members with their status and term, and feed them into prefilling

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

  Scenario: A manager lists a body and its elected members and feeds them into prefilling
    Given I am on the "Service statements" "mod_ose > Administration" page logged in as manager1
    When I follow "Bodies and elected members"
    Then I should see "No body."
    When I set the field "id_councilname" to "Board of directors"
    And I set the field "id_councilaliases" to "CA; Board"
    And I press "Add body"
    Then I should see "Body saved."
    And I should see "Board of directors" in the ".ose-councils" "css_element"
    When I set the field "id_councilname" to "board"
    And I press "Add body"
    Then I should see "Another body already uses the name \"board\"."
    When I set the field "id_memberagent" to "Bernard Luc"
    And I set the field "id_memberstatus" to "Elu (titulaire ou suppléant)"
    And I set the field "id_councilmandatestart" to "2025-09-01"
    And I set the field "id_councilmandateend" to "2026-06-30"
    And I press "Add member"
    Then I should see "Member saved."
    And I should see "Bernard Luc" in the ".ose-council-members" "css_element"
    And I should see "Elu (titulaire ou suppléant)" in the ".ose-council-members" "css_element"
    And I should see "30 June 2026" in the ".ose-council-members" "css_element"
    When I set the field "id_memberagent" to "Petit Nina"
    And I set the field "id_memberstatus" to "Membre du GT"
    And I set the field "id_councilmandatestart" to "2026-07-01"
    And I set the field "id_councilmandateend" to "2026-01-01"
    And I press "Add member"
    Then I should see "The term ends before it starts."
    And I should not see "Petit Nina" in the ".ose-council-members" "css_element"
    When I press "Feed into prefilling"
    Then I should see "Synchronisation done: a batch was created and awaits your review."

  Scenario: Deleting a body asks for confirmation and removes its members
    Given I am on the "Service statements" "mod_ose > Councils" page logged in as manager1
    When I set the field "id_councilname" to "Studies council"
    And I press "Add body"
    And I set the field "id_memberagent" to "Bernard Luc"
    And I set the field "id_memberstatus" to "Membre du GT"
    And I press "Add member"
    And I click on "Delete" "link" in the "Studies council" "table_row"
    Then I should see "Delete the body \"Studies council\" and its 1 member(s)?"
    When I press "Cancel"
    Then I should see "Bernard Luc" in the ".ose-council-members" "css_element"
    When I click on "Delete" "link" in the "Studies council" "table_row"
    And I press "Continue"
    Then I should see "Body deleted, with its members."
    And I should see "No body."
    And I should see "No member."
