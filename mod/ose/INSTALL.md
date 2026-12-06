# Installation et mise en place de `mod_ose`

Module d'activité Moodle des obligations de service des enseignants (OSE).
Version 0.5.0 (2026120500), alpha — Moodle 4.5 ou plus récent, PHP 8.1 ou plus récent,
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
| Enseignant non éditeur (`teacher`) | Lecture | Tableaux de bord, lecture de toutes les déclarations, exports. Ne modifie rien. |
| Enseignant (`editingteacher`) | Gestionnaire et direction (la même personne), validateur, RH | Campagnes, sources, préremplissage, vérification, exports, données RH, administration du module ; validation du prévisionnel amont, dossier permanent de chaque agent, appels. |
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
| `mod/ose:validateplan` | Valider le prévisionnel amont (direction) | `editingteacher`, `manager` |
| `mod/ose:managerecords` | Tenir le dossier permanent de chaque agent : saisir, modifier, valider | `editingteacher`, `manager` |
| `mod/ose:manageappeals` | Appels : décider, déposer pour le compte d'un agent, prolonger un délai | `editingteacher`, `manager` |

Gestionnaire et direction sont la même personne : le rôle Enseignant porte aussi les gestes de la
direction (prévisionnel amont, dossier permanent, appels). Sur un site déjà installé, la mise à
jour les donne aux rôles qui ont `mod/ose:managecampaign`.

### Si la RH ne doit pas avoir les droits du gestionnaire

Gestionnaire et RH partagent le rôle Enseignant. Pour qu'une personne de la RH ne puisse agir que
sur les données RH, lui poser une dérogation de permissions dans l'activité (*Activité OSE →
Plus → Permissions*, ou une affectation de rôle limitée à l'activité) :

