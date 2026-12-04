# Prompt 1 — Squelette du plugin, rôles et campagnes

```text
Crée le squelette complet du module d'activité mod_ose conformément au contexte commun (CLAUDE.md).

INSTANCE
- Une instance du module = l'espace OSE de l'établissement, placée dans un cours. Elle contient
  toutes les campagnes successives. On ne crée pas une instance par année : l'historique et les
  reprises d'une année sur l'autre exigent que les campagnes partagent le même espace.
- Fichiers attendus dans mod/ose : version.php, lib.php (add/update/delete_instance, supports),
  locallib.php (aides de navigation et de rendu préfixées ose_, rien d'autre), mod_form.php,
  view.php, index.php, settings.php, styles.css, pix/icon.svg et pix/monologo.svg, db/*,
  lang/fr et lang/en, classes/, templates/, backup/moodle2/, tests/, INSTALL.md.
  Pas de dossier amd/ à ce stade.

DÉPÔT (à la racine, en plus de ce qui s'y trouve déjà)
- README.md : badges (CI, Moodle, PHP, licence GPL v3+), présentation, schéma du circuit en
  texte (collecte → préremplissage → déclaration → vérification → sorties, avec qui agit à
  chaque étape), installation rapide, contrôle continu, points à connaître avant une mise en
  production, développement, licence.
- CHANGELOG.md : en-tête, section « Non publié », première section de version.
- .github/workflows/ci.yml, déclenché sur push vers main, pull_request et workflow_dispatch,
  permissions contents: read, deux jobs :
  · « Style Moodle » : PHP 8.2, composer global require moodlehq/moodle-cs,
    phpcs --standard=phpcs.xml -p.
  · « Moodle <branche> / PHP <version> / <base> » : moodle-plugin-ci ^4, fail-fast désactivé,
    trois combinaisons — MOODLE_405_STABLE / PHP 8.1 / pgsql (borne basse, sans couverture ni
    Behat) ; MOODLE_405_STABLE / PHP 8.3 / pgsql (couverture pcov, Behat) ;
    MOODLE_405_STABLE / PHP 8.3 / mariadb (sans couverture ni Behat). Services postgres:16 et
    mariadb:10.11 avec contrôle de santé. PHP : extensions pgsql, pdo_pgsql, mysqli, gd, intl,
    mbstring, soap, zip ; max_input_vars=5000, opcache.jit=disable (son avertissement sur la
    sortie d'erreur fait échouer moodle-plugin-ci).
    Étapes, chacune exécutée même si la précédente a échoué (if: !cancelled() et installation
    réussie) : install --plugin=mod/ose ; phplint ; validate ; savepoints ;
    phpdoc --max-warnings=0 ; mustache (sur la copie installée dans moodle/mod/ose, le
    vérificateur refusant les fichiers hors de son dossier) ; phpunit (avec --coverage-text
    --coverage-clover --coverage-pcov sur la combinaison mesurée, rapport Clover publié en
    artefact) ; behat --profile default avec MOODLE_START_BEHAT_SERVERS=NO et le serveur
    intégré de PHP (php -S localhost:8000 -t moodle), les scénarios n'utilisant pas JavaScript.
  Ajuster les branches si le point à arbitrer n° 5 donne une autre version de plateforme.

CAPABILITIES (db/access.php) — rôles standard de Moodle uniquement, aucun rôle à créer
(archétypes entre crochets ; manager les reçoit toutes)
- mod/ose:addinstance           ajouter l'activité à un cours [editingteacher]
- mod/ose:view                  voir l'activité [student, teacher, editingteacher]
- mod/ose:declare               agent : consulter et corriger sa propre déclaration [student]
- mod/ose:deposit               déposer les sources dont on est le déposant désigné [student, editingteacher]
- mod/ose:viewdepartment        lire les déclarations du département dont on est responsable [student]
- mod/ose:managesources         gestionnaire : valider, rejeter, relancer les sources et les API [editingteacher]
- mod/ose:prefill               gestionnaire : générer et publier le préremplissage [editingteacher]
- mod/ose:verify                gestionnaire : vérifier, décider, valider les déclarations [editingteacher]
- mod/ose:managecampaign        gestionnaire : créer, ouvrir, fermer, clôturer une campagne ; barèmes [editingteacher]
- mod/ose:managehr              RH : importer le SLE, modifier statut, quotité, congés [editingteacher]
- mod/ose:export                exports de paiement, tableau détaillé, CNECA [teacher, editingteacher]
- mod/ose:viewdashboard         direction : tableaux de bord agrégés [teacher, editingteacher]
- mod/ose:viewall               lire toutes les déclarations [teacher, editingteacher]
Rôles fonctionnels : agent = Étudiant (student) ; direction = Enseignant non éditeur (teacher) ;
gestionnaire, validateur et RH = Enseignant (editingteacher) ; administration = Manager.
Chef de service et responsable de département ne sont PAS des rôles : un enseignant-chercheur
est un agent qui peut, en plus, porter une responsabilité. mod/ose:deposit et
mod/ose:viewdepartment sont donc donnés à tous les agents, et une seule classe
(mod_ose\local\responsibility) répond, côté serveur, à « cette personne peut-elle déposer cette
source ? » (déposant désigné de la source, prompt 3) et « peut-elle lire cette déclaration ? »
(responsable du département de l'agent, table ose_dept_head — pas les groupes Moodle). Toute
page et toute fonction externe passe par elle ; la capability seule n'ouvre rien.
Fournis, dans INSTALL.md §2, le tableau « rôle Moodle | rôle fonctionnel | droits », le tableau
« capacité | objet | archétypes », la phrase « aucun rôle propre au module ne doit être créé »,
et la dérogation de permissions à poser si la RH ne doit pas avoir les droits du gestionnaire.

CAMPAGNE (table ose_campaign)
Champs : instance, libellé (« 2025-2026 »), date de début et de fin d'année universitaire, état,
dates d'échéance (collecte des sources, dépôt des déclarations, fin de vérification), état du
prévisionnel, identifiant de la campagne précédente, horodatages et auteur de chaque transition.

Machine à états du RÉALISÉ (transitions réservées à mod/ose:managecampaign, chacune journalisée,
avec un motif obligatoire pour tout retour en arrière) :
  1. preparation   référentiels et barèmes en cours de réglage
  2. collecte      dépôts des chefs de service ouverts, synchronisations API actives
  3. controle      collecte fermée ; préremplissage généré et contrôlé par le gestionnaire
  4. declaration   initiales publiées ; les agents corrigent et soumettent
  5. verification  déclarations fermées aux agents ; le gestionnaire vérifie et décide
  6. validee       toutes les déclarations validées ; OSE individuels et bilan de paiement produits
  7. cloturee      lecture seule définitive, archive figée
Retours autorisés : 2→1, 3→2, 4→3 (tant qu'aucune déclaration n'est soumise), 5→4 (réouverture
générale), 6→5. Aucun retour depuis 7.
Réouverture individuelle : le gestionnaire peut rouvrir la déclaration d'un seul agent en état 5,
avec une date limite propre.

Machine à états du PRÉVISIONNEL (indépendante) : ferme → ouvert → clos → repris.
« repris » signifie que le prévisionnel a servi à amorcer la campagne suivante.

CRÉATION D'UNE NOUVELLE CAMPAGNE (assistant en 4 étapes)
  a) libellé et dates ; b) copie des barèmes et listes de la campagne précédente (modifiable) ;
  c) reprise des référentiels (agents actifs, départements, instances et leurs membres, alias de
     noms, gabarits d'import, règles de classement Hyperplanning) ;
  d) reprise optionnelle de données d'amorçage : coordinations, organisations de visite et missions
     de l'année précédente, ainsi que les lignes du prévisionnel, toutes marquées « A confirmer ».
Une seule campagne peut se trouver dans les états 2 à 5 à un instant donné ; le prévisionnel de
la campagne N peut rester ouvert pendant la préparation de N+1.

JOURNAL (table ose_log) : toute transition, publication, décision, import, export et envoi est
enregistré (acteur, date, objet, détail JSON) et déclenche un événement Moodle.

PAGES D'ARRIVÉE (view.php redirige selon le rôle, après avoir enregistré la consultation)
- Agent : reste sur view.php — état de sa déclaration, échéance, accès à l'historique de ses
  campagnes. S'il porte une responsabilité, un encadré en tête le dit : sources attendues de
  lui avec l'état de chaque dépôt, lien vers les déclarations de son département. Les boutons
  « Mes dépôts » et « Mon département » n'apparaissent dans la barre que pour ceux qui ont
  quelque chose à y voir.
- Gestionnaire : frise des états de la campagne, compteurs (sources reçues / attendues,
  déclarations publiées, soumises, à vérifier, validées), actions de transition.
- Direction : tableaux de bord (page vide à ce stade, remplie au prompt 9).
Les pages prévues par les prompts suivants figurent déjà dans la barre de navigation, masquées
tant que leur script n'existe pas.

MISE EN FORME ET PRATIQUES
- Applique dès ce prompt tout ce que CLAUDE.md décrit : ordre des instructions d'une page,
  ose_render_navlinks, page sommaire administration.php, gabarits mod_ose/list_filters,
  mod_ose/actions et mod_ose/status_badge avec leurs classes de rendu, styles.css préfixé ose-.
  Ces briques servent à tous les prompts suivants : les écrire une fois, les tester.
- Frise des états : liste ordonnée dont chaque étape porte un badge (faite, en cours, à venir)
  et son libellé ; l'étape en cours est aussi dite en toutes lettres.
- Chaque transition : bouton → page de confirmation (ce qui va changer, motif si retour en
  arrière) → POST avec sesskey → mise à jour conditionnelle sur l'état de départ (deux
  gestionnaires ne peuvent pas faire avancer deux fois la campagne) → événement → redirection
  avec message.
- L'assistant de création est une suite de formulaires moodleform, une page par étape, avec
  retour en arrière sans perte.
- settings.php : avertissement tant que forcetimezone n'est pas réglé.
- Générateur de tests mod_ose_generator (create_campaign, transition), son pendant Behat, et
  behat_mod_ose.php qui résout les pages du module.
- INSTALL.md : sections 1 (installation), 2 (rôles et capacités, navigation), 3 (mise en place :
  cours, inscriptions, activité, première campagne), « Tests unitaires », « Licence ». Les
  sections des étapes suivantes s'ajouteront prompt après prompt.

CRITÈRES D'ACCEPTATION
- Le plugin s'installe, se désinstalle ; phpcs --standard=phpcs.xml sans écart ; les contrôles
  de moodle-plugin-ci passent (phplint, validate, savepoints, phpdoc sans avertissement,
  mustache) ; le workflow est vert sur les trois combinaisons.
- Tests PHPUnit de la machine à états : transitions permises et refusées, journalisation,
  transition concurrente refusée.
- Test Behat (sans JavaScript) : un gestionnaire crée une campagne, l'ouvre en collecte puis la
  ramène en préparation.
- Sauvegarde/restauration d'une instance avec deux campagnes sans perte (test PHPUnit).
- Chaque rôle arrive sur sa page et ne voit dans la barre que ce que ses capabilities et ses
  responsabilités permettent.
- Test : un agent sans responsabilité ne peut ni déposer ni lire la déclaration d'un collègue,
  malgré ses capabilities ; désigné déposant ou responsable, il le peut, dans ce seul périmètre ;
  la responsabilité retirée, il ne le peut plus.
- version.php, CHANGELOG.md, README.md et INSTALL.md à jour ; chaînes fr et en complètes.
```
