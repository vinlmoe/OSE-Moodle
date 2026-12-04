# Prompt 11 — Recette par non-régression sur 2025-2026

```text
Mets en place la recette de mod_ose en rejouant la campagne 2025-2026 et en comparant le résultat
au traitement R/Excel de référence. Je te fournirai des données anonymisées ; n'utilise aucune
donnée nominative réelle dans le dépôt de code ni dans les jeux de test.

ÉTAPES
1. Écris un outil en ligne de commande (mod/ose/cli/anonymise.php) qui remplace noms, prénoms,
   courriels, étudiants et titres par des valeurs fictives stables, dans : l'extraction
   Hyperplanning, la liste des enseignants et le SLE, les classeurs sources, les déclarations
   initiales et déposées (formulaire historique à 13 feuilles), les classeurs de décisions, le
   tableau détaillé et le bilan de paiement.
2. Écris mod/ose/cli/replay.php qui, sur une instance de test : crée la campagne avec les
   barèmes 2025-2026, importe les sources, génère le préremplissage, importe les déclarations
   déposées, applique les décisions et arbitrages, puis produit bilan et tableaux CNECA.
3. Produis un rapport de comparaison avec la référence, à trois niveaux :
   a) préremplissage : nombre de lignes et eqTD par agent et par rubrique ;
   b) validation : circuit de chaque ligne ;
   c) paiement : chaque colonne du bilan par agent.
   Tolérance de 0,01 eqTD. Chaque écart est classé : « anomalie du plugin », « point
   [À CONFIRMER] tranché différemment », « règle particulière laissée au validateur » (attendu),
   ou « correction d'un défaut du traitement de référence ».
4. Défauts connus du traitement de référence à NE PAS reproduire, et à lister dans le rapport :
   - lignes de coordination et de visite comptées alors qu'elles étaient déclarées non réalisées ;
   - plusieurs dépôts d'un même agent lus ensemble au lieu du dernier seulement ;
   - ligne restant validée après une nouvelle passe qui ne la valide plus ;
   - statut PCEA absent du barème de service du script ;
   - rapprochement de noms par égalité stricte dans certaines jointures.
5. Fournis un guide de recette utilisateur : un scénario pas à pas par rôle (agent, chef de
   service, gestionnaire/validateur, RH, direction), sur le jeu anonymisé.

MISE EN FORME ET PRATIQUES
- Les deux outils en ligne de commande suivent le modèle des scripts CLI de Moodle
  (define('CLI_SCRIPT', true), cli_get_params, --help, codes de retour) ; replay.php refuse de
  tourner sur un site qui n'est pas vide de campagne OSE, sauf option explicite.
- anonymise.php : correspondance stable (le même nom donne toujours le même nom fictif, d'un
  fichier à l'autre) tenue dans un fichier que l'outil écrit hors du dépôt ; les fichiers
  d'entrée ne sont jamais modifiés ; la sortie est contrôlée par une passe qui recherche les
  noms d'origine restants et échoue s'il en reste.
- Les données, même anonymisées, ne sont pas versionnées : dossier de travail hors du dépôt,
  chemin passé en argument, entrée correspondante dans .gitignore. Seul un petit jeu
  entièrement fictif, écrit à la main, vit dans mod/ose/tests/fixtures/ pour les tests.
- Le rapport de comparaison est produit en deux formes : un xlsx des écarts ligne à ligne
  (hors dépôt) et un rapport LaTeX versionné, docs/audit/recette-2025-2026.tex, sans aucun nom
  — objet et méthode, résultats par niveau (compteurs par classe d'écart), défauts de la
  référence non reproduits, écarts restants avec la décision qui les explique, limites.
  Les scripts qui ont servi sont rangés à côté (docs/audit/recette/, avec un README.md qui dit
  comment rejouer).
- Le guide de recette est un guide LaTeX, docs/guides/guide-recette.tex, sur guide-commun.sty :
  page de garde, historique des versions, une section par rôle, étapes numérotées avec le
  chemin (\chemin), le bouton (\bouton), le résultat attendu et une case à cocher ; comptes de
  démonstration fictifs. Compilation : latexmk -pdf ; le PDF est versionné à côté de sa source.
- Tout défaut du plugin révélé par le rejeu est corrigé avec son test de régression PHPUnit,
  dans un fichier tests/recette_regression_test.php, et consigné au CHANGELOG.
- Les défauts de la référence à ne pas reproduire ont chacun un test qui prouve que le plugin
  ne les reproduit pas.

CRITÈRES D'ACCEPTATION
- Le rejeu complet s'exécute en une commande et produit le rapport.
- Aucun écart classé « anomalie du plugin ».
- Chaque écart restant est expliqué et rattaché à une décision de ma part.
- Aucun nom réel dans le dépôt : la passe de contrôle de l'anonymisation tourne aussi sur
  l'arbre du dépôt et ne trouve rien.
- Le rapport et le guide compilent sans erreur ; phpcs sans écart ; CHANGELOG.md à jour.
```
