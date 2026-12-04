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
| Mes dépôts | `deposits.php` (à venir) | `mod/ose:deposit` et déposant désigné d'au moins une source |
| Mon département | `department.php` (à venir) | `mod/ose:viewdepartment` et responsable d'au moins un département |
| Sources | `sources.php` (à venir) | `mod/ose:managesources` |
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
| `tests/campaign_seeder_test.php` | Options de reprise par étape de l'assistant ; reprise des départements et des sources attendues |
| `tests/responsibility_test.php` | Un agent sans responsabilité ne dépose ni ne lit ; désigné, il le peut dans son seul périmètre ; la responsabilité retirée, il ne le peut plus |
| `tests/navigation_test.php` | Barre de navigation par rôle et par responsabilité ; frise des états ; filtres de liste ; boutons d'action et badges |
| `tests/backup_restore_test.php` | Sauvegarde et restauration d'une instance à deux campagnes, avec et sans données utilisateur ; suppression de l'instance |
| `tests/privacy_provider_test.php` | Contextes et utilisateurs ; export ; suppression d'un agent, d'un gestionnaire, de tous |
| `tests/lang_test.php` | Chaînes françaises et anglaises : mêmes clés, même ordre, mêmes variables ; chaque état a ses libellés |
| `tests/behat/campaign.feature` | Un gestionnaire crée une campagne, l'ouvre en collecte puis la ramène en préparation ; chaque rôle arrive sur sa page et ne voit que ce qui le concerne |

Les scénarios Behat n'utilisent pas JavaScript.

## Licence

GNU GPL v3 ou ultérieure. Voir le fichier `LICENSE` à la racine du dépôt.
