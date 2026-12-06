@mod @mod_ose
Feature: Campaign life cycle
  In order to run the yearly service statement process
  As a manager
  I need to create a campaign and move it from one stage to the next

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Anne      | Durand   | manager1@example.com |
      | agent1   | Luc       | Bernard  | agent1@example.com   |
      | agent2   | Zoé       | Martin   | agent2@example.com   |
      | board1   | Paul      | Leroy    | board1@example.com   |
    And the following "courses" exist:
      | fullname      | shortname |
      | Service space | OSE       |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | manager1 | OSE    | editingteacher |
      | agent1   | OSE    | student        |
      | agent2   | OSE    | student        |
      | board1   | OSE    | teacher        |
    And the following "activities" exist:
      | activity | course | name               | idnumber |
      | ose      | OSE    | Service statements | ose1     |

  Scenario: A manager creates a campaign, opens the collection and brings it back to preparation
    Given I am on the "Service statements" "mod_ose > Activity" page logged in as manager1
    Then I should see "This activity has no campaign yet"
    When I follow "New campaign"
    Then I should see "Step 1 of 5"
    When I set the field "Label" to "2025-2026"
    And I press "Next step"
    Then I should see "Step 2 of 5"
    When I press "Previous step"
    Then the field "Label" matches value "2025-2026"
    When I press "Next step"
    And I press "Next step"
    And I press "Next step"
    Then I should see "Step 4 of 5"
    When I press "Next step"
    Then I should see "Step 5 of 5"
    And I should see "Nothing is carried over: the campaign starts empty."
    When I press "Create the campaign"
    Then I should see "Campaign 2025-2026 created"
    And I should see "Current stage: Preparation."
    When I follow "Move on to \"Collection of sources\""
    Then I should see "will move from \"Preparation\" to \"Collection of sources\""
    When I press "Confirm"
    Then I should see "The campaign is now at the \"Collection of sources\" stage."
    And I should see "Current stage: Collection of sources."
    When I follow "Go back to \"Preparation\""
    Then I should see "This is a step back"
    When I press "Confirm"
    Then I should see "A reason is required."
    When I set the field "Reason" to "Reference data still incomplete"
    And I press "Confirm"
    Then I should see "Current stage: Preparation."
    When I am on the "Service statements" "mod_ose > Log" page
    Then I should see "Reference data still incomplete"
    And I should see "Campaign created"

  Scenario: The new year wizard shows a summary of what will be carried over before creating anything
    Given the following "mod_ose > campaigns" exist:
      | ose                | label     |
      | Service statements | 2025-2026 |
    And the following "mod_ose > departments" exist:
      | ose                | campaign  | name     |
      | Service statements | 2025-2026 | Clinique |
    And the following "mod_ose > agents" exist:
      | ose                | campaign  | lastname | firstname |
      | Service statements | 2025-2026 | Bernard  | Luc       |
      | Service statements | 2025-2026 | Martin   | Zoé       |
    And I am on the "Service statements" "mod_ose > New campaign" page logged in as manager1
    When I set the field "Label" to "Next year"
    And I press "Next step"
    Then the field "Campaign carried over" matches value "2025-2026"
    When I press "Next step"
    Then I should see "Active staff members"
    And I should not see "Import templates"
    When I press "Next step"
    And I press "Next step"
    Then I should see "Step 5 of 5"
    And I should see "Next year"
    And I should see "2" in the "Active staff members" "table_row"
    And I should see "1" in the "Departments and their heads" "table_row"
    When I press "Create the campaign"
    Then I should see "Campaign Next year created"

  Scenario: Each role lands on its own page and only sees what it may use
    Given the following "mod_ose > campaigns" exist:
      | ose                | label     | state    |
      | Service statements | 2025-2026 | collecte |
    And the following "mod_ose > departments" exist:
      | ose                | campaign  | name     |
      | Service statements | 2025-2026 | Clinique |
    And the following "mod_ose > department heads" exist:
      | ose                | campaign  | department | user   |
      | Service statements | 2025-2026 | Clinique   | agent1 |
    And the following "mod_ose > source definitions" exist:
      | ose                | campaign  | title             | depositor |
      | Service statements | 2025-2026 | Clinical planning | agent1    |
    When I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    Then I should see "My declaration 2025-2026"
    And I should see "The institution is gathering the sources."
    And I should see "My responsibilities"
    And I should see "You are head of: Clinique."
    And I should see "Sources to deposit for this campaign: 1."
    And I should not see "Campaign follow-up"
    And I should not see "Administration"
    When I am on the "Service statements" "mod_ose > Activity" page logged in as agent2
    Then I should see "My declaration 2025-2026"
    And I should not see "My responsibilities"
    When I am on the "Service statements" "mod_ose > Activity" page logged in as board1
    Then I should see "Dashboards"
    And I should see "Dashboards — 2025-2026"
    And I should see "Progress of the declarations by department"
    When I follow "By department"
    Then I should see "The campaign is not validated yet"
    And I should not see "Campaign follow-up"
    When I am on the "Service statements" "mod_ose > Activity" page logged in as manager1
    Then I should see "Current stage: Collection of sources."
    And I should see "Expected sources"

  Scenario: The board follows the progress of the declarations before the validation
    Given the following "mod_ose > campaigns" exist:
      | ose                | label     | state       |
      | Service statements | 2025-2026 | declaration |
    And the following "mod_ose > departments" exist:
      | ose                | campaign  | name     |
      | Service statements | 2025-2026 | Clinique |
    And the following "mod_ose > agents" exist:
      | ose                | campaign  | lastname | firstname | status | department |
      | Service statements | 2025-2026 | Bernard  | Luc       | EC     | Clinique   |
      | Service statements | 2025-2026 | Martin   | Zoé       | PRAG   |            |
    And the following "mod_ose > submitted declarations" exist:
      | ose                | campaign  | agent   |
      | Service statements | 2025-2026 | Bernard |
    When I am on the "Service statements" "mod_ose > Dashboards" page logged in as board1
    Then I should see "Progress of the declarations by department"
    And I should see "1" in the "Clinique" "table_row"
    And I should see "No department"
    When I select "PRAG" from the "Status" singleselect
    Then "Clinique" "table_row" should not exist
    And I should see "No department"
