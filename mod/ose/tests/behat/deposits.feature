@mod @mod_ose
Feature: Source collection
  In order to gather what the declarations are pre-filled from
  As a depositor or a manager
  I need to deposit a source, read its analysis report, and have it rejected or accepted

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
      | ose1 | 2025-2026 | Department meetings | S8         | Alpha      |
      | ose1 | 2025-2026 | Mission letters     | S10        | Alpha      |

  Scenario: A department head deposits meetings, the manager rejects them with a reason, then accepts the corrected deposit
    Given I am on the "Service statements" "mod_ose > My deposits" page logged in as head1
    Then I should see "To deposit" in the "Department meetings" "table_row"
    When I click on "Deposit" "link" in the "Department meetings" "table_row"
    Then I should see "Department or working group meetings"
    When I set the field "Or pasted content" to multiline:
      """
      Attendees;Duration in hours;DATE;Meeting
      Bernard Luc, Petit Nina, Unknown Person;2;10/02/2026;Council

      Bernard Luc;1,5;17/02/2025;Old council
      """
    And I press "Read the file"
    Then I should see "Preview before import"
    And I should see "Rows ready: 3"
    And I should see "Names to match: 1"
    And I should see "Unknown Person"
    And I should see "Date outside the academic year"
    When I press "Deposit this file"
    Then I should see "Deposit saved. Here is its analysis report."
    And I should see "To check"
    And I should see "Lines outside the academic year"
    And I should see "Name not recognised" in the "Unknown Person" "table_row"
    And I should not see "Accept the deposit"
    # The manager finds the deposit in the pending actions and rejects it.
    When I am on the "Service statements" "mod_ose > Campaign" page logged in as manager1
    Then I should see "1" in the "Deposits to check" "table_row"
    When I click on "Open" "link" in the "Deposits to check" "table_row"
    And I click on "Check" "link" in the "Department meetings" "table_row"
    And I follow "Reject the deposit"
    And I press "Reject the deposit"
    Then I should see "You must supply a value here"
    When I set the field "Reason for rejection" to "One name cannot be read."
    And I press "Reject the deposit"
    Then I should see "Deposit of \"Department meetings\" rejected."
    And I should see "Deposit rejected. Reason: One name cannot be read."
    # The department head fixes the file: the new deposit replaces the first one.
    When I am on the "Service statements" "mod_ose > My deposits" page logged in as head1
    Then I should see "Rejected" in the "Department meetings" "table_row"
    When I click on "Fix" "link" in the "Department meetings" "table_row"
    Then I should see "Deposit rejected. Reason: One name cannot be read."
    When I follow "Deposit a corrected file"
    And I set the field "Or pasted content" to multiline:
      """
      Attendees;Duration in hours;DATE;Meeting
      Bernard Luc, Petit Nina;2;10/02/2026;Council
      """
    And I press "Read the file"
    Then I should see "Rows ready: 2"
    And I should see "Names to match: 0"
    When I press "Deposit this file"
    Then I should see "Deposit saved. Here is its analysis report."
    And I should see "No line to review."
    And I should see "Successive deposits"
    And I should see "Replaced"
    # The manager accepts it.
    When I am on the "Service statements" "mod_ose > Sources" page logged in as manager1
    And I click on "Check" "link" in the "Department meetings" "table_row"
    And I follow "Accept the deposit"
    Then I should see "Accept the deposit of \"Department meetings\"?"
    When I press "Continue"
    Then I should see "Deposit of \"Department meetings\" accepted."
    When I am on the "Service statements" "mod_ose > My deposits" page logged in as head1
    Then I should see "Accepted" in the "Department meetings" "table_row"
    And "View the report" "link" should exist in the "Department meetings" "table_row"
    And I should see "To deposit" in the "Mission letters" "table_row"

  Scenario: A depositor enters a few rows in the online grid, keeps a draft, then deposits
    Given I am on the "Service statements" "mod_ose > My deposits" page logged in as head1
    When I click on "Deposit" "link" in the "Mission letters" "table_row"
    And I follow "Enter or correct online"
    And I set the field with xpath "//input[@name='f_agent[0]']" to "Bernard Luc"
    And I set the field with xpath "//input[@name='f_mission[0]']" to "Apprenticeship"
    And I set the field with xpath "//input[@name='f_eqtd[0]']" to "12"
    And I press "Save and check"
    Then I should see "Draft saved and checked. Nothing has been deposited yet."
    And the field with xpath "//input[@name='f_mission[0]']" matches value "Apprenticeship"
    When I set the field with xpath "//input[@name='f_agent[1]']" to "Petit Nina"
    And I press "Copy row 1 into the empty cells of row 2"
    Then the field with xpath "//input[@name='f_agent[1]']" matches value "Petit Nina"
    And the field with xpath "//input[@name='f_mission[1]']" matches value "Apprenticeship"
    And the field with xpath "//input[@name='f_eqtd[1]']" matches value "12"
    And I set the field with xpath "//input[@name='f_mission[1]']" to "Tutoring"
    And I set the field with xpath "//input[@name='f_eqtd[1]']" to "a lot"
    And I press "Deposit"
    Then I should see "Deposit saved. Here is its analysis report."
    And I should see "online entry"
    And I should see "is not a number" in the "Petit Nina" "table_row"
    When I am on the "Service statements" "mod_ose > My deposits" page
    Then I should see "To check" in the "Mission letters" "table_row"

  Scenario: A staff member who was not named depositor has no deposit page
    Given I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    Then I should not see "My deposits"
    When I am on the "Service statements" "mod_ose > Activity" page logged in as head1
    Then I should see "My deposits"

  Scenario: A manager adds an expected source, reminds a late depositor and customises an email
    Given I am on the "Service statements" "mod_ose > Expected sources" page logged in as manager1
    When I follow "Add an expected source"
    And I set the following fields to these values:
      | Source type      | S5 - Supervisions   |
      | Title            | Internship tutoring |
      | Named depositor  | Hugo Marin          |
    And I press "Save changes"
    Then I should see "Expected source \"Internship tutoring\" saved."
    And I should see "Hugo Marin" in the "Internship tutoring" "table_row"
    When I am on the "Service statements" "mod_ose > Sources" page
    And I click on "Remind" "link" in the "Internship tutoring" "table_row"
    Then I should see "Send a reminder to the depositors of: Internship tutoring?"
    When I press "Continue"
    Then I should see "1 reminder(s) sent."
    When I am on the "Service statements" "mod_ose > Emails" page
    And I click on "Edit" "link" in the "Reminder before the due date" "table_row"
    And I set the field "Subject" to "Please deposit {source}"
    And I press "Save changes"
    Then I should see "\"Reminder before the due date\" email saved."
    And I should see "Customised" in the "Reminder before the due date" "table_row"
    And I should see "Please deposit {source}"
    # A placeholder of another email, or a typo, is refused; the preview shows sample values.
    When I click on "Edit" "link" in the "Reminder before the due date" "table_row"
    Then I should see "{duedate}"
    And I should not see "{question}"
    When I set the field "Subject" to "Please deposit {sourse}"
    And I press "Save changes"
    Then I should see "Unknown placeholder(s) for this email: {sourse}."
    When I set the field "Subject" to "Please deposit {source}"
    And I set the field "Body" to "Hello {firstname}, {source} is due on {duedate}."
    And I press "Preview"
    Then I should see "Please deposit Timetable"
    And I should see "is due on 15/10/2025"

  Scenario: A depositor cancels a deposit at the preview, and nothing is kept
    Given I am on the "Service statements" "mod_ose > My deposits" page logged in as head1
    When I click on "Deposit" "link" in the "Department meetings" "table_row"
    And I set the field "Or pasted content" to multiline:
      """
      Attendees;Duration in hours;DATE;Meeting
      Bernard Luc;2;10/02/2026;Council
      """
    And I press "Read the file"
    Then I should see "Preview before import"
    When I press "Cancel this deposit"
    Then I should see "Deposit cancelled: the file has been removed."
    And I should see "To deposit" in the "Department meetings" "table_row"
