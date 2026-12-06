# Consignes pour Claude Code

Ce fichier est le **prompt 0** (contexte commun) des prompts de `docs/prompts/`. Il est chargé
d'office à chaque session : inutile de le recoller.

## Commits et pull requests

- Auteur des commits : `Sébastien Lefebvre <sebastien.lefebvre@vetbrain.fr>`
  (utiliser `git -c user.name="Sébastien Lefebvre" -c user.email="sebastien.lefebvre@vetbrain.fr" commit`
  si la configuration git locale est différente).
- Aucune ligne d'attribution dans les messages de commit ni dans les descriptions
  de PR : pas de `Co-Authored-By`, pas de `Claude-Session`, pas de mention
  « Generated with Claude Code ». Le fichier `.claude/settings.json` désactive
  ces attributions ; ne pas les rajouter à la main.
- Messages de commit en français, première ligne courte au format
  « Sujet : description » (exemples : « Campagnes : machine à états du réalisé »,
  « Tests imports : cellules fusionnées »).

## Rédaction

- Les documents rédigés (rapports, guides) sont en LaTeX, sauf les courriels. Font exception
  les fichiers que GitHub ou Moodle lisent tels quels : `README.md`, `CHANGELOG.md`,
  `mod/ose/INSTALL.md`, ce fichier et les prompts de `docs/prompts/`.

## Le module

Tu développes un module d'activité Moodle nommé « OSE » (composant `mod_ose`, dossier `mod/ose`
de ce dépôt). Il gère les obligations de service d'enseignement (OSE) des enseignants d'un
établissement d'enseignement supérieur agronomique et vétérinaire à deux campus (« Agro » et
« Veto »). Il transpose le processus OSE 2025-2026 aujourd'hui réalisé avec R et Excel : collecte
des sources → préremplissage → correction par l'agent → vérification et validation → édition des
OSE individuels → extraits pour la CNECA.

Le module reprend la mise en forme et les bonnes pratiques du dépôt StageCompagnon (`mod_stage`,
même auteur). Ce dépôt-là n'est pas accessible depuis les sessions de celui-ci : tout ce qu'il
faut en reprendre est écrit ci-dessous, sections « Mise en forme » et « Bonnes pratiques ».

## Cible technique

