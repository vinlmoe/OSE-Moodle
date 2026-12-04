# Prompt 2 — Référentiels : agents, départements, barèmes, rapprochement des noms

```text
Implémente les référentiels de mod_ose, propres à chaque campagne (copiés à la création).

AGENTS (table ose_agent, une ligne par agent et par campagne)
- Lien vers l'utilisateur Moodle (userid) ; nom, prénom, nom d'usage court ; campus (Agro/Veto) ;
  statut (EC, PRAG, PCEA, AERC) ; corps (MC, PR…) ; discipline ; département ;
  temps partiel (oui/non) et quotité en % ; entrée dans l'emploi au 1er janvier (oui/non) ;
  congé spécial ou arrêt maladie (oui/non), dates de début et de fin, eqTD de congé saisi par le
  validateur (P1) ; inclus dans la campagne (oui/non) avec motif d'exclusion
  (« Retraité », « Moins de 20 hEqTD — exclusion confirmée », autre), toujours décidée à la main (P5).
- Import de la liste des enseignants et du SLE (xlsx/csv) par mod/ose:managehr, avec écran de
  correspondance des colonnes mémorisé. Colonnes SLE utiles : identifiant, nom, prénom, campus,
  corps, etpt, nature du temps de travail, dates de début/fin de temps partiel, dates de
  début/fin des maladies, équivalent effectif.
  quotité = etpt × 100 ; temps partiel si la nature du temps de travail contient « partiel » ou
  si une date de temps partiel est renseignée.
- Écran de rapprochement liste des enseignants ↔ SLE : présents d'un seul côté, propositions de
  correspondance par distance d'édition ≤ 4, doublons (même courriel).
- Signalement, sans exclusion automatique, des agents dont le volume de cours prérempli est
  inférieur à 20 eqTD, avec le nombre d'encadrements, réunions, coordinations et missions.

DÉPARTEMENTS (ose_dept, ose_dept_head)
- Nom, campus, un ou deux responsables (utilisateurs Moodle). Valeurs initiales : D1, D2, D3,
  Basic Science, ESPV, Clinique, DEVE.
- L'affectation d'un agent est reprise de la campagne précédente ; les agents sans département
  apparaissent dans une liste « à compléter » qui bloque la publication du préremplissage.

PARAMÉTRAGE DES CALCULS (administration du module, par campagne)
Écran « Paramétrage » réservé à mod/ose:managecampaign, fait de neuf pages reliées par une
barre d'onglets Moodle ($OUTPUT->tabtree). Tout y est donnée :
1. Listes de valeurs : types d'heure, contextes de décompte, valeurs de « Réalisé » et de
   « Présence » (chacune avec l'indicateur « compte comme réalisé »), statuts en réunion,
   statuts d'agent, campus, cursus.
2. Variables : constantes nommées (identifiant, libellé, valeur, unité, description), par
   exemple div_deplacement, plafond_tc_ete, coef_janvier.
3. Tables : tables de correspondance nommées, à une ou plusieurs clés, par exemple
   coefficient par type d'heure, forfait par type d'encadrement, base de service et plafond
   d'heures complémentaires par statut, diviseur de réunion par statut et par instance.
4. Rubriques : pour chaque rubrique de la déclaration, la liste de ses champs (identifiant,
   libellé, type, liste de valeurs associée, obligatoire, modifiable par l'agent), sa valeur de
   base et son unité, la formule de l'eqTD d'une ligne, les plafonds éventuels par agent
   (formule d'agrégat), et l'indicateur « eqTD saisi directement ». Une rubrique peut être
   ajoutée, désactivée ou renommée sans toucher au code.
5. Synthèse de l'agent : suite ordonnée d'indicateurs nommés, chacun défini par une formule
   pouvant utiliser les indicateurs précédents (obligation de service, plafond HC, total
   réalisé, total sous plafond, HC dérogatoires, TC été en HC, HC sous plafond…).
6. Circuits de validation et formule de paiement (prompts 8 et 9).
7. Règles de validation d'office et seuils d'alerte (prompt 8).
8. Ventilation du tableau CNECA (prompt 9).
9. Repères d'aide à l'arbitrage (P1 à P3) : formules purement indicatives, jamais appliquées.
Pour chaque formule, l'écran offre : la liste des variables, tables, champs et fonctions
disponibles ; une validation à l'envoi (syntaxe, identifiants inconnus, références
circulaires) ; un banc d'essai (saisir des valeurs d'exemple, voir le résultat et le détail du
calcul) ; une simulation sur la campagne (nombre de lignes et d'agents dont le résultat
changerait, écart total) avant d'enregistrer.
Versionnement : chaque enregistrement crée une version du paramétrage (auteur, date, motif,
différences). À partir de l'état « declaration », une modification exige un motif et déclenche
le recalcul de la campagne avec rapport avant/après. Une campagne clôturée garde la version
exacte qui a servi à ses calculs.
Export et import JSON du paramétrage complet ; le jeu « 2025-2026 » (B1 à B8) est livré ainsi et
proposé à l'installation. Autres paramètres : période de TC été (repère pour P3), cursus
rattachés d'office à un contexte (par défaut : Master RAPC, IUT, Licence Pro → « FC »).

RAPPROCHEMENT DES NOMS (service mod_ose\local\matching\name_matcher)
Toutes les sources désignent les personnes par du texte libre. Reproduis exactement cet algorithme :
1. Normalisation : translittération ASCII, majuscules, ponctuation (tirets, apostrophes) → espace,
   espaces multiples réduits ; suppression des civilités M, MME, MLLE, DR, PR, PROF.
2. Clé « mots triés » : mots de la chaîne normalisée triés par ordre alphabétique (insensible à
   l'ordre nom/prénom).
3. Recherche dans l'ordre : a) table d'alias de la campagne (clé normalisée → agent) ;
   b) clé mots triés identique à celle de « nom prénom » ; c) nom d'usage court ;
   d) nom de famille seul, uniquement s'il est unique parmi les agents de la campagne.
4. Échec → file « noms à rapprocher » : jusqu'à 5 propositions (nom de famille exact unique,
   puis distance d'édition ≤ 3 sur la clé), avec la source et les identifiants des lignes concernées.
   Le gestionnaire choisit un agent (ce qui crée un alias réutilisable), marque « hors périmètre »
   (intervenant extérieur) ou « ignorer ».
5. Une ligne à plusieurs enseignants (séparateur virgule, ou « et ») est éclatée : une ligne par
   agent, avec indicateur « co-intervention ».
La table d'alias est reprise d'une campagne à l'autre.

MISE EN FORME ET PRATIQUES
- Tous ces écrans s'atteignent par la page sommaire « Administration » ; les listes (agents,
  départements, alias, noms à rapprocher, versions du paramétrage) suivent le modèle de liste
  de CLAUDE.md (filtres en GET, tri, pagination, actions en boutons, badges).
- Imports (liste des enseignants, SLE, paramétrage JSON) : le même parcours partout — gabarit
  téléchargeable, dépôt, correspondance des colonnes si les intitulés ne sont pas reconnus,
  aperçu (ce qui sera créé, modifié, laissé tel quel), erreurs ligne par ligne, confirmation,
  compte rendu. Une classe commune (mod_ose\local\import\preview) porte ce parcours ; les
  prompts 3 et 10 la réutilisent.
- Banc d'essai et simulation fonctionnent par envoi de formulaire, sans JavaScript : la page
  réaffiche la formule, les valeurs d'exemple, le résultat et le détail du calcul. Le résultat
  d'une simulation s'affiche avant le bouton « Enregistrer cette version ».
- Le paramétrage dépend de l'interpréteur du prompt 7. Dans ce prompt, pose une interface
  (mod_ose\local\calc\evaluator : validate, evaluate, trace) et une implémentation minimale
  suffisante pour le banc d'essai ; le prompt 7 la complète sans changer l'interface.
- Les dates d'absence et de maladie sont des données sensibles : lecture réservée dès
  maintenant à mod/ose:managehr et mod/ose:verify, et à l'agent pour les siennes (test).
- Deux gestionnaires qui enregistrent le paramétrage à partir de la même version : le second
  est refusé avec un message qui le dit, il ne recouvre pas le premier.
- INSTALL.md : sections « Référentiels » (agents, SLE, départements, rapprochement des noms)
  et « Paramétrage des calculs » ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Tests PHPUnit du name_matcher : accents, noms composés, particules, ordre inversé, civilités,
  nom de famille seul ambigu ou non, alias, co-intervention.
- Test Behat : un gestionnaire modifie un coefficient et une formule, utilise le banc d'essai,
  lance la simulation, enregistre ; la version précédente reste consultable.
- Une formule invalide ou une référence circulaire est refusée à l'enregistrement avec un
  message précis. L'export JSON suivi d'un import redonne un paramétrage identique.
- Recherche dans le code : aucune des valeurs numériques ni aucun libellé métier de B1 à B8 n'y
  figure (uniquement dans le fichier de paramétrage initial et dans les fixtures de test).
- Import d'un SLE de test : l'écran de rapprochement liste correctement les écarts ; un SLE aux
  colonnes dans le désordre, avec accents et lignes vides, est lu de la même façon.
- phpcs sans écart, suite PHPUnit verte sur PostgreSQL et MariaDB, version.php et CHANGELOG.md
  à jour.
```
