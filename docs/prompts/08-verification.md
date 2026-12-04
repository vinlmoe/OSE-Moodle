# Prompt 8 — Vérification, décisions et arbitrages du validateur

```text
Implémente la vérification des déclarations (état « verification »). Elle compare, ligne à ligne,
la déclaration de l'agent à l'initiale, valide d'office ce qui ne pose pas question et présente
le reste au validateur (mod/ose:verify). Le validateur garde toujours la main : toute validation
automatique est modifiable, et aucune règle particulière (P1 à P5) n'est appliquée sans lui.

1. RAPPROCHEMENT INITIAL ↔ DÉCLARÉ
Chaque ligne déclarée porte l'identifiant de sa ligne initiale. Nature de l'écart :
« identique », « heures modifiées », « type modifié », « type et heures modifiés », « ajoutée »,
« non réalisée » (passée à Non, Par un autre enseignant, Pas cette année), « supprimée » (cas des
déclarations importées par fichier). Pour une déclaration importée sans identifiants, clé de
secours : agent + module + intitulé + date (encadrement : agent + étudiant + titre ; réunion :
agent + instance + date) ; si la clé n'est pas unique, appariement par rang et drapeau
« appariement incertain ».

2. CLASSEMENT DES LIGNES DE COURS
- non réalisée : Réalisé différent de « Oui » ;
- surcharge RH : contexte « Heures Réalisées en surcharge RH » ;
- hors établissement : tout contexte autre que « Heures de l'établissement ou d'une formation
  co-accréditée » dans la rubrique Heures d'enseignement ;
- TC été : type « TC été » ;
- sous plafond (SSP) : le reste.

3. VALIDATION PROPOSÉE D'OFFICE (pré-décision, toujours modifiable)
Ces règles sont PARAMÉTRÉES dans l'administration du module (page « Règles de validation ») :
pour chaque rubrique, activation de la validation d'office, périmètre de comparaison (ligne,
agent, agent + cursus…), valeur comparée, tolérance, circuit attribué. Chaque règle peut être
désactivée, auquel cas tout passe par le validateur. Paramétrage initial 2025-2026 :
- Heures d'enseignement : si le total SSP déclaré de l'agent est inférieur ou égal à son total
  initial hors TC été → toutes ses lignes SSP sont validées « SSP ». Sinon, seules ses lignes
  identiques à l'initiale le sont ; les autres attendent une décision.
- Hors établissement → « NonVerif » (conservée pour information, hors paiement).
- TC été et surcharge RH → jamais validées d'office : décision du validateur (P2, P3).
- FC / CHELS : groupe = agent + cursus ; seules les lignes Réalisé = Oui comptent ; si le total
  déclaré du groupe ne dépasse pas l'initial et que le circuit de financement est reconnu, la
  ligne est validée dans ce circuit ; un circuit inconnu n'est jamais validé d'office.
- Réunion : présente dans l'initiale avec une durée non supérieure → « SSP ».
- Encadrement, coordination, visite, mission : présente dans l'initiale avec une valeur de base
  (nombre, heures étudiantes, eqTD de mission) non supérieure → « SSP ».
- Innovation : comparaison sur le total plafonné de l'agent.
- Dans tous les cas : ligne ajoutée ou valeur en hausse → « A vérifier » ; eqTD non calculable →
  « Incomplète » (jamais validée tant qu'elle n'est pas corrigée).
- Seuil d'alerte paramétrable (10 % par défaut) : les agents dont le déclaré dépasse l'initial de
  plus que le seuil sont mis en tête de file, avec graphique initial / déclaré par agent.

4. CIRCUITS DE VALIDATION (liste paramétrée dans l'administration, par campagne : libellé,
   colonne du bilan alimentée, rôle « compte dans le service », « dérogatoire payé » ou
   « affiché pour information ». Valeurs initiales :)
SSP, TCété, SurchargeRH, Cong Spé, FC, CHELS, RAPC, ENSV, MAEVA, BEA, MASTER CANCER, IOH,
Licence/BUT animal de labo, NonVerif, NonValid.
États d'attente, hors paiement : « A vérifier », « Incomplète », « En attente de confirmation ».

5. ÉCRAN DE DÉCISION
File de travail filtrable par agent, département, rubrique, nature d'écart, état. Pour chaque
ligne : initiale et déclarée côte à côte, écart en eqTD, totaux de l'agent, commentaire de
l'agent, pièces du lot d'origine. Décisions possibles, sur une ligne, une sélection ou un groupe
(agent + rubrique) :
- Valider dans un circuit (liste du point 4).
- « Initiale (modification non validée) » : la ligne est validée avec les heures et le type de
  l'initiale ; pour une ligne ajoutée, elle est refusée (« NonValid »).
- « Déplacée vers une autre catégorie » : vers un autre circuit (la ligne garde son cursus), ou
  vers une rubrique d'activité (encadrement, visite, réunion, coordination, innovation). L'eqTD
  est alors recalculé avec le barème de la destination ; le validateur saisit la valeur de base
  dans l'unité de la destination (heures, nombre, demi-journées, heures étudiantes) et, pour
  l'encadrement, le type.
- Corriger la valeur de base : l'eqTD n'est jamais saisi, il est recalculé ; l'écran affiche
  « base → eqTD (avant : x) ».
- « En attente de confirmation » : question à poser (voir point 6).
- Refuser (« NonValid ») avec motif.
Le motif est obligatoire sauf pour la validation simple. Une décision de ligne l'emporte sur une
décision de groupe, qui l'emporte sur la validation d'office. Chaque décision est versionnée
(auteur, date, valeur précédente) et réversible tant que la campagne n'est pas clôturée.

6. DEMANDES DE CONFIRMATION
Une ligne « En attente de confirmation » est adressée, au choix du validateur, à l'agent, au
responsable de formation ou au responsable de département, avec la question. Le destinataire
répond dans Moodle : « Confirmé », « Refusé », « À modifier » + commentaire. La réponse revient
dans la file du validateur, qui tranche ; elle ne vaut jamais décision à elle seule.
Export xlsx des demandes en cours, par destinataire.

7. ARBITRAGES MANUELS (règles particulières P1 à P5)
Outil dédié, réservé au validateur, pour tout ce qui sort du barème général :
- ajouter une ligne manuelle à un agent (identifiant MANUEL-…), par exemple un forfait de service
  sans dépôt ou une activité reconnue hors source ;
- fixer l'eqTD de congé (P1) et les heures de surcharge RH (P2), avec affichage des repères ;
- convertir des TC en TC été, ou l'inverse (P3) ;
- plafonner un volume en remplaçant un ensemble de lignes par une ligne arbitrée, les lignes
  d'origine restant visibles et marquées « remplacées » ;
- reclasser le circuit de financement d'un ensemble de lignes ;
- ajouter une ligne d'ajustement positive ou négative pour atteindre un total arbitré ;
- forcer la validation ou le refus d'une ligne.
Chaque arbitrage exige un motif, apparaît dans le registre « Arbitrages manuels » (agent,
identifiant, module, intitulé, eqTD, circuit, motif, auteur, date) et dans l'OSE individuel de
l'agent. Un modèle d'arbitrage peut être enregistré pour être PROPOSÉ l'année suivante ; il
n'est jamais rejoué automatiquement.

8. CLÔTURE DE LA VÉRIFICATION D'UN AGENT
Un agent est « validé » quand aucune de ses lignes n'est en attente. Le validateur peut valider
malgré des lignes « A vérifier » restantes, qui sont alors exclues du paiement et listées comme
telles. Rouvrir un agent validé exige un motif. Si un agent a plusieurs dépôts de fichiers, seul
le dernier est pris en compte, les autres sont archivés.

MISE EN FORME ET PRATIQUES
- Page d'arrivée du validateur : ses actions en attente classées par priorité — agents au-delà
  du seuil d'alerte, réponses reçues aux demandes de confirmation, lignes « A vérifier »,
  lignes incomplètes, agents prêts à valider — chacune avec son compteur et son bouton. C'est
  le point de départ de son travail ; les tableaux d'ensemble restent à un clic.
- Deux niveaux de page : la file (modèle de liste : filtres en GET, tri, pagination, badges
  d'état et de nature d'écart, cases à cocher pour la sélection) et la page d'un agent (ses
  totaux initial / déclaré / validé en tête, puis ses lignes par rubrique, initiale et déclarée
  côte à côte dans le même tableau).
- Une décision = un formulaire moodleform (circuit, valeur de base, type, motif) sur une page à
  part, avec returnurl vers la file filtrée d'où l'on vient ; après décision, retour à la file
  au même endroit. Une décision en lot ou de groupe passe par une page de confirmation qui
  donne le nombre de lignes, l'effet en eqTD et les lignes qui gardent leur décision propre.
- Deux validateurs travaillent en même temps : chaque décision porte la version de la ligne
  affichée ; si elle a changé, la décision est refusée pour cette ligne avec l'auteur et la
  date de la décision concurrente, sans rien écraser. Une décision en lot s'applique dans une
  transaction et rapporte les lignes refusées.
- La validation d'office est une tâche ad hoc idempotente : la rejouer ne revalide pas une
  ligne que le validateur a décidée, et ne laisse pas validée une ligne qu'une nouvelle passe
  ne valide plus.
- Demandes de confirmation : le destinataire les trouve sur sa page d'arrivée, répond par un
  formulaire ; courriel d'envoi et de relance personnalisables dans la page « Courriels » ;
  une relance au plus par 24 heures.
- Graphique initial / déclaré : core\chart_bar, toujours doublé du tableau de ses valeurs.
- Registre des arbitrages et historique des décisions : listes consultables et exportables
  (API dataformat), jamais modifiables.
- Événements : ligne décidée, décision annulée, arbitrage manuel, demande de confirmation
  envoyée et répondue, agent validé, agent rouvert.
- INSTALL.md : sections « Vérification » (règles d'office, circuits, décisions, priorités entre
  décisions) et « Arbitrages manuels » ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Tests PHPUnit : chaque nature d'écart ; chaque règle de validation d'office ; priorité ligne >
  groupe > office ; « Initiale » sur ligne modifiée et sur ligne ajoutée ; « Déplacée » vers
  chaque destination ; ligne incomplète jamais validée ; une ligne non réalisée n'est jamais
  comptée, quelle que soit la rubrique (coordination et visites comprises).
- Test : aucune ligne TC été, surcharge RH ou congé n'est validée sans action du validateur.
- Test : deux décisions concurrentes sur la même ligne — la seconde est refusée ; validation
  d'office rejouée deux fois — même résultat.
- Test Behat (sans JavaScript) : parcours complet d'un agent à étudier, avec une demande de
  confirmation et un arbitrage manuel.
- phpcs sans écart, suite verte sur PostgreSQL et MariaDB, version.php et CHANGELOG.md à jour.
```
