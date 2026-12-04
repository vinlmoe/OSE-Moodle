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

// Agents.
$string['adminagents'] = 'Agents';
$string['adminagents_desc'] = 'tenir la liste des agents de la campagne, importer la liste des enseignants et le SLE.';
$string['agents'] = 'Agents';
$string['agentsof'] = 'Agents — {$a}';
$string['agentadd'] = 'Ajouter un agent';
$string['agentedit'] = 'Modifier un agent';
$string['agentsaved'] = 'Agent enregistré.';
$string['agentsnone'] = 'Aucun agent ne correspond à ces critères.';
$string['agentsearch'] = 'Nom, prénom ou courriel';
$string['agentidentity'] = 'Identité';
$string['agentlastname'] = 'Nom';
$string['agentfirstname'] = 'Prénom';
$string['agentshortname'] = 'Nom d\'usage court';
$string['agentshortname_help'] = 'Façon dont l\'agent est désigné dans les sources quand ce n\'est ni « nom prénom » ni son nom de famille seul. Il sert au rapprochement des noms.';
$string['agentemail'] = 'Courriel';
$string['agenthrid'] = 'Identifiant RH';
$string['agentaccount'] = 'Compte Moodle';
$string['agentlinked'] = 'Relié';
$string['agentnotlinked'] = 'Non relié';
$string['agentsituation'] = 'Situation';
$string['campus'] = 'Campus';
$string['agentstatus'] = 'Statut';
$string['agentcorps'] = 'Corps';
$string['agentdiscipline'] = 'Discipline';
$string['department'] = 'Département';
$string['nodepartment'] = 'Sans département';
$string['agentparttime'] = 'Temps partiel';
$string['agentquota'] = 'Quotité (%)';
$string['agentjanuaryentry'] = 'Entrée dans l\'emploi au 1er janvier';
$string['agentleave'] = 'Congé ou arrêt';
$string['agentonleave'] = 'Congé spécial ou arrêt maladie';
$string['agentleavestart'] = 'Début du congé';
$string['agentleaveend'] = 'Fin du congé';
$string['agentleaveperiod'] = 'du {$a->from} au {$a->to}';
$string['agentleaveeqtd'] = 'eqTD de congé';
$string['agentleaveeqtd_help'] = 'Nombre d\'heures équivalent TD accordé au titre du congé. Il est saisi par le validateur ; aucune valeur n\'est calculée d\'office.';
$string['agentinclusion'] = 'Inclusion dans la campagne';
$string['agentincluded'] = 'Inclus';
$string['agentincludedlabel'] = 'Inclus dans la campagne';
$string['agentexclusionreason'] = 'Motif d\'exclusion';
$string['agentexclusionreason_help'] = 'Obligatoire pour un agent exclu, par exemple un départ à la retraite ou un volume d\'activité trop faible dont l\'exclusion a été confirmée. L\'exclusion est toujours décidée à la main.';
$string['includedall'] = 'Inclus et exclus';
$string['includedyes'] = 'Inclus';
$string['includedno'] = 'Exclus';
$string['alldepartments'] = 'Tous les départements';
$string['allstatuses'] = 'Tous les statuts';
$string['agentsnodept'] = '{$a} agent(s) inclus sans département : la liste est à compléter avant de publier le préremplissage.';
$string['agentsnodeptshow'] = 'Afficher les agents à compléter';
$string['sortasc'] = 'tri croissant';
$string['sortdesc'] = 'tri décroissant';
$string['mysituation'] = 'Ma situation';
$string['mysituationstatus'] = 'Statut et corps : {$a}';
$string['mysituationdept'] = 'Département : {$a}';
$string['mysituationquota'] = 'Quotité : {$a} %';
$string['mysituationleave'] = 'Congé ou arrêt enregistré du {$a->from} au {$a->to}';

