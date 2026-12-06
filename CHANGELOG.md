# Journal des modifications

Toutes les modifications notables du module `mod_ose` sont consignées ici.
Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le projet suit le
[versionnage sémantique](https://semver.org/lang/fr/).

## Non publié

### Documentation

- Audit du code par acteur (`docs/audit/audit-acteurs/`) : constats sur les parcours de l'agent,
  du gestionnaire, de la direction et de l'administrateur, fiabilité technique, feuille de route.
- Audit du code par acteur, version 2.0 du rapport, sur la version 0.21.0 : nouveaux constats sur
  les propositions P1 et P2 acceptées en lot, le recalcul sur une campagne clôturée, le
  justificatif de mission, la confidentialité des congés, la cohérence des sorties et les
  arbitrages ; feuille de route 0.21.1 à 0.24.0 ; suivi de l'audit précédent.
- Audit du code par acteur, version 2.1 du rapport : corrections apportées en version 0.22.0,
  constat par constat, avec les tests de régression.
- Points à confirmer (`docs/prompts/README.md`) : B8 pour `hc_derogatoires` et R5, tranchés.
- Audit du code par acteur, version 2.2 du rapport : décisions sur R5 (option A) et B8,
  appliquées en version 0.23.0.

## mod_ose 0.24.0 — 2026-12-06

Version 2026122008, alpha. Schéma inchangé ; le paramétrage gagne la section `referential`.

### Ajouté

- Référentiel d'équivalences horaires : nouvelle page du paramétrage « Phrases du référentiel »
  (section `referential` du JSON). Chaque phrase garde le texte publié du référentiel, sa
  rubrique, la valeur de liste qu'elle explique, son unité et dit si elle ouvre droit à des OSE ;
  sa valeur n'est pas recopiée mais lue dans la variable ou la table du barème qu'elle désigne.
  Le contrôle du paramétrage refuse une référence introuvable.
- Page « Référentiel » (`referential.php`), ouverte à tous les participants, qui donne les phrases
  pour information, rubrique par rubrique, avec la valeur du barème en vigueur. Chacun y
  télécharge le référentiel seul en JSON ; le gestionnaire y exporte le barème complet, référentiel
  compris, réimportable dans toute campagne.
- Jeu livré « 2025-2026 » : 73 phrases reprises du formulaire Excel (intitulés complets des
  types d'encadrement, missions pédagogiques, innovation, contextes, statuts, service).
- Tests : `referential_test.php` et `equivalence_framework.feature`.

### Modifié

- Import JSON du paramétrage : seules les sections que le fichier contient remplacent celles du
  brouillon. Un export complet remplace tout, comme avant ; un fichier qui ne porte que le
  référentiel le met à jour sans toucher au barème.

## mod_ose 0.23.0 — 2026-12-06

Version 2026122007, alpha. Sorties figées à la validation (audit R5, option A) ; indicateur B8 des
heures complémentaires dérogatoires aligné sur le paiement.

### Schéma

- `ose_campaign.frozenversion` : version du paramétrage figée à la validation de la campagne pour
  les jeux validé et initial (0 tant que la campagne n'est pas validée). Mise à niveau : pour une
  campagne déjà validée ou clôturée, la version en vigueur au moment de sa validation, lue au
  journal (à défaut, la dernière version).

### Modifié

- Passer la campagne à « validée » fige les jeux validé et initial sur la version du paramétrage
  en vigueur. OSE individuels, tableaux CNECA, extraits, bilan de paiement et son export, tableaux
  de bord et vérification lisent cette version. Un changement de barème ensuite ne recalcule plus
  que le jeu déclaré : les documents mis à disposition, les tableaux certifiés et le bilan transmis
  restent conformes. Une erreur découverte après la validation se corrige en rouvrant l'agent
  concerné.
- Un retour de « validée » à « vérification » lève le gel tant qu'aucun OSE individuel n'a été mis
  à disposition ; sinon le gel demeure. Gel et levée sont inscrits au journal de la campagne.
- La page de transition annonce la version qui sera figée ; les pages Paramétrage et Recalcul
  rappellent la version figée d'une campagne validée. L'alerte de résultats en retard ne porte
  plus que sur le jeu déclaré une fois la campagne validée.
- La version figée suit la sauvegarde et la restauration ; une sauvegarde antérieure retient la
  dernière version du paramétrage de la campagne restaurée.
- Jeu livré « 2025-2026 » : `hc_derogatoires` compte les congés spéciaux (Cg) dans la couverture
  du service, comme le bilan de paiement : un agent en congé dont le congé comble le service garde
  ses heures dérogatoires. Une campagne déjà paramétrée garde sa version : la formule se change
  dans son paramétrage, avec un motif.

### Tests

- `calc_runtime_test.php` : gel à la validation, recalcul limité au jeu déclaré, levée et maintien
  du gel. `calc_preset_test.php` : agent en congé à heures dérogatoires. `backup_restore_test.php` :
  version figée conservée, et reprise d'une sauvegarde antérieure.

## mod_ose 0.22.0 — 2026-12-06

Version 2026122006, alpha. Correction de tous les constats de l'audit par acteur, version 2.0.

### Schéma

- `ose_arbitration.sealversion` : version du contenu scellé (1 = format antérieur, 2 = auteur,
  agent, lignes visées et état d'annulation compris).
- `ose_arbitration.revokeseal` : sceau propre à l'annulation d'un arbitrage.
- `ose_mission.proofmode` reste sans valeur par défaut : XMLDB refuse une chaîne vide comme défaut
  d'un champ texte obligatoire ; chaque écriture fournit la valeur.
- Mise à niveau : les pièces versées sur des lignes de déclaration déjà supprimées sont retirées.
- Jeu livré « 2025-2026 » : nouvelle variable `indicateur_total_realise`.

### Règles particulières (P1 à P5)

- Accepter en lot des propositions P1 ou P2 demande une valeur par proposition ; sans valeur,
  l'acceptation est refusée. Le repère (forfait hebdomadaire, heures en excès) n'est plus jamais
  retenu tel quel.
- Arbitrage par règle : annulation et enregistrements d'un agent dans une seule transaction ;
  un second congé en vigueur est refusé ; la valeur de congé est reprise du dernier arbitrage en
  vigueur ; un P3 refusé par un concurrent n'est plus scellé ; valeur P2 strictement positive ;
  séances P4 repérées par leur clé et décochées par défaut ; séance périmée refusée ; modèles
  « ajustement » retirés ; page de comptes sans reconstruction des grilles.
- Classeur de l'arbitrage par règle : colonne « Dernier arbitrage connu » ; une ligne dont
  l'arbitrage a changé depuis l'export est rapportée en erreur.
- Arbitrages : annulation conditionnelle sous verrou, jeton à usage unique et pièces jointes dans
  la transaction, sceau étendu à l'auteur, à l'agent, aux lignes visées et à l'annulation.

### Lecture seule et confidentialité

- Une campagne clôturée refuse le recalcul en attente (confirmation et application) ; la
  clôture est entravée tant qu'un recalcul est ouvert.
- Les preuves ne se modifient plus sur une campagne clôturée ni sur une ligne ou un agent
  validés ; chaque changement est inscrit à l'historique de la ligne, en transaction, avec
  l'événement `line_proof_saved` et un contrôle de version (refus `error:proofstale`).
- Les arbitrages de congé et de surcharge ne sont plus montrés à qui ne peut pas lire les données
  sensibles (page de la déclaration, OSE individuel, PDF) ; la preuve n'est affichée qu'à qui
  peut l'ouvrir.
- La direction voit les rubriques 10 à 12 de toutes les déclarations.

### Justificatif de mission

- Une mission traitée sur la base de l'initiale exige son justificatif comme les autres.
- Le catalogue refuse un libellé en double (casse, accents et espaces ignorés) et le
  renommage d'une mission déjà citée ; un changement du justificatif exigé remet les agents
  concernés en file de vérification.
- Supprimer une ligne supprime ses fichiers de preuve (annoncé sur la confirmation).
- L'agent voit le nombre de justificatifs manquants sur sa page d'arrivée, dans « Reste à
  faire » et à la soumission.
- La validation en lot écarte les missions sans justificatif et valide les autres ; une
  décision de groupe les annonce.

### Sorties de la direction

- Tableau de bord, bilan, son export et tableau CNECA ne portent que sur les agents validés, avec
  le nombre d'agents écartés ; la campagne ne passe à « validée » qu'avec tous ses agents
  validés.
- Un tableau CNECA certifié ne s'émet qu'une fois la campagne validée, par un bouton POST.
- Avertissement quand des résultats datent d'une version antérieure du paramétrage, avec lien
  vers le recalcul.
- Colonnes d'avancement lues par `indicateur_total_realise` ; synthèse du prévisionnel accessible
  depuis le tableau de bord.
- Bouton « Vérification » réservé à qui a le droit ; prévisionnel exporté en flux ; listes du
  tableau de bord et des exports paginées ; archives et extraits CNECA toujours différés ;
  registre des arbitrages exporté en flux.

### Paramétrage et nouvelle année

- Le recalcul n'écrit plus les résultats d'un agent dont une ligne a été sautée ; il annonce le
  nombre d'OSE individuels déjà mis à disposition qui changeraient.
- Variables `champ_*` pour les champs écrits par le préremplissage et l'arbitrage ; les lignes
  écartées faute de rubrique sont comptées au compte rendu.
- Le validateur du paramétrage contrôle que les variables `rubrique_*`, `champ_*`, `circuit_*`,
  `indicateur_*`, `contexte_*`, `realise_*`, `tc_ete_type` et `hp_type_ete` désignent un élément
  existant.
- Chargement du jeu livré après une page de confirmation, en une transaction ; paramétrage de
  l'an passé revalidé à la copie (brouillon s'il est invalide) ; version inconnue signalée
  proprement ; transitions du prévisionnel par un formulaire `moodleform`.

### Fiabilité

- Un changement de source ne se reprend qu'une fois (relu sous verrou, mise à jour
  conditionnelle, événement `line_source_decided`) ; le dossier et les lignes du prévisionnel
  sont protégés par un contrôle de version.
- Événement `referential_changed` pour les écritures du référentiel (missions, affectations,
  départements, sources attendues, dossier).
- Les fichiers de preuve sont lus une fois par campagne ; caches de requête MUC au lieu de
  caches statiques.
- Une page n'envoie plus que les courriels qu'elle a mis en file ; l'arriéré reste à la tâche
  planifiée.
- Écritures des connecteurs et des règles Hyperplanning refusées hors POST ; fournisseur de
  données personnelles complété (noms non rapprochés, tableaux CNECA) ; styles bornés à la
  classe `ose-page` ; `locallib.php` allégé (trace de calcul en gabarit de rendu).

### Agent et responsable

- Réponses à une demande de confirmation : lien vers la ligne, page appelante, réponses passées.
- Un seul appel par mise à disposition, même en cas de double envoi.
- Liste du département triable et paginée.

### Tests

- `tasks_test.php` (recalcul, préremplissage, synchronisations) ; tests de régression pour
  chaque constat ; `@covers` complétés.

## mod_ose 0.21.0 — 2026-12-06

Version 2026122005, alpha. Justificatif de mission ; plus d'ajustement global ; la surcharge RH
est un contexte de décompte.

### Schéma

- `ose_mission.proofmode` : justificatif exigé (vide, `letter`, `activity`, `either`).
- `ose_line.proofnote` : description de l'activité qui justifie une mission.

### Ajouté

- Justificatif de mission : chaque mission du catalogue peut exiger la lettre de mission, une
  description de l'activité réalisée, ou l'une ou l'autre. L'agent le verse depuis le détail de sa
  ligne ; tant qu'il manque, la ligne porte « Preuve manquante », n'est jamais validée d'office et
  ne peut pas être validée par le validateur (seule ou en groupe), qui peut la refuser, demander
  une confirmation ou verser le justificatif lui-même. La validation d'office est rejouée dès que
  le justificatif est versé.
- Le justificatif exigé suit la mission dans la reprise de la campagne précédente et dans la
  sauvegarde ; la description de l'activité suit la ligne dans la sauvegarde et dans l'export des
  données personnelles.

### Modifié

- Plus d'ajustement global : l'arbitrage « Ligne d'ajustement » n'est plus proposé et est refusé
  à l'enregistrement ; le paramètre `rubrique_ajustement` disparaît du préréglage. Les arbitrages
  d'ajustement déjà enregistrés restent au registre.
- P4 : chaque séance signalée retenue devient sa propre ligne d'enseignement prévue (cursus,
  intitulé, date, heures, type d'heure, contexte `contexte_defaut`, réalisé `realise_defaut`), dont
  l'eqTD est calculé par le barème. La grille de l'arbitrage par règle liste les séances à cocher.
- P2 : la surcharge RH est un contexte de décompte (`contexte_surcharge`), pas seulement une
  activité clinique. L'arbitrage par règle liste, pour chaque agent, ses lignes de ce contexte,
  quel que soit le service, même sans proposition du préremplissage ; le repère clinique reste
  une aide. Un agent déjà arbitré reste dans la grille pour que sa décision se reprenne.
- Classeur de l'arbitrage par règle : la colonne « Intitulé » disparaît.

## mod_ose 0.20.0 — 2026-12-06

Version 2026122004, alpha. Arbitrage par règle entièrement modifiable, export et import Excel. Pas
de changement de schéma.

### Ajouté

- Arbitrage par règle : export de la grille en classeur xlsx (écrit en flux), une ligne par agent
  concerné avec son numéro de repère, son repère, ses arbitrages en vigueur et les colonnes à
  remplir (Arbitrer, Valeur, Type cible, Intitulé, Lignes, Motif).
- Import du classeur rempli, par fichier (xlsx, xls, ods, csv) ou par contenu collé depuis le
  tableur : colonnes reconnues dans n'importe quel ordre, en français ou en anglais ; agent
  reconnu à son numéro de repère ou, à défaut, à son nom ; lignes vides ignorées ; repère inconnu
  et ligne étrangère rapportés avec leur numéro de ligne. L'import ne fait que remplir la grille :
  rien n'est enregistré avant la vérification et la confirmation.
- Un agent déjà arbitré pour la règle reçoit la nouvelle décision : l'ancienne est annulée avec le
  motif de la nouvelle, et les deux restent au registre. La confirmation indique ce qui est remplacé.

### Modifié

- Arbitrage par règle : le type cible (P3) et l'intitulé de la ligne d'ajustement (P4) se
  saisissent dans la grille.

## mod_ose 0.19.0 — 2026-12-06

Version 2026122003, alpha. Arbitrage par règle. Pas de changement de schéma.

### Ajouté

- Vérification : page « Arbitrage par règle » (`arbitrate_rule.php`), un onglet par règle P1 à
  P5 avec le nombre d'agents concernés et un filtre par département. Le validateur coche les
  agents qu'il tranche, saisit la valeur de chacun (eqTD de congé, heures reconnues, eqTD
  d'ajustement) et un motif propre ou commun ; pour P2 et P3, il garde ou décoche les lignes
  visées. Rien n'est prérempli en valeur. Une page de confirmation dit ce qui sera enregistré.
- Chaque agent coché reçoit son propre arbitrage, figé avec ses aides et la mention du lot,
  scellé séparément ; un agent validé ou arbitré entre-temps est refusé sans bloquer les autres.
  Les exclusions (P5) restent décidées sur la page de l'agent.
- Générateur Behat : `the following "mod_ose > prefill proposals" exist`.

### Tests

- `tests/rule_arbitration_test.php` et `tests/behat/rule_arbitration.feature`.

## mod_ose 0.18.0 — 2026-12-06

Version 2026122002, alpha. Aides à l'arbitrage et conservation des preuves. Schéma (étape
2026122002) : champs `aids` et `seal` de `ose_arbitration` ; nouvelle table
`ose_arbitration_piece`. Nouvelle zone de fichiers `arbitration` ; nouvel événement
`arbitration_evidence_added`. Les arbitrages existants restent non scellés.

### Ajouté

- Arbitrage : aides à la décision, jamais appliquées : situation de l'agent (statut, quotité,
  temps partiel, entrée au 1er janvier, absence et sa durée, eqTD de congé déjà fixé), repères
  P1 à P5 du préremplissage avec leur décision, repères du paramétrage, derniers arbitrages de
  la campagne pour d'autres agents. Un repère mène à l'arbitrage du type qui y répond (lignes
  P3 cochées), sans valeur préremplie.
