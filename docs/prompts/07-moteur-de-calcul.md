# Prompt 7 — Moteur de calcul (interpréteur de formules paramétrées)

```text
Implémente le moteur de calcul de mod_ose dans mod_ose\local\calc. Il ne contient AUCUNE règle
métier : c'est un interpréteur générique qui exécute le paramétrage de la campagne (prompt 2).

INTERPRÉTEUR DE FORMULES
- Langage d'expressions lisible par un gestionnaire non développeur : nombres décimaux (virgule
  ou point acceptés à la saisie), chaînes, + − × ÷, parenthèses, comparaisons, ET / OU / NON,
  et les fonctions SI(condition; alors; sinon), MIN, MAX, ARRONDI, PLAFOND(valeur; maximum),
  VIDE(champ), DANS(valeur; liste), TABLE(nom; clé1[; clé2]; défaut),
  et pour les agrégats : SOMME, NOMBRE, SOMME_SI sur les lignes d'un agent avec filtre
  (rubrique, contexte, type d'heure, réalisé, circuit, prévisionnel).
- Identifiants disponibles : variables et tables du paramétrage, champs de la ligne, attributs
  de l'agent (statut, quotité, entrée au 1er janvier, eqTD de congé…), indicateurs déjà calculés.
- Regarde d'abord si la classe calc_formula du cœur de Moodle (lib/mathslib.php) suffit ; si elle
  ne couvre pas les conditions, les chaînes, les tables et les agrégats, écris un analyseur
  dédié (lexer, parseur, arbre, évaluateur). Dans tous les cas : jamais de eval(), aucune
  fonction PHP appelable depuis une formule, profondeur et temps d'évaluation bornés.
- Chaque évaluation renvoie la valeur ET sa trace : formule, valeurs substituées, tables
  consultées, version du paramétrage. C'est cette trace qui est montrée à l'agent et au
  validateur (« détail du calcul »).
- Erreurs explicites et non bloquantes : champ manquant → résultat « non calculable » avec la
  liste des champs manquants (la ligne devient « Incomplète ») ; clé absente d'une table sans
  valeur par défaut → idem ; division par zéro → idem.
- Analyse statique à l'enregistrement d'un paramétrage : identifiants inconnus, types
  incompatibles, références circulaires entre indicateurs, ordre de calcul.

EXÉCUTION
- Ligne : formule de la rubrique → eqTD de la ligne.
- Agent : plafonds de rubrique, puis indicateurs de synthèse dans l'ordre du paramétrage, pour
  le réalisé et pour le prévisionnel.
- Trois jeux de résultats distincts et jamais confondus : « initial », « déclaré », « validé ».
- Recalcul à chaque modification de ligne, d'attribut d'agent ou de paramétrage ; le recalcul
  complet d'une campagne est une tâche ad hoc avec rapport des écarts avant/après.
- Les règles particulières P1 à P5 ne sont jamais des formules exécutées : le moteur ne calcule
  qu'à partir des valeurs saisies ou confirmées par le validateur. Les « repères » du
  paramétrage sont évalués à la demande, pour affichage seulement.

PARAMÉTRAGE INITIAL « 2025-2026 »
Rédige, dans le langage de formules, le fichier JSON qui exprime B1 à B8 du contexte commun
(variables, tables, rubriques, indicateurs de synthèse). C'est une donnée livrée avec le plugin,
pas du code.

MISE EN FORME ET PRATIQUES
- L'interpréteur est fait de classes pures, sans accès à la base ni aux variables globales de
  Moodle : lexer, parser, nœuds, evaluator, trace. L'accès aux lignes d'un agent passe par une
  interface que la couche d'exécution implémente et que les tests remplacent. Il complète
  l'interface posée au prompt 2 sans la changer.
- Calcul décimal exact : les valeurs lues en DECIMAL(10,4) ne passent pas par des flottants
  binaires pour les sommes et les comparaisons de seuil (arithmétique en entiers de dix-millièmes
  ou BCMath s'il est disponible, avec le même résultat dans les deux cas). Arrondi à l'affichage
  seulement, par une fonction unique.
- Messages d'erreur de formule : en français et en anglais, par get_string, avec la position
  dans la formule et l'identifiant en cause ; jamais de message technique de PHP.
- Détail du calcul : gabarit Mustache mod_ose/calc_trace (formule, valeurs substituées, tables
  consultées, résultat), le même pour l'agent, le validateur et le banc d'essai.
- Recalcul complet : tâche ad hoc par lots, reprenable, qui écrit son rapport avant/après
  (nombre de lignes et d'agents changés, écart total, plus forts écarts) dans une page de
  l'administration ; rien n'est remplacé tant que le rapport n'est pas confirmé quand la
  campagne est en « declaration » ou au-delà.
- Le fichier JSON « 2025-2026 » vit dans mod/ose/db/presets/ ; les valeurs attendues des tests
  vivent dans mod/ose/tests/fixtures/. Un test parcourt le code PHP du module et échoue si une
  valeur ou un libellé du barème s'y trouve.
- Les quatre points [À CONFIRMER] (B2, B4, B8, PRAG) : le fichier porte la valeur retenue, et
  un commentaire du CHANGELOG rappelle que la trancher autrement ne touche que ce fichier.
- INSTALL.md : section « Langage de formules » (opérateurs, fonctions, exemples commentés,
  erreurs) ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Tests PHPUnit de l'interpréteur indépendants de tout métier : priorités, fonctions, tables,
  agrégats filtrés, erreurs, références circulaires, tentative d'injection.
- Tests du paramétrage 2025-2026 (les valeurs attendues vivent dans les fixtures, pas dans le
  code), au moins :
  CM 0,75 h → 1,125 ; TD 4 h → 4 ; TC 13 h → 9,75 ; CM Asynchrone 10 h → 1,5 ; NP → non décompté ;
  cours TD 2 h avec 4,2 h de déplacement → 3 ;
  réunion de 3 h, statut « Elu (titulaire ou suppléant) » → 1,4286 ;
  réunion de 3 h, « Membre du département », 3 h de déplacement → 3,7317 ;
  réunion « AE Veto » de 1 h, statut « Enseignant » → 0,4762 ;
  encadrement « Directeur de thèse… » × 1 → 6 ; « Enseignant référent » × 10 → 5 ;
  coordination de 15,75 h étudiantes sans majoration → 0,7875 ;
  innovation ressources numériques 9 h → 27 pour la ligne, 12 après plafond de l'agent ;
  innovation maquettes 30 h → 6 ;
  EC à 100 %, sans congé : obligation 192, plafond HC 50 ;
  EC à 80 % entré au 1er janvier : obligation 192 × 0,8 × 0,67, plafond 50 × 0,8 × 0,67.
  (Si un point [À CONFIRMER] est tranché autrement, seul le fichier de paramétrage change.)
- Test de preuve : modifier une formule et une table dans le paramétrage change les résultats
  sans aucune modification de code.
- Test : les mêmes résultats au dix-millième sur PostgreSQL et MariaDB.
- Recalcul d'une campagne de 300 agents et 60 000 lignes dans les limites de mémoire par défaut.
- phpcs sans écart, version.php et CHANGELOG.md à jour.
```
