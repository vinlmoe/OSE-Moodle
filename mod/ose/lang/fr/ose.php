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
$string['adminsourcedefs'] = 'Sources attendues';
$string['adminsourcedefs_desc'] = 'dire qui dépose quelle source et pour quand.';
$string['adminemails'] = 'Courriels';
$string['adminemails_desc'] = 'personnaliser les courriels envoyés aux déposants : ouverture, rappel, rejet, acceptation.';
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
$string['calcaggregates'] = 'Agrégats sur les lignes de l\'agent';
$string['calcfunction'] = 'Agrégat';
$string['calccriteria'] = 'Critères';
$string['calclines'] = 'Lignes retenues';
$string['calcversion'] = 'Calculé avec la version {$a} du paramétrage.';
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
$string['formula:circular'] = 'Référence circulaire : {$a}.';
$string['formula:toomanysteps'] = 'Le calcul dépasse {$a} étapes.';
$string['formula:typemismatch'] = 'Types incompatibles : « {$a} » n\'est pas un nombre à cet endroit.';
$string['formula:listnotallowed'] = 'Une liste ({$a}) ne sert qu\'à DANS et aux critères des agrégats.';
$string['formula:unknownlist'] = 'Liste inconnue « {$a} » : écrire LISTE("identifiant").';
$string['formula:unknownlineattribute'] = 'Attribut de ligne inconnu « {$a} » : écrire son nom entre guillemets.';
$string['formula:aggregatenotallowed'] = 'L\'agrégat {$a} ne se calcule que pour un agent (indicateurs de synthèse), pas pour une ligne.';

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

// Source collection: expected sources.
$string['source'] = 'Source';
$string['sourcesof'] = 'Collecte des sources — {$a}';
$string['sourcedefsof'] = 'Sources attendues — {$a}';
$string['sourcedefs_help'] = 'Une source attendue dit qui dépose quoi, et pour quand. Le déposant est une personne désignée, ou les responsables d\'un département ; il lui faut aussi la capacité de déposer.';
$string['sourcedefadd'] = 'Ajouter une source attendue';
$string['sourcedefedit'] = 'Modifier une source attendue';
$string['sourcedefsaved'] = 'Source attendue « {$a} » enregistrée.';
$string['sourcedefdeleted'] = 'Source attendue « {$a} » supprimée.';
$string['sourcedefdeleteconfirm'] = 'Supprimer la source attendue « {$a} » ? Elle n\'a reçu aucun dépôt.';
$string['sourcetype'] = 'Type de source';
$string['sourcetype_help'] = 'Le type fixe les colonnes du gabarit et les contrôles de l\'analyse. Il ne peut plus changer dès qu\'un dépôt a été fait.';
$string['sourcetitle'] = 'Intitulé';
$string['sourcedepositor'] = 'Déposant désigné';
$string['sourcedepositor_help'] = 'Personne chargée de déposer cette source. Vous pouvez aussi, ou à la place, la confier aux responsables d\'un département.';
$string['sourcedepositors'] = 'Déposants';
$string['sourcenodepositor'] = 'Aucun déposant';
$string['sourcedept'] = 'Département dont les responsables déposent';
$string['sourcenodept'] = 'Aucun département';
$string['sourcedeptheads'] = 'responsables de {$a}';
$string['sourceduedate'] = 'Échéance';
$string['sourcemandatory'] = 'Obligatoire';
$string['sourceoptional'] = 'facultative';
$string['sourcenone'] = 'Aucune source n\'est attendue pour cette campagne.';
$string['sourcenomatch'] = 'Aucune source ne correspond à ces critères.';
$string['sourcestatus_missing'] = 'À déposer';
$string['sourcestatus_late'] = 'En retard';
$string['sourcestatus_draft'] = 'Brouillon';
$string['sourcestatus_submitted'] = 'Déposé, analyse en cours';
$string['sourcestatus_checked'] = 'À contrôler';
$string['sourcestatus_accepted'] = 'Accepté';
$string['sourcestatus_rejected'] = 'Rejeté';
$string['sourcestatus_replaced'] = 'Remplacé';
$string['sourceremind'] = 'Relancer';
$string['sourceremindall'] = 'Relancer les {$a} sources en attente';
$string['sourceremindconfirm'] = 'Envoyer une relance aux déposants de : {$a} ?';
$string['sourcereminded'] = '{$a} relance(s) envoyée(s).';
$string['sourceremindnone'] = 'Aucune source à relancer : la relance n\'est possible que pendant la collecte, pour une source sans dépôt en cours.';
$string['pendingactions'] = 'Actions en attente';
$string['pendingbatches'] = 'Contrôler {$a} dépôt(s)';
$string['countsourcestocheck'] = 'Dépôts à contrôler';

// Source collection: deposit.
$string['mydepositsfor'] = 'Mes dépôts — {$a}';
$string['depositsclosed'] = 'Les dépôts ne sont pas ouverts : la campagne est à l\'état « {$a} ».';
$string['depositaction'] = 'Déposer';
$string['depositfix'] = 'Corriger';
$string['depositreport'] = 'Voir le rapport';
$string['depositfixfile'] = 'Déposer un fichier corrigé';
$string['depositagain'] = 'Déposer une nouvelle version';
$string['depositof'] = 'Déposer — {$a}';
$string['depositgridof'] = 'Saisir ou corriger en ligne — {$a}';
$string['depositcolumns'] = 'Colonnes attendues (* obligatoire) : {$a}.';
$string['depositgrid'] = 'Saisir ou corriger en ligne';
$string['depositgrid_help'] = 'La grille reprend les lignes déjà déposées. Corrigez une cellule, cochez « Supprimer » pour retirer une ligne, remplissez les lignes vides pour en ajouter, puis « Enregistrer et vérifier ». Rien n\'est déposé avant « Déposer » ; le dépôt précédent reste consultable.';
$string['depositattachments'] = 'Pièces jointes';
$string['depositattachments_help'] = 'Documents non structurés qui accompagnent le dépôt : relevé d\'heures signé, planning. Ils sont conservés avec le dépôt et ne sont pas analysés.';
$string['depositmissingcolumns'] = 'Colonnes obligatoires non reconnues dans le fichier : {$a}. Associez chacune à une colonne du fichier ; si le fichier ne les contient pas, annulez et déposez un fichier complet.';
$string['depositpreview_help'] = 'Lignes prêtes : {$a->create}. Noms à rapprocher : {$a->unmatched}. Hors périmètre ou ignorées : {$a->unchanged}. Anomalies : {$a->error}. Rien n\'est encore déposé.';
$string['depositline_create'] = 'Prête';
$string['depositline_unchanged'] = 'Hors périmètre';
$string['depositline_unmatched'] = 'À rapprocher';
$string['depositline_error'] = 'Anomalie';
$string['depositconfirm'] = 'Déposer ce fichier';
$string['depositdone'] = 'Dépôt enregistré. Voici son rapport d\'analyse.';
$string['gridadd'] = 'Ajouter des lignes';
$string['gridsubmit'] = 'Déposer';
$string['griddraftsaved'] = 'Brouillon enregistré et vérifié. Rien n\'est encore déposé.';
$string['error:gridempty'] = 'Saisissez au moins une ligne avant de déposer.';
$string['error:sourcenodepositor'] = 'Désignez un déposant ou un département.';
$string['error:sourcetype'] = 'Type de source inconnu : {$a}.';
$string['error:sourcedeftypelocked'] = 'Le type d\'une source ne peut plus changer dès qu\'un dépôt a été fait.';
$string['error:sourcedefhasbatches'] = 'Cette source a reçu des dépôts : elle ne peut pas être supprimée.';
$string['error:batchstate'] = 'Ce dépôt n\'est plus un brouillon.';
$string['error:batchstatechanged'] = 'Ce dépôt n\'est plus à l\'état « À contrôler » : une autre personne l\'a déjà traité, ou il a été remplacé.';

// Source collection: analysis report.
$string['batchreportof'] = 'Rapport d\'analyse — {$a}';
$string['batchdepositedby'] = 'Déposé par {$a->user} le {$a->date} ({$a->origin}).';
$string['batchorigin_file'] = 'fichier';
$string['batchorigin_grid'] = 'saisie en ligne';
$string['batchrejectedbecause'] = 'Dépôt rejeté. Motif : {$a}';
$string['batchreplacedby'] = 'Ce dépôt a été remplacé par un dépôt plus récent : voir son rapport.';
$string['batchanalysispending'] = 'L\'analyse de ce dépôt est en cours. Rechargez la page dans quelques minutes.';
$string['batchisdraft'] = 'Ce dépôt est un brouillon : rien n\'a encore été déposé.';
$string['batchfile'] = 'Fichier déposé : {$a}';
$string['batchattachments'] = 'Pièces jointes : {$a}';
$string['batchcounters'] = 'Compteurs du rapport';
$string['batchcount_rows'] = 'Lignes lues dans le dépôt';
$string['batchcount_lines'] = 'Lignes produites';
$string['batchcount_ok'] = 'Lignes sans anomalie';
$string['batchcount_anomaly'] = 'Anomalies';
$string['batchcount_unmatched'] = 'Noms à rapprocher';
$string['batchcount_external'] = 'Intervenants hors périmètre';
$string['batchcount_ignored'] = 'Noms ignorés';
$string['batchcount_outofperiod'] = 'Lignes hors de l\'année universitaire';
$string['batchcount_nodate'] = 'Lignes sans date';
$string['batchunmatchedhint'] = '{$a} nom(s) à rapprocher : les traiter, puis refaire l\'analyse.';
$string['batchlinesissues'] = 'Lignes à examiner';
$string['batchlinesall'] = 'Toutes les lignes';
$string['batchshowall'] = 'Afficher toutes les lignes';
$string['batchshowissues'] = 'Afficher les seules lignes à examiner';
$string['batchnoissue'] = 'Aucune ligne à examiner.';
$string['batchnolines'] = 'Aucune ligne.';
$string['batchsheet'] = 'Feuille';
$string['batchperson'] = 'Personne';
$string['batchreason'] = 'Raison';
$string['batchcontent'] = 'Contenu';
$string['batchhistory'] = 'Dépôts successifs';
$string['batchdeposited'] = 'Déposé le';
$string['batchdepositor'] = 'Déposant';
$string['batchthisone'] = 'Ce rapport';
$string['batchcontrol'] = 'Contrôler';
$string['batchaccept'] = 'Accepter le dépôt';
$string['batchreject'] = 'Rejeter le dépôt';
$string['batchreanalyse'] = 'Refaire l\'analyse';
$string['batchacceptconfirm'] = 'Accepter le dépôt de « {$a} » ? Le déposant en est prévenu.';
$string['batchreanalyseconfirm'] = 'Refaire l\'analyse du dépôt de « {$a} » ? Ses lignes sont recalculées, avec les noms rapprochés depuis.';
$string['batchreject_help'] = 'Le dépôt de « {$a} » sera rejeté et le déposant recevra votre motif. Il pourra déposer une version corrigée.';
$string['batchrejectreason'] = 'Motif du rejet';
$string['batchrejectreason_help'] = 'Dites précisément ce qui est à corriger : ce texte est envoyé au déposant.';
$string['batchaccepted'] = 'Dépôt de « {$a} » accepté.';
$string['batchrejected'] = 'Dépôt de « {$a} » rejeté.';
$string['batchreanalysed'] = 'Analyse du dépôt de « {$a} » refaite.';
$string['linestatus_ok'] = 'Sans anomalie';
$string['linestatus_anomaly'] = 'Anomalie';
$string['linestatus_unmatched'] = 'Nom à rapprocher';
$string['linestatus_external'] = 'Hors périmètre';
$string['linestatus_ignored'] = 'Ignorée';
$string['lineoutofperiod'] = 'Hors période';
$string['sourceoutofperiod'] = 'Date hors de l\'année universitaire : la ligne est isolée, pas rejetée.';
$string['sourceunmatched'] = 'Nom non reconnu : il attend dans la file des noms à rapprocher.';
$string['sourceanomaly:required'] = 'Champ obligatoire vide : {$a}.';
$string['sourceanomaly:number'] = '{$a->field} : « {$a->value} » n\'est pas un nombre.';
$string['sourceanomaly:date'] = '{$a->field} : « {$a->value} » n\'est pas une date lisible (JJ/MM/AAAA).';
$string['sourceanomaly:choice'] = '{$a->field} : « {$a->value} » n\'est pas une valeur de la liste.';
$string['sourceanomaly:bool'] = '{$a->field} : « {$a->value} » n\'est ni oui ni non.';
$string['sourceanomaly:dateorder'] = 'La date de fin précède la date de début.';
$string['sourceanomaly:duplicate'] = 'Doublon de la ligne {$a}.';
$string['sourceanomaly:split'] = 'La ligne mêle plusieurs types d\'heure : donnez autant de volumes que de types, séparés par une barre oblique (par exemple « 2/1 »).';
$string['sourceanomaly:nohours'] = 'Aucune colonne d\'heures n\'est remplie.';
$string['sourceanomaly:nojury'] = 'Aucun membre du jury n\'est renseigné.';
$string['sourceanomaly:nopeople'] = 'Ni présents, ni convoqués, ni agent : la ligne ne désigne personne.';
$string['sourcebool:yes'] = 'oui|o|yes|y|1|x|vrai|true';
$string['sourcebool:no'] = 'non|n|no|0|faux|false';

