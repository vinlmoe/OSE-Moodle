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
 * Chaînes anglaises de mod_ose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'OSE';
$string['modulename'] = 'OSE';
$string['modulenameplural'] = 'OSE';
$string['modulename_help'] = 'This module manages the teaching service obligations (OSE) of an institution\'s teaching staff: collection of sources, pre-filling, correction by the staff member, verification and validation, individual OSE statements and extracts for the CNECA. A single activity holds all successive campaigns.';
$string['pluginadministration'] = 'OSE administration';
$string['osename'] = 'Activity name';

// Capabilities.
$string['ose:addinstance'] = 'Add an OSE activity';
$string['ose:view'] = 'View the OSE activity';
$string['ose:declare'] = 'View and correct one\'s own declaration';
$string['ose:deposit'] = 'Deposit the sources one is the designated depositor of';
$string['ose:viewdepartment'] = 'Read the declarations of the department one is head of';
$string['ose:managesources'] = 'Accept, reject and chase sources';
$string['ose:prefill'] = 'Generate and publish the pre-filling';
$string['ose:verify'] = 'Verify and validate declarations';
$string['ose:managecampaign'] = 'Manage campaigns and their settings';
$string['ose:managehr'] = 'Manage staff HR data';
$string['ose:export'] = 'Export statements and tables';
$string['ose:viewdashboard'] = 'View dashboards';
$string['ose:viewall'] = 'Read all declarations';

// Navigation.
$string['navcampaign'] = 'Campaign follow-up';
$string['navdeclaration'] = 'My declaration';
$string['navdeposits'] = 'My deposits';
$string['navdepartment'] = 'My department';
$string['navsources'] = 'Sources';
$string['navprefill'] = 'Pre-filling';
$string['navverification'] = 'Verification';
$string['navdashboard'] = 'Dashboards';
$string['navexports'] = 'Exports';
$string['navadministration'] = 'Administration';
$string['resetfilters'] = 'Reset filters';

// Campaign states.
$string['state_preparation'] = 'Preparation';
$string['state_preparation_desc'] = 'Reference data and scales are being set.';
$string['state_collecte'] = 'Collection of sources';
$string['state_collecte_desc'] = 'Source deposits are open and synchronisations are active.';
$string['state_controle'] = 'Control';
$string['state_controle_desc'] = 'Collection is closed; the pre-filling is generated and checked by the manager.';
$string['state_declaration'] = 'Declaration';
$string['state_declaration_desc'] = 'Initial declarations are published; staff members correct and submit.';
$string['state_verification'] = 'Verification';
$string['state_verification_desc'] = 'Declarations are closed to staff members; the manager verifies and decides.';
$string['state_validee'] = 'Validated';
$string['state_validee_desc'] = 'All declarations are validated; individual statements and the payment report are produced.';
$string['state_cloturee'] = 'Closed';
$string['state_cloturee_desc'] = 'Permanently read-only, frozen archive.';
$string['forecast_ferme'] = 'Not open';
$string['forecast_ferme_desc'] = 'Forecast entry is not open yet.';
$string['forecast_ouvert'] = 'Open';
$string['forecast_ouvert_desc'] = 'Staff members fill in the forecast for the following year.';
$string['forecast_clos'] = 'Ended';
$string['forecast_clos_desc'] = 'Forecast entry has ended.';
$string['forecast_repris'] = 'Carried over';
$string['forecast_repris_desc'] = 'The forecast has been used to seed the following campaign.';
$string['stepdone'] = 'Done';
$string['stepcurrent'] = 'In progress';
$string['steptocome'] = 'To come';
$string['currentstate'] = 'Current stage: {$a}.';
$string['currentforecaststate'] = 'Forecast state: {$a}.';

// Campaigns.
$string['campaign'] = 'Campaign';
$string['campaignfollowup'] = 'Campaign follow-up';
$string['campaignnamed'] = 'Campaign {$a}';
$string['period'] = 'Period';
$string['periodfromto'] = 'from {$a->from} to {$a->to}';
$string['state'] = 'State';
$string['realised'] = 'Actual service';
$string['forecast'] = 'Forecast';
$string['deadlines'] = 'Deadlines';
$string['sourcesdue'] = 'Deadline for the collection of sources';
$string['declarationsdue'] = 'Deadline for submitting declarations';
$string['verificationdue'] = 'Deadline for the end of verification';
$string['counters'] = 'Counters';
$string['countsourcesexpected'] = 'Expected sources';
$string['countsourcesreceived'] = 'Received sources';
$string['countdeclarationspublished'] = 'Published declarations';
$string['countdeclarationssubmitted'] = 'Submitted declarations';
$string['countdeclarationstoverify'] = 'Declarations to verify';
$string['countdeclarationsvalidated'] = 'Validated declarations';
$string['countreopenings'] = 'Declarations currently reopened';
$string['allcampaigns'] = 'All campaigns';
$string['campaigndisplayed'] = 'Campaign displayed';
$string['opencampaign'] = 'Open {$a}';
$string['newcampaign'] = 'New campaign';
$string['newcampaign_desc'] = 'create the campaign of an academic year, carrying over the previous one.';
$string['editcampaign'] = 'Edit the label and dates';
$string['editcampaignnamed'] = 'Edit campaign {$a}';
$string['campaignlabel'] = 'Label';
$string['campaignlabel_help'] = 'The name of the campaign as it will appear everywhere: the academic year, for example "2025-2026".';
$string['campaignstartdate'] = 'Start of the academic year';
$string['campaignenddate'] = 'End of the academic year';
$string['nocampaign'] = 'No campaign has been opened yet.';
$string['nocampaignmanager'] = 'This activity has no campaign yet. Create the first one to get started.';
$string['campaignclosedinfo'] = 'This campaign is closed: it is read-only.';
$string['campaigncreated'] = 'Campaign {$a} created, in the "Preparation" state.';

