# Prompt 12 — Guides et analyse avant mise en production

Ce prompt n'existait pas dans la série d'origine. Il transpose ce qui a été fait pour
StageCompagnon avant sa mise en production : des guides par public avec captures d'écran
rejouables, et une analyse du module jouée sur un Moodle réel.

```text
Prépare la mise en production de mod_ose : guides des utilisateurs, puis analyse et tests du
module. Aucun développement nouveau dans ce prompt, hors correction des défauts trouvés.

1. SITE DE DÉMONSTRATION ET CAPTURES (docs/guides/captures/)
- demo_data.php (script CLI, argument : chemin du config.php) : sur un Moodle vide, crée
  l'établissement fictif, le cours, l'activité OSE, les comptes (un gestionnaire, une RH, une
  direction, deux chefs de service, une dizaine d'agents des quatre statuts et des deux campus,
  tous fictifs), une campagne close et une campagne en cours avec ses sources, son
  préremplissage, des déclarations à divers états, des décisions et un arbitrage. Mot de passe
  commun affiché à la fin. Non prévu pour être rejoué sur un site peuplé.
- plan.json : la liste des captures — nom du fichier, compte, page, largeur, zone à cadrer,
  texte à attendre avant la prise. shot.js (Playwright, Chromium) lit le plan et écrit les
  images dans docs/guides/images/, numérotées dans l'ordre des guides.
- README.md : comment monter le site, installer le paquet de langue français et refaire les
  captures. Quand l'interface change, on relance les deux outils et on recompile.

2. GUIDES (docs/guides/, LaTeX, guide-commun.sty)
- guide-parametrage.tex — gestionnaire, RH, administrateurs : mise en place, rôles, campagne,
  référentiels, paramétrage des calculs et langage de formules, sources attendues, connecteurs,
  préremplissage et publication, vérification et arbitrages, sorties, clôture, nouvelle
  campagne, courriels.
- guide-agent.tex — agents : lire sa déclaration, corriger, ajouter, prévisionnel, soumettre,
  répondre à une demande de confirmation, lire son OSE validé et son tableau CNECA, réclamer.
- guide-chef-de-service.tex — chefs de service et responsables de département : déposer une
  source, lire le rapport d'analyse, corriger un dépôt rejeté, suivre son département.
- Chaque guide : \titreguide, \versionguide, \dateguide, \versionose ; page de garde ; table des
  matières ; tableau « Historique des versions » ; une capture par étape importante (\capture),
  chemins (\chemin), boutons (\bouton), états (\statut), encadrés astuce et attention, textes
  des courriels (courriel). Phrases courtes, à la deuxième personne du pluriel, une action par
  étape. PDF compilé (latexmk -pdf) versionné à côté de sa source ; le README les présente dans
  un tableau « guide | public | contenu ».

3. ANALYSE AVANT MISE EN PRODUCTION (docs/audit/, rapports LaTeX, scripts rangés à côté)
Jouée sur un Moodle réel de la version déployée, PostgreSQL puis MariaDB. Chaque rapport dit
ce qui a été joué, ce qui a été seulement relu et ce qui n'a pas été contrôlé ; chaque défaut
est classé (critique, majeur, mineur), reproduit par un test quand c'est possible, et le
rapport se termine par les corrections apportées et leur version.
- analyse-avant-production.tex : style, syntaxe, PHPUnit, Behat, mises à niveau depuis chaque
  version publiée, parcours dans un navigateur ; relecture de sécurité (capabilities de chaque
  page et de chaque fonction externe, sesskey, accès aux fichiers, données d'absence, page
  publique de vérification CNECA, appels sortants, interpréteur de formules) ; relecture de la
  machine à états et de l'immuabilité (initiale, campagne clôturée).
- test-des-parcours.tex : un script de navigateur par parcours et par rôle (docs/audit/parcours/),
  y compris les refus attendus (accès à la déclaration d'autrui, écriture en campagne close).
- test-de-concurrence.tex : deux validateurs sur la même ligne, deux gestionnaires sur la même
  transition, deux publications simultanées, enregistrement de l'agent pendant un complément de
  source, paramétrage enregistré à deux.
- test-de-pannes.tex : coupure de la base et arrêt du processus au milieu de la génération, de
  la publication, de la validation d'office, d'un export, de la clôture ; reprise sans doublon,
  sans envoi répété, sans état intermédiaire visible.
- test-de-charge.tex : campagne de 300 agents et 60 000 lignes — temps et mémoire de la
  génération, du recalcul complet, de la file de vérification, du bilan et de ses exports ;
  requêtes les plus coûteuses et index ajoutés.

MISE EN FORME ET PRATIQUES
- Un rapport ne corrige rien dans le même commit que son constat : d'abord le rapport et les
  tests qui reproduisent les défauts, puis les corrections, chacune avec son test de
  régression, puis la dernière section du rapport et le CHANGELOG.
- La version publiée à l'issue de ce prompt passe $plugin->maturity à MATURITY_STABLE si aucun
  défaut critique ou majeur ne reste ouvert ; sinon elle reste en MATURITY_BETA et le rapport
  dit pourquoi.
- Aucune capture, aucun journal de test, aucun rapport ne contient de nom réel.

CRITÈRES D'ACCEPTATION
- Les trois guides compilent sans erreur ni référence manquante ; chaque capture citée existe
  et a été produite par les outils, pas à la main.
- Chaque rapport compile, cite la version et le commit examinés, et se termine par l'état des
  corrections.
- Aucun défaut critique ou majeur ouvert ; chaque défaut corrigé a son test de régression.
- Contrôle continu vert sur les trois combinaisons ; version.php, CHANGELOG.md, README.md et
  INSTALL.md à jour.
```
