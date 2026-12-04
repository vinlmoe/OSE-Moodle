# Prompt 3 — Dépôt des sources par les chefs de service (imports)

```text
Implémente la collecte des sources de mod_ose. Aujourd'hui, une trentaine de classeurs hétérogènes
sont envoyés par courriel et relus un par un. L'objectif est de les remplacer par des dépôts
structurés, tout en acceptant les fichiers existants grâce à une correspondance de colonnes.

PRINCIPE
- Le gestionnaire définit, par campagne, la liste des SOURCES ATTENDUES (table ose_source_def) :
  type de source, intitulé, déposant désigné (utilisateur ou responsable d'un département),
  échéance, caractère obligatoire. La liste est reprise de la campagne précédente.
  Le déposant n'a pas de rôle Moodle particulier : c'est le plus souvent un agent, qui garde sa
  propre déclaration. Le désigner ou le remplacer se fait ici, sans toucher aux rôles.
- Le déposant (mod/ose:deposit ET désigné pour la source) voit ses sources attendues et, pour chacune : télécharge le gabarit
  xlsx, dépose son fichier (xlsx, xls, csv) ou saisit les lignes dans une grille en ligne.
- Chaque dépôt (table ose_source_batch) suit le cycle :
  brouillon → déposé → contrôlé (rapport d'analyse) → accepté | rejeté (motif) → remplacé.
  Un nouveau dépôt remplace le précédent sans le supprimer ; les lignes en gardent la référence.
- Analyse d'un dépôt : contrôle des colonnes obligatoires, des types, des dates dans l'année
  universitaire (une ligne hors période est isolée et signalée, pas rejetée), des doublons,
  puis rapprochement des noms (prompt 2). Le rapport liste les lignes acceptées, en anomalie et
  les noms non reconnus. Rien n'entre dans le préremplissage sans acceptation par le gestionnaire.
- Correspondance de colonnes : au premier dépôt d'un fichier « libre », un écran associe les
  colonnes du fichier aux champs du type de source ; la correspondance est mémorisée par
  définition de source. Les fichiers à cellules fusionnées propagent la valeur fusionnée.
- Notifications (API Messages) : ouverture de la collecte, rappel à J-7 et J-1, rejet d'un dépôt,
  acceptation.

TYPES DE SOURCE ET CHAMPS (gabarits à générer)
S1. Cours hors emploi du temps (masters, écoles partenaires, enseignements délocalisés, EP) :
    agent, cursus, module, intitulé, date ou période, heures, type d'heure, contexte de décompte,
    heures de déplacement, commentaire.
    Si une ligne mêle CM et TD, elle est scindée en deux lignes pour conserver les coefficients.
    Un volume déjà exprimé en eqTD se dépose en type TD (coefficient 1) avec la mention
    « volume transmis en eqTD ».
S2. Planning clinique d'un service (médecine interne, équine, anesthésie, dermatologie,
    médecine préventive…) : agent, date ou période, activité, heures, type (TC par défaut),
    rattachement à un service clinique (sert au repère de surcharge RH, P2).
    Variante acceptée : décompte annuel sans dates (les lignes portent alors une date technique et
    ne sont jamais converties en TC été).
S3. Formation continue : agent, formation, intitulé, date(s), heures CM, TD, TP, TC en colonnes
    séparées, financeur (FC, FC ENSV, CHELS, organisme partenaire), rémunérée par ailleurs (oui/non).
S4. Thèses et soutenances : étudiant, titre, date de soutenance, directeur ou 1er assesseur,
    président, membres du jury → une ligne d'encadrement par rôle.
S5. Encadrements : agent, type d'encadrement (liste B3), étudiant, titre, date, nombre.
    Sert aux enseignants référents, tutorats, stages, apprentis, résidents, VAE, jurys.
S6. Calendrier des instances : instance, date, lieu (Agro, Veto, distanciel), durée en heures.
S7. Composition des instances et groupes de travail : instance, agent, statut en réunion, campus.
    Les assemblées des enseignants (AE Agro, AE Veto) n'ont pas de liste : elles s'adressent
    d'office à tous les agents du campus, avec le statut « Enseignant ».
S8. Réunions de département ou de groupe de travail : réunion, date, lieu, durée, puis soit la
    liste des présents (présence « Oui »), soit la liste des convoqués (présence « A confirmer »).
    Variante acceptée : cumul d'heures par agent et par période, sans dates.
S9. Offre de formation (coordination) : module, année, semestre, heures étudiantes, responsable(s).
S10. Lettres de mission : agent, mission, eqTD accordés.
S11. Organisation de visites et voyages pédagogiques : agent, cursus, module, intitulé, date,
     nombre de demi-journées.
S12. Membres de groupe de travail sans réunion datée : agent, groupe (durée laissée vide,
     ligne « A confirmer »).

PIÈCES NON STRUCTURÉES
Un déposant peut joindre un PDF ou un document (relevé d'heures signé, planning). Il est conservé
comme pièce justificative du lot ; les lignes sont alors saisies dans la grille en ligne par le
déposant ou le gestionnaire. Aucune extraction automatique de PDF n'est demandée.

SUIVI
- Écran gestionnaire : matrice sources attendues × état, relance individuelle ou groupée,
  accès au rapport d'analyse, acceptation ou rejet.
- Toute ligne importée conserve : lot d'origine, numéro de ligne dans le fichier, déposant.

MISE EN FORME ET PRATIQUES
- Page « Mes dépôts » (annoncée par un encadré sur la page d'arrivée de l'agent qui en a) : la
  liste de ses sources attendues, la plus proche de son échéance en tête, un badge d'état par source et une seule action principale par ligne
  (« Déposer », « Corriger », « Voir le rapport »). Pour le gestionnaire, les dépôts à contrôler
  rejoignent ses actions en attente, classées par priorité (échéance dépassée, puis proche,
  puis le reste).
- Un type de source = une classe mod_ose\local\source\<type> qui décrit ses champs, ses alias
  d'intitulés, ses contrôles et son gabarit ; l'analyse elle-même est commune. Le gabarit xlsx
  est généré à partir de cette description : il ne peut pas s'en écarter.
- Lecture des classeurs : intitulés reconnus dans n'importe quel ordre, sans tenir compte des
  accents ni de la casse ; première feuille seule, sauf type de source qui en déclare
  plusieurs ; lignes vides ignorées ; fichier illisible ou sans colonne obligatoire refusé avec
  un message qui nomme ce qui manque.
- Le dépôt réutilise le parcours d'import du prompt 2 (aperçu, erreurs ligne par ligne,
  confirmation). Le rapport d'analyse est une page, pas un fichier : compteurs en tête, puis les
  lignes en anomalie avec leur numéro dans le fichier et la raison.
- Grille en ligne : formulaire moodleform à lignes répétées (repeat_elements), bouton
  « Ajouter des lignes », enregistrement par bouton ; sans JavaScript.
- Fichiers déposés et pièces jointes : API Fichiers, zones de fichiers du module, accès servi
  par ose_pluginfile avec contrôle de la capability et de l'appartenance du lot.
- Analyse d'un gros fichier en tâche ad hoc, idempotente ; le dépôt reste « déposé » jusqu'à
  son terme et la page le dit.
- Courriels : textes par défaut en chaînes de langue, personnalisables dans la page
  « Courriels » de l'administration (une section par courriel : ouverture, rappel, rejet,
  acceptation). Rappels envoyés par une tâche planifiée qui ne relance jamais deux fois pour la
  même échéance, même après une panne ou une restauration.
- Acceptation et rejet : mise à jour conditionnelle sur l'état « contrôlé » ; un dépôt remplacé
  entre-temps ne peut plus être accepté.
- INSTALL.md : section « Collecte des sources » avec le tableau des douze types et de leurs
  colonnes ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Un gabarit téléchargé, rempli puis redéposé est accepté sans correspondance manuelle.
- Tests PHPUnit par type de source : fichier valide, colonne manquante, date hors période,
  nom inconnu, doublon, cellules fusionnées, scission CM/TD, colonnes dans le désordre.
- Test Behat : un chef de service dépose S8, le gestionnaire rejette avec motif, le chef redépose,
  le gestionnaire accepte.
- Test : un déposant ne peut ni lire ni télécharger le lot d'un autre déposant ; un agent qui
  n'est désigné pour aucune source n'accède à aucune page de dépôt.
- phpcs sans écart, suite verte sur PostgreSQL et MariaDB, version.php et CHANGELOG.md à jour.
```