// Source types.
$string['sourcetype:s1'] = 'Cours hors emploi du temps';
$string['sourcetype:s1_help'] = 'Masters, écoles partenaires, enseignements délocalisés. Une ligne qui mêle deux types d\'heure s\'écrit avec les deux types et les deux volumes séparés par une barre oblique : elle est scindée pour que chaque type garde son coefficient. Un volume déjà exprimé en équivalent TD se dépose en type TD, avec en commentaire la mention « volume transmis en eqTD ».';
$string['sourcetype:s2'] = 'Planning clinique d\'un service';
$string['sourcetype:s2_help'] = 'Toutes les feuilles du classeur sont lues. Le type d\'heure laissé vide prend la valeur par défaut du paramétrage. Un décompte annuel sans dates est admis : ses lignes portent une date technique.';
$string['sourcetype:s3'] = 'Formation continue';
$string['sourcetype:s3_help'] = 'Les heures se déposent dans une colonne par type d\'heure : chaque colonne remplie donne une ligne.';
$string['sourcetype:s4'] = 'Thèses et soutenances';
$string['sourcetype:s4_help'] = 'Chaque rôle renseigné (directeur ou premier assesseur, président, membres du jury) donne une ligne d\'encadrement. Plusieurs membres se séparent par une virgule.';
$string['sourcetype:s5'] = 'Encadrements';
$string['sourcetype:s5_help'] = 'Enseignants référents, tutorats, stages, apprentis, résidents, validations des acquis, jurys. Le type d\'encadrement est une valeur de la liste du paramétrage.';
$string['sourcetype:s6'] = 'Calendrier des instances';
$string['sourcetype:s6_help'] = 'Une ligne par séance : instance, date, lieu et durée en heures. Les personnes sont données par la composition des instances.';
$string['sourcetype:s7'] = 'Composition des instances et groupes de travail';
$string['sourcetype:s7_help'] = 'Une ligne par membre. Les assemblées qui s\'adressent d\'office à tous les agents d\'un campus n\'ont pas de liste à déposer.';
$string['sourcetype:s8'] = 'Réunions de département ou de groupe de travail';
$string['sourcetype:s8_help'] = 'Une ligne par réunion, avec la liste des présents ou la liste des convoqués, séparés par des virgules. Variante : une ligne par agent avec un cumul d\'heures sur une période, sans date.';
$string['sourcetype:s9'] = 'Offre de formation (coordination)';
$string['sourcetype:s9_help'] = 'Une ligne par module, avec ses heures étudiantes et son ou ses responsables, séparés par des virgules.';
$string['sourcetype:s10'] = 'Lettres de mission';
$string['sourcetype:s10_help'] = 'Une ligne par mission : agent, mission et équivalents TD accordés.';
$string['sourcetype:s11'] = 'Visites et voyages pédagogiques';
$string['sourcetype:s11_help'] = 'Une ligne par visite ou voyage organisé, avec son nombre de demi-journées.';
$string['sourcetype:s12'] = 'Membres de groupe de travail sans réunion datée';
$string['sourcetype:s12_help'] = 'Une ligne par membre. La durée reste vide et la présence est à confirmer par l\'agent dans sa déclaration.';

// Source fields: template column headings and recognised variants.
$string['sourcefield:agent'] = 'Agent';
$string['sourcefieldalias:agent'] = 'agent|enseignant|intervenant|nom|nom prenom|nom de l enseignant|teacher|name';
$string['sourcefield:cursus'] = 'Cursus';
$string['sourcefieldalias:cursus'] = 'cursus|formation|programme';
$string['sourcefield:module'] = 'Module';
$string['sourcefieldalias:module'] = 'module|ue|unite d enseignement|matiere';
$string['sourcefield:title'] = 'Intitulé';
$string['sourcefieldalias:title'] = 'intitule|libelle|sujet|titre';
$string['sourcefield:date'] = 'Date';
$string['sourcefieldalias:date'] = 'date|date de debut|debut|jour|date de soutenance';
$string['sourcefield:dateend'] = 'Date de fin';
$string['sourcefieldalias:dateend'] = 'date de fin|fin';
$string['sourcefield:hours'] = 'Heures';
$string['sourcefieldalias:hours'] = 'heures|nombre d heures|nb heures|volume|volume horaire|duree';
$string['sourcefield:hourtype'] = 'Type d\'heure';
$string['sourcefieldalias:hourtype'] = 'type d heure|type|type d heures|nature';
$string['sourcefield:context'] = 'Contexte de décompte';
$string['sourcefieldalias:context'] = 'contexte de decompte|contexte|decompte';
$string['sourcefield:travelhours'] = 'Heures de déplacement';
$string['sourcefieldalias:travelhours'] = 'heures de deplacement|deplacement|trajet';
$string['sourcefield:comment'] = 'Commentaire';
$string['sourcefieldalias:comment'] = 'commentaire|commentaires|remarque|remarques|observation';
$string['sourcefield:activity'] = 'Activité';
$string['sourcefieldalias:activity'] = 'activite|activite clinique|poste';
$string['sourcefield:service'] = 'Service clinique';
$string['sourcefieldalias:service'] = 'service clinique|service|rattachement';
$string['sourcefield:training'] = 'Formation';
$string['sourcefieldalias:training'] = 'formation|stage|session';
$string['sourcefield:funder'] = 'Financeur';
$string['sourcefieldalias:funder'] = 'financeur|financement|organisme';
$string['sourcefield:paidelsewhere'] = 'Rémunérée par ailleurs';
$string['sourcefieldalias:paidelsewhere'] = 'remuneree par ailleurs|remuneree|remuneration|paye par ailleurs';
$string['sourcefield:student'] = 'Étudiant';
$string['sourcefieldalias:student'] = 'etudiant|etudiante|etudiants|candidat|doctorant|nom de l etudiant';
$string['sourcefield:director'] = 'Directeur ou 1er assesseur';
$string['sourcefieldalias:director'] = 'directeur ou 1er assesseur|directeur|directeur de these|1er assesseur|premier assesseur|encadrant';
$string['sourcefield:president'] = 'Président';
$string['sourcefieldalias:president'] = 'president|president du jury|presidente';
$string['sourcefield:members'] = 'Membres du jury';
$string['sourcefieldalias:members'] = 'membres du jury|jury|membres|assesseurs';
$string['sourcefield:supervisiontype'] = 'Type d\'encadrement';
$string['sourcefieldalias:supervisiontype'] = 'type d encadrement|encadrement|type';
$string['sourcefield:count'] = 'Nombre';
$string['sourcefieldalias:count'] = 'nombre|nb|quantite|nombre d etudiants';
$string['sourcefield:instance'] = 'Instance';
$string['sourcefieldalias:instance'] = 'instance|instance ou groupe|groupe de travail|conseil|commission';
$string['sourcefield:place'] = 'Lieu';
$string['sourcefieldalias:place'] = 'lieu|site|salle|campus';
$string['sourcefield:duration'] = 'Durée en heures';
$string['sourcefieldalias:duration'] = 'duree en heures|duree|heures|nombre d heures';
$string['sourcefield:meetingstatus'] = 'Statut en réunion';
$string['sourcefieldalias:meetingstatus'] = 'statut en reunion|statut|qualite|role';
$string['sourcefield:campus'] = 'Campus';
$string['sourcefieldalias:campus'] = 'campus|site';
$string['sourcefield:meeting'] = 'Réunion';
$string['sourcefieldalias:meeting'] = 'reunion|intitule|objet|reunion de departement|groupe de travail';
$string['sourcefield:present'] = 'Présents';
$string['sourcefieldalias:present'] = 'presents|present|liste des presents|participants';
$string['sourcefield:invited'] = 'Convoqués';
$string['sourcefieldalias:invited'] = 'convoques|convoque|liste des convoques|invites';
$string['sourcefield:period'] = 'Période';
$string['sourcefieldalias:period'] = 'periode|semestre|trimestre';
$string['sourcefield:year'] = 'Année';
$string['sourcefieldalias:year'] = 'annee|annee d etude|niveau|promotion';
$string['sourcefield:semester'] = 'Semestre';
$string['sourcefieldalias:semester'] = 'semestre|sem';
$string['sourcefield:studenthours'] = 'Heures étudiantes';
$string['sourcefieldalias:studenthours'] = 'heures etudiantes|heures etudiant|volume etudiant|heures maquette';
$string['sourcefield:responsible'] = 'Responsable(s)';
$string['sourcefieldalias:responsible'] = 'responsable s|responsable|responsables|coordinateur|coordonnateur';
$string['sourcefield:mission'] = 'Mission';
$string['sourcefieldalias:mission'] = 'mission|lettre de mission|objet';
$string['sourcefield:eqtd'] = 'eqTD accordés';
$string['sourcefieldalias:eqtd'] = 'eqtd accordes|eqtd|heqtd|equivalent td|decharge';
$string['sourcefield:halfdays'] = 'Nombre de demi-journées';
$string['sourcefieldalias:halfdays'] = 'nombre de demi journees|demi journees|nb demi journees';
$string['sourcefield:group'] = 'Groupe';
$string['sourcefieldalias:group'] = 'groupe|groupe de travail|gt';
$string['sourcefield:hoursof'] = 'Heures {$a}';

// Emails.
$string['adminemails_help'] = 'Textes envoyés aux déposants. Un texte personnalisé remplace celui par défaut pour toute l\'instance, dans toutes les langues. Les rappels automatiques partent avant chaque échéance, aux délais réglés par l\'administrateur du site ; un rappel n\'est jamais envoyé deux fois pour la même échéance.';
$string['mailtype'] = 'Courriel';
$string['mailtype_opening'] = 'Ouverture de la collecte';
$string['mailtype_reminder'] = 'Rappel avant échéance';
$string['mailtype_rejected'] = 'Dépôt rejeté';
$string['mailtype_accepted'] = 'Dépôt accepté';
$string['mailsubject'] = 'Objet';
$string['mailbody'] = 'Corps';
$string['mailplaceholders'] = 'Variables';
$string['mailplaceholder_firstname'] = 'prénom du destinataire';
$string['mailplaceholder_lastname'] = 'nom du destinataire';
$string['mailplaceholder_campaign'] = 'campagne';
$string['mailplaceholder_source'] = 'intitulé de la source';
$string['mailplaceholder_sources'] = 'liste des sources du destinataire, avec leur échéance';
$string['mailplaceholder_duedate'] = 'échéance de la source';
$string['mailplaceholder_reason'] = 'motif du rejet';
$string['mailplaceholder_url'] = 'adresse de la page à ouvrir';
$string['mailedit'] = 'Modifier le courriel « {$a} »';
$string['mailsaved'] = 'Courriel « {$a} » enregistré.';
$string['mailcustom'] = 'Personnalisé';
$string['maildefault'] = 'Par défaut';
$string['mailresetaction'] = 'Revenir au texte par défaut';
$string['mailresetconfirm'] = 'Revenir au texte par défaut du courriel « {$a} » ? Votre texte personnalisé est effacé.';
$string['mailreset'] = 'Courriel « {$a} » revenu au texte par défaut.';
$string['mail:opening:subject'] = '{campaign} : la collecte des sources est ouverte';
$string['mail:opening:body'] = 'Bonjour {firstname},

La collecte des sources de la campagne {campaign} est ouverte. Vous êtes chargé(e) de déposer :
{sources}

Vos dépôts : {url}';
$string['mail:reminder:subject'] = '{campaign} : « {source} » est attendue pour le {duedate}';
$string['mail:reminder:body'] = 'Bonjour {firstname},

La source « {source} » de la campagne {campaign} n\'a pas encore été déposée. Son échéance est le {duedate}.

Vos dépôts : {url}';
$string['mail:rejected:subject'] = '{campaign} : votre dépôt « {source} » est à corriger';
$string['mail:rejected:body'] = 'Bonjour {firstname},

Votre dépôt « {source} » a été rejeté. Motif :
{reason}

Le rapport d\'analyse et le dépôt d\'une version corrigée : {url}';
$string['mail:accepted:subject'] = '{campaign} : votre dépôt « {source} » est accepté';
$string['mail:accepted:body'] = 'Bonjour {firstname},

Votre dépôt « {source} » a été accepté. Merci.

Son rapport d\'analyse : {url}';
$string['messageprovider:depositnotice'] = 'Collecte des sources : ouverture, rappels et décisions sur vos dépôts';
$string['task:sendnotifications'] = 'Rappels et courriels de la collecte des sources';
$string['task:analysebatch'] = 'Analyse d\'un dépôt volumineux';
$string['reminderdays'] = 'Rappels avant échéance';
$string['reminderdays_desc'] = 'Nombres de jours avant l\'échéance d\'une source auxquels un rappel est envoyé à ses déposants, séparés par des virgules.';
$string['analysisthreshold'] = 'Seuil d\'analyse différée';
$string['analysisthreshold_desc'] = 'Au-delà de ce nombre de lignes, un dépôt est analysé par une tâche de fond et non dans la page.';