// Transitions.
$string['transitionforward'] = 'Move on to "{$a}"';
$string['transitionback'] = 'Go back to "{$a}"';
$string['transitionconfirm'] = 'Confirm the change of state';
$string['transitionsummary'] = 'The actual service of campaign {$a->campaign} will move from "{$a->from}" to "{$a->to}".';
$string['forecasttransitionsummary'] = 'The forecast of campaign {$a->campaign} will move from "{$a->from}" to "{$a->to}".';
$string['transitionbackwarning'] = 'This is a step back: a reason is required and will be recorded in the log.';
$string['transitioncloturewarning'] = 'Closing is final: the campaign will become read-only and cannot be reopened.';
$string['transitiondone'] = 'The campaign is now at the "{$a}" stage.';
$string['forecasttransitiondone'] = 'The forecast is now "{$a}".';
$string['reason'] = 'Reason';

// Campaign creation wizard.
$string['wizardprogress'] = 'Step {$a->step} of {$a->total}';
$string['wizardstep1'] = 'Label and dates';
$string['wizardstep1_desc'] = 'Name the campaign and set the academic year it covers. Deadlines can be set later.';
$string['wizardstep2'] = 'Scales and lists';
$string['wizardstep2_desc'] = 'Choose the campaign to carry over. Its scales and value lists are copied into the new campaign, where they remain editable.';
$string['wizardstep3'] = 'Reference data';
$string['wizardstep3_desc'] = 'Tick the reference data to carry over from the previous campaign.';
$string['wizardstep4'] = 'Seed data';
$string['wizardstep4_desc'] = 'Tick the data from the previous year to carry over. All of it will be marked "To be confirmed". Nothing is created until you press "Create the campaign".';
$string['wizardprevious'] = 'Previous step';
$string['wizardnext'] = 'Next step';
$string['wizardcreate'] = 'Create the campaign';
$string['previouscampaign'] = 'Campaign carried over';
$string['previouscampaign_help'] = 'The campaign whose settings, reference data and seed data are carried over. Without one, the new campaign starts from scratch.';
$string['noprevious'] = 'None: start from scratch';
$string['seed_settings'] = 'Scales, formulas and value lists';
$string['seed_agents'] = 'Active staff members';
$string['seed_departments'] = 'Departments and their heads';
$string['seed_sourcedefs'] = 'Expected sources and their depositors';
$string['seed_instances'] = 'Committees and their members';
$string['seed_aliases'] = 'Name aliases';
$string['seed_importtemplates'] = 'Import templates';
$string['seed_hprules'] = 'Hyperplanning classification rules';
$string['seed_coordinations'] = 'Module coordinations';
$string['seed_visits'] = 'Visit organisations';
$string['seed_missions'] = 'Missions';
$string['seed_forecast'] = 'Forecast lines';
$string['seednotavailable'] = '(not available in this version yet)';

// Individual reopening.
$string['reopendeclaration'] = 'Reopen a staff member\'s declaration';
$string['reopendeclaration_desc'] = 'While campaign {$a} is being verified, the declaration of a single staff member can be reopened until a deadline of its own.';
$string['reopendeadline'] = 'Deadline';
$string['agent'] = 'Staff member';
$string['declarationreopened'] = 'Declaration of {$a} reopened.';
$string['reopenings'] = 'Reopenings for this campaign';
$string['reopeningopen'] = 'Open';
$string['reopeningexpired'] = 'Expired';

// Staff member landing page.
$string['myresponsibilities'] = 'My responsibilities';
$string['responsibilitysources'] = 'Sources to deposit for this campaign: {$a}.';
$string['responsibilitydepartments'] = 'You are head of: {$a}.';
$string['mydeclarationfor'] = 'My declaration {$a}';
$string['agentstate_preparation'] = 'The campaign is being prepared. Nothing is expected from you for now.';
$string['agentstate_collecte'] = 'The institution is gathering the sources. Your pre-filled declaration will be sent to you afterwards.';
$string['agentstate_controle'] = 'The institution is checking the pre-filling. Your declaration will be sent to you shortly.';
$string['agentstate_declaration'] = 'Your declaration is to be checked, completed and then submitted.';
$string['agentstate_verification'] = 'Declarations are closed: the institution is verifying them.';
$string['agentstate_validee'] = 'Declarations are validated.';
$string['agentstate_cloturee'] = 'The campaign is closed.';
$string['agentstate_reopened'] = 'Your declaration has been reopened: you can correct it again.';
$string['declarationsdueon'] = 'Declaration to be submitted before {$a}.';
$string['mycampaigns'] = 'My campaigns';

// Administration, dashboards and log.
$string['administration'] = 'Administration';
$string['admincampaigns'] = 'Campaigns';
$string['admincampaigns_desc'] = 'follow a campaign, change its state, edit its dates.';
$string['dashboards'] = 'Dashboards';
$string['dashboardscoming'] = 'Aggregated dashboards will be available with the module\'s outputs. Until then, here is the state of the campaigns.';
$string['journal'] = 'Log';
$string['journal_desc'] = 'who did what, and when.';
$string['journalaction'] = 'Action';
$string['journalactor'] = 'Author';
$string['journaldetail'] = 'Detail';
$string['journalempty'] = 'No log entry matches.';
$string['action_campaign_created'] = 'Campaign created';
$string['action_campaign_updated'] = 'Campaign updated';
$string['action_campaign_state_changed'] = 'Actual service state changed';
$string['action_campaign_forecast_changed'] = 'Forecast state changed';
$string['action_declaration_reopened'] = 'Declaration reopened';

