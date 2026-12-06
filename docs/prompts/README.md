# Prompts pour la création du module Moodle « OSE » (`mod_ose`)

Ces prompts transposent dans un module d'activité Moodle le processus OSE 2025-2026 aujourd'hui
réalisé avec R et Excel : collecte des sources → préremplissage → correction par l'agent →
vérification et validation → édition des OSE individuels → extraits pour la CNECA.

Ils imposent la mise en forme et les bonnes pratiques de StageCompagnon (`mod_stage`) : pages
rendues par le serveur, barre de navigation en boutons, listes filtrées, gabarits Mustache,
commentaires en français, style Moodle sans écart, contrôle continu sur trois combinaisons,
`INSTALL.md`, `CHANGELOG.md`, guides et rapports en LaTeX.

## Mode d'emploi

- Le **prompt 0** (contexte commun) est le fichier [`CLAUDE.md`](../../CLAUDE.md) à la racine du
  dépôt. Il est chargé d'office à chaque session : ne pas le recoller.
- Les **prompts 1 à 12** se lancent dans l'ordre, un par session, par exemple :
  « Exécute le prompt `docs/prompts/03-depot-des-sources.md` ». Chacun se termine par des
  critères d'acceptation ; ne passer au suivant que lorsqu'ils sont remplis.
- **Aucun calcul n'est codé** : formules, coefficients, plafonds et règles de validation se
  règlent dans l'administration du module (prompts 2 et 7). Les barèmes cités dans les prompts ne
  sont que le paramétrage initial 2025-2026.
- Les valeurs marquées **[À CONFIRMER]** sont des points que le code actuel ne tranche pas ou sur
  lesquels il se contredit. Les arbitrer avant de lancer le prompt concerné.
- Aucun nom de personne ne figure dans ces prompts : les cas particuliers nominatifs du code R
  deviennent des données paramétrables (alias, exclusions, exceptions).
- Les sessions de ce dépôt ne voient pas le dépôt StageCompagnon : ce qu'il faut en reprendre est
  écrit dans `CLAUDE.md` (sections « Mise en forme » et « Bonnes pratiques ») et rappelé, prompt
  par prompt, dans un paragraphe « MISE EN FORME ET PRATIQUES ».

| # | Prompt | Fichier |
|---|---|---|
| 0 | Contexte commun | [`CLAUDE.md`](../../CLAUDE.md) |
| 1 | Squelette du plugin, rôles et campagnes | [`01-squelette-roles-campagnes.md`](01-squelette-roles-campagnes.md) |
| 2 | Référentiels : agents, départements, barèmes, rapprochement des noms | [`02-referentiels.md`](02-referentiels.md) |
| 3 | Dépôt des sources par les chefs de service (imports) | [`03-depot-des-sources.md`](03-depot-des-sources.md) |
| 4 | Prise d'information par API (Hyperplanning, HAL, annuaire) | [`04-connecteurs.md`](04-connecteurs.md) |
| 5 | Préremplissage et publication des initiales | [`05-preremplissage.md`](05-preremplissage.md) |
| 6 | Correction par l'agent, réalisé et prévisionnel | [`06-declaration-agent.md`](06-declaration-agent.md) |
| 7 | Moteur de calcul (interpréteur de formules paramétrées) | [`07-moteur-de-calcul.md`](07-moteur-de-calcul.md) |
| 8 | Vérification, décisions et arbitrages du validateur | [`08-verification.md`](08-verification.md) |
| 9 | Bilan de paiement, OSE individuels et extraits CNECA | [`09-sorties.md`](09-sorties.md) |
| 9b | Référentiels d'activités : formations, missions, référents de stage, thèses | [`09b-referentiels-activites.md`](09b-referentiels-activites.md) |
| 9d | Tests de charge, audit de design, recopie de la ligne du dessus | [`09d-charge-design-recopie.md`](09d-charge-design-recopie.md) |
| 10a | Saisie par l'enseignant en collecte, prévisionnel amont validé par la direction | [`10a-saisie-enseignant-previsionnel.md`](10a-saisie-enseignant-previsionnel.md) |
| 10b | Réimport des sources sans écraser les modifications des agents, trace complète | [`10b-reimport-trace.md`](10b-reimport-trace.md) |
| 10c | Dossier permanent : formations et expertises hors campagne, conservées d'une année sur l'autre | [`10c-dossier-permanent.md`](10c-dossier-permanent.md) |
| 10d | Délai d'appel après le fichier définitif, gestion des appels par le gestionnaire | [`10d-appels.md`](10d-appels.md) |
| 10 | Historique, clôture, archivage et données personnelles | [`10-historique-cloture.md`](10-historique-cloture.md) |
| 11 | Recette par non-régression sur 2025-2026 | [`11-recette.md`](11-recette.md) |
| 12 | Guides et analyse avant mise en production | [`12-guides-et-analyse.md`](12-guides-et-analyse.md) |

## Ce que l'adaptation à StageCompagnon a changé

Le contenu métier des prompts (rubriques, barèmes B1 à B8, règles P1 à P5, états, circuits,
sorties) est inchangé. Sont modifiés :