- Page de l'agent en vérification : rappel des repères P1 à P5 relevés pour lui.
- Arbitrage : les aides sont figées avec la décision, avec la version du paramétrage.
- Sceau : empreinte SHA-256 du contenu de chaque arbitrage, chaînée par campagne ; intégrité
  affichée dans le registre, la page de l'agent et le dossier (« Intact », « Altéré »,
  « Non scellé »). Le sceau survit à la restauration et à l'effacement des données
  personnelles.
- Pièces justificatives : jusqu'à dix fichiers par arbitrage, à l'enregistrement puis depuis le
  dossier tant que la campagne n'est pas clôturée ; jamais retirées ni remplacées ; empreinte,
  auteur, date et objet de chaque pièce, chaînés au sceau ; fichier modifié ou disparu signalé.
- Dossier d'un arbitrage (`arbitration.php`) et dossier de preuve téléchargeable (zip :
  récapitulatif HTML autonome, manifeste JSON, pièces), téléchargement journalisé.
- Sauvegarde et restauration des aides, du sceau et des pièces ; export et effacement des
  pièces dans l'API Privacy.

### Modifié

- Direction : lecture du registre des arbitrages et des dossiers (`mod/ose:viewall`), depuis
  les tableaux de bord ; l'annulation reste au validateur.
- Page d'arbitrage : le tableau des repères du paramétrage est remplacé par le bloc des aides.

