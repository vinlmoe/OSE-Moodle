@mod @mod_ose
Feature: Hourly equivalence framework given for information
  In order to know how each activity is counted
  As a staff member
  I need to read the wording of the framework next to the value the campaign scale applies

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

  Scenario: A staff member reads the framework wording and its values
    Given I am on the "Service statements" "mod_ose > My declaration" page logged in as agent1
    When I click on "Framework" "link" in the ".ose-navlinks" "css_element"
    Then I should see "Hourly equivalence framework — 2025-2026"
    And I should see "Stage de fin d’étude en A3 cursus ingénieur"
    And I should see "6" in the "Stage de fin d’étude en A3 cursus ingénieur" "table_row"
    And I should see "Counts towards teaching duties" in the "Stage de fin d’étude en A3 cursus ingénieur" "table_row"
    And I should see "For information" in the "Heures pour une formation hors établissement non rémunérées (pour informations)" "table_row"
    And I should see "Download the framework (JSON)"
    And I should not see "Export the scale (JSON)"

  Scenario: A manager changes a value of the scale and the framework entry follows it
    Given I am on the "Service statements" "mod_ose > Framework" page logged in as manager1
    Then I should see "Export the scale (JSON)"
    And I should see "0.5" in the "Organisation de visites, enseignements délocalisés" "table_row"
    When I follow "Edit the framework"
    Then I should see "visite_demi_journee = 0.5" in the "Organisation de visites, enseignements délocalisés" "table_row"
    When I follow "Variables"
    And I click on "Edit" "link" in the "visite_demi_journee" "table_row"
    And I set the field "Value" to "0,75"
    And I press "Save to the draft"
    And I follow "Framework entries"
    Then I should see "visite_demi_journee = 0.75" in the "Organisation de visites, enseignements délocalisés" "table_row"

  Scenario: A framework entry that names an unknown list value is refused
    Given I am on the "Service statements" "mod_ose > Parameters" page logged in as manager1
    When I follow "Framework entries"
    And I follow "Add an item"
    And I set the following fields to these values:
      | Identifier                   | jury_inconnu                    |
      | Label                        | Unknown jury                    |
      | Value list                   | Types d'encadrement             |
      | Framework wording            | Jury that the list does not hold |
    And I press "Save to the draft"
    Then I should see "the label is not a value of list"
