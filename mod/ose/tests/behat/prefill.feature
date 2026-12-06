@mod @mod_ose
Feature: Pre-filling and publication of the initial declarations
  In order to give each agent a declaration to start from
  As a manager
  I need to generate the pre-filling, clear the blocking checks and publish it

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Anne      | Durand   | manager1@example.com |
      | head1    | Hugo      | Marin    | head1@example.com    |
      | agent1   | Luc       | Bernard  | agent1@example.com   |
      | agent2   | Nina      | Petit    | agent2@example.com   |
    And the following "courses" exist:
      | fullname      | shortname |
      | Service space | OSE       |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | manager1 | OSE    | editingteacher |
      | head1    | OSE    | student        |
      | agent1   | OSE    | student        |
      | agent2   | OSE    | student        |
    And the following "activities" exist:
      | activity | course | name               | idnumber |
      | ose      | OSE    | Service statements | ose1     |
    And the following "mod_ose > campaigns" exist:
      | ose  | label     | state    |
      | ose1 | 2025-2026 | controle |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture            |
      | ose1 | 2025-2026 | preset:2025-2026   |
    And the following "mod_ose > departments" exist:
      | ose  | campaign  | name  |
      | ose1 | 2025-2026 | Alpha |
    And the following "mod_ose > department heads" exist:
      | ose  | campaign  | department | user  |
      | ose1 | 2025-2026 | Alpha      | head1 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   | department |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 | Alpha      |
      | ose1 | 2025-2026 | Petit    | Nina      | EC     | agent2 |            |
    And the following "mod_ose > source definitions" exist:
      | ose  | campaign  | title           | sourcetype | department |
      | ose1 | 2025-2026 | Mission letters | S10        | Alpha      |
    And the following "mod_ose > accepted source lines" exist:
      | ose  | campaign  | source          | agent   | data                                       |
      | ose1 | 2025-2026 | Mission letters | Bernard | {"mission": "Disability officer", "eqtd": "12"} |
      | ose1 | 2025-2026 | Mission letters | Petit   | {"mission": "Exchange officer", "eqtd": "8"}    |

  Scenario: The manager generates the pre-filling, clears a blocking check and publishes one agent, who receives it
    Given I am on the "Service statements" "mod_ose > Pre-filling" page logged in as manager1
    Then I should see "The pre-filling has not been generated yet."
    When I press "Generate the pre-filling"
    Then I should see "The generation recomputes the pre-filling of the 2 included agent(s)"
    When I press "Generate the pre-filling"
    Then I should see "Generation started: it continues in the background."
    When I run all adhoc tasks
    And I am on the "Service statements" "mod_ose > Pre-filling" page
    Then I should see "2 line(s)."
    And I should see "Blocking" in the "Agents without a department" "table_row"
    And I should see "Publication waits for these blocking checks to be cleared:"
    And "Publish" "button" should not exist
    # The missing department is filled in on the agent's record.
    When I am on the "Service statements" "mod_ose > Agents" page
    And I click on "Edit" "link" in the "Petit" "table_row"
    And I set the field "Department" to "Alpha"
    And I press "Save changes"
    And I am on the "Service statements" "mod_ose > Pre-filling" page
    Then I should not see "Publication waits for these blocking checks to be cleared:"
    And I should see "0 agent(s) published out of 2."
    When I press "Publish"
    And I set the field "agentid" to "Bernard Luc"
    And I press "Continue"
    Then I should see "1 agent(s), 1 line(s)."
    And I should see "Publication of the initial declarations 2025-2026"
    When I press "Continue"
    Then I should see "1 declaration(s) published; 0 already being published."
    And I should see "1 agent(s) published out of 2."
    # The agent finds the published declaration on the activity page.
    When I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    Then I should see "Your pre-filled declaration was published on"
    And I should see "(1 lines)"
    When I am on the "Service statements" "mod_ose > Activity" page logged in as agent2
    Then I should not see "Your pre-filled declaration was published on"
