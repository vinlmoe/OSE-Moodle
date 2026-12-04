<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Chaînes françaises de mod_ose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'OSE';
$string['modulename'] = 'OSE';
$string['modulenameplural'] = 'OSE';
$string['modulename_help'] = 'Ce module gère les obligations de service d\'enseignement (OSE) des enseignants d\'un établissement : collecte des sources, préremplissage, correction par l\'agent, vérification et validation, édition des OSE individuels et des extraits pour la CNECA. Une seule activité porte toutes les campagnes successives.';
$string['pluginadministration'] = 'Administration des OSE';
$string['osename'] = 'Nom de l\'activité';

// Capabilities.
$string['ose:addinstance'] = 'Ajouter une activité OSE';
$string['ose:view'] = 'Voir l\'activité OSE';
$string['ose:declare'] = 'Consulter et corriger sa propre déclaration';
$string['ose:deposit'] = 'Déposer les sources dont on est le déposant désigné';
$string['ose:viewdepartment'] = 'Lire les déclarations du département dont on est responsable';
$string['ose:managesources'] = 'Valider, rejeter et relancer les sources';
$string['ose:prefill'] = 'Générer et publier le préremplissage';
$string['ose:verify'] = 'Vérifier et valider les déclarations';
$string['ose:managecampaign'] = 'Gérer les campagnes et leur paramétrage';
$string['ose:managehr'] = 'Gérer les données RH des agents';
$string['ose:export'] = 'Exporter les bilans et les tableaux';
$string['ose:viewdashboard'] = 'Voir les tableaux de bord';
$string['ose:viewall'] = 'Lire toutes les déclarations';

// Navigation.
$string['navcampaign'] = 'Suivi de la campagne';
$string['navdeclaration'] = 'Ma déclaration';
$string['navdeposits'] = 'Mes dépôts';
$string['navdepartment'] = 'Mon département';
$string['navsources'] = 'Sources';
$string['navprefill'] = 'Préremplissage';
$string['navverification'] = 'Vérification';
$string['navdashboard'] = 'Tableaux de bord';
$string['navexports'] = 'Exports';
$string['navadministration'] = 'Administration';
$string['resetfilters'] = 'Réinitialiser les filtres';

// Campaign states.
$string['state_preparation'] = 'Préparation';
$string['state_preparation_desc'] = 'Référentiels et barèmes en cours de réglage.';
$string['state_collecte'] = 'Collecte des sources';
$string['state_collecte_desc'] = 'Dépôts des sources ouverts, synchronisations actives.';
$string['state_controle'] = 'Contrôle';
$string['state_controle_desc'] = 'Collecte fermée ; préremplissage généré et contrôlé par le gestionnaire.';
$string['state_declaration'] = 'Déclaration';
$string['state_declaration_desc'] = 'Initiales publiées ; les agents corrigent et soumettent.';
$string['state_verification'] = 'Vérification';
$string['state_verification_desc'] = 'Déclarations fermées aux agents ; le gestionnaire vérifie et décide.';
$string['state_validee'] = 'Validée';
$string['state_validee_desc'] = 'Toutes les déclarations validées ; OSE individuels et bilan de paiement produits.';
$string['state_cloturee'] = 'Clôturée';
$string['state_cloturee_desc'] = 'Lecture seule définitive, archive figée.';
$string['forecast_ferme'] = 'Fermé';
$string['forecast_ferme_desc'] = 'La saisie du prévisionnel n\'est pas encore ouverte.';
$string['forecast_ouvert'] = 'Ouvert';
$string['forecast_ouvert_desc'] = 'Les agents renseignent le prévisionnel de l\'année suivante.';
$string['forecast_clos'] = 'Clos';
$string['forecast_clos_desc'] = 'La saisie du prévisionnel est terminée.';
$string['forecast_repris'] = 'Repris';
$string['forecast_repris_desc'] = 'Le prévisionnel a servi à amorcer la campagne suivante.';
$string['stepdone'] = 'Faite';
$string['stepcurrent'] = 'En cours';
$string['steptocome'] = 'À venir';
$string['currentstate'] = 'Étape en cours : {$a}.';
$string['currentforecaststate'] = 'État du prévisionnel : {$a}.';