### Tests

- `tests/arbitration_evidence_test.php` et `tests/behat/arbitration_evidence.feature`.

## mod_ose 0.17.0 — 2026-12-06

Version 2026122001, alpha. Corrections issues de l'audit par acteur. Schéma : le champ `lines` de
`ose_arbitration` devient `verifids` (étape 2026122000) ; nouvelle table `ose_publish_run`
(mises à disposition des OSE individuels en tâche de fond), champ `timestarted` et index
`state`-`timecreated` de `ose_export` (étape 2026122001). Nouvelle tâche ad hoc
`publish_individuals` ; nouvelle tâche planifiée `purge_exports`. Nouveaux réglages du site
`exporttimeout` et `exportretentiondays`.

### Ajouté

- Gestionnaire : page d'arrivée « Mes actions », classées par priorité, chacune menant à la
  liste déjà filtrée ; échéances dépassées signalées ; transitions entravées désactivées avec
  leur motif et l'impact annoncé avant confirmation.
- Vérification : liste des agents prêts à valider, validation en lot confirmée, enchaînement
  d'un agent au suivant, refus explicite quand un autre vérificateur a agi entre-temps.
- OSE individuels : mise à disposition en tâche de fond, suivie, reprenable après une panne
  sans double envoi.
- Sources : propositions de rapprochement des noms acceptées d'un clic quand elles sont
  uniques, passage au dépôt suivant, génération confirmée.
- Agent : page d'arrivée « Ma déclaration » avec le reste à faire dans la grille et
  l'historique complet de ses lignes ; prévisionnel avec rappel, soumission confirmée et motif
  du retour.
- Courriels : réouverture de la déclaration, réponse et décision d'un appel, prévisionnel
  rendu ou refusé ; variables propres à chaque courriel et aperçu dans la page « Courriels ».
- Paramétrage : simulation à blanc d'une version sur les lignes et les résultats de la
  campagne, y compris pour les agents qui n'ont encore aucune ligne ; restauration et
  comparaison des versions ; avertissement d'emploi avant la suppression d'une variable et
  renommage partout ; fiches des fonctions et banc d'essai sur une ligne réelle.
- Tableaux de bord : onglet « Avancement », filtre par statut, comparaison avec l'année
  précédente, agrégats par département.
- Nouvelle année : assistant en cinq étapes, récapitulatif avant création, reprise des missions
  et des réglages de connecteurs, rappel du fuseau horaire du site.
- Exports : un export bloqué au-delà du délai réglable est déclaré échoué et peut être relancé ;
  les fichiers anciens sont purgés par une tâche planifiée.
- Prévisionnel amont : le préremplissage passe par une page de confirmation qui dit combien
  d'agents il touche.

### Modifié

- La direction (rôle Enseignant) voit et règle tout ; les restrictions ne portent que sur le
  responsable de département et sur les agents entre eux : un responsable lit les OSE
  individuels, le tableau CNECA et les appels de son département seulement.
- Toutes les écritures passent par POST avec `sesskey` ; les actions en lot passent par une
  confirmation qui dit sur combien de lignes elles portent ; chaque action revient à la page
  appelante.
- Bilan, arbitrages et appels : filtres, tri et pagination comme les autres listes.
- Agents : statut et campus choisis dans les listes de la campagne ; l'aperçu d'un import
  montre l'ancienne et la nouvelle valeur.
- Missions : formulaires `moodleform`, suppression confirmée avec le nombre d'affectations,
  eqTD décimal.
- CNECA : l'archive reprend les éditions dont les chiffres n'ont pas changé au lieu de les
  régénérer.
- Administration : liens vers les règles d'emploi du temps, la revue HAL et les versions du
  paramétrage.

### Supprimé

- Chaînes de langue inutilisées : `pendingactions`, `pendingbatches`, `planstatus`,
  `planlockedstate`, `planlockedsubmitted`.

### Corrigé

- MariaDB : `lines` est un mot réservé ; le champ des lignes concernées par un arbitrage et les
  alias des contrôles du préremplissage sont renommés. Une sauvegarde antérieure se restaure
  toujours.
- Contrôle continu : l'étape `grunt` s'exécute sur la copie installée du module, seule placée
  sous le `Gruntfile` de Moodle.
- Feuille de style sans `!important`, refusé par stylelint : les messages d'erreur d'une ligne ou
  d'une cellule prennent la classe `ose-error-text` au lieu de `text-danger`.
- Générateur de tests : une déclaration soumise compte une soumission, comme dans l'interface.
- Propositions du préremplissage : le retour à la page de confirmation après une saisie refusée
  ne met plus le `sesskey` dans l'adresse ; un test interdit désormais tout `sesskey` hors d'un
  formulaire POST.

## mod_ose 0.16.1 — 2026-12-19

Version 2026121900, alpha.

### Modifié

- Gestionnaire et direction sont la même personne : `mod/ose:validateplan` (valider le
  prévisionnel amont) est donnée au rôle Enseignant comme au Gestionnaire ; la mise à jour la
  donne aux rôles qui ont `mod/ose:managecampaign`. Le guide d'installation présente le rôle
  Enseignant comme « gestionnaire et direction » et l'Enseignant non éditeur comme rôle de
  lecture ; le tableau des capacités et celui de la navigation sont complétés.

## mod_ose 0.16.0 — 2026-12-18

Version 2026121800, alpha. Schéma : champ `filedby` de `ose_claim`. Nouvelle capacité
`mod/ose:manageappeals` (gestionnaire ; reprise des droits de `mod/ose:managecampaign`). Nouvelle
variable du paramétrage `delai_appel_jours` (60 jours), à la place de `delai_reclamation_mois`,
encore lue à défaut.

### Ajouté

- Délai d'appel après la mise à disposition de l'OSE individuel (fichier définitif), réglable en
  jours ; au-delà, l'OSE est définitif : plus d'appel, plus de réouverture de la vérification ni
  de la déclaration, plus de nouvelle mise à disposition. Aucun retour possible.
- Page « Appels » du gestionnaire : situation de chaque agent (en délai, appel en cours, appel
  accepté à remettre à disposition, définitif), jours restants, appels déposés ; décision,
  dépôt d'un appel pour le compte d'un agent, prolongation motivée d'un délai encore ouvert.
- Journal : `appeal_opened`, `appeal_decided`, `appeal_extended`.

### Modifié

- Les « réclamations » s'appellent désormais « appels » ; un seul appel par mise à disposition ;
  la décision revient au gestionnaire (le validateur lit et répond).
- La clôture de la campagne attend que chaque OSE mis à disposition soit définitif.

## mod_ose 0.15.1 — 2026-12-17

Version 2026121700, alpha. Schéma : champs `validated` et `validatedby` de `ose_record` ; à la
mise à jour, les entrées saisies par la direction, et celles d'un agent qu'elle a déjà modifiées,
sont marquées validées.

### Ajouté

- Dossier permanent : validation par la direction (une entrée, ou toutes celles en attente d'une
  personne), tracée dans l'historique et au journal (`record_validate`) ; colonne « À valider »
  dans la vue d'ensemble, badges « À valider » et « Validée ».

### Modifié

- Une entrée validée, ou saisie ou modifiée par la direction, n'est plus modifiable ni
  supprimable par l'agent : seule la direction la met à jour. Une adresse de modification forcée
  renvoie au dossier avec un message.

## mod_ose 0.15.0 — 2026-12-16

Version 2026121600, alpha. Schéma : tables `ose_record` et `ose_record_history`. Nouvelle capacité
`mod/ose:managerecords` (direction ; reprise des droits de `mod/ose:managecampaign`). Nouvelle
variable du paramétrage `rubriques_permanentes`.

### Ajouté

- Dossier permanent : les formations, les expertises (et toute rubrique nommée dans
  `rubriques_permanentes`) se déclarent à tout moment, hors campagne, par l'agent ou par la
  direction, et sont conservées d'une année sur l'autre ; une entrée sans fin vaut chaque année.
- Vue d'ensemble de la direction (agents, entrées de l'année et en tout), dossier de chaque
  personne, historique de chaque geste avec les valeurs avant et après ; suppression sans
  effacement, rétablissement par la direction.
- Reprise de l'existant : versement au dossier des lignes déjà déclarées dans une campagne.
- Sorties : OSE individuel, extrait annuel et tableaux de bord lisent le dossier ; une formation
  obligatoire suivie une année précédente compte encore.
- Sauvegarde, restauration et API de confidentialité du dossier permanent.

### Modifié

- La reprise de l'année précédente et le prévisionnel amont ne reprennent plus les rubriques du
  dossier permanent ; « Ajouter une ligne » dans ces rubriques mène au dossier.

## mod_ose 0.14.1 — 2026-12-15

Version 2026121500, alpha. Schéma : table `ose_line_change` (changements des sources sur les
lignes publiées).

### Ajouté