// Events.
$string['eventcampaigncreated'] = 'Campaign created';
$string['eventcampaignupdated'] = 'Campaign updated';
$string['eventcampaignstatechanged'] = 'Campaign actual service state changed';
$string['eventcampaignforecastchanged'] = 'Campaign forecast state changed';
$string['eventdeclarationreopened'] = 'Staff member declaration reopened';

// Errors.
$string['error:labelexists'] = 'A campaign of this activity already has this label.';
$string['error:enddatebeforestart'] = 'The end of the academic year must be after its start.';
$string['error:invalidcampaign'] = 'Invalid campaign: {$a}';
$string['error:locktimeout'] = 'Another operation on campaigns is in progress. Try again in a moment.';
$string['error:statechanged'] = 'The campaign has changed state in the meantime: nothing was modified. Check its state and try again if needed.';
$string['error:transitionnotallowed'] = 'This change of state is not allowed.';
$string['error:reasonrequired'] = 'A reason is required.';
$string['error:anothercampaignactive'] = 'Another campaign is already in progress (from collection to verification): only one can be at a time.';
$string['error:declarationssubmitted'] = 'Declarations have already been submitted: the campaign can no longer go back to control.';
$string['error:reopenwrongstate'] = 'A declaration can only be reopened individually during verification.';
$string['error:deadlinepast'] = 'The deadline must be in the future.';
$string['error:campaignclosed'] = 'This campaign is closed: it is read-only.';

// Site settings.
$string['timezonewarning'] = 'Time zone';
$string['timezonewarning_desc'] = 'Campaign dates and deadlines are days, stored at midnight in the time zone of the person entering them. So that a deadline falls at the same instant for everyone, force the institution\'s time zone: Site administration > Location > Location settings > Force time zone.';
$string['timezoneok_desc'] = 'The site time zone is forced ({$a}): dates and deadlines are the same for everyone.';

// Privacy.
$string['privacy:metadata:ose_campaign'] = 'Campaigns: author of transitions and changes.';
$string['privacy:metadata:ose_campaign:stateuser'] = 'Author of the last actual service transition.';
$string['privacy:metadata:ose_campaign:forecastuser'] = 'Author of the last forecast transition.';
$string['privacy:metadata:ose_campaign:usermodified'] = 'Author of the last change.';
$string['privacy:metadata:ose_campaign:timemodified'] = 'Date of the last change.';
$string['privacy:metadata:ose_log'] = 'Module log: who did what, and when.';
$string['privacy:metadata:ose_log:userid'] = 'Author of the action.';
$string['privacy:metadata:ose_log:action'] = 'Action.';
$string['privacy:metadata:ose_log:detail'] = 'Detail of the action.';
$string['privacy:metadata:ose_log:timecreated'] = 'Date of the action.';
$string['privacy:metadata:ose_reopening'] = 'Individual declaration reopenings.';
$string['privacy:metadata:ose_reopening:userid'] = 'Staff member whose declaration is reopened.';
$string['privacy:metadata:ose_reopening:deadline'] = 'Deadline of the reopening.';
$string['privacy:metadata:ose_reopening:reason'] = 'Reason for the reopening.';
$string['privacy:metadata:ose_reopening:createdby'] = 'Manager who reopened the declaration.';
$string['privacy:metadata:ose_dept_head'] = 'Department heads.';
$string['privacy:metadata:ose_dept_head:userid'] = 'Head of the department.';
$string['privacy:metadata:ose_dept_head:deptid'] = 'Department.';
$string['privacy:metadata:ose_source_def'] = 'Expected sources and their designated depositor.';
$string['privacy:metadata:ose_source_def:depositorid'] = 'Designated depositor of the source.';
$string['privacy:metadata:ose_source_def:title'] = 'Title of the source.';
$string['privacy:path:reopenings'] = 'Declaration reopenings';
$string['privacy:path:journal'] = 'Log';
$string['privacy:path:responsibilities'] = 'Responsibilities';