// Source collection: log actions, events, privacy.
$string['action_batch_submitted'] = 'Source déposée';
$string['action_batch_checked'] = 'Dépôt analysé';
$string['action_batch_accepted'] = 'Dépôt accepté';
$string['action_batch_rejected'] = 'Dépôt rejeté';
$string['action_sourcedef_created'] = 'Source attendue ajoutée';
$string['action_sourcedef_updated'] = 'Source attendue modifiée';
$string['action_sourcedef_deleted'] = 'Source attendue supprimée';
$string['action_mail_template_saved'] = 'Courriel personnalisé';
$string['action_mail_template_reset'] = 'Courriel revenu au texte par défaut';
$string['action_sources_reminded'] = 'Déposants relancés';
$string['eventbatchsubmitted'] = 'Source déposée';
$string['eventbatchchecked'] = 'Dépôt analysé';
$string['eventbatchaccepted'] = 'Dépôt accepté';
$string['eventbatchrejected'] = 'Dépôt rejeté';
$string['privacy:metadata:ose_source_batch'] = 'Dépôts de sources.';
$string['privacy:metadata:ose_source_batch:userid'] = 'Déposant.';
$string['privacy:metadata:ose_source_batch:filename'] = 'Nom du fichier déposé.';
$string['privacy:metadata:ose_source_batch:content'] = 'Lignes déposées.';
$string['privacy:metadata:ose_source_batch:rejectreason'] = 'Motif du rejet.';
$string['privacy:metadata:ose_source_batch:decidedby'] = 'Gestionnaire qui a accepté ou rejeté le dépôt.';
$string['privacy:metadata:ose_source_batch:timesubmitted'] = 'Date du dépôt.';
$string['privacy:metadata:ose_source_line'] = 'Lignes des dépôts de sources.';
$string['privacy:metadata:ose_source_line:agentid'] = 'Agent que la ligne concerne.';
$string['privacy:metadata:ose_source_line:rawname'] = 'Nom tel qu\'il est écrit dans la source.';
$string['privacy:metadata:ose_source_line:data'] = 'Contenu de la ligne.';
$string['privacy:metadata:ose_notification'] = 'Courriels de la collecte envoyés aux déposants.';
$string['privacy:metadata:ose_notification:userid'] = 'Destinataire.';
$string['privacy:metadata:ose_notification:type'] = 'Nature du courriel.';
$string['privacy:metadata:ose_notification:timesent'] = 'Date d\'envoi.';
$string['privacy:metadata:ose_mail_template'] = 'Textes de courriels personnalisés.';
$string['privacy:metadata:ose_mail_template:usermodified'] = 'Auteur de la dernière modification.';
$string['privacy:metadata:ose_mail_template:timemodified'] = 'Date de la dernière modification.';
$string['privacy:metadata:core_files'] = 'Les fichiers déposés et leurs pièces jointes sont conservés par le sous-système de fichiers.';
$string['privacy:metadata:core_message'] = 'Les courriels de la collecte sont envoyés par le sous-système de messages.';
$string['privacy:path:deposits'] = 'Dépôts de sources';
$string['privacy:path:notifications'] = 'Courriels reçus';

// Connectors.
$string['adminconnectors'] = 'Connecteurs';
$string['adminconnectors_desc'] = 'emploi du temps, publications, annuaire : état, test et synchronisation.';
$string['connectorsof'] = 'Connecteurs — {$a}';
$string['connectors_help'] = 'Un connecteur va chercher une source auprès d\'un service. Chaque synchronisation crée un lot, contrôlé puis accepté ou rejeté comme un dépôt : rien n\'est écrit dans les déclarations. Si le service ne répond pas, la dernière réponse valide est reprise et vous en êtes averti.';
$string['connector:hyperplanning'] = 'Emploi du temps (Hyperplanning)';
$string['connector:hyperplanning_desc'] = 'Séances de l\'emploi du temps, par le service web ou, à défaut, par le fichier « Extraction HP ». Chaque séance est classée par les règles de la campagne.';
$string['connector:hal'] = 'Publications (HAL)';
$string['connector:hal_desc'] = 'Articles de la collection de l\'établissement, attribués aux agents dont le nom figure parmi les auteurs.';
$string['connector:directory'] = 'Annuaire';
$string['connector:directory_desc'] = 'Les comptes Moodle donnent l\'identité et le courriel. Les données RH viennent de l\'import par fichier, sauf si un export automatisé est branché.';
$string['connectorstatus_notconfigured'] = 'Non réglé';
$string['connectorstatus_never'] = 'Jamais synchronisé';
$string['connectorstatus_ok'] = 'À jour';
$string['connectorstatus_cache'] = 'Service indisponible, cache utilisé';
$string['connectorstatus_failed'] = 'En échec';
$string['connectorlastsuccess'] = 'Dernière synchronisation réussie';
$string['connectorlastfailure'] = 'Dernier échec';
$string['connectorcacheage'] = 'Âge du cache';
$string['connectornocache'] = 'Aucune réponse en cache';
$string['connectortest'] = 'Tester la connexion : {$a}';
$string['connectorsync'] = 'Synchroniser maintenant : {$a}';
$string['connectortest:http'] = 'Le service a répondu (code HTTP {$a}).';
$string['connectortest:hal'] = 'Le service a répondu : {$a} document(s) dans la collection.';
$string['connectorsync:created'] = 'Synchronisation faite : un lot a été créé, il attend votre contrôle.';
$string['connectorsync:createdcache'] = 'Le service n\'a pas répondu ({$a}) : un lot a été créé à partir de la dernière réponse valide gardée en cache.';
$string['connectorsync:unchanged'] = 'Synchronisation faite : rien n\'a changé depuis le lot en cours, aucun lot n\'a été créé.';
$string['connectorsync:unchangedcache'] = 'Le service n\'a pas répondu ({$a}) : la dernière réponse valide gardée en cache est déjà celle du lot en cours.';
$string['connectorsync:failed'] = 'Synchronisation impossible : {$a} Aucune réponse antérieure n\'est disponible.';
$string['connectorcachewarning'] = 'Le service n\'a pas répondu à la dernière synchronisation ({$a->message}). Les données affichées viennent du cache, vieux de {$a->age}.';
$string['connectorlink:hprules'] = 'Règles de classement';
$string['connectorlink:hpcontrols'] = 'Contrôles de l\'emploi du temps';
$string['connectorlink:halreview'] = 'Publications à vérifier et réglages';
$string['connectorlink:importsle'] = 'Import du SLE par fichier';
$string['connectorlink:batch'] = 'Lot en cours';
$string['connectorlink:hpfile'] = 'Déposer le fichier « Extraction HP »';
$string['connectorerror:notconfigured'] = 'Ce connecteur n\'est pas réglé dans l\'administration du site.';
$string['connectorerror:unreachable'] = 'Le service ne répond pas.';
$string['connectorerror:http'] = 'Le service a répondu par une erreur (code HTTP {$a}).';
$string['connectorerror:invalid'] = 'La réponse du service n\'a pas la forme attendue.';
$string['connectorerror:hpoperations'] = 'Les opérations du service web de l\'emploi du temps ne sont pas encore renseignées pour cet établissement : déposez le fichier « Extraction HP ».';
$string['error:connectorunknown'] = 'Connecteur inconnu.';
$string['batchorigin_connector'] = 'connecteur';
$string['linestatus_tocheck'] = 'À vérifier';

// Connectors: timetable classification rules.
$string['hprules'] = 'Règles de classement';
$string['hprulesof'] = 'Règles de classement de l\'emploi du temps — {$a}';
$string['hprules_help'] = 'Les règles sont appliquées dans l\'ordre. Pour le type d\'heure, le cursus et le contexte, la première règle qui reconnaît la séance décide ; les exclusions et les signalements se cumulent ; les règles de promotion passent en dernier. Le compteur dit combien de séances du lot en cours chaque règle a classées.';
$string['hpruleadd'] = 'Ajouter une règle';
$string['hpruleedit'] = 'Modifier une règle';
$string['hprulename'] = 'Règle';
$string['hpruleeffect'] = 'Effet';
$string['hpruleeffect_help'] = 'Ce que la règle fixe quand elle reconnaît une séance. La règle de promotion donne un type selon que le public est la promotion entière dans une seule salle, ou non.';
$string['hpruleeffect_type'] = 'Type d\'heure';
$string['hpruleeffect_cursus'] = 'Cursus';
$string['hpruleeffect_context'] = 'Contexte';
$string['hpruleeffect_exclude'] = 'Exclusion';
$string['hpruleeffect_signal'] = 'Signalement';
$string['hpruleeffect_promotion'] = 'Promotion entière';
$string['hprulefields'] = 'Champs testés';
$string['hprulepattern'] = 'Expression';
$string['hprulepattern_help'] = 'Expression régulière, insensible à la casse, cherchée dans les champs testés. Vide : la règle s\'applique à toute séance (règle « sinon »). Pour une règle de promotion, l\'expression dit comment un groupe s\'écrit dans le public.';
$string['hprulevalue'] = 'Valeur';
$string['hprulevalue_help'] = 'Type d\'heure, cursus ou contexte donné à la séance ; motif de l\'exclusion ; libellé du signalement. Pour une règle de promotion : type donné quand la promotion est entière.';
$string['hprulealtvalue'] = 'Type quand la promotion n\'est pas entière';
$string['hprulescopetypes'] = 'Types d\'heure concernés (séparés par des virgules)';
$string['hprulescopecursus'] = 'Cursus concernés (séparés par des virgules)';
$string['hpruleenabled'] = 'Règle active';
$string['hprulesimulate'] = 'Simuler';
$string['hprulesave'] = 'Enregistrer la règle';
$string['hprulesaved'] = 'Règle « {$a} » enregistrée. Elle s\'appliquera à la prochaine synchronisation ou au prochain dépôt du fichier.';
$string['hprulesavedapplied'] = 'Règle « {$a} » enregistrée. Le lot en cours a été reclassé.';
$string['hprulesapplied'] = 'Règles mises à jour. Le lot en cours a été reclassé.';
$string['hprulesupdated'] = 'Règles mises à jour. Elles s\'appliqueront à la prochaine synchronisation ou au prochain dépôt du fichier.';
$string['hprulesimulation'] = 'Simulation';
$string['hprulesimulationempty'] = 'Aucun lot d\'emploi du temps en cours : il n\'y a rien à simuler.';
$string['hprulesimulationresult'] = 'Sur {$a->total} séance(s) du lot en cours, cette règle en ferait changer {$a->typechanged} de type d\'heure, {$a->cursuschanged} de cursus, et {$a->countedchanged} entreraient dans le décompte ou en sortiraient. Rien n\'est encore enregistré.';
$string['hprulesimulationsample'] = 'Échantillon des séances qui changeraient';
$string['hprulebefore'] = 'Avant';
$string['hpruleafter'] = 'Après';
$string['hpruledeleteconfirm'] = 'Supprimer la règle « {$a} » ?';
$string['hprulepresetconfirm'] = 'Charger le jeu de règles « {$a->preset} » ? Il remplace les {$a->count} règle(s) de la campagne.';
$string['hprulepreset'] = 'Charger le jeu de règles {$a}';
$string['hprulesnone'] = 'Aucune règle : les séances ne sont pas classées. Chargez le jeu livré ou ajoutez une règle.';
$string['hpruleorder'] = 'Ordre';
$string['hprulehits'] = 'Séances classées';
$string['hprulealways'] = 'Toute séance';
$string['hprulestatus_enabled'] = 'Active';
$string['hprulestatus_disabled'] = 'Désactivée';
$string['error:hprulepattern'] = 'Cette expression régulière n\'est pas valide.';
$string['error:hprulefields'] = 'Cochez au moins un champ à tester.';
$string['error:hpruleinvalid'] = 'Règle refusée : {$a}';
$string['error:hprulefile'] = 'Ce jeu de règles est illisible.';
$string['error:hpruleunknown'] = 'Règle ou action inconnue.';
$string['hpreject:date'] = 'Date non extraite';
$string['hpreject:duration'] = 'Durée non exploitable';
$string['hpreject:slot'] = 'Créneau sans heure';

