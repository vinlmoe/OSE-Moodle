@mod @mod_ose
Feature: The manager lands on her pending actions and sees why a change of state is blocked
  In order to know what waits for me and what a change of state implies
  As a manager
  I need a list of my pending actions and transitions that tell their obstacles and their effects

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent1   | Luc       | Bernard  | agent1@example.com |
      | agent2   | Anne      | Martin   | agent2@example.com |
    And the following "courses" exist:
      | fullname      | shortname |
      | Service space | OSE       |
    And the following "course enrolments" exist:
      | user   | course | role    |
      | agent1 | OSE    | student |
      | agent2 | OSE    | student |
    And the following "activities" exist:
      | activity | course | name               | idnumber |
      | ose      | OSE    | Service statements | ose1     |
    And the following "mod_ose > campaigns" exist:
      | ose  | label     | state       |
      | ose1 | 2025-2026 | declaration |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture          |
      | ose1 | 2025-2026 | preset:2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
      | ose1 | 2025-2026 | Martin   | Anne      | EC     | agent2 |
    And the following "mod_ose > declaration lines" exist:
      | ose  | campaign  | agent   | data                                                                                                                                                                                       | initial |
      | ose1 | 2025-2026 | Bernard | {"cursus": "IUT", "module": "M1", "intitule": "Chemistry", "heures": "10", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui"} | same    |
      | ose1 | 2025-2026 | Martin  | {"cursus": "IUT", "module": "M2", "intitule": "Physics", "heures": "6", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui"}    | same    |
    And the following "mod_ose > submitted declarations" exist:
      | ose  | campaign  | agent   |
      | ose1 | 2025-2026 | Bernard |
    And the following "mod_ose > unmatched names" exist:
      | ose  | campaign  | name          | source    |
      | ose1 | 2025-2026 | Durand Pierre | Timetable |

  Scenario: The manager opens a pending action from her landing page
    Given I am on the "Service statements" "mod_ose > Campaign" page logged in as admin
    Then I should see "My actions"
    And I should see "1" in the "Names to match" "table_row"
    When I click on "Open" "link" in the "Names to match" "table_row"
    Then I should see "Durand Pierre"

  Scenario: A blocked transition says why, and a possible one announces its effects
    Given I am on the "Service statements" "mod_ose > Campaign" page logged in as admin
    Then I should see "Not possible yet: Declarations have already been submitted"
    And "Go back to \"Control\"" "link" should not exist
    When I follow "Move on to \"Verification\""
    Then I should see "1 declaration(s) not submitted by their agent will be closed as they stand."