// Agents.
$string['adminagents'] = 'Staff members';
$string['adminagents_desc'] = 'keep the list of staff members of the campaign, import the teacher list and the SLE.';
$string['agents'] = 'Staff members';
$string['agentsof'] = 'Staff members — {$a}';
$string['agentadd'] = 'Add a staff member';
$string['agentedit'] = 'Edit a staff member';
$string['agentsaved'] = 'Staff member saved.';
$string['agentsnone'] = 'No staff member matches these criteria.';
$string['agentsearch'] = 'Last name, first name or email';
$string['agentidentity'] = 'Identity';
$string['agentlastname'] = 'Last name';
$string['agentfirstname'] = 'First name';
$string['agentshortname'] = 'Short usual name';
$string['agentshortname_help'] = 'How the staff member is referred to in the sources when it is neither "last name first name" nor the last name alone. It is used for name matching.';
$string['agentemail'] = 'Email';
$string['agenthrid'] = 'HR identifier';
$string['agentaccount'] = 'Moodle account';
$string['agentlinked'] = 'Linked';
$string['agentnotlinked'] = 'Not linked';
$string['agentsituation'] = 'Situation';
$string['campus'] = 'Campus';
$string['agentstatus'] = 'Status';
$string['agentcorps'] = 'Corps';
$string['agentdiscipline'] = 'Discipline';
$string['department'] = 'Department';
$string['nodepartment'] = 'No department';
$string['agentparttime'] = 'Part time';
$string['agentquota'] = 'Working time quota (%)';
$string['agentjanuaryentry'] = 'Entered employment on 1 January';
$string['agentleave'] = 'Leave or absence';
$string['agentonleave'] = 'Special leave or sick leave';
$string['agentleavestart'] = 'Start of leave';
$string['agentleaveend'] = 'End of leave';
$string['agentleaveperiod'] = 'from {$a->from} to {$a->to}';
$string['agentleaveeqtd'] = 'Leave eqTD';
$string['agentleaveeqtd_help'] = 'Number of TD-equivalent hours granted for the leave. It is entered by the validator; no value is computed automatically.';
$string['agentinclusion'] = 'Inclusion in the campaign';
$string['agentincluded'] = 'Included';
$string['agentincludedlabel'] = 'Included in the campaign';
$string['agentexclusionreason'] = 'Reason for exclusion';
$string['agentexclusionreason_help'] = 'Required for an excluded staff member, for instance a retirement or a too low volume of activity whose exclusion was confirmed. Exclusion is always decided by hand.';
$string['includedall'] = 'Included and excluded';
$string['includedyes'] = 'Included';
$string['includedno'] = 'Excluded';
$string['alldepartments'] = 'All departments';
$string['allstatuses'] = 'All statuses';
$string['agentsnodept'] = '{$a} included staff member(s) without a department: the list must be completed before the pre-filling is published.';
$string['agentsnodeptshow'] = 'Show the staff members to complete';
$string['sortasc'] = 'sorted ascending';
$string['sortdesc'] = 'sorted descending';
$string['mysituation'] = 'My situation';
$string['mysituationstatus'] = 'Status and corps: {$a}';
$string['mysituationdept'] = 'Department: {$a}';
$string['mysituationquota'] = 'Working time quota: {$a}%';
$string['mysituationleave'] = 'Leave or absence recorded from {$a->from} to {$a->to}';

// Departments.
$string['admindepartments'] = 'Departments';
$string['admindepartments_desc'] = 'name the departments and their heads.';
$string['departments'] = 'Departments';
$string['departmentsof'] = 'Departments — {$a}';
$string['deptadd'] = 'Add a department';
$string['deptedit'] = 'Edit a department';
$string['deptname'] = 'Name';
$string['deptheads'] = 'Heads';
$string['depthead1'] = 'First head';
$string['depthead1_help'] = 'Heads validate the statements of the staff members of the department. A department has one or two.';
$string['depthead2'] = 'Second head';
$string['deptnohead'] = 'None';
$string['deptheadgone'] = 'Deleted account';
$string['deptsortorder'] = 'Display rank';
$string['deptnone'] = 'No department is defined for this campaign.';
$string['deptsaved'] = 'Department "{$a}" saved.';
$string['deptdeleted'] = 'Department "{$a}" deleted.';
$string['deptdeleteconfirm'] = 'Delete the department "{$a}"?';
$string['mydepartmentof'] = 'My department — {$a}';
$string['mydepartment_help'] = 'Here you read the records of the staff members of the departments you head, and only theirs. Leave and absence dates are not shown.';
$string['mydepartmentempty'] = 'No staff member is assigned to this department.';

