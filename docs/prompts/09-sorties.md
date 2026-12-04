# Prompt 9 — Bilan de paiement, OSE individuels et extraits CNECA

```text
Implémente les sorties de mod_ose (état « validee »). Toutes sont calculées à partir du seul jeu
« validé » et figées en instantané à la clôture.

1. BILAN DE PAIEMENT (par agent)
Agrégation des eqTD validés par circuit, lignes « A vérifier », « Incomplète » et « NonValid »
exclues :
  sous_plafond = circuits comptant dans le service ; CongSpe = congés ; TCete = TC été ;
  une colonne par circuit dérogatoire ; nonverif = pour information.
La formule de paiement n'est pas codée : c'est une suite d'indicateurs nommés définie dans
l'administration du module (page « Paiement »), évaluée par l'interpréteur du prompt 7, avec
banc d'essai et simulation. Paramétrage initial (formule du script de paiement 2025-2026) :
  TCetepaye    = min(TCete, plafond TC été)                       (20 par défaut)
  sous_plafond = sous_plafond + max(TCete − plafond TC été, 0)
  solde        = sous_plafond + CongSpe − service
  HC           = min(max(solde, 0), plafond HC)
  h_derog      = somme des circuits « dérogatoire payé » + TCetepaye
  HC_derog     = max(h_derog + min(solde, 0), 0)
  heqTD à payer = HC + HC_derog
Les circuits « affichés pour information » (par défaut CHELS, RAPC, NonVerif) figurent dans le
bilan sans entrer dans le montant. Les colonnes du bilan et de son export se déduisent du
paramétrage (circuits + indicateurs) : en ajouter un n'exige aucun développement.
Écran : tableau par agent, filtres par département et statut, détail jusqu'à la ligne,
comparaison avec la campagne précédente (écart par colonne, alerte au-delà de 30 eqTD).
Export xlsx « bilan de paiement », feuilles : Bilan (nom, service, plafond, sous_plafond,
CongSpe, nonverif, une colonne par circuit, TCetepaye, solde, HC, HC_derog, heqTD à payer),
Bilan heures par agent, Détail heures (agent, identifiant, cursus, module, intitulé, type,
heures déclarées, eqTD, validation, commentaire), Heures par catégorie, Arbitrages manuels,
Lignes en attente, Comparatif avec l'année précédente, Hors établissement.
Chaque export est horodaté, conservé et jamais écrasé.

2. OSE INDIVIDUEL VALIDÉ
Page consultable par l'agent, exportable en PDF :
- identité, département, statut, mention d'entrée au 1er janvier le cas échéant ;
- indicateurs : heures retenues (dont non vérifiées), obligation de service et plafond HC, solde
  sous plafond, heures à payer ;
- « Du réalisé au paiement » : barre empilée (obligation couverte, HC payées, au-delà du plafond
  non payées, dérogatoires payées, dérogatoires imputées sur le service, non vérifiées) et
  détail du calcul ;
- répartitions : par nature d'activité (enseignement en formation initiale, formation continue,
  encadrement, missions, réunions, coordination, visites et innovation, congés), par type
  d'heure, par mois de l'année universitaire ; synthèse par module ;
- détail des lignes retenues par activité, avec statut lisible (« Validé sous plafond »,
  « TC été (dérogatoire) », « Dérogatoire : … », « Non vérifié, hors paiement », « Congé spécial »)
  et indicateur « compté dans le paiement » ;
- déclarations non comptées, chacune avec son motif (refusée, incomplète, non réalisée, réalisée
  par un autre enseignant, absence à la réunion, incluse dans une mission, non confirmée) et le
  commentaire du validateur ;
- arbitrages manuels le concernant ;
- thèses et jurys de l'année et de l'année précédente (rôle, étudiant, titre, eqTD) ;
- formations suivies, formations obligatoires (liste paramétrable, par défaut : formation
  initiale à la pédagogie, formation aux transitions écologiques), expertises ;
- publications : déclarées, présentes ou non dans HAL (recherche par DOI, sinon par titre avec
  similarité ≥ 0,8), publications HAL non déclarées proposées à l'agent, type de production,
  place dans la liste des auteurs, années récentes (4 ans).
Notification à l'agent à la mise à disposition, copie au responsable de département, avec le
résumé « X eqTD retenues pour une obligation de Y, soit Z heqTD à payer » et le délai de
réclamation (2 mois par défaut). Une réclamation ouvre un fil dans Moodle et, si le validateur
l'accepte, une réouverture tracée.

3. TABLEAU CNECA (enseignants-chercheurs uniquement)
Tableau à 6 colonnes : Activité | Licence | Master | Doctorat | FC rémunérée | Total.
Lignes : Cours ; TD/TP ; TC ; Autres heures d'enseignement ; Sous-total enseignement ;
Organisation de visites pédagogiques ; Accompagnement de visites ou voyages d'études ;
Encadrement de stages ; Encadrement de mémoires de fin d'étude / thèses vétérinaires ;
Encadrement de travaux bibliographiques ; Encadrement de travaux non bibliographiques ;
Tutorats ; Encadrement de résidents/DESV ; Activité d'orientation professionnelle ;
Membre de jurys ; Innovations pédagogiques ; Coordination de module ; Réunions ; Missions ;
Non classé (masquée si nulle) ; Total.
Cellule = somme des eqTD validés, non vérifiées comprises, congés exclus.
Ventilation, entièrement paramétrable par campagne (aucune liste en dur) :
- ligne d'un cours selon le type d'heure (CM → Cours ; TD, TP → TD/TP ; TC et TC été → TC) ;
- colonne d'un cours selon une table cursus → niveau ; « FC rémunérée » si le circuit de
  validation est marqué comme tel ; niveau par défaut paramétrable ;
- table type d'encadrement → (ligne, colonne) ;
- visites, innovation, coordination, réunions, missions → ligne du même nom, colonne par défaut.
Le validateur peut corriger la ventilation d'une ligne pour un agent (arbitrage tracé).
Sorties : affichage dans l'OSE individuel ; image et PDF « conformes » (logo, titre
« Tableau CNECA – Service d'enseignement <campagne> », nom et département, date d'édition,
mention « Conforme aux heures validées dans OSE <campagne> », filigrane, zéros affichés « – »,
une décimale) ; code de vérification unique renvoyant à une page Moodle qui confirme
l'authenticité du tableau ; rappel du tableau de l'année précédente.
Export groupé : un fichier xlsx « Extrait CNECA » avec une ligne par agent et par cellule, et une
archive des tableaux individuels, pour un département ou pour l'établissement.

4. TABLEAUX DE BORD
- Par département (responsable de département, direction) : enseignants, heures réalisées,
  obligation de service, heures à payer ; répartition par type de charge (sous plafond, congés,
  non vérifiées, formation continue, TC été, surcharge RH, autres dérogatoires) et par nature
  d'activité, par enseignant ; bascule eqTD / %.
- Direction générale : synthèse par département, charge moyenne par enseignant-chercheur,
  formations obligatoires réalisées, thèses dirigées.
- Direction de la recherche : publications déclarées, absentes de HAL, HAL non déclarées,
  production par année, place dans les auteurs, expertises.
- Tous les tableaux s'exportent en xlsx via l'API dataformat de Moodle.

MISE EN FORME ET PRATIQUES
- Bilan : modèle de liste ; le « détail » d'un agent est une page (lien dans la colonne
  d'actions, returnurl), pas un volet dépliant. Les écarts au-delà du seuil portent un badge
  « à regarder » et se filtrent.
- OSE individuel : une page aux titres hiérarchisés, les indicateurs en tête dans une rangée de
  cartes Bootstrap, puis une section par bloc de la liste ci-dessus. Le statut de chaque ligne
  est un badge au libellé lisible. Lue par l'agent sur un téléphone, la page reste utilisable :
  tableaux dans un conteneur à défilement horizontal (table-responsive).
- Graphiques (barre empilée, répartitions, tableaux de bord) : API core\chart_*, chacun doublé
  du tableau de ses valeurs ; la bascule eqTD / % est un paramètre d'URL, pas un script.
- PDF : classes dans mod_ose\pdf (ose_pdf, cneca_pdf, bilan_pdf) sur lib/pdflib.php ; logo et
  mentions de l'établissement réglés dans l'administration du module (zone de fichiers), pas
  dans le code. Le PDF dit la même chose que la page : un test compare leurs chiffres.
- Image du tableau CNECA : produite à partir du PDF ou d'un gabarit HTML imprimable ; si
  l'extension PHP nécessaire manque, le module le dit et propose le PDF seul.
- Code de vérification : jeton aléatoire non devinable, unique, enregistré avec l'empreinte des
  chiffres du tableau ; la page de vérification, accessible sans compte, ne montre que le nom,
  la campagne, la date d'édition et « conforme » ou « modifié depuis » — aucune autre donnée.
- Exports xlsx et archive des tableaux : écrits en flux, en tâche ad hoc au-delà d'un seuil,
  conservés dans une zone de fichiers avec leur horodatage et leur auteur ; la liste des
  exports est une page du module. Téléchargement contrôlé par capability dans ose_pluginfile.
- Notification de mise à disposition : texte personnalisable dans la page « Courriels » ; un
  seul envoi par agent et par version validée.
- Réclamation : formulaire de l'agent, fil de réponses, état (ouverte, acceptée, rejetée) en
  badge ; elle entre dans les actions en attente du validateur.
- Événements : bilan exporté, OSE individuel mis à disposition, consulté par un tiers, tableau
  CNECA édité, réclamation ouverte et traitée.
- INSTALL.md : sections « Bilan de paiement », « OSE individuels », « Tableau CNECA »,
  « Tableaux de bord », « Exports et API » ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Tests du paramétrage de paiement 2025-2026 (fixtures) : agent sous son service ; agent
  au-dessus du plafond HC ; dérogatoires imputées sur un solde négatif ; TC été au-delà de 20 ;
  circuits pour information exclus du montant.
- Test de cohérence : pour chaque agent, somme des lignes retenues = sous_plafond + CongSpe +
  dérogatoires + nonverif, à 0,01 près.
- Tests de ventilation CNECA sur un agent fictif couvrant chaque ligne et chaque colonne.
- Un agent ne peut ouvrir que son propre OSE et son propre tableau CNECA, par les pages comme
  par l'adresse directe des fichiers.
- Test : la page de vérification d'un tableau ne révèle rien pour un code inconnu et signale un
  tableau dont les chiffres ont changé depuis l'édition.
- Test Behat (sans JavaScript) : un agent consulte son OSE validé et télécharge son PDF ; un
  gestionnaire exporte le bilan.
- Export du bilan d'une campagne de 300 agents dans les limites de mémoire par défaut.
- phpcs sans écart, suite verte sur PostgreSQL et MariaDB, version.php et CHANGELOG.md à jour.
```
