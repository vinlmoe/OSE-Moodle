@mod @mod_ose
Feature: Agents check, correct, complete and submit their declaration
  In order to declare my services
  As an agent
  I need to correct the pre-filled lines, add what is missing and submit my declaration

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | head1    | Hugo      | Marin    | head1@example.com  |
      | agent1   | Luc       | Bernard  | agent1@example.com |
      | agent2   | Nina      | Petit    | agent2@example.com |
    And the following "courses" exist:
      | fullname      | shortname |
      | Service space | OSE       |
    And the following "course enrolments" exist:
      | user   | course | role    |
      | head1  | OSE    | student |
      | agent1 | OSE    | student |
      | agent2 | OSE    | student |
    And the following "activities" exist:
      | activity | course | name               | idnumber |
      | ose      | OSE    | Service statements | ose1     |
    And the following "mod_ose > campaigns" exist:
      | ose  | label     | state       | declarationsdue |
      | ose1 | 2025-2026 | declaration | ##+30 days##    |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture          |
      | ose1 | 2025-2026 | preset:2025-2026 |
    And the following "mod_ose > departments" exist:
      | ose  | campaign  | name  |
      | ose1 | 2025-2026 | Alpha |
    And the following "mod_ose > department heads" exist:
      | ose  | campaign  | department | user  |
      | ose1 | 2025-2026 | Alpha      | head1 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   | department |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 | Alpha      |
      | ose1 | 2025-2026 | Petit    | Nina      | EC     | agent2 | Alpha      |
    And the following "mod_ose > declaration lines" exist:
      | ose  | campaign  | agent   | data                                                                                                                                                                         |
      | ose1 | 2025-2026 | Bernard | {"cursus": "IUT", "module": "M1", "intitule": "Chemistry", "heures": "10", "type_heure": "TD", "contexte": "FC", "realise": "Oui", "previsionnel": "Oui"}         |
      | ose1 | 2025-2026 | Bernard | {"cursus": "IUT", "module": "M2", "intitule": "Physics", "heures": "4", "type_heure": "TD", "contexte": "FC", "realise": "A confirmer", "previsionnel": "Oui"}    |
      | ose1 | 2025-2026 | Petit   | {"cursus": "IUT", "module": "M3", "intitule": "Biology", "heures": "6", "type_heure": "TD", "contexte": "FC", "realise": "Oui", "previsionnel": "Oui"}            |

  Scenario: An agent corrects a pre-filled line, and must say why
    Given I am on the "Service statements" "mod_ose > My declaration" page logged in as agent1
    Then I should see "To complete"
    And I should see "1 line(s) to confirm"
    And I should see "Current year"
    When I click on "Heures d'enseignement" "link" in the ".nav-tabs" "css_element"
    And I set the field "Heures, line COURS_00001" to "12"
    And I press "Save"
    Then I should see "A pre-filled value has changed: say why in the comment."
    And the field "Heures, line COURS_00001" matches value "12"
    When I set the field "Commentaire, line COURS_00001" to "Two more hours"
    And I press "Save"
    Then I should see "1 line(s) saved."
    And I should see "Changed" in the "COURS_00001" "table_row"
    And I should see "12" in the "COURS_00001" "table_row"

  Scenario: An agent adds a line, which must be commented
    Given I am on the "Service statements" "mod_ose > My declaration" page logged in as agent1
    And I click on "Heures d'enseignement" "link" in the ".nav-tabs" "css_element"
    When I follow "Add a line"
    And I set the following fields to these values:
      | Cursus               | IUT      |
      | Module               | M4       |
      | Intitulé             | Workshop |
      | Heures               | 3        |
      | Type d'heure         | TP       |
      | Contexte de décompte | FC       |
      | Réalisé              | Oui      |
    And I press "Add the line"
    Then I should see "An added line must have a comment."
    When I set the field "Commentaire" to "Forgotten workshop"
    And I press "Add the line"
    Then I should see "Line COURS_00004 added."
    And I should see "Added by the agent" in the "COURS_00004" "table_row"

  Scenario: An incomplete line blocks the submission; once completed, the declaration is submitted, then recalled
    Given the following "mod_ose > declaration lines" exist:
      | ose  | campaign  | agent   | origin | data                                                                                                                     |
      | ose1 | 2025-2026 | Bernard | agent  | {"cursus": "IUT", "module": "M5", "intitule": "Seminar", "type_heure": "TD", "contexte": "FC", "realise": "Oui", "commentaire": "Added"} |
    And I am on the "Service statements" "mod_ose > My declaration" page logged in as agent1
    When I follow "Submit my declaration"
    Then I should see "Submission waits for all lines to be confirmed and complete:"
    And I should see "1 incomplete line(s)"
    And I should see "1 line(s) to confirm"
    When I am on the "Service statements" "mod_ose > My declaration" page
    And I click on "Heures d'enseignement" "link" in the ".nav-tabs" "css_element"
    And I set the following fields to these values:
      | Réalisé, line COURS_00002     | Oui         |
      | Commentaire, line COURS_00002 | Done        |
      | Heures, line COURS_00004      | 2           |
    And I press "Save"
    Then I should see "2 line(s) saved."
    When I follow "Submit my declaration"
    Then I should see "Differences with your initial declaration"
    And I should see "Added by the agent" in the "COURS_00004" "table_row"
    When I press "Submit"
    Then I should see "Tick the certification to submit."
    When I set the field "I certify on my honour that this declaration is accurate." to "1"
    And I press "Submit"
    Then I should see "Declaration submitted on"
    And I should see "Your declaration is submitted."
    And "Submit my declaration" "link" should not exist
    When I follow "Recall my declaration"
    And I press "Recall my declaration"
    Then I should see "Declaration recalled: you can change it again."
    And I should see "To complete"

  Scenario: A head of department reads the declarations of the department, without the confidential categories
    Given I am on the "Service statements" "mod_ose > My department" page logged in as head1
    Then I should see "To complete" in the "Bernard Luc" "table_row"
    When I set the field "Declaration state" to "Submitted"
    And I press "Search"
    Then ".ose-declarations" "css_element" should not exist
    When I am on the "Service statements" "mod_ose > My department" page
    And I click on "View the declaration" "link" in the "Bernard Luc" "table_row"
    Then I should see "Declaration of Bernard Luc"
    And I should see "Heures d'enseignement"
    And I should not see "Formations suivies"
    And "Save" "button" should not exist

  Scenario: From the landing page, an agent fixes the lines left to do in a single grid
    Given I am on the "Service statements" "mod_ose > Activity" page logged in as agent1
    Then I should see "Your declaration: 1 line(s) to confirm and 0 incomplete line(s)."
    And I should see "Submit your declaration before"
    When I follow "Process these lines"
    Then I should see "Lines to confirm or incomplete"
    And I should see "Physics"
    And I should not see "Chemistry"
    And I should see "Changes are only kept once you press \"Save\""
    When I set the following fields to these values:
      | Réalisé, line COURS_00002     | Oui  |
      | Commentaire, line COURS_00002 | Done |
    And I press "Save"
    Then I should see "1 line(s) saved."
    And I should see "Nothing left to confirm or complete."

  Scenario: An agent only sees their own lines
    Given I am on the "Service statements" "mod_ose > My declaration" page logged in as agent2
    When I click on "Heures d'enseignement" "link" in the ".nav-tabs" "css_element"
    Then I should see "Biology"
    And I should not see "Chemistry"
    And I should not see "Physics"

  @javascript
  Scenario: A cell saves in place, and the eqTD and counters follow
    Given I am on the "Service statements" "mod_ose > My declaration" page logged in as agent1
    And I click on "Heures d'enseignement" "link" in the ".nav-tabs" "css_element"
    Then I should see "1 to confirm" in the ".nav-tabs" "css_element"
    And I should see "1 line(s) to confirm"
    When I set the field "Réalisé, line COURS_00002" to "Oui"
    And I set the field "Commentaire, line COURS_00002" to "Done"
    Then I should not see "1 to confirm" in the ".nav-tabs" "css_element"
    And I should see "0 line(s) to confirm"
    When I set the field "Heures, line COURS_00001" to "12"
    And I set the field "Commentaire, line COURS_00001" to "Two more hours"
    Then I should see "12" in the "COURS_00001" "table_row"
    When I reload the page
    Then the field "Heures, line COURS_00001" matches value "12"
    And the field "Réalisé, line COURS_00002" matches value "Oui"
    And I should not see "1 to confirm" in the ".nav-tabs" "css_element"
