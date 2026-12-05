# Prompt 9b — Référentiels d'activités : formations, missions, référents de stage, thèses

```text
Complète mod_ose par quatre référentiels d'activités tenus dans le module, chacun alimentant le
préremplissage par le même chemin que les autres sources (lot de source, contrôle, acceptation),
sans jamais écrire dans une déclaration.

1. TYPES DE FORMATION (administration du module, paramétrage de la campagne)
Nouvelle section du paramétrage « Types de formation », une ligne par type :
  identifiant, libellé ; décompte : « pour information » ou « formation obligatoire » ;
  preuve : « versée par l'agent », « versée par un déposant désigné » ou « aucune preuve ».
- Le champ « formation » de la rubrique Formations suivies propose les libellés des types.
- Formation obligatoire : remplace la liste « formations_obligatoires » (gardée en repli si la
  section est vide) dans l'OSE individuel et le tableau de bord de la direction.
- Preuve versée par l'agent : la ligne de formation porte une pièce jointe (zone de fichiers
  « proof », une par ligne de déclaration) ; tant qu'elle manque, la ligne porte un badge
  « preuve manquante » et le validateur la voit dans sa file.
- Preuve versée par un déposant : nouveau type de source S13 « Attestations de formation »
  (agent, type de formation, date, heures), déposé par le déposant désigné de la source
  attendue, attestations en pièces jointes du lot ; chaque ligne devient une ligne préremplie
  de la rubrique Formations suivies, preuve réputée versée.
- Aucune formation ne donne d'eqTD : le décompte « pour information » n'entre pas dans le service.

2. MISSIONS (tableau du module)
Page « Missions » (gestionnaire) : catalogue des missions de la campagne (libellé, eqTD par
défaut, description) et tableau missions × agents (agent, eqTD accordés, commentaire). Bouton
« Verser au préremplissage » : connecteur interne « missions » (type C5) qui crée un lot avec une
ligne par affectation, attribuée à l'agent sans rapprochement de nom. Le dépôt S10 reste possible.
Reprise de la campagne précédente proposée (catalogue et affectations).
Mission tenue à plusieurs : quote-part en pourcentage par titulaire (100 par défaut) ; eqTD et
points RIPEC C2 accordés au prorata, sauf valeur saisie ; somme des quotes-parts signalée au-delà
de 100 %. RIPEC C2 : points et groupe (G1, G2, G3) par mission ; enveloppe annuelle répartie au
prorata des points (valeur du point = enveloppe ÷ total des points ; valeur fixe sans enveloppe) ;
plafond en euros par groupe (G1 18 000, G2 12 000, G3 6 000), l'agent ayant le plus élevé des
groupes de ses missions ; montant ramené au plafond, ce que les plafonds retiennent réparti entre
les autres agents ; plafonnements affichés (page des missions, page de l'agent chez le
validateur) ; export RH par affectation.

3. RÉFÉRENTS DE STAGE (lien avec StageCompagnon, mod_stage)
Connecteur « stage » (type C3), disponible si mod_stage est installé. Réglages de la campagne :
activités « Gestion des stages » à lire (une par promotion), type d'encadrement attribué
(variable « referent_type_encadrement », par défaut « Enseignant référent »).
« Synchroniser maintenant », déclenché par le gestionnaire (aucune tâche planifiée), relit les
attributions stage_entry_teacher des activités choisies à cet instant et :
- enregistre l'instantané daté « étudiants ↔ enseignants référents » (table ose_referent :
  campagne, activité, promotion, étudiant, enseignant, agent, date de l'instantané) ;
- crée un lot C3 : une ligne d'encadrement par couple enseignant-étudiant, attribuée à l'agent
  dont le compte est l'enseignant ; un enseignant sans fiche d'agent est signalé.
Lecture seule : aucun appel ni aucune écriture dans mod_stage.

4. THÈSES (lien avec ThesisManager, mod_these)
Connecteur « these » (type C4), disponible si mod_these est installé. Réglages : activités
« Gestion des thèses » à lire, état minimal du dossier (par défaut : soutenance programmée),
soutenances retenues entre le début et la fin de la campagne. Instantané daté (table
ose_thesis_role : campagne, dossier, étudiant, titre (masqué si confidentiel), date de
soutenance, rôle, enseignant, agent) et lot C4 : une ligne d'encadrement par rôle tenu
(directeur, président, membre), type d'encadrement donné par les variables
« these_role_director », « these_role_president », « these_role_members ». Les membres sans compte
Moodle sont ignorés et comptés dans le compte rendu.

5. TABLEAUX PARTAGÉS
Les instantanés des référents et des thèses se consultent sur une page du module (filtres,
téléchargement dataformat) et se lisent par les autres modules :
- API PHP \mod_ose\api\activity_tables (référents d'un étudiant, étudiants d'un enseignant,
  rôles de thèse d'un enseignant, pour une campagne ou la dernière) ;
- services web mod_ose_get_referents et mod_ose_get_thesis_roles (capacité mod/ose:viewall ou
  l'enseignant lui-même) ;
- lien stable : /mod/ose/activity_tables.php?id=<cmid>&table=referents|theses.

MISE EN FORME ET PRATIQUES
- Pages rendues par le serveur, listes filtrées en GET, téléchargement par l'API dataformat.
- Les connecteurs stage et these suivent l'interface connector : fetch() lit les tables de
  l'autre module et rend un instantané JSON, map() en tire les lignes ; même cache, même
  transaction, même absence de doublon que les connecteurs existants.
- Les noms de tables d'un autre module ne sont lus que si le module est installé
  (core_component::get_component_directory) ; sinon le connecteur dit « module absent ».
- Événements : instantané de référents enregistré, instantané de thèses enregistré.
- Sauvegarde, restauration et confidentialité des nouvelles tables et de la zone « proof ».
- INSTALL.md : sections « Types de formation », « Missions », « Référents de stage et thèses »,
  « Tableaux partagés » ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Une formation obligatoire réalisée apparaît comme telle dans l'OSE individuel ; une formation
  « preuve par l'agent » sans pièce est signalée, avec pièce ne l'est plus.
- Un lot S13 donne des lignes de formation avec preuve versée.
- Missions : deux affectations donnent deux lignes de mission préremplies, avec leurs eqTD ; une
  mission partagée à 50/50 donne à chacun la moitié des eqTD et des points ; un agent qui a une
  mission G3 et une G2 est plafonné à 12 000 € ; l'enveloppe est entièrement répartie tant qu'un
  agent reste sous son plafond.
- Référents : un instantané sur deux activités mod_stage donne une ligne par couple ; rejoué sans
  changement, aucun nouveau lot ; un enseignant sans fiche est signalé.
- Thèses : seules les soutenances de la période et de l'état minimal sont retenues ; un titre
  confidentiel n'est pas copié.
- Les services web refusent un tiers sans capacité.
- phpcs sans écart, suite verte, version.php et CHANGELOG.md à jour.
```