- Moodle 4.5 LTS minimum, PHP 8.1+ (ajuster `$plugin->requires` à la version de la plateforme).
- Respect strict des conventions Moodle : XMLDB (`db/install.xml` + `db/upgrade.php`),
  capabilities (`db/access.php`), classes autoloadées sous le namespace `mod_ose\`, gabarits
  Mustache, fonctions externes (`db/services.php` + `classes/external`), tâches planifiées et ad
  hoc (`db/tasks.php`), API Fichiers, API Messages (`db/messages.php`), API Privacy
  (`classes/privacy/provider.php`), sauvegarde/restauration (`backup/moodle2`), événements
  (`classes/event`), chaînes de langue fr et en (interface en français par défaut).
- Lecture des classeurs avec PhpSpreadsheet fourni par Moodle ; écriture xlsx en flux avec
  OpenSpout, fourni lui aussi par Moodle (les exports volumineux ne tiennent pas en mémoire
  avec PhpSpreadsheet) ; PDF avec `lib/pdflib.php` ; graphiques avec l'API `core\chart_*`. Aucune
  dépendance externe (ni Composer, ni CDN).
- Tous les montants d'heures sont stockés en DECIMAL(10,4) ; les arrondis ne se font qu'à
  l'affichage.
- AUCUN CALCUL MÉTIER N'EST CODÉ EN DUR. Formules, coefficients, forfaits, plafonds, seuils et
  tables de correspondance sont des PARAMÈTRES, saisis dans l'administration du module et
  évalués par un interpréteur de formules générique (prompt 7). Le code PHP ne contient ni
  constante métier ni formule métier ; il ne connaît que la mécanique : lire le paramétrage,
  évaluer, expliquer le résultat. Les tests Behat couvrent les parcours principaux.
- Identifiants (classes, fonctions, variables, tables, champs, clés de chaînes) en anglais ;
  commentaires et blocs de documentation en français ; libellés d'interface via `get_string()`.
- Pages rendues par le serveur, utilisables sans JavaScript. Un module AMD/ES6 (`amd/src`) n'est
  écrit que comme amélioration d'une page qui fonctionne déjà sans lui (voir « Mise en forme »).
- Rôles : uniquement les rôles standard de Moodle, aucun rôle propre au module (voir « Rôles »).

## Mise en forme (reprise de StageCompagnon)

Les pages du module doivent ressembler à celles de `mod_stage` : sobres, rendues par le serveur,
faites des composants de Moodle et de Bootstrap tel que Moodle le livre, sans habillage propre.

**Une page par écran.** Un script PHP par écran à la racine de `mod/ose` (`view.php`,
`dashboard.php`, `declaration.php`, `sources.php`, `verification.php`, `administration.php`…),
toujours dans cet ordre : en-tête GPL et bloc de documentation du fichier ; `require` de
`config.php`, `lib.php`, `locallib.php` ; paramètres (`id` = identifiant du module de cours, puis
`optional_param` typés) ; `get_coursemodule_from_id`, cours, instance ; `require_login($course,
true, $cm)` ; contexte et `require_capability` ; `$PAGE->set_url`, `set_title` (« nom de
l'activité - nom de la page »), `set_heading` (nom du cours), `set_context` ; traitement des
actions ; `$OUTPUT->header()`, `$OUTPUT->heading()`, barre de navigation, contenu,
`$OUTPUT->footer()`.

**Page d'arrivée selon le rôle.** `view.php` enregistre la consultation (achèvement et événement
`course_module_viewed`) puis redirige chacun vers ce qui l'attend : le gestionnaire vers ses
actions en attente, classées par priorité ; la direction vers les tableaux de bord ; l'agent
reste sur sa page « Ma déclaration », où un encadré lui signale, le cas échéant, les sources
qu'il doit déposer et les déclarations de son département.

**Barre de navigation commune.** Une fonction `ose_render_navlinks($cm, $context)` affiche sous le
titre, sur toutes les pages, les destinations permises par les capabilities de l'utilisateur, en
boutons (`btn btn-secondary mr-1 mb-1`, dans un bloc `ose-navlinks mb-3`). Ordre : le travail
quotidien d'abord (ce qui attend, déposer, déclarer, vérifier, piloter), les usages ponctuels
ensuite (exports), « Administration » en dernier. « Administration » est une page sommaire qui
mène aux écrans de réglage (campagnes, référentiels, paramétrage, sources attendues, courriels).
Pas d'onglets en JavaScript : les sous-parties d'un écran sont des pages reliées par
`$OUTPUT->tabtree()` ou par la page sommaire.

**Listes.** Une liste = un formulaire de filtres en GET au-dessus (gabarit `mod_ose/list_filters`,
classe `mod_ose\output\list_filters` : champ de recherche, listes déroulantes facultatives, bouton
« Rechercher », lien « Réinitialiser les filtres », paramètres non filtrants conservés en champs
cachés, libellés `sr-only` pour chaque champ), puis un tableau (`generaltable`) triable par
`tsort`/`tdir`, paginé par `$OUTPUT->paging_bar()`. Les actions d'une ligne sont des boutons
`btn btn-sm btn-secondary mr-1 mb-1` (gabarit `mod_ose/actions`, un tiret s'il n'y en a aucune).
Les états sont des badges (`badge badge-success`, `badge-warning`, `badge-secondary`…, gabarit
`mod_ose/status_badge`) dont le libellé dit l'état en clair, jamais par la couleur seule.

**Formulaires et actions.** Formulaires `moodleform` dans `classes/form`. Toute écriture passe par
POST avec `sesskey` ; toute action irréversible ou en lot passe par une page de confirmation qui
dit ce qui va être fait et sur combien de lignes. Chaque lien d'action transmet la page appelante
en `returnurl`, pour revenir là d'où l'on vient. Les retours se font par `redirect()` avec un
message, ou par `$OUTPUT->notification()` (`info`, `success`, `warning`, `error`). Les champs
obligatoires et les droits sont contrôlés côté serveur, jamais seulement dans l'interface.

**Gabarits et styles.** Tout tableau, badge, filtre ou bloc répété est un gabarit Mustache
(`templates/`), avec en-tête GPL, `@template mod_ose/<nom>`, variables décrites et « Example
context (json) » valide. Classe de rendu correspondante dans `classes/output` (`renderable`,
`templatable`). Pas de style ni de script en ligne. `styles.css` reste court : uniquement des
classes préfixées `ose-`, chacune précédée d'un commentaire disant à quoi elle sert.

**JavaScript.** Aucune page ne dépend de JavaScript : les scénarios Behat des parcours tournent
sans navigateur piloté. Une grille de saisie s'enregistre par un bouton « Enregistrer ». Quatre
modules AMD, et quatre seulement, améliorent des pages qui fonctionnent sans eux :
`declaration_grid` (enregistrement en place de la grille de déclaration, prompt 6, couvert par
un scénario `@javascript`), `grid_fill` (recopie de la ligne du dessus, que le serveur sait
aussi faire), `combobox` (listes filtrées au clavier, la `datalist` restant l'aide sans
JavaScript) et `reassign` (compte des lignes cochées). Tout nouveau module suit la même règle :
le bouton ou le formulaire reste, la page fonctionne à l'identique sans lui. Les graphiques `core\chart_*` sont toujours doublés du tableau de leurs
valeurs.

## Rôles

Le module n'utilise que les rôles standard de Moodle, comme `mod_stage`. Aucun rôle « … OSE » ne
doit être créé.

| Rôle Moodle | Rôle fonctionnel | Droits dans l'activité |
|---|---|---|
| Étudiant (`student`) | Agent | Consulter et corriger sa déclaration ; déposer les sources dont il est le déposant désigné ; lire les déclarations du département dont il est responsable |
| Enseignant non éditeur (`teacher`) | Direction | Tableaux de bord, lecture de toutes les déclarations, exports |
| Enseignant (`editingteacher`) | Gestionnaire, validateur, RH | Campagnes, paramétrage, sources, préremplissage, vérification, données RH, exports |
| Manager (`manager`) | Administration | Tous les droits sur l'activité |

Déposer une source et suivre un département ne sont pas des rôles mais des responsabilités
portées par des données : un enseignant-chercheur est d'abord un agent, et peut en plus être le
déposant désigné d'une source (`ose_source_def`) ou le responsable d'un département
(`ose_dept_head`). Les capabilities `mod/ose:deposit` et `mod/ose:viewdepartment` sont donc
données à tous les agents ; ce qu'elles ouvrent réellement est borné, côté serveur, aux sources
et au département que ces tables attribuent à la personne. Une responsabilité se donne et se
retire dans l'administration du module, sans toucher aux rôles Moodle. Si la RH ne doit pas
avoir les droits du gestionnaire, cela se règle par une dérogation de permissions sur
l'activité, documentée dans `INSTALL.md`.

**Accessibilité.** Titres hiérarchisés, libellés associés à chaque champ, tableaux avec en-têtes,
aucune information portée par la seule couleur, navigation complète au clavier.

## Bonnes pratiques (reprises de StageCompagnon)

**Dépôt.**

- `mod/ose/` : le module. `README.md` : badges (CI, Moodle, PHP, licence), à quoi sert le module
  avec un schéma du circuit en texte, installation rapide, contrôle continu, points à connaître
  avant une mise en production (sauvegarde, données personnelles, journaux, rôles),
  développement, licence.
- `mod/ose/INSTALL.md` : la procédure détaillée, en sections numérotées (installation, rôles et
  capacités avec le tableau capacité / objet / archétypes, navigation, mise en place, puis une
  section par étape du processus, données personnelles, sauvegarde et restauration, tests
  unitaires avec le tableau « fichier de test / ce qu'il couvre », licence).
- `CHANGELOG.md` : une section par version, la plus récente en tête, précédée d'une section
  « Non publié ». À tenir à jour à chaque modification de `version.php` : numéro technique,
  numéro de publication, changements de schéma, puis les changements par sujet.
- `docs/guides/` : guides par public, en LaTeX, avec `guide-commun.sty` (déjà dans le dépôt :
  macros `\capture`, `\chemin`, `\bouton`, `\statut`, encadrés `astuce`, `attention`,
  `courriel`, page de garde `\pagedegarde`). Chaque guide porte son numéro de version et un
  tableau « Historique des versions ». Les captures d'écran sont produites par des outils
  rejouables rangés dans `docs/guides/captures/` (site de démonstration créé par script, puis
  captures par navigateur piloté), jamais à la main.
- `docs/audit/` : rapports d'analyse et de test en LaTeX, avec leurs scripts à côté.
- `phpcs.xml`, `.editorconfig`, `.gitattributes`, `.gitignore`, `LICENSE` (GPL v3) : déjà dans le
  dépôt, à ne pas assouplir.

**Code.**

- En-tête GPL standard de Moodle sur chaque fichier, puis bloc de documentation du fichier en
  français disant ce que fait la page ou la classe, avec `@package mod_ose`,
  `@copyright 2026 Sébastien Lefebvre`,
  `@license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later`.
- Les commentaires expliquent le pourquoi (la règle métier, le cas qui a motivé le code), pas ce
  que la ligne fait.
- La logique vit dans des classes : `classes/local/` (métier, imports, calcul, connecteurs),
  `classes/output/`, `classes/form/`, `classes/event/` (une classe de base par famille
  d'événements), `classes/task/`, `classes/external/`, `classes/pdf/`, `classes/privacy/`.
  `lib.php` ne contient que les fonctions attendues par Moodle ; `locallib.php` se limite aux
  aides de navigation et de rendu, préfixées `ose_`. Ne pas laisser grossir `locallib.php`.
- Style : standard `moodle` de `moodlehq/moodle-cs` via `phpcs.xml`, avertissements compris, zéro
  écart. Une seule règle est désactivée (majuscule initiale des commentaires, qui ne reconnaît
  pas les capitales accentuées).
- Aucune bibliothèque tierce. S'il en fallait une : dossier `thirdparty/`, déclaration dans
  `thirdpartylibs.xml`, exclusion dans `phpcs.xml` et `.editorconfig`, mention dans les README.

**Données.**

- Toute évolution de schéma : `db/install.xml`, étape de `db/upgrade.php` avec son point de
  sauvegarde, nouveau numéro dans `version.php` (`AAAAMMJJNN`), numéro de publication
  sémantique, entrée dans `CHANGELOG.md`.
- SQL portable : la suite tourne sur PostgreSQL et MariaDB. Pas de tri reposant sur la place des
  NULL, pas de comparaison sensible à la collation, pas d'index unique sur un champ qui admet
  plusieurs nuls.
- Écritures multiples dans une transaction déléguée. Deux personnes peuvent agir sur la même
  ligne : mise à jour conditionnelle sur l'état attendu, et refus explicite si l'état a changé
  entre l'affichage et l'envoi.
- Tâches planifiées et ad hoc idempotentes, reprenables après une panne sans envoi ni écriture
  en double. La création d'un envoi et son expédition sont suivies séparément : un échec reste
  éligible à une nouvelle tentative.
- Une copie ou une restauration conserve l'état « déjà notifié » : personne n'est renotifié.
- Imports : gabarit téléchargeable, intitulés de colonnes reconnus dans n'importe quel ordre
  (accents, casse, alias), première feuille seule, lignes vides ignorées, aperçu avant
  écriture, erreurs rapportées ligne par ligne, rien d'écrit tant que l'aperçu n'est pas
  confirmé.
- Exports volumineux écrits en flux, sans charger toute la campagne en mémoire.
- Courriels : textes par défaut dans les chaînes de langue, personnalisables dans une page
  « Courriels » de l'administration du module (une section par courriel, variables
  `{{…}}` documentées).
- Chaque étape du processus déclenche un événement Moodle rattaché au module et à l'objet
  concerné : les journaux standard répondent à « qui a fait quoi, et quand » sans lire la base.
- Les dates d'une campagne sont des jours : la page des réglages avertit tant que le fuseau
  horaire du site n'est pas imposé (`forcetimezone`).

**Tests.**

- PHPUnit : un fichier par sujet dans `mod/ose/tests/`, `namespace mod_ose;`,
  `final class <sujet>_test extends \advanced_testcase`, bloc de documentation en français,
  `@covers` précis. Tout défaut corrigé reçoit son test de régression.
- Générateur `tests/generator/lib.php` (`mod_ose_generator` : campagnes, agents, lots, lignes,
  décisions) et son pendant Behat `tests/generator/behat_mod_ose_generator.php`
  (`the following "mod_ose > agents" exist`). `tests/behat/behat_mod_ose.php` sait ouvrir chaque
  page du module (`I am on the "OSE" "mod_ose > Verification" page logged in as …`).
- Behat : scénarios rédigés en anglais (les libellés testés sont ceux de `lang/en`), sans
  `@javascript` (hors celui de la grille de déclaration), un fichier `.feature` par parcours.
- Services extérieurs : jamais d'appel réseau en test ; un faux client dans `tests/fixtures/`.
- Aucune donnée nominative réelle dans le dépôt : noms fictifs partout.
- `lang/fr/ose.php` et `lang/en/ose.php` sont complets tous les deux, dans le même ordre,
  regroupés par sections commentées.

**Contrôle continu** (`.github/workflows/ci.yml`, tous les contrôles sont bloquants) :

- *Style Moodle* : `phpcs --standard=phpcs.xml`, échec au premier écart.
- *Moodle* : `moodle-plugin-ci` (`phplint`, `validate`, `savepoints`, `phpdoc --max-warnings=0`,
  `mustache`, `phpunit`, `behat`), sur trois combinaisons : la borne basse annoncée par
  `version.php` avec PostgreSQL ; la version déployée avec PostgreSQL, où la couverture est
  mesurée (pcov) et les scénarios Behat joués sans JavaScript sur le serveur intégré de PHP ; la
  même avec MariaDB. À partir du prompt 6, l'étape `grunt` s'ajoute et Behat démarre son
  navigateur piloté pour le scénario `@javascript` de la grille.
- Ne jamais ignorer, désactiver ni mettre en quarantaine un test pour obtenir un contrôle vert.

**Fin de chaque session.** Avant de rendre la main : `phpcs` sans écart ; PHPUnit et Behat joués
sur un Moodle réel, résultats rapportés tels quels ; `version.php` et `CHANGELOG.md` à jour ;
`INSTALL.md`, `README.md` et le tableau des tests complétés ; chaînes fr et en ajoutées ; commits
en français au format ci-dessus.

## Vocabulaire métier

- Agent : enseignant soumis aux OSE. Statuts : EC (enseignant-chercheur), PRAG, PCEA, AERC.
- eqTD (ou hEqTD) : heure équivalent TD, unité de décompte du service.
- Campagne : une année universitaire (1er septembre N → 31 août N+1), par exemple « 2025-2026 ».
  Chaque campagne porte le RÉALISÉ de l'année et le PRÉVISIONNEL de l'année suivante.
- Déclaration (« OSE individuel ») : l'ensemble des lignes d'un agent pour une campagne.
- Initiale : la déclaration préremplie par l'établissement, figée au moment de sa publication.
- Déclarée : la déclaration après correction par l'agent.
- Validée : la déclaration après vérification par le gestionnaire (directeur de l'enseignement).
- SSP : heures « sous plafond » de l'établissement.
- SLE : extraction RH (identité, corps, campus, quotité, temps partiel, absences maladie).
- CNECA : commission nationale d'évaluation des enseignants-chercheurs ; l'établissement lui
  fournit pour chaque agent un tableau certifié de son activité.

## Les douze rubriques d'une déclaration

1. Statut (synthèse calculée, non modifiable par l'agent)
2. Heures d'enseignement
3. Heures FC / CHELS (formation continue et hors établissement)
4. Réunions
5. Encadrement d'étudiants
6. Coordination de module
7. Innovation pédagogique
8. Organisation de visite
9. Missions
10. Formations suivies (pédagogie, sécurité) — n'ouvre pas droit à des OSE
11. Expertises — n'ouvre pas droit à des OSE
12. Publications — n'ouvre pas droit à des OSE

## Listes de valeurs (référentiel initial, modifiable par campagne)

- Type d'heure : CM, TD, TP, TC, TC été, CM Asynchrone, TD Asynchrone, NP (non payé).
- Contexte de décompte (« Context ») :
  a) Heures de l'établissement ou d'une formation co-accréditée
  b) Heures pour une formation hors établissement rémunérées (pour informations)
  c) Heures pour une formation hors établissement non rémunérées (pour informations)
  d) Heures Réalisées en surcharge RH
  e) Heure d'une formation co-accréditée rémunérée
  f) FC ENSV
  g) FC
  h) CHELS
- Réalisé (cours, encadrement, coordination, visite) : Oui / Non / Par un autre enseignant /
  A confirmer / Pas cette année (pour le prévisionnel).
- Présence à une réunion : A confirmer / Oui / Non / Oui, mais inclus dans une mission /
  Pas cette année (pour le prévisionnel).
- Statut en réunion : Elu (titulaire ou suppléant) / Membre du GT / Expert invité / Auditeur /
  Enseignant / Membre du département.
- Formation réalisée : Oui / Non / L'an prochain / Demande.
- Type d'innovation : « Conception, création ou refontes de maquettes pédagogiques […] » ;
  « Conception de ressources numériques ».

## Barèmes — paramétrage initial, pas du code

Les règles B1 à B8 ci-dessous décrivent le contenu du JEU DE PARAMÈTRES « 2025-2026 » à livrer
comme données d'installation (fichier JSON importable). Elles ne doivent apparaître nulle part
dans le code. Chaque campagne possède sa propre copie versionnée, modifiable dans
l'administration du module.

```text
B1. Cours (rubriques 2 et 3) :
    eqTD = heures × coefficient + heures de déplacement / 4,2
    coefficients : CM 1,5 ; TD 1 ; TP 1 ; TC 0,75 ; TC été 0,75 ; CM Asynchrone 0,15 ;
    TD Asynchrone 0,10 ; NP : ligne non décomptée (eqTD vide).