- **interdire** `mod/ose:managecampaign`, `mod/ose:managesources`, `mod/ose:prefill`,
  `mod/ose:verify`, `mod/ose:validateplan`, `mod/ose:managerecords` et `mod/ose:manageappeals` ;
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
| Mon prévisionnel | `plan.php` | `mod/ose:declare`, fiche d'agent et prévisionnel amont ouvert |
| Dossier permanent | `record.php` | `mod/ose:managerecords`, ou `mod/ose:declare` et fiche d'agent |
| Mes dépôts | `deposits.php` | `mod/ose:deposit` et déposant désigné d'au moins une source |
| Mon département | `department.php` | `mod/ose:viewdepartment` et responsable d'au moins un département |
| Sources | `sources.php` | `mod/ose:managesources` |
| Préremplissage | `prefill.php` | `mod/ose:prefill` |
| Prévisionnel amont | `plan_admin.php` | `mod/ose:validateplan` ou `mod/ose:managecampaign` |
| Déclarations | `declarations.php` | `mod/ose:managecampaign`, `mod/ose:verify` ou `mod/ose:viewall` |
| Vérification | `verification.php` | `mod/ose:verify` |
| Mon OSE | `individual.php` | `mod/ose:declare` et fiche d'agent dans la campagne |
| Bilan et sorties | `bilan.php` | `mod/ose:export` ou `mod/ose:verify` |
| Appels | `claims.php` | `mod/ose:manageappeals` ou `mod/ose:verify` |
| Tableaux de bord | `dashboard.php` | `mod/ose:viewdashboard`, ou responsable d'au moins un département |
| Exports | `exports.php` | `mod/ose:export` |
| Référentiel | `referential.php` | `mod/ose:view` (tous, dès qu'une campagne existe) |
| Administration | `administration.php` | `mod/ose:managecampaign` ou `mod/ose:managehr` |

À l'ouverture de l'activité, chacun arrive sur sa page : le gestionnaire sur le suivi de la
campagne, qui commence par « Mes actions » (ce qui l'attend, le plus pressant d'abord, chaque
ligne menant à la liste déjà filtrée), la personne en lecture sur les tableaux de bord, l'agent
sur sa déclaration, où un encadré lui signale les sources qu'il doit déposer et les déclarations
de son département s'il en est responsable. Pendant la
vérification et jusqu'à la clôture, le validateur (`mod/ose:verify`) qui n'a pas de
déclaration arrive sur la page de la vérification.

## 3. Mise en place

1. **Cours.** Créer un cours réservé aux OSE, non visible des étudiants de l'établissement.
2. **Inscriptions.** Inscrire les agents avec le rôle Étudiant ; le gestionnaire, qui est aussi
   la direction, et la RH avec le rôle Enseignant ; ceux qui consultent seulement (tableaux de
   bord, exports) avec le rôle Enseignant non éditeur.
3. **Activité.** Ajouter une activité « OSE » au cours. Une seule instance suffit pour
   l'établissement : elle contient toutes les campagnes successives, et les reprises d'une année
   sur l'autre exigent qu'elles partagent le même espace. Ne pas créer une instance par année.
4. **Première campagne.** Depuis l'activité, « Nouvelle campagne » ouvre un assistant en cinq
   étapes : libellé et dates de l'année universitaire, échéances ; barèmes et listes ;
   référentiels ; données d'amorçage (missions et réglages des connecteurs compris) ;
   récapitulatif de ce qui va être créé et repris, avant le bouton « Créer la campagne ». Les
   étapes 2 à 4 proposent de reprendre la campagne précédente ; pour une première campagne il
   n'y a rien à reprendre. Tant que le fuseau horaire du site n'est pas imposé
   (`forcetimezone`), l'assistant le rappelle : les dates d'une campagne sont des jours. Les reprises qui
   dépendent d'étapes à venir du module sont affichées mais non disponibles.
5. **Faire avancer la campagne.** La page « Suivi de la campagne » montre la frise des états,
   « Mes actions », les échéances (une échéance dépassée est signalée en toutes lettres), les
   compteurs et les transitions permises. Une transition entravée (déclarations non soumises,
   vérification inachevée…) reste visible, désactivée, avec son motif. Chaque transition passe
   par une page de confirmation qui annonce ses effets ; un retour en arrière exige un motif,
   consigné au journal. Une seule campagne
   peut se trouver entre la collecte et la vérification à un instant donné.

### États d'une campagne

| Réalisé | Ce qui s'y passe | Retour possible vers |
|---|---|---|
| Préparation | Référentiels et barèmes en cours de réglage | — |
| Collecte | Dépôts des sources ouverts | Préparation |
| Contrôle | Collecte fermée ; préremplissage généré et relu | Collecte |
| Déclaration | Les agents corrigent et soumettent | Contrôle, tant qu'aucune déclaration n'est soumise |
| Vérification | Le gestionnaire vérifie et décide ; réouverture individuelle possible | Déclaration |
| Validée | États individuels et bilan de paiement produits ; barème des sorties figé | Vérification |
| Clôturée | Lecture seule définitive | aucun |

**Barème figé à la validation.** Passer à « Validée » fige les jeux validé et initial sur la
version du paramétrage en vigueur (`ose_campaign.frozenversion`, annoncée sur la page de
transition et inscrite au journal). OSE individuels, tableaux CNECA, extraits, bilan de paiement,
tableaux de bord et vérification restent établis sur cette version ; un changement de barème
ensuite ne recalcule plus que le jeu déclaré. Une erreur découverte après la validation se
corrige en rouvrant l'agent concerné (appel accepté), puis en remettant son OSE à disposition. Un
retour en « Vérification » lève le gel tant qu'aucun OSE n'a été mis à disposition ; sinon il
demeure, pour que les documents remis restent conformes.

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
par campagne. Dix pages, reliées par une barre d'onglets :

| Page | Contenu |
|---|---|
| Listes de valeurs | Valeurs des listes déroulantes ; pour chacune, les valeurs « comptées comme réalisées » |
| Variables | Constantes nommées : identifiant, libellé, valeur, unité, description |
| Tables | Tables de correspondance à une ou plusieurs clés ; la clé `*` convient à toute valeur |
| Phrases du référentiel | Phrases du référentiel d'équivalences horaires, données pour information (voir ci-dessous) |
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

### Référentiel d'équivalences horaires

La page « Phrases du référentiel » garde le texte du référentiel tel qu'il est publié (arrêté du
27 décembre 2010, référentiel de l'établissement validé le 10 mars 2023), une phrase par élément :
rubrique, libellé, liste de valeurs, phrase, valeur lue dans, unité, « ouvre droit à des OSE ».
Les phrases sont données pour information : aucune n'entre dans un calcul. Leur valeur n'est pas
recopiée, elle se lit dans la variable ou la table du barème que désigne le champ « Valeur lue
dans » (pour une table, la ligne dont la première clé est le libellé, à défaut la ligne `*`) :
changer un forfait change aussitôt la valeur affichée en face de sa phrase. Une phrase rattachée à
une liste porte exactement le libellé d'une valeur de cette liste ; le contrôle du paramétrage
refuse une rubrique, une liste, une valeur, une variable ou une ligne de table introuvable.

Le jeu livré « 2025-2026 » contient 73 phrases reprises du formulaire Excel
(`Formulaire.xlsx`, feuilles « Listes » et « Statut ») : obligations de service et plafonds par
statut, types d'heure, contextes de décompte (b et c pour information), statuts en réunion, les
21 types d'encadrement avec leur intitulé complet, coordination de module, organisation de
visite, innovation, missions, et les rubriques qui n'ouvrent pas droit à des OSE.

Tous les participants lisent le référentiel de la campagne par le bouton « Référentiel » de la
barre de navigation (`referential.php`), rubrique par rubrique, avec la valeur du barème en
vigueur. Chacun peut « Télécharger le référentiel (JSON) » : le fichier ne contient que la section
`referential`, avec pour chaque phrase la valeur du barème (`value`, donnée au lecteur, ignorée à
l'import). Le gestionnaire y trouve aussi « Exporter le barème (JSON) » : le fichier contient tout le
paramétrage, référentiel compris, et se réimporte par l'onglet « Versions » dans n'importe quelle
campagne. Un import ne remplace, dans le brouillon, que les sections que le fichier contient : un
fichier qui ne porte que la section `referential` met à jour le référentiel d'une campagne déjà
paramétrée sans toucher à son barème (c'est ainsi qu'une campagne créée avant cette version le
reçoit).

### Langage de formules

Une formule s'écrit avec les identifiants listés sous le formulaire : variables, tables, listes,
champs de la rubrique, données de l'agent et indicateurs déjà calculés. L'interpréteur
(`\mod_ose\local\calc`) ne contient aucune règle métier : il lit la formule, la vérifie et la
calcule, rien de plus. Une formule n'est jamais exécutée comme du code et aucune fonction PHP ne
lui est accessible.

**Valeurs.** Les nombres s'écrivent avec une virgule ou un point décimal (`0,75` ou `0.75`) ; les
textes entre guillemets droits (`"TD"`) ; `VRAI` et `FAUX`. Une valeur absente est vide.

**Opérateurs**, du moins au plus prioritaire :

| Opérateur | Sens |
|---|---|
| `OU` | l'une ou l'autre condition |
| `ET` | les deux conditions |
| `NON(…)` | le contraire |
| `= <> < <= > >=` | comparaison de deux nombres ou de deux textes |
| `+ -` | addition, soustraction |
| `* /` (ou `×` `÷`) | multiplication, division |
| `-` devant une valeur | opposé |

Les parenthèses changent l'ordre. Les arguments d'une fonction sont séparés par des
points-virgules.

**Fonctions.**

| Fonction | Résultat |
|---|---|
| `SI(condition; alors; sinon)` | `alors` si la condition est vraie, sinon `sinon` |
| `MIN(a; b; …)`, `MAX(a; b; …)` | plus petite, plus grande valeur |
| `ABS(a)` | valeur absolue |
| `ARRONDI(a; décimales)` | arrondi au plus proche, à mi-chemin loin de zéro |
| `PLAFOND(a; plafond)` | `a`, sans dépasser le plafond |
| `VIDE(a)` | vrai si la valeur est absente |
| `DANS(a; choix1; choix2; …)` | vrai si `a` vaut l'un des choix ; un choix peut être `LISTE("id")` |
| `TABLE(table; clé1; …)` | valeur de la ligne de la table qui convient aux clés ; `*` convient à tout |
| `LISTE("id")` | valeurs d'une liste du paramétrage, pour `DANS` et les critères d'agrégat |
| `SOMME("champ")` | somme d'un champ sur toutes les lignes de l'agent |
| `SOMME_SI("champ"; "attribut"; valeur; …)` | somme d'un champ sur les lignes qui remplissent tous les critères |
| `NOMBRE("attribut"; valeur; …)` | nombre de lignes qui remplissent tous les critères |

Les agrégats (`SOMME`, `SOMME_SI`, `NOMBRE`) ne s'emploient que dans les indicateurs de synthèse
et les repères : ils portent sur les lignes d'un agent, période par période. Un critère compare
un attribut de la ligne à une valeur, ou à une liste avec `LISTE("id")`. Attributs lisibles :
les champs des rubriques, et

| Attribut | Valeur |
|---|---|
| `rubrique` | identifiant de la rubrique |
| `eqtd` | eqTD retenu, après les plafonds par agent |
| `eqtd_ligne` | eqTD de la ligne, avant les plafonds |
| `compte` | vrai si la ligne compte pour la période (réalisée cette année, prévue l'an prochain) |
| `a_confirmer` | vrai si la ligne attend la confirmation de l'agent |
| `circuit` | circuit de la ligne (onglet « Circuits et paiement ») |

Données de l'agent : `statut`, `campus`, `corps`, `quotite`, `temps_partiel`, `entree_janvier`,
`en_conge`, `eqtd_conge`. Dans une formule de plafond, `total` est la somme des eqTD des lignes
de l'agent que le plafond concerne.

**Exemples commentés**, tirés du jeu livré :

```text
heures * TABLE(coef_type_heure; type_heure) + SI(VIDE(heures_deplacement); 0; heures_deplacement) / div_deplacement
```

eqTD d'une heure d'enseignement : les heures multipliées par le coefficient du type d'heure, plus
les heures de déplacement divisées par le diviseur (4,2). Sans déplacement, rien n'est ajouté.

```text
heures / TABLE(diviseur_reunion; statut_reunion; instance) + SI(VIDE(heures_deplacement); 0; heures_deplacement)
```

Une réunion : la table à deux clés donne le diviseur selon le statut et l'instance ; la ligne
`* / *` sert de défaut.

```text
TABLE(base_service; statut) * quotite / 100 * SI(entree_janvier; coef_janvier; 1)
```

Obligation de service : base du statut, proratisée par la quotité, réduite pour une entrée au
1er janvier.

```text
SOMME_SI("eqtd"; "compte"; VRAI; "rubrique"; LISTE("rubriques_cours"); "contexte"; contexte_defaut)
```

eqTD de l'établissement : somme de l'eqTD retenu des lignes comptées des rubriques de cours dont
le contexte est celui de l'établissement.

**Calcul exact.** Les nombres sont des décimaux exacts (BCMath s'il est installé, sinon un calcul
en entiers qui donne le même résultat), calculés à vingt décimales. L'eqTD d'une ligne et chaque
résultat s'enregistrent au dix-millième ; l'arrondi d'affichage se fait en un seul endroit
(`decimal::format`). Tout se calcule en PHP, jamais en SQL : le résultat ne dépend pas de la
base de données.

**Limites.** Une formule fait au plus 2 000 caractères et 40 niveaux d'imbrication ; un calcul
s'arrête au-delà de 500 000 étapes.

**Erreurs à l'enregistrement.** Chaque formule est analysée à l'envoi : syntaxe, identifiants,
tables, listes et attributs inconnus, nombre d'arguments ou de clés, types incompatibles (un texte
dans une multiplication), agrégat hors de la synthèse, références circulaires entre indicateurs.
Le message dit quel élément est en cause et à quel caractère. L'ordre de calcul des indicateurs
s'en déduit : chacun après ceux qu'il lit.

**Erreurs au calcul.** Elles ne bloquent rien : le résultat est « non calculable » et le détail en
donne la raison.

| Cas | Ce qui est affiché |
|---|---|
| Champ ou valeur absent | la liste des valeurs manquantes |
| Clé absente d'une table sans ligne `*` | la table et les clés cherchées |
| Division par zéro | la position dans la formule |

**Détail du calcul.** Chaque résultat garde sa trace : formule, valeurs substituées, lectures de
tables, agrégats (critères, nombre de lignes, valeur) et version du paramétrage. Le même gabarit
(`mod_ose/calc_trace`) l'affiche à l'agent, au validateur et dans le banc d'essai.

### Brouillon, banc d'essai, simulation, version

1. Chaque modification va dans le **brouillon** de la personne qui la fait ; elle ne s'applique à
   personne.
2. Le **banc d'essai** calcule une formule sur des valeurs d'exemple (`identifiant = valeur`, une
   par ligne) et affiche le résultat et le détail du calcul : valeurs utilisées, lectures de
   tables.
3. « Simuler et enregistrer » affiche les différences du brouillon et la **simulation à blanc**
   sur la campagne, sans rien écrire : lignes de déclaration dont l'eqTD ou l'état changerait,
   écart total des eqTD, indicateurs des trois jeux (initial, déclaré, validé) et agents aux plus
   forts écarts. Un agent qui n'a encore aucune ligne est comparé sur sa situation seule
   (obligation, plafonds et autres indicateurs calculables sans ligne). Les agents sont lus un à
   un : la mémoire ne dépend pas de la taille de la campagne.
4. « Enregistrer cette version » crée une **version** : auteur, date, motif, différences. Les
   versions précédentes restent consultables en lecture seule depuis l'onglet « Versions »,
   exportables en JSON, comparables deux à deux, et restaurables : la restauration charge la
   version dans le brouillon, qui repasse par la simulation.
5. Avant de supprimer une variable, une table ou une liste, la page dit où elle est employée
   (formules, rubriques, autres paramètres) ; « Renommer partout » change un identifiant dans
   toutes les formules qui l'emploient. Chaque fonction du langage a sa fiche, et le banc d'essai
   peut partir d'une ligne réelle de la campagne.

À partir de l'état « Déclaration », un motif est obligatoire et l'enregistrement est consigné au
journal comme appelant le recalcul de la campagne. Une campagne clôturée garde la version qui a
servi à ses calculs : son paramétrage ne se modifie plus.

Si deux gestionnaires partent de la même version, le premier enregistrement l'emporte : le second
est refusé avec un message qui le dit, et rien n'est recouvert. Il abandonne son brouillon et
reprend ses modifications à partir de la version en vigueur.

L'export JSON suivi d'un import redonne un paramétrage identique. Un import remplace, dans le
brouillon, les sections que le fichier contient (toutes pour un export complet), jamais la
version en vigueur : il passe par la simulation comme toute modification.

Le chargement du jeu livré passe par une page de confirmation qui en donne le contenu (rubriques,
variables, départements) ; tout est écrit en une transaction. Le paramétrage de la campagne
précédente, recopié à la création d'une campagne, est revalidé : s'il n'est plus valide, il reste
en brouillon et le journal le dit. Une version inconnue demandée dans l'onglet « Versions » est
signalée par un message.

**Variables qui désignent un élément.** Le module lit dans les variables le nom des éléments
dont il a besoin. Le validateur contrôle, à chaque enregistrement, que chacune désigne un élément
existant :

| Préfixe ou variable | Doit désigner |
|---|---|
| `rubrique_*` | une rubrique |
| `champ_*` | un champ de rubrique (préremplissage, arbitrage, prévisionnel ; à défaut, le nom usuel du champ) |
| `circuit_*` | un circuit |
| `indicateur_*` | un indicateur de synthèse |
| `contexte_*` | une valeur de la liste du champ `contexte` |
| `realise_*` | une valeur de la liste du champ `realise` |
| `tc_ete_type`, `hp_type_ete` | une valeur de la liste du champ `type_heure` |

Les lignes de source écartées faute de rubrique au paramétrage sont comptées au compte rendu du
préremplissage.

### Résultats et recalcul

Pour chaque agent, l'eqTD de chaque ligne vient de la formule de sa rubrique. Puis, pour l'année
en cours et pour le prévisionnel, séparément : les plafonds par agent de chaque rubrique d'abord
(les lignes d'un plafond dépassé sont réduites en proportion), puis les indicateurs de synthèse
dans leur ordre de calcul. Les résultats (`ose_result`) forment trois jeux qui ne se mêlent
jamais :

| Jeu | Calculé sur |
|---|---|
| Initial | la déclaration préremplie publiée |
| Déclaré | la déclaration de l'agent |
| Validé | la déclaration validée (fournie par la vérification, prompt 8) |

Les résultats d'un agent sont recalculés à chaque modification d'une de ses lignes et de sa
fiche. Un nouveau paramétrage lance un **recalcul complet** de la campagne : « Campagne » →
« Recalcul complet » (`recalc.php`, `mod/ose:managecampaign`), où il se lance aussi à la main.
Il s'exécute en tâche ad hoc, par lots de 25 agents, et reprend où il s'était arrêté après une
panne. Il produit un rapport avant/après : agents et lignes changés, écart total d'eqTD, plus
forts écarts par agent, indicateurs changés. Avant l'état « Déclaration », le recalcul s'applique
seul. À partir de la déclaration, rien n'est remplacé avant que le gestionnaire ait lu le
rapport et confirmé ; il peut aussi l'écarter. Une ligne modifiée par l'agent pendant le
recalcul n'est pas écrasée : son enregistrement l'a déjà recalculée, et les résultats de son agent
ne sont pas réécrits depuis l'instantané. Le rapport annonce le nombre d'OSE individuels déjà
mis à disposition dont les totaux validés changeraient ; une fois la campagne validée, le
recalcul ne touche plus que le jeu déclaré (voir « Barème figé à la validation »). Une campagne
clôturée refuse la
confirmation et l'application d'un recalcul ; la clôture est entravée tant qu'un recalcul est
ouvert.

Les propositions d'arbitrage P1 à P5 ne sont jamais des formules. Les repères d'arbitrage sont
calculés à la demande, pour l'affichage seulement.

Les résultats calculés ne sont pas sauvegardés : après une restauration, un recalcul complet les
reconstitue. L'export des données personnelles d'un agent comprend ses résultats ; leur
effacement les supprime. La personne qui a lancé ou confirmé un recalcul en est dissociée.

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

**Saisie par chaque enseignant.** Certains enseignements (Master extérieur notamment) ne
figurent dans aucune source. Cochez « Saisie par chaque enseignant » et donnez les valeurs
permises, une restriction par ligne, avec les noms de champ du type (`cursus = Master
extérieur`). Il n'y a plus de déposant désigné : tout agent retenu de la campagne qui a un compte
et la capacité `mod/ose:deposit` voit la source dans « Mes dépôts » et saisit pour lui-même, dans
la grille en ligne seulement (la colonne agent est remplie d'office, les listes ne proposent que
les valeurs permises). Chaque enseignant a son propre lot ; déposer de nouveau ne remplace que le
sien. Au contrôle, la ligne est toujours attribuée au déposant ; une ligne hors des valeurs
permises est une anomalie. Un lot sans anomalie ni ligne à rapprocher est accepté d'office ;
sinon le gestionnaire le décide comme un autre lot, depuis « Saisies des enseignants »
(`sources_self.php`). Pas de relance : personne n'est tenu d'en déposer. Si le prévisionnel amont
est validé, la première grille d'un enseignant reprend ses lignes prévues de la rubrique
enseignement qui entrent dans les restrictions (source S1).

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
3. saisir ou corriger dans la grille en ligne (`deposit_grid.php`), utilisable sans JavaScript.

Les trois passent par le même parcours que les imports des référentiels (aperçu, erreurs ligne
par ligne, confirmation) et par la même analyse. Les cellules fusionnées d'un classeur sont
propagées à toutes les lignes qu'elles couvrent. Des pièces jointes peuvent accompagner le dépôt ;
elles sont conservées avec le fichier d'origine.

### Corriger ou compléter en ligne

La grille est un tableau : une ligne par élément, une colonne par champ, les colonnes
obligatoires marquées d'un astérisque. Elle reprend les lignes du dépôt en vigueur, qu'il vienne
d'un fichier ou d'une saisie précédente : on corrige une cellule, on coche « Supprimer » pour
retirer une ligne, on remplit les lignes vides (« Ajouter des lignes » en ajoute cinq) pour en
ajouter. Le dépôt suivant porte exactement ce que la grille montre ; le dépôt précédent reste
consultable. Ajouter un cours ne remplace donc rien à l'insu du déposant.

Aides à la saisie :

- listes déroulantes pour les champs à valeurs fixées par le paramétrage et pour les champs
  oui/non ;
- sélecteur de date du navigateur dès que la date se lit (JJ/MM/AAAA ou AAAA-MM-JJ) ; une date
  illisible reste en texte pour que l'erreur se voie ;
- listes filtrées au clavier (module AMD `mod_ose/combobox`, rôle ARIA combobox) : noms des
  agents, plusieurs noms séparés par des virgules ; types d'heure, plusieurs types séparés par
  « / » (« CM/TD ») ; pour les autres champs de texte (cursus, module, intitulé…), les valeurs
  de la liste nommée par la clé `suggest` de la définition du champ, puis les valeurs déjà
  saisies dans ce dépôt. Pas de suggestion pour le commentaire et les heures. La saisie filtre
  sans tenir compte des accents ni de la casse ; flèches, Entrée et Échap au clavier. Sans
  JavaScript, des listes de données HTML jouent le même rôle ;
- recopie de la ligne du dessus : le bouton « Recopier » d'une ligne (à partir de la deuxième)
  remplit ses cellules vides avec celles de la ligne précédente, sans rien écraser de ce qui est
  déjà saisi ; il suffit ensuite de changer ce qui diffère (date, heures…). Avec JavaScript
  (module AMD `mod_ose/grid_fill`), la recopie se fait sur place et un lecteur d'écran l'annonce ;
  Ctrl+D (Cmd+D sur Mac) dans une cellule y recopie la cellule du dessus, comme dans un tableur.
  Sans JavaScript, ou pour la première ligne d'une page dont la ligne du dessus est sur la page
  précédente, le bouton envoie la page et le serveur fait la même recopie.

Le format de date reste indiqué. « Enregistrer et vérifier » garde un brouillon et affiche sous chaque
ligne les remarques de l'analyse (valeur illisible, champ obligatoire vide, nom non reconnu,
date hors de l'année), sans rien déposer ni inscrire de nom dans la file des noms à rapprocher.
On peut déposer malgré des remarques : le gestionnaire les voit dans le rapport.

Les lignes s'affichent par pages (au plus 50) pour rester sous la limite `max_input_vars` de
PHP ; changer de page enregistre la page quittée. Si un autre dépôt arrive pendant la saisie,
l'envoi est refusé avec un message plutôt que fusionné à l'aveugle. « Abandonner le brouillon »
revient au dépôt en vigueur.

### Réattribuer des lignes attribuées à tort

« Réattribuer des lignes » (`reassign.php`), depuis « Mes dépôts », « Sources », le rapport d'un
dépôt ou, pour un enseignant, l'encadré « Un cours mal attribué ? » de sa page de déclaration :
recherche par mots (intitulé, module, nom lu…), par personne (dont « nom non reconnu »), par
source et par dates ; cases à cocher, avec « tout cocher » et le nombre de lignes cochées ; ou
« toutes les lignes trouvées » sur toutes les pages (au plus 2 000). On choisit une ou plusieurs
personnes dans une liste où l'on tape le nom ; à plusieurs, chacune compte la ligne en
co-intervention. « Enseignement partagé » garde aussi la ligne pour la personne d'origine. Motif
obligatoire, puis page de confirmation.

Circuit de validation (`ose_reassign_proposal`, `ose_reassign_ask`) :

1. Hors gestionnaire des sources, la réattribution est une **proposition** : rien ne change
   tant qu'elle n'est pas acceptée.
2. Les collègues concernés (la personne qui perd la ligne, celles qui la reçoivent, sauf
   l'auteur) reçoivent un message (fournisseur `reassignrequest`) qui mène à la page de la
   proposition (`reassign_proposal.php`). Ils confirment, ou contestent en disant pourquoi.
3. Tous confirment : la proposition est appliquée. Un collègue conteste, ou un collègue concerné
   n'a pas de compte : elle passe **à arbitrer** et les gestionnaires des sources sont prévenus
   (fournisseur `reassignarbitration`).
4. Le gestionnaire des sources applique ou refuse, à tout moment, avec un commentaire transmis à
   l'auteur et aux collègues consultés. L'auteur peut retirer sa proposition tant qu'elle n'est
   pas tranchée.

Le gestionnaire des sources applique directement ses propres décisions ; les collègues concernés
en sont informés. Une proposition qui ne concerne personne d'autre que son auteur (une ligne sans
nom reconnu qu'il dit sienne) est appliquée directement.

La décision appliquée (`ose_line_reassign`) vise l'empreinte de la ligne, c'est-à-dire ses
champs et le nom lu : elle est réappliquée à chaque nouvelle analyse, après un nouveau dépôt ou
une synchronisation de l'emploi du temps, tant que la ligne ne change pas. Une décision plus
récente sur la même ligne remplace la précédente. Elle ne change pas l'état du dépôt (un dépôt
accepté le reste), elle est inscrite au journal, et elle s'annule en bas de la page.

Qui voit quoi : le gestionnaire des sources cherche dans toute la campagne ; un déposant dans
les sources qui lui sont confiées ; un responsable de département dans les lignes des agents de
son département. Un enseignant voit ses lignes et les lignes dont le nom n'est pas reconnu ; il
ne voit celles de ses collègues qu'en cherchant des mots précis (au moins trois caractères), et
ne peut proposer que ce qui le concerne : une ligne à son nom, ou une ligne qu'il dit sienne.
Hors du gestionnaire, la réattribution n'est ouverte que pendant la collecte.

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

Les messages des dépôts passent par l'API Messages de Moodle (fournisseur `depositnotice`, que chacun règle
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

## 7. Connecteurs

Un connecteur va chercher une source auprès d'un service. « Administration » → « Connecteurs »
(`connectors.php`, `mod/ose:managesources`) affiche un bloc par connecteur : état, dernière
synchronisation réussie, dernier échec et son message, âge du cache, boutons « Tester la
connexion » et « Synchroniser maintenant ».

Chaque synchronisation crée un lot de source (section 6), soumis au même contrôle et à la même
acceptation qu'un dépôt. Aucune synchronisation n'écrit dans les déclarations.

| Connecteur | Type de source | Service | Voie de repli |
|---|---|---|---|
| Emploi du temps (Hyperplanning) | C1 | Service web de l'établissement | Fichier « Extraction HP » |
| Publications (HAL) | C2 | Interface de recherche de l'archive ouverte | — |
| Annuaire | — | Comptes Moodle ; point d'extension pour un export RH | Import du SLE par fichier (section 4) |

### Réglages

Réglages du site (administration du site → Plugins → OSE) :

| Réglage | Défaut | Rôle |
|---|---|---|
| `hpurl` | vide | Adresse du service web de l'emploi du temps |
| `hpuser` | vide | Compte technique du service web |
| `hppassword` | vide | Mot de passe du compte technique, masqué à la saisie |
| `halurl` | `https://api.archives-ouvertes.fr/search` | Interface de recherche de l'archive ouverte |
| `halcollection` | vide | Collection de l'établissement ; tant qu'elle est vide, le connecteur n'est pas réglé |
| `haldoctype` | `ART` | Type de document demandé |
| `halyearsback` | `2` | Les publications sont demandées depuis le 1er janvier de l'année de début de la campagne, moins ce nombre d'années |

Ce qui dépend de la campagne se règle dans le module : règles de classement, date de début des
publications, agents toujours contrôlés par auteur.

### Tâches planifiées

| Tâche | Fréquence par défaut | Rôle |
|---|---|---|
| `\mod_ose\task\sync_hyperplanning` | chaque nuit, vers 3 h | Synchronise l'emploi du temps |
| `\mod_ose\task\sync_hal` | chaque nuit, vers 4 h | Synchronise les publications |
| `\mod_ose\task\purge_exports` | chaque heure | Déclare échoués les exports bloqués et supprime les exports anciens (section 17) |

Elles ne traitent que les campagnes en collecte ou en contrôle, ne font rien tant que le
connecteur n'est pas réglé, et se désactivent dans l'administration du site (Serveur → Tâches
programmées). Rejouée, une tâche ne crée pas de second lot si le service rend la même chose.

### En cas de panne

- Les appels passent par la classe `\curl` de Moodle, avec un délai d'attente borné : les
  restrictions de sécurité du site (hôtes et ports bloqués) s'appliquent.
- Chaque réponse valide est gardée en cache. Si le service ne répond pas, ou répond quelque chose
  d'illisible, la dernière réponse valide est reprise : la page l'affiche en avertissement, avec
  l'âge du cache, et pas seulement dans le journal. Sans réponse antérieure, rien n'est créé.
- Une panne au milieu d'une synchronisation ne laisse ni lot à moitié écrit ni doublon à la
  reprise : le lot et l'état du connecteur s'écrivent dans la même transaction, et l'identifiant
  source de chaque séance sert de clé.
- Ni identifiant, ni adresse complète, ni contenu de réponse n'apparaît dans les messages
  d'erreur, le journal du module ou les journaux de Moodle.

### Emploi du temps

Le client du service web (`\mod_ose\local\connector\hyperplanning_client`) sait vérifier que
l'adresse répond. Les opérations du service dépendent de la version installée dans
l'établissement : tant qu'elles n'ont pas été relevées dans sa documentation, « Synchroniser
maintenant » répond que le fichier d'extraction est à déposer.

Le fichier « Extraction HP » se dépose depuis la page « Connecteurs » et passe par le parcours
d'import commun (aperçu, lignes non retenues avec leur motif, confirmation). Colonnes : Durée,
« Du-Au sur la période », Place, Public, Matière, Enseignant, « Salle / véhicule », Mémo.

- Durée : « 1h30 » vaut 1,5 heure.
- Période : date simple (« 12 sept. 2025 »), numéro de série de tableur, ou plages séparées par
  « - » (« 12 sept. au 28 nov. 2025 »). Une plage donne une séance tous les sept jours ; si le
  mois de début suit le mois de fin, le début appartient à l'année précédente.
- Une ligne n'est pas retenue, et le dit : « Date non extraite », « Durée non exploitable »
  (nulle, ou de 24 heures et plus), « Créneau sans heure ».

Le service web et le fichier alimentent la même structure : identifiant source, date, créneau,
durée, matière, mémo, public, salle, enseignants.

### Règles de classement

« Connecteurs » → « Règles de classement » (`hp_rules.php`). Chaque séance reçoit un type
d'heure, un cursus et, le cas échéant, un contexte, par des règles ordonnées (table
`ose_hp_rule`). Aucune règle n'est écrite dans le code.

| Effet | Ce que la règle fixe | Si plusieurs règles reconnaissent la séance |
|---|---|---|
| Type d'heure, cursus, contexte | La valeur donnée | La première dans l'ordre décide |
| Exclusion | Le motif d'exclusion | Les motifs se cumulent |
| Signalement | Un libellé pour le validateur | Les libellés se cumulent |
| Promotion entière | Un type si le public est la promotion entière dans une seule salle, un autre sinon | Appliquée en dernier, aux types et cursus qu'elle désigne |

Une règle teste une expression régulière, insensible à la casse, dans les champs cochés (matière,
mémo, public, salle) ; sans expression, elle s'applique à toute séance. Pour la règle de
promotion, l'expression dit comment un groupe s'écrit dans le public : la promotion est entière
si aucun groupe n'est mentionné ou si tous les groupes rencontrés pour cette promotion sont
présents.

Le jeu « 2025-2026 » (`db/presets/hp/2025-2026.json`) se charge par un bouton et se reprend d'une
campagne à l'autre par l'assistant de création. Les expressions des matières cliniques et des
formations facturées à part sont à compléter par l'établissement.

Monter, descendre, modifier, désactiver, supprimer : tout se fait par envoi de formulaire. La
liste indique combien de séances du lot en cours chaque règle a classées. Le bouton « Simuler »
d'une règle dit, avant tout enregistrement, combien de séances changeraient de type ou de
cursus, avec un échantillon. Une fois la règle enregistrée, le lot encore à contrôler est
reclassé ; un lot déjà accepté ne l'est pas.

Seules les séances dont le type figure dans la liste `hp_types_decomptes` du paramétrage, et qui
ne sont pas exclues, sont marquées comme décomptées.

### Contrôles de l'emploi du temps

« Connecteurs » → « Contrôles de l'emploi du temps » (`hp_controls.php`), en lecture seule :

| Onglet | Contenu |
|---|---|
| Périodes développées | Ce que la ligne disait et ce qu'elle est devenue, par agent |
| Lignes non retenues | Avec leur motif |
| Plusieurs enseignants | Séances en co-intervention |
| Chevauchements | Même agent, même date, même créneau |
| Enseignants non reconnus | Noms en attente de rapprochement |
| Séances cliniques d'été | Type `hp_type_ete` dans la période `tc_ete_debut` – `tc_ete_fin` |
| Séances non décomptées signalées | Règles de signalement, pour les statuts de `hp_statuts_signales` |

Les deux derniers onglets ne font que signaler au validateur : aucune règle particulière n'est
appliquée aux séances.

### Publications

La requête sur la collection de l'établissement demande les documents du type réglé, produits
depuis la date de début. Une publication est attribuée à un agent quand tous les mots de son nom
de famille figurent dans un nom d'auteur, avec son prénom principal ou son initiale. Les
doublons (même identifiant, même DOI ou même titre) ne comptent qu'une fois.

Pour les agents des statuts de la variable `hal_statuts_controle` restés sans publication, et
pour ceux de la liste « toujours contrôlés », une requête par auteur est ajoutée. Ses résultats
ne sont jamais ajoutés d'office : ils figurent dans « Publications à vérifier »
(`hal_review.php`), où le gestionnaire retient ou écarte chacun. Sa décision est gardée pour les
synchronisations suivantes.

### Annuaire

Les comptes Moodle fournissent l'identité et le courriel. Les données RH viennent de l'import du
SLE par fichier. Un établissement qui dispose d'un export automatisé écrit une classe qui
implémente `\mod_ose\local\connector\directory_client` et la nomme dans `config.php` :

```php
$CFG->forced_plugin_settings['mod_ose']['directoryclient'] = '\\local_monetab\\sle_export';
```

### Ce qui sort de Moodle

- Vers l'archive ouverte : le code de la collection, la date de début et, pour la requête par
  auteur, le prénom et le nom de l'agent. Rien d'autre.
- Vers le service web de l'emploi du temps : rien tant que ses opérations ne sont pas
  renseignées, hormis la demande qui vérifie que l'adresse répond.

L'état des connecteurs (cache, décisions sur les publications, liste des agents toujours
contrôlés) n'est pas sauvegardé avec l'activité : une synchronisation le refait. Les règles de
classement, elles, suivent la sauvegarde.

## 8. Préremplissage et publication

Une fois la collecte fermée (campagne en « Contrôle »), le bouton « Préremplissage »
(`prefill.php`, capacité `mod/ose:prefill`) construit pour chaque agent inclus les lignes de sa
déclaration, à partir des seuls lots acceptés, puis les publie.

### Génération

« Générer le préremplissage » place une tâche ad hoc (`\mod_ose\task\generate_prefill`) : le
cron de Moodle doit tourner. La page affiche l'avancement (en attente, en cours avec l'étape,
terminée avec le nombre de lignes, en échec avec le message). La génération lit et écrit par
paquets ; chaque paquet est enregistré avec sa position. Après une panne, « Reprendre la
génération » repart du dernier paquet enregistré, sans doublon. Relancée sur des sources
inchangées, elle produit les mêmes lignes.

