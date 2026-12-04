# Installation et mise en place de `mod_ose`

Module d'activité Moodle des obligations de service des enseignants (OSE).
Version 0.1.0 (2026120400), alpha — Moodle 4.5 ou plus récent, PHP 8.1 ou plus récent,
PostgreSQL ou MariaDB.

## 1. Installation

1. Copier le dossier `mod/ose` du dépôt dans le dossier `mod/` de Moodle, de sorte que
   `mod/ose/version.php` existe.
2. Se connecter en administrateur : Moodle propose la mise à jour de la base. On peut aussi la
   lancer en ligne de commande :

   ```bash
   php admin/cli/upgrade.php
   ```

3. Régler le fuseau horaire de la plateforme et le forcer (*Administration du site → Lieu →
   Réglages du lieu*, réglage `forcetimezone`). Les échéances des campagnes sont des dates : sans
   fuseau forcé, deux personnes peuvent ne pas voir le même jour. La page de réglages du module
   (*Administration du site → Plugins → Modules d'activité → OSE*) affiche un avertissement tant
   que ce n'est pas fait.

La désinstallation se fait par *Administration du site → Plugins → Vue d'ensemble des plugins*,
ou par `php admin/cli/uninstall_plugins.php --plugins=mod_ose --run`. Elle supprime toutes les
tables du module.

## 2. Rôles et capacités

### Rôles

Le module n'utilise que les rôles standard de Moodle. **Aucun rôle propre au module ne doit être
créé.**

| Rôle Moodle | Rôle fonctionnel | Droits |
|---|---|---|
| Étudiant (`student`) | Agent | Consulte et corrige sa propre déclaration. Dépose les sources dont il est le déposant désigné ; lit les déclarations du département dont il est responsable. |
| Enseignant non éditeur (`teacher`) | Direction | Tableaux de bord, lecture de toutes les déclarations, exports. |
| Enseignant (`editingteacher`) | Gestionnaire, validateur, RH | Campagnes, sources, préremplissage, vérification, exports, données RH, administration du module. |
| Gestionnaire (`manager`) | Administration | Toutes les capacités. |

Chef de service et responsable de département ne sont pas des rôles. Un enseignant-chercheur est
un agent qui peut, en plus, porter une responsabilité : être le déposant désigné d'une source
attendue, ou le responsable d'un département. `mod/ose:deposit` et `mod/ose:viewdepartment` sont
donc données à tous les agents, et c'est la désignation, faite dans le module, qui ouvre le
droit — dans le seul périmètre de la source ou du département concerné. La retirer referme
l'accès sans toucher aux rôles.

### Capacités

| Capacité | Objet | Archétypes |
|---|---|---|
| `mod/ose:addinstance` | Ajouter l'activité à un cours | `editingteacher`, `manager` |
| `mod/ose:view` | Voir l'activité | `student`, `teacher`, `editingteacher`, `manager` |
| `mod/ose:declare` | Consulter et corriger sa propre déclaration | `student`, `manager` |
| `mod/ose:deposit` | Déposer les sources dont on est le déposant désigné | `student`, `editingteacher`, `manager` |
| `mod/ose:viewdepartment` | Lire les déclarations du département dont on est responsable | `student`, `manager` |
| `mod/ose:managesources` | Valider, rejeter, relancer les sources et les connecteurs | `editingteacher`, `manager` |
| `mod/ose:prefill` | Générer et publier le préremplissage | `editingteacher`, `manager` |
| `mod/ose:verify` | Vérifier, décider, valider les déclarations | `editingteacher`, `manager` |
| `mod/ose:managecampaign` | Créer, ouvrir, fermer, clôturer une campagne ; barèmes | `editingteacher`, `manager` |
| `mod/ose:managehr` | Importer les données RH, modifier statut, quotité, congés | `editingteacher`, `manager` |
| `mod/ose:export` | Exports de paiement, tableau détaillé, extraits | `teacher`, `editingteacher`, `manager` |
| `mod/ose:viewdashboard` | Tableaux de bord agrégés | `teacher`, `editingteacher`, `manager` |
| `mod/ose:viewall` | Lire toutes les déclarations | `teacher`, `editingteacher`, `manager` |

### Si la RH ne doit pas avoir les droits du gestionnaire

Gestionnaire et RH partagent le rôle Enseignant. Pour qu'une personne de la RH ne puisse agir que
sur les données RH, lui poser une dérogation de permissions dans l'activité (*Activité OSE →
Plus → Permissions*, ou une affectation de rôle limitée à l'activité) :

- **interdire** `mod/ose:managecampaign`, `mod/ose:managesources`, `mod/ose:prefill` et
  `mod/ose:verify` ;
- **laisser** `mod/ose:managehr` et, selon le besoin, `mod/ose:viewall` et `mod/ose:export`.

Le plus simple, si plusieurs personnes sont concernées, est de dupliquer le rôle Enseignant dans
la plateforme en un rôle « Enseignant (RH) » ainsi réglé : c'est un rôle de la plateforme, pas un
rôle du module, et le module ne le connaît pas.

### Navigation

Chaque page de l'activité porte la même barre de boutons. Un bouton n'apparaît que si la personne
a la capacité correspondante et, pour « Mes dépôts » et « Mon département », quelque chose à y
voir. Les pages des étapes à venir sont déjà prévues dans la barre et restent masquées tant
qu'elles n'existent pas.

| Bouton | Page | Visible pour |
|---|---|---|
| Suivi de la campagne | `campaign.php` | `mod/ose:managecampaign` |
| Ma déclaration | `view.php` | `mod/ose:declare` |
| Mes dépôts | `deposits.php` | `mod/ose:deposit` et déposant désigné d'au moins une source |
| Mon département | `department.php` | `mod/ose:viewdepartment` et responsable d'au moins un département |
| Sources | `sources.php` | `mod/ose:managesources` |
| Préremplissage | `prefill.php` (à venir) | `mod/ose:prefill` |
| Vérification | `verification.php` (à venir) | `mod/ose:verify` |
| Tableaux de bord | `dashboard.php` | `mod/ose:viewdashboard` |
| Exports | `exports.php` (à venir) | `mod/ose:export` |
| Administration | `administration.php` | `mod/ose:managecampaign` ou `mod/ose:managehr` |

À l'ouverture de l'activité, chacun arrive sur sa page : le gestionnaire sur le suivi de la
campagne, la direction sur les tableaux de bord, l'agent sur sa déclaration.

## 3. Mise en place

1. **Cours.** Créer un cours réservé aux OSE, non visible des étudiants de l'établissement.
2. **Inscriptions.** Inscrire les agents avec le rôle Étudiant, la direction avec le rôle
   Enseignant non éditeur, les gestionnaires et la RH avec le rôle Enseignant.
3. **Activité.** Ajouter une activité « OSE » au cours. Une seule instance suffit pour
   l'établissement : elle contient toutes les campagnes successives, et les reprises d'une année
   sur l'autre exigent qu'elles partagent le même espace. Ne pas créer une instance par année.
4. **Première campagne.** Depuis l'activité, « Nouvelle campagne » ouvre un assistant en quatre
   étapes : libellé et dates de l'année universitaire, échéances ; barèmes et listes ;
   référentiels ; données d'amorçage. Les trois dernières étapes proposent de reprendre la
   campagne précédente ; pour une première campagne il n'y a rien à reprendre. Les reprises qui
   dépendent d'étapes à venir du module sont affichées mais non disponibles.
5. **Faire avancer la campagne.** La page « Suivi de la campagne » montre la frise des états,
   les compteurs et les transitions permises. Chaque transition passe par une page de
   confirmation ; un retour en arrière exige un motif, consigné au journal. Une seule campagne
   peut se trouver entre la collecte et la vérification à un instant donné.

### États d'une campagne

| Réalisé | Ce qui s'y passe | Retour possible vers |
|---|---|---|
| Préparation | Référentiels et barèmes en cours de réglage | — |
| Collecte | Dépôts des sources ouverts | Préparation |
| Contrôle | Collecte fermée ; préremplissage généré et relu | Collecte |
| Déclaration | Les agents corrigent et soumettent | Contrôle, tant qu'aucune déclaration n'est soumise |
| Vérification | Le gestionnaire vérifie et décide ; réouverture individuelle possible | Déclaration |
| Validée | États individuels et bilan de paiement produits | Vérification |
| Clôturée | Lecture seule définitive | aucun |

Le prévisionnel suit sa propre machine : fermé → ouvert → clos → repris, avec retour possible
d'ouvert à fermé et de clos à ouvert.

## 4. Référentiels

Les référentiels sont propres à chaque campagne. L'assistant de création propose de les reprendre
de la campagne précédente (étapes « Barèmes et listes » et « Référentiels ») : paramétrage des
calculs, départements, agents, alias de rapprochement des noms. Tous les écrans ci-dessous
s'atteignent par la page « Administration ».

### Agents

« Administration » → « Agents » (`agents.php`). Une ligne par agent et par campagne : identité,
compte Moodle relié, campus, statut, corps, discipline, département, temps partiel et quotité,
entrée dans l'emploi au 1er janvier, congé ou arrêt (dates et eqTD de congé), inclusion dans la
campagne.

- La liste se filtre par nom, département, statut et inclusion ; elle se trie et se pagine.
- **Exclusion.** Un agent n'est jamais exclu d'office : l'exclusion se décide à la main et exige
  un motif (« Retraité », « Moins de 20 hEqTD — exclusion confirmée », ou autre).
- **Agents à compléter.** Les agents inclus sans département sont comptés en tête de liste, avec
  un lien vers la liste « à compléter ». Cette liste bloquera la publication du préremplissage.
- **Reprise.** La campagne suivante reprend les agents inclus et leur département ; les congés,
  propres à une année, ne sont pas reconduits.
- **Qui lit une fiche.** La RH (`mod/ose:managehr`), le gestionnaire de la campagne et le
  validateur lisent toutes les fiches ; l'agent lit la sienne. Entre collègues, seul le
  responsable d'un département lit les fiches des agents de ce département, par la page « Mon
  département » (`department.php`), en lecture seule et sans les données d'absence. Un simple
  collègue, ou le responsable d'un autre département, ne lit rien ; un agent sans département
  n'est lu par aucun collègue.
- **Données d'absence.** Les dates de congé ou d'arrêt et l'eqTD de congé ne sont lus que par
  les personnes ayant `mod/ose:managehr` ou `mod/ose:verify`, et par l'agent pour les siennes
  (page « Ma déclaration », encadré « Ma situation »). Le journal consigne quels champs ont
  changé, jamais ces valeurs.

### Import de la liste des enseignants et du SLE

Réservés à `mod/ose:managehr`, depuis la liste des agents. Les deux imports suivent le même
parcours, sans JavaScript :

1. **Gabarit.** « Télécharger le gabarit » donne un fichier aux bons intitulés.
2. **Dépôt.** Un fichier xlsx ou csv, ou son contenu collé depuis le tableur.
3. **Correspondance des colonnes.** Demandée seulement si un intitulé obligatoire n'est pas
   reconnu. Les intitulés sont comparés sans accents, sans casse et sans ponctuation, dans
   n'importe quel ordre ; les lignes vides sont ignorées. La correspondance choisie est
   mémorisée pour l'instance et resservie au prochain import.
4. **Aperçu.** Ce qui sera créé, modifié, laissé tel quel ou à rapprocher, et les erreurs ligne
   par ligne. Rien n'est écrit à ce stade.
5. **Confirmation**, puis compte rendu. Un import ne s'applique qu'une fois.

| Import | Colonnes | Reconnaissance d'un agent |
|---|---|---|
| Liste des enseignants | nom\*, prénom\*, courriel, identifiant RH, nom d'usage court, campus, statut, corps, discipline, département | identifiant RH, puis courriel, puis nom et prénom s'ils désignent un seul agent |
| SLE | identifiant\*, nom\*, prénom\*, campus, corps, ETPT, nature du temps de travail, début et fin de temps partiel, début et fin des maladies, équivalent effectif | identifiant, puis nom et prénom |

La liste des enseignants crée les agents absents et met à jour les autres ; le compte Moodle est
relié par le courriel. Le SLE ne crée personne : il complète les agents présents. La quotité vaut
ETPT × 100 ; l'agent est à temps partiel si la nature du temps de travail contient « partiel »
ou si une date de temps partiel est renseignée. Des dates de maladie renseignent le congé de
l'agent ; un SLE sans dates n'efface pas un congé saisi à la main.

### Rapprochement liste des enseignants ↔ SLE

« Agents » → « Rapprochement liste des enseignants ↔ SLE » (`agents_reconcile.php`), après un
import du SLE. L'écran liste :

- les personnes **présentes dans le SLE seulement**, avec pour chacune les agents dont le nom est
  à une distance d'édition de 4 au plus ; un bouton rattache la ligne à l'agent proposé, qui
  reçoit alors les données du SLE ;
- les agents inclus **absents du SLE** ;
- les **doublons** : agents de même courriel.

### Départements

« Administration » → « Départements » (`departments.php`) : nom, campus, un ou deux responsables
choisis parmi les personnes inscrites au cours. Un responsable n'a accès à son département que
s'il a aussi `mod/ose:viewdepartment`. Un département auquel des agents sont affectés ne se
supprime pas. Les départements initiaux (D1, D2, D3, Basic Science, ESPV, Clinique, DEVE) sont
créés avec le jeu de paramètres « 2025-2026 » si la campagne n'en a aucun.

### Rapprochement des noms

Les sources désignent les personnes en texte libre. Le service
`\mod_ose\local\matching\name_matcher` les relie aux agents de la campagne :

1. **Normalisation** : translittération ASCII, majuscules, ponctuation remplacée par un espace,
   espaces réduits, civilités retirées (M, MME, MLLE, DR, PR, PROF).
2. **Clé « mots triés »** : les mots de la chaîne normalisée, par ordre alphabétique, ce qui rend
   la comparaison insensible à l'ordre nom/prénom.
3. **Recherche**, dans l'ordre : alias de la campagne ; clé identique à celle de « nom prénom » ;
   nom d'usage court ; nom de famille seul, s'il est porté par un seul agent.
4. **Échec** : le nom entre dans la file « Noms à rapprocher » avec sa source, les lignes
   concernées et jusqu'à cinq propositions (nom de famille exact et unique, puis distance
   d'édition de 3 au plus sur la clé).
5. Une ligne à plusieurs enseignants (séparés par une virgule ou par « et ») est éclatée, une
   ligne par agent, avec l'indicateur de co-intervention.

« Administration » → « Noms à rapprocher » (`names.php`, `mod/ose:managesources`) : pour chaque
nom, le gestionnaire choisit un agent, marque « hors périmètre » (intervenant extérieur) ou
« ignorer ». La décision crée un alias, réappliqué d'office et repris par la campagne suivante.
L'onglet « Alias » les liste ; supprimer un alias remet le nom à rapprocher.

## 5. Paramétrage des calculs

« Administration » → « Paramétrage des calculs » (`parameters.php`, `mod/ose:managecampaign`).
Aucune valeur ni aucune formule métier n'est écrite dans le code : tout se règle ici, campagne
par campagne. Neuf pages, reliées par une barre d'onglets :

| Page | Contenu |
|---|---|
| Listes de valeurs | Valeurs des listes déroulantes ; pour chacune, les valeurs « comptées comme réalisées » |
| Variables | Constantes nommées : identifiant, libellé, valeur, unité, description |
| Tables | Tables de correspondance à une ou plusieurs clés ; la clé `*` convient à toute valeur |
| Rubriques | Champs de chaque rubrique de la déclaration, valeur de base, unité, formule de l'eqTD d'une ligne, plafonds par agent, saisie directe de l'eqTD ; une rubrique s'ajoute, se désactive ou se renomme ici |
| Synthèse de l'agent | Indicateurs calculés dans l'ordre ; chacun peut utiliser les précédents |
| Circuits et paiement | Formules utilisées par la vérification et les exports (étapes à venir) |
| Règles et seuils | Validation d'office et seuils d'alerte (étape à venir) |
| Tableau CNECA | Ventilation du tableau CNECA (étape à venir) |
| Repères d'arbitrage | Formules indicatives, affichées au validateur, jamais appliquées |

### Première mise en place

Une campagne sans paramétrage propose de charger le jeu livré « 2025-2026 »
(`db/presets/2025-2026.json`) : il devient la version 1. Sinon, importer un fichier JSON depuis
l'onglet « Versions ». Les valeurs du jeu livré dont la description porte la mention « [À CONFIRMER] »
doivent être relues avant l'ouverture de la déclaration, notamment la période de TC d'été.

### Formules

Une formule s'écrit avec les identifiants listés sous le formulaire (variables, tables, champs de
la rubrique, données de l'agent, indicateurs) et :

- les nombres, avec virgule ou point décimal ; les textes entre guillemets droits ;
- `+ - * /` et les parenthèses ; les comparaisons `= <> < <= > >=` ; `ET`, `OU`, `NON`, `VRAI`,
  `FAUX` ;
- les fonctions `SI(condition; alors; sinon)`, `MIN`, `MAX`, `ABS`, `ARRONDI(valeur; décimales)`,
  `PLAFOND(valeur; plafond)`, `VIDE(valeur)`, `DANS(valeur; choix…)` et
  `TABLE(table; clé…; défaut)`, les arguments étant séparés par des points-virgules.

Données de l'agent utilisables : `statut`, `campus`, `corps`, `quotite`, `temps_partiel`,
`entree_janvier`, `en_conge`, `eqtd_conge`. Une formule n'est jamais exécutée comme du code.

À l'envoi, chaque formule est vérifiée : syntaxe, identifiants et tables inconnus, références
circulaires entre indicateurs. Le message dit quel élément est en cause et pourquoi.

### Brouillon, banc d'essai, simulation, version

1. Chaque modification va dans le **brouillon** de la personne qui la fait ; elle ne s'applique à
   personne.
2. Le **banc d'essai** calcule une formule sur des valeurs d'exemple (`identifiant = valeur`, une
   par ligne) et affiche le résultat et le détail du calcul : valeurs utilisées, lectures de
   tables.
3. « Simuler et enregistrer » affiche les différences du brouillon et la **simulation** sur la
   campagne : agents et indicateurs dont le résultat changerait, écart total. Tant que les lignes
   de déclaration n'existent pas, la simulation porte sur les indicateurs de synthèse calculables
   à partir des données des agents.
4. « Enregistrer cette version » crée une **version** : auteur, date, motif, différences. Les
   versions précédentes restent consultables en lecture seule depuis l'onglet « Versions », et
   exportables en JSON.

À partir de l'état « Déclaration », un motif est obligatoire et l'enregistrement est consigné au
journal comme appelant le recalcul de la campagne. Une campagne clôturée garde la version qui a
servi à ses calculs : son paramétrage ne se modifie plus.

Si deux gestionnaires partent de la même version, le premier enregistrement l'emporte : le second
est refusé avec un message qui le dit, et rien n'est recouvert. Il abandonne son brouillon et
reprend ses modifications à partir de la version en vigueur.

L'export JSON suivi d'un import redonne un paramétrage identique. Un import remplace le
brouillon, jamais la version en vigueur : il passe par la simulation comme toute modification.

## 6. Collecte des sources

La collecte s'ouvre quand la campagne passe à l'état « collecte ». Chaque source attendue a un
type (S1 à S12), une échéance et un ou plusieurs déposants désignés.

### Sources attendues et déposants

« Administration » → « Sources attendues » (`source_definitions.php`, `mod/ose:managesources`) :
intitulé, type, périmètre, échéance, déposants. Un déposant est un utilisateur qui a la capacité
`mod/ose:deposit` ; un enseignant-chercheur chargé d'une responsabilité particulière peut donc
être désigné sans changer de rôle. Une personne non désignée n'accède à aucune page de dépôt.
Les sources et leurs déposants sont repris de la campagne précédente par l'assistant de création,
avec la correspondance de colonnes déjà mémorisée.

### Les douze types de source

Chaque type est une classe `\mod_ose\local\source\<type>` qui déclare ses colonnes, leurs
intitulés reconnus et la façon dont une ligne déposée devient une ou plusieurs lignes analysées.
Les colonnes en gras sont obligatoires.

| Type | Source | Colonnes | Particularités |
|---|---|---|---|
| S1 | Cours hors emploi du temps | **agent**, cursus, module, intitulé, **date**, date de fin, **heures**, **type d'heure**, contexte, heures de déplacement, commentaire | Une ligne « type A/type B » avec « 2/1 » heures est scindée, chaque type gardant son coefficient |
| S2 | Planning clinique d'un service | **agent**, date, date de fin, activité, **heures**, type d'heure, service | Toutes les feuilles du classeur sont lues ; type d'heure par défaut pris dans le paramétrage ; décompte annuel sans date admis |
| S3 | Formation continue | **agent**, formation, intitulé, **date**, date de fin, une colonne d'heures par type d'heure, financeur, rémunéré par ailleurs | Chaque colonne d'heures remplie donne une ligne |
| S4 | Thèses et soutenances | **étudiant**, titre, **date**, directeur, président, membres du jury | Chaque rôle renseigné donne une ligne d'encadrement ; plusieurs membres séparés par une virgule |
| S5 | Encadrements | **agent**, **type d'encadrement**, étudiant, intitulé, date, nombre | Le type est une valeur de la liste du paramétrage |
| S6 | Calendrier des instances | **instance**, **date**, lieu, **durée** | Une ligne par séance |
| S7 | Composition des instances et groupes de travail | **instance**, **agent**, statut en réunion, campus | Une ligne par membre |
| S8 | Réunions de département ou de groupe de travail | **réunion**, date, lieu, durée, présents, convoqués, agent, période | Une ligne par réunion avec ses présents ou ses convoqués, ou une ligne par agent avec un cumul sans date |
| S9 | Offre de formation (coordination) | **module**, année, semestre, **heures étudiantes**, **responsables** | Plusieurs responsables séparés par une virgule |
| S10 | Lettres de mission | **agent**, **mission**, **eqTD accordés** | — |
| S11 | Visites et voyages pédagogiques | **agent**, cursus, module, intitulé, **date**, **demi-journées** | — |
| S12 | Membres de groupe de travail sans réunion datée | **agent**, **groupe** | Sans date ni durée : la présence reste à confirmer par l'agent |

Les types s'appuient sur le paramétrage de la campagne, jamais sur des valeurs écrites dans le
code. Listes : `types_heure`, `types_heure_fc`, `contextes`, `financeurs`, `lieux_reunion`,
`statuts_reunion`, `campus`, `types_encadrement`. Variables : `s2_type_defaut`,
`presence_presents`, `presence_convoques`, `these_role_director`, `these_role_president`,
`these_role_members`. Une valeur déposée n'est contrôlée que si la liste correspondante existe
dans le paramétrage.

### Déposer

« Mes dépôts » (`deposits.php`) liste les sources dont la personne est déposante, la plus proche
échéance en tête, avec un badge d'état et une seule action principale. Trois façons de déposer :

1. télécharger le gabarit xlsx de la source, le remplir, le redéposer : il est reconnu sans
   correspondance manuelle ;
2. déposer son propre fichier xlsx, xls ou csv : si les intitulés ne sont pas reconnus, l'écran
   de correspondance des colonnes s'affiche, et le choix est mémorisé pour cette source ;
3. saisir dans la grille en ligne (`deposit_grid.php`), sans JavaScript, avec le bouton « Ajouter
   des lignes ».

Les trois passent par le même parcours que les imports des référentiels (aperçu, erreurs ligne
par ligne, confirmation) et par la même analyse. Les cellules fusionnées d'un classeur sont
propagées à toutes les lignes qu'elles couvrent. Des pièces jointes peuvent accompagner le dépôt ;
elles sont conservées avec le fichier d'origine.

### Analyse et états d'un lot

Chaque dépôt crée un lot (`ose_source_batch`) et ses lignes (`ose_source_line`).

| État | Signification |
|---|---|
| Brouillon | Fichier déposé ou grille en cours, pas encore envoyé |
| Déposé | Envoyé, analyse en attente |
| Contrôlé | Analysé : le rapport est disponible, le gestionnaire peut décider |
| Accepté | Retenu pour le préremplissage |
| Rejeté | Refusé avec un motif, transmis au déposant |
| Remplacé | Un dépôt plus récent a pris sa place ; rien n'est supprimé |

L'analyse vérifie les colonnes obligatoires, les types (nombre, date, valeur de liste), les
doublons et rapproche les noms (section 4). Une date hors de l'année de la campagne n'entraîne
pas de rejet : la ligne est isolée et signalée. Un nom inconnu rejoint la file « noms à
rapprocher ». Au-delà du nombre de lignes fixé par le réglage `analysisthreshold` (2000 par
défaut), l'analyse est confiée à une tâche ad hoc ; elle peut être relancée sans doubler les
lignes.

### Suivi par le gestionnaire

« Sources » (`sources.php`, `mod/ose:managesources`) : matrice des sources et de leurs déposants,
état de chaque dépôt, relance individuelle ou groupée, accès au rapport d'analyse (`batch.php`).
L'acceptation et le rejet (motif obligatoire) ne s'appliquent qu'à un lot à l'état « contrôlé » :
si deux gestionnaires décident en même temps, le second est refusé. Les dépôts à contrôler
figurent dans les actions en attente du suivi de la campagne.

Un déposant ne lit et ne télécharge que ses propres lots ; les fichiers sont servis par
`ose_pluginfile` après ce contrôle.

### Courriels

Les messages passent par l'API Messages de Moodle (fournisseur `depositnotice`, que chacun règle
dans ses préférences de notification) : ouverture de la collecte, rappels avant l'échéance,
relance manuelle, rejet, acceptation. « Administration » → « Courriels » (`notifications.php`)
permet d'en personnaliser l'objet et le texte, avec les variables indiquées à l'écran, ou de
revenir au texte d'origine.

