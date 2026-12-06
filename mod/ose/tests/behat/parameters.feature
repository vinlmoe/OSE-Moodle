@mod @mod_ose
Feature: Calculation settings
  In order to adapt the calculation rules without touching the code
  As a manager
  I need to change a coefficient and a formula, try them, simulate their effect and save a new version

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
    And the following "mod_ose > settings" exist:
      | ose  | campaign  |
      | ose1 | 2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
      | ose1 | 2025-2026 | Petit    | Nina      | PRAG   |        |

  Scenario: A manager changes a coefficient and a formula, tries them, simulates and saves a new version
    Given I am on the "Service statements" "mod_ose > Parameters" page logged in as manager1
    Then I should see "Version in force: 1"
    # A coefficient.
    When I follow "Variables"
    And I click on "Edit" "link" in the "coef_demo" "table_row"
    And I set the field "Value" to "3"
    And I press "Save to the draft"
    Then I should see "saved to your draft"
    And I should see "Your draft contains 1 unsaved change(s)"
    # A formula: an invalid one is refused with a precise message.
    When I follow "Staff member summary"
    And I click on "Edit" "link" in the "double_demo" "table_row"
    And I set the field "Formula" to "obligation_demo * coef_absent"
    And I press "Save to the draft"
    Then I should see "Unknown identifier \"coef_absent\""
    When I set the field "Formula" to "obligation_demo * coef_demo + seuil_demo"
    And I press "Save to the draft"
    Then I should see "Your draft contains 2 unsaved change(s)"
    # The test bench.
    When I click on "Formula test bench" "link" in the "double_demo" "table_row"
    And I set the field "Example values" to "obligation_demo = 100"
    And I press "Compute"
    Then I should see "Calculation detail"
    And I should see "310" in the ".ose-calc-result" "css_element"
    # The simulation, then the new version.
    When I follow "Back to the settings"
    And I follow "Simulate and save"
    Then I should see "Simulation on the campaign"
    And I should see "2" in the "Staff members with a changed line or result" "table_row"
    When I set the field "Reason" to "Coefficient reviewed"
    And I press "Save this version"
    Then I should see "Version 2 of the settings saved"
    # The list of versions is displayed; the previous version can still be read.
    And I should see "Coefficient reviewed" in the "Version 2" "table_row"
    And I should see "In force" in the "Version 2" "table_row"
    When I click on "View" "link" in the "Version 1" "table_row"
    Then I should see "You are viewing version 1, read-only"
    When I follow "Variables"
    Then I should see "You are viewing version 1, read-only"
    And I should see "2" in the "coef_demo" "table_row"
    And I should not see "3" in the "coef_demo" "table_row"
    And "Edit" "link" should not exist in the "coef_demo" "table_row"
    When I follow "Back to the current settings"
    Then I should see "Version in force: 2"
    And I should see "3" in the "coef_demo" "table_row"
    # A version can be undone: version 1 goes back through the draft, the simulation and a reason.
    When I am on the "Service statements" "mod_ose > Parameter versions" page
    And I click on "Changes" "link" in the "Version 2" "table_row"
    Then I should see "From version 1 to version 2"
    And I should see "coef_demo"
    When I click on "Restore this version" "link" in the "Version 1" "table_row"
    Then I should see "Version 1 will be copied into your draft (2 difference(s) from version 2 in force)."
    When I press "Restore this version"
    Then I should see "Version 1 copied into your draft."
    And I should see "Simulation on the campaign"
    When I set the field "Reason" to "Back to the first coefficient"
    And I press "Save this version"
    Then I should see "Version 3 of the settings saved"
    And I should see "Back to the first coefficient" in the "Version 3" "table_row"
    When I am on the "Service statements" "mod_ose > Parameters" page
    And I follow "Variables"
    Then I should see "2" in the "coef_demo" "table_row"

  Scenario: A staff member cannot reach the settings but sees their own situation
    Given I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    Then I should see "My situation"
    And I should see "Status and corps: EC"
    And I should not see "Calculation settings"

  Scenario: A manager loads the delivered parameter set into a new campaign, then imports settings as JSON
    Given the following "activities" exist:
      | activity | course | name          | idnumber |
      | ose      | OSE    | Other service | ose2     |
    And the following "mod_ose > campaigns" exist:
      | ose  | label     |
      | ose2 | 2026-2027 |
    And I am on the "Other service" "mod_ose > Parameters" page logged in as manager1
    Then I should see "This campaign has no settings yet"
    When I press "Load the \"2025-2026\" set"
    Then I should see "It becomes the first version of the settings of this campaign"
    When I press "Continue"
    Then I should see "Parameter set \"2025-2026\" installed"
    And I should see "Version in force: 1"
    When I am on the "Other service" "mod_ose > Departments" page
    Then I should see "DEVE"
    When I am on the "Other service" "mod_ose > Parameter versions" page
    Then "Export as JSON" "link" should exist
    When I set the field "Or pasted JSON content" to "{\"variables\": [{\"id\": \"x_demo\", \"label\": \"X\", \"value\": 7}]}"
    And I press "Read the settings"
    Then I should see "Settings imported into your draft"
    And I should see "x_demo"
    And I should see "added"
