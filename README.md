# OSE — obligations de service des enseignants (`mod_ose`)

[![CI](https://github.com/vinlmoe/OSE-Moodle/actions/workflows/ci.yml/badge.svg)](https://github.com/vinlmoe/OSE-Moodle/actions/workflows/ci.yml)
![Moodle 4.5+](https://img.shields.io/badge/Moodle-4.5%2B-orange)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-blue)
[![Licence GPL v3+](https://img.shields.io/badge/licence-GPL%20v3%2B-green)](LICENSE)

Module d'activité Moodle qui porte, année après année, la campagne des obligations de service
des enseignants d'un établissement : collecte des sources auprès des services, préremplissage
des déclarations, correction par chaque agent, vérification par le gestionnaire, puis édition
des états individuels, du bilan de paiement et des extraits demandés par la tutelle.

Aucun calcul n'est écrit dans le code : formules, coefficients, plafonds et règles de
vérification se règlent dans l'administration du module.

## État d'avancement

Le module se construit prompt après prompt (voir [`docs/prompts`](docs/prompts/README.md)).
La version 0.1.0 pose le socle : instance, rôles et capacités, campagnes et leurs deux machines
à états, assistant de création, journal, pages d'arrivée par rôle, sauvegarde et restauration,
confidentialité. La version 0.2.0 ajoute les référentiels : agents, imports de la liste des
enseignants et du SLE, départements, rapprochement des noms, et le paramétrage des calculs
(listes, variables, tables, rubriques, formules) avec banc d'essai, simulation et versions. La
version 0.3.0 ajoute la collecte des sources : douze types de source, dépôt par gabarit, fichier
ou grille en ligne, analyse, lots acceptés ou rejetés, courriels aux déposants. La version 0.4.0
ajoute les connecteurs : emploi du temps (fichier d'extraction et règles de classement),
publications, point d'extension pour l'annuaire. La version 0.4.1 refait la grille en ligne
(correction et ajout de lignes sur le dépôt en vigueur, vérification avant dépôt) et ajoute la
réattribution des lignes attribuées à tort. La version 0.4.2 ajoute les listes filtrées au
clavier dans la grille et fait de la réattribution une proposition : l'enseignant propose, le
collègue concerné confirme, le gestionnaire arbitre en cas de désaccord ; un cours peut revenir
à plusieurs enseignants. La version 0.5.0 ajoute le préremplissage : génération reprenable à
partir des lots acceptés, identifiants de ligne stables, propositions d'arbitrage P1 à P5,
contrôles avant publication, publication d'un instantané initial immuable avec notification,
complément après publication. La version 0.6.0 ajoute la déclaration des agents : grille
éditable qui s'enregistre cellule par cellule, détail et ajout de lignes, export et import xlsx,
soumission avec attestation, rappels avant l'échéance, lecture par les responsables de
département, synthèse du prévisionnel. La version 0.7.0 ajoute le moteur de calcul : langage de formules
exact et borné, sans règle métier dans le code, plafonds et indicateurs de synthèse par agent,
trois jeux de résultats (initial, déclaré, validé), recalcul complet reprenable avec rapport
avant/après à confirmer. La version 0.8.0 ajoute la vérification : rapprochement de la
déclaration et de l'initiale, validation d'office paramétrée, décisions du validateur,
demandes de confirmation, arbitrages manuels et clôture par agent. La version 0.9.0 ajoute les
sorties : bilan de paiement paramétré et son export, OSE individuel validé (page, PDF,
notification, appels), tableau CNECA avec code de vérification, tableaux de bord et
exports groupés. La version 0.14.0 ajoute l'extrait annuel HTML, autonome et sauvegardable, à
l'en-tête de l'établissement, avec le tableau CNECA conforme en image filigranée (logo et texte). La
version 0.15.0 ajoute le dossier permanent : formations et expertises déclarées à tout moment, par
l'agent ou la direction, conservées d'une année sur l'autre et tracées ; depuis la 0.15.1, une
entrée validée par la direction n'est plus modifiable que par elle. La version 0.16.0 ajoute le
délai d'appel après le fichier définitif, géré par le gestionnaire : au-delà, l'OSE est
définitif, sans retour possible. La clôture
vient avec le prompt 10.

## Le circuit

```text
 1. Préparation   gestionnaire      référentiels et barèmes de la campagne
        │
 2. Collecte      déposants         chaque source attendue est déposée par la personne désignée
        │         gestionnaire      contrôle, accepte ou rejette chaque dépôt
        │
 3. Contrôle      gestionnaire      génère le préremplissage et le relit
        │
 4. Déclaration   agents            corrigent, complètent et soumettent leur déclaration
        │         resp. de dép.     suivent, en lecture, les déclarations de leur département
        │
 5. Vérification  gestionnaire      vérifie, décide, valide ; peut rouvrir une déclaration
        │
 6. Validée       gestionnaire      états individuels, bilan de paiement, extraits
        │         direction         tableaux de bord
        │
 7. Clôturée      —                 lecture seule définitive, archive figée
```

Le prévisionnel de l'année suivante suit sa propre machine, indépendante : fermé → ouvert →
clos → repris.

Déposant et responsable de département ne sont pas des rôles : ce sont des responsabilités
portées par des données (déposant désigné d'une source, responsable d'un département). Le module
n'utilise que les rôles standard de Moodle.

## Installation rapide

1. Copier le dossier `mod/ose` dans le dossier `mod/` de Moodle (4.5 ou plus récent).
2. Se connecter en administrateur et terminer la mise à jour proposée, ou lancer
   `php admin/cli/upgrade.php`.
3. Créer un cours, y inscrire les personnes avec les rôles standard, ajouter l'activité
   « OSE » puis créer la première campagne.

Le détail (rôles, capacités, mise en place, tests) est dans [`mod/ose/INSTALL.md`](mod/ose/INSTALL.md).

## Contrôle continu

Le workflow [`ci.yml`](.github/workflows/ci.yml) s'exécute à chaque `push` sur `main` et à chaque
demande de fusion :

- **Style Moodle** : `phpcs --standard=phpcs.xml` (`moodlehq/moodle-cs` 3.9 ou plus récent),
  bloquant, sans écart toléré.
- **moodle-plugin-ci** sur trois combinaisons — Moodle 4.5 / PHP 8.1 / PostgreSQL (borne basse),
  Moodle 4.5 / PHP 8.3 / PostgreSQL (couverture et Behat), Moodle 4.5 / PHP 8.3 / MariaDB :
  `phplint`, `validate`, `savepoints`, `phpdoc`, `mustache`, `grunt`, `phpunit`, `behat`
  (navigateur Chrome pour les scénarios `@javascript`). L'extension PHP BCMath est installée
  pour que les tests comparent les deux calculs décimaux du module (par BCMath et par entiers) ;
  le module lui-même n'en a pas besoin.

## Avant une mise en production

- Régler le fuseau horaire de la plateforme et le forcer (`forcetimezone`) : les échéances sont
  des dates ; la page de réglages du module affiche un avertissement tant que ce n'est pas fait.
- Une seule instance du module pour l'établissement : elle contient toutes les campagnes, et les
  reprises d'une année sur l'autre en dépendent.
- Ne créer aucun rôle propre au module ; si la RH ne doit pas avoir les droits du gestionnaire,
  poser la dérogation décrite dans `INSTALL.md` §2.
- Données personnelles : congés spéciaux, arrêts et motifs des arbitrages ne sont lus que par
  l'agent, le validateur (`mod/ose:verify`) et la RH (`mod/ose:managehr`) ; le responsable de
  département lit l'OSE d'un collègue sans eux, et seulement après sa mise à disposition
  (`INSTALL.md` §9).
- Sauvegarde : avec les données utilisateur, elle emporte les résultats enregistrés et l'état
  des connecteurs, ce qui permet de restaurer une campagne clôturée telle qu'elle a été close.
- Ce qui sort de Moodle : le connecteur des publications envoie à l'archive ouverte le code de
  la collection et, pour la requête par auteur, le prénom et le nom de l'agent ; le connecteur
  de l'emploi du temps n'envoie rien d'autre qu'une demande vérifiant que l'adresse répond. Rien
  ne sort tant que les réglages des connecteurs sont vides (`INSTALL.md` §7).
- Le module est en version alpha : il ne permet pas encore de mener une campagne jusqu'au bout.

## Guides

Trois guides par public, en LaTeX, avec leur PDF à côté, dans [`docs/guides/`](docs/guides/) :

| Guide | Public | Contenu |
|---|---|---|
| [Paramétrage et campagne](docs/guides/guide-parametrage.pdf) | Gestionnaire, RH, administrateurs | Mise en place et rôles, campagnes, référentiels, paramétrage des calculs et langage de formules, sources attendues, connecteurs, collecte, préremplissage et publication, vérification et arbitrages, sorties, appels, clôture, courriels, journal |
| [Agent](docs/guides/guide-agent.pdf) | Enseignants soumis aux OSE | Lire sa déclaration, corriger, ajouter, prévisionnel, dossier permanent, soumettre, répondre à une demande de confirmation, lire son OSE validé et son tableau CNECA, faire appel |
| [Chef de service](docs/guides/guide-chef-de-service.pdf) | Déposants de sources, responsables de département | Déposer une source, saisir en ligne, lire le rapport d'analyse, corriger un dépôt rejeté, suivre son département |

Les captures d'écran sont produites par un site de démonstration fictif et un navigateur piloté
([`docs/guides/captures/`](docs/guides/captures/README.md)) : quand l'interface change, on relance
les outils et on recompile.

## Développement

- Identifiants en anglais, commentaires et blocs de documentation en français.
- Style Moodle : `phpcs --standard=phpcs.xml` (standard `moodle` de `moodlehq/moodle-cs`).
- Tests : `vendor/bin/phpunit --testsuite mod_ose_testsuite` et
  `vendor/bin/behat --tags=@mod_ose` depuis un Moodle où le module est installé.
- Les conventions complètes sont dans [`CLAUDE.md`](CLAUDE.md) ; l'historique dans
  [`CHANGELOG.md`](CHANGELOG.md).

## Licence

GNU GPL v3 ou ultérieure — voir [`LICENSE`](LICENSE).
