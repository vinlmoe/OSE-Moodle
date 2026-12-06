@mod @mod_ose
Feature: The validator settles a particular rule for every staff member concerned at once
  In order to treat similar cases the same way without opening each staff member
  As a validator
  I need to arbitrate a rule P1 to P4 on one page, each staff member keeping their own sealed arbitration

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent1   | Claire    | Hebrard  | agent1@example.com |
      | agent2   | Paul      | Martin   | agent2@example.com |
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
      | ose  | campaign  | lastname | firstname | status | user   | onleave |
      | ose1 | 2025-2026 | Hebrard  | Claire    | EC     | agent1 | 1       |
      | ose1 | 2025-2026 | Martin   | Paul      | EC     | agent2 | 1       |
    And the following "mod_ose > declaration lines" exist:
      | ose  | campaign  | agent   | data                                                                                                                                                                                       | initial |
      | ose1 | 2025-2026 | Hebrard | {"cursus": "IUT", "module": "M1", "intitule": "Chemistry", "heures": "10", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui"} | same    |
      | ose1 | 2025-2026 | Martin  | {"cursus": "IUT", "module": "M2", "intitule": "Physics", "heures": "8", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui"}   | same    |
    And the following "mod_ose > submitted declarations" exist:
      | ose  | campaign  | agent   |
      | ose1 | 2025-2026 | Hebrard |
      | ose1 | 2025-2026 | Martin  |
    And the following "mod_ose > prefill proposals" exist:
      | ose  | campaign  | agent   | kind | data                                                                                             |
      | ose1 | 2025-2026 | Hebrard | p1   | {"start": "2025-11-03", "end": "2025-11-30", "days": 28, "planned": 8, "weekly": 24}            |
      | ose1 | 2025-2026 | Martin  | p1   | {"start": "2026-02-02", "end": "2026-02-15", "days": 14, "planned": 4, "weekly": 12}            |

  Scenario: Two leaves are settled on one page, each recorded and sealed on its own
    Given I am on the "Service statements" "mod_ose > Verification" page logged in as admin
    When I follow "Arbitration by rule"
    Then I should see "P1 · Leave (2)"
    And I should see "Hebrard Claire"
    And I should see "Martin Paul"
    # Rien n'est prérempli : sans case cochée, rien n'est enregistré.
    When I press "Check before recording"
    Then I should see "Tick at least one staff member."
    When I set the following fields to these values:
      | Arbitrate Hebrard Claire | 1                              |
      | Value for Hebrard Claire | 12                             |
      | Arbitrate Martin Paul    | 1                              |
      | Value for Martin Paul    | 6                              |
      | Reason for Martin Paul   | Certificate of February        |
      | Common reason            | Sick leave, certificate kept   |
    And I press "Check before recording"
    Then I should see "2 arbitration(s) for the rule"
    And I should see "Certificate of February" in the "Martin Paul" "table_row"
    And I should see "Sick leave, certificate kept" in the "Hebrard Claire" "table_row"
    When I press "Record the arbitrations"
    Then I should see "2 arbitration(s) recorded."
    # Chaque agent a son arbitrage, scellé, avec la mention du lot.
    When I am on the "Service statements" "mod_ose > Manual arbitrations" page
    Then I should see "Certificate of February"
    And I should see "Intact" in the "Sick leave, certificate kept" "table_row"
    When I click on "File" "link" in the "Sick leave, certificate kept" "table_row"
    Then I should see "Decided in an arbitration by rule (P1 · Leave) covering 2 staff member(s)"

  Scenario: The grid is filled from a workbook pasted from Excel, then a decision in force is replaced
    Given I am on the "Service statements" "mod_ose > Arbitration by rule" page logged in as admin
    Then I should see "Export to Excel"
    When I follow "Import from Excel"
    And I set the field "Or content pasted from the spreadsheet" to multiline:
      """
      Staff member;Arbitrate (yes / no);Value;Reason;Last arbitration known
      Hebrard Claire;yes;12;Certificate of November;0
      Martin Paul;no;;;0
      Nobody Known;yes;3;Unknown;0
      """
    And I press "Read the workbook"
    # Le classeur ne fait que remplir la grille.
    Then I should see "Workbook read: 1 staff member(s) ticked."
    And I should see "benchmark « Nobody Known » unknown"
    And the field "Value for Hebrard Claire" matches value "12"
    And the field "Reason for Hebrard Claire" matches value "Certificate of November"
    When I press "Check before recording"
    And I press "Record the arbitrations"
    Then I should see "1 arbitration(s) recorded."
    # Une nouvelle décision remplace la précédente, qui reste au registre, annulée.
    When I set the following fields to these values:
      | Arbitrate Hebrard Claire | 1                  |
      | Value for Hebrard Claire | 10                 |
      | Reason for Hebrard Claire | Corrected certificate |
    And I press "Check before recording"
    Then I should see "Replaces"
    When I press "Record the arbitrations"
    Then I should see "1 arbitration(s) recorded."
    When I am on the "Service statements" "mod_ose > Manual arbitrations" page
    Then I should see "Revoked" in the "Certificate of November" "table_row"
    And I should see "In force" in the "Corrected certificate" "table_row"