// Departments.
$string['admindepartments'] = 'Départements';
$string['admindepartments_desc'] = 'nommer les départements et leurs responsables.';
$string['departments'] = 'Départements';
$string['departmentsof'] = 'Départements — {$a}';
$string['deptadd'] = 'Ajouter un département';
$string['deptedit'] = 'Modifier un département';
$string['deptname'] = 'Nom';
$string['deptheads'] = 'Responsables';
$string['depthead1'] = 'Premier responsable';
$string['depthead1_help'] = 'Les responsables valident les déclarations des agents du département. Un département en a un ou deux.';
$string['depthead2'] = 'Second responsable';
$string['deptnohead'] = 'Aucun';
$string['deptheadgone'] = 'Compte supprimé';
$string['deptsortorder'] = 'Rang d\'affichage';
$string['deptnone'] = 'Aucun département n\'est défini pour cette campagne.';
$string['deptsaved'] = 'Département « {$a} » enregistré.';
$string['deptdeleted'] = 'Département « {$a} » supprimé.';
$string['deptdeleteconfirm'] = 'Supprimer le département « {$a} » ?';
$string['mydepartmentof'] = 'Mon département — {$a}';
$string['mydepartment_help'] = 'Vous lisez ici les fiches des agents des départements dont vous êtes responsable, et d\'eux seuls. Les dates de congé ou d\'arrêt n\'y figurent pas.';
$string['mydepartmentempty'] = 'Aucun agent n\'est affecté à ce département.';

