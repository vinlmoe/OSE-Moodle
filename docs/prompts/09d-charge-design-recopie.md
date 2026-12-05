# Prompt 9d — Tests de charge, audit de design, recopie de la ligne du dessus

```text
Vérifie mod_ose sous un volume réaliste et corrige ce que la vérification trouve.

1. JEU DE CHARGE
Script CLI tests/load/generate.php (mode développeur exigé) : un cours, 300 agents dans 10
départements, 200 lignes d'enseignement par agent aux valeurs de liste lues dans le paramétrage,
un lot de source accepté, des missions (dont partagées), référents et thèses ; recalcul, dépôt,
vérification, validation, au choix jusqu'à la campagne validée et aux OSE mis à disposition.

2. INVARIANTS
Script CLI tests/load/check.php --campaignid=N, code de sortie non nul au moindre écart : lignes
sans eqTD, orphelines ou en double ; valeurs hors des listes ; suivi de vérification ; bilan
(colonnes = retenu = lignes retenues) ; charges du tableau de bord ; missions au-delà de 100 % ;
totaux RIPEC C2 ; instantanés.

3. PARCOURS DES PAGES
Script Node/Playwright tests/load/audit.js : parcours des liens du module par rôle ; temps
serveur, requêtes, mémoire, erreurs PHP et JavaScript, exceptions ; débordement sur bureau et
téléphone, cibles tactiles < 24 px, règles WCAG 2.1 A/AA d'axe-core ; refus attendu à un point
d'entrée, signalé s'il est atteint par un lien ; téléchargements notés sans être audités.
Rapport Markdown et JSON ; seuils en option (1 s, 300 requêtes).

4. CORRECTIONS
Toute page au-delà des seuils, tout écart d'invariant et toute règle WCAG en échec trouvés sont
corrigés, ou expliqués dans le rapport s'ils viennent du cœur de Moodle.

5. RECOPIE DE LA LIGNE DU DESSUS
Grille de saisie en ligne : bouton « Recopier » par ligne, qui remplit les cellules vides avec la
ligne du dessus sans rien écraser ; avec JavaScript sur place (annonce pour lecteur d'écran) et
Ctrl+D recopie la cellule du dessus ; sans JavaScript, ou ligne du dessus sur la page précédente,
le serveur fait la même chose.

CRITÈRES D'ACCEPTATION
- check.php sans écart sur le jeu de charge ; audit sans erreur ni page au-delà des seuils.
- Le tableau de bord par département donne les mêmes chiffres qu'avant, plus vite.
- Recopie : test unitaire (cellules vides seules, page précédente) et scénario Behat.
- phpcs sans écart, suite verte, version.php, INSTALL.md et CHANGELOG.md à jour.
```