// Connectors: timetable checks.
$string['hpcontrols'] = 'Contrôles de l\'emploi du temps';
$string['hpcontrolsof'] = 'Contrôles de l\'emploi du temps — {$a}';
$string['hpcontrolsnone'] = 'Aucun lot d\'emploi du temps pour cette campagne : synchronisez le connecteur ou déposez le fichier d\'extraction.';
$string['hpcontrolempty'] = 'Rien à signaler.';
$string['hpcontrol_expanded'] = 'Périodes développées';
$string['hpcontrol_expanded_help'] = 'Lignes qui couvraient une période, développées en une séance par semaine : ce que la ligne disait, et ce qu\'elle est devenue, par agent.';
$string['hpcontrol_rejected'] = 'Lignes non retenues';
$string['hpcontrol_rejected_help'] = 'Lignes de l\'extraction qui ne donnent aucune séance, avec leur motif.';
$string['hpcontrol_multiple'] = 'Plusieurs enseignants';
$string['hpcontrol_multiple_help'] = 'Séances auxquelles plusieurs enseignants sont inscrits : chacun reçoit la séance entière, marquée en co-intervention.';
$string['hpcontrol_overlaps'] = 'Chevauchements';
$string['hpcontrol_overlaps_help'] = 'Séances différentes d\'un même agent, le même jour, sur le même créneau.';
$string['hpcontrol_unmatched'] = 'Enseignants non reconnus';
$string['hpcontrol_unmatched_help'] = 'Noms qui ne correspondent à aucun agent de la campagne : ils attendent dans « Noms à rapprocher ».';
$string['hpcontrol_summer'] = 'Séances cliniques d\'été';
$string['hpcontrol_summer_help'] = 'Séances du type d\'heure et de la période que le paramétrage désigne. Elles sont seulement signalées au validateur : aucune règle particulière ne leur est appliquée ici.';
$string['hpcontrol_signalled'] = 'Séances non décomptées signalées';
$string['hpcontrol_signalled_help'] = 'Séances non décomptées qu\'une règle de signalement a relevées, pour les agents des statuts que le paramétrage désigne. Elles sont seulement signalées au validateur.';
$string['hpcolumn_agent'] = 'Agent';
$string['hpcolumn_period'] = 'Période de la ligne';
$string['hpcolumn_subject'] = 'Matière';
$string['hpcolumn_duration'] = 'Durée de la ligne';
$string['hpcolumn_sessions'] = 'Séances obtenues';
$string['hpcolumn_hours'] = 'Heures';
$string['hpcolumn_line'] = 'Ligne';
$string['hpcolumn_reason'] = 'Motif';
$string['hpcolumn_slot'] = 'Créneau';
$string['hpcolumn_date'] = 'Date';
$string['hpcolumn_teachers'] = 'Enseignants';
$string['hpcolumn_subjects'] = 'Séances';
$string['hpcolumn_name'] = 'Nom';
$string['hpcolumn_signal'] = 'Signalement';

// Connectors: publications.
$string['halreview'] = 'Publications à vérifier';
$string['halreviewof'] = 'Publications — {$a}';
$string['halreview_help'] = 'Les publications demandées sont celles produites depuis le {$a}. Celles que seule la requête par auteur a trouvées sont proposées ci-dessous : elles ne comptent pour l\'agent que si vous les retenez.';
$string['haltocheck'] = 'À vérifier : {$a}';
$string['haltochecknone'] = 'Aucune publication à vérifier.';
$string['halaction_confirmed'] = 'Retenir';
$string['halaction_dismissed'] = 'Écarter';
$string['haldecision_confirmed'] = 'Publication retenue.';
$string['haldecision_dismissed'] = 'Publication écartée.';
$string['haloptions'] = 'Réglages pour cette campagne';
$string['halstartdate'] = 'Publications produites depuis le';
$string['halstartdate_help'] = 'Laissez vide pour la valeur par défaut : le 1er janvier, le nombre d\'années réglé dans l\'administration du site avant le début de la campagne.';
$string['halalwaysagents'] = 'Agents toujours contrôlés par auteur';
$string['halalwaysagents_help'] = 'Pour ces agents, la requête par auteur est faite à chaque synchronisation, même s\'ils ont déjà des publications dans la collection.';

// Connectors: source types and fields.
$string['sourcetype:c1'] = 'Emploi du temps';
$string['sourcetype:c1_help'] = 'Fichier « Extraction HP » : une ligne par séance ou par période. Une période est développée en une séance par semaine. Une ligne sans date lisible, sans durée exploitable ou sans heure dans le créneau n\'est pas retenue.';
$string['sourcetype:c2'] = 'Publications';
$string['sourcetype:c2_help'] = 'Publications tirées de l\'archive ouverte par le connecteur.';
$string['sourcefield:sessionid'] = 'Identifiant';
$string['sourcefieldalias:sessionid'] = 'identifiant|identifiant source|id';
$string['sourcefield:hpduration'] = 'Durée';
$string['sourcefieldalias:hpduration'] = 'duree';
$string['sourcefield:hpperiod'] = 'Du-Au sur la période';
$string['sourcefieldalias:hpperiod'] = 'du au sur la periode|du au|periode|date';
$string['sourcefield:slot'] = 'Place';
$string['sourcefieldalias:slot'] = 'place|creneau|horaire';
$string['sourcefield:public'] = 'Public';
$string['sourcefieldalias:public'] = 'public|publics|groupes';
$string['sourcefield:subject'] = 'Matière';
$string['sourcefieldalias:subject'] = 'matiere|matieres';
$string['sourcefield:teacher'] = 'Enseignant';
$string['sourcefieldalias:teacher'] = 'enseignant|enseignants|intervenant|intervenants';
$string['sourcefield:room'] = 'Salle / véhicule';
$string['sourcefieldalias:room'] = 'salle vehicule|salle|salles';
$string['sourcefield:memo'] = 'Mémo';
$string['sourcefieldalias:memo'] = 'memo|commentaire';
$string['sourcefield:halid'] = 'Identifiant HAL';
$string['sourcefield:doi'] = 'DOI';
$string['sourcefield:authors'] = 'Auteurs';
$string['sourcefield:journal'] = 'Revue';
$string['sourcefield:agentid'] = 'Identifiant de l\'agent';
$string['sourcefield:agentname'] = 'Agent';
$string['sourcefield:tocheck'] = 'À vérifier';

// Connectors: site settings, tasks, log actions, events, privacy.
$string['settings:connectors'] = 'Connecteurs';
$string['settings:connectors_desc'] = 'Adresses et comptes des services interrogés. Ce qui dépend de la campagne se règle dans l\'administration du module, page « Connecteurs ».';
$string['settings:hpurl'] = 'Emploi du temps : adresse du service web';
$string['settings:hpurl_desc'] = 'Adresse du service web d\'Hyperplanning de l\'établissement. Laissez vide pour n\'utiliser que le fichier d\'extraction.';
$string['settings:hpuser'] = 'Emploi du temps : compte technique';
$string['settings:hpuser_desc'] = 'Identifiant du compte technique du service web.';
$string['settings:hppassword'] = 'Emploi du temps : mot de passe';
$string['settings:hppassword_desc'] = 'Mot de passe du compte technique. Il n\'est jamais affiché ni journalisé par le module.';
$string['settings:halurl'] = 'Publications : adresse de l\'interface de recherche';
$string['settings:halurl_desc'] = 'Adresse de l\'interface de recherche de l\'archive ouverte, sans la collection.';
$string['settings:halcollection'] = 'Publications : collection de l\'établissement';
$string['settings:halcollection_desc'] = 'Code de la collection de l\'établissement dans l\'archive ouverte. Tant qu\'il est vide, le connecteur n\'est pas réglé.';
$string['settings:haldoctype'] = 'Publications : type de document';
$string['settings:haldoctype_desc'] = 'Type de document demandé à l\'archive. Vide : tous les types.';
$string['settings:halyearsback'] = 'Publications : années avant la campagne';
$string['settings:halyearsback_desc'] = 'Les publications sont demandées à partir du 1er janvier de l\'année de début de la campagne, moins ce nombre d\'années. La date peut être changée campagne par campagne.';
$string['task:synchyperplanning'] = 'Synchronisation de l\'emploi du temps';
$string['task:synchal'] = 'Synchronisation des publications';
$string['eventconnectorsynchronised'] = 'Connecteur synchronisé';
$string['action_connector_synchronised'] = 'Connecteur synchronisé';
$string['action_hprule_created'] = 'Règle de classement ajoutée';
$string['action_hprule_updated'] = 'Règle de classement modifiée';
$string['action_hprule_deleted'] = 'Règle de classement supprimée';
$string['action_hprule_enabled'] = 'Règle de classement activée';
$string['action_hprule_disabled'] = 'Règle de classement désactivée';
$string['action_hprule_moved'] = 'Règle de classement déplacée';
$string['action_hprules_loaded'] = 'Jeu de règles de classement chargé';
$string['action_hal_options_saved'] = 'Réglages des publications enregistrés';
$string['action_hal_publication_confirmed'] = 'Publication proposée retenue';
$string['action_hal_publication_dismissed'] = 'Publication proposée écartée';
$string['privacy:metadata:ose_hp_rule'] = 'Règles de classement de l\'emploi du temps.';
$string['privacy:metadata:ose_hp_rule:usermodified'] = 'Auteur de la dernière modification.';
$string['privacy:metadata:ose_hp_rule:timemodified'] = 'Date de la dernière modification.';
$string['privacy:metadata:hal'] = 'Pour chercher les publications d\'un agent, son nom est envoyé à l\'interface de recherche de l\'archive ouverte.';
$string['privacy:metadata:hal:fullname'] = 'Prénom et nom de l\'agent.';
$string['error:sourcenofile'] = 'Cette source est alimentée par un connecteur : elle ne se dépose pas ici.';
$string['batchcount_tocheck'] = 'Propositions à vérifier';

// Grille de saisie en ligne, réattribution des lignes.
$string['gridsavecheck'] = 'Enregistrer et vérifier';
$string['griddiscard'] = 'Abandonner le brouillon';
$string['griddiscarded'] = 'Brouillon abandonné : la grille reprend le dépôt en vigueur.';
$string['gridpageof'] = 'Page {$a->page} sur {$a->pages}';
$string['gridprevious'] = 'Page précédente';
$string['gridnext'] = 'Page suivante';
$string['gridchanged'] = 'Le dépôt a changé pendant votre saisie (nouveau dépôt, ou brouillon enregistré dans un autre onglet). Vos dernières modifications n\'ont pas été enregistrées : la grille montre l\'état actuel.';
$string['gridunmatched'] = 'Nom non reconnu : « {$a} ». Vérifiez l\'orthographe ou choisissez un nom proposé.';
$string['griddateplaceholder'] = 'JJ/MM/AAAA';
$string['gridcelllabel'] = '{$a->field}, ligne {$a->row}';
$string['griddeleterow'] = 'Supprimer la ligne {$a}';
$string['gridrowshort'] = 'N°';
$string['griddelete'] = 'Supprimer';
$string['griddraftfrom'] = 'Brouillon en cours, enregistré le {$a}. Rien n\'est déposé tant que vous n\'avez pas cliqué sur « Déposer ».';
$string['gridcurrentfrom'] = 'La grille reprend les {$a->count} ligne(s) du dépôt du {$a->date} ({$a->origin}).';
$string['gridissues'] = '{$a} ligne(s) ont des remarques, en rouge sous la ligne. Corrigez-les, ou déposez quand même : le gestionnaire verra les remarques.';
$string['depositeditgrid'] = 'Corriger ou compléter en ligne';
$string['linereassigned'] = 'Ligne réattribuée.';
$string['reassigntitle'] = 'Réattribuer des lignes';
$string['reassign_help'] = 'Pour un cours ou une séance attribué à la mauvaise personne : cherchez les lignes, cochez-les, choisissez à qui elles reviennent (une ou plusieurs personnes). La décision est gardée et réappliquée quand la source est déposée ou synchronisée de nouveau, tant que la ligne ne change pas.';
$string['reassignsearch'] = 'Rechercher';
$string['reassignwords'] = 'Mots recherchés';
$string['reassignsearch_placeholder'] = 'Intitulé, module, nom…';
$string['reassignperson'] = 'Personne';
$string['reassignfrom'] = 'Du';
$string['reassignto'] = 'Au';
$string['reassignfound'] = '{$a} ligne(s) trouvée(s).';
$string['reassignline'] = 'Ligne';
$string['reassignunmatched'] = 'non reconnu';
$string['reassignedbadge'] = 'Réattribuée';
$string['reassignchoice'] = 'Attribuer les lignes cochées';
$string['reassigntarget'] = 'À qui reviennent-elles ?';
$string['reassignreason'] = 'Motif';
$string['reassignkeepboth'] = 'Enseignement partagé : la ligne reste aussi à la personne d\'origine (co-intervention)';
$string['reassignsubmit'] = 'Réattribuer…';
$string['reassignselectline'] = 'Choisir la ligne : {$a}';
$string['reassigneveryone'] = 'Toutes les personnes';
$string['reassignnoagent'] = 'Nom non reconnu';
$string['reassignallsources'] = 'Toutes les sources';
$string['reassignnothing'] = 'Aucune ligne ne correspond à la recherche.';
$string['reassigndecisions'] = 'Décisions appliquées, ligne par ligne';
$string['reassignfromto'] = 'Changement';
$string['reassignfromtovalue'] = '{$a->from} → {$a->to}';
$string['reassignfromtoboth'] = '{$a->from} → {$a->from} et {$a->to}';
$string['reassignby'] = 'Par';
$string['reassignundo'] = 'Annuler';
$string['reassignundone'] = 'Réattribution annulée : la ligne revient à ce que dit la source.';
$string['reassigndone'] = '{$a->count} ligne(s) attribuée(s) à {$a->agent}.';
$string['reassignconfirm'] = 'Attribuer {$a->count} ligne(s) à {$a->agent} ? Elles ne compteront plus pour la personne d\'origine. À plusieurs, chacun les compte en co-intervention. Motif : {$a->reason}';
$string['reassignconfirmboth'] = 'Ajouter {$a->count} ligne(s) à {$a->agent}, en co-intervention avec la personne d\'origine ? Motif : {$a->reason}';
$string['error:reassignnone'] = 'Cochez au moins une ligne.';
$string['error:reassignnoagent'] = 'Choisissez au moins une personne à qui les lignes reviennent.';
$string['action_lines_reassigned'] = 'Lignes réattribuées';
$string['action_line_reassign_undone'] = 'Réattribution annulée';
$string['privacy:metadata:ose_line_reassign'] = 'Réattributions de lignes de source.';
$string['privacy:metadata:ose_line_reassign:fromagentid'] = 'Agent à qui la ligne était attribuée.';
$string['privacy:metadata:ose_line_reassign:toagentid'] = 'Agent à qui la ligne revient.';
$string['privacy:metadata:ose_line_reassign:rawname'] = 'Nom tel qu\'écrit dans la source.';
$string['privacy:metadata:ose_line_reassign:summary'] = 'Résumé de la ligne.';
$string['privacy:metadata:ose_line_reassign:reason'] = 'Motif de la réattribution.';
$string['privacy:metadata:ose_line_reassign:usermodified'] = 'Auteur de la réattribution.';

