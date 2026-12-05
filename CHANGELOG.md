# Journal des modifications

Toutes les modifications notables du module `mod_ose` sont consignées ici.
Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le projet suit le
[versionnage sémantique](https://semver.org/lang/fr/).

## Non publié

## mod_ose 0.5.0 — 2026-12-05

Version 2026120500, alpha. La mise à niveau depuis 0.4.2 crée les tables `ose_prefill_run`,
`ose_line_key`, `ose_prefill_line`, `ose_prefill_proposal`, `ose_publication`,
`ose_line_initial` et `ose_line` ; aucune donnée existante n'est modifiée.

### Ajouté

- Préremplissage des déclarations (`prefill.php`, `\mod_ose\local\prefill\generator`) : tâche
  ad hoc `generate_prefill`, à partir des seuls lots acceptés, par paquets, reprise sans doublon
  après une panne, avancement affiché. Rubriques enseignement, FC / CHELS, réunions (calendrier
  des instances × composition, S8, S12), encadrement, coordination, visites, missions,
  publications, formations et expertises reprises de la campagne précédente.
- Identifiants de ligne lisibles et stables (`COURS_00001`, `REU_00001`, `ENC_00001`,
  `MOD_00001`, `VIS_00001`, `MIS_00001`…), conservés d'une génération à l'autre et jamais
  réutilisés.
- Propositions d'arbitrage P1 à P5 (congé, surcharge RH, TC d'été, séances signalées, faible
  activité) : jamais appliquées d'office ; acceptées ou écartées une à une ou en lot, après une
  page de confirmation et avec un motif (`prefill_proposals.php`). Mention « arbitrage du
  validateur » sur les lignes concernées.
- Contrôles avant publication (`prefill_cases.php`) avec badges, bloquants en tête, liste des
  cas ; contrôles bloquants réglés par la variable `controles_bloquants` (par défaut noms non
  rapprochés, agents sans département, agents sans courriel). Synthèse par agent et écart avec la
  campagne précédente ; détail d'un agent (`prefill_agent.php`).
- Publication pour un agent, un département ou tous (`prefill_publish.php`) : instantané initial
  immuable `ose_line_initial`, copie de travail `ose_line`, notification à l'agent (fournisseur
  `declarationnotice`) et copie aux responsables de son département ; un agent n'est jamais
  publié ni notifié deux fois, même par deux publications simultanées ; envoi refusé tant
  qu'un destinataire pose problème. Aperçu du courriel sur la page de confirmation.
- Complément après publication : une source acceptée plus tard relance la génération ; les
  lignes nouvelles sont ajoutées « par l'établissement » sans écraser le travail de l'agent, qui
  en est prévenu.
- Page d'arrivée de l'agent : date de publication, nombre de lignes et lignes ajoutées depuis.
- Événements `prefill_generated`, `prefill_proposal_decided`, `initial_published`,
  `complement_added`.
- Paramétrage livré : liste `contextes_fc` ; variables `contexte_defaut`, `contexte_surcharge`,
  `realise_defaut`, `realise_a_confirmer`, `tc_ete_type`, `controles_bloquants`.
- Sauvegarde et restauration des sept nouvelles tables (données utilisateur) ; confidentialité :
  export des lignes de déclaration d'un agent, effacement de ses lignes, propositions,
  publications et instantanés.
- Générateur de tests : `create_accepted_batch`, paramétrage `preset:<nom>` et lignes de sources
  acceptées pour Behat ; page Behat « Pre-filling ».

## mod_ose 0.4.2 — 2026-12-05

Version 2026120405, alpha. La mise à niveau depuis 0.4.1 crée les tables
`ose_reassign_proposal` et `ose_reassign_ask`, ajoute `proposalid` et `coagentids` à
`ose_line_reassign`, dont l'index sur l'empreinte n'est plus unique ; chaque réattribution déjà
faite devient une proposition acceptée.

### Ajouté

- Circuit de validation des réattributions (`reassign_proposal.php`, `reassign_notifier`) :
  hors gestionnaire des sources, une réattribution est une proposition ; les collègues concernés
  reçoivent un message, confirment ou contestent avec un motif ; une contestation, ou un
  collègue sans compte, la renvoie au gestionnaire des sources qui applique ou refuse. L'auteur
  peut la retirer tant qu'elle n'est pas tranchée. Deux fournisseurs de messages :
  `reassignrequest` et `reassignarbitration`.
