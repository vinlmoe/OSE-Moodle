@mod @mod_ose
Feature: The validator checks the declaration of an agent, asks a confirmation and records a manual arbitration
  In order to validate the services of the agents
  As a validator
  I need to decide on the lines that the automatic validation left to me, then validate the agent

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent1   | Luc       | Bernard  | agent1@example.com |
    And the following "courses" exist:
      | fullname      | shortname |
      | Service space | OSE       |
    And the following "course enrolments" exist:
      | user   | course | role    |
      | agent1 | OSE    | student |
    And the following "activities" exist:
      | activity | course | name               | idnumber |
      | ose      | OSE    | Service statements | ose1     |
    And the following "mod_ose > campaigns" exist:
      | ose  | label     | state        |
      | ose1 | 2025-2026 | verification |
    And the following "mod_ose > settings" exist:
      | ose  | campaign  | fixture          |
      | ose1 | 2025-2026 | preset:2025-2026 |
    And the following "mod_ose > agents" exist:
      | ose  | campaign  | lastname | firstname | status | user   |
      | ose1 | 2025-2026 | Bernard  | Luc       | EC     | agent1 |
    And the following "mod_ose > declaration lines" exist:
      | ose  | campaign  | agent   | data                                                                                                                                                                                           | initial                                                                                                                                                                                       |
      | ose1 | 2025-2026 | Bernard | {"cursus": "IUT", "module": "M1", "intitule": "Chemistry", "heures": "10", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui"} | same                                                                                                                                                                                          |
      | ose1 | 2025-2026 | Bernard | {"cursus": "IUT", "module": "M2", "intitule": "Workshop", "heures": "3", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui", "commentaire": "Forgotten workshop"} |                                                                                                                                                                                               |
      | ose1 | 2025-2026 | Bernard | {"cursus": "IUT", "module": "M3", "intitule": "Physics", "heures": "8", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui"}    | {"cursus": "IUT", "module": "M3", "intitule": "Physics", "heures": "4", "type_heure": "TD", "contexte": "Heures de l'établissement ou d'une formation co-accréditée", "realise": "Oui"} |
    And the following "mod_ose > submitted declarations" exist:
      | ose  | campaign  | agent   |
      | ose1 | 2025-2026 | Bernard |

  Scenario: Full path of an agent to check, with a confirmation request and a manual arbitration
    # Page d'arrivée du validateur : ses actions classées par priorité.
    Given I am on the "Service statements" "mod_ose > Verification" page logged in as admin
    Then I should see "My pending actions"
    And I should see "1" in the "Agents above the alert threshold" "table_row"
    And I should see "2" in the "Check" "table_row"
    And I should see "0" in the "Agents ready to validate" "table_row"
    # La file, puis la page de l'agent : initiale et déclarée côte à côte.
    When I am on the "Service statements" "mod_ose > Verification queue" page
    And I follow "Bernard Luc"
    Then I should see "Verification of Bernard Luc"
    And I should see "Validated" in the "COURS_00001" "table_row"
    And I should see "To check" in the "COURS_00002" "table_row"
    And I should see "Added" in the "COURS_00002" "table_row"
    And I should see "To check" in the "COURS_00003" "table_row"
    And I should see "Hours changed" in the "COURS_00003" "table_row"
    # « Initiale » sans motif : refusé ; avec motif : la ligne est validée sur les heures initiales.
    When I click on "Decide" "link" in the "COURS_00003" "table_row"
    And I set the field "Decision" to "Initial (change not validated)"
    And I press "Decide"
    Then I should see "The reason is required."
    When I set the field "Reason" to "Four extra hours not justified"
    And I press "Decide"
    Then I should see "Decision recorded on the line COURS_00003."
    And I should see "Validated" in the "COURS_00003" "table_row"
    And I should see "Line decision" in the "COURS_00003" "table_row"
    # Demande de confirmation à l'agent.
    When I click on "Decide" "link" in the "COURS_00002" "table_row"
    And I set the following fields to these values:
      | Decision  | Awaiting confirmation        |
      | Recipient | Agent : Luc Bernard          |
      | Question  | Did you teach this workshop? |
      | Reason    | Workshop not in the timetable |
    And I press "Decide"
    Then I should see "Awaiting confirmation" in the "COURS_00002" "table_row"
    # L'agent répond depuis Moodle ; sa réponse ne vaut pas décision.
    When I am on the "Service statements" "mod_ose > My confirmation requests" page logged in as agent1
    Then I should see "Did you teach this workshop?"
    When I click on "Answer" "link" in the "COURS_00002" "table_row"
    And I set the field "Confirmed" to "1"
    And I set the field "Comment" to "Yes, in May"
    And I press "Send the answer"
    Then I should see "Answer sent to the validator."
    When I am on the "Service statements" "mod_ose > Verification" page logged in as admin
    Then I should see "1" in the "Answers received to confirmation requests" "table_row"
    When I am on the "Service statements" "mod_ose > Confirmation requests" page
    Then I should see "Yes, in May"
    And I should see "Confirmed"
    When I am on the "Service statements" "mod_ose > Verification queue" page
    And I follow "Bernard Luc"
    Then I should see "Awaiting confirmation" in the "COURS_00002" "table_row"
    When I click on "Decide" "link" in the "COURS_00002" "table_row"
    And I set the field "Decision" to "Validate in a circuit"
    And I set the field "Circuit" to "SSP"
    And I press "Decide"
    Then I should see "Validated" in the "COURS_00002" "table_row"
    # Arbitrage manuel : un forfait de service sans dépôt.
    When I follow "Manual arbitration"
    And I set the following fields to these values:
      | Arbitration | Manual line             |
      | Rubric      | Missions                |
      | Title       | Service package         |
      | Base value  | 5                       |
      | Circuit     | SSP                     |
      | Reason      | Package without deposit |
    And I press "Record the arbitration"
    Then I should see "recorded."
    And I should see "Package without deposit"
    And I should see "MANUEL-"
    # Clôture de l'agent.
    When I follow "Validate the agent"
    And I press "Validate the agent"
    Then I should see "Agent validated on"
    And I should see "Agent validated"
    # Registre et historique, consultables.
    When I am on the "Service statements" "mod_ose > Manual arbitrations" page
    Then I should see "Package without deposit"
    And I should see "Service package"
    When I am on the "Service statements" "mod_ose > Decision history" page
    Then I should see "Four extra hours not justified"
    And I should see "Workshop not in the timetable"
    # L'agent voit l'arbitrage dans son OSE individuel.
    When I am on the "Service statements" "mod_ose > My declaration" page logged in as agent1
    Then I should see "Package without deposit"