| Réglage (administration du site → Plugins → OSE) | Défaut | Rôle |
|---|---|---|
| `reminderdays` | `7,1` | Jours avant l'échéance auxquels un rappel est envoyé |
| `analysisthreshold` | `2000` | Nombre de lignes au-delà duquel l'analyse passe en tâche ad hoc |

La tâche programmée « envoi des notifications » (`\mod_ose\task\send_notifications`, toutes les
quinze minutes) prépare et envoie les messages : le cron de Moodle doit tourner. Chaque message
est inscrit une seule fois dans `ose_notification` ; un rappel n'est donc jamais envoyé deux fois,
même après une panne du cron ou une restauration, et un cron resté arrêté plusieurs jours n'envoie
que le rappel le plus récent.

## Tests unitaires

Depuis un Moodle où le module est installé et l'environnement de test initialisé :

```bash
vendor/bin/phpunit --testsuite mod_ose_testsuite
```

```bash
vendor/bin/behat --config <dataroot_behat>/behatrun/behat/behat.yml --tags=@mod_ose
```

| Fichier | Ce qui est couvert |
|---|---|
| `tests/campaign_state_machine_test.php` | Création et validation d'une campagne ; transitions permises et refusées des deux machines ; motif obligatoire ; journal et événements ; transition concurrente refusée ; une seule campagne en cours ; réouverture individuelle ; campagne clôturée en lecture seule |
| `tests/campaign_seeder_test.php` | Options de reprise par étape de l'assistant ; reprise des départements et des sources attendues ; option annoncée mais pas encore disponible |
| `tests/responsibility_test.php` | Un agent sans responsabilité ne dépose ni ne lit ; désigné, il le peut dans son seul périmètre ; la responsabilité retirée, il ne le peut plus |
| `tests/navigation_test.php` | Barre de navigation par rôle et par responsabilité ; frise des états ; filtres de liste ; boutons d'action et badges |
| `tests/backup_restore_test.php` | Sauvegarde et restauration d'une instance à deux campagnes, avec et sans données utilisateur, référentiels et dépôts compris ; suppression de l'instance |
| `tests/privacy_provider_test.php` | Contextes et utilisateurs ; export ; suppression d'un agent, d'un gestionnaire, de tous ; fiche d'agent exportée puis effacée ; dépôts d'un déposant |
| `tests/name_matcher_test.php` | Normalisation ; accents, noms composés, particules, ordre inversé, civilités ; nom d'usage court ; nom de famille seul, ambigu ou non ; alias ; co-intervention ; file et propositions ; décision du gestionnaire ; reprise des alias |
| `tests/formula_evaluator_test.php` | Opérateurs, fonctions et tables ; chaque erreur de formule et son message ; validation ; détail du calcul ; aucun code exécuté |
| `tests/config_test.php` | Jeu livré et fixture valides ; formule invalide et référence circulaire refusées avec un message précis ; export JSON puis import identiques ; versions ; enregistrement concurrent refusé ; motif exigé à partir de la déclaration ; campagne clôturée ; brouillon ; reprise ; synthèse et simulation |
| `tests/agent_test.php` | Dates d'absence lues seulement avec `managehr` ou `verify`, ou par l'agent pour les siennes ; journal sans valeur sensible ; seul le responsable d'un département lit les fiches de ses collègues ; règles de saisie ; filtres, agents sans département, doublons ; reprise ; départements |
| `tests/import_test.php` | Lecture csv et xlsx ; import du SLE et écarts du rapprochement ; SLE aux colonnes dans le désordre, avec accents et lignes vides ; congé saisi à la main conservé ; erreurs ligne par ligne ; correspondance mémorisée ; double confirmation refusée ; liste des enseignants |
| `tests/source_types_test.php` | Pour chacun des douze types : gabarit rempli puis redéposé accepté sans correspondance manuelle, fichier valide, colonne obligatoire manquante, date hors période, nom inconnu, doublon, cellules fusionnées, colonnes dans le désordre ; scission d'une ligne à deux types d'heure ; feuilles multiples ; colonnes d'heures de la formation continue ; rôles d'une thèse |
| `tests/batch_test.php` | Vie d'un lot, remplacement sans suppression ; acceptation et rejet refusés hors de l'état « contrôlé » ; brouillon de grille ; analyse différée rejouable sans doubler les lignes ; nouvelle analyse après rapprochement d'un nom ; un déposant ne lit ni ne télécharge le lot d'un autre, un agent non désigné n'accède à aucun dépôt ; fenêtre de dépôt ; sources attendues ; correspondance de colonnes attachée à la source |
| `tests/notification_test.php` | Ouverture ; rappels jamais envoyés deux fois, y compris après une panne du cron ; plus de rappel une fois le dépôt fait ; acceptation et rejet ; relance manuelle ; modèle personnalisé ; destinataire supprimé ignoré |
| `tests/no_hardcoded_values_test.php` | Aucun libellé, aucun nombre distinctif ni aucune formule du jeu livré dans le code (hors langues, tests et fichier de paramétrage) |
| `tests/lang_test.php` | Chaînes françaises et anglaises : mêmes clés, même ordre, mêmes variables ; chaque état a ses libellés |
| `tests/behat/campaign.feature` | Un gestionnaire crée une campagne, l'ouvre en collecte puis la ramène en préparation ; chaque rôle arrive sur sa page et ne voit que ce qui le concerne |
| `tests/behat/parameters.feature` | Un gestionnaire modifie un coefficient et une formule (une formule fautive est refusée), utilise le banc d'essai, lance la simulation, enregistre ; la version précédente reste consultable ; chargement du jeu livré et import JSON ; un agent voit sa situation et pas le paramétrage |
| `tests/behat/referentials.feature` | Département et affectation d'un agent ; import du SLE et rapprochement ; correspondance des colonnes saisie puis mémorisée ; rapprochement d'un nom et alias ; import sans fichier refusé ; le responsable d'un département lit ses collègues et eux seuls |
| `tests/behat/deposits.feature` | Un chef de service dépose une source S8, le gestionnaire la rejette avec un motif, le chef redépose, le gestionnaire accepte ; saisie dans la grille en ligne, brouillon puis dépôt ; un agent non désigné n'a pas de page de dépôt ; le gestionnaire ajoute une source attendue, relance un retardataire et personnalise un courriel |

Les scénarios Behat n'utilisent pas JavaScript.

## Licence

GNU GPL v3 ou ultérieure. Voir le fichier `LICENSE` à la racine du dépôt.