- Un enseignant propose depuis sa page de déclaration (« Un cours mal attribué ? ») : il voit
  ses lignes et les noms non reconnus, les lignes de ses collègues par une recherche précise, et
  ne propose que ce qui le concerne. Les demandes qui l'attendent y sont signalées.
- Une ligne peut revenir à plusieurs enseignants, chacun en co-intervention.
- Grille de saisie : listes filtrées au clavier (module AMD `mod_ose/combobox`) pour les noms
  (plusieurs, séparés par des virgules), les types d'heure (« CM/TD ») et les champs de texte
  (liste du paramétrage nommée par `suggest`, valeurs déjà saisies) ; sélecteur de date ;
  oui/non en liste. Les listes de données HTML restent l'aide sans JavaScript.
- Réattribution : choix des personnes dans une liste où l'on tape le nom, nombre de lignes
  cochées, option « toutes les lignes trouvées » sur toutes les pages.

### Modifié

- « Garder aussi la ligne pour la personne d'origine » devient « Enseignement partagé ».
- Le bas de la page de réattribution liste les propositions (en attente d'abord) puis les
  décisions appliquées.

## mod_ose 0.4.1 — 2026-12-05

Version 2026120404, alpha. La mise à niveau depuis 0.4.0 crée la table `ose_line_reassign` et
ajoute la colonne `reassignid` à `ose_source_line` ; aucune donnée existante n'est modifiée.

### Ajouté

- Réattribution des lignes attribuées à tort (`reassign.php`, `line_reassigner`) : recherche par
  mots, personne, source et dates, sélection multiple, agent cible, motif, confirmation,
  co-intervention possible. La décision est réappliquée à chaque nouvelle analyse tant que la
  ligne ne change pas, et s'annule. Périmètre limité à ce que chacun lit déjà.
- Rapport d'un dépôt : lien « Corriger ou compléter en ligne » quelle que soit l'origine du dépôt.

### Modifié

- Grille de saisie : un tableau, une ligne par élément, qui reprend les lignes du dépôt en
  vigueur. Correction, suppression et ajout de lignes ; le dépôt porte ce que la grille montre.
  Colonnes obligatoires marquées, listes déroulantes, suggestions de noms et de types d'heure,
  format de date indiqué. « Enregistrer et vérifier » affiche les remarques sous chaque ligne
  avant tout dépôt. Pagination sous la limite `max_input_vars`. La touche Entrée ne dépose plus.
- Rapport d'analyse : le contenu d'une ligne nomme ses champs, dates au format JJ/MM/AAAA.
- Un nom non reconnu reste signalé quand une autre anomalie de la ligne l'emporte sur son état.
- Barre de navigation : la destination de la page courante est mise en évidence.

### Corrigé

- « Ajouter des lignes » et les pièces jointes n'étaient accessibles qu'en dépliant la dernière
  ligne de la grille.
- Un dépôt par la grille remplaçait sans avertissement un dépôt fait par fichier.

## mod_ose 0.4.0 — 2026-12-04

Version 2026120403, alpha. La mise à niveau depuis 0.3.0 crée deux tables (`ose_hp_rule`,
`ose_connector_state`) ; aucune donnée existante n'est modifiée.

### Ajouté

- Connecteurs (`\mod_ose\local\connector`) : interface `connector` (test_connection, fetch,
  map), client séparé du connecteur, exécution par `sync_manager`. Chaque synchronisation crée un
  lot de source soumis au contrôle et à l'acceptation ; aucune n'écrit dans les déclarations.
- Page « Connecteurs » : état, dernière synchronisation réussie, dernier échec, âge du cache,
  boutons « Tester la connexion » et « Synchroniser maintenant ».
- Cache de la dernière réponse valide et bascule sur ce cache, annoncée à l'écran, quand le
  service ne répond pas. Synchronisation reprenable, sans lot à moitié écrit ni doublon.
- Emploi du temps (type C1) : import du fichier « Extraction HP » par le parcours commun,
  conversion des durées, développement des périodes en une séance par semaine, lignes non
  retenues avec leur motif. Le client du service web ne fait encore que tester l'adresse : ses
  opérations restent à renseigner pour l'établissement.
- Moteur de règles de classement (`ose_hp_rule`) : règles ordonnées et éditables, jeu
  « 2025-2026 » livré, compteur de séances par règle, simulation avant application, reprise
  d'une campagne à l'autre.
- Contrôles de l'emploi du temps : périodes développées, lignes non retenues, séances à
  plusieurs enseignants, chevauchements, enseignants non reconnus, et deux listes de
  signalement pour le validateur.
- Publications (type C2) : requête sur la collection de l'établissement, attribution aux
  agents, dédoublonnage, requête de contrôle par auteur dont les résultats sont proposés « à
  vérifier » et retenus ou écartés par le gestionnaire.
- Annuaire : point d'extension `directory_client` pour un export RH automatisé.
- Réglages du site `hpurl`, `hpuser`, `hppassword`, `halurl`, `halcollection`, `haldoctype`,
  `halyearsback` ; tâches planifiées `sync_hyperplanning` et `sync_hal`.
- Liste `hp_types_decomptes` et variables `hp_type_ete`, `hp_statuts_signales`,
  `hal_statuts_controle` ajoutées au jeu de paramètres « 2025-2026 ».
- Sauvegarde et restauration des règles de classement ; confidentialité : auteur d'une règle,
  et envoi du nom de l'agent à l'archive ouverte déclaré.

### Modifié

- Un type de source peut être alimenté par un connecteur : il n'est pas proposé aux déposants,
  et l'acceptation ou le rejet de son lot n'envoie pas de courriel.
- Le rapport d'un lot compte les propositions à vérifier.

## mod_ose 0.3.0 — 2026-12-04

Version 2026120402, alpha. La mise à niveau depuis 0.2.0 crée quatre tables ; aucune donnée
existante n'est modifiée.

### Ajouté

- Collecte des sources : page « Mes dépôts » pour les déposants désignés (plus proche échéance
  en tête, badge d'état, une action principale), dépôt par gabarit xlsx, par fichier xlsx, xls
  ou csv, ou par grille en ligne sans JavaScript.
- Douze types de source, S1 à S12, une classe `\mod_ose\local\source\<type>` chacun :
  colonnes, intitulés reconnus, scission d'une ligne à deux types d'heure, lecture de toutes
  les feuilles d'un planning, colonnes d'heures par type, rôles d'une thèse.
- Lot de dépôt (`ose_source_batch`, `ose_source_line`) : brouillon, déposé, contrôlé, accepté,
  rejeté avec motif, remplacé sans suppression. Fichier d'origine et pièces jointes conservés.
- Analyse commune : colonnes obligatoires, types, dates dans l'année (une date hors période est
  isolée et signalée, pas rejetée), doublons, rapprochement des noms. Correspondance de
  colonnes mémorisée par source ; cellules fusionnées propagées. Gros fichier analysé par une
  tâche ad hoc rejouable.
- Écran « Sources » du gestionnaire : matrice des sources et des déposants, relance
  individuelle ou groupée, rapport d'analyse, acceptation et rejet réservés à l'état
  « contrôlé ». Dépôts à contrôler dans les actions en attente du suivi de la campagne.
- Écran « Sources attendues » : type, périmètre, échéance et déposants de chaque source.
- Courriels par l'API Messages : ouverture, rappels avant l'échéance, relance, rejet,
  acceptation ; textes personnalisables sur la page « Courriels ». Table `ose_notification`
  qui garantit qu'un rappel n'est jamais envoyé deux fois.
- Réglages `reminderdays` et `analysisthreshold` ; tâche programmée d'envoi des notifications.
- Listes et variables des sources ajoutées au jeu de paramètres « 2025-2026 ».
- Sauvegarde, restauration et confidentialité étendues aux dépôts, aux notifications et aux
  modèles de courriel.

### Modifié

- Le lecteur de tableaux lit au besoin toutes les feuilles d'un classeur et propage les
  cellules fusionnées.
- L'assistant de création reprend la correspondance de colonnes de chaque source.

## mod_ose 0.2.0 — 2026-12-04

Version 2026120401, alpha. La mise à niveau depuis 0.1.0 crée sept tables ; aucune donnée
existante n'est modifiée.

### Ajouté

- Référentiel des agents (`ose_agent`), une fiche par agent et par campagne : liste filtrable,
  triable et paginée, formulaire, exclusion toujours décidée à la main et motivée, liste « à
  compléter » des agents sans département.
- Données d'absence (dates de congé ou d'arrêt, eqTD de congé) lues seulement avec
  `mod/ose:managehr` ou `mod/ose:verify`, et par l'agent pour les siennes ; le journal n'en
  consigne jamais la valeur.
