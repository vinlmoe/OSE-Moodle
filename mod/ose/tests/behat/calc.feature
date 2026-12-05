@mod @mod_ose
Feature: Results follow the parameters, and a full recalculation waits for the manager's confirmation
  In order to apply new parameters without surprises
  As a campaign manager
  I need to read the before/after report of a full recalculation before anything is replaced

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
      | ose  | label     | state       | declarationsdue |
      | ose1 | 2025-2026 | declaration | ##+30 days##    |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture          |
      | ose1 | 2025-2026 | preset:2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
    And the following "mod_ose > declaration lines" exist:
      | ose  | campaign  | agent   | data                                                                                                                                                                                     |
      | ose1 | 2025-2026 | Bernard | {"cursus": "IUT", "module": "M1", "intitule": "Chemistry", "heures": "10", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui", "previsionnel": "Oui"} |

  Scenario: A manager starts a full recalculation, reads its report, then confirms it
    Given I am on the "Service statements" "mod_ose > Full recalculation" page logged in as manager1
    Then I should see "No full recalculation for this campaign."
    When I click on "Start a full recalculation" "link"
    And I press "Start a full recalculation"
    Then I should see "Recalculation started: it runs in the background."
    And I should see "Queued"
    When I run all adhoc tasks
    And I am on the "Service statements" "mod_ose > Full recalculation" page
    Then I should see "Report to confirm"
    And I should see "The report awaits your confirmation: nothing is replaced until it is confirmed."
    And I should see "1" in the "Agents with a changed result" "table_row"
    When I click on "Confirm and replace" "link"
    And I press "Confirm and replace"
    Then I should see "Report confirmed: the differences are applied in the background."
    When I run all adhoc tasks
    And I am on the "Service statements" "mod_ose > Full recalculation" page
    Then I should see "Applied"
    And I should not see "Confirm and replace"

  Scenario: A manager discards a recalculation, and an agent cannot reach the page
    Given I am on the "Service statements" "mod_ose > Full recalculation" page logged in as manager1
    And I click on "Start a full recalculation" "link"
    And I press "Start a full recalculation"
    And I run all adhoc tasks
    And I am on the "Service statements" "mod_ose > Full recalculation" page
    When I click on "Discard this recalculation" "link"
    And I press "Discard this recalculation"
    Then I should see "Recalculation discarded: nothing was replaced."
    And I should see "Discarded"
    And I log out
    And I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    Then I should not see "Full recalculation"

  Scenario: An agent opens the detail of an indicator of their summary
    Given I am on the "Service statements" "mod_ose > My declaration" page logged in as agent1
    When I click on "10" "link" in the "eqTD réalisés des cours, tous contextes" "table_row"
    Then I should see "eqTD réalisés des cours, tous contextes"
    And I should see "SOMME_SI"
    And I should see "Calculated with version 1 of the parameters."