// Imports.
$string['import:teachers'] = 'Importer la liste des enseignants';
$string['import:teachers_help'] = 'Déposez la liste des enseignants de la campagne (xlsx ou csv). Les agents sont reconnus par leur identifiant RH, puis leur courriel, puis leurs nom et prénom ; rien n\'est enregistré avant la confirmation.';
$string['import:sle'] = 'Importer le SLE';
$string['import:sle_help'] = 'Déposez l\'extraction du SLE (xlsx ou csv). Elle complète les agents déjà présents : quotité, temps partiel, dates d\'absence. Les personnes absentes de la liste des agents sont renvoyées à l\'écran de rapprochement.';
$string['import:teachers:lastname'] = 'Nom';
$string['importalias:teachers:lastname'] = 'nom|nom de famille|nom usuel|name|surname';
$string['import:teachers:firstname'] = 'Prénom';
$string['importalias:teachers:firstname'] = 'prenom|prenom usuel|given name';
$string['import:teachers:email'] = 'Courriel';
$string['importalias:teachers:email'] = 'courriel|mail|e mail|adresse mail|adresse electronique|mel';
$string['import:teachers:hrid'] = 'Identifiant RH';
$string['importalias:teachers:hrid'] = 'identifiant rh|identifiant|matricule|id|numero agent';
$string['import:teachers:shortname'] = 'Nom d\'usage court';
$string['importalias:teachers:shortname'] = 'nom d usage court|nom court|nom d usage|usage';
$string['import:teachers:campus'] = 'Campus';
$string['importalias:teachers:campus'] = 'campus|site|localisation';
$string['import:teachers:status'] = 'Statut';
$string['importalias:teachers:status'] = 'statut|categorie|type';
$string['import:teachers:corps'] = 'Corps';
$string['importalias:teachers:corps'] = 'corps|grade';
$string['import:teachers:discipline'] = 'Discipline';
$string['importalias:teachers:discipline'] = 'discipline|specialite|section';
$string['import:teachers:department'] = 'Département';
$string['importalias:teachers:department'] = 'departement|dept|departement d enseignement|unite';
$string['import:sle:hrid'] = 'Identifiant';
$string['importalias:sle:hrid'] = 'identifiant|identifiant rh|matricule|id|numero agent';
$string['import:sle:lastname'] = 'Nom';
$string['importalias:sle:lastname'] = 'nom|nom de famille|nom usuel|name|surname';
$string['import:sle:firstname'] = 'Prénom';
$string['importalias:sle:firstname'] = 'prenom|prenom usuel|given name';
$string['import:sle:campus'] = 'Campus';
$string['importalias:sle:campus'] = 'campus|site|localisation';
$string['import:sle:corps'] = 'Corps';
$string['importalias:sle:corps'] = 'corps|grade';
$string['import:sle:etpt'] = 'ETPT';
$string['importalias:sle:etpt'] = 'etpt|etp|equivalent temps plein|quotite';
$string['import:sle:worktime'] = 'Nature du temps de travail';
$string['importalias:sle:worktime'] = 'nature du temps de travail|temps de travail|nature temps de travail|modalite de service';
$string['import:sle:parttimestart'] = 'Début du temps partiel';
$string['importalias:sle:parttimestart'] = 'debut du temps partiel|date de debut de temps partiel|date debut temps partiel|debut temps partiel';
$string['import:sle:parttimeend'] = 'Fin du temps partiel';
$string['importalias:sle:parttimeend'] = 'fin du temps partiel|date de fin de temps partiel|date fin temps partiel|fin temps partiel';
$string['import:sle:sickstart'] = 'Début de maladie';
$string['importalias:sle:sickstart'] = 'debut de maladie|date de debut des maladies|date debut maladie|debut des maladies|debut maladie';
$string['import:sle:sickend'] = 'Fin de maladie';
$string['importalias:sle:sickend'] = 'fin de maladie|date de fin des maladies|date fin maladie|fin des maladies|fin maladie';
$string['import:sle:effective'] = 'Équivalent effectif';
$string['importalias:sle:effective'] = 'equivalent effectif|effectif';
$string['import:sle:unmatched'] = 'Absent de la liste des agents : à rapprocher.';
$string['import:error:namerequired'] = 'Nom et prénom obligatoires.';
$string['import:error:hridrequired'] = 'Identifiant et nom obligatoires.';
$string['import:error:duplicateline'] = 'Même personne qu\'à la ligne {$a}.';
$string['import:error:baddate'] = 'Date illisible : « {$a} ».';
$string['import:error:badetpt'] = 'ETPT illisible ou hors de l\'intervalle de 0 à 1 : « {$a} ».';
$string['import:warning:unknowndept'] = 'Département inconnu : « {$a} ». L\'agent restera sans département.';
$string['import:warning:nouser'] = 'Aucun compte Moodle avec le courriel {$a} : l\'agent ne sera pas relié.';
$string['importtemplate'] = 'Télécharger le gabarit';
$string['importfile'] = 'Fichier (xlsx ou csv)';
$string['importpasted'] = 'Ou contenu collé';
$string['importpasted_help'] = 'À défaut de fichier, collez ici les lignes copiées du tableur, intitulés de colonnes compris.';
$string['importread'] = 'Lire le fichier';
$string['importmapping'] = 'Correspondance des colonnes';
$string['importmapping_help'] = 'Certains intitulés n\'ont pas été reconnus. Indiquez la colonne du fichier qui correspond à chaque donnée ; ce choix sera proposé d\'office au prochain import.';
$string['importmappingsave'] = 'Enregistrer la correspondance';
$string['importcolumn'] = 'Colonne {$a}';
$string['importnocolumn'] = 'Aucune colonne';
$string['importremap'] = 'Revoir la correspondance des colonnes';
$string['importpreview'] = 'Aperçu avant import';
$string['importpreview_help'] = 'À créer : {$a->create} ; à modifier : {$a->update} ; inchangés : {$a->unchanged} ; à rapprocher : {$a->unmatched} ; en erreur : {$a->error}. Les lignes en erreur ne seront pas importées.';
$string['importline'] = 'Ligne';
$string['importsubject'] = 'Personne';
$string['importaction'] = 'Effet';
$string['importaction_create'] = 'Création';
$string['importaction_update'] = 'Modification';
$string['importaction_unchanged'] = 'Inchangé';
$string['importaction_unmatched'] = 'À rapprocher';
$string['importaction_error'] = 'Erreur';
$string['importchanges'] = 'Changements';
$string['importmessages'] = 'Messages';
$string['importnothing'] = 'Le fichier n\'apporte aucun changement.';
$string['importconfirm'] = 'Confirmer l\'import';
$string['importdone'] = 'Import terminé. Créés : {$a->create} ; modifiés : {$a->update} ; inchangés : {$a->unchanged} ; à rapprocher : {$a->unmatched} ; en erreur : {$a->error}.';

// Reconciliation between the teacher list and the SLE.
$string['reconciliation'] = 'Rapprochement liste des enseignants ↔ SLE';
$string['reconciliationof'] = 'Dernier import du SLE : {$a}';
$string['reconciliationnone'] = 'Aucun SLE n\'a encore été importé pour cette campagne.';
$string['reconciliationsleonly'] = 'Présents dans le SLE seulement ({$a})';
$string['reconciliationlistonly'] = 'Présents dans la liste des agents seulement ({$a})';
$string['reconciliationduplicates'] = 'Doublons : même courriel ({$a})';
$string['reconciliationslename'] = 'Nom dans le SLE';
$string['reconciliationproposals'] = 'Propositions';
$string['reconciliationnoproposal'] = 'Aucune proposition';
$string['reconciliationattach'] = 'Rattacher à {$a->name} (distance {$a->distance})';
$string['reconciliationattached'] = 'Ligne du SLE rattachée à l\'agent.';
$string['reconciliationnothing'] = 'Aucun écart.';

