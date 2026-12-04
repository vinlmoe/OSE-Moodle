@mod @mod_ose
Feature: Staff members, departments and name matching
  In order to prepare a campaign
  As a manager
  I need to keep the staff list and the departments, import the SLE and match the names it does not recognise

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
      | ose  | label     |
      | ose1 | 2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   | hrid |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 | A001 |
      | ose1 | 2025-2026 | Petit    | Nina      | PRAG   |        |      |

  Scenario: A manager creates a department and assigns a staff member to it
    Given I am on the "Service statements" "mod_ose > Departments" page logged in as manager1
    Then I should see "No department is defined for this campaign"
    When I follow "Add a department"
    And I set the field "Name" to "Alpha"
    And I set the field "First head" to "Anne Durand"
    And I press "Save changes"
    Then I should see "Department \"Alpha\" saved"
    And I should see "Anne Durand" in the "Alpha" "table_row"
    When I am on the "Service statements" "mod_ose > Agents" page
    Then I should see "2 included staff member(s) without a department"
    When I click on "Edit" "link" in the "Bernard" "table_row"
    And I set the field "Department" to "Alpha"
    And I press "Save changes"
    Then I should see "Staff member saved"
    And I should see "Alpha" in the "Bernard" "table_row"
    And I should see "1 included staff member(s) without a department"

  Scenario: A manager imports the SLE and reconciles a line the list does not know
    Given I am on the "Service statements" "mod_ose > Agents" page logged in as manager1
    When I follow "Import the SLE"
    And I set the field "Or pasted content" to multiline:
      """
      Prénom;NOM;etpt;Identifiant;Nature du temps de travail
      Luc;BERNARD;0,8;A001;Temps partiel

      Nina;PETIT;1;A002;Temps plein
      Nino;PETTIT;1;A003;Temps plein
      """
    And I press "Read the file"
    Then I should see "Preview before import"
    And I should see "To create: 0; to update: 2; unchanged: 0; to reconcile: 1; in error: 0"
    And I should see "Update" in the "BERNARD Luc" "table_row"
    And I should see "To reconcile" in the "PETTIT Nino" "table_row"
    When I press "Confirm the import"
    Then I should see "Import completed"
    And I should see "In the SLE only (1)"
    And I should see "PETTIT Nino"
    And I should see "In the staff list only (0)"
    When I am on the "Service statements" "mod_ose > Agents" page
    Then I should see "80" in the "Bernard" "table_row"

  Scenario: Unrecognised column headings are mapped by hand and the choice is remembered
    Given I am on the "Service statements" "mod_ose > Agents" page logged in as manager1
    When I follow "Import the SLE"
    And I set the field "Or pasted content" to multiline:
      """
      Code;Patronyme;Petit nom;Taux
      A001;BERNARD;Luc;0,5
      """
    And I press "Read the file"
    Then I should see "Column mapping"
    When I set the field "Identifier" to "Code"
    And I set the field "Last name" to "Patronyme"
    And I set the field "First name" to "Petit nom"
    And I set the field "FTE" to "Taux"
    And I press "Save the mapping"
    Then I should see "Preview before import"
    And I should see "Update" in the "BERNARD Luc" "table_row"
    When I press "Confirm the import"
    Then I should see "Import completed"
    When I am on the "Service statements" "mod_ose > Agents" page
    And I follow "Import the SLE"
    And I set the field "Or pasted content" to multiline:
      """
      Taux;Code;Patronyme;Petit nom
      1;A001;BERNARD;Luc
      """
    And I press "Read the file"
    Then I should see "Preview before import"
    And I should not see "Column mapping"

  Scenario: A manager links an unrecognised name to a staff member, which creates a reusable alias
    Given the following "mod_ose > unmatched names" exist:
      | ose  | campaign  | name        | source   | line |
      | ose1 | 2025-2026 | Nino Pettit | Planning | L12  |
    And I am on the "Service statements" "mod_ose > Names" page logged in as manager1
    Then I should see "Planning" in the "Nino Pettit" "table_row"
    And I should see "L12" in the "Nino Pettit" "table_row"
    When I click on "Match a name" "link" in the "Nino Pettit" "table_row"
    Then I should see "was not recognised"
    When I set the field "Decision" to "Staff member of the campaign"
    And I set the field "Staff member" to "Petit Nina (proposed)"
    And I press "Save the decision"
    Then I should see "Decision saved"
    And I should see "No name to match"
    When I follow "Aliases"
    Then I should see "Petit Nina" in the "NINO PETTIT" "table_row"

  Scenario: The names to match are reached from the administration page
    Given I am on the "Service statements" "mod_ose > Administration" page logged in as manager1
    When I follow "Names to match"
    Then I should see "No name to match"
    When I follow "Aliases"
    Then I should see "No alias is recorded for this campaign"

  Scenario: An import without file nor pasted content is refused with a message
    Given I am on the "Service statements" "mod_ose > Agents" page logged in as manager1
    When I follow "Import the teacher list"
    And I press "Read the file"
    Then I should see "Upload a file or paste its content"

  Scenario: Only the head of a department reads the colleagues of that department
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent2   | Zoé       | Martin   | agent2@example.com |
    And the following "course enrolments" exist:
      | user   | course | role    |
      | agent2 | OSE    | student |
    And the following "mod_ose > departments" exist:
      | ose  | campaign  | name  |
      | ose1 | 2025-2026 | Alpha |
      | ose1 | 2025-2026 | Beta  |
    And the following "mod_ose > department heads" exist:
      | ose  | campaign  | department | user   |
      | ose1 | 2025-2026 | Alpha      | agent1 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | department |
      | ose1 | 2025-2026 | Roux     | Marc      | EC     | Alpha      |
      | ose1 | 2025-2026 | Blanc    | Lise      | EC     | Beta       |
    When I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    And I follow "My department"
    Then I should see "Alpha"
    And I should see "Roux Marc"
    And I should not see "Blanc Lise"
    And I should not see "Petit Nina"
    When I am on the "Service statements" "mod_ose > Activity" page logged in as agent2
    Then "My department" "link" should not exist
