# Prompt 10a — Saisie par l'enseignant en collecte, prévisionnel amont validé par la direction

```text
Complète mod_ose par deux circuits tenus par les enseignants eux-mêmes, qui alimentent le
préremplissage par le même chemin que les autres sources, sans doublon.

1. SOURCE « SAISIE PAR L'ENSEIGNANT » (phase de collecte)
Certains enseignements (Master extérieur notamment) ne figurent dans aucune source : chaque
enseignant les saisit lui-même.
- Source attendue : case « saisie par chaque enseignant » et restrictions « champ = valeurs
  permises » (une par ligne, valeurs séparées par « ; », ex. « cursus = Master extérieur »).
  Le déposant désigné ou le département ne servent plus : tout agent de la campagne qui a un
  compte et la capacité mod/ose:deposit dépose pour lui-même.
- Un lot par enseignant : déposer remplace seulement son propre lot précédent. Saisie dans la
  grille en ligne (pas de fichier) ; le champ « agent » est rempli d'office par l'enseignant ;
  les listes de la grille ne proposent que les valeurs permises.
- Contrôle : l'agent est toujours le déposant ; une ligne hors restriction est une anomalie.
  Lot sans anomalie ni ligne non rapprochée : accepté d'office ; sinon le gestionnaire des
  sources décide comme pour un autre lot.
- Continuité : la première grille d'un enseignant reprend ses lignes du prévisionnel validé
  qui entrent dans les restrictions (S1 depuis la rubrique enseignement).
- Préremplissage : une étape par lot accepté, comme les autres sources.

2. PRÉVISIONNEL AMONT (avant l'année)
Troisième machine d'états de la campagne « planstate » : fermé → saisie → validation → validé
(retours en arrière permis avec motif, sauf campagne clôturée).
- Préremplissage administratif (gestionnaire de campagne, fermé ou saisie) : pour chaque agent,
  les lignes de la campagne précédente annoncées au prévisionnel (champs_previsionnel) et celles
  des rubriques reprises d'une année sur l'autre ; relancé, il n'écrase aucune ligne retouchée.
- Saisie (enseignant, état « saisie ») : ajouter, modifier, supprimer des lignes, dans les
  rubriques du paramétrage, sans les champs de réalisation ni de prévisionnel ; puis
  soumettre. eqTD prévu affiché.
- Validation par la direction seule (capacité mod/ose:validateplan, gestionnaire) : ligne à
  ligne, comme la vérification de fin d'année. Seules les lignes ajoutées, modifiées ou
  supprimées par l'enseignant sont à valider ; une ligne préremplie par l'administration et
  laissée telle quelle est réputée validée. Refus motivé : une ligne ajoutée est écartée, une
  ligne modifiée ou supprimée revient à la proposition de l'administration. Tout décidé : le
  prévisionnel de l'agent est validé. La direction peut le rendre à l'enseignant.
- Tables ose_plan (un par agent) et ose_plan_line ; journal ; événements ; sauvegarde,
  restauration, confidentialité.

3. PRÉREMPLISSAGE DE FIN D'ANNÉE
Prévisionnel validé (planstate « validé ») : nouvelle étape « plan » après les sources et
avant la reprise de l'année précédente.
- Appariement : même agent, même rubrique, et chaque champ d'identification renseigné au
  prévisionnel (texte ou liste, hors commentaire, réalisation, prévisionnel) égal, à la casse et
  aux accents près, à celui d'une ligne de source de la génération.
- Ligne prévue retrouvée dans une source : la source l'emporte, aucune ligne de plus.
- Ligne prévue non retrouvée : ligne préremplie d'origine « prévisionnel » (drapeau
  « Prévu »), réalisation « à confirmer » ; si une source a rechargé la rubrique pour l'agent,
  drapeau « Prévu, non retrouvé ».
- La reprise de l'année précédente saute les lignes déjà portées par le prévisionnel
  (y compris celles que l'enseignant y a supprimées).
- Comparatif (page « Prévisionnel et préremplissage ») : par agent, lignes retrouvées (heures
  prévues et préremplies), prévues non retrouvées, préremplies non prévues.

4. SIMPLICITÉ POUR LES ENSEIGNANTS, PARAMÈTRES POUR LE GESTIONNAIRE
- Paramètres du prévisionnel par campagne (ose_campaign.planoptions, JSON) : consignes, date
  limite et fermeture à échéance, eqTD affiché, rubriques ouvertes, ajouter / modifier /
  supprimer les propositions, validation (changements, toutes les lignes, aucune), sources de la
  proposition administrative, usage en fin d'année et drapeau « Prévu, non retrouvé ». Valeurs
  par défaut : le circuit ci-dessus ; reconduits sur la campagne suivante sans la date limite.
- Consignes propres à chaque source saisie par l'enseignant (ose_source_def.instructions).
- Enseignant : encadré « À faire » sur la page d'accueil ; une phrase d'état, les consignes et la
  marche à suivre en tête de « Mon prévisionnel » ; seules les rubriques qui ont des lignes ; un
  bouton « Ajouter une ligne » ; avant soumission, ce que la direction examinera.

CRITÈRES D'ACCEPTATION
- Un enseignant dépose un lot « Master extérieur » ; un autre enseignant aussi : deux lots
  courants, aucun ne remplace l'autre ; une ligne « Licence » est une anomalie et laisse le lot
  au gestionnaire ; un lot conforme est accepté d'office.
- Préremplissage administratif puis modification d'une ligne et ajout d'une autre : seules ces
  deux lignes sont à valider ; refuser la modification rend la valeur d'origine.
- Préremplissage de fin d'année : une ligne prévue retrouvée dans S1 n'est pas doublée ; une
  ligne prévue non retrouvée est préremplie avec le drapeau ; la reprise ne double pas une
  ligne du prévisionnel.
- Paramètres : ajout interdit, rubrique fermée, date limite fermante, toutes les lignes à
  valider (proposition refusée écartée), aucune validation, fin d'année désactivée, reconduction.
- phpcs sans écart, suite verte, version.php et CHANGELOG.md à jour.
```