| Sujet | Version d'origine | Version adaptée |
|---|---|---|
| Langue du code | Code, commentaires et identifiants en anglais | Identifiants en anglais, commentaires et blocs de documentation en français |
| JavaScript | Modules AMD ; grille à modification en place et enregistrement automatique | Pages utilisables sans JavaScript ; un seul module AMD, l'enregistrement en place de la grille de déclaration, en amélioration d'une grille qui s'enregistre aussi par bouton (prompt 6) |
| Rôles | Cinq rôles propres « … OSE » | Rôles standard de Moodle seulement ; déposer et suivre un département sont des responsabilités portées par des données |
| Onglets | Écrans organisés en onglets | Pages reliées par `tabtree` ou par une page sommaire « Administration » |
| Navigation | Tableau de bord unique adapté au rôle | Page d'arrivée par rôle et barre de navigation commune en boutons |
| Imports | Correspondance de colonnes mémorisée | Idem, plus gabarit, aperçu avant écriture et erreurs ligne par ligne partout |
| Courriels | Notifications par l'API Messages | Idem, textes personnalisables dans une page « Courriels » |
| Concurrence | Non traitée | Mise à jour conditionnelle et refus explicite d'une décision sur un état périmé |
| Documentation | `docs/recette.md` | `README.md`, `INSTALL.md`, `CHANGELOG.md` ; guides et rapports en LaTeX |
| Contrôle continu | `moodle-plugin-ci` | `phpcs` bloquant + `moodle-plugin-ci` sur trois combinaisons, couverture, Behat sans JavaScript |
| Prompt 12 | Absent | Guides par public avec captures rejouables ; analyse avant mise en production |

Deux écarts volontaires avec `mod_stage` : la logique vit dans des classes plutôt que dans un
`locallib.php` unique, et la grille de déclaration reçoit un module AMD.

## Points [À CONFIRMER]

> **[À CONFIRMER] B4** — le formulaire Excel applique +0,02 quand le module compte plus de 5
> enseignants de l'établissement, alors que le script `validation SSP.R` applique +0,2 pour le
> même critère. Le contexte commun retient 0,02 (formulaire). À arbitrer.
>
> **[À CONFIRMER] B2** — le formulaire Excel divise les heures de réunion par 4,1 et ajoute les
> heures de déplacement telles quelles ; les scripts de validation divisent par 4,2 et divisent
> aussi le déplacement par 4,2. Le contexte commun reproduit le formulaire ; si c'est la version
> des scripts qui fait foi, remplacer « 4,1 » par « 4,2 » et « + heures de déplacement » par
> « + heures de déplacement / 4,2 ».
>
> **[À CONFIRMER] B8** — le formulaire et le script de paiement ne calculent pas tout à fait de la
> même façon (traitement du TC été au-delà de 20 h, imputation des dérogatoires sur le service).
> Le prompt 9 retient la formule du script, qui a servi au paiement ; la synthèse B8 n'est
> qu'indicative pour l'agent.
>
> **[TRANCHÉ] B8, HC dérogatoires** — le jeu livré (0.23.0) calcule l'indicateur
> `hc_derogatoires` avec un plancher à zéro, que la règle B8 n'écrit pas, et compte les congés
> spéciaux (Cg) dans la couverture du service, comme le bilan de paiement :
> `MAX(0; eqtd_derogatoires - MAX(0; obligation_service - total_sous_plafond - eqtd_conges))`.
> La synthèse de l'agent donne ainsi le même chiffre que le paiement. Le TC été reste un
> indicateur à part (`tc_ete_hc`). Tout autre choix se règle dans le paramétrage de la campagne.
>
> **[TRANCHÉ] R5, barème après validation** — option A : la validation de la campagne fige les
> jeux validé et initial sur la version du paramétrage en vigueur (`ose_campaign.frozenversion`).
>
> **[À CONFIRMER] PRAG** — le script crédite d'office aux PRAG une ligne « service de base » de
> 484 eqTD et écarte leurs heures d'enseignement de la vérification. Le prompt 8 en fait un
> arbitrage manuel de type « forfait ».

## Points à arbitrer avant de lancer les prompts

| # | Question | Où |
|---|---|---|
| 1 | Majoration de coordination pour plus de 5 enseignants : 0,02 (formulaire) ou 0,2 (script) ? | B4 |
| 2 | Réunions : diviseur 4,1 ou 4,2, et déplacement ajouté tel quel ou divisé par 4,2 ? | B2 |
| 3 | Formule de paiement : celle du script (retenue) ou celle de la feuille « Statut » du formulaire ? | B8, prompt 9 |
| 4 | PRAG : forfait de service de 484 eqTD et heures non vérifiées — règle générale ou arbitrage manuel (retenu) ? | prompt 8 |
| 5 | Version de Moodle de la plateforme et disponibilité du service web Hyperplanning. | prompts 0 et 4 |
| 6 | Quels circuits dérogatoires sont payés par l'établissement, et lesquels sont seulement affichés ? | prompts 8 et 9 |
| 7 | Table cursus → niveau (Licence, Master, Doctorat) du tableau CNECA : aujourd'hui tout est « Master » par défaut. | prompt 9 |
| 8 | Une instance unique du module pour toutes les campagnes (retenu) ou une instance par année ? | prompt 1 |
| 9 | Le responsable de département doit-il voir les déclarations de son département, ou seulement leur état ? | prompt 6 |
| 10 | Qui a le droit de modifier le paramétrage des calculs (gestionnaire seul, ou validation par un second rôle) ? | prompt 2 |

## Points arbitrés

| Question | Décision | Où |
|---|---|---|
| Rôles propres au module ou rôles standard de Moodle ? | Rôles standard uniquement : un enseignant-chercheur peut avoir une responsabilité particulière qui lui permet de déposer, ce n'est pas un rôle à part. | `CLAUDE.md` « Rôles », prompts 1 et 3 |
| Grille de déclaration : bouton seul ou enregistrement en place ? | Enregistrement en place par module AMD dès la première version, le bouton restant disponible. | prompt 6 |