// Aides à la saisie et propositions de réattribution.
$string['gridsuggestions'] = '{$a} suggestion(s)';
$string['gridnosuggestion'] = 'Aucune suggestion';
$string['reassignpersonsearch'] = 'Chercher une personne';
$string['reassigntarget_help'] = 'Tapez un nom pour filtrer. Plusieurs personnes : la ligne compte en co-intervention pour chacune.';
$string['reassignselected'] = '{$a} ligne(s) cochée(s)';
$string['reassignscope'] = 'Lignes concernées';
$string['reassignscopechecked'] = 'Les lignes cochées sur cette page';
$string['reassignscopeall'] = 'Toutes les lignes trouvées ({$a}), sur toutes les pages';
$string['error:reassigntoomany'] = 'Trop de lignes trouvées : affinez la recherche (au plus {$a} lignes à la fois).';
$string['reassignnochange'] = 'Rien à changer : les lignes choisies sont déjà attribuées ainsi, ou ne vous concernent pas.';
$string['reassignproposed'] = 'Proposition envoyée pour {$a->count} ligne(s) ({$a->agent}). Les collègues concernés vont la confirmer ; rien ne change d\'ici là.';
$string['reassignproposedarbitration'] = 'Proposition envoyée pour {$a->count} ligne(s) ({$a->agent}). Un collègue concerné n\'a pas de compte : le gestionnaire des sources tranchera.';
$string['reassignconfirmproposal'] = 'C\'est une proposition : les collègues concernés reçoivent un message pour la confirmer ou la contester. En cas de désaccord, le gestionnaire des sources arbitre.';
$string['reassignproposal_help'] = 'Vous voyez vos lignes et les lignes dont le nom n\'est pas reconnu. Pour retrouver un cours attribué à un collègue, cherchez des mots précis (au moins trois caractères) : intitulé, module…';
$string['reassignproposals'] = 'Propositions';
$string['reassignproposal'] = 'Proposition de réattribution';
$string['reassignproposer'] = 'Proposée par';
$string['reassigntargets'] = 'Revient à';
$string['reassignlines'] = 'Lignes';
$string['reassignshared'] = 'partagé';
$string['reassignstate_pending'] = 'En attente des collègues';
$string['reassignstate_arbitration'] = 'À arbitrer';
$string['reassignstate_accepted'] = 'Appliquée';
$string['reassignstate_refused'] = 'Refusée';
$string['reassignstate_cancelled'] = 'Retirée';
$string['reassignstate_pending_help'] = 'Les collègues concernés n\'ont pas tous répondu. Rien ne change d\'ici là.';
$string['reassignstate_arbitration_help'] = 'Contestée, ou un collègue concerné n\'a pas de compte : le gestionnaire des sources tranche.';
$string['reassignstate_accepted_help'] = 'Les lignes comptent désormais pour les personnes désignées.';
$string['reassignstate_refused_help'] = 'Le gestionnaire des sources a refusé : les lignes restent comme la source les donne.';
$string['reassignstate_cancelled_help'] = 'Retirée par son auteur.';
$string['reassignanswer'] = 'Répondre';
$string['reassignwaiting'] = '{$a} proposition(s) de réattribution attendent votre réponse.';
$string['reassigntoarbitrate'] = '{$a} proposition(s) contestée(s) à arbitrer.';
$string['reassignseeproposals'] = 'Voir les propositions';
$string['reassignbacktolist'] = '← Retour aux réattributions';
$string['reassignarbitercomment'] = 'Décision du gestionnaire';
$string['reassignfromnow'] = 'Attribuée par la source à';
$string['reassignnolines'] = 'Les lignes ont depuis été remplacées par une autre décision.';
$string['reassignasks'] = 'Réponses des collègues concernés';
$string['reassigncolleague'] = 'Collègue';
$string['reassignanswerlabel'] = 'Réponse';
$string['reassigncomment'] = 'Commentaire';
$string['reassignanswer_waiting'] = 'En attente';
$string['reassignanswer_yes'] = 'Confirmé';
$string['reassignanswer_no'] = 'Contesté';
$string['reassignanswer_noaccount'] = 'Sans compte';
$string['reassignyouranswer'] = 'Votre réponse';
$string['reassignyouranswer_help'] = 'Confirmez si la proposition est juste. Si vous la contestez, dites pourquoi : le gestionnaire des sources tranchera.';
$string['reassignagree'] = 'Je confirme';
$string['reassigncontest'] = 'Je conteste';
$string['reassignarbitrate'] = 'Arbitrage';
$string['reassignarbitrate_help'] = 'Votre décision s\'applique tout de suite, même si des collègues n\'ont pas répondu. Le commentaire est transmis aux personnes concernées ; il est obligatoire pour un refus.';
$string['reassignaccept'] = 'Appliquer';
$string['reassignrefuse'] = 'Refuser';
$string['reassigncancel'] = 'Retirer la proposition';
$string['reassigncancel_help'] = 'Tant qu\'elle n\'est pas tranchée, vous pouvez retirer votre proposition.';
$string['reassignanswered'] = 'Merci, votre confirmation est enregistrée.';
$string['reassigncontested'] = 'Contestation enregistrée : le gestionnaire des sources va arbitrer.';
$string['reassignarbitrated'] = 'Décision enregistrée et transmise aux personnes concernées.';
$string['reassigncancelled'] = 'Proposition retirée.';
$string['error:commentrequired'] = 'Dites pourquoi dans le commentaire.';
$string['error:reassignnotpending'] = 'Cette proposition n\'attend plus de réponse.';
$string['reassignteacher'] = 'Un cours mal attribué ?';
$string['reassignteacher_help'] = 'Si un cours qui est le vôtre est attribué à un collègue, ou l\'inverse, proposez la correction : le collègue concerné la confirme, le gestionnaire arbitre en cas de désaccord. Un enseignement fait à plusieurs se déclare aussi ainsi.';
$string['reassignteacherbutton'] = 'Proposer une correction';
$string['reassignanswerrequests'] = 'Répondre aux demandes';
$string['reassignmsg_ask_subject'] = 'Confirmez une réattribution de cours';
$string['reassignmsg_ask_body'] = '{$a->proposer} propose d\'attribuer {$a->count} ligne(s) à {$a->targets} ({$a->campaign}).
Motif : {$a->reason}

Vous êtes concerné : confirmez ou contestez la proposition sur cette page :
{$a->url}';
$string['reassignmsg_arbitration_subject'] = 'Réattribution à arbitrer';
$string['reassignmsg_arbitration_body'] = 'La proposition de {$a->proposer} d\'attribuer {$a->count} ligne(s) à {$a->targets} ({$a->campaign}) est contestée, ou un collègue concerné n\'a pas de compte.
Motif : {$a->reason}

Lisez les réponses et tranchez :
{$a->url}';
$string['reassignmsg_contested_subject'] = 'Votre proposition de réattribution est contestée';
$string['reassignmsg_contested_body'] = 'Votre proposition d\'attribuer {$a->count} ligne(s) à {$a->targets} ({$a->campaign}) est contestée par un collègue, ou un collègue concerné n\'a pas de compte. Le gestionnaire des sources va trancher.

{$a->url}';
$string['reassignmsg_accepted_subject'] = 'Réattribution appliquée';
$string['reassignmsg_accepted_body'] = 'La proposition d\'attribuer {$a->count} ligne(s) à {$a->targets} ({$a->campaign}) est appliquée.
{$a->comment}

{$a->url}';
$string['reassignmsg_refused_subject'] = 'Réattribution refusée';
$string['reassignmsg_refused_body'] = 'Le gestionnaire des sources a refusé la proposition d\'attribuer {$a->count} ligne(s) à {$a->targets} ({$a->campaign}).
{$a->comment}

{$a->url}';
$string['reassignmsg_applied_subject'] = 'Des lignes de vos sources ont été réattribuées';
$string['reassignmsg_applied_body'] = '{$a->proposer} a attribué {$a->count} ligne(s) à {$a->targets} ({$a->campaign}).
Motif : {$a->reason}

{$a->url}';
$string['messageprovider:reassignrequest'] = 'Réattribution de cours : demandes de confirmation et décisions';
$string['messageprovider:reassignarbitration'] = 'Réattribution de cours : propositions à arbitrer';
$string['action_reassign_proposed'] = 'Réattribution proposée';
$string['action_reassign_confirmed'] = 'Réattribution confirmée par un collègue';
$string['action_reassign_contested'] = 'Réattribution contestée';
$string['action_reassign_arbitrated'] = 'Réattribution arbitrée';
$string['action_reassign_cancelled'] = 'Réattribution retirée';
$string['privacy:metadata:ose_reassign_proposal'] = 'Propositions de réattribution de lignes.';
$string['privacy:metadata:ose_reassign_proposal:proposerid'] = 'Auteur de la proposition.';
$string['privacy:metadata:ose_reassign_proposal:arbiterid'] = 'Gestionnaire qui a tranché.';
$string['privacy:metadata:ose_reassign_proposal:arbitercomment'] = 'Commentaire du gestionnaire.';
$string['privacy:metadata:ose_reassign_proposal:reason'] = 'Motif de la proposition.';
$string['privacy:metadata:ose_reassign_ask'] = 'Demandes de confirmation aux collègues concernés.';
$string['privacy:metadata:ose_reassign_ask:userid'] = 'Collègue consulté.';
$string['privacy:metadata:ose_reassign_ask:answer'] = 'Sa réponse.';
$string['privacy:metadata:ose_reassign_ask:comment'] = 'Son commentaire.';
$string['privacy:metadata:ose_reassign_ask:timeanswered'] = 'Date de la réponse.';
$string['privacy:path:reassignments'] = 'Réattributions';

// Préremplissage et publication des initiales.
$string['task:generateprefill'] = 'Génération du préremplissage';
$string['eventprefillgenerated'] = 'Préremplissage généré';
$string['eventprefillproposaldecided'] = 'Proposition d\'arbitrage décidée';
$string['eventinitialpublished'] = 'Initiales publiées';
$string['eventcomplementadded'] = 'Complément ajouté à une déclaration';
$string['messageprovider:declarationnotice'] = 'Déclaration : publication de votre déclaration préremplie et lignes ajoutées par l\'établissement';
$string['prefill:previouscomment'] = 'Reprise de l\'année précédente';
$string['prefill:arbitrated'] = 'Arbitrage du validateur : {$a}';
$string['prefill:p1:summary'] = 'Congé du {$a->start} au {$a->end} ({$a->days} jours) : cours planifiés sur la période {$a->planned} eqTD ; forfait hebdomadaire {$a->weekly} eqTD.';
$string['prefill:p2:summary'] = 'Surcharge RH, service {$a->service} : {$a->hours} h contre {$a->mean} h en moyenne, soit {$a->excess} h d\'écart (repère {$a->benchmark} eqTD).';
$string['prefill:p3:summary'] = '{$a->count} séance(s) « {$a->from} » sur la période d\'été ({$a->hours} h) à passer en « {$a->to} ».';
$string['prefill:p4:summary'] = '{$a->count} séance(s) non décomptée(s) signalée(s) ({$a->signals}) à ajouter aux cours.';
$string['prefill:p5:summary'] = 'Activité de {$a->total} eqTD de cours, sous le seuil de {$a->threshold} : exclure l\'agent de la campagne ?';
$string['prefillcontrol:unmatched'] = 'Noms non rapprochés';
$string['prefillcontrol:nodept'] = 'Agents sans département';
$string['prefillcontrol:noemail'] = 'Agents sans courriel ou sans compte';
$string['prefillcontrol:nostatus'] = 'Agents sans statut';
$string['prefillcontrol:lowactivity'] = 'Agents à faible activité non arbitrés';
$string['prefillcontrol:proposals'] = 'Autres propositions d\'arbitrage en attente';
$string['prefillcontrol:multiple'] = 'Séances à plusieurs enseignants';
$string['prefillcontrol:overlap'] = 'Séances qui se chevauchent';
$string['prefillcontrol:outofperiod'] = 'Lignes hors période';
$string['prefillcontrol:nomeeting'] = 'Membres de groupe de travail sans réunion attribuée';
$string['prefillcontrol:nopublication'] = 'Enseignants-chercheurs sans publication';
$string['error:prefillstate'] = 'Le préremplissage se génère quand la campagne est en contrôle ou en déclaration.';
$string['error:prefillbusy'] = 'La génération du préremplissage est déjà en cours.';
$string['error:publishstate'] = 'La publication se fait quand la campagne est en contrôle ou en déclaration.';
$string['error:publishnorun'] = 'Le préremplissage n\'est pas encore généré, ou une génération est en cours.';
$string['error:publishnoagent'] = 'Aucun agent à publier dans ce périmètre : tous sont déjà publiés ou exclus.';
$string['error:publishblocked'] = 'Contrôle bloquant non levé : {$a}.';
$string['error:publishrecipients'] = '{$a} agent(s) ne peuvent pas recevoir le courriel (sans courriel ou sans compte).';
$string['error:publishrefused'] = 'Publication refusée : {$a}';
$string['mailtype_published'] = 'Déclaration préremplie publiée (agent)';
$string['mailtype_publishedcopy'] = 'Déclaration préremplie publiée (copie aux responsables)';
$string['mailtype_complement'] = 'Lignes ajoutées par l\'établissement';
$string['mailplaceholder_agent'] = 'agent dont la déclaration est publiée';
$string['mailplaceholder_count'] = 'nombre de lignes publiées ou ajoutées';
$string['mail:published:subject'] = '{campaign} : votre déclaration préremplie est à vérifier avant le {duedate}';
$string['mail:published:body'] = 'Bonjour {firstname},

