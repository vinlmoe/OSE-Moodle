@mod @mod_ose
Feature: Connectors
  In order to take the timetable and the publications from the services that hold them
  As a manager
  I need to see the state of each connector, classify timetable sessions with editable rules and check what was read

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
      | ose  | campaign  | fixture        |
      | ose1 | 2025-2026 | config_sources |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
      | ose1 | 2025-2026 | Petit    | Nina      | PRAG   |        |

  Scenario: A manager sees the connectors and that none is configured yet
    Given I am on the "Service statements" "mod_ose > Administration" page logged in as manager1
    Then I should see "Timetable rules"
    And I should see "Publications review"
    And I should see "Settings versions"
    When I follow "Connectors"
    Then I should see "Timetable (Hyperplanning)"
    And I should see "Publications (HAL)"
    And I should see "Directory"
    And I should see "Not configured"
    And I should not see "Synchronise now: Timetable (Hyperplanning)"
    And I should not see "Synchronise now: Publications (HAL)"
    And I should not see "Synchronise now: Internship referents (StageCompagnon)"
    And I should not see "Synchronise now: Theses (ThesisManager)"
    And I should see "Synchronise now: Module missions"
    When I follow "SLE file import"
    Then I should see "Import the SLE"
    And I should not see "A required parameter"
    And I am on the "Service statements" "mod_ose > Connectors" page
    And I should see "Deposit the \"Extraction HP\" file"
    When I follow "Publications to check and settings"
    Then I should see "No publication to check."
    When I set the field "Staff members always checked by author" to "Petit Nina"
    And I press "Save changes"
    Then I should see "Changes saved"

  Scenario: A manager loads the delivered rules, deposits the extraction file, simulates a rule change and applies it
    Given I am on the "Service statements" "mod_ose > Timetable rules" page logged in as manager1
    Then I should see "No rule: sessions are not classified."
    When I press "Load the rule set 2025-2026"
    Then I should see "It replaces the 0 rule(s) of the campaign."
    When I press "Continue"
    Then I should see "Rules updated."
    And I should see "Every session" in the "6. Sinon" "table_row"
    And I should see "Disabled" in the "7. Formations" "table_row"
    # The fallback file goes through the common import route.
    When I am on the "Service statements" "mod_ose > Connectors" page
    And I press "Deposit the \"Extraction HP\" file"
    And I set the field "Or pasted content" to multiline:
      """
      Durée;Du-Au sur la période;Place;Public;Matière;Enseignant;Salle / véhicule;Mémo
      1h30;12 sept. au 26 sept. 2025;vendredi 08h00;A1;Anatomie;Bernard Luc;Amphi 1;CM
      2h;semaine 40;lundi 08h00;A1;Physiologie;Petit Nina;Salle 3;TD
      """
    And I press "Read the file"
    Then I should see "Preview before import"
    And I should see "Rows ready: 3"
    And I should see "Date not extracted"
    When I press "Deposit this file"
    Then I should see "Deposit saved. Here is its analysis report."
    # Each rule tells how many sessions it classified.
    When I am on the "Service statements" "mod_ose > Timetable rules" page
    Then I should see "3" in the "1. Mémo commençant par CM" "table_row"
    When I click on "Edit" "link" in the "1. Mémo commençant par CM" "table_row"
    And I set the field "Value" to "Lecture"
    And I press "Simulate"
    Then I should see "Out of 3 session(s) of the current batch, this rule would change the hour type of 3"
    And I should see "Nothing is saved yet."
    And I should see "Lecture / Veto" in the "Anatomie" "table_row"
    When I press "Save the rule"
    Then I should see "The current batch was reclassified."
    When I click on "Move down" "button" in the "1. Mémo commençant par CM" "table_row"
    Then I should see "Rules updated. The current batch was reclassified."
    When I click on "Disable" "button" in the "2. Mémo contenant NP" "table_row"
    Then I should see "Disabled" in the "2. Mémo contenant NP" "table_row"
    # The checks list what the import did.
    When I follow "Timetable checks"
    Then I should see "Expanded periods (1)"
    And I should see "Rows not kept (1)"
    And I should see "3" in the "Bernard Luc" "table_row"
    When I follow "Rows not kept (1)"
    Then I should see "Date not extracted"
    # The batch follows the same review cycle as a deposit.
    When I am on the "Service statements" "mod_ose > Sources" page
    Then I should see "connector" in the "Timetable (Hyperplanning)" "table_row"
    When I click on "Check" "link" in the "Timetable (Hyperplanning)" "table_row"
    And I follow "Accept the deposit"
    And I press "Continue"
    Then I should see "Accepted"

  Scenario: A staff member does not reach the connectors
    Given I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    Then I should not see "Administration"
    And I should not see "Connectors"
