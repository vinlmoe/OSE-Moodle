# Rejeu du préremplissage 2025-2026

Scripts du rapport `../preremplissage-2025-2026.tex`. Ils lisent les fichiers réels de la
campagne : le dossier de travail (`OSE_WORK`) doit rester **hors du dépôt**, et rien de ce qu'il
contient ne doit être versionné.

| Fichier | Rôle |
|---|---|
| `prepare.py` | Liste des agents retenue par R, composition des instances au format S7, plan de dépôt |
| `replay.php` | Rejeu sur un Moodle de test : campagne, comptes, agents, SLE, dépôts, rapprochement, génération, contrôles, publication |
| `hp_rules_r.json` | Règles de classement Hyperplanning transcrites de la cascade du traitement R |
| `compare_cours.py` | Heures d'enseignement : comparaison ligne à ligne avec la feuille « Cours » de R |
| `compare_rub.py` | Réunions, encadrement, coordination, missions : comparaison par agent |

## Rejouer

Sur un Moodle de test **vierge** (le script crée et supprime son propre cours), avec
`$CFG->noemailever = true` :

```sh
export MOODLE=/chemin/vers/moodle OSE_SRC=/chemin/vers/OSE2526 OSE_WORK=/tmp/rejeu
export HPRULES=$PWD/hp_rules_r.json   # sans cette variable : jeu de règles livré
python3 prepare.py
for step in setup agents sources resolve generate dump controls; do php replay.php $step; done
python3 compare_cours.py
python3 compare_rub.py
```