// Imports.
$string['import:teachers'] = 'Import the teacher list';
$string['import:teachers_help'] = 'Upload the teacher list of the campaign (xlsx or csv). Staff members are recognised by HR identifier, then email, then last and first name; nothing is saved before confirmation.';
$string['import:sle'] = 'Import the SLE';
$string['import:sle_help'] = 'Upload the SLE extraction (xlsx or csv). It completes the staff members already listed: quota, part time, absence dates. People missing from the staff list are sent to the reconciliation screen.';
$string['import:teachers:lastname'] = 'Last name';
$string['importalias:teachers:lastname'] = 'nom|nom de famille|nom usuel|name|surname';
$string['import:teachers:firstname'] = 'First name';
$string['importalias:teachers:firstname'] = 'prenom|prenom usuel|given name';
$string['import:teachers:email'] = 'Email';
$string['importalias:teachers:email'] = 'courriel|mail|e mail|adresse mail|adresse electronique|mel';
$string['import:teachers:hrid'] = 'HR identifier';
$string['importalias:teachers:hrid'] = 'identifiant rh|identifiant|matricule|id|numero agent';
$string['import:teachers:shortname'] = 'Short usual name';
$string['importalias:teachers:shortname'] = 'nom d usage court|nom court|nom d usage|usage';
$string['import:teachers:campus'] = 'Campus';
$string['importalias:teachers:campus'] = 'campus|site|localisation';
$string['import:teachers:status'] = 'Status';
$string['importalias:teachers:status'] = 'statut|categorie|type';
$string['import:teachers:corps'] = 'Corps';
$string['importalias:teachers:corps'] = 'corps|grade';
$string['import:teachers:discipline'] = 'Discipline';
$string['importalias:teachers:discipline'] = 'discipline|specialite|section';
$string['import:teachers:department'] = 'Department';
$string['importalias:teachers:department'] = 'departement|dept|departement d enseignement|unite';
$string['import:sle:hrid'] = 'Identifier';
$string['importalias:sle:hrid'] = 'identifiant|identifiant rh|matricule|id|numero agent';
$string['import:sle:lastname'] = 'Last name';
$string['importalias:sle:lastname'] = 'nom|nom de famille|nom usuel|name|surname';
$string['import:sle:firstname'] = 'First name';
$string['importalias:sle:firstname'] = 'prenom|prenom usuel|given name';
$string['import:sle:campus'] = 'Campus';
$string['importalias:sle:campus'] = 'campus|site|localisation';
$string['import:sle:corps'] = 'Corps';
$string['importalias:sle:corps'] = 'corps|grade';
$string['import:sle:etpt'] = 'FTE';
$string['importalias:sle:etpt'] = 'etpt|etp|equivalent temps plein|quotite';
$string['import:sle:worktime'] = 'Type of working time';
$string['importalias:sle:worktime'] = 'nature du temps de travail|temps de travail|nature temps de travail|modalite de service';
$string['import:sle:parttimestart'] = 'Start of part time';
$string['importalias:sle:parttimestart'] = 'debut du temps partiel|date de debut de temps partiel|date debut temps partiel|debut temps partiel';
$string['import:sle:parttimeend'] = 'End of part time';
$string['importalias:sle:parttimeend'] = 'fin du temps partiel|date de fin de temps partiel|date fin temps partiel|fin temps partiel';
$string['import:sle:sickstart'] = 'Start of sick leave';
$string['importalias:sle:sickstart'] = 'debut de maladie|date de debut des maladies|date debut maladie|debut des maladies|debut maladie';
$string['import:sle:sickend'] = 'End of sick leave';
$string['importalias:sle:sickend'] = 'fin de maladie|date de fin des maladies|date fin maladie|fin des maladies|fin maladie';
$string['import:sle:effective'] = 'Effective equivalent';
$string['importalias:sle:effective'] = 'equivalent effectif|effectif';
$string['import:sle:unmatched'] = 'Missing from the staff list: to be reconciled.';
$string['import:error:namerequired'] = 'Last name and first name are required.';
$string['import:error:hridrequired'] = 'Identifier and last name are required.';
$string['import:error:duplicateline'] = 'Same person as on line {$a}.';
$string['import:error:baddate'] = 'Unreadable date: "{$a}".';
$string['import:error:badetpt'] = 'FTE unreadable or outside the 0 to 1 range: "{$a}".';
$string['import:warning:unknowndept'] = 'Unknown department: "{$a}". The staff member will stay without a department.';
$string['import:warning:nouser'] = 'No Moodle account with the email {$a}: the staff member will not be linked.';
$string['importtemplate'] = 'Download the template';
$string['importfile'] = 'File (xlsx or csv)';
$string['importpasted'] = 'Or pasted content';
$string['importpasted_help'] = 'If you have no file, paste here the rows copied from the spreadsheet, column headings included.';
$string['importread'] = 'Read the file';
$string['importmapping'] = 'Column mapping';
$string['importmapping_help'] = 'Some headings were not recognised. Choose the file column matching each piece of data; this choice will be offered by default at the next import.';
$string['importmappingsave'] = 'Save the mapping';
$string['importcolumn'] = 'Column {$a}';
$string['importnocolumn'] = 'No column';
$string['importremap'] = 'Review the column mapping';
$string['importpreview'] = 'Preview before import';
$string['importpreview_help'] = 'To create: {$a->create}; to update: {$a->update}; unchanged: {$a->unchanged}; to reconcile: {$a->unmatched}; in error: {$a->error}. Lines in error will not be imported.';
$string['importline'] = 'Line';
$string['importsubject'] = 'Person';
$string['importaction'] = 'Effect';
$string['importaction_create'] = 'Creation';
$string['importaction_update'] = 'Update';
$string['importaction_unchanged'] = 'Unchanged';
$string['importaction_unmatched'] = 'To reconcile';
$string['importaction_error'] = 'Error';
$string['importchanges'] = 'Changes';
$string['importmessages'] = 'Messages';
$string['importnothing'] = 'The file brings no change.';
$string['importconfirm'] = 'Confirm the import';
$string['importdone'] = 'Import completed. Created: {$a->create}; updated: {$a->update}; unchanged: {$a->unchanged}; to reconcile: {$a->unmatched}; in error: {$a->error}.';

// Reconciliation between the teacher list and the SLE.
$string['reconciliation'] = 'Teacher list ↔ SLE reconciliation';
$string['reconciliationof'] = 'Last SLE import: {$a}';
$string['reconciliationnone'] = 'No SLE has been imported for this campaign yet.';
$string['reconciliationsleonly'] = 'In the SLE only ({$a})';
$string['reconciliationlistonly'] = 'In the staff list only ({$a})';
$string['reconciliationduplicates'] = 'Duplicates: same email ({$a})';
$string['reconciliationslename'] = 'Name in the SLE';
$string['reconciliationproposals'] = 'Proposals';
$string['reconciliationnoproposal'] = 'No proposal';
$string['reconciliationattach'] = 'Attach to {$a->name} (distance {$a->distance})';
$string['reconciliationattached'] = 'SLE line attached to the staff member.';
$string['reconciliationnothing'] = 'No discrepancy.';

