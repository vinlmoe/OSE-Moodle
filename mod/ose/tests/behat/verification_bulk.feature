@mod @mod_ose
Feature: The validator validates the ready agents in bulk and chains the agents one after the other
  In order to close the verification of a whole faculty in a reasonable time
  As a validator
  I need to validate the ready agents in bulk and move from one agent to the next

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
      | ose  | label     | state        |
      | ose1 | 2025-2026 | verification |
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
      | ose1 | 2025-2026 | Martin  |

  Scenario: The validator validates a selection, then all the ready agents of the filter
    Given I am on the "Service statements" "mod_ose > Ready agents" page logged in as admin
    Then I should see "2 agent(s) ready to validate."
    When I set the field "Select Bernard Luc" to "1"
    And I press "Validate the selection"
    Then I should see "1 agent(s) will be validated."
    And I should see "Bernard Luc"
    When I press "Validate the agents"
    Then I should see "1 agent(s) validated."
    And I should see "1 agent(s) ready to validate."
    And I should see "Martin Anne"
    And "Bernard Luc" "link" should not exist
    When I press "Validate all the ready agents of the filter (1)"
    Then I should see "1 agent(s) will be validated."
    When I press "Validate the agents"
    Then I should see "1 agent(s) validated."
    And I should see "No agent is ready to validate."

  Scenario: The validator moves to the next agent and is taken to the next ready agent after a validation
    Given I am on the "Service statements" "mod_ose > Ready agents" page logged in as admin
    When I follow "Bernard Luc"
    Then I should see "Verification of Bernard Luc"
    When I follow "Next agent"
    Then I should see "Verification of Martin Anne"
    When I follow "Validate the agent"
    And I press "Validate the agent"
    Then I should see "Next agent ready to validate."
    And I should see "Verification of Bernard Luc"
    When I follow "Back to the queue"
    Then I should see "1 agent(s) ready to validate."