B2. Réunion :
    eqTD = heures de réunion / diviseur + heures de déplacement
    diviseur = 2,1 si statut « Elu (titulaire ou suppléant) » ou « Membre du GT », ou si statut
    « Enseignant » et instance « AE Agro » ou « AE Veto » ; sinon 4,1.
    Déplacement prérempli à 3 h quand le campus de l'agent diffère du campus de la réunion.
    Une présence « Oui, mais inclus dans une mission » est tracée mais non décomptée.
B3. Encadrement : eqTD = forfait du type × nombre (nombre vide = 1). Forfaits :
    Enseignant référent 0,5 ; Enseignant référent redoublant 2 ;
    Stage en exploitation agricole A2 et stage A1 du cursus vétérinaire 1 ;
    Stage en exploitation agricole A1 cursus ingénieur 2,8 ;
    Stage entreprise agroalimentaire A2 cursus ingénieur 1 ;
    Stage pré-optionnel A2 cursus ingénieur 0,5 ;
    Stage de fin d'étude A3 cursus ingénieur 6 ;
    Directeur de thèse ou 1er assesseur de thèse d'exercice vétérinaire 6 ;
    Stage de licence pro, M1, M2 d'étudiants extérieurs (par mois) 1 ;
    Coordination des stages en exploitation agricole 20 ;
    Projet collectif avec grande autonomie des étudiants 5 ;
    Travaux de synthèse bibliographique 2 ;
    VAE accompagnement individualisé 4 ; VAE travail individuel de rattrapage 4 ;
    Encadrement individuel d'un résident ou d'un étudiant en DESV 20 ;
    Jury thèse, M2, Ing3 (hors encadrant et observateur) 1,5 ;
    Président thèse, M2, Ing3 (hors encadrant et observateur) 1,5 ;
    Jury licence 0,24 par heure réelle ; Autres jurys 0,24 par heure réelle ;
    Activités d'orientation active et professionnelle 0,24 par heure réelle ;
    Tutorat d'apprenti ou de contrat de professionnalisation 7.