- Réimport d'une source après la publication : une ligne publiée dont la source a été corrigée
  n'est ni réécrite ni doublée. Le changement est enregistré ; l'agent voit, champ par champ, sa
  valeur et celle de la source, puis reprend les valeurs de la source (sauf les champs qu'il avait
  modifiés lui-même) ou garde les siennes. Une ligne retirée de la source est signalée et non
  supprimée. Page « Changements des sources » pour l'agent et pour la gestion (qui a décidé,
  quand), bandeau sur « Ma déclaration », mention sur la ligne, élément de l'encadré « À faire ».
- Trace complète : journal `line_source_changed`, `line_source_removed`, `line_source_applied`,
  `line_source_kept` ; action « Mise à jour depuis la source » dans l'historique de la ligne ;
  les lignes ajoutées par le complément entrent dans l'historique ; chaque geste sur le
  prévisionnel amont est journalisé avec les valeurs avant et après (`plan_line_added`,
  `plan_line_updated`, `plan_line_deleted`, `plan_line_restored`, `plan_line_decided`).
- Sauvegarde, restauration et API de confidentialité des changements des sources.

### Corrigé

- La suppression d'une activité efface aussi les tables du prévisionnel amont (`ose_plan`,
  `ose_plan_line`).

## mod_ose 0.14.0 — 2026-12-14

Version 2026121400, alpha. Pas de changement de schéma. Trois réglages du site s'ajoutent :
`mod_ose/institution`, `mod_ose/extractlogo` et `mod_ose/watermarklogo`.

### Ajouté

- Extrait annuel HTML de l'OSE individuel (« Télécharger l'extrait annuel (HTML) ») : fichier
  unique, autonome et sauvegardable, à l'en-tête de l'établissement (logo intégré), lisible sans
  connexion ni JavaScript ; graphiques SVG dessinés par le serveur, doublés de leurs tableaux ;
  impression et copie des tableaux pour Word.
