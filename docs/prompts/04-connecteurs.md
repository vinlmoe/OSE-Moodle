# Prompt 4 — Prise d'information par API (Hyperplanning, HAL, annuaire)

```text
Implémente les connecteurs de mod_ose. Chaque connecteur est une classe implémentant l'interface
mod_ose\local\connector\connector (test_connection, fetch, map), paramétrée dans settings.php
(URL, identifiants en admin_setting_configpasswordunmask), exécutée par une tâche planifiée
désactivable et par un bouton « synchroniser maintenant ». Chaque exécution crée un lot de source
(prompt 3) soumis au même cycle de contrôle et d'acceptation, conserve la réponse brute en cache,
et retombe sur le dernier cache valide si le service est indisponible, avec un avertissement.

C1. HYPERPLANNING (emploi du temps)
- Source principale : le service web d'Hyperplanning. Avant de coder, lis la documentation de la
  version installée dans l'établissement et demande-moi l'URL du service, le compte technique et
  la liste des opérations disponibles. N'invente aucun nom d'opération.
- Solution de repli obligatoire : import du fichier « Extraction HP » (xlsx) dont les colonnes sont
  Durée, « Du-Au sur la période », Place, Public, Matière, Enseignant, « Salle / véhicule », Mémo.
  Les deux voies alimentent la même structure normalisée : identifiant source, date, créneau,
  durée, matière, mémo, public, salle, liste d'enseignants.
- Traitements à reproduire à l'import du fichier :
  · Durée « 1h30 » → 1,5 h.
  · « Du-Au sur la période » : date simple (« 12 sept. 2025 »), numéro de série Excel, ou une ou
    plusieurs plages séparées par « - » (« 12 sept. au 28 nov. 2025 »). Une plage est développée
    en une séance tous les 7 jours du début à la fin ; si le mois de début est postérieur au mois
    de fin, le début appartient à l'année précédente. Les mois sont en français, abrégés ou non.
  · Une ligne est exploitable si : date extraite, 0 < durée < 24 h, créneau horaire présent.
    Les autres vont dans le contrôle « lignes non retenues » avec leur motif (« Date non extraite »,
    « Durée non exploitable », « Créneau sans heure »).
- Classement de chaque séance (type d'heure et cursus) par un MOTEUR DE RÈGLES ordonnées et
  éditables (table ose_hp_rule : ordre, champ(s) testé(s) parmi matière, mémo, public, salle,
  expression régulière insensible à la casse, effet : type, cursus, contexte, exclusion). Livre en
  données initiales le jeu de règles 2025-2026 suivant, dans cet ordre de priorité :
    1. Mention explicite en tête de mémo : « CM » → CM ; « TD » ou « TDn » dans le mémo → TD.
    2. Mémo contenant NP → NP ; TT ou TD → TD ; TP → TP ; CM → CM.
    3. Matières cliniques paramétrées → TC ; matières « EP » → TD.
    4. Matières de type examen, rattrapage → « Exam » (non décompté) ; réservation de salle,
       matière à préciser → « Réservation » (non décompté, sauf mémo explicite) ; réunions,
       événements, stages, vacances, rotations cliniques déjà couvertes par un planning S2
       → « Autres » (non décompté).
    5. Règle de promotion entière : pour les cursus vétérinaire et ingénieur, une séance CM ou TD
       devient CM si le public est la promotion entière (aucun groupe mentionné, ou tous les groupes
       de la promotion présents) ET si une seule salle est réservée ; sinon TD. Un TP ingénieur
       reste TP.
    6. Cursus : matière contenant EP, A5 ou A6 → Veto ; mention Bachelor, Master, ENSFEA → cursus
       du même nom ; public APP ou ING, ou mention Agro → Ingenieur ; sinon Veto.
    7. Exclusions par motif (formations facturées à part).
  Seules les séances CM, TD, TP, TC entrent dans le préremplissage.
- Aucune règle particulière n'est appliquée ici. Le connecteur se borne à SIGNALER au validateur,
  dans des listes dédiées, les séances TC situées dans la période d'été (P3) et les séances non
  décomptées de type soutenance ou examen blanc auxquelles un agent PCEA est inscrit (P4).
- Contrôles livrés au gestionnaire : séances issues du développement d'une période (avant/après,
  par agent), lignes non retenues, séances à plusieurs enseignants, chevauchements (même agent,
  même date, même créneau), enseignants non reconnus.
- Chaque règle indique combien de séances elle a classées ; le gestionnaire peut simuler une
  modification de règle avant de l'appliquer.

C2. HAL (publications)
- Requête établissement : GET https://api.archives-ouvertes.fr/search/{collection}/ avec
  q=*:* ; fq=producedDate_tdate:[{date de début} TO NOW] ; fq=docType_s:ART ;
  fl=docid,halId_s,doiId_s,title_s,authFullName_s,journalTitle_s,producedDateY_i ;
  sort=producedDate_tdate desc ; rows=10000 ; wt=json.
  Collection et date de début paramétrables (par défaut : collection de l'établissement,
  1er janvier de l'année N-2 de la campagne).
- Attribution à un agent : tous les mots du nom de famille normalisé figurent dans un nom
  d'auteur, et le prénom principal ou son initiale y figure aussi.
- Requête de contrôle par auteur (authFullName_t:"Prénom Nom", même filtres, rows=1000) pour les
  EC sans aucune publication dans la collection : les résultats sont proposés « à vérifier » et
  ne sont jamais ajoutés automatiquement.
- Liste paramétrable d'agents pour lesquels la requête par auteur est toujours ajoutée.
- Dédoublonnage sur halId, DOI, titre. Champs conservés : DOI, titre, auteurs, revue, année, halId.

C3. ANNUAIRE
- Les comptes Moodle fournissent courriel et identité. Prévois un point d'extension pour un
  import RH automatisé (SLE) ; à défaut, l'import par fichier du prompt 2 reste la référence.

MISE EN FORME ET PRATIQUES
- Page « Connecteurs » de l'administration : un bloc par connecteur — état (badge), dernière
  synchronisation réussie, dernier échec avec son message, âge du cache, boutons « Tester la
  connexion » et « Synchroniser maintenant » (POST, sesskey). L'utilisation du cache à la place
  du service s'affiche en notification d'avertissement, pas seulement dans le journal.
- Appels sortants avec la classe \curl de Moodle, qui applique les restrictions de sécurité du
  site (hôtes et ports bloqués), avec délai d'attente borné. Aucun identifiant ni réponse brute
  dans les journaux ou les messages d'erreur affichés.
- Client séparé du connecteur : mod_ose\local\connector\<service>_client (appel) et
  <service>_connector (interprétation). En test, un faux client rangé dans tests/fixtures/ rejoue
  des réponses enregistrées et anonymisées : aucun appel réseau, jamais.
- Synchronisation reprenable : une panne au milieu ne laisse ni lot à moitié écrit ni doublon à
  la reprise (transaction, puis identifiant source comme clé).
- Règles de classement : liste ordonnée, une ligne par règle, boutons monter / descendre,
  modifier, désactiver ; compteur de séances classées ; la simulation affiche, avant
  application, combien de séances changeraient de type ou de cursus, avec un échantillon.
  Tout par envoi de formulaire.
- Le fichier « Extraction HP » passe par le parcours d'import commun (aperçu, lignes non
  retenues avec leur motif, confirmation).
- settings.php : réglages du site (URL, comptes, collection HAL) ; ce qui dépend de la campagne
  reste dans l'administration du module.
- INSTALL.md : section « Connecteurs » (réglages, tâches planifiées, comportement en cas de
  panne, fichier de repli) ; README, « Points à connaître » : ce qui sort de Moodle et vers où.

CRITÈRES D'ACCEPTATION
- Tests PHPUnit du développement des périodes (plage sur deux années civiles, plages multiples,
  date simple, numéro de série), de la conversion des durées et du moteur de règles (une
  fixture de 40 séances couvrant chaque règle, résultat attendu ligne à ligne).
- Tests du connecteur HAL sur réponses enregistrées (aucun appel réseau en test), y compris la
  bascule sur le cache et la reprise après une panne sans doublon.
- Aucune synchronisation n'écrit directement dans les déclarations.
- phpcs sans écart, suite verte sur PostgreSQL et MariaDB, version.php et CHANGELOG.md à jour.
```