| Rubrique | Préfixe | Origine des lignes |
|---|---|---|
| Heures d'enseignement | `COURS_` | séances de l'emploi du temps (C1) retenues et comptées, S1, S2 hors contextes FC |
| Heures FC / CHELS | `COURS_` | S3 et cours dont le contexte ou le cursus relève de la liste `contextes_fc` |
| Réunions | `REU_` | calendrier des instances × composition (S6 × S7), S8, S12 |
| Encadrement | `ENC_` | S4, S5 |
| Coordination | `MOD_` | S9 ; à défaut, coordinations de la campagne précédente absentes de S9 |
| Organisation de visite | `VIS_` | S11 ; visites de la campagne précédente, « A confirmer » |
| Missions | `MIS_` | S10 |
| Publications | `PUB_` | connecteur des publications (C2) |
| Formations, expertises | `FOR_`, `EXP_` | déclaration validée de la campagne précédente |

Chaque ligne reçoit un identifiant lisible et stable (`COURS_00001`, `REU_00001`…), unique dans
la campagne. La clé d'une ligne est la source, la ligne d'origine et l'agent ; une régénération
garde l'identifiant de toute ligne dont la clé n'a pas changé, et un identifiant attribué n'est
jamais réutilisé. La reprise de la campagne précédente exige que celle-ci soit validée ou
clôturée.

Les valeurs par défaut viennent du paramétrage (variables `contexte_defaut`,
`contexte_surcharge`, `realise_defaut`, `realise_a_confirmer`, `tc_ete_type`,
`deplacement_reunion`, `presence_convoques`, liste `contextes_fc`) : rien n'est écrit dans le
code. Une séance à plusieurs enseignants est « A confirmer » ; une réunion tenue sur un autre
campus que celui de l'agent porte le temps de déplacement, sauf en distanciel.

Quand un lot est accepté après une génération, la génération repart d'elle-même pour en tenir
compte.

### Propositions d'arbitrage

La génération n'applique aucune règle particulière. Elle présente au validateur des
propositions, à accepter ou à écarter une à une ou en lot (`prefill_proposals.php`), chaque fois
après une page de confirmation qui rappelle le nombre de lignes et demande le motif :

| Règle | Proposition | Effet d'une acceptation |
|---|---|---|
| P1 · Congé | repère d'eqTD pour un agent en congé | valeur, modifiable, portée sur la fiche de l'agent |
| P2 · Surcharge RH | lignes du contexte de surcharge (`contexte_surcharge`), quel que soit le service ; repère clinique (S2) au-delà de la moyenne | heures reconnues, modifiables, sur les lignes du contexte |
| P3 · TC d'été | travaux d'été non encore classés | type d'heure `tc_ete_type` sur les lignes concernées |
| P4 · Séances signalées | séances non comptées et signalées (soutenances) | une ligne d'enseignement prévue par séance retenue |
| P5 · Faible activité | total sous `seuil_activite_faible` | agent exclu de la campagne, motif conservé |

Une ligne créée ou modifiée par une acceptation porte la mention « arbitrage du validateur » et
le motif. Une décision n'est plus possible pour un agent déjà publié.

Accepter des propositions P1 ou P2, seules ou en lot, demande la valeur retenue pour chacune
(eqTD de congé, heures reconnues) : la page de confirmation porte un champ par proposition, et
l'acceptation est refusée tant qu'une valeur manque. Le repère n'est jamais retenu tel quel.

### Contrôles avant publication

La page d'ensemble liste les contrôles, les bloquants en tête, chacun avec son nombre de cas, un
badge (bloquant, à regarder, sans objet) et un bouton « Voir » vers la liste des cas
(`prefill_cases.php`) : noms non rapprochés, agents sans département, sans courriel ou sans
compte, sans statut, à faible activité non arbitrés, autres propositions en attente, séances à
plusieurs enseignants, chevauchements, lignes hors période, membres de groupe de travail sans
réunion, enseignants-chercheurs sans publication. Elle donne aussi la synthèse par agent (lignes
et eqTD par rubrique) et l'écart avec le total de la campagne précédente, en valeur et en %. Le
détail d'un agent est sur `prefill_agent.php`.

Les contrôles bloquants se règlent dans la variable `controles_bloquants` (identifiants séparés
par des virgules) ; par défaut `unmatched,nodept,noemail`. Le bouton « Publier » n'apparaît que
lorsqu'ils sont levés ; la page dit sinon lesquels restent.

### Publication

« Publier » (`prefill_publish.php`) choisit le périmètre : un agent (pour un essai sur un compte
de test d'abord), un département ou tous. La page de confirmation donne le périmètre, le nombre
d'agents et de lignes et le courriel tel qu'il partira. La publication :

- fige un instantané initial immuable (`ose_line_initial`) et crée la copie de travail de
  l'agent (`ose_line`). Seule la publication écrit l'instantané (et la restauration d'une
  sauvegarde, qui le recopie) ; aucune fonction du module ne le modifie ;
- ne publie jamais deux fois le même agent, même lancée deux fois en même temps ;
- notifie l'agent (fournisseur de messages `declarationnotice`) avec le lien, l'échéance des
  déclarations et le rappel des règles, et envoie une copie aux responsables de son département.

Un envoi est refusé tant qu'un destinataire pose problème (agent sans compte ou sans courriel).
Les textes « Déclaration préremplie publiée », « copie aux responsables » et « Lignes ajoutées
par l'établissement » se personnalisent dans « Courriels ».

### Complément après publication

Une source acceptée après la publication relance la génération. Les lignes nouvelles d'un agent
déjà publié sont ajoutées à sa copie de travail avec l'origine « ajoutée par l'établissement »,
sans toucher aux lignes existantes ni à l'instantané, et l'agent en est prévenu. Sa page
d'arrivée indique la date de publication, le nombre de lignes et celles ajoutées depuis.

### Réimport d'une source : les modifications des agents sont préservées

Une source corrigée et réimportée après la publication ne réécrit jamais une ligne déjà publiée.
L'identifiant d'une ligne préremplie dépend de toutes ses données : une ligne corrigée en porte un
nouveau. À la génération suivante, chaque ligne publiée d'origine administrative dont
l'identifiant a disparu des sources est rapprochée, pour le même agent et la même rubrique, d'une
ligne préremplie nouvelle selon les règles de rapprochement (`rules.json`), à partir des
valeurs d'origine de la ligne :

- **trouvée** : un changement « Source modifiée » est enregistré (`ose_line_change`) ; la ligne
  nouvelle n'est pas ajoutée en double ; la ligne de l'agent garde ses valeurs ;
- **non trouvée** : un changement « Retirée de la source » est enregistré ; la ligne reste dans
  la déclaration, l'agent la supprime ou la garde lui-même ;
- une source qui revient à l'identique clôt le changement en attente.

L'agent voit un bandeau sur « Ma déclaration », une mention sur la ligne et, sur la page
« Changements des sources » (`line_changes.php`), champ par champ : sa valeur, celle de la
source et les champs qu'il avait modifiés. Il choisit :

- **Reprendre les valeurs de la source** : seuls les champs qu'il n'avait pas modifiés prennent
  la valeur nouvelle ; ceux qu'il avait modifiés gardent sa valeur. La ligne passe dans
  l'historique avec l'action « Mise à jour depuis la source » ;
- **Garder mes valeurs** (ou « Pris en compte » pour une ligne retirée) : rien ne change.

Rien n'est appliqué sans l'agent, et seul l'agent décide, dans les phases où il peut modifier sa
déclaration. Le gestionnaire (capacités de préremplissage, de vérification ou de gestion de la
campagne) voit tous les changements, à décider ou décidés, avec l'auteur et la date de chaque
décision, depuis la page « Préremplissage ». Chaque étape est aussi écrite au journal :
`line_source_changed`, `line_source_removed`, `line_source_applied`, `line_source_kept`. Les
lignes ajoutées par le complément entrent dans l'historique de la ligne avec l'action « ajout ».

### Sauvegarde et confidentialité

Avec les données utilisateur, la sauvegarde emporte générations, identifiants, propositions,
lignes préremplies, publications, instantanés, copies de travail et journal d'envoi : une
instance restaurée ne renotifie personne. Sans les données utilisateur, rien de cela ne suit.
L'export des données personnelles d'un agent comprend ses lignes de déclaration ; leur
effacement supprime ses lignes, propositions, publications et instantanés. Les changements des
sources suivent la même règle (exportés avec les données de l'agent, effacés avec elles ; l'auteur
d'une décision est dissocié quand ses données sont effacées).

## 9. Déclaration des agents

Une fois sa déclaration publiée, l'agent la trouve sous « Ma déclaration » (`declaration.php`,
capacité `mod/ose:declare`), tant que la campagne est en « Déclaration ».

### La page

L'en-tête donne l'état de la déclaration sous forme de badge, une phrase sur ce qu'il reste à
faire, l'échéance et deux compteurs (lignes « A confirmer », lignes incomplètes). Chaque compteur
mène à la liste filtrée des lignes concernées. Viennent ensuite les boutons « Soumettre »,
« Rappeler », « Exporter » et « Importer ».

Les onglets commencent par la synthèse : identité, indicateurs du paramétrage, puis tableaux par
contexte et par rubrique pour l'année en cours et pour le prévisionnel. Un onglet suit pour la
liste des lignes à traiter, puis un onglet par rubrique. Chaque onglet porte le nombre de lignes
« A confirmer » qu'il contient.

L'onglet d'une rubrique est une grille éditable :

- boutons « Enregistrer » en haut et en bas ;
- filtres (à confirmer, incomplètes, modifiées, ajoutées par l'agent), recherche et tri par
  colonne ;
- pagination au-delà de 100 lignes. Le nombre de lignes par page baisse si `max_input_vars` est
  trop bas pour le nombre de champs éditables : avec la valeur par défaut de PHP (1000) et douze
  champs, une page compte environ 73 lignes ;
- chaque cellule a une étiquette lisible par un lecteur d'écran ;
- quitter la page avec des modifications non enregistrées est signalé.

Avec JavaScript, chaque cellule s'enregistre quand on la quitte (service web
`mod_ose_save_line`). L'eqTD, l'état de la ligne, les compteurs des onglets et ceux de l'en-tête
suivent sans recharger la page, et une annonce est faite au lecteur d'écran. Sans JavaScript, le
bouton « Enregistrer » envoie la page entière ; une ligne refusée garde la saisie et affiche son
erreur, les autres sont enregistrées.

La page de détail d'une ligne (`declaration_line.php`) montre côte à côte la valeur initiale et
la valeur déclarée, le détail du calcul de l'eqTD et l'historique des modifications.
« Ajouter une ligne » (`declaration_add.php`) ouvre un formulaire construit à partir des champs
de la rubrique dans le paramétrage.

### Règles de saisie

Toutes les règles sont dans une seule classe côté serveur
(`\mod_ose\local\declaration\line_rules`), appelée par la grille, le service web, le formulaire
et l'import :

- modifier une valeur préremplie exige un commentaire ; une ligne ajoutée exige toujours un
  commentaire ;
- une ligne préremplie ne se supprime pas : l'agent la passe à « Non » ;
- l'eqTD d'une mission se saisit ; il reste soumis à la vérification ;
- les formations, expertises et publications (variable `rubriques_sans_ose`) portent un rappel
  permanent : elles ne comptent pas dans le service ;
- chaque ligne porte un numéro de version. Un enregistrement fait sur une version périmée est
  refusé : la page affiche alors la valeur actuelle, et les autres lignes sont enregistrées.

Les champs de commentaire, de réalisation, de prévisionnel, de type d'heure et de contexte sont
désignés par les variables `champ_commentaire`, `champs_realisation`, `champs_previsionnel`,
`champ_type_heure` et `champ_contexte`. Quand le paramétrage change, l'eqTD et l'état des lignes
sont recalculés par une tâche ad hoc (`\mod_ose\task\refresh_lines`).

### Export et import xlsx

« Exporter » (`declaration_xlsx.php`) produit un classeur au format du formulaire historique :
une feuille par rubrique, avec les colonnes Identifiant, les champs de la rubrique, eqTD et État.
Le classeur est envoyé en flux.

« Importer » lit ce même classeur et montre l'aperçu des différences. Rien n'est enregistré avant
la confirmation. L'eqTD et l'état sont calculés et ne s'importent pas. Une ligne sans identifiant
devient une ligne ajoutée. Une feuille illisible est nommée, comme un identifiant inconnu ou des
en-têtes changés. Exporter puis réimporter sans rien changer ne produit aucune différence.

### Soumission

La soumission (`declaration_submit.php`) est refusée tant qu'une ligne est « A confirmer » ou
incomplète. La page dit alors combien, avec un lien vers chaque liste. Sinon elle récapitule les
différences avec la déclaration initiale (lignes modifiées, ajoutées, passées à « Non ») et
demande de cocher l'attestation sur l'honneur. La date et l'heure de la soumission sont
enregistrées. Un accusé de réception part une seule fois, même si le formulaire est envoyé deux
fois.

Tant que l'échéance n'est pas passée, l'agent peut rappeler sa déclaration pour la modifier,
après une page de confirmation.

| État | Signification |
|---|---|
| Non publiée | le préremplissage n'est pas encore publié pour l'agent |
| À compléter | publiée, en cours de correction |
| Soumise | soumise par l'agent |
| En vérification | prise en charge par le gestionnaire |
| En attente de confirmation | le gestionnaire attend une réponse de l'agent |
| Validée | vérifiée et validée |
| Rouverte | rouverte pour l'agent, avec sa propre échéance |
| Non déposée | l'échéance est passée sans soumission |

### Rappels et déclarations non déposées

Les rappels partent aux agents qui n'ont pas soumis, aux jours fixés par le réglage
`mod_ose/declarationreminderdays` (par défaut `14,7,1` avant l'échéance). Le dernier rappel part
aussi en copie aux responsables du département. Un rappel n'est jamais envoyé deux fois. Les
textes « Déclaration soumise », « Rappel de déclaration » et sa copie se personnalisent dans
« Courriels ».

Après l'échéance, une déclaration non soumise passe à « Non déposée ». La liste des déclarations
(`declarations.php`, lien depuis la page de la campagne) permet au gestionnaire, après une page
de confirmation, de la traiter sur la base de l'initiale ou de la rouvrir avec une nouvelle
échéance (`campaign_reopen.php`).

### Responsable de département

« Mon département » (`department.php`) liste les déclarations du département, avec une
recherche, un filtre par état et des badges. Le responsable lit chaque déclaration sans pouvoir
la modifier. Quand la variable `confidentialite_responsables` vaut `1`, les rubriques de
`rubriques_sans_ose` lui sont masquées. Chaque lecture de la déclaration d'un autre est
journalisée (événement `declaration_viewed`), comme son export.

### Événements

`line_updated`, `line_added`, `line_deleted`, `declaration_submitted`, `declaration_recalled`,
`declaration_viewed`.

## 10. Prévisionnel

Les champs du prévisionnel de l'année suivante sont désignés par la variable
`champs_previsionnel`. Quand l'année est fermée (échéance de l'agent passée, ou campagne
au-delà de la « Déclaration ») et que le prévisionnel est ouvert, seules les colonnes du
prévisionnel restent modifiables. Une ligne ajoutée dans ce mode reçoit d'office, pour l'année
en cours, la valeur de `realise_previsionnel_seul`, et la valeur retenue pour l'an prochain.

La synthèse du prévisionnel (`forecast.php`, lien depuis la page de la campagne, capacités
`mod/ose:managecampaign`, `mod/ose:verify` ou `mod/ose:viewdashboard`) donne :

- l'eqTD prévu par agent et l'écart au service dû (indicateur nommé par la variable
  `indicateur_service_du`) ;
- les mêmes totaux par département ;
- l'eqTD par regroupement (champs de `champs_regroupement_previsionnel`, par défaut cursus et
  module) ;
