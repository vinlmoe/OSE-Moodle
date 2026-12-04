@mod @mod_ose
Feature: Correct a deposit online and reassign lines attributed to the wrong person
  In order to keep the deposited courses right without redoing a file
  As a department head
  I need to edit, delete and add rows of a deposit online, and give lines back to the right person

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Anne      | Durand   | manager1@example.com |
      | head1    | Hugo      | Marin    | head1@example.com    |
      | agent1   | Luc       | Bernard  | agent1@example.com   |
    And the following "courses" exist:
      | fullname      | shortname |
      | Service space | OSE       |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | manager1 | OSE    | editingteacher |
      | head1    | OSE    | student        |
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
    And the following "mod_ose > departments" exist:
      | ose  | campaign  | name  |
      | ose1 | 2025-2026 | Alpha |
    And the following "mod_ose > department heads" exist:
      | ose  | campaign  | department | user  |
      | ose1 | 2025-2026 | Alpha      | head1 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
      | ose1 | 2025-2026 | Petit    | Nina      | PRAG   |        |
    And the following "mod_ose > source definitions" exist:
      | ose  | campaign  | title               | sourcetype | department |
      | ose1 | 2025-2026 | Partner courses     | S1         | Alpha      |

  Scenario: A department head corrects a deposited file online: a row is fixed, one deleted, one added
    Given I am on the "Service statements" "mod_ose > My deposits" page logged in as head1
    And I click on "Deposit" "link" in the "Partner courses" "table_row"
    And I set the field "Or pasted content" to multiline:
      """
      Agent;Title;Date;Hours;Hour type
      Bernard Luc;Anatomy;12/11/2025;4;Magistral
      Bernard Luc;Biostatistics;03/02/2026;two;Dirigé
      Petit Nina;Seminar;17/03/2026;3;Dirigé
      """
    And I press "Read the file"
    And I press "Deposit this file"
    Then I should see "Deposit saved. Here is its analysis report."
    When I follow "Correct or complete online"
    Then I should see "The grid shows the 3 row(s) of the deposit"
    And I should see "1 row(s) have remarks"
    And the field with xpath "//input[@name='f_title[1]']" matches value "Biostatistics"
    When I set the field with xpath "//input[@name='f_hours[1]']" to "2"
    And I set the field with xpath "//input[@name='del[2]']" to "1"
    And I set the field with xpath "//input[@name='f_agent[3]']" to "Unknown Person"
    And I set the field with xpath "//input[@name='f_title[3]']" to "Statistics"
    And I set the field with xpath "//input[@name='f_date[3]']" to "10/03/2026"
    And I set the field with xpath "//input[@name='f_hours[3]']" to "1"
    And I set the field with xpath "//input[@name='f_hourtype[3]']" to "Pratique"
    And I press "Save and check"
    Then I should see "Draft saved and checked. Nothing has been deposited yet."
    And I should see "Name not recognised: \"Unknown Person\""
    And the field with xpath "//input[@name='f_title[2]']" matches value "Statistics"
    When I set the field with xpath "//input[@name='f_agent[2]']" to "Petit Nina"
    And I press "Deposit"
    Then I should see "Deposit saved. Here is its analysis report."
    And I should see "online entry"
    And I should see "No line to review."
    When I follow "Show all lines"
    Then I should see "Hours : 2" in the "Biostatistics" "table_row"
    And I should see "Petit Nina" in the "Statistics" "table_row"
    And I should not see "Seminar"

  Scenario: A department head gives a course back to the right colleague, then undoes it
    Given I am on the "Service statements" "mod_ose > My deposits" page logged in as head1
    And I click on "Deposit" "link" in the "Partner courses" "table_row"
    And I set the field "Or pasted content" to multiline:
      """
      Agent;Title;Date;Hours;Hour type
      Bernard Luc;Anatomy;12/11/2025;4;Magistral
      Bernard Luc;Biostatistics;03/02/2026;2;Dirigé
      """
    And I press "Read the file"
    And I press "Deposit this file"
    And I am on the "Service statements" "mod_ose > My deposits" page
    When I follow "Reassign lines"
    And I set the field "Search words" to "biostat"
    And I press "Search"
    Then I should see "1 line(s) found."
    When I set the field "Select line: Title : Biostatistics · Hours : 2 · Hour type : Dirigé" to "1"
    And I set the field "Who do they belong to?" to "Petit Nina"
    And I set the field "Reason" to "Taught by Nina Petit"
    And I press "Reassign…"
    Then I should see "Assign 1 line(s) to Petit Nina?"
    When I press "Continue"
    Then I should see "1 line(s) assigned to Petit Nina."
    And I should see "Petit Nina" in the "Biostatistics" "table_row"
    And I should see "Bernard Luc → Petit Nina"
    When I press "Undo"
    Then I should see "Reassignment undone"
    And I should see "Bernard Luc" in the "Biostatistics" "table_row"
    And I should not see "Reassignments made"