// Name matching.
$string['adminnames'] = 'Noms à rapprocher';
$string['adminnames_desc'] = 'relier aux agents les noms que les sources écrivent en texte libre.';
$string['names'] = 'Rapprochement des noms';
$string['namesqueue'] = 'Noms à rapprocher';
$string['aliases'] = 'Alias';
$string['namesnone'] = 'Aucun nom à rapprocher.';
$string['namesearch'] = 'Nom recherché';
$string['namewritten'] = 'Nom tel qu\'il est écrit';
$string['namesource'] = 'Source';
$string['namelines'] = 'Lignes concernées';
$string['namestatus'] = 'État';
$string['namestatus_pending'] = 'À traiter';
$string['namestatus_resolved'] = 'Traité';
$string['nameresolve'] = 'Rapprocher un nom';
$string['nameresolve_help'] = 'Le nom « {$a->name} » (source : {$a->source}) n\'a pas été reconnu. Votre décision sera réappliquée d\'office chaque fois que ce nom reviendra.';
$string['namedecision'] = 'Décision';
$string['nameoutcome_agent'] = 'Agent de la campagne';
$string['nameoutcome_external'] = 'Hors périmètre (intervenant extérieur)';
$string['nameoutcome_ignore'] = 'Ignorer';
$string['nameproposals'] = 'Propositions';
$string['nameproposed'] = '{$a} (proposé)';
$string['nameresolvesave'] = 'Enregistrer la décision';
$string['nameresolved'] = 'Décision enregistrée pour « {$a} ».';
$string['aliaskey'] = 'Nom normalisé';
$string['aliasoutcome'] = 'Décision';
$string['aliasesnone'] = 'Aucun alias n\'est enregistré pour cette campagne.';
$string['aliasdeleteconfirm'] = 'Supprimer l\'alias « {$a} » ? Le nom devra être rapproché de nouveau.';
$string['aliasdeleted'] = 'Alias « {$a} » supprimé.';