// Campaigns.
$string['campaign'] = 'Campagne';
$string['campaignfollowup'] = 'Suivi de la campagne';
$string['campaignnamed'] = 'Campagne {$a}';
$string['period'] = 'Période';
$string['periodfromto'] = 'du {$a->from} au {$a->to}';
$string['state'] = 'État';
$string['realised'] = 'Réalisé';
$string['forecast'] = 'Prévisionnel';
$string['deadlines'] = 'Échéances';
$string['sourcesdue'] = 'Échéance de la collecte des sources';
$string['declarationsdue'] = 'Échéance du dépôt des déclarations';
$string['verificationdue'] = 'Échéance de fin de vérification';
$string['counters'] = 'Compteurs';
$string['countsourcesexpected'] = 'Sources attendues';
$string['countsourcesreceived'] = 'Sources reçues';
$string['countdeclarationspublished'] = 'Déclarations publiées';
$string['countdeclarationssubmitted'] = 'Déclarations soumises';
$string['countdeclarationstoverify'] = 'Déclarations à vérifier';
$string['countdeclarationsvalidated'] = 'Déclarations validées';
$string['countreopenings'] = 'Déclarations rouvertes en ce moment';
$string['allcampaigns'] = 'Toutes les campagnes';
$string['campaigndisplayed'] = 'Campagne affichée';
$string['opencampaign'] = 'Ouvrir {$a}';
$string['newcampaign'] = 'Nouvelle campagne';
$string['newcampaign_desc'] = 'créer la campagne d\'une année universitaire, en reprenant la précédente.';
$string['editcampaign'] = 'Modifier le libellé et les dates';
$string['editcampaignnamed'] = 'Modifier la campagne {$a}';
$string['campaignlabel'] = 'Libellé';
$string['campaignlabel_help'] = 'Le nom de la campagne, tel qu\'il apparaîtra partout : l\'année universitaire, par exemple « 2025-2026 ».';
$string['campaignstartdate'] = 'Début de l\'année universitaire';
$string['campaignenddate'] = 'Fin de l\'année universitaire';
$string['nocampaign'] = 'Aucune campagne n\'est encore ouverte.';
$string['nocampaignmanager'] = 'Cette activité n\'a pas encore de campagne. Créez la première pour commencer.';
$string['campaignclosedinfo'] = 'Cette campagne est clôturée : elle est en lecture seule.';
$string['campaigncreated'] = 'Campagne {$a} créée, à l\'état « Préparation ».';

// Transitions.
$string['transitionforward'] = 'Passer à l\'étape « {$a} »';
$string['transitionback'] = 'Revenir à l\'étape « {$a} »';
$string['transitionconfirm'] = 'Confirmer le changement d\'état';
$string['transitionsummary'] = 'Le réalisé de la campagne {$a->campaign} va passer de « {$a->from} » à « {$a->to} ».';
$string['forecasttransitionsummary'] = 'Le prévisionnel de la campagne {$a->campaign} va passer de « {$a->from} » à « {$a->to} ».';
$string['transitionbackwarning'] = 'C\'est un retour en arrière : un motif est obligatoire, et il sera consigné au journal.';
$string['transitioncloturewarning'] = 'La clôture est définitive : la campagne passera en lecture seule et aucun retour ne sera possible.';
$string['transitiondone'] = 'La campagne est maintenant à l\'étape « {$a} ».';
$string['forecasttransitiondone'] = 'Le prévisionnel est maintenant « {$a} ».';
$string['reason'] = 'Motif';