Votre déclaration de services pour {campaign} est préremplie ({count} lignes) à partir des sources de l\'établissement. Elle est à vérifier et à compléter avant le {duedate} :
{url}

À savoir :
- la synthèse n\'est pas modifiable : elle se recalcule à partir de vos lignes ;
- seules les rubriques sont à vérifier et à compléter ;
- les formations, expertises et publications n\'ouvrent pas droit à des OSE ;
- un dépôt dans les délais conditionne le paiement des heures complémentaires.

Cordialement';
$string['mail:publishedcopy:subject'] = '{campaign} : déclaration préremplie de {agent} publiée';
$string['mail:publishedcopy:body'] = 'Bonjour {firstname},

Pour information, la déclaration préremplie de {agent} ({count} lignes) vient d\'être publiée pour {campaign}. Elle est à vérifier et à compléter avant le {duedate}.
{url}

Cordialement';
$string['mail:complement:subject'] = '{campaign} : {count} ligne(s) ajoutée(s) à votre déclaration';
$string['mail:complement:body'] = 'Bonjour {firstname},

L\'établissement a ajouté {count} ligne(s) à votre déclaration pour {campaign}, à la suite d\'un complément de source. Vos propres modifications sont conservées. Merci de vérifier ces lignes avant le {duedate} :
{url}

Cordialement';

// Écrans du préremplissage.
$string['prefill'] = 'Préremplissage';
$string['prefillof'] = 'Contrôle du préremplissage {$a}';
$string['prefill_help'] = 'Générez le préremplissage à partir des lots acceptés, levez les contrôles bloquants, arbitrez les propositions, puis publiez les déclarations : d\'abord à un agent pour essai, puis à un département ou à tous.';
$string['prefillgeneration'] = 'Génération';
$string['prefillnorun'] = 'Le préremplissage n\'a pas encore été généré.';
$string['prefillrun_queued'] = 'En attente';
$string['prefillrun_running'] = 'En cours';
$string['prefillrun_done'] = 'Terminée';
$string['prefillrun_failed'] = 'En échec';
$string['prefillrundetail_queued'] = 'La génération démarrera à la prochaine exécution des tâches.';
$string['prefillrundetail_running'] = 'Étape {$a->stage} sur {$a->stages}.';
$string['prefillrundetail_done'] = 'Le {$a->date} : {$a->lines} ligne(s).';
$string['prefillrundetail_failed'] = 'Étape {$a->stage} sur {$a->stages} : {$a->message}. Relancée, la génération reprendra où elle s\'est arrêtée.';
$string['prefillgenerate'] = 'Générer le préremplissage';
$string['prefillresume'] = 'Reprendre la génération';
$string['prefillqueued'] = 'Génération lancée : elle se poursuit en arrière-plan.';
$string['prefillcontrols'] = 'Contrôles avant publication';
$string['prefillcontrol'] = 'Contrôle';
$string['prefillcases'] = 'Cas';
$string['prefillstatus_blocking'] = 'Bloquant';
$string['prefillstatus_warning'] = 'À regarder';
$string['prefillstatus_none'] = 'Sans objet';
$string['prefillpublication'] = 'Publication';
$string['prefillpublishedcount'] = '{$a->published} agent(s) publié(s) sur {$a->agents}.';
$string['prefillblocked'] = 'La publication attend que ces contrôles bloquants soient levés :';
$string['prefillpublish'] = 'Publier';
$string['prefillproposals'] = 'Propositions d\'arbitrage';
$string['prefillproposalsof'] = 'Propositions d\'arbitrage {$a}';
$string['prefillproposals_help'] = 'Aucune règle particulière n\'est appliquée sans vous : cochez les propositions, puis acceptez-les ou écartez-les. Chaque décision demande un motif ; une proposition acceptée crée ou modifie les lignes avec la mention « arbitrage du validateur ».';
$string['prefillproposalsall'] = 'Toutes les propositions';
$string['prefillkind'] = 'Règle';
$string['prefillkind_p1'] = 'P1 · Congé';
$string['prefillkind_p2'] = 'P2 · Surcharge RH';
$string['prefillkind_p3'] = 'P3 · TC d\'été';
$string['prefillkind_p4'] = 'P4 · Séances signalées';
$string['prefillkind_p5'] = 'P5 · Faible activité';
$string['prefillproposal'] = 'Proposition';
$string['prefilllines'] = 'Lignes';
$string['prefilldecision'] = 'Décision';
$string['prefillproposalstate_pending'] = 'En attente';
$string['prefillproposalstate_accepted'] = 'Acceptée';
$string['prefillproposalstate_dismissed'] = 'Écartée';
$string['prefillselect'] = 'Choisir la proposition de {$a}';
$string['prefillalreadypublished'] = 'Déclaration déjà publiée';
$string['prefillaccept'] = 'Accepter la sélection';
$string['prefilldismiss'] = 'Écarter la sélection';
$string['prefillnoproposal'] = 'Aucune proposition.';
$string['prefillnoselection'] = 'Cochez au moins une proposition en attente.';
$string['prefillconfirm_accept'] = 'Accepter les propositions';
$string['prefillconfirm_dismiss'] = 'Écarter les propositions';
$string['prefillconfirmcount'] = '{$a->proposals} proposition(s), {$a->agents} agent(s), {$a->lines} ligne(s) concernée(s).';
$string['prefillvalue_p1'] = 'eqTD de congé retenu';
$string['prefillvalue_p2'] = 'Heures de surcharge reconnues';
$string['prefillvalue_help'] = 'Laissez vide pour retenir la valeur proposée.';
$string['error:prefillvalue'] = 'La valeur saisie n\'est pas un nombre.';
$string['prefilldecided_accept'] = '{$a} proposition(s) acceptée(s).';
$string['prefilldecided_dismiss'] = '{$a} proposition(s) écartée(s).';
$string['prefillsummary'] = 'Synthèse par agent';
$string['prefilltotal'] = 'Total eqTD';
$string['prefillprevious'] = 'Validé l\'an dernier';
$string['prefilldiff'] = 'Écart';
$string['prefillcell'] = '{$a->count} ligne(s) · {$a->eqtd}';
$string['prefillback'] = 'Retour au contrôle du préremplissage';
$string['prefillnocase'] = 'Aucun cas.';
$string['prefillcontrol:unmatched_help'] = 'Noms lus dans les lots acceptés et reconnus pour aucun agent : leurs lignes ne sont pas préremplies. Rapprochez-les ou écartez-les dans le rapprochement des noms, puis relancez la génération.';
$string['prefillcontrol:nodept_help'] = 'Agents inclus sans département : leurs responsables ne recevraient pas la copie du courriel.';
$string['prefillcontrol:noemail_help'] = 'Agents inclus sans compte, avec un compte suspendu, ou sans adresse : ils ne recevraient pas le courriel de publication.';
$string['prefillcontrol:nostatus_help'] = 'Agents dont le statut est vide ou absent de la liste des statuts : leur obligation de service ne se calcule pas.';
$string['prefillcontrol:lowactivity_help'] = 'Agents dont les cours préremplis restent sous le seuil de faible activité, sans décision du validateur.';
$string['prefillcontrol:proposals_help'] = 'Propositions P1 à P4 qui attendent une décision.';
$string['prefillcontrol:multiple_help'] = 'Séances inscrites à plusieurs enseignants : chacun la retrouve « à confirmer ».';
$string['prefillcontrol:overlap_help'] = 'Séances d\'un même agent sur le même créneau.';
$string['prefillcontrol:outofperiod_help'] = 'Lignes datées hors de la période de la campagne.';
$string['prefillcontrol:nomeeting_help'] = 'Membres d\'un groupe de travail pour lesquels aucune réunion de ce groupe n\'est attribuée.';
$string['prefillcontrol:nopublication_help'] = 'Agents dont le statut appelle un contrôle des publications et qui n\'en ont aucune.';
$string['prefillcolumn_name'] = 'Nom lu';
$string['prefillcolumn_source'] = 'Source';
$string['prefillcolumn_lines'] = 'Lignes';
$string['prefillcolumn_agent'] = 'Agent';
$string['prefillcolumn_status'] = 'Statut';
$string['prefillcolumn_email'] = 'Courriel';
$string['prefillcolumn_kind'] = 'Règle';
$string['prefillcolumn_summary'] = 'Proposition';
$string['prefillcolumn_ref'] = 'Identifiant';
$string['prefillcolumn_rubric'] = 'Rubrique';
$string['prefillcolumn_line'] = 'Ligne';
$string['prefillpublishof'] = 'Publication des initiales {$a}';
$string['prefillpublish_help'] = 'La publication fige l\'initiale de chaque agent, crée sa déclaration de travail et lui envoie le courriel, avec copie aux responsables de son département. Un agent n\'est jamais publié deux fois. Commencez par un agent, par exemple un compte de test.';
$string['prefillscope_agent'] = 'Un agent';
$string['prefillscope_dept'] = 'Un département';
$string['prefillscope_all'] = 'Tous les agents restant à publier ({$a})';
$string['prefillscopeis_agent'] = 'Périmètre : l\'agent {$a}.';
$string['prefillscopeis_dept'] = 'Périmètre : le département {$a}.';
$string['prefillscopeis_all'] = 'Périmètre : tous les agents restant à publier.';
$string['prefillpublishcount'] = '{$a->agents} agent(s), {$a->lines} ligne(s).';
$string['prefillpublishrefused'] = 'La publication n\'est pas possible :';
$string['prefillmailpreview'] = 'Courriel tel qu\'il partira (exemple : {$a})';
$string['prefillpublishconfirm'] = 'Publier la déclaration de {$a} agent(s) et envoyer les courriels ? L\'initiale publiée ne pourra plus être modifiée.';
$string['prefillpublished'] = '{$a->published} déclaration(s) publiée(s) ; {$a->skipped} déjà en cours de publication.';
$string['prefillagentof'] = 'Préremplissage de {$a}';
$string['prefillagentpublished'] = 'Déclaration publiée le {$a->date} ({$a->lines} lignes) ; {$a->added} ligne(s) ajoutée(s) par l\'établissement depuis.';
$string['prefillagentexcluded'] = 'Agent exclu de la campagne : {$a}';
$string['prefillagentnoline'] = 'Aucune ligne préremplie pour cet agent.';
$string['prefillref'] = 'Identifiant';
$string['prefilleqtd'] = 'eqTD';
$string['prefillflags'] = 'Signalements';
$string['prefillflag_multiple'] = 'Plusieurs enseignants';
$string['prefillflag_outofperiod'] = 'Hors période';
$string['prefillflag_overlap'] = 'Chevauchement';
$string['prefillflag_nomeeting'] = 'Sans réunion';
$string['prefillflag_previous'] = 'Reprise';
$string['prefillflag_arbitrated'] = 'Arbitrage du validateur';
$string['mydeclarationpublished'] = 'Votre déclaration préremplie a été publiée le {$a->date} ({$a->lines} lignes).';
$string['mydeclarationadded'] = '{$a} ligne(s) ont été ajoutées depuis par l\'établissement.';
$string['privacy:path:declaration'] = 'Déclaration';
$string['privacy:metadata:ose_prefill_run'] = 'Générations du préremplissage.';
$string['privacy:metadata:ose_prefill_run:userid'] = 'Personne qui a lancé la génération.';
$string['privacy:metadata:ose_prefill_run:timecreated'] = 'Date du lancement.';
$string['privacy:metadata:ose_prefill_line'] = 'Lignes préremplies avant publication.';
$string['privacy:metadata:ose_prefill_line:agentid'] = 'Agent concerné.';
$string['privacy:metadata:ose_prefill_line:data'] = 'Valeurs de la ligne.';
$string['privacy:metadata:ose_prefill_line:eqtd'] = 'eqTD calculé.';
$string['privacy:metadata:ose_prefill_proposal'] = 'Propositions d\'arbitrage du validateur.';
$string['privacy:metadata:ose_prefill_proposal:agentid'] = 'Agent concerné.';
$string['privacy:metadata:ose_prefill_proposal:data'] = 'Repères de la proposition.';
$string['privacy:metadata:ose_prefill_proposal:reason'] = 'Motif de la décision.';
$string['privacy:metadata:ose_prefill_proposal:decidedby'] = 'Validateur qui a décidé.';
$string['privacy:metadata:ose_publication'] = 'Publications des déclarations préremplies.';
$string['privacy:metadata:ose_publication:agentid'] = 'Agent publié.';
$string['privacy:metadata:ose_publication:userid'] = 'Personne qui a publié.';
$string['privacy:metadata:ose_publication:timepublished'] = 'Date de la publication.';
$string['privacy:metadata:ose_line_initial'] = 'Instantané initial publié de la déclaration.';
$string['privacy:metadata:ose_line_initial:agentid'] = 'Agent concerné.';
$string['privacy:metadata:ose_line_initial:data'] = 'Valeurs initiales de la ligne.';
$string['privacy:metadata:ose_line_initial:eqtd'] = 'eqTD initial.';
$string['privacy:metadata:ose_line'] = 'Déclaration de travail de l\'agent.';
$string['privacy:metadata:ose_line:agentid'] = 'Agent concerné.';
$string['privacy:metadata:ose_line:data'] = 'Valeurs déclarées.';
$string['privacy:metadata:ose_line:eqtd'] = 'eqTD calculé.';
$string['privacy:metadata:ose_line:usermodified'] = 'Dernière personne à avoir modifié la ligne.';