- les activités à réattribuer : celles dont le choix figure dans `previsionnel_a_reattribuer`.

Elle s'exporte en xlsx, un onglet par tableau.

### Prévisionnel amont, validé par la direction

Avant l'année, chaque enseignant annonce ses activités prévues ; la direction les valide. C'est
une troisième machine d'états de la campagne, indépendante du réalisé : fermé → saisie par les
enseignants → validation par la direction → validé (retour en arrière motivé, rien après la
clôture). Page « Prévisionnel amont » (`plan_admin.php`, `mod/ose:managecampaign` ou
`mod/ose:validateplan`).

- **Préremplissage administratif** (gestionnaire, état fermé ou saisie) : pour chaque agent, les
  lignes de la campagne précédente annoncées au prévisionnel (`champs_previsionnel` à « Oui ») et
  celles des rubriques reprises d'une année sur l'autre (coordination, visites, formations,
  expertises). La date de l'an passé n'est pas reprise. Relancé, il n'ajoute que ce qui manque.
  Une page de confirmation dit, avant d'écrire, combien d'agents il touche.
- **Saisie** (« Mon prévisionnel », `plan.php`) : l'enseignant ajoute, modifie ou supprime des
  lignes dans les rubriques du paramétrage, sans les champs de réalisation ni de prévisionnel, voit
  l'eqTD prévu, puis soumet. Une proposition de l'administration rendue à ses valeurs d'origine
  redevient la proposition.
- **Validation par la direction seule** (`mod/ose:validateplan`, archétype gestionnaire), ligne à
  ligne : seules les lignes ajoutées, modifiées ou supprimées par l'enseignant sont à valider ; une
  proposition laissée telle quelle est réputée validée. Un refus est motivé : une ligne ajoutée est
  écartée, une proposition modifiée ou supprimée revient à l'origine. Toutes décidées, le
  prévisionnel de l'agent est validé. La direction peut le rendre à l'enseignant.
- **Paramètres du prévisionnel** (`plan_settings.php`, gestionnaire, résumés en tête de la page
  « Prévisionnel amont ») ; les valeurs par défaut reproduisent le circuit ci-dessus, et ils
  suivent sur la campagne suivante, sans la date limite :
  - ce que voient les enseignants : consignes affichées en tête de leur prévisionnel, date limite
    (annoncée sur leur page d'accueil, et qui peut fermer la saisie une fois passée), eqTD prévu
    affiché ou non ;
  - ce qu'ils peuvent faire : rubriques ouvertes (toutes par défaut ; le préremplissage
    administratif s'y limite aussi), ajouter des lignes, modifier ou supprimer les propositions
    de l'administration ; leurs propres lignes, ils les reprennent toujours ;
  - ce que la direction valide : seulement les changements (défaut), toutes les lignes (une
    proposition refusée est alors écartée) ou rien (prévisionnel validé à la soumission) ;
  - la proposition de l'administration : lignes annoncées au prévisionnel l'an passé, rubriques
    reconduites, chacune activable ;
  - la fin d'année : le prévisionnel validé préremplit ou non la déclaration, avec ou sans le
    drapeau « Prévu, non retrouvé ».
- **Côté enseignant**, la page d'accueil porte un encadré « À faire » (prévisionnel à remplir avec
  sa date, enseignements à saisir soi-même) ; « Mon prévisionnel » dit en une phrase où il en est
  et ce qu'il reste à faire, rappelle les consignes et la marche à suivre adaptée aux paramètres,
  ne montre que les rubriques qui ont des lignes, propose un seul bouton « Ajouter une ligne »
  (rubrique au choix) et annonce avant la soumission ce que la direction aura à examiner.