// Calculation settings.
$string['adminsettings'] = 'Paramétrage des calculs';
$string['adminsettings_desc'] = 'listes de valeurs, variables, tables, rubriques et formules de la campagne.';
$string['parameters'] = 'Paramétrage des calculs';
$string['parametersof'] = 'Paramétrage des calculs — {$a}';
$string['configsection_lists'] = 'Listes de valeurs';
$string['configsection_lists_desc'] = 'Valeurs proposées dans les listes déroulantes de la déclaration. Les valeurs « comptées comme réalisées » sont celles qui donnent lieu à un décompte.';
$string['configsection_variables'] = 'Variables';
$string['configsection_variables_desc'] = 'Constantes nommées que les formules utilisent par leur identifiant.';
$string['configsection_tables'] = 'Tables';
$string['configsection_tables_desc'] = 'Tables de correspondance à une ou plusieurs clés, lues dans les formules par la fonction TABLE.';
$string['configsection_rubrics'] = 'Rubriques';
$string['configsection_rubrics_desc'] = 'Rubriques de la déclaration : leurs champs, la formule de l\'eqTD d\'une ligne et les plafonds par agent.';
$string['configsection_synthesis'] = 'Synthèse de l\'agent';
$string['configsection_synthesis_desc'] = 'Indicateurs calculés dans l\'ordre de la liste ; chacun peut utiliser ceux qui le précèdent.';
$string['configsection_circuits'] = 'Circuits et paiement';
$string['configsection_circuits_desc'] = 'Formules des circuits de validation et du paiement. Elles sont utilisées à partir des étapes de vérification et d\'export.';
$string['configsection_rules'] = 'Règles et seuils';
$string['configsection_rules_desc'] = 'Règles de validation d\'office et seuils d\'alerte de la vérification.';
$string['configsection_cneca'] = 'Tableau CNECA';
$string['configsection_cneca_desc'] = 'Formules de ventilation du tableau CNECA.';
$string['configsection_hints'] = 'Repères d\'arbitrage';
$string['configsection_hints_desc'] = 'Formules purement indicatives affichées au validateur ; elles ne sont jamais appliquées.';
$string['configsection'] = 'Page';
$string['configsectionempty'] = 'Aucun élément dans cette page.';
$string['confignone'] = 'Cette campagne n\'a pas encore de paramétrage. Chargez un jeu de paramètres livré ou importez un fichier JSON.';
$string['configpresetload'] = 'Charger le jeu « {$a} »';
$string['configpresetloaded'] = 'Jeu de paramètres « {$a} » installé : c\'est la première version du paramétrage. Les départements initiaux ont été créés si la campagne n\'en avait pas.';
$string['configpresetreason'] = 'Chargement du jeu de paramètres « {$a} »';
$string['configcopyreason'] = 'Reprise du paramétrage de la campagne « {$a} »';
$string['configcurrentversion'] = 'Version en vigueur : {$a}';
$string['configviewingversion'] = 'Vous consultez la version {$a}, en lecture seule.';
$string['configbacktocurrent'] = 'Revenir au paramétrage en cours';
$string['configclosed'] = 'La campagne est clôturée : son paramétrage (version {$a}) ne peut plus être modifié.';
$string['configdraftnotice'] = 'Votre brouillon contient {$a} modification(s) non enregistrée(s). Elles ne s\'appliquent à personne tant que vous n\'avez pas enregistré une version.';
$string['configdraftdiscard'] = 'Abandonner le brouillon';
$string['configdraftdiscardconfirm'] = 'Abandonner toutes les modifications non enregistrées de votre brouillon ?';
$string['configdraftdiscarded'] = 'Brouillon abandonné.';
$string['configitemadd'] = 'Ajouter un élément';
$string['configitemedit'] = 'Modifier un élément';
$string['configitemsave'] = 'Enregistrer dans le brouillon';
$string['configitemsaved'] = 'Élément « {$a} » enregistré dans votre brouillon.';
$string['configitemdeleted'] = 'Élément « {$a} » retiré de votre brouillon.';
$string['configitemdeleteconfirm'] = 'Retirer l\'élément « {$a} » ?';
$string['configid'] = 'Identifiant';
$string['configid_help'] = 'Nom utilisé dans les formules : minuscules, chiffres et tiret bas, en commençant par une lettre. Un même identifiant ne peut désigner deux éléments.';
$string['configlabel'] = 'Libellé';
$string['configvalue'] = 'Valeur';
$string['configunit'] = 'Unité';
$string['configdescription'] = 'Description';
$string['configdescription_help'] = 'Texte libre qui explique à quoi sert l\'élément. Il n\'intervient dans aucun calcul.';
$string['configlistvalues'] = 'Valeurs';
$string['configlistvalues_help'] = 'Une valeur par ligne, dans l\'ordre d\'affichage.';
$string['configrealised'] = 'Valeurs comptées comme réalisées';
$string['configrealised_help'] = 'Une valeur par ligne, prise dans la liste ci-dessus. Laissez vide si la notion ne s\'applique pas à cette liste.';
$string['configkeys'] = 'Clés';
$string['configkeys_help'] = 'Noms des clés de la table, séparés par une barre verticale « | ». Exemple : statut | instance.';
$string['configrows'] = 'Lignes';
$string['configrows_help'] = 'Une ligne par correspondance : les clés puis la valeur, séparées par « | ». Une clé « * » convient à toute valeur.';
$string['configenabled'] = 'Rubrique active';
$string['configrubricon'] = 'Active';
$string['configrubricoff'] = 'Désactivée';
$string['configfields'] = 'Champs';
$string['configfields_help'] = 'Un champ par ligne : identifiant | libellé | type (text, number, list, date, bool) | liste de valeurs associée | obligatoire (0 ou 1) | modifiable par l\'agent (0 ou 1).';
$string['configbase'] = 'Valeur de base';
$string['configdirect'] = 'eqTD saisi directement';
$string['configdirectshort'] = 'saisie directe';
$string['configformula'] = 'Formule';
$string['configformula_help'] = 'Formule écrite avec les variables, tables, champs et fonctions listés sur cette page. Elle est vérifiée à l\'envoi : syntaxe, identifiants inconnus, références circulaires.';
$string['configcaps'] = 'Plafonds par agent';
$string['configcaps_help'] = 'Un plafond par ligne : identifiant | libellé | condition sur la ligne (facultative) | formule du plafond. La formule peut utiliser « total », somme des eqTD des lignes concernées.';
$string['configposition'] = 'Rang dans l\'ordre de calcul';
$string['formulahelp'] = 'Ce que la formule peut utiliser';
$string['formulahelp_variables'] = 'Variables';
$string['formulahelp_tables'] = 'Tables (clés)';
$string['formulahelp_fields'] = 'Champs de la rubrique';
$string['formulahelp_attributes'] = 'Données de l\'agent';
$string['formulahelp_indicators'] = 'Indicateurs';
$string['formulahelp_functions'] = 'Fonctions';
$string['formulatest'] = 'Banc d\'essai d\'une formule';
$string['formulatest_help'] = 'Saisissez une formule et des valeurs d\'exemple : la page affiche le résultat et le détail du calcul. Rien n\'est enregistré.';
$string['formulaexamples'] = 'Valeurs d\'exemple';
$string['formulaexamples_help'] = 'Une valeur par ligne, sous la forme identifiant = valeur. Les variables et les tables du paramétrage en cours sont déjà connues.';
$string['formulacompute'] = 'Calculer';
$string['configback'] = 'Revenir au paramétrage';
$string['calctrace'] = 'Détail du calcul';
$string['calcresult'] = 'Résultat :';
$string['calcnoresult'] = 'Pas de résultat :';
$string['calcempty'] = '(vide)';
$string['calcsubstitutions'] = 'Valeurs utilisées';
$string['calcidentifier'] = 'Identifiant';
$string['calcvalue'] = 'Valeur';
$string['calclookups'] = 'Lectures de tables';
$string['calctable'] = 'Table';
$string['calckeys'] = 'Clés';
$string['calcnotfound'] = 'aucune ligne';
$string['configsimulate'] = 'Simuler et enregistrer';
$string['configsimulation'] = 'Simulation sur la campagne';
$string['configsimulationresult'] = 'Agents inclus : {$a->agents}. Agents dont le résultat changerait : {$a->agentschanged} ; lignes concernées : {$a->lineschanged} ; indicateurs modifiés : {$a->valueschanged} ; écart total : {$a->totaldiff}.';
$string['configchanges'] = 'Modifications du brouillon ({$a})';
$string['configchange'] = 'Modification';
$string['configchange_added'] = 'ajouté';
$string['configchange_removed'] = 'retiré';
$string['configchange_modified'] = 'modifié';
$string['configchange_reordered'] = 'déplacé';
$string['configrecalculation'] = 'La campagne est ouverte à la déclaration : un motif est obligatoire et l\'enregistrement entraîne le recalcul de la campagne.';
$string['configsaveversion'] = 'Enregistrer cette version';
$string['configversionsaved'] = 'Version {$a} du paramétrage enregistrée.';
$string['configversions'] = 'Versions';
$string['configversion'] = 'Version';
$string['configversionnumber'] = 'Version {$a}';
$string['configversioncurrent'] = 'En vigueur';
$string['configversionview'] = 'Consulter';
$string['configdifferences'] = 'Différences';
$string['configexport'] = 'Exporter en JSON';
$string['configimport'] = 'Importer un paramétrage';
$string['configimport_help'] = 'Le fichier JSON remplace votre brouillon ; rien ne s\'applique avant l\'enregistrement d\'une version, après simulation.';
$string['configimportpasted'] = 'Ou contenu JSON collé';
$string['configimportread'] = 'Lire le paramétrage';
$string['configimported'] = 'Paramétrage importé dans votre brouillon. Vérifiez la simulation avant d\'enregistrer.';