B4. Coordination de module :
    eqTD = heures étudiantes × (0,05 + 0,02 si plus de 5 enseignants de l'établissement
           + 0,02 si au moins un enseignant extérieur + 0,02 si charge d'emploi du temps = Oui).
B5. Innovation :
    maquettes : heures à l'emploi du temps × 0,25, forfait de 6 au-delà de 24 h, total par agent
    plafonné à 6 ; ressources numériques : heures × 3, total par agent plafonné à 12.
B6. Organisation de visite : 0,5 eqTD par demi-journée (une ligne = une demi-journée par défaut).
B7. Mission : eqTD fixé par la lettre de mission (pas de formule).
B8. Service et plafonds, par agent :
    obligation de service = base du statut (EC 192 ; PRAG 384 ; PCEA 384 ; AERC 96)
        × quotité de temps partiel × 0,67 si entrée dans l'emploi au 1er janvier ;
    plafond d'heures complémentaires = (0 pour AERC ; 50 pour EC ; 100 pour PRAG et PCEA)
        × quotité × 0,67 si entrée au 1er janvier ;
    E  = eqTD réalisés du contexte (a) ; A = eqTD réalisés des rubriques 4 à 9 ;
    Cg = eqTD de congés spéciaux / arrêt maladie ;
    total réalisé = somme de tous les contextes + A + Cg ;
    total sous plafond établissement = E + A ;
    HC dérogatoires = eqTD des contextes (d) à (h) − max(0, obligation − (E + A)) ;
    TC été en HC = min(20, heures de TC été × 0,75) ;
    HC sous plafond = min(plafond HC, max(0, E + A + Cg − TC été en HC − obligation)).
    Les lignes « A confirmer » sont totalisées à part et n'entrent dans aucun total réalisé.
    Les mêmes totaux sont calculés pour le prévisionnel, sur les lignes marquées prévisionnel = Oui.
```

Les points **[À CONFIRMER]** sur B2, B4, B8 et sur les PRAG sont dans `docs/prompts/README.md`.

## Règles particulières : à la main du validateur

Les règles ci-dessous ne sont JAMAIS appliquées automatiquement. Le module se limite à signaler
les situations concernées et à fournir un outil d'arbitrage (prompt 8) ; le validateur décide,
saisit la valeur et un motif, et la décision est journalisée.

- P1. Congé spécial / arrêt maladie : l'eqTD de congé est saisi par le validateur. À titre
  d'aide, le module affiche deux repères non contraignants : les eqTD de cours planifiés sur la
  période d'absence, et 6 eqTD par tranche de 7 jours.
- P2. Surcharge RH en clinique : le validateur fixe les heures reconnues. Repère affiché : écart
  positif entre les heures de l'agent et la moyenne de son service, × 0,75.
- P3. Conversion de TC en « TC été » : proposée sur la période d'été de la campagne, confirmée
  ou refusée par le validateur, agent par agent ou en lot.
- P4. Décompte propre à un statut ou à une personne (soutenances et examens blancs des PCEA,
  forfait de service sans dépôt, plafonnement d'un volume clinique, reclassement d'un circuit
  de financement, ligne d'ajustement d'un total arbitré) : toujours une décision manuelle.
- P5. Exclusion d'un agent de la campagne (retraite, activité trop faible) : décision manuelle.

## Principes non négociables

- Un eqTD n'est jamais saisi à la main (sauf rubrique dont le paramétrage prévoit une saisie
  directe, comme Mission) : il est toujours recalculé à partir de la valeur de base de la ligne
  et des formules paramétrées de la campagne.
- Changer une règle de calcul ne doit jamais exiger de modifier le code ni de livrer une
  nouvelle version du plugin.
- L'initiale publiée est immuable. Toute modification ultérieure est une nouvelle version tracée
  (qui, quand, ancienne valeur, nouvelle valeur).
- Une campagne clôturée est en lecture seule, barèmes compris. L'historique reste consultable.
- Aucune règle nominative dans le code, et aucune règle particulière automatisée : ce qui sort
  du barème général (B1 à B8) relève d'un arbitrage manuel du validateur, motivé et tracé.
- Données personnelles : accès cloisonné par capability ; un agent ne voit que sa déclaration ;
  un responsable de département ne voit que son département.