// Campaign creation wizard.
$string['wizardprogress'] = 'Étape {$a->step} sur {$a->total}';
$string['wizardstep1'] = 'Libellé et dates';
$string['wizardstep1_desc'] = 'Donnez son nom à la campagne et fixez l\'année universitaire qu\'elle couvre. Les échéances peuvent être fixées plus tard.';
$string['wizardstep2'] = 'Barèmes et listes';
$string['wizardstep2_desc'] = 'Choisissez la campagne à reprendre. Ses barèmes et ses listes de valeurs sont copiés dans la nouvelle campagne, où ils restent modifiables.';
$string['wizardstep3'] = 'Référentiels';
$string['wizardstep3_desc'] = 'Cochez les référentiels à reprendre de la campagne précédente.';
$string['wizardstep4'] = 'Données d\'amorçage';
$string['wizardstep4_desc'] = 'Cochez les données de l\'année précédente à reprendre. Elles seront toutes marquées « A confirmer ». Rien n\'est créé avant le bouton « Créer la campagne ».';
$string['wizardprevious'] = 'Étape précédente';
$string['wizardnext'] = 'Étape suivante';
$string['wizardcreate'] = 'Créer la campagne';
$string['previouscampaign'] = 'Campagne reprise';
$string['previouscampaign_help'] = 'La campagne dont le paramétrage, les référentiels et les données d\'amorçage sont repris. Sans campagne reprise, la nouvelle campagne part de zéro.';
$string['noprevious'] = 'Aucune : partir de zéro';
$string['seed_settings'] = 'Barèmes, formules et listes de valeurs';
$string['seed_agents'] = 'Agents actifs';
$string['seed_departments'] = 'Départements et leurs responsables';
$string['seed_sourcedefs'] = 'Sources attendues et leurs déposants';
$string['seed_instances'] = 'Instances et leurs membres';
$string['seed_aliases'] = 'Alias de noms';
$string['seed_importtemplates'] = 'Gabarits d\'import';
$string['seed_hprules'] = 'Règles de classement Hyperplanning';
$string['seed_coordinations'] = 'Coordinations de module';
$string['seed_visits'] = 'Organisations de visite';
$string['seed_missions'] = 'Missions';
$string['seed_forecast'] = 'Lignes du prévisionnel';
$string['seednotavailable'] = '(pas encore disponible dans cette version)';

// Individual reopening.
$string['reopendeclaration'] = 'Rouvrir la déclaration d\'un agent';
$string['reopendeclaration_desc'] = 'Pendant la vérification de la campagne {$a}, la déclaration d\'un seul agent peut être rouverte jusqu\'à une date limite qui lui est propre.';
$string['reopendeadline'] = 'Date limite';
$string['agent'] = 'Agent';
$string['declarationreopened'] = 'Déclaration de {$a} rouverte.';
$string['reopenings'] = 'Réouvertures de cette campagne';
$string['reopeningopen'] = 'Ouverte';
$string['reopeningexpired'] = 'Échue';

// Staff member landing page.
$string['myresponsibilities'] = 'Mes responsabilités';
$string['responsibilitysources'] = 'Sources à déposer pour cette campagne : {$a}.';
$string['responsibilitydepartments'] = 'Vous êtes responsable de : {$a}.';
$string['mydeclarationfor'] = 'Ma déclaration {$a}';
$string['agentstate_preparation'] = 'La campagne est en préparation. Rien n\'est attendu de vous pour l\'instant.';
$string['agentstate_collecte'] = 'L\'établissement rassemble les sources. Votre déclaration préremplie vous sera envoyée ensuite.';
$string['agentstate_controle'] = 'L\'établissement contrôle le préremplissage. Votre déclaration vous sera bientôt envoyée.';
$string['agentstate_declaration'] = 'Votre déclaration est à vérifier, à compléter puis à soumettre.';
$string['agentstate_verification'] = 'Les déclarations sont fermées : l\'établissement les vérifie.';
$string['agentstate_validee'] = 'Les déclarations sont validées.';
$string['agentstate_cloturee'] = 'La campagne est clôturée.';
$string['agentstate_reopened'] = 'Votre déclaration a été rouverte : vous pouvez de nouveau la corriger.';
$string['declarationsdueon'] = 'Déclaration à soumettre avant le {$a}.';
$string['mycampaigns'] = 'Mes campagnes';

// Administration, dashboards and log.
$string['administration'] = 'Administration';
$string['admincampaigns'] = 'Campagnes';
$string['admincampaigns_desc'] = 'suivre une campagne, la faire changer d\'état, modifier ses dates.';
$string['dashboards'] = 'Tableaux de bord';
$string['dashboardscoming'] = 'Les tableaux de bord agrégés seront disponibles avec les sorties du module. En attendant, voici l\'état des campagnes.';
$string['journal'] = 'Journal';
$string['journal_desc'] = 'qui a fait quoi, et quand.';
$string['journalaction'] = 'Action';
$string['journalactor'] = 'Auteur';
$string['journaldetail'] = 'Détail';
$string['journalempty'] = 'Aucune ligne du journal ne correspond.';
$string['action_campaign_created'] = 'Campagne créée';
$string['action_campaign_updated'] = 'Campagne modifiée';
$string['action_campaign_state_changed'] = 'Changement d\'état du réalisé';
$string['action_campaign_forecast_changed'] = 'Changement d\'état du prévisionnel';
$string['action_declaration_reopened'] = 'Déclaration rouverte';

