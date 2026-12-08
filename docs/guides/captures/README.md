# Captures d'écran des guides

Les images de `docs/guides/images/` ne sont jamais faites à la main. Deux outils les produisent :

| Fichier | Rôle |
|---|---|
| `demo_data.php` | Peuple un Moodle vide avec un établissement fictif, étape par étape. |
| `plan.json` | Liste des captures : fichier, étape, compte, page, cadrage. |
| `shot.js` | Lit le plan et prend les captures d'une étape avec Chromium (Playwright). |

Quand l'interface change, relancez les deux outils, puis recompilez les guides.

## 1. Monter le site de démonstration

1. Installez un Moodle 4.5 vide, avec PostgreSQL ou MariaDB, et copiez `mod/ose` dans son
   dossier `mod/`.
2. Installez-le directement en français : le paquet de langue est alors téléchargé par
   l'installateur.

   ```sh
   php admin/cli/install_database.php --lang=fr --agree-license \
       --adminpass='Demo-2026!' --adminemail=admin@example.com \
       --fullname="Établissement fictif" --shortname=DEMO
   ```

   Sur un site déjà installé en anglais : *Administration du site → Langue → Paquets de
   langue*, installez « Français (fr) », puis choisissez-le comme langue par défaut.
3. Le site est servi en HTTP local : ajoutez `$CFG->cookiesecure = false;` à `config.php`, sinon
   la connexion échoue.
4. Servez le site, par exemple avec le serveur intégré de PHP :

   ```sh
   php -S 127.0.0.1:8124 -t /chemin/vers/moodle
   ```

   `$CFG->wwwroot` doit être `http://127.0.0.1:8124`.

## 2. Les quatre étapes

`demo_data.php` se joue en quatre étapes, dans l'ordre, sur le même site. Chaque étape fait
avancer la campagne 2026-2027 ; aucune n'est prévue pour être rejouée.

| Étape | État du site après l'étape |
|---|---|
| `base` | Comptes, cours, activité ; campagne 2025-2026 close ; campagne 2026-2027 en collecte avec ses sources attendues, un dépôt à contrôler, un dépôt rejeté, une mission et un conseil. |
| `declaration` | Dépôts acceptés, préremplissage généré et publié ; quatre déclarations corrigées et soumises. |
| `verification` | Déclarations fermées, validation d'office, décisions, une demande de confirmation, un arbitrage de congé. |
| `validee` | Agents validés, OSE individuels mis à disposition, un appel déposé. |

Les identifiants utiles aux adresses du plan (`{cmid}`, `{agent_cdurand}`, `{def_S8}`,
`{requestid}`…) sont écrits dans `ose_demo_ids.json`, à la racine du dossier de données de
Moodle (option `--ids` pour un autre chemin).

Comptes, tous fictifs, mot de passe commun `Demo-2026!` :

| Compte | Rôle | Dans les guides |
|---|---|---|
| `gestion` | Enseignant | Gestionnaire et validateur (guide de paramétrage) |
| `rh` | Enseignant | RH |
| `direction` | Enseignant non éditeur | Tableaux de bord |
| `abelier`, `ghuet` | Étudiant | Déposants et responsables de département (guide du chef de service) |
| `nperrin`, `cdurand` | Étudiant | Agents (guide de l'agent) |
| `ijoly`, `klenoir`, `lmoreau`, `mnavarro`, `oquentin`, `svidal` | Étudiant | Autres agents |

## 3. Prendre les captures

Les captures d'une étape se prennent juste après elle, avant de jouer la suivante :

```sh
M=/chemin/vers/moodle
for step in base declaration verification validee; do
    php docs/guides/captures/demo_data.php $M/config.php --step=$step
    php $M/admin/cli/purge_caches.php
    node docs/guides/captures/shot.js --base=http://127.0.0.1:8124 --step=$step \
        --ids=/chemin/vers/moodledata/ose_demo_ids.json
done
```

`shot.js` a besoin de Playwright et de Chromium (`require('playwright')`). Les images sont
prises à la résolution double et enregistrées en JPEG (`.jpg` dans le plan) ou en PNG.
`--only=fichier.jpg` refait une seule capture, sur un site resté à l'étape voulue.

Champs d'une entrée de `plan.json` :

| Champ | Sens |
|---|---|
| `file` | Nom de l'image, préfixé par le guide : `par-`, `agent-`, `chef-`. |
| `step` | Étape de `demo_data.php` après laquelle la prendre. |
| `user` | Compte connecté. |
| `url` | Page, avec les identifiants entre accolades. |
| `selector` | Zone cadrée (par défaut `#page`). |
| `maxheight` | Hauteur maximale en pixels CSS (par défaut 1000) : le haut de la page. |
| `actions` | Gestes avant la prise : `fill`, `select`, `click`. |
| `wait` | Texte à attendre avant la prise. |
| `hide` | Sélecteur CSS des blocs à masquer sur cette capture. |

Pour garder un site à une étape donnée et refaire des captures plus tard, sauvegardez la base
et le dossier de données après chaque étape (`pg_dump`, `tar`), puis restaurez-les.

## 4. Recompiler les guides

```sh
cd docs/guides
latexmk -pdf guide-parametrage.tex guide-agent.tex guide-chef-de-service.tex
```

Sans `latexmk`, lancez `pdflatex` deux fois par guide. Les PDF sont versionnés à côté de leur
source. Chaque guide cite ses captures par `\capture{fichier}{légende}` ; une capture citée qui
manque arrête la compilation.
