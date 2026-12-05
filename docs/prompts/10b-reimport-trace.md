# Prompt 10b — Réimport des sources sans écraser les modifications des agents, trace complète

```text
Garde une trace de tout dans mod_ose, notamment pour qu'un réimport de document ne change pas
une modification d'un agent.

1. RÉIMPORT APRÈS PUBLICATION
- L'identifiant d'une ligne préremplie dépend de toutes ses données : une source corrigée donne
  de nouveaux identifiants. Le complément ne doit ni doubler la ligne publiée ni la réécrire.
- À chaque génération, une ligne publiée d'origine administrative dont l'identifiant a disparu
  est rapprochée (même agent, même rubrique, règles de rules.json, valeurs d'origine de la ligne)
  d'une ligne préremplie nouvelle. Trouvée : changement « source modifiée » en attente, la ligne
  nouvelle n'est pas ajoutée. Non trouvée : changement « retirée de la source », la ligne reste.
  Une source revenue à l'identique clôt le changement. Rien n'est enregistré deux fois.
- Table ose_line_change : agent, ligne, ancien et nouvel identifiant, valeurs d'origine, valeurs
  de la source, valeurs de la ligne au moment du constat, génération, état (en attente, repris,
  gardé, clos), auteur et date de la décision.

2. DÉCISION DE L'AGENT
- Page « Changements des sources » : champ par champ, sa valeur, celle de la source, et les
  champs qu'il avait modifiés. Bandeau sur « Ma déclaration », mention sur la ligne, encadré
  « À faire ».
- « Reprendre » : seuls les champs que l'agent n'avait pas modifiés prennent la valeur nouvelle ;
  les valeurs d'origine de la ligne deviennent celles de la source. « Garder » : rien ne change.
  Ligne retirée : « Pris en compte ». Seul l'agent décide, quand sa déclaration est modifiable.
- La gestion voit tous les changements, l'auteur et la date de chaque décision.

3. TRACE
- Journal : line_source_changed, line_source_removed, line_source_applied, line_source_kept ;
  historique de ligne « Mise à jour depuis la source » ; lignes du complément dans l'historique.
- Prévisionnel amont : chaque ajout, modification, suppression, restauration et décision est
  journalisé avec les valeurs avant et après.
- Sauvegarde, restauration, confidentialité ; suppression de l'activité (tables du prévisionnel
  comprises).

CRITÈRES D'ACCEPTATION
- Publication, l'agent modifie les heures et le commentaire ; réimport avec d'autres heures et
  une autre date : aucune ligne ajoutée, un changement en attente ; une seconde génération
  n'ajoute rien ; un autre agent ne peut pas décider ; « Reprendre » garde les heures de l'agent
  et prend la date ; ligne retirée : signalée, gardée, données inchangées.
- phpcs sans écart, suite verte, Behat vert, version.php et CHANGELOG.md à jour.
```