// Settings and formula errors.
$string['config:badid'] = 'Identifiant « {$a} » invalide : minuscules, chiffres et tiret bas, en commençant par une lettre.';
$string['config:duplicateid'] = 'L\'identifiant « {$a} » est déjà utilisé dans cette page.';
$string['config:ambiguousid'] = 'L\'identifiant « {$a} » désigne plusieurs éléments (variable, donnée de l\'agent, indicateur ou fonction).';
$string['config:realisednotinlist'] = 'Liste « {$a} » : une valeur comptée comme réalisée ne figure pas dans la liste.';
$string['config:variableempty'] = 'Variable « {$a} » : la valeur est vide.';
$string['config:tablenokey'] = 'Table « {$a} » : au moins une clé est nécessaire.';
$string['config:tablerowkeys'] = 'Table « {$a->table} », ligne {$a->row} : le nombre de colonnes ne correspond pas aux clés suivies d\'une valeur.';
$string['config:fieldtype'] = 'Rubrique « {$a->rubric} », champ « {$a->field} » : type inconnu.';
$string['config:fieldlist'] = 'Rubrique « {$a->rubric} », champ « {$a->field} » : la liste de valeurs associée n\'existe pas.';
$string['config:rubricbase'] = 'Rubrique « {$a} » : la valeur de base doit être un champ de la rubrique.';
$string['config:formulaerror'] = '{$a->owner} : {$a->message}';
$string['config:circular'] = 'Référence circulaire : {$a}.';
$string['formula:atposition'] = ' (caractère {$a})';
$string['formula:empty'] = 'La formule est vide.';
$string['formula:toolong'] = 'La formule dépasse {$a} caractères.';
$string['formula:toodeep'] = 'La formule est trop imbriquée.';
$string['formula:unknownchar'] = 'Caractère inattendu « {$a} ».';
$string['formula:unclosedstring'] = 'Guillemet non refermé.';
$string['formula:unexpected'] = 'Élément inattendu « {$a} ».';
$string['formula:expected'] = 'Il manque « {$a} ».';
$string['formula:incomplete'] = 'La formule est incomplète.';
$string['formula:unknownfunction'] = 'Fonction inconnue « {$a} ».';
$string['formula:unknownidentifier'] = 'Identifiant inconnu « {$a} ».';
$string['formula:unknowntable'] = 'Table inconnue « {$a} ».';
$string['formula:argcount'] = 'Nombre d\'arguments incorrect pour la fonction {$a}.';
$string['formula:tablekeycount'] = 'Nombre de clés incorrect pour la table « {$a} ».';
$string['formula:tablekeynotfound'] = 'Aucune ligne de la table « {$a} » ne correspond à ces clés.';
$string['formula:divisionbyzero'] = 'Division par zéro.';
$string['formula:notanumber'] = 'Valeur non numérique : « {$a} ».';
$string['formula:missingvalues'] = 'Valeurs manquantes : {$a}.';