- Tableau CNECA de l'extrait en image conforme, sur le modèle du PDF : logo en en-tête et en
  filigrane (logo de l'école seul, sans le bloc « République française », réglé à part),
  filigrane de conformité en travers, mention
  de conformité et code de vérification d'une édition (créée au besoin, une par version des
  chiffres, une fois l'OSE mis à disposition) ; téléchargement en SVG, copie en PNG et
  téléchargement en JPEG par le navigateur ; rappel du tableau de l'année précédente.
- Export groupé « Extraits annuels HTML des enseignants-chercheurs (zip) ».
- Réglages : nom de l'établissement, logo propre à l'extrait (PNG, JPEG, GIF, WebP ou SVG,
  le logo des PDF étant repris à défaut) et logo de l'école pour le filigrane du tableau CNECA.

### Corrigé

- `db/install.xml` : six champs texte obligatoires (`objecttype`, `campus`, `treatment`, `mode`,
  `item`, `answer`) déclaraient une valeur par défaut vide, que XMLDB retire en émettant un
  message de débogage ; l'installation de la suite de tests échouait sur ce message. Le schéma
  installé est inchangé.

## mod_ose 0.13.0 — 2026-12-13

Version 2026121301, alpha. Schéma : champs `selfdeposit`, `restrictions` et `instructions` des
sources attendues, `planstate`, `plantime`, `planuser` et `planoptions` des campagnes, tables
`ose_plan` et `ose_plan_line`. Nouvelle capacité `mod/ose:validateplan` (gestionnaire).

### Ajouté

- Source « saisie par chaque enseignant » : chaque agent saisit ses propres lignes (Master
  extérieur notamment) dans la grille en ligne, dans les valeurs permises de la source ; un lot
  par enseignant, accepté d'office sans anomalie ; page « Saisies des enseignants ».
- Prévisionnel amont de l'année : préremplissage par l'administration, saisie et soumission par
  l'enseignant, validation ligne à ligne par la direction des seules lignes ajoutées, modifiées ou
  supprimées ; machine d'états fermé, saisie, validation, validé.
- Préremplissage de fin d'année : lignes prévues non retrouvées dans les sources, d'origine
  « prévisionnel » ; la reprise de l'année précédente ne double pas le prévisionnel ; comparatif
  prévisionnel et préremplissage.
- Paramètres du prévisionnel, par campagne : consignes, date limite (fermant ou non la saisie),
  eqTD affiché, rubriques ouvertes, droits d'ajouter, de modifier, de supprimer, validation des
  seuls changements, de toutes les lignes ou d'aucune, sources de la proposition administrative,
  usage en fin d'année ; reconduits sur la campagne suivante. Consignes propres à chaque source
  « saisie par chaque enseignant ».
- Pages enseignant simplifiées : encadré « À faire » sur la page d'accueil, phrase d'état et marche
  à suivre sur « Mon prévisionnel », ajout d'une ligne par un seul bouton, annonce de ce que la
  direction examinera ; grille de saisie sans codes de source pour l'enseignant.
- Jeu de paramétrage 2025-2026 : cursus « Master extérieur » (niveau master au CNECA).

## mod_ose 0.12.0 — 2026-12-12

Version 2026121200, alpha. Aucune modification du schéma. La charge par type et par nature du
tableau de bord est enregistrée avec le bilan de chaque agent au prochain recalcul ; d'ici là,
elle est calculée à l'affichage comme en 0.11.0.

**RIPEC C2, à reprendre à la main** : une campagne paramétrée en 0.11.0 garde dans
`ripec_c2_groupes` des plafonds en points (40, 25, 10), désormais lus en euros. Rechargez le jeu
livré ou saisissez les plafonds en euros, puis ajoutez la variable `ripec_c2_enveloppe`.

### Ajouté

- Grille de saisie en ligne : bouton « Recopier » par ligne, qui remplit les cellules vides avec
  celles de la ligne du dessus sans rien écraser (sur place avec JavaScript, par le serveur sans
  JavaScript ou depuis la page précédente) ; Ctrl+D (Cmd+D) recopie la cellule du dessus.
- Tests de charge et de design (`tests/load/`) : jeu de 300 agents et 60 000 lignes
  (`generate.php`), contrôle des invariants (`check.php`), parcours des pages mesurant temps
  serveur, requêtes, mémoire, erreurs, débordements sur bureau et téléphone, cibles tactiles et
  règles WCAG d'axe-core (`audit.js`).

### Modifié

- RIPEC C2 : la valeur du point vient d'une enveloppe annuelle répartie au prorata des points
  (variable `ripec_c2_enveloppe` ; à 0, valeur fixe `ripec_c2_valeur_point`). Les plafonds de la
  table `ripec_c2_groupes` sont en euros par agent (G1 18 000 €, G2 12 000 €, G3 6 000 €) et un
  agent a le plus élevé des groupes de ses missions ; son montant y est ramené et, avec une
  enveloppe, ce qui est retenu est réparti entre les autres agents. La variable
  `ripec_c2_plafond_agent` (plafond de points toutes missions) n'est plus lue. Export RH : plafond
  et montant de l'agent, montant de chaque affectation au prorata de ses points.
- Tableau de bord par département : la charge par type et par nature est relue dans les résultats
  enregistrés (`dash:charge:*`, `dash:nature:*`) au lieu d'être recalculée pour chaque agent ;
  300 agents : 11,7 s → 0,06 s.
- Onglets direction et recherche du tableau de bord : lignes des agents lues d'avance en quelques
  requêtes (890 → 60 requêtes) ; page de l'agent chez le validateur : lignes initiales et
  déclarées lues en trois requêtes (655 → 58) ; synthèse du prévisionnel : règles lues une fois
  par rubrique (1,4 s → 0,7 s). Résultats identiques.

### Corrigé

- Jeu de charge : valeurs de cursus lues dans le paramétrage (elles étaient hors liste) et
  missions partagées à 100 %.
- Lien « Import d'un fichier SLE » de la page des connecteurs : il ouvrait l'import sans son type
  et finissait en erreur.
- Accessibilité : contrastes des identifiants (`code`) sur les lignes grisées et des messages
  d'erreur sur les lignes signalées ; libellés des filtres des tableaux partagés ; tableau du
  paramétrage défilant au clavier.
- Téléphone : les champs de la page des missions, les graphiques, les listes de définitions et
  les indicateurs de la déclaration ne débordent plus de l'écran.

## mod_ose 0.11.0 — 2026-12-11

Version 2026121100, alpha. La mise à niveau depuis 0.10.0 ajoute à `ose_mission` les colonnes
`c2points` et `c2group`, et à `ose_mission_agent` les colonnes `share` et `c2points`. Le jeu livré
2025-2026 gagne les variables `ripec_c2_valeur_point` et `ripec_c2_plafond_agent` et la table
`ripec_c2_groupes` (G1, G2, G3), aux valeurs marquées « [À CONFIRMER] » ; une campagne déjà
paramétrée les reçoit en rechargeant le jeu livré ou en les ajoutant dans son paramétrage.

### Ajouté

- Missions tenues à plusieurs : quote-part en pourcentage par titulaire ; eqTD et points RIPEC C2
  au prorata, sauf valeur saisie ; somme des quotes-parts signalée au-delà de 100 % ; quote-part
  reprise dans le commentaire de la ligne préremplie et à la reprise de campagne.
- RIPEC C2 : points et groupe par mission, valeur du point, plafond par agent et plafond par
  agent pour chaque groupe ; synthèse par agent sur la page des missions, dépassements signalés
  au validateur ; export RH par affectation (API dataformat).

## mod_ose 0.10.0 — 2026-12-10

Version 2026121000, alpha. La mise à niveau depuis 0.9.0 crée les tables `ose_mission`,
`ose_mission_agent`, `ose_referent` et `ose_thesis_role`. Le jeu livré 2025-2026 gagne la section
« Types de formation » (quatre types) et la variable `referent_type_encadrement` ; une campagne
déjà paramétrée les reçoit en rechargeant le jeu livré ou en les ajoutant dans son paramétrage.
Tant que la section « Types de formation » est vide, la liste `formations_obligatoires` reste lue.

### Ajouté

- Types de formation paramétrés par campagne : décompte « pour information » ou « formation
  obligatoire », preuve versée par l'agent, par un déposant désigné ou aucune. Libellés proposés
  dans la rubrique Formations suivies ; formations obligatoires lues par l'OSE individuel et le
  tableau de bord de la direction.
- Preuves jointes à une ligne de formation (zone `proof`), badge « preuve manquante » dans la
  déclaration et chez le validateur ; type de source S13 « Attestations de formation », dont les
  lignes arrivent avec leur preuve réputée versée.
- Page « Missions » : catalogue de la campagne, affectations missions × agents, reprise de la
  campagne précédente ; connecteur interne `missions` (type C5) qui verse un lot au
  préremplissage, fusionné avec les dépôts S10.
- Connecteur `stage` (type C3) : lecture seule des attributions d'enseignants référents de
  StageCompagnon (`mod_stage`), instantané daté `ose_referent` et lignes d'encadrement.
- Connecteur `these` (type C4) : lecture seule des dossiers et jurys de ThesisManager
  (`mod_these`), filtrés par état minimal et période de soutenance, titre confidentiel masqué,
  instantané daté `ose_thesis_role` et lignes d'encadrement par rôle.
- Page des tableaux partagés (`activity_tables.php`, filtres, téléchargement), API PHP
  `\mod_ose\api\activity_tables` et services web `mod_ose_get_referents` et
  `mod_ose_get_thesis_roles`.
- Événements `referents_snapshot_saved` et `theses_snapshot_saved` ; sauvegarde, restauration
  et confidentialité des nouvelles tables et des preuves.

## mod_ose 0.9.0 — 2026-12-09

Version 2026120900, alpha. La mise à niveau depuis 0.8.0 crée les tables `ose_export`,
`ose_individual`, `ose_claim`, `ose_claim_message`, `ose_cneca_edition` et `ose_cneca_fix`, puis
met en file le recalcul des campagnes déjà en vérification, qui calcule leur bilan. Le jeu livré
2025-2026 gagne les sections « Paiement » et « Tableau CNECA », les listes et variables des
sorties (seuil d'écart du bilan, délai de réclamation, champs et rubriques lus par l'OSE
individuel, seuil de similarité HAL, statuts CNECA, colonne CNECA par défaut, seuil d'export
différé, circuit de la formation continue) et les tables `nature_activite`, `nature_circuit` et
`motifs_non_comptes` ; une campagne déjà paramétrée les reçoit en rechargeant le jeu livré ou en
les ajoutant dans son paramétrage.

### Ajouté

- Bilan de paiement calculé sur le jeu validé : colonnes déduites des circuits (sous plafond,
  congés, TC été, dérogatoires, pour information, une colonne par circuit) ; formule de
  paiement paramétrée dans la section « Paiement » (indicateurs nommés et rôles), jeu 2025-2026
  du script de paiement. Page du bilan (filtres, détail par agent, PDF), comparatif avec la
  campagne précédente et badge « à regarder » au-delà de 30 eqTD.
- Export xlsx du bilan en huit feuilles, écrit en flux ; exports horodatés, conservés, jamais
  écrasés, page « Exports », tâche ad hoc `generate_export` au-delà d'un seuil.
- OSE individuel validé (page et PDF) : indicateurs, « Du réalisé au paiement », répartitions,
  lignes retenues et non comptées avec motif, arbitrages, thèses et jurys, formations,
  expertises, publications rapprochées de HAL (DOI ou similarité du titre), tableau CNECA.
- Mise à disposition des OSE individuels, une fois par version des chiffres, avec notification
  à l'agent et copie au responsable de département ; réclamations avec fil, acceptation qui
  rouvre la vérification, rejet ; réclamations ouvertes dans les priorités du validateur.
- Tableau CNECA paramétré (section « Tableau CNECA » : lignes, colonnes, sous-totaux,
  conditions) ; correction de la ventilation par le validateur, journalisée ; PDF conforme
  (logo, filigrane, « – », une décimale) avec code de vérification et page publique de
  vérification ; rappel de l'année précédente ; extrait xlsx et archive des tableaux.
- Tableaux de bord par département, de la direction générale et de la direction de la
  recherche, bascule eqTD / %, export dataformat.
- Réglages du site : logo et mentions des PDF.
- Événements : bilan exporté, OSE individuel mis à disposition, consulté par un tiers, tableau
  CNECA édité, réclamation ouverte, réclamation traitée.
- Sauvegarde et restauration, export et effacement des données personnelles des sorties.
- Tests `payment_test`, `outputs_test` et scénario Behat `outputs.feature`.

### Modifié

- Connecteur HAL : le type de document (`docType_s`) est lu et conservé.
- Navigation : boutons « Mon OSE » et « Bilan et sorties » ; les tableaux de bord sont ouverts
  aux responsables de département pour leurs départements.

### Corrigé

- Page d'arrivée du validateur : le bouton des réclamations ouvertes affichait une chaîne de
  langue manquante (`verifpriorityopen_claims`).
- Tableau CNECA conforme : il tient sur une page (libellés sur une ligne, QR code de
  vérification en en-tête) ; il débordait sur trois pages. Filigrane centré en paysage comme en
  portrait.

### Limites connues

- L'image PNG du tableau CNECA demande l'extension PHP Imagick ; sans elle, PDF et version
  imprimable seulement.
- Suite testée sur PostgreSQL seulement.

## mod_ose 0.8.0 — 2026-12-08

Version 2026120800, alpha. La mise à niveau depuis 0.7.0 crée les tables `ose_verif_agent`,
`ose_verif_line`, `ose_verif_decision`, `ose_confirm_request` et `ose_arbitration`, puis met en
file la validation d'office des campagnes déjà en vérification. Le jeu livré 2025-2026 gagne les
variables et tables de la vérification (seuil d'alerte, circuits par défaut, de refus, de TC été
et de surcharge, rubriques de destination et d'ajustement, clé d'appariement) ; une campagne
déjà paramétrée les reçoit en rechargeant le jeu livré ou en les ajoutant dans son paramétrage.

### Ajouté

- Vérification des déclarations (état « Vérification », jusqu'à la clôture) : rapprochement
  ligne à ligne de la déclaration et de l'initiale, clé de secours paramétrable
  (`cle_appariement`) et drapeau « appariement incertain » ; natures d'écart identique, heures
  modifiées, type modifié, type et heures modifiés, ajoutée, non réalisée, supprimée.
- Classement des lignes de cours : non réalisée, surcharge RH, hors établissement, TC été, sous
  plafond.
- Validation d'office paramétrée (page « Règles de validation ») : activation, périmètre,
  valeur comparée, tolérance, circuit ; ligne ajoutée ou en hausse « A vérifier », eqTD non
  calculable « Incomplète », circuit inconnu jamais validé. Tâche ad hoc idempotente
  `auto_validate`. Seuil d'alerte paramétrable (10 % par défaut).
- Circuits de validation par campagne (page « Circuits de validation ») : libellé, colonne du
  bilan, rôle (service, dérogatoire payé, pour information) ; jeu livré de quinze circuits.
- Pages du validateur : page d'arrivée par priorité, file de travail filtrable, page d'un agent
  avec initiale et déclarée côte à côte et graphique initial / déclaré / validé doublé de son
  tableau, formulaire de décision, confirmation des décisions en lot et de groupe, historique.
- Décisions sur une ligne, une sélection ou un groupe : valider dans un circuit, « Initiale »,
  « Déplacée » (vers un circuit ou une rubrique d'activité, eqTD recalculé), correction de la
  valeur de base, « En attente de confirmation », refus. Motif obligatoire sauf validation
  simple ; priorité ligne > groupe > office ; décisions versionnées et annulables ; décision
  concurrente refusée avec l'auteur et la date de l'autre.
- Demandes de confirmation à l'agent, au responsable de formation ou au responsable de
  département ; réponse dans Moodle, qui ne vaut jamais décision ; courriels d'envoi et de
  relance personnalisables, une relance par 24 heures ; export par destinataire.
- Arbitrages manuels P1 à P5 : ligne `MANUEL-…`, eqTD de congé, heures de surcharge RH,
  conversion TC ↔ TC été, plafonnement par remplacement, reclassement, ajustement, forçage ;
  registre exportable, affichage dans la déclaration de l'agent ; modèles proposés l'année
  suivante, jamais rejoués.
- Clôture d'un agent : validation, forcée au besoin avec exclusion des lignes en attente,
  réouverture motivée. Le jeu de résultats « validé » est alimenté par la vérification.
- Événements `verif_line_decided`, `verif_decision_revoked`, `arbitration_recorded`,
  `confirm_requested`, `confirm_answered`, `verif_agent_validated`, `verif_agent_reopened`.
- Sauvegarde et restauration, confidentialité et suppression de l'instance pour les cinq
  nouvelles tables.
- Tests : `tests/verification_test.php`, `tests/behat/verification.feature` ; sauvegarde et
  confidentialité de la vérification.

### Modifié

- Le validateur sans déclaration arrive sur la page de la vérification pendant la vérification.
- Le test des valeurs métier tolère les identifiants de rubrique employés comme clés de table.

## mod_ose 0.7.0 — 2026-12-07

Version 2026120700, alpha. La mise à niveau depuis 0.6.0 crée les tables `ose_result`,
`ose_recalc_run` et `ose_recalc_item`, puis lance, pour chaque campagne qui a des lignes, un
recalcul complet en tâche ad hoc qui remplit les résultats.

### Ajouté

- Interpréteur de formules en classes pures, sans accès à la base ni aux globales de Moodle
  (`\mod_ose\local\calc` : `decimal`, `lexer`, `parser`, `node`, `interpreter`, `analyser`,
  `order`, `trace`) : nombres à virgule ou à point, textes, `+ - × ÷`, parenthèses,
  comparaisons, `ET`/`OU`/`NON` ; fonctions `SI`, `MIN`, `MAX`, `ABS`, `ARRONDI`, `PLAFOND`,
  `VIDE`, `DANS`, `TABLE`, `LISTE` ; agrégats `SOMME`, `NOMBRE`, `SOMME_SI` sur les lignes d'un
  agent, filtrés par attribut ou par liste. Jamais d'`eval()`, aucune fonction PHP accessible ;
  longueur, profondeur et nombre d'étapes bornés.
- Arithmétique décimale exacte : BCMath s'il est présent, sinon un calcul en entiers qui donne le
  même résultat ; enregistrement au dix-millième ; arrondi d'affichage par une seule fonction
  (`decimal::format`).
- Trace de chaque évaluation : formule, valeurs substituées, tables lues, agrégats, version du
  paramétrage ; gabarit `mod_ose/calc_trace` commun à l'agent, au validateur et au banc d'essai.
- Erreurs non bloquantes : « non calculable » avec la liste des valeurs manquantes, clé de table
  absente sans défaut, division par zéro ; messages en français et en anglais avec la position
  dans la formule et l'identifiant en cause.
- Analyse statique à l'enregistrement du paramétrage : identifiants, listes et attributs de
  ligne inconnus, types incompatibles, agrégats hors de la synthèse, références circulaires ;
  ordre de calcul des indicateurs déduit de leurs dépendances.
- Exécution (`campaign_calculator`) : eqTD de la ligne par la formule de sa rubrique ; pour un
  agent, plafonds par rubrique puis indicateurs de synthèse dans l'ordre, pour le réalisé et pour
  le prévisionnel. Lignes lues par l'interface `line_source`, remplaçable dans les tests.
- Trois jeux de résultats jamais mêlés (`ose_result`) : initial, déclaré, validé (ce dernier
  fourni par la vérification, prompt 8). Recalcul des résultats d'un agent à chaque
  modification d'une ligne, de sa fiche, à la publication et au complément.
- Recalcul complet d'une campagne (`recalc.php`, tâche ad hoc `recalculate`) : par lots,
  reprenable, rapport avant/après (agents et lignes changés, écart total, plus forts écarts,
  indicateurs changés) ; à partir de l'état « Déclaration », rien n'est remplacé avant que le
  rapport soit confirmé. Lancé à l'enregistrement d'une version du paramétrage et après une
  restauration.
- Synthèse de la déclaration : indicateurs de l'année et du prévisionnel, chacun lié au détail de
  son calcul (`declaration_calc.php`), avec les plafonds de l'agent.
- Jeu livré 2025-2026 : listes `rubriques_cours`, `rubriques_activites`, `contextes_derogatoires`
  et indicateurs du B8 (`eqtd_etablissement`, `eqtd_activites`, `eqtd_conges`, `eqtd_cours`,
  `total_realise`, `total_sous_plafond`, `eqtd_derogatoires`, `hc_derogatoires`, `tc_ete_hc`,
  `hc_sous_plafond`, `eqtd_a_confirmer`).
- Confidentialité : export et effacement des résultats d'un agent ; la personne qui a lancé ou
  confirmé un recalcul en est dissociée. Les résultats ne sont pas sauvegardés : la restauration
  les recalcule.
- Tests : `calc_interpreter_test.php`, `calc_preset_test.php` (valeurs attendues dans
  `tests/fixtures/calc_2025_2026.json`), `calc_runtime_test.php`.

### Modifié

- `formula_evaluator` devient une façade de l'interpréteur ; son interface ne change pas.
- La tâche `refresh_lines` passe par le recalcul complet.

### À confirmer

Les points marqués « [À CONFIRMER] » dans le barème (B2, B4, B8, statut PRAG) ne touchent que
le fichier de paramétrage `db/presets/2025-2026.json` : les corriger ne demande aucune
modification du code, et une campagne déjà en cours les reçoit par une nouvelle version de son
paramétrage, suivie du recalcul complet.

## mod_ose 0.6.0 — 2026-12-06

Version 2026120600, alpha. La mise à niveau depuis 0.5.0 ajoute à `ose_line` les champs
`origdata`, `version`, `status` et `changed`, et crée les tables `ose_line_history` et
`ose_declaration` ; l'eqTD et l'état des lignes déjà publiées sont recalculés par une tâche ad
hoc.

### Ajouté

- « Ma déclaration » (`declaration.php`) : en-tête avec badge d'état, phrase sur ce qu'il reste
  à faire, échéance et compteurs menant aux listes filtrées ; onglets (synthèse d'abord, lignes
  à traiter, une rubrique par onglet) avec le nombre de lignes « A confirmer ».
- Synthèse : identité, indicateurs du paramétrage, tableaux par contexte et par rubrique pour
  l'année et pour le prévisionnel.
- Grille éditable : enregistrement en haut et en bas, filtres, recherche, tri, pagination
  au-delà de 100 lignes ajustée à `max_input_vars`, étiquettes pour les lecteurs d'écran,
  modifications non enregistrées signalées. Module AMD `declaration_grid` : enregistrement de
  chaque cellule à la sortie par le service web `mod_ose_save_line`, eqTD, état et compteurs mis
  à jour sur place, annonces pour les lecteurs d'écran.
- Détail d'une ligne (`declaration_line.php`) : valeur initiale et valeur déclarée côte à côte,
  détail du calcul, historique ; ajout d'une ligne (`declaration_add.php`) par un formulaire
  construit à partir du paramétrage.
- Règles de saisie réunies dans `\mod_ose\local\declaration\line_rules` : commentaire exigé
  pour une valeur préremplie modifiée et pour toute ligne ajoutée, ligne préremplie jamais
  supprimée, eqTD des missions saisi, rappel permanent sur les rubriques hors service ; version
  périmée refusée avec la valeur actuelle, les autres lignes enregistrées.
- Export et import xlsx au format du formulaire historique (`declaration_xlsx.php`) : aperçu des
  différences et confirmation, colonnes calculées ignorées, feuille illisible nommée, export en
  flux.
- Soumission (`declaration_submit.php`) refusée tant qu'une ligne est « A confirmer » ou
  incomplète ; récapitulatif des différences avec l'initiale, attestation, horodatage, accusé de
  réception unique ; rappel de la déclaration avant l'échéance.
- États de la déclaration, dont « Rouverte » avec sa propre échéance et « Non déposée » après
  l'échéance ; liste des déclarations du gestionnaire (`declarations.php`) pour traiter une
  déclaration non déposée sur la base de l'initiale ou la rouvrir.
- Rappels J-14, J-7, J-1 aux agents qui n'ont pas soumis (réglage
  `declarationreminderdays`), copie aux responsables de département au dernier.
- Responsable de département : lecture seule des déclarations, rubriques confidentielles
  masquées (`confidentialite_responsables`), liste avec recherche, filtre par état et badges.
- Prévisionnel : seules ses colonnes restent modifiables une fois l'année fermée ; synthèse
  (`forecast.php`) par agent avec l'écart au service dû, par département, par cursus et module,
  activités à réattribuer, export xlsx.
- Événements `line_updated`, `line_added`, `line_deleted`, `declaration_submitted`,
  `declaration_recalled`, `declaration_viewed` (lecture de la déclaration d'un autre).
- Paramétrage livré : variables `champ_commentaire`, `champs_realisation`,
  `champs_previsionnel`, `champ_type_heure`, `champ_contexte`,
  `champs_regroupement_previsionnel`, `realise_previsionnel_seul`, `previsionnel_a_reattribuer`,
  `rubriques_sans_ose`, `confidentialite_responsables`, `indicateur_service_du`.
- Sauvegarde et restauration de l'historique des lignes et des états de déclaration ;
  confidentialité : export et effacement de la déclaration et de l'historique d'un agent.
- Contrôle continu : étape `grunt` ; Behat lancé avec un navigateur pour le scénario
  `@javascript`.
- Tests : `declaration_test.php` et `declaration.feature`.

## mod_ose 0.5.0 — 2026-12-05

Version 2026120500, alpha. La mise à niveau depuis 0.4.2 crée les tables `ose_prefill_run`,
`ose_line_key`, `ose_prefill_line`, `ose_prefill_proposal`, `ose_publication`,
`ose_line_initial` et `ose_line` ; aucune donnée existante n'est modifiée.

### Ajouté

- Préremplissage des déclarations (`prefill.php`, `\mod_ose\local\prefill\generator`) : tâche
  ad hoc `generate_prefill`, à partir des seuls lots acceptés, par paquets, reprise sans doublon
  après une panne, avancement affiché. Rubriques enseignement, FC / CHELS, réunions (calendrier
  des instances × composition, S8, S12), encadrement, coordination, visites, missions,
  publications, formations et expertises reprises de la campagne précédente.
- Identifiants de ligne lisibles et stables (`COURS_00001`, `REU_00001`, `ENC_00001`,
  `MOD_00001`, `VIS_00001`, `MIS_00001`…), conservés d'une génération à l'autre et jamais
  réutilisés.
- Propositions d'arbitrage P1 à P5 (congé, surcharge RH, TC d'été, séances signalées, faible
  activité) : jamais appliquées d'office ; acceptées ou écartées une à une ou en lot, après une
  page de confirmation et avec un motif (`prefill_proposals.php`). Mention « arbitrage du
  validateur » sur les lignes concernées.
- Contrôles avant publication (`prefill_cases.php`) avec badges, bloquants en tête, liste des
  cas ; contrôles bloquants réglés par la variable `controles_bloquants` (par défaut noms non
  rapprochés, agents sans département, agents sans courriel). Synthèse par agent et écart avec la
  campagne précédente ; détail d'un agent (`prefill_agent.php`).
- Publication pour un agent, un département ou tous (`prefill_publish.php`) : instantané initial
  immuable `ose_line_initial`, copie de travail `ose_line`, notification à l'agent (fournisseur
  `declarationnotice`) et copie aux responsables de son département ; un agent n'est jamais
  publié ni notifié deux fois, même par deux publications simultanées ; envoi refusé tant
  qu'un destinataire pose problème. Aperçu du courriel sur la page de confirmation.
- Complément après publication : une source acceptée plus tard relance la génération ; les
  lignes nouvelles sont ajoutées « par l'établissement » sans écraser le travail de l'agent, qui
  en est prévenu.
- Page d'arrivée de l'agent : date de publication, nombre de lignes et lignes ajoutées depuis.
- Événements `prefill_generated`, `prefill_proposal_decided`, `initial_published`,
  `complement_added`.
- Paramétrage livré : liste `contextes_fc` ; variables `contexte_defaut`, `contexte_surcharge`,
  `realise_defaut`, `realise_a_confirmer`, `tc_ete_type`, `controles_bloquants`.
- Sauvegarde et restauration des sept nouvelles tables (données utilisateur) ; confidentialité :
  export des lignes de déclaration d'un agent, effacement de ses lignes, propositions,
  publications et instantanés.
- Générateur de tests : `create_accepted_batch`, paramétrage `preset:<nom>` et lignes de sources
  acceptées pour Behat ; page Behat « Pre-filling ».

## mod_ose 0.4.2 — 2026-12-05

Version 2026120405, alpha. La mise à niveau depuis 0.4.1 crée les tables
`ose_reassign_proposal` et `ose_reassign_ask`, ajoute `proposalid` et `coagentids` à
`ose_line_reassign`, dont l'index sur l'empreinte n'est plus unique ; chaque réattribution déjà
faite devient une proposition acceptée.

### Ajouté

- Circuit de validation des réattributions (`reassign_proposal.php`, `reassign_notifier`) :
  hors gestionnaire des sources, une réattribution est une proposition ; les collègues concernés
  reçoivent un message, confirment ou contestent avec un motif ; une contestation, ou un
  collègue sans compte, la renvoie au gestionnaire des sources qui applique ou refuse. L'auteur
  peut la retirer tant qu'elle n'est pas tranchée. Deux fournisseurs de messages :
  `reassignrequest` et `reassignarbitration`.
- Un enseignant propose depuis sa page de déclaration (« Un cours mal attribué ? ») : il voit
  ses lignes et les noms non reconnus, les lignes de ses collègues par une recherche précise, et
  ne propose que ce qui le concerne. Les demandes qui l'attendent y sont signalées.
- Une ligne peut revenir à plusieurs enseignants, chacun en co-intervention.
- Grille de saisie : listes filtrées au clavier (module AMD `mod_ose/combobox`) pour les noms
  (plusieurs, séparés par des virgules), les types d'heure (« CM/TD ») et les champs de texte
  (liste du paramétrage nommée par `suggest`, valeurs déjà saisies) ; sélecteur de date ;
  oui/non en liste. Les listes de données HTML restent l'aide sans JavaScript.
- Réattribution : choix des personnes dans une liste où l'on tape le nom, nombre de lignes
  cochées, option « toutes les lignes trouvées » sur toutes les pages.

### Modifié

- « Garder aussi la ligne pour la personne d'origine » devient « Enseignement partagé ».
- Le bas de la page de réattribution liste les propositions (en attente d'abord) puis les
  décisions appliquées.

## mod_ose 0.4.1 — 2026-12-05

Version 2026120404, alpha. La mise à niveau depuis 0.4.0 crée la table `ose_line_reassign` et
ajoute la colonne `reassignid` à `ose_source_line` ; aucune donnée existante n'est modifiée.

### Ajouté

- Réattribution des lignes attribuées à tort (`reassign.php`, `line_reassigner`) : recherche par
  mots, personne, source et dates, sélection multiple, agent cible, motif, confirmation,
  co-intervention possible. La décision est réappliquée à chaque nouvelle analyse tant que la
  ligne ne change pas, et s'annule. Périmètre limité à ce que chacun lit déjà.
- Rapport d'un dépôt : lien « Corriger ou compléter en ligne » quelle que soit l'origine du dépôt.

### Modifié

- Grille de saisie : un tableau, une ligne par élément, qui reprend les lignes du dépôt en
  vigueur. Correction, suppression et ajout de lignes ; le dépôt porte ce que la grille montre.
  Colonnes obligatoires marquées, listes déroulantes, suggestions de noms et de types d'heure,
  format de date indiqué. « Enregistrer et vérifier » affiche les remarques sous chaque ligne
  avant tout dépôt. Pagination sous la limite `max_input_vars`. La touche Entrée ne dépose plus.
- Rapport d'analyse : le contenu d'une ligne nomme ses champs, dates au format JJ/MM/AAAA.
- Un nom non reconnu reste signalé quand une autre anomalie de la ligne l'emporte sur son état.
- Barre de navigation : la destination de la page courante est mise en évidence.

### Corrigé

- « Ajouter des lignes » et les pièces jointes n'étaient accessibles qu'en dépliant la dernière
  ligne de la grille.
- Un dépôt par la grille remplaçait sans avertissement un dépôt fait par fichier.

## mod_ose 0.4.0 — 2026-12-04

Version 2026120403, alpha. La mise à niveau depuis 0.3.0 crée deux tables (`ose_hp_rule`,
`ose_connector_state`) ; aucune donnée existante n'est modifiée.

### Ajouté

- Connecteurs (`\mod_ose\local\connector`) : interface `connector` (test_connection, fetch,
  map), client séparé du connecteur, exécution par `sync_manager`. Chaque synchronisation crée un
  lot de source soumis au contrôle et à l'acceptation ; aucune n'écrit dans les déclarations.
- Page « Connecteurs » : état, dernière synchronisation réussie, dernier échec, âge du cache,
  boutons « Tester la connexion » et « Synchroniser maintenant ».
- Cache de la dernière réponse valide et bascule sur ce cache, annoncée à l'écran, quand le
  service ne répond pas. Synchronisation reprenable, sans lot à moitié écrit ni doublon.
- Emploi du temps (type C1) : import du fichier « Extraction HP » par le parcours commun,
  conversion des durées, développement des périodes en une séance par semaine, lignes non
  retenues avec leur motif. Le client du service web ne fait encore que tester l'adresse : ses
  opérations restent à renseigner pour l'établissement.
- Moteur de règles de classement (`ose_hp_rule`) : règles ordonnées et éditables, jeu
  « 2025-2026 » livré, compteur de séances par règle, simulation avant application, reprise
  d'une campagne à l'autre.
- Contrôles de l'emploi du temps : périodes développées, lignes non retenues, séances à
  plusieurs enseignants, chevauchements, enseignants non reconnus, et deux listes de
  signalement pour le validateur.
- Publications (type C2) : requête sur la collection de l'établissement, attribution aux
  agents, dédoublonnage, requête de contrôle par auteur dont les résultats sont proposés « à
  vérifier » et retenus ou écartés par le gestionnaire.
- Annuaire : point d'extension `directory_client` pour un export RH automatisé.
- Réglages du site `hpurl`, `hpuser`, `hppassword`, `halurl`, `halcollection`, `haldoctype`,
  `halyearsback` ; tâches planifiées `sync_hyperplanning` et `sync_hal`.
- Liste `hp_types_decomptes` et variables `hp_type_ete`, `hp_statuts_signales`,
  `hal_statuts_controle` ajoutées au jeu de paramètres « 2025-2026 ».
- Sauvegarde et restauration des règles de classement ; confidentialité : auteur d'une règle,
  et envoi du nom de l'agent à l'archive ouverte déclaré.

### Modifié

- Un type de source peut être alimenté par un connecteur : il n'est pas proposé aux déposants,
  et l'acceptation ou le rejet de son lot n'envoie pas de courriel.
- Le rapport d'un lot compte les propositions à vérifier.

## mod_ose 0.3.0 — 2026-12-04

Version 2026120402, alpha. La mise à niveau depuis 0.2.0 crée quatre tables ; aucune donnée
existante n'est modifiée.

### Ajouté

- Collecte des sources : page « Mes dépôts » pour les déposants désignés (plus proche échéance
  en tête, badge d'état, une action principale), dépôt par gabarit xlsx, par fichier xlsx, xls
  ou csv, ou par grille en ligne sans JavaScript.
- Douze types de source, S1 à S12, une classe `\mod_ose\local\source\<type>` chacun :
  colonnes, intitulés reconnus, scission d'une ligne à deux types d'heure, lecture de toutes
  les feuilles d'un planning, colonnes d'heures par type, rôles d'une thèse.
- Lot de dépôt (`ose_source_batch`, `ose_source_line`) : brouillon, déposé, contrôlé, accepté,
  rejeté avec motif, remplacé sans suppression. Fichier d'origine et pièces jointes conservés.
- Analyse commune : colonnes obligatoires, types, dates dans l'année (une date hors période est
  isolée et signalée, pas rejetée), doublons, rapprochement des noms. Correspondance de
  colonnes mémorisée par source ; cellules fusionnées propagées. Gros fichier analysé par une
  tâche ad hoc rejouable.
- Écran « Sources » du gestionnaire : matrice des sources et des déposants, relance
  individuelle ou groupée, rapport d'analyse, acceptation et rejet réservés à l'état
  « contrôlé ». Dépôts à contrôler dans les actions en attente du suivi de la campagne.
- Écran « Sources attendues » : type, périmètre, échéance et déposants de chaque source.
- Courriels par l'API Messages : ouverture, rappels avant l'échéance, relance, rejet,
  acceptation ; textes personnalisables sur la page « Courriels ». Table `ose_notification`
  qui garantit qu'un rappel n'est jamais envoyé deux fois.
- Réglages `reminderdays` et `analysisthreshold` ; tâche programmée d'envoi des notifications.
- Listes et variables des sources ajoutées au jeu de paramètres « 2025-2026 ».
- Sauvegarde, restauration et confidentialité étendues aux dépôts, aux notifications et aux
  modèles de courriel.

### Modifié

- Le lecteur de tableaux lit au besoin toutes les feuilles d'un classeur et propage les
  cellules fusionnées.
- L'assistant de création reprend la correspondance de colonnes de chaque source.

## mod_ose 0.2.0 — 2026-12-04

Version 2026120401, alpha. La mise à niveau depuis 0.1.0 crée sept tables ; aucune donnée
existante n'est modifiée.

### Ajouté

- Référentiel des agents (`ose_agent`), une fiche par agent et par campagne : liste filtrable,
  triable et paginée, formulaire, exclusion toujours décidée à la main et motivée, liste « à
  compléter » des agents sans département.
- Données d'absence (dates de congé ou d'arrêt, eqTD de congé) lues seulement avec
  `mod/ose:managehr` ou `mod/ose:verify`, et par l'agent pour les siennes ; le journal n'en
  consigne jamais la valeur.
- Parcours d'import commun (`\mod_ose\local\import\preview`) : gabarit, dépôt d'un fichier xlsx
  ou csv ou d'un contenu collé, correspondance des colonnes mémorisée, aperçu, erreurs ligne par
  ligne, confirmation unique, compte rendu. Deux imports l'utilisent : liste des enseignants et SLE.
- Écran de rapprochement liste des enseignants ↔ SLE : présents d'un seul côté, propositions par
  distance d'édition, doublons de courriel.
- Départements : gestion des noms, campus et responsables (un ou deux).
- Rapprochement des noms (`\mod_ose\local\matching\name_matcher`) : normalisation, clé « mots
  triés », alias, nom d'usage court, nom de famille unique, file « noms à rapprocher » avec
  propositions, éclatement des lignes à plusieurs enseignants. Alias repris d'une campagne à
  l'autre.
- Paramétrage des calculs en neuf pages à onglets : listes de valeurs, variables, tables,
  rubriques, synthèse de l'agent, circuits et paiement, règles et seuils, tableau CNECA, repères
  d'arbitrage. Brouillon par gestionnaire, banc d'essai d'une formule, simulation sur la
  campagne, versions (auteur, date, motif, différences), export et import JSON.
- Jeu de paramètres « 2025-2026 » livré dans `db/presets/2025-2026.json` et proposé à toute
  campagne sans paramétrage.
- Interface `\mod_ose\local\calc\evaluator` (validate, evaluate, trace) et son implémentation
  `formula_evaluator` : analyse et calcul d'une formule sans jamais exécuter de code.
- Reprises « Barèmes et listes », « Agents » et « Alias » de l'assistant de création désormais
  disponibles.
- Encadré « Ma situation » sur la page de l'agent.
- Page « Mon département » : entre collègues, seul le responsable d'un département lit les
  fiches des agents de ce département, en lecture seule et sans les données d'absence.
- Événements `agent_saved`, `config_saved`, `import_completed`, `name_resolved`.
- Sauvegarde, restauration et confidentialité étendues aux nouvelles tables.

### Modifié

- L'enregistrement d'une version du paramétrage est refusé si la version en vigueur a changé
  depuis le début de la modification : le second gestionnaire ne recouvre pas le premier.
- À partir de l'état « Déclaration », une nouvelle version du paramétrage exige un motif et est
  journalisée comme appelant le recalcul de la campagne.

### Base de données

- Nouvelles tables : `ose_agent`, `ose_alias`, `ose_unmatched`, `ose_config`,
  `ose_config_draft`, `ose_import`, `ose_import_map`.

## mod_ose 0.1.0 — 2026-12-04

Version 2026120400, alpha. Moodle 4.5 ou plus récent, PHP 8.1 ou plus récent.

### Ajouté

- Squelette du module d'activité : instance unique par établissement, formulaire de réglages,
  icônes, styles préfixés `ose-`, chaînes françaises et anglaises.
- Treize capacités réparties sur les rôles standard de Moodle ; aucun rôle propre au module.
- Responsabilités portées par des données (`\mod_ose\local\responsibility`) : déposant désigné
  d'une source, responsable d'un département. La capacité seule n'ouvre rien.
- Campagnes : création par un assistant en quatre étapes avec retour en arrière sans perte,
  modification des échéances, reprise des départements et des sources attendues de la campagne
  précédente.
- Machine à états du réalisé (préparation, collecte, contrôle, déclaration, vérification,
  validée, clôturée) et du prévisionnel (fermé, ouvert, clos, repris) : page de confirmation,
  motif obligatoire pour tout retour en arrière, mise à jour conditionnelle sous verrou, une
  seule campagne en cours par instance.
- Réouverture individuelle d'une déclaration pendant la vérification, avec échéance propre.
- Journal (`ose_log`) consultable et filtrable, et événements Moodle correspondants.
- Pages d'arrivée par rôle : agent (état de sa déclaration, responsabilités, historique),
  gestionnaire (frise des états, compteurs, transitions), direction (tableaux de bord, vides à
  ce stade) ; barre de navigation commune ; page sommaire « Administration ».
- Gabarits communs `list_filters`, `actions`, `status_badge`, `campaign_timeline`, `counters`.
- Sauvegarde et restauration, fournisseur de confidentialité.
- Générateur de tests, définitions d'étapes Behat, tests PHPUnit et Behat.
- Contrôle continu : style Moodle et `moodle-plugin-ci` sur trois combinaisons.