// Name matching.
$string['adminnames'] = 'Names to match';
$string['adminnames_desc'] = 'link to staff members the names that sources write as free text.';
$string['names'] = 'Name matching';
$string['namesqueue'] = 'Names to match';
$string['aliases'] = 'Aliases';
$string['namesnone'] = 'No name to match.';
$string['namesearch'] = 'Name searched';
$string['namewritten'] = 'Name as written';
$string['namesource'] = 'Source';
$string['namelines'] = 'Lines concerned';
$string['namestatus'] = 'Status';
$string['namestatus_pending'] = 'Pending';
$string['namestatus_resolved'] = 'Resolved';
$string['nameresolve'] = 'Match a name';
$string['nameresolve_help'] = 'The name "{$a->name}" (source: {$a->source}) was not recognised. Your decision will be reapplied automatically whenever this name comes back.';
$string['namedecision'] = 'Decision';
$string['nameoutcome_agent'] = 'Staff member of the campaign';
$string['nameoutcome_external'] = 'Out of scope (external contributor)';
$string['nameoutcome_ignore'] = 'Ignore';
$string['nameproposals'] = 'Proposals';
$string['nameproposed'] = '{$a} (proposed)';
$string['nameresolvesave'] = 'Save the decision';
$string['nameresolved'] = 'Decision saved for "{$a}".';
$string['aliaskey'] = 'Normalised name';
$string['aliasoutcome'] = 'Decision';
$string['aliasesnone'] = 'No alias is recorded for this campaign.';
$string['aliasdeleteconfirm'] = 'Delete the alias "{$a}"? The name will have to be matched again.';
$string['aliasdeleted'] = 'Alias "{$a}" deleted.';

// Calculation settings.
$string['adminsettings'] = 'Calculation settings';
$string['adminsettings_desc'] = 'value lists, variables, tables, sections and formulas of the campaign.';
$string['parameters'] = 'Calculation settings';
$string['parametersof'] = 'Calculation settings — {$a}';
$string['configsection_lists'] = 'Value lists';
$string['configsection_lists_desc'] = 'Values offered in the drop-down lists of the statement. Values "counted as done" are those that are taken into account.';
$string['configsection_variables'] = 'Variables';
$string['configsection_variables_desc'] = 'Named constants that formulas use by their identifier.';
$string['configsection_tables'] = 'Tables';
$string['configsection_tables_desc'] = 'Lookup tables with one or several keys, read in formulas with the TABLE function.';
$string['configsection_rubrics'] = 'Sections';
$string['configsection_rubrics_desc'] = 'Sections of the statement: their fields, the formula for the eqTD of a line and the caps per staff member.';
$string['configsection_synthesis'] = 'Staff member summary';
$string['configsection_synthesis_desc'] = 'Indicators computed in list order; each one may use those before it.';
$string['configsection_circuits'] = 'Workflows and payment';
$string['configsection_circuits_desc'] = 'Formulas for validation workflows and payment. They are used from the verification and export steps onwards.';
$string['configsection_rules'] = 'Rules and thresholds';
$string['configsection_rules_desc'] = 'Automatic validation rules and alert thresholds for verification.';
$string['configsection_cneca'] = 'CNECA table';
$string['configsection_cneca_desc'] = 'Breakdown formulas for the CNECA table.';
$string['configsection_hints'] = 'Arbitration hints';
$string['configsection_hints_desc'] = 'Purely indicative formulas shown to the validator; they are never applied.';
$string['configsection'] = 'Page';
$string['configsectionempty'] = 'No item on this page.';
$string['confignone'] = 'This campaign has no settings yet. Load a delivered parameter set or import a JSON file.';
$string['configpresetload'] = 'Load the "{$a}" set';
$string['configpresetloaded'] = 'Parameter set "{$a}" installed: it is the first version of the settings. The initial departments were created if the campaign had none.';
$string['configpresetreason'] = 'Loading of the "{$a}" parameter set';
$string['configcopyreason'] = 'Settings copied from the "{$a}" campaign';
$string['configcurrentversion'] = 'Version in force: {$a}';
$string['configviewingversion'] = 'You are viewing version {$a}, read-only.';
$string['configbacktocurrent'] = 'Back to the current settings';
$string['configclosed'] = 'The campaign is closed: its settings (version {$a}) can no longer be changed.';
$string['configdraftnotice'] = 'Your draft contains {$a} unsaved change(s). They apply to no one until you save a version.';
$string['configdraftdiscard'] = 'Discard the draft';
$string['configdraftdiscardconfirm'] = 'Discard all unsaved changes of your draft?';
$string['configdraftdiscarded'] = 'Draft discarded.';
$string['configitemadd'] = 'Add an item';
$string['configitemedit'] = 'Edit an item';
$string['configitemsave'] = 'Save to the draft';
$string['configitemsaved'] = 'Item "{$a}" saved to your draft.';
$string['configitemdeleted'] = 'Item "{$a}" removed from your draft.';
$string['configitemdeleteconfirm'] = 'Remove the item "{$a}"?';
$string['configid'] = 'Identifier';
$string['configid_help'] = 'Name used in formulas: lower-case letters, digits and underscore, starting with a letter. One identifier cannot designate two items.';
$string['configlabel'] = 'Label';
$string['configvalue'] = 'Value';
$string['configunit'] = 'Unit';
$string['configdescription'] = 'Description';
$string['configdescription_help'] = 'Free text explaining what the item is for. It takes part in no calculation.';
$string['configlistvalues'] = 'Values';
$string['configlistvalues_help'] = 'One value per line, in display order.';
$string['configrealised'] = 'Values counted as done';
$string['configrealised_help'] = 'One value per line, taken from the list above. Leave empty if the notion does not apply to this list.';
$string['configkeys'] = 'Keys';
$string['configkeys_help'] = 'Names of the table keys, separated by a vertical bar "|". Example: statut | instance.';
$string['configrows'] = 'Rows';
$string['configrows_help'] = 'One row per mapping: the keys then the value, separated by "|". A "*" key matches any value.';
$string['configenabled'] = 'Section enabled';
$string['configrubricon'] = 'Enabled';
$string['configrubricoff'] = 'Disabled';
$string['configfields'] = 'Fields';
$string['configfields_help'] = 'One field per line: identifier | label | type (text, number, list, date, bool) | associated value list | required (0 or 1) | editable by the staff member (0 or 1).';
$string['configbase'] = 'Base value';
$string['configdirect'] = 'eqTD entered directly';
$string['configdirectshort'] = 'direct entry';
$string['configformula'] = 'Formula';
$string['configformula_help'] = 'Formula written with the variables, tables, fields and functions listed on this page. It is checked on submission: syntax, unknown identifiers, circular references.';
$string['configcaps'] = 'Caps per staff member';
$string['configcaps_help'] = 'One cap per line: identifier | label | condition on the line (optional) | cap formula. The formula may use "total", the sum of eqTD of the lines concerned.';
$string['configposition'] = 'Rank in computation order';
$string['formulahelp'] = 'What the formula can use';
$string['formulahelp_variables'] = 'Variables';
$string['formulahelp_tables'] = 'Tables (keys)';
$string['formulahelp_fields'] = 'Fields of the section';
$string['formulahelp_attributes'] = 'Staff member data';
$string['formulahelp_indicators'] = 'Indicators';
$string['formulahelp_functions'] = 'Functions';
$string['formulatest'] = 'Formula test bench';
$string['formulatest_help'] = 'Enter a formula and example values: the page shows the result and the detail of the calculation. Nothing is saved.';
$string['formulaexamples'] = 'Example values';
$string['formulaexamples_help'] = 'One value per line, written as identifier = value. Variables and tables of the current settings are already known.';
$string['formulacompute'] = 'Compute';
$string['configback'] = 'Back to the settings';
$string['calctrace'] = 'Calculation detail';
$string['calcresult'] = 'Result:';
$string['calcnoresult'] = 'No result:';
$string['calcempty'] = '(empty)';
$string['calcsubstitutions'] = 'Values used';
$string['calcidentifier'] = 'Identifier';
$string['calcvalue'] = 'Value';
$string['calclookups'] = 'Table lookups';
$string['calctable'] = 'Table';
$string['calckeys'] = 'Keys';
$string['calcnotfound'] = 'no row';
$string['configsimulate'] = 'Simulate and save';
$string['configsimulation'] = 'Simulation on the campaign';
$string['configsimulationresult'] = 'Included staff members: {$a->agents}. Staff members whose result would change: {$a->agentschanged}; lines concerned: {$a->lineschanged}; indicators changed: {$a->valueschanged}; total difference: {$a->totaldiff}.';
$string['configchanges'] = 'Changes in the draft ({$a})';
$string['configchange'] = 'Change';
$string['configchange_added'] = 'added';
$string['configchange_removed'] = 'removed';
$string['configchange_modified'] = 'modified';
$string['configchange_reordered'] = 'moved';
$string['configrecalculation'] = 'The campaign is open for statements: a reason is required and saving triggers the recalculation of the campaign.';
$string['configsaveversion'] = 'Save this version';
$string['configversionsaved'] = 'Version {$a} of the settings saved.';
$string['configversions'] = 'Versions';
$string['configversion'] = 'Version';
$string['configversionnumber'] = 'Version {$a}';
$string['configversioncurrent'] = 'In force';
$string['configversionview'] = 'View';
$string['configdifferences'] = 'Differences';
$string['configexport'] = 'Export as JSON';
$string['configimport'] = 'Import settings';
$string['configimport_help'] = 'The JSON file replaces your draft; nothing applies before a version is saved, after simulation.';
$string['configimportpasted'] = 'Or pasted JSON content';
$string['configimportread'] = 'Read the settings';
$string['configimported'] = 'Settings imported into your draft. Check the simulation before saving.';

