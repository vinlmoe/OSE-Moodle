# Journal des modifications

Toutes les modifications notables du module `mod_ose` sont consignées ici.
Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le projet suit le
[versionnage sémantique](https://semver.org/lang/fr/).

## Non publié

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