// Déclaration des agents.
$string['declarationsummary'] = 'Synthèse';
$string['declarationof'] = 'Déclaration de {$a}';
$string['declarationopen'] = 'Ouvrir ma déclaration';
$string['declarationnosheet'] = 'Vous n\'avez pas de fiche d\'agent dans cette campagne : aucune déclaration ne vous est demandée.';
$string['declarationnotpublished'] = 'Votre déclaration n\'est pas encore publiée. Vous serez prévenu par courriel dès qu\'elle le sera.';
$string['declarationnotpublishedreader'] = 'Cette déclaration n\'est pas encore publiée.';
$string['declarationdueon'] = 'Échéance : {$a}.';
$string['declarationsubmittedon'] = 'Soumise le {$a}.';
$string['declarationconfidential'] = 'Les rubriques sans OSE (formations, expertises, publications) ne sont pas montrées aux responsables de département.';
$string['declarationforecastonly'] = 'L\'année est fermée : seules les colonnes du prévisionnel et le commentaire restent modifiables.';
$string['declarationstate'] = 'État de la déclaration';
$string['declarationview'] = 'Voir la déclaration';
$string['declarations'] = 'Déclarations';
$string['declarationsof'] = 'Déclarations {$a}';
$string['declarationsnone'] = 'Aucune déclaration ne répond à ces critères.';
$string['declarationtreat'] = 'Traiter sur la base de l\'initiale';
$string['declarationtreatconfirm'] = 'La déclaration de {$a} n\'a pas été déposée. Elle passera en vérification telle qu\'elle est, sur la base de la déclaration initiale. Continuer ?';
$string['declarationtreated'] = 'La déclaration de {$a} est traitée sur la base de l\'initiale.';
$string['declarationreminderdays'] = 'Rappels de la déclaration (jours avant l\'échéance)';
$string['declarationreminderdays_desc'] = 'Jours avant l\'échéance où les agents qui n\'ont pas soumis leur déclaration reçoivent un rappel, séparés par des virgules. Au dernier rappel, les responsables de département en reçoivent une copie.';
$string['declstate_unpublished'] = 'Non publiée';
$string['declstate_tocomplete'] = 'À compléter';
$string['declstate_submitted'] = 'Soumise';
$string['declstate_inreview'] = 'En vérification';
$string['declstate_awaiting'] = 'En attente de confirmation';
$string['declstate_validated'] = 'Validée';
$string['declstate_reopened'] = 'Rouverte';
$string['declstate_notsubmitted'] = 'Non déposée';
$string['declstatehelp_unpublished'] = 'Votre déclaration n\'est pas encore publiée.';
$string['declstatehelp_tocomplete'] = 'Vérifiez chaque rubrique, confirmez ou corrigez les lignes, ajoutez ce qui manque, puis soumettez votre déclaration.';
$string['declstatehelp_submitted'] = 'Votre déclaration est soumise. Vous pouvez la rappeler pour la modifier tant que l\'échéance n\'est pas passée.';
$string['declstatehelp_inreview'] = 'L\'établissement vérifie votre déclaration.';
$string['declstatehelp_awaiting'] = 'L\'établissement attend votre confirmation sur des points de votre déclaration.';
$string['declstatehelp_validated'] = 'Votre déclaration est validée.';
$string['declstatehelp_reopened'] = 'Votre déclaration a été rouverte : corrigez-la puis soumettez-la de nouveau avant l\'échéance.';
$string['declstatehelp_notsubmitted'] = 'Votre déclaration n\'a pas été déposée à temps. Le gestionnaire la traitera sur la base de l\'initiale, ou la rouvrira.';
$string['declstatehelp_forecast'] = 'L\'année est fermée ; le prévisionnel de l\'an prochain reste à compléter.';
$string['declstatehelp_closed'] = 'Le dépôt des déclarations est fermé : seule une réouverture par le gestionnaire permet de la modifier.';
$string['declstatereader_unpublished'] = 'Déclaration pas encore publiée.';
$string['declstatereader_tocomplete'] = 'L\'agent complète sa déclaration.';
$string['declstatereader_submitted'] = 'L\'agent a soumis sa déclaration.';
$string['declstatereader_inreview'] = 'Déclaration en vérification.';
$string['declstatereader_awaiting'] = 'En attente de la confirmation de l\'agent.';
$string['declstatereader_validated'] = 'Déclaration validée.';
$string['declstatereader_reopened'] = 'Déclaration rouverte à l\'agent.';
$string['declstatereader_notsubmitted'] = 'Déclaration non déposée à l\'échéance.';
$string['declstatereader_forecast'] = 'L\'agent complète son prévisionnel.';
$string['declstatereader_closed'] = 'Déclaration non soumise ; le dépôt est fermé.';
$string['todo'] = 'Reste à faire :';
$string['todo_toconfirm'] = '{$a} ligne(s) à confirmer';
$string['todo_incomplete'] = '{$a} ligne(s) incomplète(s)';
$string['todo_all_title'] = 'Lignes à confirmer ou incomplètes';
$string['todo_toconfirm_title'] = 'Lignes à confirmer';
$string['todo_incomplete_title'] = 'Lignes incomplètes';
$string['todonone'] = 'Plus rien à confirmer ni à compléter.';
$string['tabtoconfirm'] = '{$a} à confirmer';
$string['summaryidentity'] = 'Situation';
$string['summaryindicators'] = 'Indicateurs';
$string['summaryindicator'] = 'Indicateur';
$string['summaryrealised'] = 'Année en cours';
$string['summaryforecast'] = 'Prévisionnel de l\'an prochain';
$string['summarycontext'] = 'Contexte';
$string['summarytoconfirm'] = 'À confirmer (eqTD)';
$string['summarytotal'] = 'Total (hors rubriques sans OSE)';
$string['summarynoline'] = 'Aucune ligne.';
$string['rubric'] = 'Rubrique';
$string['rubricnoose'] = 'Rappel : les activités de cette rubrique sont à déclarer mais n\'ouvrent pas droit à des OSE et ne comptent pas dans le service.';
$string['eqtd'] = 'eqTD';

// Grille de la déclaration.
$string['save'] = 'Enregistrer';
$string['lineref'] = 'Identifiant';
$string['linestate'] = 'État';
$string['linedetails'] = 'Détail';
$string['gridsearch'] = 'Identifiant ou valeur';
$string['gridfilter_all'] = 'Toutes les lignes';
$string['gridfilter_toconfirm'] = 'À confirmer';
$string['gridfilter_incomplete'] = 'Incomplètes';
$string['gridfilter_changed'] = 'Modifiées';
$string['gridfilter_added'] = 'Ajoutées par l\'agent';
$string['gridcount'] = '{$a->shown} ligne(s) affichée(s) sur {$a->total} retenue(s) ({$a->all} dans la rubrique). L\'enregistrement porte sur la page affichée.';
$string['gridempty'] = 'Aucune ligne dans cette rubrique.';
$string['gridnomatch'] = 'Aucune ligne ne répond à ces critères.';
$string['gridnotinlist'] = '{$a} (hors liste)';
$string['gridsaved'] = '{$a} ligne(s) enregistrée(s).';
$string['gridsavefailed'] = '{$a->saved} ligne(s) enregistrée(s), {$a->failed} refusée(s) : les valeurs refusées sont restées dans la grille, avec la raison du refus.';
$string['gridsaving'] = 'Enregistrement en cours…';
$string['gridsavedline'] = 'Ligne {$a} enregistrée.';
$string['gridfailedline'] = 'Ligne {$a->ref} non enregistrée : {$a->reason}';
$string['linestatus_toconfirm'] = 'À confirmer';
$string['linestatus_incomplete'] = 'Incomplète';
$string['lineorigin_agent'] = 'Ajoutée par l\'agent';
$string['lineorigin_establishment'] = 'Ajoutée par l\'établissement';
$string['lineorigin_prefill'] = 'Préremplie';
$string['linechanged'] = 'Modifiée';
$string['lineeqtdentered'] = 'eqTD saisi, soumis à validation';
$string['linemissingfield'] = '« {$a} » est à renseigner.';
$string['linenotinlist'] = '« {$a->value} » n\'est pas une valeur admise pour « {$a->field} ».';
$string['linenotcalculable'] = 'L\'eqTD ne peut pas être calculé : {$a}';

// Ligne de la déclaration.
$string['linetitle'] = 'Ligne {$a->ref} · {$a->rubric}';
$string['linefield'] = 'Champ';
$string['lineinitial'] = 'Valeur initiale';
$string['linedeclared'] = 'Valeur déclarée';
$string['linetrace'] = 'Calcul de l\'eqTD';
$string['linenotrace'] = 'Cette rubrique n\'a pas de calcul d\'eqTD.';
$string['lineedit'] = 'Modifier la ligne';
$string['linesave'] = 'Enregistrer la ligne';
$string['linesaved'] = 'Ligne {$a} enregistrée.';
$string['linehistory'] = 'Historique';
$string['linehistoryaction'] = 'Action';
$string['linehistorychanges'] = 'Changements';
$string['linehistorychange'] = '{$a->field} : « {$a->old} » → « {$a->new} »';
$string['linehistory_add'] = 'Ajout';
$string['linehistory_update'] = 'Modification';
$string['linehistory_delete'] = 'Suppression';
$string['linedateformat'] = 'Date au format AAAA-MM-JJ ou JJ/MM/AAAA.';
$string['linecommenthelp'] = 'Le commentaire est obligatoire dès qu\'une valeur préremplie est modifiée : dites pourquoi.';
$string['linecommenthelpadded'] = 'Le commentaire est obligatoire pour une ligne que vous ajoutez.';
$string['linedeletetitle'] = 'Supprimer la ligne {$a}';
$string['linedeleteconfirm'] = 'Supprimer la ligne {$a}, que vous avez ajoutée ?';
$string['linedeleted'] = 'Ligne {$a} supprimée.';
$string['lineadd'] = 'Ajouter une ligne';
$string['lineaddforecast'] = 'Ajouter une ligne du seul prévisionnel';
$string['lineaddtitle'] = 'Ajouter une ligne · {$a}';
$string['lineaddforecasttitle'] = 'Ajouter une ligne du seul prévisionnel · {$a}';
$string['lineadd_help'] = 'Ajoutez une activité que l\'établissement n\'a pas reprise. La ligne sera marquée « ajoutée par l\'agent » ; dites dans le commentaire d\'où elle vient.';
$string['lineaddforecast_help'] = 'Ajoutez une activité que vous ne faites pas cette année mais que vous ferez l\'an prochain. Elle ne compte que dans le prévisionnel.';
$string['lineaddsubmit'] = 'Ajouter la ligne';
$string['lineadded'] = 'Ligne {$a} ajoutée.';
$string['lineaddedincomplete'] = 'Ligne {$a} ajoutée, mais incomplète : elle empêche la soumission tant qu\'elle n\'est pas complétée.';