// Referential errors.
$string['error:nocampaign'] = 'Aucune campagne n\'existe encore pour cette activité.';
$string['error:agentinvalid'] = 'Fiche d\'agent invalide. {$a}';
$string['error:agentquota'] = 'La quotité doit être comprise entre 0 et 100.';
$string['error:leavedates'] = 'La fin du congé ne peut précéder son début.';
$string['error:exclusionreason'] = 'Indiquez le motif de l\'exclusion.';
$string['error:deptname'] = 'Le nom du département est obligatoire.';
$string['error:deptduplicate'] = 'Un département porte déjà ce nom dans la campagne.';
$string['error:deptheads'] = 'Un département a au plus {$a} responsables.';
$string['error:deptsamehead'] = 'Les deux responsables doivent être des personnes différentes.';
$string['error:deptinuse'] = 'Des agents sont affectés à ce département : réaffectez-les avant de le supprimer.';
$string['error:importtype'] = 'Type d\'import inconnu.';
$string['error:importnofile'] = 'Déposez un fichier ou collez son contenu.';
$string['error:importunreadable'] = 'Le fichier « {$a} » n\'a pas pu être lu : formats acceptés xlsx et csv.';
$string['error:importempty'] = 'Le fichier ne contient aucune ligne de données.';
$string['error:importcolumntwice'] = 'Cette colonne est déjà attribuée à une autre donnée.';
$string['error:importalreadydone'] = 'Cet import a déjà été confirmé.';
$string['error:slelinegone'] = 'Cette ligne du SLE n\'est plus à rapprocher.';
$string['error:namealreadyresolved'] = 'Ce nom a déjà été rapproché.';
$string['error:aliasagentrequired'] = 'Choisissez l\'agent auquel relier ce nom.';
$string['error:aliasempty'] = 'Le nom à rapprocher est vide une fois normalisé.';
$string['error:configsection'] = 'Page de paramétrage inconnue.';
$string['error:configitemgone'] = 'Cet élément n\'existe plus dans le paramétrage.';
$string['error:configdeleteused'] = 'Suppression refusée, l\'élément est encore utilisé. {$a}';
$string['error:configinvalid'] = 'Paramétrage invalide. {$a}';
$string['error:configjson'] = 'Le contenu n\'est pas un paramétrage JSON lisible.';
$string['error:configpreset'] = 'Jeu de paramètres introuvable.';
$string['error:confignochange'] = 'Aucune modification à enregistrer.';
$string['error:configreasonrequired'] = 'Un motif est obligatoire à partir de l\'ouverture de la déclaration.';
$string['error:configstale'] = 'Le paramétrage a été modifié par une autre personne depuis que vous avez commencé : votre version n\'a pas été enregistrée et ne recouvre pas la sienne. Abandonnez votre brouillon, puis reprenez vos modifications à partir de la version en vigueur.';