- Parcours d'import commun (`\mod_ose\local\import\preview`) : gabarit, dépôt d'un fichier xlsx
  ou csv ou d'un contenu collé, correspondance des colonnes mémorisée, aperçu, erreurs ligne par
  ligne, confirmation unique, compte rendu. Deux imports l'utilisent : liste des enseignants et SLE.
- Écran de rapprochement liste des enseignants ↔ SLE : présents d'un seul côté, propositions par
  distance d'édition, doublons de courriel.
- Départements : gestion des noms, campus et responsables (un ou deux).
- Rapprochement des noms (`\mod_ose\local\matching\name_matcher`) : normalisation, clé « mots
  triés », alias, nom d'usage court, nom de famille unique, file « noms à rapprocher » avec
  propositions, éclatement des lignes à plusieurs enseignants. Alias repris d'une campagne à
  l'autre.
- Paramétrage des calculs en neuf pages à onglets : listes de valeurs, variables, tables,
  rubriques, synthèse de l'agent, circuits et paiement, règles et seuils, tableau CNECA, repères
  d'arbitrage. Brouillon par gestionnaire, banc d'essai d'une formule, simulation sur la
  campagne, versions (auteur, date, motif, différences), export et import JSON.
- Jeu de paramètres « 2025-2026 » livré dans `db/presets/2025-2026.json` et proposé à toute
  campagne sans paramétrage.
