# Prompt 6 — Correction par l'agent, réalisé et prévisionnel

```text
Implémente l'interface de déclaration de l'agent (état « declaration » de la campagne).

PAGE « MA DÉCLARATION »
- Une page par rubrique, reliées par une barre d'onglets Moodle ($OUTPUT->tabtree), la
  « Synthèse » en tête. Compteur de lignes « A confirmer » restant à traiter sur chaque onglet.
- Synthèse (lecture seule, recalculée à chaque enregistrement) : identité, statut, temps partiel et
  quotité, congés, entrée au 1er janvier ; obligation de service, plafond HC, total réalisé, total
  sous plafond, HC dérogatoires, TC été en HC, HC sous plafond ; tableau par contexte et par
  rubrique avec colonnes CM, TP, TD, TC, TC été, A confirmer, eqTD pour l'année, et les mêmes
  colonnes pour le prévisionnel (B8).
- Chaque rubrique est une grille éditable : un tableau dont les cellules modifiables sont des
  champs de formulaire, enregistré par un bouton « Enregistrer » en tête et en pied de grille ;
  clavier et lecteur d'écran utilisables, filtres et tri, pagination au-delà de 100 lignes
  (l'enregistrement porte sur la page affichée, et changer de page avec des modifications non
  enregistrées est signalé).
- Enregistrement en place : un module AMD/ES6 (amd/src/declaration_grid.js, chargé par
  js_call_amd) enregistre chaque cellule dès qu'elle est quittée, par la fonction externe
  mod_ose_save_line (classes/external/save_line.php, déclarée dans db/services.php avec
  'ajax' => true), puis réaffiche sans recharger la page l'eqTD recalculé, le badge de la
  ligne, les compteurs des onglets et l'état « enregistré / en cours / en échec » de la
  cellule. Le commentaire obligatoire est demandé dans la ligne avant l'envoi. Un échec
  (réseau, session expirée, ligne modifiée ailleurs, règle refusée) laisse la valeur saisie
  dans le champ, la signale et dit pourquoi ; rien n'est perdu en silence. Le bouton
  « Enregistrer » reste : sans JavaScript la page fonctionne à l'identique.

CE QUE L'AGENT PEUT FAIRE SUR UNE LIGNE PRÉREMPLIE
- changer « Réalisé » / « Présence » (liste de valeurs du contexte commun) ;
- corriger heures, type d'heure, contexte, heures de déplacement, nombre, heures étudiantes,
  nombre d'enseignants, charge d'emploi du temps ;
- ajouter un commentaire (obligatoire dès qu'une valeur préremplie est modifiée) ;
- renseigner le prévisionnel de l'année suivante : Oui / Non / Par un autre enseignant /
  Pas cette année ; pour une mission : « à renouveler » Oui / Non.
Il ne peut ni supprimer une ligne préremplie (il la passe à « Non »), ni modifier son
identifiant, ni saisir un eqTD (sauf rubrique Missions, où la valeur reste soumise à validation).

AJOUT DE LIGNES
- L'agent peut ajouter des lignes dans chaque rubrique. Elles sont marquées « ajoutée par
  l'agent », exigent un commentaire et, pour les cours, tous les champs nécessaires au calcul.
- Une ligne incomplète (heures ou type manquant, contexte hors liste) affiche le détail de ce qui
  manque et bloque la soumission.
- Ajout de lignes purement prévisionnelles (activité nouvelle l'an prochain) : réalisé =
  « Pas cette année (pour le prévisionnel) », prévisionnel = Oui.
- Formations, expertises (organisme, heures annuelles, commentaire) et publications sont libres ;
  un rappel permanent indique qu'elles n'ouvrent pas droit à des OSE.

AIDE À LA SAISIE
- Chaque ligne affiche le détail du calcul de son eqTD (formule et valeurs).
- Affichage côte à côte « valeur initiale / valeur déclarée » pour toute ligne modifiée.
- Import et export xlsx de la déclaration au format du formulaire historique (mêmes feuilles et
  mêmes colonnes), pour les agents qui préfèrent travailler hors ligne ; l'import repasse par les
  mêmes contrôles et ne peut pas modifier les colonnes calculées.

SOUMISSION
- Bouton « Soumettre ma déclaration » : refusé s'il reste des lignes « A confirmer » ou
  incomplètes ; récapitulatif des écarts avec l'initiale (lignes ajoutées, modifiées, passées à
  « Non »), case d'attestation sur l'honneur, horodatage. Accusé de réception par notification.
- États d'une déclaration : non publiée → à compléter → soumise → en vérification →
  en attente de confirmation → validée ; plus « rouverte » (par le gestionnaire, avec échéance).
- Avant l'échéance, l'agent peut rappeler sa déclaration pour la modifier. Après l'échéance ou
  à la fermeture de l'état « declaration », seule une réouverture par le gestionnaire le permet.
- Rappels automatiques à J-14, J-7 et J-1 aux agents n'ayant pas soumis ; copie aux responsables
  de département à J-1. Une déclaration non soumise à la fermeture est signalée « non déposée » :
  le gestionnaire choisit de la traiter sur la base de l'initiale ou de la rouvrir.

RESPONSABLE DE DÉPARTEMENT
- Lecture seule des déclarations de son département et de leur état, sans les rubriques
  formations, expertises, publications si le paramètre de confidentialité est activé.

PRÉVISIONNEL
- La saisie du prévisionnel suit son propre état (prompt 1). Quand le réalisé est fermé et le
  prévisionnel encore ouvert, seules les colonnes de prévisionnel sont modifiables.
- À la clôture du prévisionnel : synthèse par agent, département, cursus et module (heures et eqTD
  prévus), écart au service dû, et liste des activités « Par un autre enseignant » ou
  « Pas cette année » à réattribuer. Export xlsx.

MISE EN FORME ET PRATIQUES
- En tête de « Ma déclaration », avant les onglets : l'état de la déclaration (badge et phrase),
  l'échéance, et ce qu'il reste à faire en clair (« 12 lignes à confirmer, 1 ligne incomplète »),
  chaque compteur menant à la liste filtrée correspondante. La page dit toujours à l'agent ce
  qu'on attend de lui et ce qui se passera ensuite.
- Une ligne modifiée, ajoutée ou incomplète porte un badge qui le dit ; le détail du calcul et
  la comparaison initiale / déclarée s'ouvrent dans une page de détail de la ligne (lien dans
  la colonne d'actions, retour par returnurl), pas dans une fenêtre surgissante.
- Ajout d'une ligne : formulaire moodleform propre à la rubrique, construit à partir des champs
  du paramétrage (aucun champ de rubrique en dur).
- Toutes les règles (commentaire obligatoire, champs non modifiables, eqTD non saisissable,
  ligne préremplie non supprimable, rubrique fermée, appartenance de la ligne à l'agent) sont
  appliquées par une seule classe côté serveur, que la grille, la page de détail, l'import xlsx
  et les fonctions externes appellent toutes. Le module AMD n'applique aucune règle : il envoie,
  et affiche la réponse.
- Module AMD : source ES6 dans amd/src, version compilée dans amd/build versionnée, chaînes par
  core/str, appels par core/ajax, messages par core/notification, zone d'état annoncée aux
  lecteurs d'écran (aria-live) ; aucun gabarit dupliqué côté client (les fragments réaffichés
  sont rendus par core/templates à partir des mêmes gabarits Mustache).
- Enregistrement : si la ligne a été modifiée ailleurs depuis l'affichage (autre onglet,
  complément de l'établissement, réouverture close), l'envoi est refusé pour cette ligne avec
  un message qui montre la valeur actuelle ; les autres lignes de la page sont enregistrées.
- Soumission et rappel : page de confirmation, POST avec sesskey, mise à jour conditionnelle sur
  l'état ; une double soumission ne crée qu'un accusé de réception.
- Import xlsx de la déclaration : parcours d'import commun (aperçu des écarts ligne par ligne,
  confirmation), une feuille illisible est nommée, rien n'est écrit avant confirmation. Export
  écrit en flux.
- Rappels J-14, J-7, J-1 : une tâche planifiée, un envoi au plus par agent et par échéance,
  textes personnalisables dans la page « Courriels ».
- Responsable de département : mêmes pages, en lecture seule, sans bouton d'action ; la liste
  des déclarations de son département suit le modèle de liste (recherche par nom, filtre par
  état, badges).
- Événements : ligne modifiée, ligne ajoutée, déclaration soumise, rappelée, rouverte.
  Consultation de la déclaration d'autrui journalisée.
- INSTALL.md : section « Déclaration des agents » et « Prévisionnel » ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Tests Behat (sans JavaScript) : modifier une ligne (commentaire exigé), ajouter une ligne,
  tentative de soumission bloquée par une ligne incomplète, soumission, rappel avant échéance.
- Un scénario @javascript : une cellule modifiée s'enregistre en place, l'eqTD et le compteur
  se mettent à jour, et la valeur est toujours là après rechargement de la page.
- Tests PHPUnit de mod_ose_save_line : mêmes refus que la grille (ligne d'autrui, champ non
  modifiable, commentaire manquant, rubrique fermée, version périmée).
- moodle-plugin-ci grunt passe (amd/build à jour) ; l'étape est ajoutée au workflow, et l'étape
  Behat laisse désormais moodle-plugin-ci démarrer son navigateur piloté.
- Test : un agent ne peut lire ni modifier la déclaration d'un autre, par l'interface comme par
  les fonctions externes.
- Test : un enregistrement sur une ligne modifiée entre-temps est refusé sans rien écraser.
- L'export xlsx suivi d'un réimport sans modification ne produit aucun écart.
- Une déclaration de 800 lignes s'affiche, se filtre et s'enregistre page par page sans
  dépasser les limites de temps et de mémoire par défaut de PHP.
- phpcs sans écart, suite verte sur PostgreSQL et MariaDB, version.php et CHANGELOG.md à jour.
```