// Settings and formula errors.
$string['config:badid'] = 'Invalid identifier "{$a}": lower-case letters, digits and underscore, starting with a letter.';
$string['config:duplicateid'] = 'The identifier "{$a}" is already used on this page.';
$string['config:ambiguousid'] = 'The identifier "{$a}" designates several items (variable, staff member data, indicator or function).';
$string['config:realisednotinlist'] = 'List "{$a}": a value counted as done is not in the list.';
$string['config:variableempty'] = 'Variable "{$a}": the value is empty.';
$string['config:tablenokey'] = 'Table "{$a}": at least one key is needed.';
$string['config:tablerowkeys'] = 'Table "{$a->table}", row {$a->row}: the number of columns does not match the keys followed by a value.';
$string['config:fieldtype'] = 'Section "{$a->rubric}", field "{$a->field}": unknown type.';
$string['config:fieldlist'] = 'Section "{$a->rubric}", field "{$a->field}": the associated value list does not exist.';
$string['config:rubricbase'] = 'Section "{$a}": the base value must be a field of the section.';
$string['config:formulaerror'] = '{$a->owner}: {$a->message}';
$string['config:circular'] = 'Circular reference: {$a}.';
$string['formula:atposition'] = ' (character {$a})';
$string['formula:empty'] = 'The formula is empty.';
$string['formula:toolong'] = 'The formula is longer than {$a} characters.';
$string['formula:toodeep'] = 'The formula is nested too deeply.';
$string['formula:unknownchar'] = 'Unexpected character "{$a}".';
$string['formula:unclosedstring'] = 'Unclosed quotation mark.';
$string['formula:unexpected'] = 'Unexpected element "{$a}".';
$string['formula:expected'] = 'Missing "{$a}".';
$string['formula:incomplete'] = 'The formula is incomplete.';
$string['formula:unknownfunction'] = 'Unknown function "{$a}".';
$string['formula:unknownidentifier'] = 'Unknown identifier "{$a}".';
$string['formula:unknowntable'] = 'Unknown table "{$a}".';
$string['formula:argcount'] = 'Wrong number of arguments for the function {$a}.';
$string['formula:tablekeycount'] = 'Wrong number of keys for the table "{$a}".';
$string['formula:tablekeynotfound'] = 'No row of the table "{$a}" matches these keys.';
$string['formula:divisionbyzero'] = 'Division by zero.';
$string['formula:notanumber'] = 'Non-numeric value: "{$a}".';
$string['formula:missingvalues'] = 'Missing values: {$a}.';