// Soumission de la déclaration.
$string['submitdeclaration'] = 'Soumettre ma déclaration';
$string['submitdeclarationconfirm'] = 'Soumettre';
$string['submitblocked'] = 'La soumission attend que toutes les lignes soient confirmées et complètes :';
$string['submitrecap'] = 'Écarts avec votre déclaration initiale';
$string['submitrecapchange'] = 'Écart';
$string['submitrecapnone'] = 'Aucun écart : vous soumettez la déclaration initiale telle qu\'elle a été publiée.';
$string['declarationattestation'] = 'J\'atteste sur l\'honneur l\'exactitude de cette déclaration.';
$string['declarationsubmitted'] = 'Déclaration soumise le {$a}. Un accusé de réception vous est envoyé.';
$string['declarationalreadysubmitted'] = 'Votre déclaration est déjà soumise.';
$string['recalldeclaration'] = 'Rappeler ma déclaration';
$string['recalldeclarationconfirm'] = 'Rappeler votre déclaration pour la modifier ? Elle redevient à compléter : pensez à la soumettre de nouveau avant le {$a}.';
$string['declarationrecalled'] = 'Déclaration rappelée : vous pouvez de nouveau la modifier.';

// Import et export xlsx de la déclaration.
$string['declarationexport'] = 'Exporter (xlsx)';
$string['declarationimport'] = 'Importer (xlsx)';
$string['declarationimport_help'] = 'Déposez le classeur exporté depuis cette page, une fois complété. Les écarts avec votre déclaration vous seront montrés avant tout enregistrement ; les colonnes calculées (eqTD, état) ne s\'importent pas.';
$string['declarationfilename'] = 'declaration-{$a->campaign}-{$a->agent}';
$string['xlsxpreview'] = 'Écarts trouvés dans {$a}';
$string['xlsxconfirm'] = 'Importer ces écarts';
$string['xlsxnochange'] = 'Aucun écart avec votre déclaration.';
$string['xlsxerrors'] = 'Ces parties du classeur n\'ont pas pu être lues :';
$string['xlsxunknownsheet'] = 'Feuille « {$a} » : elle ne correspond à aucune rubrique.';
$string['xlsxbadheaders'] = 'Feuille « {$a} » : les en-têtes de colonnes ne sont pas ceux du formulaire.';
$string['xlsxunknownref'] = 'Feuille « {$a->sheet} », ligne {$a->row} : l\'identifiant {$a->ref} n\'est pas une ligne de cette rubrique dans votre déclaration.';
$string['xlsxrow'] = 'Feuille « {$a->sheet} », ligne {$a->row}';
$string['xlsxnewline'] = 'Nouvelle ligne';
$string['xlsximported'] = '{$a} ligne(s) importée(s).';
$string['xlsximportedpartly'] = '{$a->ok} ligne(s) importée(s), {$a->failed} refusée(s) :';

// Prévisionnel.
$string['forecastsummary'] = 'Synthèse du prévisionnel';
$string['forecastsummaryof'] = 'Synthèse du prévisionnel {$a}';
$string['forecastnotclosed'] = 'Le prévisionnel n\'est pas encore clos : ces chiffres peuvent encore changer.';
$string['forecastexport'] = 'Exporter (xlsx)';
$string['forecastfilename'] = 'previsionnel-{$a}';
$string['forecastbyagent'] = 'Par agent';
$string['forecastbydept'] = 'Par département';
$string['forecastbygroup'] = 'Par cursus et module';
$string['forecastreassign'] = 'Activités à réattribuer';
$string['forecastdue'] = 'Service dû';
$string['forecastgap'] = 'Écart';
$string['forecastchoice'] = 'Prévisionnel';
$string['forecastnothing'] = 'Rien à montrer.';

// Mon département : déclarations.
$string['mydepartmentdeclarations'] = 'Déclarations';
$string['mydepartmentagents'] = 'Agents';

// Erreurs de la déclaration.
$string['error:linenotyours'] = 'Cette ligne n\'appartient pas à votre déclaration.';
$string['error:linestale'] = 'Cette ligne a été modifiée ailleurs depuis l\'affichage : rien n\'a été enregistré, la valeur actuelle est affichée.';
$string['error:linefieldlocked'] = '« {$a} » n\'est pas modifiable ici.';
$string['error:linenumber'] = '« {$a} » attend un nombre.';
$string['error:linedate'] = '« {$a} » attend une date (AAAA-MM-JJ ou JJ/MM/AAAA).';
$string['error:linetoolong'] = '« {$a} » est trop long.';
$string['error:linecommentrequired'] = 'Une valeur préremplie a changé : dites pourquoi dans le commentaire.';
$string['error:linecommentadded'] = 'Une ligne ajoutée doit être commentée.';
$string['error:lineprefilleddelete'] = 'Une ligne de l\'établissement ne se supprime pas : passez-la à « Non ».';
$string['error:rubricclosed'] = 'Cette rubrique n\'est pas ouverte.';
$string['error:declarationnotopen'] = 'Votre déclaration n\'est pas modifiable en ce moment.';
$string['error:declarationnotready'] = 'Soumission impossible : {$a->toconfirm} ligne(s) à confirmer et {$a->incomplete} ligne(s) incomplète(s).';
$string['error:declarationnotrecallable'] = 'Cette déclaration ne peut plus être rappelée.';
$string['error:attestationrequired'] = 'Cochez l\'attestation pour soumettre.';

// Événements et tâches de la déclaration.
$string['eventlineupdated'] = 'Ligne de déclaration modifiée';
$string['eventlineadded'] = 'Ligne de déclaration ajoutée';
$string['eventlinedeleted'] = 'Ligne de déclaration supprimée';
$string['eventdeclarationsubmitted'] = 'Déclaration soumise';
$string['eventdeclarationrecalled'] = 'Déclaration rappelée';
$string['eventdeclarationviewed'] = 'Déclaration d\'autrui consultée';
$string['task:refreshlines'] = 'Recalcul des lignes de déclaration';
$string['task:recalculate'] = 'Recalcul complet d\'une campagne';
$string['action_declaration_submitted'] = 'Déclaration soumise';
$string['action_declaration_recalled'] = 'Déclaration rappelée';
$string['action_declaration_treated_initial'] = 'Déclaration traitée sur la base de l\'initiale';

// Courriels de la déclaration.
$string['mailtype_submitted'] = 'Accusé de réception de la déclaration';
$string['mailtype_declreminder'] = 'Rappel avant l\'échéance de la déclaration';
$string['mailtype_declremindercopy'] = 'Rappel de la déclaration (copie aux responsables)';
$string['mail:submitted:subject'] = '{campaign} : déclaration reçue';
$string['mail:submitted:body'] = 'Bonjour {firstname},

Nous avons bien reçu votre déclaration de services pour {campaign} ({count} lignes). Vous pouvez la rappeler pour la modifier jusqu\'au {duedate} :
{url}

Cordialement';
$string['mail:declreminder:subject'] = '{campaign} : votre déclaration est à soumettre avant le {duedate}';
$string['mail:declreminder:body'] = 'Bonjour {firstname},

Votre déclaration de services pour {campaign} n\'est pas encore soumise. Il reste {count} ligne(s) à confirmer ou à compléter. Elle est à soumettre avant le {duedate} :
{url}

Cordialement';
$string['mail:declremindercopy:subject'] = '{campaign} : déclaration de {agent} non soumise';
$string['mail:declremindercopy:body'] = 'Bonjour {firstname},

Pour information, la déclaration de {agent} pour {campaign} n\'est pas encore soumise ; l\'échéance est le {duedate}.
{url}

Cordialement';

// Déclaration : compléments.
$string['declcelllabel'] = '{$a->field}, ligne {$a->ref}';
$string['error:declarationlocked'] = 'Votre déclaration est en cours d\'enregistrement ailleurs : réessayez dans un instant.';

// Confidentialité de la déclaration.
$string['privacy:metadata:ose_line:origdata'] = 'Valeurs de la ligne à son arrivée dans la déclaration.';
$string['privacy:metadata:ose_line_history'] = 'Historique des lignes de la déclaration.';
$string['privacy:metadata:ose_line_history:agentid'] = 'Agent concerné.';
$string['privacy:metadata:ose_line_history:olddata'] = 'Valeurs avant le changement.';
$string['privacy:metadata:ose_line_history:newdata'] = 'Valeurs après le changement.';
$string['privacy:metadata:ose_line_history:userid'] = 'Personne qui a fait le changement.';
$string['privacy:metadata:ose_line_history:timecreated'] = 'Date du changement.';
$string['privacy:metadata:ose_declaration'] = 'État de la déclaration de chaque agent.';
$string['privacy:metadata:ose_declaration:agentid'] = 'Agent concerné.';
$string['privacy:metadata:ose_declaration:state'] = 'État de la déclaration.';
$string['privacy:metadata:ose_declaration:timesubmitted'] = 'Date de la soumission.';
$string['privacy:metadata:ose_declaration:submittedby'] = 'Personne qui a soumis.';
$string['privacy:metadata:ose_declaration:attestation'] = 'Attestation sur l\'honneur cochée.';
$string['privacy:metadata:ose_declaration:usermodified'] = 'Dernière personne à avoir changé l\'état.';
$string['privacy:metadata:ose_result'] = 'Résultats calculés d\'un agent : indicateurs de synthèse et plafonds.';
$string['privacy:metadata:ose_result:agentid'] = 'Agent.';
$string['privacy:metadata:ose_result:kind'] = 'Jeu : initial, déclaré ou validé.';
$string['privacy:metadata:ose_result:item'] = 'Indicateur.';
$string['privacy:metadata:ose_result:value'] = 'Valeur.';
$string['privacy:metadata:ose_recalc_run'] = 'Recalculs complets d\'une campagne.';
$string['privacy:metadata:ose_recalc_run:userid'] = 'Personne qui a lancé le recalcul.';
$string['privacy:metadata:ose_recalc_run:confirmedby'] = 'Personne qui a confirmé le rapport.';
$string['backtodeclaration'] = 'Retour à la déclaration';
$string['error:indicatorunknown'] = 'Indicateur inconnu : {$a}.';
$string['calctraceof'] = 'Détail du calcul — {$a->agent}, {$a->period}';
$string['calccaps'] = 'Plafonds de rubrique';
$string['recalc'] = 'Recalcul complet';
$string['recalcof'] = 'Recalcul complet de la campagne {$a}';
$string['recalc_desc'] = 'Le recalcul reprend l\'eqTD et l\'état de chaque ligne et les résultats de chaque agent (initial, déclaré, validé ; réalisé et prévisionnel) avec le paramétrage en vigueur. Il se fait en tâche de fond. À partir de la « Déclaration », rien n\'est remplacé avant que vous confirmiez son rapport.';
$string['recalcstart'] = 'Lancer un recalcul complet';
$string['recalcapply'] = 'Confirmer et remplacer';
$string['recalcdiscard'] = 'Écarter ce recalcul';
$string['recalcstartconfirm'] = 'Lancer un recalcul complet de la campagne ? Un recalcul en cours ou en attente de confirmation sera écarté.';
$string['recalcapplyconfirm'] = 'Remplacer les eqTD, les états de ligne et les résultats par ceux du rapport ? Une ligne modifiée depuis le calcul garde sa valeur.';
$string['recalcdiscardconfirm'] = 'Écarter ce recalcul ? Rien ne sera remplacé.';
$string['recalcstarted'] = 'Recalcul lancé : il se fait en tâche de fond.';
$string['recalcconfirmed'] = 'Rapport confirmé : les écarts sont appliqués en tâche de fond.';
$string['recalcstale'] = 'Ce recalcul n\'attendait plus de confirmation.';
$string['recalcdiscarded'] = 'Recalcul écarté : rien n\'a été remplacé.';
$string['recalcnone'] = 'Aucun recalcul complet pour cette campagne.';
$string['recalcstatus'] = 'État';
$string['recalcstatus_queued'] = 'En attente';
$string['recalcstatus_computing'] = 'Calcul en cours';
$string['recalcstatus_ready'] = 'Rapport à confirmer';
$string['recalcstatus_applying'] = 'Application en cours';
$string['recalcstatus_applied'] = 'Appliqué';
$string['recalcstatus_discarded'] = 'Écarté';
$string['recalcstatus_failed'] = 'Échec';
$string['recalcversion'] = 'Version du paramétrage';
$string['recalcprogress'] = 'Agents calculés';
$string['recalcprogressvalue'] = '{$a->done} sur {$a->total}';
$string['recalcstarted_at'] = 'Lancé le';
$string['recalcupdated_at'] = 'Dernière étape';
$string['recalcwaiting'] = 'Le rapport attend votre confirmation : rien n\'est remplacé tant qu\'il n\'est pas confirmé.';
$string['recalcreport'] = 'Rapport avant / après';
$string['recalcreport_agents'] = 'Agents de la campagne';
$string['recalcreport_agentschanged'] = 'Agents dont un résultat change';
$string['recalcreport_lineschanged'] = 'Lignes dont l\'eqTD ou l\'état change';
$string['recalcreport_resultschanged'] = 'Résultats d\'agent qui changent';
$string['recalcreport_totaldiff'] = 'Écart total sur l\'eqTD des lignes';
$string['recalctop'] = 'Plus forts écarts';
$string['recalclinediff'] = 'Écart sur l\'eqTD de ses lignes';
$string['recalcindicators'] = 'Indicateurs de la déclaration';
$string['recalcperiod'] = 'Période';
$string['recalcindicatorcount'] = 'Agents concernés';
$string['recalcindicatordiff'] = 'Écart total';
$string['recalccap'] = 'Plafond {$a}';