- **Fin d'année** : prévisionnel validé, le préremplissage ajoute une étape « plan » après les
  sources et avant la reprise. Une ligne prévue est appariée aux lignes de source du même agent et
  de la même rubrique dont chaque champ d'identification (texte ou liste, hors commentaire,
  renseigné au prévisionnel) est égal, à la casse et aux accents près. Retrouvée, la source
  l'emporte et rien n'est ajouté ; non retrouvée, elle est préremplie d'origine « prévisionnel »,
  réalisation « à confirmer », drapeau « Prévu » (et « Prévu, non retrouvé » si une source a
  alimenté la rubrique pour l'agent). La reprise de l'année précédente saute les lignes que le
  prévisionnel porte, y compris celles que l'enseignant y a supprimées : pas de doublon.
- **Comparatif** (« Prévisionnel et préremplissage », `plan_compare.php`, `mod/ose:prefill`) :
  par agent, lignes retrouvées (volume prévu et prérempli), prévues non retrouvées, et lignes de
  source des mêmes rubriques non prévues.

Tables `ose_plan` et `ose_plan_line` ; sauvegardées avec les données utilisateur, exportées et
effacées avec l'agent par l'API de confidentialité, supprimées avec l'activité.

Chaque geste est tracé au journal de la campagne, avec les valeurs avant et après :
`plan_line_added`, `plan_line_updated`, `plan_line_deleted`, `plan_line_restored` pour
l'enseignant, `plan_line_decided` (décision, état, avant, après) pour la direction, en plus des
changements d'état du prévisionnel de l'agent et de la campagne.

### Dossier permanent : formations, expertises, hors campagne

Certaines activités ne dépendent pas de la campagne : les formations suivies, les expertises.
Elles se déclarent à tout moment de l'année, quel que soit l'état de la campagne, dans le
**dossier permanent** (`record.php`, entrée « Dossier permanent » de la barre), et sont
conservées d'une année sur l'autre.

- **Rubriques** : variable `rubriques_permanentes` du paramétrage (`formations,expertises` dans
  le jeu 2025-2026 ; sans la variable, ces deux-là ; `aucune` désactive le dossier, et la reprise
  de l'année précédente reprend alors ces rubriques comme avant).
- **Période** : une rubrique qui a un champ date (une formation) donne une entrée ponctuelle à
  cette date ; sinon (une expertise) l'entrée a un début et, au choix, une fin : sans fin, elle
  est en cours et vaut chaque année jusqu'à ce qu'on la close.
- **Qui saisit** : l'agent, pour lui-même (`mod/ose:declare`) ; la direction, pour chacun
  (`mod/ose:managerecords`, donnée à l'installation à ceux qui ont `mod/ose:managecampaign`).
- **Validation** : une entrée saisie par l'agent est « à valider » ; il la modifie ou la
  supprime tant que la direction ne l'a pas validée (bouton « Valider » sur l'entrée, « Tout
  valider » sur le dossier, colonne « À valider » dans la vue d'ensemble). Une fois validée, ou
  si la direction l'a saisie ou modifiée, seule la direction peut la mettre à jour ; l'agent la
  voit, marquée « Validée ». En attendant, une entrée à valider compte déjà dans les sorties.
- **Rattachement** : une entrée appartient à la personne (identifiant RH, compte), pas à la fiche
  d'agent d'une campagne : chaque campagne lit les entrées dont la période la recoupe, sans
  ressaisie. L'onglet de la rubrique dans « Ma déclaration » les montre et renvoie au dossier.
- **Sorties** : l'OSE individuel, son PDF, l'extrait annuel et les tableaux de bord lisent les
  entrées de l'année avec les lignes de la déclaration (une entrée identique à une ligne n'est
  pas comptée deux fois). Une formation obligatoire suivie une année précédente compte encore.
- **Préremplissage** : la reprise de l'année précédente et le prévisionnel amont ne reprennent
  plus ces rubriques, que le dossier garde.
- **Reprise de l'existant** : dans la vue d'ensemble de la direction, « Verser au dossier les
  lignes d'une campagne » transforme les formations et expertises déjà déclarées dans une
  campagne en entrées du dossier (datées par leur champ date, sinon par la période de la
  campagne) ; relancée, elle n'ajoute rien.
- **Trace** : rien n'est effacé. Une suppression est un état (la direction peut rétablir) ;
  chaque ajout, modification, suppression et rétablissement est écrit dans l'historique de
  l'entrée (`ose_record_history`, avant et après, auteur, date), affiché en bas du dossier, et au
  journal (`record_add`, `record_update`, `record_delete`, `record_restore`, `record_validate`,
  `record_imported`).
- Tables `ose_record` et `ose_record_history` : sauvegardées avec les données utilisateur,
  exportées et effacées avec la personne par l'API de confidentialité, supprimées avec l'activité.

### Sauvegarde et confidentialité de la déclaration

Avec les données utilisateur, la sauvegarde emporte en plus l'historique des lignes
(`ose_line_history`) et l'état des déclarations (`ose_declaration`). L'export des données
personnelles d'un agent comprend ses déclarations et l'historique de ses lignes ; leur effacement
les supprime. L'auteur d'une modification faite sur la ligne d'un autre est dissocié.

## 11. Vérification

La vérification compare, ligne à ligne, la déclaration déposée de chaque agent à son initiale,
valide d'office ce qui ne pose pas question et présente le reste au validateur
(`mod/ose:verify`). Elle s'ouvre quand la campagne passe en « Vérification » et reste possible
en « Validée » ; une campagne clôturée n'accepte plus aucune décision.

### Validation d'office

Une tâche ad hoc (`\mod_ose\task\auto_validate`) rapproche, classe et propose un état pour
chaque ligne. Elle est mise en file au passage de la campagne en vérification, à chaque dépôt
d'une déclaration pendant la vérification, au traitement d'une déclaration non déposée sur la
base de l'initiale et par le bouton « Relancer la validation d'office ». Elle est idempotente :
la rejouer ne revalide pas une ligne que le validateur a décidée et retire la validation d'une
ligne qu'une nouvelle passe ne valide plus. Un agent validé n'est pas repris.

**Rapprochement.** Chaque ligne déclarée porte l'identifiant de sa ligne initiale. Une
déclaration importée sans identifiant est appariée par la clé de secours de la table
`cle_appariement` (par rubrique, `*` pour les autres) ; si la clé n'est pas unique, l'appariement
se fait par rang et la ligne porte le drapeau « appariement incertain ». Natures d'écart :
identique, heures modifiées, type modifié, type et heures modifiés, ajoutée, non réalisée
(Réalisé autre que les valeurs comptées), supprimée (ligne initiale absente de la
déclaration), ligne manuelle (arbitrage).

**Classement des cours.** Non réalisée ; surcharge RH (contexte `contexte_surcharge`) ; hors
établissement (contexte autre que `contexte_defaut` dans les rubriques de
`rubriques_hors_etablissement`) ; TC été (type `tc_ete_type`) ; sous plafond (SSP) pour le
reste.

**Règles de validation** (Administration › Paramétrage › « Règles de validation ») : pour
chaque rubrique et, le cas échéant, chaque catégorie, activation, périmètre de comparaison
(jamais, d'office, ligne, agent, groupe de champs), valeur comparée (valeur de base, eqTD de la
ligne, eqTD plafonné), tolérance, catégories initiales retenues dans le total, circuit attribué
(ou `@ligne` : le circuit de financement de la ligne) et repli « lignes identiques ». Une règle
désactivée envoie tout au validateur. Dans tous les cas, une ligne ajoutée ou dont la valeur
comparée augmente reste « A vérifier », une ligne dont l'eqTD n'est pas calculable est
« Incomplète » et n'est jamais validée tant qu'elle n'est pas corrigée, et un circuit inconnu
n'est jamais validé d'office. Jeu livré 2025-2026 :

| Rubrique | Règle |
|---|---|
| Heures d'enseignement, SSP | Total SSP déclaré de l'agent ≤ total initial hors TC été : toutes ses lignes SSP validées « SSP » ; sinon les seules lignes identiques |
| Heures d'enseignement, hors établissement | « NonVerif » (pour information, hors paiement) |
| Heures d'enseignement, TC été et surcharge RH | Jamais d'office (P2, P3) |
| FC / CHELS | Groupe agent + formation ; lignes réalisées ; total du groupe ≤ initial et circuit de financement reconnu : validée dans ce circuit |
| Réunions, encadrement, coordination, visites, missions | Présente dans l'initiale avec une valeur de base non supérieure : « SSP » ; une mission dont le justificatif exigé manque : jamais d'office |
| Innovation | Total plafonné de l'agent ≤ total plafonné initial : « SSP » |

Le seuil d'alerte (`seuil_alerte_verification`, 10 % par défaut) met en tête de file les agents
dont le déclaré dépasse l'initial de plus que ce pourcentage.

### Circuits de validation

Liste paramétrée par campagne (Administration › Paramétrage › « Circuits de validation ») :
libellé, colonne du bilan alimentée et rôle : « compte dans le service », « dérogatoire payé »
ou « affiché pour information ». Valeurs livrées : SSP, TCété, SurchargeRH, Cong Spé, FC, CHELS,
RAPC, ENSV, MAEVA, BEA, MASTER CANCER, IOH, Licence/BUT animal de labo, NonVerif, NonValid. Le
circuit proposé par défaut est `circuit_defaut`, celui d'une ligne refusée `circuit_refus`.
« A vérifier », « Incomplète » et « En attente de confirmation » sont des états d'attente, hors
paiement.

### Pages du validateur

- **Vérification** (`verification.php`) : ses actions en attente par priorité, avec compteur et
  bouton — agents au-delà du seuil d'alerte (graphique initial / déclaré doublé du tableau de
  ses valeurs), réponses reçues aux demandes de confirmation, lignes « A vérifier », lignes
  incomplètes, agents prêts à valider.
- **File de travail** (`verify_queue.php`) : filtres en GET (agent, département, rubrique,
  nature d'écart, état, alerte), tri, pagination, cases à cocher pour une décision en lot.
- **Page d'un agent** (`verify_agent.php`) : totaux initial / déclaré / validé en tête, puis
  ses lignes par rubrique, initiale et déclarée côte à côte, écart en eqTD, commentaire de
  l'agent et pièces du lot d'origine ; décision de groupe par rubrique ; arbitrages.
- **Décision** (`verify_decide.php`) : formulaire sur une page à part qui revient à la file ou
  à la page d'où l'on vient. Une décision en lot ou de groupe passe par une page de
  confirmation (`verify_bulk.php`) qui donne le nombre de lignes, l'effet en eqTD et les lignes
  qui gardent leur décision propre.
- **Agents prêts** (`verify_ready.php`) : agents dont toutes les lignes sont décidées, filtrés
  par département ; validation d'une sélection ou de tous les agents du filtre
  (`verify_validate.php`), après une page de confirmation qui en donne le nombre. Un agent dont
  une ligne a changé entre l'affichage et l'envoi est refusé, et nommé. Depuis la page d'un
  agent, « Agent suivant » enchaîne, et une validation mène au prochain agent prêt.
- **Historique des décisions** (`verify_history.php`) et **demandes de confirmation**
  (`verify_requests.php`) : consultables et exportables, jamais modifiables.

### Décisions

Sur une ligne, une sélection ou un groupe (agent + rubrique) :

- valider dans un circuit ;
- « Initiale (modification non validée) » : validée avec les heures et le type de l'initiale ;
  une ligne ajoutée est refusée (« NonValid ») ;
- « Déplacée vers une autre catégorie » (une ligne à la fois) : vers un autre circuit, la ligne
  garde sa rubrique ; vers une rubrique de `rubriques_destination`, l'eqTD est recalculé avec
  le barème de la destination sur la valeur de base saisie dans son unité, avec le type pour
  l'encadrement ;
- corriger la valeur de base ou le type : l'eqTD n'est jamais saisi, il est recalculé ; l'écran
  affiche « base → eqTD (avant : x) » ;
- « En attente de confirmation » : question à l'agent, au responsable de formation ou au
  responsable de département ;
- refuser (« NonValid »).

Le motif est obligatoire sauf pour la validation simple. **Priorités** : une décision de ligne
l'emporte sur une décision de groupe, qui l'emporte sur la validation d'office. Une ligne non
réalisée ou supprimée n'est jamais comptée, quelle que soit la décision. Chaque décision est
versionnée (auteur, date, valeur précédente) et peut être annulée tant que la campagne n'est pas
clôturée ; l'annulation rend la main au niveau inférieur.

**Concurrence.** Chaque décision porte la version de la ligne affichée ; si elle a changé, la
décision est refusée pour cette ligne avec l'auteur et la date de la décision concurrente, sans
rien écraser. Une décision en lot s'applique dans une transaction et rapporte les lignes
refusées.

### Demandes de confirmation

Le destinataire trouve ses demandes en tête de ses pages et sur `confirm_answer.php`, et répond
« Confirmé », « Refusé » ou « À modifier » avec un commentaire (obligatoire sauf pour
« Confirmé »). La réponse revient au validateur ; elle ne vaut jamais décision. Les courriels
d'envoi et de relance se personnalisent dans la page « Courriels » ; une relance au plus par
24 heures. Les demandes en cours s'exportent (xlsx ou tout format de l'API dataformat), rangées
par destinataire.

### Clôture d'un agent

Un agent est prêt à valider quand aucune de ses lignes n'est en attente. Le validateur peut le
valider malgré des lignes encore en attente en cochant « Valider malgré les lignes en
attente » : elles sont exclues du paiement et listées comme telles. La validation passe la
déclaration à l'état « validée » et calcule le jeu validé. Rouvrir un agent validé exige un
motif. Si un agent a plusieurs dépôts de fichiers, seul le dernier lot en vigueur alimente sa
déclaration : les autres sont remplacés à la collecte.

### Événements

`verif_line_decided`, `verif_decision_revoked`, `arbitration_recorded`,
`arbitration_evidence_added`, `confirm_requested`, `confirm_answered`, `verif_agent_validated`, `verif_agent_reopened`.

## 12. Arbitrages manuels

Outil réservé au validateur (`arbitration_edit.php`, depuis la page d'un agent) pour ce qui
sort du barème général ; aucune règle particulière P1 à P5 n'est appliquée sans lui :

| Arbitrage | Effet |
|---|---|
| Ligne manuelle | Ligne `MANUEL-…` ajoutée à l'agent (forfait de service sans dépôt, activité reconnue hors source) |
| eqTD de congé (P1) | Fixe l'eqTD de congé retenu dans le jeu validé ; sans arbitrage, aucun |
| Heures de surcharge RH (P2) | Remplace les lignes cochées du contexte de surcharge par une ligne arbitrée dans le circuit `circuit_surcharge` |
| TC ↔ TC été (P3) | Corrige le type des lignes cochées |
| Plafonnement | Remplace les lignes cochées par une ligne arbitrée ; les lignes d'origine restent visibles, marquées « remplacées » |
| Reclassement | Valide les lignes cochées dans un autre circuit de financement |
| Forçage | Valide ou refuse les lignes cochées |

Les repères du paramétrage sont affichés, jamais appliqués. Chaque arbitrage exige un motif et
apparaît dans le registre « Arbitrages manuels » (`arbitrations.php` : agent, identifiant,
module, intitulé, eqTD, circuit, motif, auteur, date ; export par l'API dataformat) et dans la
synthèse de la déclaration de l'agent. Un arbitrage peut être annulé avec un motif tant que la
campagne n'est pas clôturée. Coché « Proposer comme modèle l'année suivante », il est proposé
pour le même agent (retrouvé par son compte ou son identifiant RH) dans la campagne suivante,
où il préremplit le formulaire ; il n'est jamais rejoué automatiquement.

### Aides à la décision

La page de l'agent signale les repères P1 à P5 relevés au préremplissage et mène à la page
d'arbitrage. Celle-ci présente, sans rien appliquer ni préremplir en valeur :

- la situation de l'agent : statut, département, quotité, temps partiel, entrée au 1er janvier,
  absence (début, fin, nombre de jours) et eqTD de congé déjà fixé ;
- les repères P1 à P5 du préremplissage avec leur décision éventuelle ; « Arbitrer » à partir
  d'un repère choisit le type d'arbitrage qui y répond (et, pour P3, coche les lignes
  concernées) ; une exclusion (P5) se décide sur la page de l'agent ;
- les repères du paramétrage (section `hints`), calculés sur la déclaration de l'agent ;
- les dix derniers arbitrages de la campagne pour d'autres agents, pour traiter de même les cas
  semblables.

Ces aides sont figées avec l'arbitrage au moment où il est enregistré, avec le numéro de version
du paramétrage : le dossier montre ce que le validateur avait sous les yeux quand il a décidé.

### Arbitrage par règle

Quand plusieurs agents relèvent de la même règle particulière, le validateur peut les trancher
ensemble depuis « Arbitrage par règle » (`arbitrate_rule.php`, lien de la page d'arrivée du
validateur). La page montre un onglet par règle P1 à P5, avec le nombre d'agents concernés, et
un filtre par département. Chaque ligne donne l'agent, son repère, ce qui a été décidé au
préremplissage et ses arbitrages en vigueur. Le validateur :

1. coche les agents qu'il tranche ;
2. saisit pour chacun la valeur (P1 : eqTD de congé ; P2 : heures reconnues) ; pour P2, P3 et
   P4, il garde ou décoche les lignes visées (P2 : lignes du contexte de surcharge
   `contexte_surcharge`, la surcharge RH étant un contexte de décompte et non une activité
   clinique ; P3 : lignes du repère, converties au type cible ; P4 : séances signalées) ;
3. donne un motif propre ou un motif commun, repris pour les agents sans motif propre ;
4. vérifie la page de confirmation, puis enregistre.

Rien n'est prérempli en valeur. Pour P3, le type cible se corrige dans la grille. Il n'y a pas
d'ajustement global : chaque séance P4 retenue devient sa propre ligne d'enseignement prévue
(cursus, intitulé, date, heures, type d'heure, contexte `contexte_defaut`, réalisé
`realise_defaut`), dont l'eqTD est calculé par le barème comme toute autre ligne. Chaque agent reçoit son propre arbitrage, avec ses
aides figées et la mention du lot (règle, nombre d'agents, motif commun), et son propre sceau. Un
agent validé, un repère déjà appliqué au préremplissage ou un agent arbitré entre l'affichage et
l'envoi est refusé sans empêcher les autres. Une exclusion (P5) se décide sur la page de
l'agent.

Tout se reprend : un agent qui a déjà un arbitrage pour la règle peut être coché de nouveau. La
nouvelle décision annule l'ancienne, avec son motif, puis s'enregistre ; les deux restent au
registre et la confirmation indique ce qui est remplacé.

**Excel.** « Exporter vers Excel » produit le classeur de la grille : une ligne par agent, avec le
numéro du repère, l'agent, le repère, l'état au préremplissage, les arbitrages en vigueur, puis
les colonnes à remplir : Arbitrer (oui / non), Valeur, Type cible, Lignes (références
séparées par des virgules), Motif. « Importer depuis Excel » relit le classeur rempli, déposé
(xlsx, xls, ods, csv) ou collé depuis le tableur. Les colonnes sont reconnues dans n'importe quel
ordre, en français ou en anglais ; l'agent est reconnu à son numéro de repère, ou à défaut à son
nom ; seule la première feuille est lue et les lignes vides sont ignorées. Un repère inconnu ou
une référence de ligne étrangère est rapporté avec son numéro de ligne. L'import ne fait que
remplir la grille : le validateur la relit, puis passe par la vérification et la confirmation
habituelles.

### Conservation des preuves

Chaque arbitrage a un dossier (`arbitration.php`, bouton « Dossier » du registre et de la page de
l'agent), lu par le validateur et par la direction (`mod/ose:verify` ou `mod/ose:viewall`). La
direction lit le registre, sans pouvoir annuler, depuis le bouton « Arbitrages manuels » des
tableaux de bord.

- **Sceau.** À l'enregistrement, le contenu de l'arbitrage (type, identifiant, rubrique, données,
  eqTD, circuit, motif, modèle, date, aides figées) est scellé par une empreinte SHA-256 chaînée
  à celle de l'arbitrage précédent de la campagne. Le registre, la page de l'agent et le dossier
  affichent l'intégrité : « Intact », « Altéré » (le contenu ou la chaîne a été modifié hors du
  module) ou « Non scellé » (arbitrage antérieur à la version 0.18.0). Depuis la version 0.22.0
  (sceau de version 2, colonne `sealversion`), l'auteur, l'agent et les lignes visées font partie
  du contenu scellé ; une restauration rescelle la chaîne de la campagne restaurée. Une annulation
  ne touche pas au contenu scellé de l'arbitrage : elle reçoit son propre sceau (`revokeseal`,
  qui couvre l'auteur, la date et le motif de l'annulation), si bien qu'un motif d'annulation
  réécrit en base se voit.
- **Unicité.** Un agent n'a qu'un eqTD de congé en vigueur : le précédent s'annule d'abord (ou
  se remplace depuis l'arbitrage par règle P1). Une annulation ne se rejoue pas ; un formulaire
  d'arbitrage envoyé deux fois n'enregistre qu'un arbitrage, pièces jointes comprises.
- **Pièces justificatives.** Jusqu'à dix fichiers (PDF, images, bureautique, courriels) se
  joignent à l'arbitrage, puis s'ajoutent depuis le dossier tant que la campagne n'est pas
  clôturée. Une pièce ne se retire ni ne se remplace : un fichier de même nom est renommé. Chaque
  pièce garde son empreinte SHA-256, son auteur, sa date et ce qu'elle prouve ; les pièces d'un
  arbitrage sont chaînées entre elles et à son sceau. Une pièce dont le fichier a changé ou
  disparu est signalée « Altéré » ou « Fichier introuvable ».
- **Dossier de preuve.** « Télécharger le dossier de preuve » produit une archive zip :
  `recapitulatif.html` (lisible sans Moodle), `manifeste.json` (contenu scellé, sceau, sceau
  précédent, empreintes des pièces, pour une vérification indépendante) et `pieces/`. Le
  téléchargement est inscrit au journal de la campagne.

Les fichiers sont servis par Moodle (zone `arbitration` du module, contrôle de capacité à chaque
lecture). L'ajout de pièces déclenche l'événement `arbitration_evidence_added`.

### Sauvegarde et confidentialité de la vérification

Avec les données utilisateur, la sauvegarde emporte les lignes en vérification, les décisions,
les demandes de confirmation, les arbitrages (avec leurs aides figées, leur sceau et leurs
pièces justificatives) et l'état de vérification des agents, reliés entre eux dans la copie.
L'export des données personnelles d'un agent comprend ses lignes en vérification, les décisions
et arbitrages qui le concernent, leurs pièces justificatives et les demandes qu'il a reçues ;
leur effacement les supprime, pièces comprises. Le validateur est dissocié de ce qu'il a décidé
ou joint chez un autre.

## 13. Bilan de paiement

Le bilan se calcule sur le seul jeu « validé » (lignes validées, hors lignes exclues, en
attente, incomplètes ou refusées) et s'enregistre avec les autres résultats (`ose_result`,
jeu validé, réalisé) à chaque recalcul d'un agent validé.

Colonnes de base, déduites des circuits de validation :

| Colonne | Contenu |
|---|---|
| `sous_plafond` | Circuits au rôle « compte dans le service », hors congés et TC été |
| `congspe` | Circuit `circuit_conge`, plus l'eqTD de congé fixé par arbitrage (P1) |
| `tcete` | Circuit `circuit_tc_ete` |
| `derogatoires` | Circuits au rôle « dérogatoire payé » |
| `nonverif` | Circuits au rôle « affiché pour information » (CHELS, RAPC, NonVerif) : affichés, jamais payés |
| `eqtd_circuit_<circuit>` | Une colonne par circuit dérogatoire ou pour information |
| `retenu` | Total des lignes retenues |

La formule de paiement n'est pas dans le code : c'est la section « Paiement » du paramétrage,
une suite d'indicateurs nommés évalués dans l'ordre de leurs dépendances par l'interpréteur du
§ 5, avec banc d'essai et simulation. Chaque indicateur peut porter un rôle (service, plafond,
TC été payé, solde, HC, dérogatoires, HC dérogatoires, total à payer), utilisé par l'OSE
individuel et l'ordre des colonnes ; un rôle n'est tenu que par un indicateur. Jeu livré
2025-2026 :

```text
service_du          = obligation_service
plafond_hc_paiement = plafond_hc
tc_ete_paye         = MIN(tcete; plafond_tc_ete)
sous_plafond_paye   = sous_plafond + MAX(tcete - plafond_tc_ete; 0)
solde               = sous_plafond_paye + congspe - service_du
hc                  = MIN(MAX(solde; 0); plafond_hc_paiement)
h_derog             = derogatoires + tc_ete_paye
hc_derog            = MAX(h_derog + MIN(solde; 0); 0)
heqtd_a_payer       = hc + hc_derog
```

Ajouter un circuit ou un indicateur ajoute sa colonne au bilan et à l'export, sans
développement. La page `bilan.php` (modèle de liste) filtre par département, statut et nom ;
chaque agent a sa page de détail (`bilan_agent.php`, PDF par `bilan_pdf`). Le comparatif avec la
campagne précédente (`previousid`, sinon la dernière campagne antérieure de l'instance ; agents
appariés par compte puis par identifiant RH) donne l'écart par colonne et le badge « à
regarder » au-delà de `seuil_ecart_bilan` (30 eqTD) ; un filtre ne garde que ces agents.

L'export xlsx compte huit feuilles : Bilan, Bilan heures par agent, Détail heures, Heures par
catégorie, Arbitrages manuels, Lignes en attente, Comparatif, Hors établissement.

## 14. OSE individuels

`individual.php` : identité, indicateurs en cartes, « Du réalisé au paiement » (barre empilée
`core\chart_bar` doublée de son tableau, détail du calcul), répartitions par nature d'activité,
type d'heure, mois et module, lignes retenues avec statut lisible et « compté dans le
paiement », déclarations non comptées avec leur motif (table `motifs_non_comptes`) et le
commentaire du validateur, arbitrages, thèses et jurys des deux dernières années, formations
suivies et obligatoires (liste `formations_obligatoires`), expertises, publications (HAL par
DOI, sinon titre de similarité ≥ `seuil_similarite_titre`, sur `annees_publications` ans ;
publications HAL non déclarées proposées), tableau CNECA et réclamations. Les tableaux sont dans
un conteneur `table-responsive`. Le PDF (`?format=pdf`, classe `mod_ose\pdf\ose_pdf`) imprime
les mêmes blocs ; un test compare ses chiffres à ceux de la page.

La mise à disposition (`individual_publish.php`) d'un département ou de l'établissement est
confiée à la tâche ad hoc `publish_individuals` : la page suit son avancement (table
`ose_publish_run`), et une mise à disposition interrompue par une panne reprend où elle s'était
arrêtée, sans renvoyer de notification à un agent déjà prévenu.

Logo et mentions des PDF : Administration du site › Plugins › Modules d'activité › OSE
(`mod_ose/pdflogo`, zone de fichiers ; `mod_ose/pdfmentions`).

### Extrait annuel HTML

« Télécharger l'extrait annuel (HTML) » (`individual.php?format=html`, mêmes droits que la
page) produit un fichier HTML unique et autonome, à l'en-tête de l'établissement, que l'agent
garde et rouvre sans connexion : tuiles, du réalisé au paiement, tableau CNECA, bilan
recherche, formation et expertise, thèses et jurys, publications, formations, répartitions,
lignes retenues (blocs repliables), déclarations non comptées, arbitrages, rappel du tableau
CNECA de l'année précédente. Les chiffres sont ceux de l'OSE individuel (`individual_view`), que
la page et le PDF lisent aussi. Tout est intégré au fichier (classe
`mod_ose\local\output\annual_extract`, gabarit `mod_ose/annual_extract`, feuille de style et
script de `extract/`) : logo en data URI, graphiques SVG dessinés par le serveur
(`svg_chart`, valeur au survol, chacun doublé de son tableau), aucune ressource extérieure.
Sans JavaScript tout se lit ; le script ajoute « Imprimer ou enregistrer en PDF » et « Copier le
tableau pour Word ».

Le tableau CNECA y figure aussi en image conforme (`cneca_svg`), sur le modèle du PDF : logo,
titre, nom et département, date d'édition, tableau, mention de conformité, code de
vérification, mentions de l'établissement, sous un double filigrane : le logo de l'école, grand
et pâle au centre, et le texte « nom de l'établissement · CONFORME OSE » en travers. Le logo du
filigrane est un réglage à part (`mod_ose/watermarklogo`, zone `watermarklogo`) : le logo de
l'école seul, sans le bloc « République française » du logo officiel ; sans lui, le filigrane
n'est que du texte, jamais le logo d'en-tête.
Le logo en filigrane est réservé à cette image : les autres pages de l'extrait n'en portent pas.
Une fois l'OSE mis à disposition, l'image porte une édition conforme (`ose_cneca_edition`)
: celle dont l'empreinte correspond aux chiffres, créée au premier extrait sinon, une seule par
version des chiffres ; avant, elle est filigranée « APERÇU » et sans code. L'image se télécharge
en SVG sans script ; le script ajoute sa copie (PNG, pour la coller dans un rapport) et son
téléchargement en JPEG, convertis par le navigateur sans rien redessiner.

Réglages (Administration du site › Plugins › Modules d'activité › OSE) : `mod_ose/institution`
(nom de l'établissement, à côté du logo, dans le filigrane et comme texte de remplacement) et
`mod_ose/extractlogo` (zone `extractlogo` du contexte système : PNG, JPEG, GIF, WebP ou SVG,
1 Mo au plus) ; sans logo propre à l'extrait, celui des PDF est repris.

Mise à disposition (`individual_publish.php`, `mod/ose:verify`, campagne validée ou clôturée) :
une mise à disposition par agent et par version des chiffres (`ose_individual`, empreinte) ;
l'agent reçoit le courriel « OSE individuel » et chaque responsable de son département une
copie (textes dans « Courriels »), avec le résumé « X eqTD retenues pour une obligation de Y,
soit Z heqTD à payer » et la fin du délai d'appel (`delai_appel_jours`, 60 jours ; à défaut,
l'ancienne variable `delai_reclamation_mois`).
L'agent ne lit son OSE qu'une fois mis à disposition ; le validateur, `mod/ose:viewall` et le
responsable de son département le lisent toujours (événement « consulté par un tiers »).

### Appels et OSE définitif

L'OSE individuel mis à disposition est le fichier définitif. Sa mise à disposition ouvre un
**délai d'appel**, réglé par le gestionnaire dans le paramétrage (`delai_appel_jours`, 60 jours
dans le jeu 2025-2026 ; `0` rend l'OSE définitif dès sa mise à disposition).

- **Pendant le délai** : l'agent fait appel (`claim.php`), une fois par mise à disposition ; un
  fil de messages ; le validateur peut y répondre.
- **Décision du gestionnaire** (`mod/ose:manageappeals`, donnée à l'installation à ceux qui ont
  `mod/ose:managecampaign`) : accepter rouvre la vérification de l'agent (réouverture tracée,
  avec la réponse pour motif) ; la nouvelle mise à disposition ouvre un nouveau délai. Rejeter
  clôt l'appel.
- **Page « Appels »** (`claims.php`, entrée de la barre) : compteurs (en délai, appel en cours,
  appel accepté à remettre à disposition, définitif), délai de chaque agent avec les jours
  restants, appels déposés (déposant, décision, auteur). Le gestionnaire y **dépose un appel pour
  le compte d'un agent** (reçu par courrier ou courriel, enregistré avec lui pour déposant) et
  **prolonge un délai** encore ouvert (`appeal_extend.php`, nouvelle date et motif).
- **Au-delà du délai, aucun retour possible** : sans appel en cours ni appel accepté en attente,
  l'OSE est définitif. Plus d'appel ni de prolongation ; la vérification de l'agent ne se rouvre
  plus, sa déclaration non plus ; une nouvelle mise à disposition l'ignore, même si les chiffres
  ont changé. L'agent voit « Définitif » sur son OSE.
- **Clôture de la campagne** : refusée tant qu'un délai court, qu'un appel attend sa décision ou
  qu'un OSE rouvert n'a pas été remis à disposition.
- **Trace** : journal `appeal_opened`, `appeal_decided`, `appeal_extended` ; événements « Appel
  déposé » et « Appel décidé ».

## 15. Tableau CNECA

Pour les statuts de `statuts_cneca` (EC). Colonnes et lignes sont la section « Tableau CNECA »
du paramétrage : chaque élément a un axe (ligne, colonne, sous-total) et une condition ; une
ligne retenue va dans la première ligne et la première colonne dont la condition est vraie,
sinon en « Non classé » (masquée si nulle) et dans la colonne `cneca_colonne_defaut`. Cellule
= somme des eqTD validés, non vérifiées comprises, congés exclus. Le jeu livré ventile les cours
par type d'heure (`cneca_types_*`), le niveau par cursus (`cneca_cursus_*`), la FC rémunérée par
circuit (`cneca_circuits_fc`), l'encadrement par type (`cneca_enc_*`) ; « Accompagnement de
visites » n'a pas de condition : il se remplit par correction.

`cneca.php` : tableau, rappel de l'année précédente, éditions, aperçu PDF, version imprimable ;
pour le validateur, ventilation ligne à ligne et correction (`cneca_fix.php`, motif obligatoire,
journalisée, la correction précédente annulée). « Éditer le tableau conforme » produit le PDF
(`cneca_pdf` : logo, titre, nom et département, date, mention de conformité, filigrane, « – »
pour zéro, une décimale) avec un code de vérification aléatoire (128 bits) enregistré avec
l'empreinte des chiffres ; le PDF est conservé (zone `cneca`). La page publique
`cneca_check.php?code=…`, sans compte, ne montre que le nom, la campagne, la date d'édition et
« Conforme » ou « Modifié depuis l'édition » ; un code inconnu ne révèle rien.

L'image PNG du tableau demande l'extension PHP Imagick ; sans elle, la page le dit et propose
le PDF et la version imprimable.

Un tableau certifié ne s'édite qu'une fois la campagne validée, par un bouton (POST) : la version
imprimable affichée par un lien n'édite rien. Le tableau ne porte que sur les agents validés.

## 16. Tableaux de bord

`dashboard.php`, quatre onglets ; la bascule eqTD / % et le département sont des paramètres
d'URL ; chaque graphique est doublé de son tableau, chaque tableau s'exporte par l'API
dataformat. Chaque tableau se pagine séparément.

Tableaux de bord, bilan, son export et tableau CNECA ne portent que sur les agents validés ; un
avertissement donne le nombre d'agents écartés. La campagne ne passe à « validée » qu'une fois
tous ses agents validés. Si des résultats ont été calculés avec une version antérieure du
paramétrage, un avertissement le dit et mène au recalcul. Les colonnes d'eqTD de l'onglet
Avancement lisent l'indicateur désigné par `indicateur_total_realise` (total réalisé) ; la
synthèse du prévisionnel s'ouvre depuis le tableau de bord.

- Avancement : déclarations publiées, soumises, vérifiées et validées par département,
  filtrables par statut d'agent, comparées à la campagne précédente.
- Par département (direction ; un responsable de département voit les siens) : enseignants,
  heures retenues, obligation, heures à payer ; charge par type (sous plafond, congés, non
  vérifiées, formation continue `circuit_fc`, TC été, surcharge RH `circuit_surcharge`, autres
  dérogatoires) et par nature d'activité.
- Direction générale : synthèse par département, charge moyenne par enseignant-chercheur,
  formations obligatoires réalisées, thèses dirigées.
- Direction de la recherche : publications déclarées, absentes de HAL, HAL non déclarées,
  production par année, place dans les auteurs, expertises.

La charge par type et par nature de chaque agent est enregistrée avec son bilan (résultats
`dash:charge:<type>` et `dash:nature:<nature>` du jeu validé) : l'onglet « Par département » la
relit sans refaire le calcul de chaque agent (300 agents : 0,06 s au lieu de 11,7 s). Un agent
dont le bilan a été calculé avant 0.12.0 est calculé à l'affichage, comme avant, jusqu'au
prochain recalcul de la campagne (page « Recalcul »).

## 17. Exports et API

`exports.php` (`mod/ose:export`) : bilan de paiement (xlsx), extrait CNECA (xlsx, une ligne par
agent et par cellule non nulle), archive des tableaux CNECA conformes (zip) et extraits
annuels HTML des enseignants-chercheurs (zip : un extrait par agent des statuts de
`statuts_cneca` dont la vérification est validée), pour un département ou l'établissement. Chaque export est un fichier horodaté et numéroté de la zone
`export`, avec son auteur ; il n'est jamais écrasé. Au-delà de `seuil_export_differe` agents
(100), il est préparé par la tâche ad hoc `generate_export`. Les fichiers sont écrits en flux
(OpenSpout), un agent à la fois : l'export de 300 agents prend environ 8 Mo de mémoire. Le
téléchargement passe par `ose_pluginfile`, qui vérifie la capacité.

Un export encore en attente ou en cours au-delà de `mod_ose/exporttimeout` minutes (réglage du
site) est déclaré échoué ; il se relance d'un bouton. La tâche planifiée `purge_exports` supprime,
avec leur fichier, les exports prêts ou échoués plus anciens que `mod_ose/exportretentiondays`
jours (0 : tout conserver) ; les éditions CNECA et leurs codes de vérification sont gardées.
L'archive des tableaux CNECA reprend une édition existante quand les chiffres de l'agent n'ont
pas changé, au lieu d'en créer une nouvelle.

Événements : `bilan_exported`, `individual_published`, `individual_viewed`, `cneca_issued`,
`claim_opened`, `claim_decided`.

### Sauvegarde et confidentialité des sorties

Avec les données utilisateur, la sauvegarde emporte les OSE mis à disposition, les
réclamations et leurs fils, les tableaux CNECA édités (PDF et codes, qui restent vérifiables)
et les corrections de ventilation ; les exports, refaits à la demande, ne suivent pas.
L'export des données personnelles d'un agent comprend ces éléments ; leur effacement les
supprime avec les PDF édités. L'auteur d'un export est dissocié ; effacer tout le contexte
supprime aussi les exports.

## 18. Référentiels d'activités

Quatre référentiels tenus dans le module alimentent le préremplissage par le même chemin que
les autres sources (lot, contrôle, acceptation) ; aucun n'écrit dans une déclaration.

### Types de formation

Section « Types de formation » du paramétrage de la campagne, une ligne par type :
identifiant, libellé, décompte et preuve.

| Décompte | Effet |
|---|---|
| `info` — pour information | La formation est déclarée et lue, sans eqTD. |
| `mandatory` — formation obligatoire | Le type est attendu dans l'OSE individuel et le tableau de bord de la direction ; il remplace la liste `formations_obligatoires`, gardée en repli tant que la section est vide. |

| Preuve | Qui la verse |
|---|---|
| `agent` | L'agent joint la pièce à sa ligne (zone de fichiers `proof`, cinq fichiers au plus). Sans pièce, la ligne porte le badge « preuve manquante », visible du validateur. |
| `depositor` | Le déposant désigné de la source attendue S13 « Attestations de formation » (agent, type, date, heures, attestations jointes au lot). Chaque ligne acceptée devient une ligne préremplie de « Formations suivies », preuve réputée versée. |
| `none` | Aucune preuve demandée. |

Le champ « formation » de la rubrique propose les libellés des types ; un libellé ou un
identifiant contenu dans le texte saisi suffit à reconnaître le type. Aucune formation ne
donne d'eqTD. Le jeu 2025-2026 livre quatre types (pédagogie et transitions écologiques
obligatoires, sécurité et autre pour information).

### Missions

`missions.php` (`mod/ose:managecampaign`) : catalogue des missions de la campagne (libellé, eqTD
par défaut, description) et affectations missions × agents (eqTD accordés, commentaire). La
reprise de la campagne précédente copie le catalogue et les affectations des agents retrouvés
(par leur identité) et compte celles qui sont perdues. « Verser au préremplissage » lance le
connecteur interne `missions` (type C5) : un lot avec une ligne par affectation, attribuée à
l'agent sans rapprochement de nom, fusionnée dans la rubrique Missions avec les dépôts S10, qui
restent possibles.

Une mission tenue à plusieurs se partage par **quotes-parts** (pourcentage par titulaire, 100 %
par défaut, entre 0 exclu et 100). Les eqTD et les points RIPEC C2 accordés sont la quote-part de
ceux de la mission, sauf valeur saisie pour l'affectation ; la ligne préremplie porte la
quote-part dans son commentaire. Le catalogue affiche la somme des quotes-parts de chaque mission
et la signale au-delà de 100 %, sans la bloquer.

Deux missions ne peuvent pas porter le même libellé (casse, accents et espaces ignorés), et une
mission déjà citée par des lignes de déclaration ne se renomme pas : on en crée une nouvelle.
Changer le justificatif exigé remet en file de vérification les agents qui ont une ligne de cette
mission. Chaque écriture du catalogue et des affectations déclenche l'événement
`referential_changed`.

**Justificatif.** Chaque mission du catalogue dit ce que l'agent doit verser avant que sa ligne
puisse être validée (« Justificatif exigé ») : rien, la lettre de mission (fichier), une
description de l'activité réalisée (texte), ou l'une ou l'autre. La ligne de mission est
rapprochée du catalogue par son libellé, sans tenir compte de la casse. Tant que le justificatif
manque, la ligne porte le badge « Preuve manquante » dans la déclaration de l'agent et sur la page
de l'agent du validateur ; elle n'est jamais validée d'office, et le validateur ne peut pas la
valider, seule ou par un groupe : il peut verser le justificatif lui-même depuis le détail de la
ligne, la refuser ou demander une confirmation à l'agent. Le justificatif se verse depuis
« Détails » de la ligne ; la validation d'office est rejouée aussitôt. Une mission traitée sur la
base de l'initiale exige le même justificatif. L'agent voit le nombre de justificatifs manquants
sur sa page d'arrivée, dans « Reste à faire » et à la soumission. La validation en lot écarte les
missions sans justificatif et valide les autres.

Le justificatif ne se modifie plus une fois la ligne ou l'agent validés, ni sur une campagne
clôturée. Chaque changement est inscrit à l'historique de la ligne (ancienne et nouvelle
description, noms des fichiers) avec l'événement `line_proof_saved` ; deux envois simultanés sont
départagés par un contrôle de version. Supprimer une ligne supprime ses fichiers de preuve. Le
responsable de département ne voit la preuve que s'il peut l'ouvrir. La description de
l'activité est lue par le validateur avec la ligne, et suit la ligne dans la sauvegarde et dans
l'export des données personnelles.

