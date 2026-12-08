@mod @mod_ose
Feature: The permanent record keeps training and expert work from one year to the next
  In order to declare what does not depend on a campaign
  As an agent and as management
  I need to declare an entry, then have it validated or deleted after a confirmation

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Paul      | Durand   | manager1@example.com |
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

  Scenario: An agent declares an entry, management validates it, then deletes it, each time after a confirmation
    Given I am on the "Service statements" "mod_ose > Permanent record" page logged in as agent1
    When I click on "Declare" "link" in the "//h4[normalize-space(.)='Expertises']/following-sibling::div[1]" "xpath_element"
    And I set the following fields to these values:
      | Organisme        | Food safety agency |
      | Heures annuelles | 6                  |
    And I press "Save"
    Then I should see "Entry saved in the permanent record."
    And I should see "To validate" in the "Food safety agency" "table_row"
    And I log out

    Given I am on the "Service statements" "mod_ose > Permanent record" page logged in as manager1
    When I click on "Open the record" "link" in the "Bernard Luc" "table_row"
    And I click on "Validate" "link" in the "Food safety agency" "table_row"
    # Le lien ne valide rien : il mène à une page de confirmation, qui envoie en POST.
    Then I should see "Validate the entry \"Food safety agency · 6\"?"
    When I press "Cancel"
    Then I should see "To validate" in the "Food safety agency" "table_row"
    When I click on "Validate" "link" in the "Food safety agency" "table_row"
    And I press "Continue"
    Then I should see "Entry validated: the staff member can no longer change it."
    And I should see "Validated" in the "Food safety agency" "table_row"
    And I log out

    Given I am on the "Service statements" "mod_ose > Permanent record" page logged in as agent1
    Then I should see "Validated: only management can change it" in the "Food safety agency" "table_row"
    And "Delete" "link" should not exist in the "Food safety agency" "table_row"
    And I log out

    Given I am on the "Service statements" "mod_ose > Permanent record" page logged in as manager1
    When I click on "Open the record" "link" in the "Bernard Luc" "table_row"
    And I click on "Delete" "link" in the "Food safety agency" "table_row"
    Then I should see "Delete the entry \"Food safety agency · 6\" from the record?"
    When I press "Continue"
    Then I should see "Entry deleted; it stays in the history."
    When I click on "Also show deleted entries" "link"
    Then I should see "deleted" in the "Food safety agency" "table_row"
    And "Restore" "link" should exist in the "Food safety agency" "table_row"
