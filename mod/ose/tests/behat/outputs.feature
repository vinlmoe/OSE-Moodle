@mod @mod_ose
Feature: The agent reads their validated individual OSE and a manager exports the payment bilan
  In order to know what will be paid
  As an agent and as a manager
  I need to read the validated individual OSE, download it as PDF and export the payment bilan

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent1   | Luc       | Bernard  | agent1@example.com |
      | agent2   | Anne      | Martin   | agent2@example.com |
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
      | ose  | label     | state   |
      | ose1 | 2025-2026 | validee |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture          |
      | ose1 | 2025-2026 | preset:2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
      | ose1 | 2025-2026 | Martin   | Anne      | EC     | agent2 |
    And the following "mod_ose > validated lines" exist:
      | ose  | campaign  | agent   | rubric   | circuit | data                                                                         |
      | ose1 | 2025-2026 | Bernard | missions | ssp     | {"mission": "Direction of studies", "eqtd": "230", "renouveler": "Non"}      |
      | ose1 | 2025-2026 | Bernard | missions | fc      | {"mission": "Continuing education", "eqtd": "12", "renouveler": "Non"}       |
      | ose1 | 2025-2026 | Martin  | missions | ssp     | {"mission": "Quality mission", "eqtd": "150", "renouveler": "Non"}           |
    And the following "mod_ose > validated agents" exist:
      | ose  | campaign  | agent   |
      | ose1 | 2025-2026 | Bernard |
      | ose1 | 2025-2026 | Martin  |

  Scenario: An agent reads their validated OSE once it is made available and downloads the PDF
    Given I am on the "Service statements" "mod_ose > My individual OSE" page logged in as agent1
    Then I should see "Your validated individual OSE has not been made available yet."
    When I am on the "Service statements" "mod_ose > Individual OSE publication" page logged in as admin
    And I press "Make the individual OSEs available"
    Then I should see "The individual OSEs are being made available in the background."
    When I run all adhoc tasks
    And I am on the "Service statements" "mod_ose > Individual OSE publication" page
    Then I should see "Done"
    And I should see "2 of 2 agent(s) processed, 2 OSE(s) made available"
    When I am on the "Service statements" "mod_ose > My individual OSE" page logged in as agent1
    Then I should see "My individual OSE — 2025-2026"
    And I should see "Hours to pay"
    And I should see "From realised to payment"
    And I should see "Direction of studies"
    And I should see "CNECA table"
    And I should not see "Quality mission"
    And following "Download the PDF" should download between "2000" and "2000000" bytes
    And I should see "Appeal possible until"
    And "Appeal" "button" should exist
    # L'extrait annuel émet l'édition CNECA : il part d'un bouton (POST), pas d'un lien.
    And "Download the annual extract (HTML)" "link" should not exist
    When I press "Download the annual extract (HTML)"
    Then I should see "OSE extract 2025-2026"

  Scenario: A manager exports the payment bilan
    Given I am on the "Service statements" "mod_ose > Payment bilan" page logged in as admin
    Then I should see "Bernard Luc"
    And I should see "Martin Anne"
    When I am on the "Service statements" "mod_ose > Exports" page
    And I set the field "Export" to "Payment bilan (xlsx)"
    And I press "Create the export"
    Then I should see "The export is ready."
    And I should see "payment-bilan"
    And following "payment-bilan" should download between "2000" and "2000000" bytes
    When I set the field "Export" to "Annual HTML extracts of the faculty (zip)"
    And I press "Create the export"
    # Archives et extraits sont toujours produits en tâche différée.
    And I run all adhoc tasks
    And I am on the "Service statements" "mod_ose > Exports" page
    Then I should see "annual-extracts"
    And following "annual-extracts" should download between "100" and "5000000" bytes

  Scenario: Dashboards, CNECA table, public check and an appeal accepted by the manager
    Given I am on the "Service statements" "mod_ose > Dashboards" page logged in as admin
    Then I should see "Breakdown by charge type"
    And I should see "Continuing education"
    When I follow "%"
    Then I should see "Breakdown by nature of activity"
    When I follow "General management"
    Then I should see "Summary by department"
    When I follow "Research management"
    Then I should see "Declared publications"
    When I am on the "Service statements" "mod_ose > Individual OSE publication" page
    And I press "Make the individual OSEs available"
    And I run all adhoc tasks
    And I am on the "Service statements" "mod_ose > My individual OSE" page logged in as agent1
    And I press "CNECA table"
    Then I should see "CNECA table of Bernard Luc"
    And I should see "Teaching service 2025-2026"
    And I should see "Printable version"
    When I visit "/mod/ose/cneca_check.php?code=00000000000000000000000000000000"
    Then I should see "This code matches no issued table."
    And I should not see "Bernard"
    When I am on the "Service statements" "mod_ose > My individual OSE" page logged in as agent1
    And I press "Appeal"
    And I set the field "Your appeal" to "A mission is missing."
    And I press "Send the appeal"
    Then I should see "Appeal sent."
    When I am on the "Service statements" "mod_ose > Verification" page logged in as admin
    Then I should see "Pending appeals on individual OSEs"
    When I follow "See the appeals"
    Then I should see "Bernard Luc"
    And I should see "Appeal pending"
    When I follow "Decide"
    Then I should see "A mission is missing."
    When I set the field "Manager's answer" to "Mission added."
    And I set the field "Decision" to "Accept: reopen the verification"
    And I press "Save changes"
    Then I should see "Appeal accepted: the agent's verification is reopened."
