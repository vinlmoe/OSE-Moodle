# Prompt 10c — Dossier permanent : formations et expertises hors campagne

```text
Certains éléments (formations, expertises) ne dépendent pas de la campagne : permets leur
déclaration à tout moment, y compris par la direction, et leur conservation d'une année sur
l'autre.

1. DOSSIER PERMANENT
- Tables ose_record (personne : compte, identifiant RH, nom ; rubrique, données, début, fin
  — zéro : en cours —, origine agent ou direction, état actif ou supprimé, auteurs) et
  ose_record_history (action, avant, après, auteur, date).
- Rubriques : variable rubriques_permanentes (défaut formations, expertises ; « aucune » le
  désactive). Rubrique à champ date : entrée ponctuelle ; sinon une période, fin facultative.
- Saisie à tout moment, quel que soit l'état de la campagne : l'agent pour lui-même, la
  direction (capacité mod/ose:managerecords, clonée de managecampaign) pour chacun ; l'agent
  ne modifie pas ce que la direction a saisi.

2. CONSERVATION ET SORTIES
- Chaque campagne lit les entrées de la personne dont la période la recoupe ; l'OSE individuel,
  l'extrait annuel et les tableaux de bord les ajoutent aux lignes de la déclaration, sans
  doublon ; une formation obligatoire suivie une année précédente compte encore.
- La reprise de l'année précédente et le prévisionnel amont ne reprennent plus ces rubriques.
- Onglet de la rubrique dans la déclaration : entrées de l'année et lien vers le dossier.
- Reprise de l'existant : verser au dossier les lignes d'une campagne, une seule fois.

3. TRACE
- Rien n'est effacé : suppression = état, rétablissement par la direction ; historique de chaque
  geste avec avant et après, affiché dans le dossier ; journal record_add, record_update,
  record_delete, record_restore, record_imported.
- Sauvegarde, restauration, confidentialité, suppression avec l'activité.

CRITÈRES D'ACCEPTATION
- Une expertise en cours déclarée l'an passé figure dans l'OSE de cette année sans ressaisie ;
  close avant la campagne, elle n'y figure plus et l'historique garde les deux états.
- Une formation obligatoire suivie l'an passé compte encore cette année.
- L'agent ne modifie ni ne supprime une entrée de la direction ; un autre agent n'ouvre pas son
  dossier.
- Préremplissage avec le dossier : ni formation ni expertise reprises de l'an passé ; sans
  dossier (« aucune ») : reprises comme avant.
- phpcs sans écart, suite verte, Behat vert, version.php et CHANGELOG.md à jour.
```

## Complément (0.15.1) : validation par la direction

Demande : « Une fois validé par la direction plus de modifications possible seul la direction peu
faire une mise a jour ».

```
- Champs validated (date, 0 = à valider) et validatedby sur ose_record.
- L'agent modifie ou supprime son entrée tant qu'elle est à valider ; validée, ou saisie ou
  modifiée par la direction, seule la direction la met à jour (et elle reste validée).
- Direction : « Valider » sur une entrée, « Tout valider » sur un dossier, colonne « À valider »
  dans la vue d'ensemble ; geste tracé (historique, journal record_validate).
- Mise à jour : entrées de la direction validées, et celles d'un agent déjà modifiées par
  quelqu'un d'autre que leur auteur.
- Sauvegarde, restauration, confidentialité (validatedby), tests.
```