- Interface `\mod_ose\local\calc\evaluator` (validate, evaluate, trace) et son implémentation
  `formula_evaluator` : analyse et calcul d'une formule sans jamais exécuter de code.
- Reprises « Barèmes et listes », « Agents » et « Alias » de l'assistant de création désormais
  disponibles.
- Encadré « Ma situation » sur la page de l'agent.
- Page « Mon département » : entre collègues, seul le responsable d'un département lit les
  fiches des agents de ce département, en lecture seule et sans les données d'absence.
- Événements `agent_saved`, `config_saved`, `import_completed`, `name_resolved`.
- Sauvegarde, restauration et confidentialité étendues aux nouvelles tables.

### Modifié

- L'enregistrement d'une version du paramétrage est refusé si la version en vigueur a changé
  depuis le début de la modification : le second gestionnaire ne recouvre pas le premier.
- À partir de l'état « Déclaration », une nouvelle version du paramétrage exige un motif et est
  journalisée comme appelant le recalcul de la campagne.

### Base de données

- Nouvelles tables : `ose_agent`, `ose_alias`, `ose_unmatched`, `ose_config`,
  `ose_config_draft`, `ose_import`, `ose_import_map`.

## mod_ose 0.1.0 — 2026-12-04

Version 2026120400, alpha. Moodle 4.5 ou plus récent, PHP 8.1 ou plus récent.

### Ajouté

- Squelette du module d'activité : instance unique par établissement, formulaire de réglages,
  icônes, styles préfixés `ose-`, chaînes françaises et anglaises.
- Treize capacités réparties sur les rôles standard de Moodle ; aucun rôle propre au module.
- Responsabilités portées par des données (`\mod_ose\local\responsibility`) : déposant désigné
  d'une source, responsable d'un département. La capacité seule n'ouvre rien.
- Campagnes : création par un assistant en quatre étapes avec retour en arrière sans perte,
  modification des échéances, reprise des départements et des sources attendues de la campagne
  précédente.
- Machine à états du réalisé (préparation, collecte, contrôle, déclaration, vérification,
  validée, clôturée) et du prévisionnel (fermé, ouvert, clos, repris) : page de confirmation,
  motif obligatoire pour tout retour en arrière, mise à jour conditionnelle sous verrou, une
  seule campagne en cours par instance.
- Réouverture individuelle d'une déclaration pendant la vérification, avec échéance propre.
- Journal (`ose_log`) consultable et filtrable, et événements Moodle correspondants.
- Pages d'arrivée par rôle : agent (état de sa déclaration, responsabilités, historique),
  gestionnaire (frise des états, compteurs, transitions), direction (tableaux de bord, vides à
  ce stade) ; barre de navigation commune ; page sommaire « Administration ».
- Gabarits communs `list_filters`, `actions`, `status_badge`, `campaign_timeline`, `counters`.
- Sauvegarde et restauration, fournisseur de confidentialité.
- Générateur de tests, définitions d'étapes Behat, tests PHPUnit et Behat.
- Contrôle continu : style Moodle et `moodle-plugin-ci` sur trois combinaisons.