// Events.
$string['eventcampaigncreated'] = 'Campagne créée';
$string['eventcampaignupdated'] = 'Campagne modifiée';
$string['eventcampaignstatechanged'] = 'État du réalisé d\'une campagne modifié';
$string['eventcampaignforecastchanged'] = 'État du prévisionnel d\'une campagne modifié';
$string['eventdeclarationreopened'] = 'Déclaration d\'un agent rouverte';

// Errors.
$string['error:labelexists'] = 'Une campagne de cette activité porte déjà ce libellé.';
$string['error:enddatebeforestart'] = 'La fin de l\'année universitaire doit être postérieure à son début.';
$string['error:invalidcampaign'] = 'Campagne invalide : {$a}';
$string['error:locktimeout'] = 'Une autre opération est en cours sur les campagnes. Réessayez dans un instant.';
$string['error:statechanged'] = 'La campagne a changé d\'état entre-temps : rien n\'a été modifié. Vérifiez son état et recommencez si besoin.';
$string['error:transitionnotallowed'] = 'Ce changement d\'état n\'est pas permis.';
$string['error:reasonrequired'] = 'Un motif est obligatoire.';
$string['error:anothercampaignactive'] = 'Une autre campagne est déjà en cours (de la collecte à la vérification) : une seule peut l\'être à la fois.';
$string['error:declarationssubmitted'] = 'Des déclarations ont déjà été soumises : la campagne ne peut plus revenir au contrôle.';
$string['error:reopenwrongstate'] = 'Une déclaration ne se rouvre individuellement que pendant la vérification.';
$string['error:deadlinepast'] = 'La date limite doit être à venir.';
$string['error:campaignclosed'] = 'Cette campagne est clôturée : elle est en lecture seule.';

// Site settings.
$string['timezonewarning'] = 'Fuseau horaire';
$string['timezonewarning_desc'] = 'Les dates et les échéances d\'une campagne sont des jours, enregistrés à minuit du fuseau de la personne qui les saisit. Pour qu\'une échéance tombe au même instant pour tous, imposez le fuseau de l\'établissement : Administration du site > Lieu > Réglages du lieu > Imposer le fuseau horaire.';
$string['timezoneok_desc'] = 'Le fuseau horaire du site est imposé ({$a}) : les dates et les échéances sont les mêmes pour tous.';

// Privacy.
$string['privacy:metadata:ose_campaign'] = 'Campagnes : auteur des transitions et des modifications.';
$string['privacy:metadata:ose_campaign:stateuser'] = 'Auteur de la dernière transition du réalisé.';
$string['privacy:metadata:ose_campaign:forecastuser'] = 'Auteur de la dernière transition du prévisionnel.';
$string['privacy:metadata:ose_campaign:usermodified'] = 'Auteur de la dernière modification.';
$string['privacy:metadata:ose_campaign:timemodified'] = 'Date de la dernière modification.';
$string['privacy:metadata:ose_log'] = 'Journal du module : qui a fait quoi, et quand.';
$string['privacy:metadata:ose_log:userid'] = 'Auteur de l\'action.';
$string['privacy:metadata:ose_log:action'] = 'Action.';
$string['privacy:metadata:ose_log:detail'] = 'Détail de l\'action.';
$string['privacy:metadata:ose_log:timecreated'] = 'Date de l\'action.';
$string['privacy:metadata:ose_reopening'] = 'Réouvertures individuelles de déclaration.';
$string['privacy:metadata:ose_reopening:userid'] = 'Agent dont la déclaration est rouverte.';
$string['privacy:metadata:ose_reopening:deadline'] = 'Date limite de la réouverture.';
$string['privacy:metadata:ose_reopening:reason'] = 'Motif de la réouverture.';
$string['privacy:metadata:ose_reopening:createdby'] = 'Gestionnaire qui a rouvert la déclaration.';
$string['privacy:metadata:ose_dept_head'] = 'Responsables de département.';
$string['privacy:metadata:ose_dept_head:userid'] = 'Responsable du département.';
$string['privacy:metadata:ose_dept_head:deptid'] = 'Département.';
$string['privacy:metadata:ose_source_def'] = 'Sources attendues et leur déposant désigné.';
$string['privacy:metadata:ose_source_def:depositorid'] = 'Déposant désigné de la source.';
$string['privacy:metadata:ose_source_def:title'] = 'Intitulé de la source.';
$string['privacy:path:reopenings'] = 'Réouvertures de déclaration';
$string['privacy:path:journal'] = 'Journal';
$string['privacy:path:responsibilities'] = 'Responsabilités';