**RIPEC C2.** Une mission porte aussi des points RIPEC C2 et un groupe (G1, G2, G3 dans le jeu
livré). Les points d'un agent sont convertis en euros :

- valeur du point : une enveloppe annuelle (`ripec_c2_enveloppe`, en euros) est répartie au
  prorata des points, soit enveloppe ÷ total des points de la campagne ; sans enveloppe (0), la
  valeur fixe `ripec_c2_valeur_point` s'applique ;
- plafond : la table `ripec_c2_groupes` donne un plafond en euros par groupe (G1 18 000 €,
  G2 12 000 €, G3 6 000 €) ; un agent qui a des missions de plusieurs groupes a le plafond le
  plus élevé d'entre eux (une mission G3 et une G2 : 12 000 €). Son montant est ramené à ce
  plafond ;
- avec une enveloppe, ce que les plafonds retiennent est réparti entre les agents qui restent sous
  le leur, au prorata de leurs points, et ainsi de suite jusqu'à épuiser l'enveloppe ; si tout le
  monde est au plafond, le reliquat non réparti est affiché.

La section « RIPEC C2 » de la page des missions rappelle l'enveloppe, la valeur du point, le
montant réparti et le reliquat, puis donne par agent ses points par groupe, le montant avant
plafond, le plafond qui s'applique (et s'il a joué) et le montant retenu ; le validateur voit les
plafonnements en tête de la page de l'agent. Une mission sans groupe, ou d'un groupe absent de la
table, ne donne pas de plafond et est signalée. L'export RH (csv, xlsx, ods… par l'API
dataformat) donne une ligne par affectation : matricule, agent, mission, groupe, quote-part,
points, valeur du point, montant de l'affectation (montant de l'agent au prorata de ses points),
total de points, plafond et montant de l'agent, remarques. Les points C2 n'entrent ni dans le
service ni dans le bilan de paiement des heures. L'enveloppe du jeu 2025-2026 vaut 0 (à saisir)
et la valeur fixe du point 100 €, marquées « [À CONFIRMER] ».

