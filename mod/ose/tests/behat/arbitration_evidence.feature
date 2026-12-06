@mod @mod_ose
Feature: The validator arbitrates with decision aids and keeps a sealed evidence file
  In order to justify a manual arbitration years later
  As a validator
  I need to see the situation of the agent when I decide, then find the arbitration sealed with its aids

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent1   | Claire    | Hebrard  | agent1@example.com |
      | director | Anne      | Morel    | director@example.com |
    And the following "courses" exist:
      | fullname      | shortname |
      | Service space | OSE       |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | agent1   | OSE    | student |
      | director | OSE    | teacher |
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
      | ose  | campaign  | lastname | firstname | status | user   | onleave |
      | ose1 | 2025-2026 | Hebrard  | Claire    | EC     | agent1 | 1       |
    And the following "mod_ose > declaration lines" exist:
      | ose  | campaign  | agent   | data                                                                                                                                                                                       | initial |
      | ose1 | 2025-2026 | Hebrard | {"cursus": "IUT", "module": "M1", "intitule": "Chemistry", "heures": "10", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui"} | same    |
    And the following "mod_ose > submitted declarations" exist:
      | ose  | campaign  | agent   |
      | ose1 | 2025-2026 | Hebrard |

  Scenario: A leave arbitration is recorded with its aids, sealed, and read by the direction
    Given I am on the "Service statements" "mod_ose > Verification queue" page logged in as admin
    And I follow "Hebrard Claire"
    When I follow "Manual arbitration"
    Then I should see "Staff member situation"
    And I should see "Decision aids: nothing here is applied."
    When I set the following fields to these values:
      | Arbitration | Leave eqTD (P1)            |
      | Base value  | 12                         |
      | Reason      | Sick leave of four weeks   |
    And I press "Record the arbitration"
    Then I should see "recorded."
    And I should see "Intact" in the "Sick leave of four weeks" "table_row"
    When I click on "File" "link" in the "Sick leave of four weeks" "table_row"
    Then I should see "File of arbitration"
    And I should see "Intact"
    And I should see "Sick leave of four weeks"
    And I should see "Staff member situation"
    And I should see "No supporting document."
    # Le registre signale l'intégrité de chaque arbitrage.
    When I am on the "Service statements" "mod_ose > Manual arbitrations" page
    Then I should see "Intact"
    # La direction lit le dossier sans pouvoir y ajouter de pièce.
    When I am on the "Service statements" "mod_ose > Dashboards" page logged in as director
    And I follow "Manual arbitrations"
    Then I should not see "Revoke the arbitration"
    And I follow "File"
    Then I should see "Intact"
    And I should see "Download the evidence file"
    And I should not see "Add the documents"
