# Prompt 10 — Historique, clôture, archivage et données personnelles

```text
Implémente la conservation de l'historique de mod_ose.

CLÔTURE D'UNE CAMPAGNE (transition 6 → 7, irréversible, double confirmation)
- Préconditions : tous les agents validés ou explicitement classés « non traité » avec motif ;
  aucune demande de confirmation ouverte ; bilan de paiement exporté au moins une fois.
- Effets : instantané figé de tout (référentiels, barèmes, sources, initiales, déclarations,
  décisions, arbitrages, bilan, tableaux CNECA) ; empreinte SHA-256 de l'instantané enregistrée
  au journal ; passage en lecture seule vérifié au niveau des fonctions d'écriture, pas seulement
  de l'interface.
- Toute correction postérieure passe par un « correctif après clôture » : document séparé,
  rattaché à la campagne, qui liste les lignes concernées, le solde avant et après, l'ajustement
  de paiement en heqTD et l'action à mener (« trop-perçu à régulariser », « complément à
  verser », « aucun effet sur le paiement »). L'instantané d'origine n'est jamais modifié.

HISTORIQUE CONSULTABLE
- Agent : toutes ses campagnes (déclaration, OSE validé, tableau CNECA), courbe pluriannuelle
  des heures retenues, du service et des heures à payer.
- Gestionnaire et direction : comparaison entre campagnes par agent, département, cursus,
  module, rubrique et circuit ; suivi d'un module ou d'une mission dans le temps.
- Chaque ligne affiche sa généalogie : source et lot d'origine → initiale → déclarée → décisions.
- Le prévisionnel de N est conservé à côté du réalisé de N+1, avec l'écart prévu / réalisé par
  agent et par module.

REPRISE DE L'EXISTANT
- Import de l'historique antérieur au plugin à partir des classeurs existants : « tableau
  détaillé » (agent, uid, cursus, module, intitule, type, hdeclare, eqTD, validation, com) et
  « bilan de paiement ». Les campagnes importées sont créées directement à l'état « cloturee »,
  marquées « importée », sans initiale ni décisions.

DONNÉES PERSONNELLES ET SÉCURITÉ
- API Privacy complète : déclaration des données, export et suppression par utilisateur.
  Durée de conservation paramétrable par catégorie (pièces justificatives, données de congé et
  de maladie, déclarations, bilans). Les dates d'absence sont visibles des seuls détenteurs de
  mod/ose:managehr et mod/ose:verify ; l'agent voit les siennes.
- À l'échéance de conservation : anonymisation des campagnes anciennes (agrégats conservés).
- Tout accès à la déclaration d'autrui est journalisé.
- Sauvegarde / restauration du module incluant campagnes et fichiers, avec option « sans
  données personnelles » (structure, barèmes et gabarits seulement).
- Aucune donnée ne sort de Moodle hors des connecteurs configurés ; les appels sortants ne
  transmettent que les paramètres de recherche nécessaires.

MISE EN FORME ET PRATIQUES
- Clôture : page de préconditions (une ligne par précondition, badge remplie / non remplie,
  lien vers ce qui bloque), puis deux confirmations successives dont la seconde demande de
  ressaisir le libellé de la campagne. La prise d'instantané est une tâche ad hoc reprenable ;
  la campagne ne passe à « cloturee » qu'une fois l'empreinte enregistrée.
- Lecture seule : un point de passage unique (mod_ose\local\campaign_guard::require_writable)
  appelé par toute méthode d'écriture ; un test parcourt les classes d'écriture et les
  fonctions externes et échoue si l'une d'elles ne l'appelle pas.
- Empreinte : calculée sur une sérialisation canonique (ordre des tables, des lignes et des
  champs fixé, décimales normalisées), identique sur PostgreSQL et MariaDB.
- Historique : pages en lecture seule suivant le modèle de liste ; sélecteur de campagne en
  filtre GET ; courbes core\chart_line doublées de leur tableau ; généalogie d'une ligne en
  page de détail (frise source → initiale → déclarée → décisions, avec auteur et date).
- Reprise de l'existant : parcours d'import commun (aperçu, erreurs ligne par ligne,
  confirmation) ; agents rapprochés par le name_matcher, noms non reconnus mis en file, jamais
  créés d'office.
- Fournisseur de confidentialité, règle de suppression à écrire noir sur blanc dans
  INSTALL.md : pour un agent, effacement de ses déclarations, pièces et données d'absence dans
  les campagnes non clôturées, anonymisation dans les campagnes clôturées (les agrégats et le
  bilan de paiement restent des pièces comptables) ; pour un gestionnaire, un déposant ou un
  validateur, dissociation de son identifiant dans les décisions, dépôts et journaux, sans
  toucher aux données des agents. Point à valider par l'établissement avant mise en production.
- Anonymisation à échéance : tâche planifiée désactivée par défaut, avec un mode « à blanc »
  qui liste ce qui serait anonymisé sans rien écrire.
- Sauvegarde et restauration : test d'aller-retour complet (paramétrage, campagnes, lignes,
  décisions, fichiers) ; la copie désigne ses propres campagnes, référentiels et lots ; l'état
  « déjà notifié » et les empreintes suivent ; l'option « sans données personnelles » est
  testée (aucun userid, aucun nom dans la sauvegarde).
- README, « Points à connaître avant une mise en production » : sauvegarde (ce qui suit, ce
  qui ne suit pas, la base et moodledata restent le filet de sécurité), données personnelles,
  journaux, rôles. INSTALL.md : sections « Clôture et historique », « Données personnelles
  (RGPD) », « Sauvegarde et restauration » ; tableau des tests complété.

CRITÈRES D'ACCEPTATION
- Test : aucune fonction externe ni page ne peut écrire dans une campagne clôturée.
- Test : l'empreinte recalculée d'une campagne clôturée est identique à celle du journal, sur
  PostgreSQL comme sur MariaDB.
- Tests du provider Privacy (export et suppression, agent et personnel).
- Test d'aller-retour sauvegarde / restauration, avec et sans données personnelles.
- Import d'un tableau détaillé et d'un bilan d'exemple, puis affichage de l'historique d'un agent.
- phpcs sans écart, version.php et CHANGELOG.md à jour.
```