// Referential errors.
$string['error:nocampaign'] = 'No campaign exists yet for this activity.';
$string['error:agentinvalid'] = 'Invalid staff member record. {$a}';
$string['error:agentquota'] = 'The quota must be between 0 and 100.';
$string['error:leavedates'] = 'The end of the leave cannot be before its start.';
$string['error:exclusionreason'] = 'Give the reason for the exclusion.';
$string['error:deptname'] = 'The department name is required.';
$string['error:deptduplicate'] = 'A department already has this name in the campaign.';
$string['error:deptheads'] = 'A department has at most {$a} heads.';
$string['error:deptsamehead'] = 'The two heads must be different people.';
$string['error:deptinuse'] = 'Staff members are assigned to this department: reassign them before deleting it.';
$string['error:importtype'] = 'Unknown import type.';
$string['error:importnofile'] = 'Upload a file or paste its content.';
$string['error:importunreadable'] = 'The file "{$a}" could not be read: accepted formats are xlsx and csv.';
$string['error:importempty'] = 'The file contains no data row.';
$string['error:importcolumntwice'] = 'This column is already assigned to another piece of data.';
$string['error:importalreadydone'] = 'This import has already been confirmed.';
$string['error:slelinegone'] = 'This SLE line no longer needs reconciliation.';
$string['error:namealreadyresolved'] = 'This name has already been matched.';
$string['error:aliasagentrequired'] = 'Choose the staff member to link this name to.';
$string['error:aliasempty'] = 'The name to match is empty once normalised.';
$string['error:configsection'] = 'Unknown settings page.';
$string['error:configitemgone'] = 'This item no longer exists in the settings.';
$string['error:configdeleteused'] = 'Deletion refused, the item is still used. {$a}';
$string['error:configinvalid'] = 'Invalid settings. {$a}';
$string['error:configjson'] = 'The content is not readable JSON settings.';
$string['error:configpreset'] = 'Parameter set not found.';
$string['error:confignochange'] = 'No change to save.';
$string['error:configreasonrequired'] = 'A reason is required once statements are open.';
$string['error:configstale'] = 'The settings were changed by someone else since you started: your version was not saved and does not overwrite theirs. Discard your draft, then redo your changes from the version in force.';

// Referential log actions and events.
$string['action_agent_created'] = 'Staff member added';
$string['action_agent_updated'] = 'Staff member updated';
$string['action_dept_created'] = 'Department added';
$string['action_dept_updated'] = 'Department updated';
$string['action_dept_deleted'] = 'Department deleted';
$string['action_config_saved'] = 'Settings version saved';
$string['action_import_completed'] = 'Import confirmed';
$string['action_name_resolved'] = 'Name matched';
$string['action_alias_deleted'] = 'Alias deleted';
$string['eventagentsaved'] = 'Staff member saved';
$string['eventconfigsaved'] = 'Settings version saved';
$string['eventimportcompleted'] = 'Import confirmed';
$string['eventnameresolved'] = 'Name matched';

// Referential privacy.
$string['privacy:metadata:ose_agent'] = 'Staff members of a campaign: identity, administrative situation and absences.';
$string['privacy:metadata:ose_agent:userid'] = 'Moodle account of the staff member.';
$string['privacy:metadata:ose_agent:lastname'] = 'Last name of the staff member.';
$string['privacy:metadata:ose_agent:firstname'] = 'First name of the staff member.';
$string['privacy:metadata:ose_agent:email'] = 'Email of the staff member.';
$string['privacy:metadata:ose_agent:hrid'] = 'HR identifier of the staff member.';
$string['privacy:metadata:ose_agent:status'] = 'Status of the staff member.';
$string['privacy:metadata:ose_agent:quota'] = 'Working time quota.';
$string['privacy:metadata:ose_agent:leavestart'] = 'Start of the leave or absence.';
$string['privacy:metadata:ose_agent:leaveend'] = 'End of the leave or absence.';
$string['privacy:metadata:ose_agent:exclusionreason'] = 'Reason for exclusion from the campaign.';
$string['privacy:metadata:ose_agent:usermodified'] = 'Author of the last change.';
$string['privacy:metadata:ose_alias'] = 'Name matching aliases.';
$string['privacy:metadata:ose_alias:agentid'] = 'Staff member the name is linked to.';
$string['privacy:metadata:ose_alias:usermodified'] = 'Author of the decision.';
$string['privacy:metadata:ose_config'] = 'Versions of the calculation settings.';
$string['privacy:metadata:ose_config:usermodified'] = 'Author of the version.';
$string['privacy:metadata:ose_config:reason'] = 'Reason entered by the author.';
$string['privacy:metadata:ose_config_draft'] = 'Drafts of the calculation settings.';
$string['privacy:metadata:ose_config_draft:userid'] = 'Author of the draft.';
$string['privacy:metadata:ose_config_draft:content'] = 'Content of the draft.';
$string['privacy:metadata:ose_import'] = 'File imports.';
$string['privacy:metadata:ose_import:userid'] = 'Author of the import.';
$string['privacy:metadata:ose_import:filename'] = 'Name of the uploaded file.';
$string['privacy:metadata:ose_import:report'] = 'Report of the import.';
$string['privacy:path:agent'] = 'Staff member record';
