# Prompt 10d — Délai d'appel après le fichier définitif, gestion des appels

Demande : « Après fichier définitif laisse un temps a définir permettant de faire appel. Au delà
pas de retour possible. Fait la gestion des appels par le gestionnaire ».

```
Contexte : l'OSE individuel mis à disposition (ose_individual) est le fichier définitif ; les
« réclamations » (ose_claim, claim.php, claims.php) existaient déjà, avec un délai en mois.

- Délai d'appel réglable en jours (variable delai_appel_jours, 60 jours ; à défaut l'ancienne
  delai_reclamation_mois ; 0 : définitif dès la mise à disposition), compté depuis la mise à
  disposition.
- Situation de chaque agent : non mis à disposition, en délai, appel en cours, appel accepté à
  remettre à disposition, définitif. Définitif = délai échu, aucun appel en cours, aucun appel
  accepté sur la dernière mise à disposition.
- Au-delà : aucun retour possible. Plus d'appel ni de prolongation, pas de réouverture de la
  vérification de l'agent (verification_manager::reopen_agent) ni de sa déclaration
  (campaign_manager::reopen_declaration), pas de nouvelle mise à disposition (individual::publish
  l'ignore). Clôture de la campagne refusée tant qu'un OSE n'est pas définitif.
- Un appel par mise à disposition ; un appel accepté rouvre la vérification, la nouvelle mise à
  disposition ouvre un nouveau délai.
- Gestionnaire (capacité mod/ose:manageappeals, clonée de managecampaign) : page « Appels »
  (compteurs, délais et jours restants, appels déposés avec déposant et décision), décision
  (accepter / rejeter, motivée), dépôt d'un appel pour le compte d'un agent (ose_claim.filedby),
  prolongation motivée d'un délai encore ouvert. Le validateur lit et répond.
- Vocabulaire : « réclamation » devient « appel » dans l'interface et les courriels.
- Trace : journal appeal_opened, appeal_decided, appeal_extended ; sauvegarde, restauration,
  confidentialité (filedby).
- Tests : délai, dépôt pour le compte, rejet, un appel par mise à disposition, prolongation,
  définitif (refus de chaque retour, republication ignorée), clôture refusée puis permise.
- phpcs sans écart, suite verte, Behat vert, version.php et CHANGELOG.md à jour.
```