// Referential log actions and events.
$string['action_agent_created'] = 'Agent ajouté';
$string['action_agent_updated'] = 'Agent modifié';
$string['action_dept_created'] = 'Département ajouté';
$string['action_dept_updated'] = 'Département modifié';
$string['action_dept_deleted'] = 'Département supprimé';
$string['action_config_saved'] = 'Version du paramétrage enregistrée';
$string['action_import_completed'] = 'Import confirmé';
$string['action_name_resolved'] = 'Nom rapproché';
$string['action_alias_deleted'] = 'Alias supprimé';
$string['eventagentsaved'] = 'Agent enregistré';
$string['eventconfigsaved'] = 'Version du paramétrage enregistrée';
$string['eventimportcompleted'] = 'Import confirmé';
$string['eventnameresolved'] = 'Nom rapproché';

// Referential privacy.
$string['privacy:metadata:ose_agent'] = 'Agents d\'une campagne : identité, situation administrative et absences.';
$string['privacy:metadata:ose_agent:userid'] = 'Compte Moodle de l\'agent.';
$string['privacy:metadata:ose_agent:lastname'] = 'Nom de l\'agent.';
$string['privacy:metadata:ose_agent:firstname'] = 'Prénom de l\'agent.';
$string['privacy:metadata:ose_agent:email'] = 'Courriel de l\'agent.';
$string['privacy:metadata:ose_agent:hrid'] = 'Identifiant RH de l\'agent.';
$string['privacy:metadata:ose_agent:status'] = 'Statut de l\'agent.';
$string['privacy:metadata:ose_agent:quota'] = 'Quotité de travail.';
$string['privacy:metadata:ose_agent:leavestart'] = 'Début du congé ou de l\'arrêt.';
$string['privacy:metadata:ose_agent:leaveend'] = 'Fin du congé ou de l\'arrêt.';
$string['privacy:metadata:ose_agent:exclusionreason'] = 'Motif d\'exclusion de la campagne.';
$string['privacy:metadata:ose_agent:usermodified'] = 'Auteur de la dernière modification.';
$string['privacy:metadata:ose_alias'] = 'Alias de rapprochement des noms.';
$string['privacy:metadata:ose_alias:agentid'] = 'Agent auquel le nom est relié.';
$string['privacy:metadata:ose_alias:usermodified'] = 'Auteur de la décision.';
$string['privacy:metadata:ose_config'] = 'Versions du paramétrage des calculs.';
$string['privacy:metadata:ose_config:usermodified'] = 'Auteur de la version.';
$string['privacy:metadata:ose_config:reason'] = 'Motif saisi par l\'auteur.';
$string['privacy:metadata:ose_config_draft'] = 'Brouillons du paramétrage des calculs.';
$string['privacy:metadata:ose_config_draft:userid'] = 'Auteur du brouillon.';
$string['privacy:metadata:ose_config_draft:content'] = 'Contenu du brouillon.';
$string['privacy:metadata:ose_import'] = 'Imports de fichiers.';
$string['privacy:metadata:ose_import:userid'] = 'Auteur de l\'import.';
$string['privacy:metadata:ose_import:filename'] = 'Nom du fichier déposé.';
$string['privacy:metadata:ose_import:report'] = 'Compte rendu de l\'import.';
$string['privacy:path:agent'] = 'Fiche d\'agent';