### Référents de stage et thèses

Les connecteurs `stage` (type C3) et `these` (type C4) lisent les tables de StageCompagnon
(`mod_stage`) et de ThesisManager (`mod_these`) en lecture seule, sans appel ni écriture dans ces
modules. Les tables ne sont lues que si le module est installé
(`core_component::get_component_directory`) ; sinon le connecteur indique « module absent ».
Leurs réglages par campagne se font dans `connector_options.php`.

- **Stage** : activités « Gestion des stages » à lire (une par promotion) ; type d'encadrement
  donné par la variable `referent_type_encadrement` (« Enseignant référent »).
- **Thèses** : activités « Gestion des thèses » à lire ; état minimal du dossier (70, 80, 90 ou
  100 ; 90, soutenance programmée, par défaut) ; seules les soutenances datées entre le début et
  la fin de la campagne sont retenues, jamais un dossier annulé. Rôles : directeur (directeur du
  dossier ou du jury), président, membre, avec les variables `these_role_director`,
  `these_role_president`, `these_role_members`. Les membres sans compte Moodle sont ignorés et
  comptés ; le titre d'un dossier confidentiel n'est pas copié.

« Synchroniser maintenant », depuis la page des connecteurs, n'est proposé qu'une fois une activité choisie ; il est déclenché par le gestionnaire
(aucune tâche planifiée). Il relit les activités choisies, enregistre un instantané daté
(`ose_referent` : étudiants ↔ enseignants référents ; `ose_thesis_role` : rôles de thèse) et crée
un lot d'une ligne d'encadrement par couple ou par rôle, attribuée à l'agent dont le compte est
l'enseignant ; un enseignant sans fiche d'agent est signalé par l'anomalie
`sourceanomaly:noagentrecord`. Rejouée sans changement, la synchronisation ne crée ni lot ni
instantané. Événements : `referents_snapshot_saved`, `theses_snapshot_saved`.

### Tableaux partagés

