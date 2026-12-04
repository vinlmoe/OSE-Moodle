# Prompt 5 — Préremplissage et publication des initiales

```text
Implémente la génération du préremplissage de mod_ose (état « controle » de la campagne).

GÉNÉRATION (tâche ad hoc relançable, idempotente)
À partir des seuls lots acceptés, construire pour chaque agent inclus les lignes des rubriques :
- Heures d'enseignement : séances Hyperplanning et sources S1, S2 dont le contexte n'est ni FC,
  ni FC ENSV, ni CHELS et dont le cursus n'est pas rattaché d'office à la FC.
  Champs : cursus, module, intitulé, date, créneau, lieu, enseignants inscrits, heures, type,
  contexte (par défaut « Heures de l'établissement ou d'une formation co-accréditée »),
  heures de déplacement, eqTD calculé, réalisé.
  Réalisé = « Oui » ; « A confirmer » si la séance compte plusieurs enseignants.
- Heures FC / CHELS : les autres cours (S3 et cursus rattachés), réalisé = « Oui ».
- Réunions : produit calendrier des instances × composition (S6 × S7), plus S8 et S12.
  Présence = « A confirmer » sauf présence attestée par la source ; déplacement de 3 h si le
  campus de l'agent diffère du lieu ; pas de déplacement en distanciel.
- Encadrement : S4 et S5, forfait issu du barème, réalisé = « Oui ».
- Coordination : offre de formation de l'année (S9) en priorité ; à défaut, coordinations de la
  campagne précédente absentes de S9 (clé de dédoublonnage : agent + module normalisé).
  Nombre d'enseignants et charge d'emploi du temps laissés à compléter par l'agent.
- Organisation de visite : S11, plus les visites validées de la campagne précédente, marquées
  « A confirmer » avec le commentaire « Reprise de l'année précédente ».
- Missions : S10.
- Publications : connecteur HAL.
- Formations et expertises : reprise de la déclaration validée de la campagne précédente.
- Statut : référentiel agents.
Aucune règle particulière (P1 à P5) n'est appliquée par la génération : l'écran de contrôle
présente au validateur les propositions correspondantes (TC d'été, repère de surcharge RH par
service clinique, soutenances PCEA, repères de congé), qu'il accepte, modifie ou écarte une à une
ou en lot avant publication. Une proposition acceptée crée ou modifie la ligne avec la mention
« arbitrage du validateur » et son motif.
Chaque ligne reçoit un identifiant stable et lisible, unique dans la campagne :
COURS_00001, REU_00001, ENC_00001, MOD_00001, VIS_00001, MIS_00001. Une régénération conserve
l'identifiant des lignes inchangées (clé : source + ligne d'origine + agent).

CONTRÔLES AVANT PUBLICATION (écran « contrôle du préremplissage »)
- noms non rapprochés restants ; agents sans département, sans courriel ou sans statut ;
- agents à faible activité (< 20 eqTD de cours) non arbitrés ;
- séances à plusieurs enseignants ; chevauchements ; lignes hors période ;
- membres de groupe de travail sans réunion attribuée ;
- EC sans publication ;
- synthèse par agent (nombre de lignes et eqTD par rubrique) et comparaison avec le total validé
  de la campagne précédente, écart en valeur et en %.
Les contrôles bloquants sont paramétrables ; par défaut : noms non rapprochés, agent sans
département, agent sans courriel.

PUBLICATION
- Le gestionnaire publie pour tous, pour un département ou pour un agent (essai sur un compte de
  test d'abord). La publication fige un INSTANTANÉ INITIAL immuable (table ose_line_initial) et
  crée la copie de travail de l'agent (ose_line).
- Notification à l'agent, copie aux responsables de son département, avec lien direct, échéance
  et rappel des règles : la synthèse n'est pas modifiable ; seules les rubriques sont à vérifier
  et compléter ; formations, expertises et publications n'ouvrent pas droit à des OSE ; un dépôt
  dans les délais conditionne le paiement des heures complémentaires.
- Journal d'envoi : un agent déjà notifié n'est jamais notifié deux fois par erreur ; un envoi
  général est refusé tant qu'une anomalie de destinataire subsiste.
- Un complément de source arrivé après publication crée des lignes « ajoutées par
  l'établissement », notifiées à l'agent, sans jamais écraser ses modifications.

MISE EN FORME ET PRATIQUES
- Écran de contrôle : une page d'ensemble, un contrôle par ligne — libellé, nombre de cas,
  badge (bloquant, à regarder, sans objet), bouton « Voir » vers la liste filtrée des cas. Les
  contrôles bloquants sont en tête ; le bouton « Publier » ne s'affiche que lorsqu'ils sont
  levés, et la page dit sinon lesquels restent.
- Propositions d'arbitrage (P1 à P5) : liste avec cases à cocher et actions en lot (accepter,
  écarter), chacune suivie d'une page de confirmation qui rappelle le nombre de lignes et
  demande le motif.
- Publication : page de confirmation qui donne le périmètre (tous, département, agent), le
  nombre d'agents, le nombre de lignes et le texte du courriel tel qu'il partira.
- Génération : la tâche ad hoc affiche son avancement sur l'écran de contrôle (en cours,
  terminée, en échec avec le message) ; relancée après une panne, elle reprend sans doublon.
  Lecture et écriture par lots, sans charger la campagne entière en mémoire.
- Courriel de publication : texte par défaut en chaînes de langue, personnalisable dans la page
  « Courriels ». La création de l'envoi et son expédition sont suivies séparément : un échec
  d'expédition reste éligible à une nouvelle tentative, sans renvoi à ceux qui ont déjà reçu.
- Sauvegarde et restauration emportent le journal d'envoi : une instance restaurée ou copiée ne
  renotifie personne.
- Immuabilité de l'initiale : garantie dans la couche d'accès aux données (aucune méthode
  d'écriture sur ose_line_initial hors de la publication), pas seulement dans l'interface.
- Événements : préremplissage généré, proposition arbitrée, initiale publiée, complément ajouté.
- INSTALL.md : section « Préremplissage et publication » ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Tests PHPUnit : génération complète sur un jeu de 5 agents fictifs couvrant chaque rubrique,
  résultat attendu ligne à ligne ; idempotence (deux générations = mêmes identifiants) ;
  reprise après une panne simulée au milieu de la génération.
- L'instantané initial ne peut être modifié par aucune API (test).
- Test : deux publications lancées en même temps pour le même agent ne créent qu'une initiale
  et qu'un envoi.
- Test Behat : génération, contrôle bloquant levé, publication à un agent, réception.
- phpcs sans écart, suite verte sur PostgreSQL et MariaDB, version.php et CHANGELOG.md à jour.
```