Les derniers instantanés se consultent sur la page
`/mod/ose/activity_tables.php?id=<cmid>&table=referents|theses` (filtres en GET, téléchargement
par l'API dataformat). Sans `mod/ose:viewall`, un enseignant n'y voit que ses propres lignes.
Les autres modules les lisent :

- API PHP `\mod_ose\api\activity_tables` : `referents_of_student()`, `students_of_teacher()`,
  `thesis_roles_of_teacher()`, `rows()`, pour une campagne donnée ou la dernière
  (`latest_campaignid()`) ;
- services web `mod_ose_get_referents` et `mod_ose_get_thesis_roles`, ouverts à
  `mod/ose:viewall` ou à l'enseignant pour ses propres lignes, refusés à tout autre.

### Sauvegarde et confidentialité des référentiels d'activités

Avec les données utilisateur, la sauvegarde emporte le catalogue des missions et leurs
affectations (quotes-parts et points RIPEC C2 compris), les instantanés des référents et des thèses et les preuves jointes aux lignes ;
les types de formation suivent avec le paramétrage. L'export des données personnelles d'un
agent comprend ses affectations, ses lignes d'instantané et ses preuves ; leur effacement les
supprime, et l'auteur d'une modification est dissocié.

## 19. Tests de charge et de design

Trois scripts, à lancer sur un site de développement (jamais en production), vérifient le module
avec un volume réaliste et repèrent les pages lentes, les incohérences de données et les défauts
de présentation. Ils ne font pas partie des suites PHPUnit et Behat.

**1. Jeu de charge** (`tests/load/generate.php`, mode développeur exigé) : un cours `OSELOAD`,
300 agents dans 10 départements, 200 lignes d'enseignement par agent (une sur dix corrigée par
l'agent, une sur vingt non réalisée, valeurs de liste lues dans le paramétrage), un lot S8
accepté, une mission par agent (missions partagées à 50/50), 600 référents et 600 rôles de thèse ;
recalcul, dépôt des déclarations (sauf une sur quinze), vérification, validation des deux tiers
des agents (tous avec `--state=validee`, et OSE individuels mis à disposition). Comptes
`oseload_manager`, `oseload_validator`, `oseload_agent1` à `3`.

```bash
php mod/ose/tests/load/generate.php --agents=300 --lines=200 --reset
```

**2. Invariants** (`tests/load/check.php --campaignid=N`), code de sortie non nul au moindre
écart : lignes sans eqTD, d'un agent inconnu ou en double ; valeurs hors des listes du
paramétrage ; déclaration déposée sans suivi de vérification, lignes de vérification orphelines
ou en double ; agent validé sans bilan ; colonnes du bilan dont la somme diffère du retenu ;
lignes retenues ≠ retenu du bilan ; charges du tableau de bord ≠ lignes retenues ; missions
attribuées au-delà de 100 % ; RIPEC C2 (points par groupe, montant sous le plafond, enveloppe = réparti + reliquat) ; instantanés rattachés au mauvais agent. Il
signale aussi, sans erreur, les OSE individuels à remettre à disposition.

**3. Parcours des pages** (`tests/load/audit.js`, Node et Playwright, axe-core en option) : pour
chaque compte, parcours en largeur des liens du module depuis l'accueil et l'administration
(deux adresses par forme d'URL), puis pour chaque page :

- temps serveur, requêtes en lecture et en écriture, mémoire (pied de page de performance de
  Moodle, `$CFG->perfdebug = 15`), erreurs PHP, messages de débogage, exceptions, erreurs
  JavaScript, ressources en échec ; un refus d'accès à un point d'entrée est attendu pour un
  rôle sans droit, un refus atteint par un lien est signalé avec la page qui le propose ;
- design, sur un bureau (1366 px) et un téléphone (390 px) : débordement horizontal avec
  l'élément en cause, tableaux plus larges que l'écran, cibles tactiles de moins de 24 px,
  règles WCAG 2.1 A et AA d'axe-core sur la zone principale (contrastes, libellés, zones
  défilantes au clavier…).

```bash
node mod/ose/tests/load/audit.js --base=http://localhost:8000 --cmid=N \
    --users=oseload_manager,oseload_validator,oseload_agent1 --password=... --axe --out=audit
```

Seuils : `--slow=1000` (ms serveur), `--queries=300` (lectures). Rapport `audit.md` (une ligne par
page et ses remarques) et `audit.json`.

Mesures de la version 0.12.0 (PHP 8.3, PostgreSQL 16, serveur intégré de PHP, 300 agents,
60 300 lignes, 275 pages parcourues pour trois rôles) : aucune page au-delà d'une seconde (médiane
225 ms, 95 % sous 450 ms, au plus 843 ms pour l'accueil du gestionnaire), au plus 109 requêtes par
page, aucune règle WCAG en échec. Avant les corrections de cette version : tableau de bord par
département 11,7 s, prévisionnel 1,4 s, onglets direction et recherche près de 890 requêtes, page
de l'agent chez le validateur 655 requêtes. Recalcul complet de la campagne : 3 min environ (tâche
ad hoc). MariaDB n'a pas été mesuré.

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
| `tests/navigation_test.php` | Barre de navigation par rôle et par responsabilité, page courante mise en évidence ; frise des états ; filtres de liste ; boutons d'action et badges |
| `tests/backup_restore_test.php` | Sauvegarde et restauration d'une instance à deux campagnes, avec et sans données utilisateur, référentiels, dépôts, propositions, réattributions, règles de classement, préremplissage, publications, instantanés, historique des lignes, états des déclarations et vérification (lignes, décisions, demandes, arbitrages), sorties (OSE mis à disposition, réclamations, tableaux CNECA édités) et référentiels d'activités (missions et justificatif exigé, affectations, instantanés des référents et des thèses, preuves, description de l'activité d'une mission) compris ; suppression de l'instance ; version figée du paramétrage conservée, reprise de la dernière version pour une sauvegarde antérieure |
| `tests/privacy_provider_test.php` | Contextes et utilisateurs ; export ; suppression d'un agent, d'un gestionnaire, de tous ; fiche d'agent exportée puis effacée ; dépôts d'un déposant ; auteur d'une règle de classement ; réattributions d'un agent et de leur auteur ; propositions et réponses d'un agent exportées puis dissociées ; déclaration, historique des lignes et résultats d'un agent exportés puis effacés ; vérification d'un agent exportée puis effacée, validateur dissocié ; sorties d'un agent exportées puis effacées avec les PDF édités, auteur d'un export dissocié ; tableaux CNECA exportés ; noms non rapprochés effacés |
| `tests/name_matcher_test.php` | Normalisation ; accents, noms composés, particules, ordre inversé, civilités ; nom d'usage court ; nom de famille seul, ambigu ou non ; alias ; co-intervention ; file et propositions ; décision du gestionnaire ; reprise des alias |
| `tests/calc_interpreter_test.php` | Interpréteur sans règle métier : priorités, virgule décimale, fonctions, tables et défaut, agrégats filtrés et listes ; erreurs non bloquantes (valeurs manquantes, clé absente, division par zéro) et leur position ; trace ; analyse statique (identifiants, types, listes, attributs, agrégats interdits) ; ordre de calcul et référence circulaire ; tentatives d'injection ; profondeur, longueur et nombre d'étapes bornés ; décimaux exacts identiques par entiers et par BCMath ; affichage |
| `tests/calc_preset_test.php` | Jeu livré 2025-2026 contre `tests/fixtures/calc_2025_2026.json` : eqTD de chaque ligne type (CM, TD, TC, asynchrone, NP, déplacement, réunions, encadrement, coordination, innovation et son plafond), obligation de service et plafond d'heures complémentaires à temps plein et à 80 % avec entrée au 1er janvier, indicateurs de synthèse ; par entiers et par BCMath ; changer une formule et une table change les résultats sans toucher au code ; agent en congé dont le congé comble le service : heures dérogatoires gardées |
| `tests/calc_runtime_test.php` | Résultats enregistrés au dix-millième et relus à l'identique, trois jeux séparés ; recalcul à l'enregistrement d'une ligne ; recalcul complet appliqué seul avant la déclaration, en attente de confirmation ensuite, écarté, repris après une panne ; rapport ; tâche ad hoc ; 300 agents et 60 000 lignes dans la mémoire par défaut ; recalcul refusé sur une campagne clôturée ; résultats d'un agent dont une ligne a été sautée non réécrits ; OSE mis à disposition comptés au rapport ; barème figé à la validation : recalcul limité au jeu déclaré, jeu validé gardé sur la version figée, gel levé par un retour en vérification sans OSE mis à disposition et maintenu après |
| `tests/formula_evaluator_test.php` | Opérateurs, fonctions et tables ; chaque erreur de formule et son message ; validation ; détail du calcul ; aucun code exécuté |
| `tests/config_test.php` | Jeu livré et fixture valides ; formule invalide et référence circulaire refusées avec un message précis ; export JSON puis import identiques ; versions ; enregistrement concurrent refusé ; motif exigé à partir de la déclaration ; campagne clôturée ; brouillon ; reprise ; synthèse et simulation ; chargement du jeu livré résumé avant confirmation ; paramétrage recopié invalide gardé en brouillon ; variables `rubrique_*`, `champ_*`, `circuit_*`, `indicateur_*`, `contexte_*`, `realise_*` et `tc_ete_type` qui ne désignent rien refusées |
| `tests/referential_test.php` | Phrases du référentiel : valeurs par défaut ; valeur lue dans la variable ou la ligne de table du libellé, à défaut la ligne `*`, sans copie ; rubrique, liste, valeur, variable et ligne introuvables refusées ; jeu livré cohérent (chaque type d'encadrement a sa phrase et sa valeur) ; export puis import JSON et formulaire sans perte ; import partiel qui ne remplace que ses sections ; regroupement par rubrique et gabarit |
| `tests/agent_test.php` | Dates d'absence lues seulement avec `managehr` ou `verify`, ou par l'agent pour les siennes ; journal sans valeur sensible ; seul le responsable d'un département lit les fiches de ses collègues ; règles de saisie ; filtres, agents sans département, doublons ; reprise ; départements |
| `tests/import_test.php` | Lecture csv et xlsx ; import du SLE et écarts du rapprochement ; SLE aux colonnes dans le désordre, avec accents et lignes vides ; congé saisi à la main conservé ; erreurs ligne par ligne ; correspondance mémorisée ; double confirmation refusée ; liste des enseignants |
| `tests/source_types_test.php` | Pour chacun des treize types : gabarit rempli puis redéposé accepté sans correspondance manuelle, fichier valide, colonne obligatoire manquante, date hors période, nom inconnu, doublon, cellules fusionnées, colonnes dans le désordre ; scission d'une ligne à deux types d'heure ; feuilles multiples ; colonnes d'heures de la formation continue ; rôles d'une thèse |
| `tests/batch_test.php` | Vie d'un lot, remplacement sans suppression ; acceptation et rejet refusés hors de l'état « contrôlé » ; brouillon de grille ; analyse différée rejouable sans doubler les lignes ; nouvelle analyse après rapprochement d'un nom ; un déposant ne lit ni ne télécharge le lot d'un autre, un agent non désigné n'accède à aucun dépôt ; fenêtre de dépôt ; sources attendues ; correspondance de colonnes attachée à la source |
| `tests/notification_test.php` | Ouverture ; rappels jamais envoyés deux fois, y compris après une panne du cron ; plus de rappel une fois le dépôt fait ; acceptation et rejet ; relance manuelle ; modèle personnalisé ; destinataire supprimé ignoré ; une page n'envoie que les courriels qu'elle a mis en file |
| `tests/hp_parser_test.php` | Conversion des durées ; développement des périodes : date simple, numéro de série, plage, plages multiples, plage sur deux années civiles, cellules illisibles ; créneau avec ou sans heure |
| `tests/hp_rules_test.php` | Jeu de règles 2025-2026 sur quarante séances couvrant chaque règle, résultat attendu ligne à ligne ; ordre, cumul, règle « sinon », règle désactivée ; enregistrement, contrôles, déplacement, export et reprise des règles ; fichier d'extraction et lignes non retenues ; contrôles et signalements ; compteurs, simulation sans écriture, reclassement du lot |
| `tests/hal_connector_test.php` | Sur réponses enregistrées, sans appel réseau : attribution des publications, dédoublonnage, publications à vérifier et décisions gardées ; réglages par campagne ; bascule sur le cache ; reprise après une panne sans doublon ; rien d'écrit hors des lots ; tâche planifiée, connecteur non réglé, annuaire ; emploi du temps par le service |
| `tests/prefill_test.php` | Génération complète sur cinq agents fictifs couvrant chaque rubrique, résultat attendu ligne à ligne, propositions P1 à P5, contrôles et synthèse comparée à la campagne précédente ; deux générations donnent les mêmes identifiants ; reprise après une panne au milieu de la génération ; décisions du validateur et mention d'arbitrage ; publication refusée tant qu'un contrôle bloquant reste, puis publiée avec ses envois ; instantané initial qu'aucune API ne modifie ; deux publications simultanées pour le même agent ne créent qu'une initiale et qu'un envoi ; complément après publication sans écraser la copie de travail ; réimport d'une source corrigée : aucune ligne en double, changement en attente, l'agent reprend les valeurs de la source sauf les champs qu'il avait modifiés, ligne retirée de la source signalée sans être supprimée ; propositions P1 et P2 acceptées sans valeur refusées ; changement de source repris une seule fois, avec son événement ; lignes écartées faute de rubrique comptées |
| `tests/record_test.php` | Dossier permanent : rubriques et contrôle d'une entrée ; expertise en cours reprise l'année suivante sans ressaisie, formation gardée sur son année mais comptée comme formation obligatoire, mêmes résultats avec le préchargement ; entrée de la direction non modifiable par l'agent ; entrée de l'agent modifiable jusqu'à sa validation, verrouillée ensuite (modification et suppression refusées, mise à jour par la direction qui reste validée, « tout valider » limité aux entrées en attente de la personne) ; suppression gardée et tracée, rétablissement ; accès de l'agent, de la direction, refus pour un autre agent ; reprise des lignes d'une campagne, une seule fois, sans doublon dans les sorties ; enregistrement concurrent d'une entrée refusé |
| `tests/plan_test.php` | Restrictions des sources saisies par l'enseignant ; un lot par enseignant, aucun ne remplace l'autre, accepté d'office s'il est conforme, anomalie hors des valeurs permises, ligne toujours attribuée au déposant ; prévisionnel amont : préremplissage administratif idempotent, modification rendue à l'origine, ajout, suppression, soumission, refus qui rétablit la proposition, validation ; fin d'année : ligne prévue retrouvée non doublée, ligne non retrouvée préremplie avec ses drapeaux, reprise qui ne double pas le prévisionnel, rien de changé sans prévisionnel validé ; machine d'états ; paramètres du gestionnaire (rubriques, droits, date limite, trois modes de validation, fin d'année, reconduction) ; ligne du prévisionnel modifiée entre l'affichage et l'envoi refusée (modification, suppression, rétablissement, décision) |
| `tests/no_hardcoded_values_test.php` | Aucun libellé, aucun nombre distinctif ni aucune formule du jeu livré dans le code (hors langues, tests et fichier de paramétrage) |
| `tests/lang_test.php` | Chaînes françaises et anglaises : mêmes clés, même ordre, mêmes variables ; chaque état a ses libellés |
| `tests/behat/campaign.feature` | Un gestionnaire crée une campagne, l'ouvre en collecte puis la ramène en préparation ; chaque rôle arrive sur sa page et ne voit que ce qui le concerne |
| `tests/behat/parameters.feature` | Un gestionnaire modifie un coefficient et une formule (une formule fautive est refusée), utilise le banc d'essai, lance la simulation, enregistre ; la version précédente reste consultable ; chargement du jeu livré et import JSON ; un agent voit sa situation et pas le paramétrage |
| `tests/behat/referentials.feature` | Département et affectation d'un agent ; import du SLE et rapprochement ; correspondance des colonnes saisie puis mémorisée ; rapprochement d'un nom et alias ; import sans fichier refusé ; le responsable d'un département lit ses collègues et eux seuls |
| `tests/line_reassigner_test.php` | Proposition d'un responsable confirmée par les deux collègues puis appliquée, réappliquée après un nouveau dépôt identique, annulée sur un lot accepté qui le reste ; décisions directes du gestionnaire, co-intervention, nom non reconnu attribué à deux enseignants ; périmètre du responsable et du déposant, identifiant hors périmètre ignoré, fin de la collecte ; enseignant : ses lignes, celles des collègues par recherche précise, proposition limitée à ce qui le concerne, contestation motivée, arbitrage refusé puis accepté ; collègue sans compte, retrait d'une proposition ; grille : sélecteur de date, oui/non, suggestions, plusieurs noms ; fusion d'une page avec suppression, correction et ajout, renumérotation, vérification à blanc sans file de noms ; recopie de la ligne du dessus (cellules vides seules, ligne du dessus sur la page précédente) ; résumé lisible d'une ligne |
| `tests/behat/grid_reassign.feature` | Un responsable dépose un fichier puis le corrige en ligne : une cellule corrigée, une ligne supprimée, une ligne ajoutée avec un nom inconnu signalé puis corrigé ; un responsable propose de rendre un cours à une collègue, le collègue concerné confirme, le gestionnaire applique puis annule ; un enseignant déclare un cours partagé, le collègue conteste avec un motif, le gestionnaire refuse |
| `tests/behat/deposits.feature` | Un chef de service dépose une source S8, le gestionnaire la rejette avec un motif, le chef redépose, le gestionnaire accepte ; saisie dans la grille en ligne, recopie de la ligne du dessus dans les cellules vides, brouillon puis dépôt ; un agent non désigné n'a pas de page de dépôt ; le gestionnaire ajoute une source attendue, relance un retardataire et personnalise un courriel |
| `tests/behat/connectors.feature` | Page des connecteurs et réglages des publications ; chargement du jeu de règles, dépôt du fichier d'extraction, compteurs, simulation puis application d'une règle, déplacement et désactivation, contrôles, acceptation du lot ; un agent n'atteint pas les connecteurs |
| `tests/behat/prefill.feature` | Un gestionnaire génère le préremplissage (tâche ad hoc), lève un contrôle bloquant en donnant un département à un agent, publie la déclaration d'un agent ; l'agent trouve sa déclaration publiée, un agent non publié rien |
| `tests/declaration_test.php` | Service web `save_line` : commentaire exigé, ligne d'un autre agent, champ verrouillé, rubrique fermée, version périmée refusés ; mode prévisionnel ; ajout et suppression ; soumission bloquée puis faite, accusé unique, rappel ; non déposée, traitement sur l'initiale ; accès de l'agent, du responsable et rubriques confidentielles ; synthèse ; export puis import xlsx sans différence ; 800 lignes dans les limites par défaut de PHP ; rappels J-14, J-7, J-1 et copie aux responsables ; suppression d'une ligne avec ses fichiers de preuve ; direction qui lit les rubriques 10 à 12 ; arbitrages de congé masqués au responsable |
| `tests/behat/declaration.feature` | Un agent corrige une ligne préremplie (commentaire exigé), ajoute une ligne, voit sa soumission bloquée par une ligne incomplète, la complète, soumet avec l'attestation puis rappelle sa déclaration ; un responsable lit les déclarations de son département sans les rubriques confidentielles ; un agent ne voit que ses lignes ; avec JavaScript, une cellule s'enregistre sur place et l'eqTD et les compteurs suivent |
| `tests/verification_test.php` | Chaque nature d'écart, clé de secours et appariement incertain ; classement des cours ; chaque règle de validation d'office (enseignement dans et au-delà du total initial, hors établissement, FC / CHELS et circuit inconnu, réunions, encadrement, coordination, visites, missions, innovation et son plafond) ; TC été, surcharge RH et congé jamais validés sans le validateur ; ligne incomplète jamais validée puis corrigée ; ligne non réalisée jamais comptée dans chaque rubrique, même validée ou par un groupe ; priorité ligne > groupe > office et annulation ; « Initiale » sur une ligne modifiée et sur une ligne ajoutée ; « Déplacée » vers chaque rubrique et vers un circuit ; deux décisions concurrentes ; validation d'office rejouée par la tâche ; demande de confirmation, réponse et relance ; arbitrages (ligne manuelle, plafonnement, reclassement, forçage, ajustement refusé, registre, annulation, modèle) ; validation forcée et réouverture d'un agent ; justificatif de mission (lettre, activité, l'une ou l'autre, libellé sans casse, justificatif inconnu refusé, jamais validée d'office ni par décision de ligne ou de groupe sans lui, refus possible, description qui ne vaut pas lettre, validation d'office rejouée une fois versé, exigence retirée du catalogue) ; campagne close ; mission traitée sur la base de l'initiale sans justificatif ; validation en lot qui écarte les missions sans justificatif ; décision de groupe refusée sur une ligne apparue après l'affichage |
| `tests/arbitration_evidence_test.php` | Aides figées avec l'arbitrage (situation, repères P1 à P5, précédents) ; sceau chaîné qui détecte la réécriture d'un arbitrage et de son successeur ; pièces conservées, renommées, empreintes vérifiées, fichier modifié ou disparu signalé ; aucune pièce après clôture ; archive du dossier (récapitulatif, manifeste, pièces) ; sauvegarde et restauration qui gardent le sceau intact et les pièces ; sceau de version 2 (auteur, agent, lignes) ; un seul congé en vigueur ; annulation qui ne se rejoue pas et qui reçoit son propre sceau ; motif d'annulation réécrit en base vu altéré |
| `tests/rule_arbitration_test.php` | Liste d'une règle (agents concernés, agent validé, exclusion, repère déjà appliqué) ; contrôle de la saisie (agents cochés seuls, motif propre ou commun, valeur refusée, agent arbitré entre-temps) ; un arbitrage scellé par agent avec la mention du lot et chaîne intacte ; conversion P3 avec un agent validé entre-temps refusé sans bloquer l'autre ; lignes candidates P2 ; campagne close ; remplacement d'un arbitrage en vigueur (ancien annulé, chaîne intacte) et type cible saisi ; classeur exporté relu, rempli, colonnes déplacées, agent reconnu à son nom, repère inconnu, colonne absente, ligne étrangère ; remplacement atomique ; séances P4 repérées par leur clé, séance périmée refusée ; valeur P2 nulle refusée ; colonne « Dernier arbitrage connu » : décision changée depuis l'export rapportée en erreur |
| `tests/behat/verification.feature` | Un validateur part de sa page d'arrivée, ouvre l'agent depuis la file, ramène une ligne à l'initiale (motif exigé), envoie une demande de confirmation à l'agent qui répond, valide la ligne, enregistre une ligne manuelle et valide l'agent ; registre et historique consultables ; l'agent voit l'arbitrage dans sa déclaration |
| `tests/behat/arbitration_evidence.feature` | Le validateur ouvre l'arbitrage d'un agent en congé, voit sa situation, enregistre un eqTD de congé motivé, revient sur la page de l'agent où l'arbitrage est « Intact » et ouvre son dossier ; le registre affiche l'intégrité ; la direction y accède depuis les tableaux de bord, lit le dossier sans pouvoir révoquer ni joindre de pièce |
| `tests/behat/mission_justification.feature` | Le gestionnaire exige une description de l'activité pour une mission du catalogue ; l'agent voit « Preuve manquante » sur cette mission seulement, rédige l'activité depuis le détail de la ligne, et la ligne porte « Preuve fournie » avec le texte |
| `tests/behat/rule_arbitration.feature` | Le validateur ouvre l'arbitrage par règle, constate que rien n'est enregistré sans agent coché, tranche deux congés (motif propre et motif commun), confirme ; le registre montre les deux arbitrages intacts et le dossier mentionne le lot ; un classeur collé depuis le tableur remplit la grille sans rien écrire, un agent inconnu est signalé ; une nouvelle décision remplace la précédente, annulée au registre |
| `tests/behat/calc.feature` | Un gestionnaire lance un recalcul complet en déclaration, lit le rapport qui attend sa confirmation, confirme, et le recalcul s'applique ; un autre rapport est écarté ; un agent n'atteint pas la page ; un agent ouvre le détail du calcul d'un indicateur de sa synthèse |
| `tests/payment_test.php` | Paramétrage de paiement 2025-2026 sur fixtures : agent sous son service, au-delà du plafond HC, dérogatoires imputées sur un solde négatif et au-delà, TC été au-delà de 20, circuits pour information hors montant, congés, refus hors bilan ; cohérence lignes retenues = sous_plafond + CongSpe + TC été + dérogatoires + nonverif à 0,01 près ; colonnes déduites du paramétrage ; rôles contrôlés ; comparatif avec la campagne précédente |
| `tests/annual_extract_test.php` | Extrait annuel HTML autonome (aucune ressource extérieure, contenu déclaré échappé), chiffres identiques à ceux de l'OSE individuel ; logo de l'extrait puis des PDF, SVG admis, fichier non image ignoré ; tableau CNECA en image conforme filigranée au logo, aperçu sans édition avant la mise à disposition, une seule édition par version des chiffres ; archive des enseignants-chercheurs et export « extraits » ; graphiques SVG ; archive et extraits toujours en tâche différée |
| `tests/outputs_test.php` | Ventilation CNECA d'un agent fictif couvrant chaque ligne et chaque colonne, sous-totaux, totaux, congés exclus ; « Non classé » et corrections tracées ; édition, code unique, page de vérification muette pour un code inconnu et « modifié » après changement ; PDF CNECA et OSE individuel fidèles à la page ; accès de l'agent à son seul OSE et à son seul tableau, par les pages et par l'adresse des fichiers ; mise à disposition et notifications une fois par version, appel accepté qui rouvre l'agent et retient la clôture ; délai d'appel de 60 jours, appel déposé par le gestionnaire pour le compte de l'agent, rejet, un seul appel par mise à disposition, prolongation motivée, OSE définitif à l'échéance (ni appel, ni prolongation, ni réouverture de la vérification ou de la déclaration, ni republication), clôture refusée puis permise ; fin du délai en jours, en mois à défaut, situation de chaque cas ; extrait et archive CNECA ; export du bilan de 300 agents en tâche ad hoc dans la mémoire par défaut ; tableaux de bord ; charges enregistrées avec le bilan identiques au calcul de chaque agent ; bilan limité aux agents validés ; tableau CNECA certifié refusé avant la validation ; avertissement de résultats calculés avec une version antérieure ; arbitrage de congé masqué dans l'OSE individuel ; second appel sur la même mise à disposition refusé |
| `tests/behat/outputs.feature` | Un agent ne voit son OSE qu'une fois mis à disposition, le lit et télécharge son PDF ; un gestionnaire consulte le bilan et l'exporte |
| `tests/activity_test.php` | Formation obligatoire réalisée dans l'OSE individuel ; preuve de l'agent manquante puis versée ; lot S13 en lignes de formation à preuve versée ; deux affectations de mission en deux lignes préremplies avec leurs eqTD ; quotes-parts (eqTD et points C2 au prorata, valeur saisie prioritaire, quote-part refusée hors de ]0 ; 100], somme au-delà de 100 %), RIPEC C2 (plafond le plus élevé des groupes de l'agent, montant plafonné, enveloppe répartie au prorata des points avec report de ce que les plafonds retiennent, reliquat), export RH, quote-part dans la ligne préremplie ; reprise des missions ; instantané des référents sur deux activités `mod_stage`, rejoué sans nouveau lot, enseignant sans fiche signalé ; thèses filtrées par période et état minimal, titre confidentiel non copié ; confidentialité ; services web refusés à un tiers ; justificatif de mission versé avec son historique et son événement, refusé une fois la ligne validée ou par un envoi concurrent ; libellé de mission en double et renommage d'une mission citée refusés ; événement `referential_changed` |
| `tests/behat/activities.feature` | Un gestionnaire constitue le catalogue des missions, affecte deux agents (eqTD par défaut et accordé), verse au préremplissage puis rejoue sans nouveau lot ; une mission partagée à 60/40 donne eqTD, points C2 et montant par quote-part, un montant au-delà du plafond G1 est ramené à 18 000 € ; tableaux partagés vides puis onglet des thèses ; un agent ne voit que ses lignes et n'atteint pas les missions |
| `tests/campaign_counters_test.php` | Compteurs d'une campagne ; « Mes actions » du gestionnaire par priorité, chacune avec sa liste filtrée ; échéances dépassées ; transitions entravées et leur motif ; impacts annoncés avant une transition ; liste des déclarations filtrée |
| `tests/individual_publisher_test.php` | Mise à disposition des OSE individuels en tâche ad hoc : file, traitement, reprise après une panne sans double envoi, refus tant que la campagne n'est pas validée ; totaux du bilan |
| `tests/verification_scale_test.php` | Liste des agents prêts et enchaînement d'un agent au suivant ; validation en lot refusée pour un agent changé entre l'affichage et l'envoi ; validation forcée sur les lignes affichées ; réponse refusée après la clôture ; relance de toutes les demandes ; verrous réentrants ; mise à jour conditionnelle de la déclaration |
| `tests/tasks_test.php` | Tâches sans test propre : recalcul mis en file une seule fois par campagne et ignoré pour une campagne disparue ; génération du préremplissage menée au bout, rejouée sans effet, génération disparue sans erreur ; synchronisations planifiées muettes sans configuration |
| `tests/sesskey_test.php` | Toute écriture part en POST : aucun lien, aucune redirection ni aucun gabarit ne porte le `sesskey` hors d'un champ caché de formulaire |
| `tests/behat/campaign_actions.feature` | Le gestionnaire ouvre une action en attente depuis sa page d'arrivée ; une transition entravée dit pourquoi, une transition possible annonce ses effets |
| `tests/behat/verification_bulk.feature` | Le validateur valide une sélection puis tous les agents prêts du filtre ; il passe à l'agent suivant et, après une validation, arrive sur le prochain agent prêt |
| `tests/behat/plan.feature` | Le préremplissage du prévisionnel amont passe par une confirmation qui dit combien d'agents il touche ; annulé, il n'écrit rien |

Les scénarios Behat n'utilisent pas JavaScript, sauf celui marqué `@javascript` dans
`declaration.feature`, qui demande un navigateur.

## Licence

GNU GPL v3 ou ultérieure. Voir le fichier `LICENSE` à la racine du dépôt.
