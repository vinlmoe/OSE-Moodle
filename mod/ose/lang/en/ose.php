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
$string['adminsourcedefs'] = 'Expected sources';
$string['adminsourcedefs_desc'] = 'say who deposits which source and by when.';
$string['adminemails'] = 'Emails';
$string['adminemails_desc'] = 'customise the emails sent to depositors: opening, reminder, rejection, acceptance.';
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
$string['calcaggregates'] = 'Aggregates over the agent\'s lines';
$string['calcfunction'] = 'Aggregate';
$string['calccriteria'] = 'Criteria';
$string['calclines'] = 'Lines included';
$string['calcversion'] = 'Calculated with version {$a} of the parameters.';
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
$string['formula:circular'] = 'Circular reference: {$a}.';
$string['formula:toomanysteps'] = 'The calculation exceeds {$a} steps.';
$string['formula:typemismatch'] = 'Incompatible types: "{$a}" is not a number here.';
$string['formula:listnotallowed'] = 'A list ({$a}) can only be used in DANS and in aggregate criteria.';
$string['formula:unknownlist'] = 'Unknown list "{$a}": write LISTE("identifier").';
$string['formula:unknownlineattribute'] = 'Unknown line attribute "{$a}": write its name between quotes.';
$string['formula:aggregatenotallowed'] = 'The aggregate {$a} is only calculated for an agent (summary indicators), not for a line.';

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

// Source collection: expected sources.
$string['source'] = 'Source';
$string['sourcesof'] = 'Source collection — {$a}';
$string['sourcedefsof'] = 'Expected sources — {$a}';
$string['sourcedefs_help'] = 'An expected source says who deposits what, and by when. The depositor is a named person, or the heads of a department; they also need the capability to deposit.';
$string['sourcedefadd'] = 'Add an expected source';
$string['sourcedefedit'] = 'Edit an expected source';
$string['sourcedefsaved'] = 'Expected source "{$a}" saved.';
$string['sourcedefdeleted'] = 'Expected source "{$a}" deleted.';
$string['sourcedefdeleteconfirm'] = 'Delete the expected source "{$a}"? It has received no deposit.';
$string['sourcetype'] = 'Source type';
$string['sourcetype_help'] = 'The type sets the columns of the template and the checks of the analysis. It can no longer change once a deposit has been made.';
$string['sourcetitle'] = 'Title';
$string['sourcedepositor'] = 'Named depositor';
$string['sourcedepositor_help'] = 'Person in charge of depositing this source. You can also, or instead, entrust it to the heads of a department.';
$string['sourcedepositors'] = 'Depositors';
$string['sourcenodepositor'] = 'No depositor';
$string['sourcedept'] = 'Department whose heads deposit';
$string['sourcenodept'] = 'No department';
$string['sourcedeptheads'] = 'heads of {$a}';
$string['sourceduedate'] = 'Due date';
$string['sourcemandatory'] = 'Mandatory';
$string['sourceoptional'] = 'optional';
$string['sourcenone'] = 'No source is expected for this campaign.';
$string['sourcenomatch'] = 'No source matches these criteria.';
$string['sourcestatus_missing'] = 'To deposit';
$string['sourcestatus_late'] = 'Late';
$string['sourcestatus_draft'] = 'Draft';
$string['sourcestatus_submitted'] = 'Deposited, analysis in progress';
$string['sourcestatus_checked'] = 'To check';
$string['sourcestatus_accepted'] = 'Accepted';
$string['sourcestatus_rejected'] = 'Rejected';
$string['sourcestatus_replaced'] = 'Replaced';
$string['sourceremind'] = 'Remind';
$string['sourceremindall'] = 'Remind the {$a} pending sources';
$string['sourceremindconfirm'] = 'Send a reminder to the depositors of: {$a}?';
$string['sourcereminded'] = '{$a} reminder(s) sent.';
$string['sourceremindnone'] = 'No source to remind: a reminder is only possible during the collection, for a source with no current deposit.';
$string['pendingactions'] = 'Pending actions';
$string['pendingbatches'] = 'Check {$a} deposit(s)';
$string['countsourcestocheck'] = 'Deposits to check';

// Source collection: deposit.
$string['mydepositsfor'] = 'My deposits — {$a}';
$string['depositsclosed'] = 'Deposits are not open: the campaign is in the "{$a}" state.';
$string['depositaction'] = 'Deposit';
$string['depositfix'] = 'Fix';
$string['depositreport'] = 'View the report';
$string['depositfixfile'] = 'Deposit a corrected file';
$string['depositagain'] = 'Deposit a new version';
$string['depositof'] = 'Deposit — {$a}';
$string['depositgridof'] = 'Enter or correct online — {$a}';
$string['depositcolumns'] = 'Expected columns (* mandatory): {$a}.';
$string['depositgrid'] = 'Enter or correct online';
$string['depositgrid_help'] = 'The grid shows the rows already deposited. Correct a cell, tick "Delete" to remove a row, fill in the empty rows to add some, then "Save and check". Nothing is deposited before "Deposit"; the previous deposit remains available.';
$string['depositattachments'] = 'Attachments';
$string['depositattachments_help'] = 'Unstructured documents that come with the deposit: signed timesheet, schedule. They are kept with the deposit and are not analysed.';
$string['depositmissingcolumns'] = 'Mandatory columns not recognised in the file: {$a}. Map each one to a column of the file; if the file does not contain them, cancel and deposit a complete file.';
$string['depositpreview_help'] = 'Rows ready: {$a->create}. Names to match: {$a->unmatched}. Out of scope or ignored: {$a->unchanged}. Anomalies: {$a->error}. Nothing has been deposited yet.';
$string['depositline_create'] = 'Ready';
$string['depositline_unchanged'] = 'Out of scope';
$string['depositline_unmatched'] = 'To match';
$string['depositline_error'] = 'Anomaly';
$string['depositconfirm'] = 'Deposit this file';
$string['depositdone'] = 'Deposit saved. Here is its analysis report.';
$string['gridadd'] = 'Add rows';
$string['gridsubmit'] = 'Deposit';
$string['griddraftsaved'] = 'Draft saved and checked. Nothing has been deposited yet.';
$string['error:gridempty'] = 'Enter at least one row before depositing.';
$string['error:sourcenodepositor'] = 'Name a depositor or a department.';
$string['error:sourcetype'] = 'Unknown source type: {$a}.';
$string['error:sourcedeftypelocked'] = 'The type of a source can no longer change once a deposit has been made.';
$string['error:sourcedefhasbatches'] = 'This source has received deposits: it cannot be deleted.';
$string['error:batchstate'] = 'This deposit is no longer a draft.';
$string['error:batchstatechanged'] = 'This deposit is no longer in the "To check" state: someone else has already handled it, or it has been replaced.';

// Source collection: analysis report.
$string['batchreportof'] = 'Analysis report — {$a}';
$string['batchdepositedby'] = 'Deposited by {$a->user} on {$a->date} ({$a->origin}).';
$string['batchorigin_file'] = 'file';
$string['batchorigin_grid'] = 'online entry';
$string['batchrejectedbecause'] = 'Deposit rejected. Reason: {$a}';
$string['batchreplacedby'] = 'This deposit has been replaced by a more recent one: view its report.';
$string['batchanalysispending'] = 'The analysis of this deposit is in progress. Reload the page in a few minutes.';
$string['batchisdraft'] = 'This deposit is a draft: nothing has been deposited yet.';
$string['batchfile'] = 'Deposited file: {$a}';
$string['batchattachments'] = 'Attachments: {$a}';
$string['batchcounters'] = 'Report counters';
$string['batchcount_rows'] = 'Rows read in the deposit';
$string['batchcount_lines'] = 'Lines produced';
$string['batchcount_ok'] = 'Lines without anomaly';
$string['batchcount_anomaly'] = 'Anomalies';
$string['batchcount_unmatched'] = 'Names to match';
$string['batchcount_external'] = 'Out-of-scope people';
$string['batchcount_ignored'] = 'Ignored names';
$string['batchcount_outofperiod'] = 'Lines outside the academic year';
$string['batchcount_nodate'] = 'Lines without a date';
$string['batchunmatchedhint'] = '{$a} name(s) to match: handle them, then run the analysis again.';
$string['batchlinesissues'] = 'Lines to review';
$string['batchlinesall'] = 'All lines';
$string['batchshowall'] = 'Show all lines';
$string['batchshowissues'] = 'Show only the lines to review';
$string['batchnoissue'] = 'No line to review.';
$string['batchnolines'] = 'No line.';
$string['batchsheet'] = 'Sheet';
$string['batchperson'] = 'Person';
$string['batchreason'] = 'Reason';
$string['batchcontent'] = 'Content';
$string['batchhistory'] = 'Successive deposits';
$string['batchdeposited'] = 'Deposited on';
$string['batchdepositor'] = 'Depositor';
$string['batchthisone'] = 'This report';
$string['batchcontrol'] = 'Check';
$string['batchaccept'] = 'Accept the deposit';
$string['batchreject'] = 'Reject the deposit';
$string['batchreanalyse'] = 'Run the analysis again';
$string['batchacceptconfirm'] = 'Accept the deposit of "{$a}"? The depositor is notified.';
$string['batchreanalyseconfirm'] = 'Run the analysis of the deposit of "{$a}" again? Its lines are recomputed, with the names matched since.';
$string['batchreject_help'] = 'The deposit of "{$a}" will be rejected and the depositor will receive your reason. They will be able to deposit a corrected version.';
$string['batchrejectreason'] = 'Reason for rejection';
$string['batchrejectreason_help'] = 'Say precisely what must be fixed: this text is sent to the depositor.';
$string['batchaccepted'] = 'Deposit of "{$a}" accepted.';
$string['batchrejected'] = 'Deposit of "{$a}" rejected.';
$string['batchreanalysed'] = 'Analysis of the deposit of "{$a}" run again.';
$string['linestatus_ok'] = 'No anomaly';
$string['linestatus_anomaly'] = 'Anomaly';
$string['linestatus_unmatched'] = 'Name to match';
$string['linestatus_external'] = 'Out of scope';
$string['linestatus_ignored'] = 'Ignored';
$string['lineoutofperiod'] = 'Out of period';
$string['sourceoutofperiod'] = 'Date outside the academic year: the line is set apart, not rejected.';
$string['sourceunmatched'] = 'Name not recognised: it is waiting in the queue of names to match.';
$string['sourceanomaly:required'] = 'Mandatory field empty: {$a}.';
$string['sourceanomaly:number'] = '{$a->field}: "{$a->value}" is not a number.';
$string['sourceanomaly:date'] = '{$a->field}: "{$a->value}" is not a readable date (DD/MM/YYYY).';
$string['sourceanomaly:choice'] = '{$a->field}: "{$a->value}" is not a value of the list.';
$string['sourceanomaly:bool'] = '{$a->field}: "{$a->value}" is neither yes nor no.';
$string['sourceanomaly:dateorder'] = 'The end date is before the start date.';
$string['sourceanomaly:duplicate'] = 'Duplicate of row {$a}.';
$string['sourceanomaly:split'] = 'The row mixes several hour types: give as many volumes as types, separated by a slash (for example "2/1").';
$string['sourceanomaly:nohours'] = 'No hours column is filled in.';
$string['sourceanomaly:nojury'] = 'No jury member is given.';
$string['sourceanomaly:nopeople'] = 'Neither attendees, nor invitees, nor staff member: the row names nobody.';
$string['sourcebool:yes'] = 'oui|o|yes|y|1|x|vrai|true';
$string['sourcebool:no'] = 'non|n|no|0|faux|false';

// Source types.
$string['sourcetype:s1'] = 'Teaching outside the timetable';
$string['sourcetype:s1_help'] = 'Masters, partner schools, off-site teaching. A row mixing two hour types is written with both types and both volumes separated by a slash: it is split so that each type keeps its coefficient. A volume already expressed in TD equivalent is deposited as type TD, with the comment "volume given in eqTD".';
$string['sourcetype:s2'] = 'Clinical schedule of a unit';
$string['sourcetype:s2_help'] = 'All sheets of the workbook are read. An hour type left empty takes the default value of the settings. A yearly count without dates is allowed: its rows carry a technical date.';
$string['sourcetype:s3'] = 'Continuing education';
$string['sourcetype:s3_help'] = 'Hours are deposited in one column per hour type: each filled column gives a line.';
$string['sourcetype:s4'] = 'Theses and defences';
$string['sourcetype:s4_help'] = 'Each role given (supervisor or first assessor, chair, jury members) gives a supervision line. Several members are separated by a comma.';
$string['sourcetype:s5'] = 'Supervisions';
$string['sourcetype:s5_help'] = 'Reference teachers, tutoring, internships, apprentices, residents, prior learning validation, juries. The supervision type is a value of the list in the settings.';
$string['sourcetype:s6'] = 'Calendar of bodies';
$string['sourcetype:s6_help'] = 'One row per session: body, date, place and duration in hours. People are given by the membership of bodies.';
$string['sourcetype:s7'] = 'Membership of bodies and working groups';
$string['sourcetype:s7_help'] = 'One row per member. Assemblies that address all staff members of a campus by default have no list to deposit.';
$string['sourcetype:s8'] = 'Department or working group meetings';
$string['sourcetype:s8_help'] = 'One row per meeting, with the list of attendees or the list of invitees, separated by commas. Variant: one row per staff member with a total of hours over a period, without a date.';
$string['sourcetype:s9'] = 'Course offering (coordination)';
$string['sourcetype:s9_help'] = 'One row per module, with its student hours and its coordinator(s), separated by commas.';
$string['sourcetype:s10'] = 'Mission letters';
$string['sourcetype:s10_help'] = 'One row per mission: staff member, mission and TD equivalents granted.';
$string['sourcetype:s11'] = 'Educational visits and trips';
$string['sourcetype:s11_help'] = 'One row per visit or trip organised, with its number of half-days.';
$string['sourcetype:s12'] = 'Working group members without dated meeting';
$string['sourcetype:s12_help'] = 'One row per member. The duration stays empty and attendance is to be confirmed by the staff member in their declaration.';

// Source fields: template column headings and recognised variants.
$string['sourcefield:agent'] = 'Staff member';
$string['sourcefieldalias:agent'] = 'agent|enseignant|intervenant|nom|nom prenom|nom de l enseignant|teacher|name';
$string['sourcefield:cursus'] = 'Programme';
$string['sourcefieldalias:cursus'] = 'cursus|formation|programme';
$string['sourcefield:module'] = 'Module';
$string['sourcefieldalias:module'] = 'module|ue|unite d enseignement|matiere';
$string['sourcefield:title'] = 'Title';
$string['sourcefieldalias:title'] = 'intitule|libelle|sujet|titre';
$string['sourcefield:date'] = 'Date';
$string['sourcefieldalias:date'] = 'date|date de debut|debut|jour|date de soutenance';
$string['sourcefield:dateend'] = 'End date';
$string['sourcefieldalias:dateend'] = 'date de fin|fin';
$string['sourcefield:hours'] = 'Hours';
$string['sourcefieldalias:hours'] = 'heures|nombre d heures|nb heures|volume|volume horaire|duree';
$string['sourcefield:hourtype'] = 'Hour type';
$string['sourcefieldalias:hourtype'] = 'type d heure|type|type d heures|nature';
$string['sourcefield:context'] = 'Counting context';
$string['sourcefieldalias:context'] = 'contexte de decompte|contexte|decompte';
$string['sourcefield:travelhours'] = 'Travel hours';
$string['sourcefieldalias:travelhours'] = 'heures de deplacement|deplacement|trajet';
$string['sourcefield:comment'] = 'Comment';
$string['sourcefieldalias:comment'] = 'commentaire|commentaires|remarque|remarques|observation';
$string['sourcefield:activity'] = 'Activity';
$string['sourcefieldalias:activity'] = 'activite|activite clinique|poste';
$string['sourcefield:service'] = 'Clinical unit';
$string['sourcefieldalias:service'] = 'service clinique|service|rattachement';
$string['sourcefield:training'] = 'Training';
$string['sourcefieldalias:training'] = 'formation|stage|session';
$string['sourcefield:funder'] = 'Funder';
$string['sourcefieldalias:funder'] = 'financeur|financement|organisme';
$string['sourcefield:paidelsewhere'] = 'Paid elsewhere';
$string['sourcefieldalias:paidelsewhere'] = 'remuneree par ailleurs|remuneree|remuneration|paye par ailleurs';
$string['sourcefield:student'] = 'Student';
$string['sourcefieldalias:student'] = 'etudiant|etudiante|etudiants|candidat|doctorant|nom de l etudiant';
$string['sourcefield:director'] = 'Supervisor or first assessor';
$string['sourcefieldalias:director'] = 'directeur ou 1er assesseur|directeur|directeur de these|1er assesseur|premier assesseur|encadrant';
$string['sourcefield:president'] = 'Chair';
$string['sourcefieldalias:president'] = 'president|president du jury|presidente';
$string['sourcefield:members'] = 'Jury members';
$string['sourcefieldalias:members'] = 'membres du jury|jury|membres|assesseurs';
$string['sourcefield:supervisiontype'] = 'Supervision type';
$string['sourcefieldalias:supervisiontype'] = 'type d encadrement|encadrement|type';
$string['sourcefield:count'] = 'Count';
$string['sourcefieldalias:count'] = 'nombre|nb|quantite|nombre d etudiants';
$string['sourcefield:instance'] = 'Body';
$string['sourcefieldalias:instance'] = 'instance|instance ou groupe|groupe de travail|conseil|commission';
$string['sourcefield:place'] = 'Place';
$string['sourcefieldalias:place'] = 'lieu|site|salle|campus';
$string['sourcefield:duration'] = 'Duration in hours';
$string['sourcefieldalias:duration'] = 'duree en heures|duree|heures|nombre d heures';
$string['sourcefield:meetingstatus'] = 'Status in the meeting';
$string['sourcefieldalias:meetingstatus'] = 'statut en reunion|statut|qualite|role';
$string['sourcefield:campus'] = 'Campus';
$string['sourcefieldalias:campus'] = 'campus|site';
$string['sourcefield:meeting'] = 'Meeting';
$string['sourcefieldalias:meeting'] = 'reunion|intitule|objet|reunion de departement|groupe de travail';
$string['sourcefield:present'] = 'Attendees';
$string['sourcefieldalias:present'] = 'presents|present|liste des presents|participants';
$string['sourcefield:invited'] = 'Invitees';
$string['sourcefieldalias:invited'] = 'convoques|convoque|liste des convoques|invites';
$string['sourcefield:period'] = 'Period';
$string['sourcefieldalias:period'] = 'periode|semestre|trimestre';
$string['sourcefield:year'] = 'Year';
$string['sourcefieldalias:year'] = 'annee|annee d etude|niveau|promotion';
$string['sourcefield:semester'] = 'Semester';
$string['sourcefieldalias:semester'] = 'semestre|sem';
$string['sourcefield:studenthours'] = 'Student hours';
$string['sourcefieldalias:studenthours'] = 'heures etudiantes|heures etudiant|volume etudiant|heures maquette';
$string['sourcefield:responsible'] = 'Coordinator(s)';
$string['sourcefieldalias:responsible'] = 'responsable s|responsable|responsables|coordinateur|coordonnateur';
$string['sourcefield:mission'] = 'Mission';
$string['sourcefieldalias:mission'] = 'mission|lettre de mission|objet';
$string['sourcefield:eqtd'] = 'eqTD granted';
$string['sourcefieldalias:eqtd'] = 'eqtd accordes|eqtd|heqtd|equivalent td|decharge';
$string['sourcefield:halfdays'] = 'Number of half-days';
$string['sourcefieldalias:halfdays'] = 'nombre de demi journees|demi journees|nb demi journees';
$string['sourcefield:group'] = 'Group';
$string['sourcefieldalias:group'] = 'groupe|groupe de travail|gt';
$string['sourcefield:hoursof'] = 'Hours {$a}';

// Emails.
$string['adminemails_help'] = 'Texts sent to depositors. A customised text replaces the default one for the whole instance, in all languages. Automatic reminders are sent before each due date, at the delays set by the site administrator; a reminder is never sent twice for the same due date.';
$string['mailtype'] = 'Email';
$string['mailtype_opening'] = 'Opening of the collection';
$string['mailtype_reminder'] = 'Reminder before the due date';
$string['mailtype_rejected'] = 'Deposit rejected';
$string['mailtype_accepted'] = 'Deposit accepted';
$string['mailsubject'] = 'Subject';
$string['mailbody'] = 'Body';
$string['mailplaceholders'] = 'Placeholders';
$string['mailplaceholder_firstname'] = 'first name of the recipient';
$string['mailplaceholder_lastname'] = 'last name of the recipient';
$string['mailplaceholder_campaign'] = 'campaign';
$string['mailplaceholder_source'] = 'title of the source';
$string['mailplaceholder_sources'] = 'list of the sources of the recipient, with their due date';
$string['mailplaceholder_duedate'] = 'due date of the source';
$string['mailplaceholder_reason'] = 'reason for rejection';
$string['mailplaceholder_url'] = 'address of the page to open';
$string['mailedit'] = 'Edit the "{$a}" email';
$string['mailsaved'] = '"{$a}" email saved.';
$string['mailcustom'] = 'Customised';
$string['maildefault'] = 'Default';
$string['mailresetaction'] = 'Back to the default text';
$string['mailresetconfirm'] = 'Go back to the default text of the "{$a}" email? Your customised text is erased.';
$string['mailreset'] = '"{$a}" email back to the default text.';
$string['mail:opening:subject'] = '{campaign}: the source collection is open';
$string['mail:opening:body'] = 'Hello {firstname},

The source collection of the {campaign} campaign is open. You are in charge of depositing:
{sources}

Your deposits: {url}';
$string['mail:reminder:subject'] = '{campaign}: "{source}" is expected by {duedate}';
$string['mail:reminder:body'] = 'Hello {firstname},

The source "{source}" of the {campaign} campaign has not been deposited yet. Its due date is {duedate}.

Your deposits: {url}';
$string['mail:rejected:subject'] = '{campaign}: your deposit "{source}" needs fixing';
$string['mail:rejected:body'] = 'Hello {firstname},

Your deposit "{source}" has been rejected. Reason:
{reason}

The analysis report and the deposit of a corrected version: {url}';
$string['mail:accepted:subject'] = '{campaign}: your deposit "{source}" is accepted';
$string['mail:accepted:body'] = 'Hello {firstname},

Your deposit "{source}" has been accepted. Thank you.

Its analysis report: {url}';
$string['messageprovider:depositnotice'] = 'Source collection: opening, reminders and decisions on your deposits';
$string['task:sendnotifications'] = 'Reminders and emails of the source collection';
$string['task:analysebatch'] = 'Analysis of a large deposit';
$string['reminderdays'] = 'Reminders before the due date';
$string['reminderdays_desc'] = 'Numbers of days before the due date of a source at which a reminder is sent to its depositors, separated by commas.';
$string['analysisthreshold'] = 'Deferred analysis threshold';
$string['analysisthreshold_desc'] = 'Above this number of rows, a deposit is analysed by a background task rather than in the page.';

// Source collection: log actions, events, privacy.
$string['action_batch_submitted'] = 'Source deposited';
$string['action_batch_checked'] = 'Deposit analysed';
$string['action_batch_accepted'] = 'Deposit accepted';
$string['action_batch_rejected'] = 'Deposit rejected';
$string['action_sourcedef_created'] = 'Expected source added';
$string['action_sourcedef_updated'] = 'Expected source edited';
$string['action_sourcedef_deleted'] = 'Expected source deleted';
$string['action_mail_template_saved'] = 'Email customised';
$string['action_mail_template_reset'] = 'Email back to the default text';
$string['action_sources_reminded'] = 'Depositors reminded';
$string['eventbatchsubmitted'] = 'Source deposited';
$string['eventbatchchecked'] = 'Deposit analysed';
$string['eventbatchaccepted'] = 'Deposit accepted';
$string['eventbatchrejected'] = 'Deposit rejected';
$string['privacy:metadata:ose_source_batch'] = 'Source deposits.';
$string['privacy:metadata:ose_source_batch:userid'] = 'Depositor.';
$string['privacy:metadata:ose_source_batch:filename'] = 'Name of the deposited file.';
$string['privacy:metadata:ose_source_batch:content'] = 'Deposited rows.';
$string['privacy:metadata:ose_source_batch:rejectreason'] = 'Reason for rejection.';
$string['privacy:metadata:ose_source_batch:decidedby'] = 'Manager who accepted or rejected the deposit.';
$string['privacy:metadata:ose_source_batch:timesubmitted'] = 'Date of the deposit.';
$string['privacy:metadata:ose_source_line'] = 'Lines of source deposits.';
$string['privacy:metadata:ose_source_line:agentid'] = 'Staff member the line is about.';
$string['privacy:metadata:ose_source_line:rawname'] = 'Name as written in the source.';
$string['privacy:metadata:ose_source_line:data'] = 'Content of the line.';
$string['privacy:metadata:ose_notification'] = 'Collection emails sent to depositors.';
$string['privacy:metadata:ose_notification:userid'] = 'Recipient.';
$string['privacy:metadata:ose_notification:type'] = 'Kind of email.';
$string['privacy:metadata:ose_notification:timesent'] = 'Date sent.';
$string['privacy:metadata:ose_mail_template'] = 'Customised email texts.';
$string['privacy:metadata:ose_mail_template:usermodified'] = 'Author of the last change.';
$string['privacy:metadata:ose_mail_template:timemodified'] = 'Date of the last change.';
$string['privacy:metadata:core_files'] = 'Deposited files and their attachments are stored by the files subsystem.';
$string['privacy:metadata:core_message'] = 'Collection emails are sent through the messaging subsystem.';
$string['privacy:path:deposits'] = 'Source deposits';
$string['privacy:path:notifications'] = 'Emails received';

// Connectors.
$string['adminconnectors'] = 'Connectors';
$string['adminconnectors_desc'] = 'timetable, publications, directory: status, test and synchronisation.';
$string['connectorsof'] = 'Connectors — {$a}';
$string['connectors_help'] = 'A connector fetches a source from a service. Each synchronisation creates a batch, checked then accepted or rejected like a deposit: nothing is written to the declarations. If the service does not answer, the last valid response is used and you are warned.';
$string['connector:hyperplanning'] = 'Timetable (Hyperplanning)';
$string['connector:hyperplanning_desc'] = 'Timetable sessions, through the web service or, failing that, the "Extraction HP" file. Each session is classified by the rules of the campaign.';
$string['connector:hal'] = 'Publications (HAL)';
$string['connector:hal_desc'] = 'Articles of the institution\'s collection, attributed to the staff members whose name appears among the authors.';
$string['connector:directory'] = 'Directory';
$string['connector:directory_desc'] = 'Moodle accounts provide identity and email. HR data comes from the file import, unless an automated export is plugged in.';
$string['connectorstatus_notconfigured'] = 'Not configured';
$string['connectorstatus_never'] = 'Never synchronised';
$string['connectorstatus_ok'] = 'Up to date';
$string['connectorstatus_cache'] = 'Service unavailable, cache used';
$string['connectorstatus_failed'] = 'Failed';
$string['connectorlastsuccess'] = 'Last successful synchronisation';
$string['connectorlastfailure'] = 'Last failure';
$string['connectorcacheage'] = 'Cache age';
$string['connectornocache'] = 'No cached response';
$string['connectortest'] = 'Test the connection: {$a}';
$string['connectorsync'] = 'Synchronise now: {$a}';
$string['connectortest:http'] = 'The service answered (HTTP code {$a}).';
$string['connectortest:hal'] = 'The service answered: {$a} document(s) in the collection.';
$string['connectorsync:created'] = 'Synchronisation done: a batch was created and awaits your review.';
$string['connectorsync:createdcache'] = 'The service did not answer ({$a}): a batch was created from the last valid cached response.';
$string['connectorsync:unchanged'] = 'Synchronisation done: nothing changed since the current batch, no batch was created.';
$string['connectorsync:unchangedcache'] = 'The service did not answer ({$a}): the last valid cached response is already that of the current batch.';
$string['connectorsync:failed'] = 'Synchronisation impossible: {$a} No earlier response is available.';
$string['connectorcachewarning'] = 'The service did not answer the last synchronisation ({$a->message}). The data shown comes from the cache, {$a->age} old.';
$string['connectorlink:hprules'] = 'Classification rules';
$string['connectorlink:hpcontrols'] = 'Timetable checks';
$string['connectorlink:halreview'] = 'Publications to check and settings';
$string['connectorlink:importsle'] = 'SLE file import';
$string['connectorlink:batch'] = 'Current batch';
$string['connectorlink:hpfile'] = 'Deposit the "Extraction HP" file';
$string['connectorerror:notconfigured'] = 'This connector is not configured in the site administration.';
$string['connectorerror:unreachable'] = 'The service does not answer.';
$string['connectorerror:http'] = 'The service answered with an error (HTTP code {$a}).';
$string['connectorerror:invalid'] = 'The response of the service does not have the expected form.';
$string['connectorerror:hpoperations'] = 'The operations of the timetable web service are not yet defined for this institution: deposit the "Extraction HP" file.';
$string['error:connectorunknown'] = 'Unknown connector.';
$string['batchorigin_connector'] = 'connector';
$string['linestatus_tocheck'] = 'To check';

// Connectors: timetable classification rules.
$string['hprules'] = 'Classification rules';
$string['hprulesof'] = 'Timetable classification rules — {$a}';
$string['hprules_help'] = 'Rules are applied in order. For the hour type, the programme and the context, the first rule that recognises the session decides; exclusions and flags add up; promotion rules come last. The counter tells how many sessions of the current batch each rule classified.';
$string['hpruleadd'] = 'Add a rule';
$string['hpruleedit'] = 'Edit a rule';
$string['hprulename'] = 'Rule';
$string['hpruleeffect'] = 'Effect';
$string['hpruleeffect_help'] = 'What the rule sets when it recognises a session. The promotion rule gives a type depending on whether the audience is the whole year group in a single room, or not.';
$string['hpruleeffect_type'] = 'Hour type';
$string['hpruleeffect_cursus'] = 'Programme';
$string['hpruleeffect_context'] = 'Context';
$string['hpruleeffect_exclude'] = 'Exclusion';
$string['hpruleeffect_signal'] = 'Flag';
$string['hpruleeffect_promotion'] = 'Whole year group';
$string['hprulefields'] = 'Tested fields';
$string['hprulepattern'] = 'Expression';
$string['hprulepattern_help'] = 'Regular expression, case-insensitive, searched in the tested fields. Empty: the rule applies to every session ("otherwise" rule). For a promotion rule, the expression tells how a group is written in the audience.';
$string['hprulevalue'] = 'Value';
$string['hprulevalue_help'] = 'Hour type, programme or context given to the session; reason for the exclusion; label of the flag. For a promotion rule: type given when the year group is whole.';
$string['hprulealtvalue'] = 'Type when the year group is not whole';
$string['hprulescopetypes'] = 'Hour types concerned (comma-separated)';
$string['hprulescopecursus'] = 'Programmes concerned (comma-separated)';
$string['hpruleenabled'] = 'Rule enabled';
$string['hprulesimulate'] = 'Simulate';
$string['hprulesave'] = 'Save the rule';
$string['hprulesaved'] = 'Rule "{$a}" saved. It will apply at the next synchronisation or the next deposit of the file.';
$string['hprulesavedapplied'] = 'Rule "{$a}" saved. The current batch was reclassified.';
$string['hprulesapplied'] = 'Rules updated. The current batch was reclassified.';
$string['hprulesupdated'] = 'Rules updated. They will apply at the next synchronisation or the next deposit of the file.';
$string['hprulesimulation'] = 'Simulation';
$string['hprulesimulationempty'] = 'No current timetable batch: there is nothing to simulate.';
$string['hprulesimulationresult'] = 'Out of {$a->total} session(s) of the current batch, this rule would change the hour type of {$a->typechanged}, the programme of {$a->cursuschanged}, and {$a->countedchanged} would enter or leave the count. Nothing is saved yet.';
$string['hprulesimulationsample'] = 'Sample of the sessions that would change';
$string['hprulebefore'] = 'Before';
$string['hpruleafter'] = 'After';
$string['hpruledeleteconfirm'] = 'Delete the rule "{$a}"?';
$string['hprulepresetconfirm'] = 'Load the rule set "{$a->preset}"? It replaces the {$a->count} rule(s) of the campaign.';
$string['hprulepreset'] = 'Load the rule set {$a}';
$string['hprulesnone'] = 'No rule: sessions are not classified. Load the delivered set or add a rule.';
$string['hpruleorder'] = 'Order';
$string['hprulehits'] = 'Sessions classified';
$string['hprulealways'] = 'Every session';
$string['hprulestatus_enabled'] = 'Enabled';
$string['hprulestatus_disabled'] = 'Disabled';
$string['error:hprulepattern'] = 'This regular expression is not valid.';
$string['error:hprulefields'] = 'Tick at least one field to test.';
$string['error:hpruleinvalid'] = 'Rule refused: {$a}';
$string['error:hprulefile'] = 'This rule set cannot be read.';
$string['error:hpruleunknown'] = 'Unknown rule or action.';
$string['hpreject:date'] = 'Date not extracted';
$string['hpreject:duration'] = 'Duration not usable';
$string['hpreject:slot'] = 'Slot without a time';

// Connectors: timetable checks.
$string['hpcontrols'] = 'Timetable checks';
$string['hpcontrolsof'] = 'Timetable checks — {$a}';
$string['hpcontrolsnone'] = 'No timetable batch for this campaign: synchronise the connector or deposit the extraction file.';
$string['hpcontrolempty'] = 'Nothing to report.';
$string['hpcontrol_expanded'] = 'Expanded periods';
$string['hpcontrol_expanded_help'] = 'Rows that covered a period, expanded into one session a week: what the row said, and what it became, per staff member.';
$string['hpcontrol_rejected'] = 'Rows not kept';
$string['hpcontrol_rejected_help'] = 'Rows of the extraction that give no session, with their reason.';
$string['hpcontrol_multiple'] = 'Several teachers';
$string['hpcontrol_multiple_help'] = 'Sessions with several teachers: each receives the whole session, marked as co-teaching.';
$string['hpcontrol_overlaps'] = 'Overlaps';
$string['hpcontrol_overlaps_help'] = 'Different sessions of the same staff member, on the same day and the same slot.';
$string['hpcontrol_unmatched'] = 'Unrecognised teachers';
$string['hpcontrol_unmatched_help'] = 'Names that match no staff member of the campaign: they wait in "Names to match".';
$string['hpcontrol_summer'] = 'Summer clinical sessions';
$string['hpcontrol_summer_help'] = 'Sessions of the hour type and the period named by the settings. They are only flagged to the validator: no particular rule is applied to them here.';
$string['hpcontrol_signalled'] = 'Flagged uncounted sessions';
$string['hpcontrol_signalled_help'] = 'Uncounted sessions picked up by a flag rule, for staff members of the statuses named by the settings. They are only flagged to the validator.';
$string['hpcolumn_agent'] = 'Staff member';
$string['hpcolumn_period'] = 'Period of the row';
$string['hpcolumn_subject'] = 'Subject';
$string['hpcolumn_duration'] = 'Duration of the row';
$string['hpcolumn_sessions'] = 'Sessions obtained';
$string['hpcolumn_hours'] = 'Hours';
$string['hpcolumn_line'] = 'Row';
$string['hpcolumn_reason'] = 'Reason';
$string['hpcolumn_slot'] = 'Slot';
$string['hpcolumn_date'] = 'Date';
$string['hpcolumn_teachers'] = 'Teachers';
$string['hpcolumn_subjects'] = 'Sessions';
$string['hpcolumn_name'] = 'Name';
$string['hpcolumn_signal'] = 'Flag';

// Connectors: publications.
$string['halreview'] = 'Publications to check';
$string['halreviewof'] = 'Publications — {$a}';
$string['halreview_help'] = 'The publications requested are those produced since {$a}. Those found only by the per-author query are proposed below: they count for the staff member only if you keep them.';
$string['haltocheck'] = 'To check: {$a}';
$string['haltochecknone'] = 'No publication to check.';
$string['halaction_confirmed'] = 'Keep';
$string['halaction_dismissed'] = 'Dismiss';
$string['haldecision_confirmed'] = 'Publication kept.';
$string['haldecision_dismissed'] = 'Publication dismissed.';
$string['haloptions'] = 'Settings for this campaign';
$string['halstartdate'] = 'Publications produced since';
$string['halstartdate_help'] = 'Leave empty for the default: 1 January, the number of years set in the site administration before the start of the campaign.';
$string['halalwaysagents'] = 'Staff members always checked by author';
$string['halalwaysagents_help'] = 'For these staff members, the per-author query is made at every synchronisation, even if they already have publications in the collection.';

// Connectors: source types and fields.
$string['sourcetype:c1'] = 'Timetable';
$string['sourcetype:c1_help'] = '"Extraction HP" file: one row per session or per period. A period is expanded into one session a week. A row with no readable date, no usable duration or no time in the slot is not kept.';
$string['sourcetype:c2'] = 'Publications';
$string['sourcetype:c2_help'] = 'Publications taken from the open archive by the connector.';
$string['sourcefield:sessionid'] = 'Identifier';
$string['sourcefieldalias:sessionid'] = 'identifiant|identifiant source|id';
$string['sourcefield:hpduration'] = 'Duration';
$string['sourcefieldalias:hpduration'] = 'duree';
$string['sourcefield:hpperiod'] = 'From-To over the period';
$string['sourcefieldalias:hpperiod'] = 'du au sur la periode|du au|periode|date';
$string['sourcefield:slot'] = 'Slot';
$string['sourcefieldalias:slot'] = 'place|creneau|horaire';
$string['sourcefield:public'] = 'Audience';
$string['sourcefieldalias:public'] = 'public|publics|groupes';
$string['sourcefield:subject'] = 'Subject';
$string['sourcefieldalias:subject'] = 'matiere|matieres';
$string['sourcefield:teacher'] = 'Teacher';
$string['sourcefieldalias:teacher'] = 'enseignant|enseignants|intervenant|intervenants';
$string['sourcefield:room'] = 'Room / vehicle';
$string['sourcefieldalias:room'] = 'salle vehicule|salle|salles';
$string['sourcefield:memo'] = 'Memo';
$string['sourcefieldalias:memo'] = 'memo|commentaire';
$string['sourcefield:halid'] = 'HAL identifier';
$string['sourcefield:doi'] = 'DOI';
$string['sourcefield:authors'] = 'Authors';
$string['sourcefield:journal'] = 'Journal';
$string['sourcefield:agentid'] = 'Staff member identifier';
$string['sourcefield:agentname'] = 'Staff member';
$string['sourcefield:tocheck'] = 'To check';

// Connectors: site settings, tasks, log actions, events, privacy.
$string['settings:connectors'] = 'Connectors';
$string['settings:connectors_desc'] = 'Addresses and accounts of the services queried. What depends on the campaign is set in the module administration, "Connectors" page.';
$string['settings:hpurl'] = 'Timetable: web service address';
$string['settings:hpurl_desc'] = 'Address of the institution\'s Hyperplanning web service. Leave empty to use only the extraction file.';
$string['settings:hpuser'] = 'Timetable: technical account';
$string['settings:hpuser_desc'] = 'Login of the web service technical account.';
$string['settings:hppassword'] = 'Timetable: password';
$string['settings:hppassword_desc'] = 'Password of the technical account. It is never displayed or logged by the module.';
$string['settings:halurl'] = 'Publications: search interface address';
$string['settings:halurl_desc'] = 'Address of the open archive search interface, without the collection.';
$string['settings:halcollection'] = 'Publications: institution collection';
$string['settings:halcollection_desc'] = 'Code of the institution\'s collection in the open archive. While it is empty, the connector is not configured.';
$string['settings:haldoctype'] = 'Publications: document type';
$string['settings:haldoctype_desc'] = 'Document type requested from the archive. Empty: all types.';
$string['settings:halyearsback'] = 'Publications: years before the campaign';
$string['settings:halyearsback_desc'] = 'Publications are requested from 1 January of the start year of the campaign, minus this number of years. The date can be changed campaign by campaign.';
$string['task:synchyperplanning'] = 'Timetable synchronisation';
$string['task:synchal'] = 'Publications synchronisation';
$string['eventconnectorsynchronised'] = 'Connector synchronised';
$string['action_connector_synchronised'] = 'Connector synchronised';
$string['action_hprule_created'] = 'Classification rule added';
$string['action_hprule_updated'] = 'Classification rule edited';
$string['action_hprule_deleted'] = 'Classification rule deleted';
$string['action_hprule_enabled'] = 'Classification rule enabled';
$string['action_hprule_disabled'] = 'Classification rule disabled';
$string['action_hprule_moved'] = 'Classification rule moved';
$string['action_hprules_loaded'] = 'Classification rule set loaded';
$string['action_hal_options_saved'] = 'Publication settings saved';
$string['action_hal_publication_confirmed'] = 'Proposed publication kept';
$string['action_hal_publication_dismissed'] = 'Proposed publication dismissed';
$string['privacy:metadata:ose_hp_rule'] = 'Timetable classification rules.';
$string['privacy:metadata:ose_hp_rule:usermodified'] = 'Author of the last change.';
$string['privacy:metadata:ose_hp_rule:timemodified'] = 'Date of the last change.';
$string['privacy:metadata:hal'] = 'To look for the publications of a staff member, their name is sent to the search interface of the open archive.';
$string['privacy:metadata:hal:fullname'] = 'First name and last name of the staff member.';
$string['error:sourcenofile'] = 'This source is fed by a connector: it is not deposited here.';
$string['batchcount_tocheck'] = 'Proposals to check';

// Grille de saisie en ligne, réattribution des lignes.
$string['gridsavecheck'] = 'Save and check';
$string['griddiscard'] = 'Discard the draft';
$string['griddiscarded'] = 'Draft discarded: the grid shows the current deposit again.';
$string['gridpageof'] = 'Page {$a->page} of {$a->pages}';
$string['gridprevious'] = 'Previous page';
$string['gridnext'] = 'Next page';
$string['gridchanged'] = 'The deposit changed while you were editing (a new deposit, or a draft saved in another tab). Your last changes were not saved: the grid shows the current state.';
$string['gridunmatched'] = 'Name not recognised: "{$a}". Check the spelling or pick a suggested name.';
$string['griddateplaceholder'] = 'DD/MM/YYYY';
$string['gridcelllabel'] = '{$a->field}, row {$a->row}';
$string['griddeleterow'] = 'Delete row {$a}';
$string['gridrowshort'] = 'No.';
$string['griddelete'] = 'Delete';
$string['griddraftfrom'] = 'Draft in progress, saved on {$a}. Nothing is deposited until you click "Deposit".';
$string['gridcurrentfrom'] = 'The grid shows the {$a->count} row(s) of the deposit of {$a->date} ({$a->origin}).';
$string['gridissues'] = '{$a} row(s) have remarks, in red under the row. Fix them, or deposit anyway: the manager will see the remarks.';
$string['depositeditgrid'] = 'Correct or complete online';
$string['linereassigned'] = 'Line reassigned.';
$string['reassigntitle'] = 'Reassign lines';
$string['reassign_help'] = 'For a course or session assigned to the wrong person: search for the lines, tick them, choose who they belong to (one or several people). The decision is kept and applied again when the source is redeposited or synchronised, as long as the line does not change.';
$string['reassignsearch'] = 'Search';
$string['reassignwords'] = 'Search words';
$string['reassignsearch_placeholder'] = 'Title, module, name…';
$string['reassignperson'] = 'Person';
$string['reassignfrom'] = 'From';
$string['reassignto'] = 'To';
$string['reassignfound'] = '{$a} line(s) found.';
$string['reassignline'] = 'Line';
$string['reassignunmatched'] = 'not recognised';
$string['reassignedbadge'] = 'Reassigned';
$string['reassignchoice'] = 'Assign the selected lines';
$string['reassigntarget'] = 'Who do they belong to?';
$string['reassignreason'] = 'Reason';
$string['reassignkeepboth'] = 'Shared teaching: the line also stays with the original person (co-teaching)';
$string['reassignsubmit'] = 'Reassign…';
$string['reassignselectline'] = 'Select line: {$a}';
$string['reassigneveryone'] = 'Everyone';
$string['reassignnoagent'] = 'Name not recognised';
$string['reassignallsources'] = 'All sources';
$string['reassignnothing'] = 'No line matches the search.';
$string['reassigndecisions'] = 'Applied decisions, line by line';
$string['reassignfromto'] = 'Change';
$string['reassignfromtovalue'] = '{$a->from} → {$a->to}';
$string['reassignfromtoboth'] = '{$a->from} → {$a->from} and {$a->to}';
$string['reassignby'] = 'By';
$string['reassignundo'] = 'Undo';
$string['reassignundone'] = 'Reassignment undone: the line goes back to what the source says.';
$string['reassigndone'] = '{$a->count} line(s) assigned to {$a->agent}.';
$string['reassignconfirm'] = 'Assign {$a->count} line(s) to {$a->agent}? They will no longer count for the original person. With several people, each counts them as co-teaching. Reason: {$a->reason}';
$string['reassignconfirmboth'] = 'Add {$a->count} line(s) to {$a->agent}, as co-teaching with the original person? Reason: {$a->reason}';
$string['error:reassignnone'] = 'Select at least one line.';
$string['error:reassignnoagent'] = 'Choose at least one person the lines belong to.';
$string['action_lines_reassigned'] = 'Lines reassigned';
$string['action_line_reassign_undone'] = 'Reassignment undone';
$string['privacy:metadata:ose_line_reassign'] = 'Reassignments of source lines.';
$string['privacy:metadata:ose_line_reassign:fromagentid'] = 'Staff member the line was attributed to.';
$string['privacy:metadata:ose_line_reassign:toagentid'] = 'Staff member the line belongs to.';
$string['privacy:metadata:ose_line_reassign:rawname'] = 'Name as written in the source.';
$string['privacy:metadata:ose_line_reassign:summary'] = 'Summary of the line.';
$string['privacy:metadata:ose_line_reassign:reason'] = 'Reason for the reassignment.';
$string['privacy:metadata:ose_line_reassign:usermodified'] = 'Author of the reassignment.';

// Aides à la saisie et propositions de réattribution.
$string['gridsuggestions'] = '{$a} suggestion(s)';
$string['gridnosuggestion'] = 'No suggestion';
$string['reassignpersonsearch'] = 'Search for a person';
$string['reassigntarget_help'] = 'Type a name to filter. Several people: the line counts as co-teaching for each of them.';
$string['reassignselected'] = '{$a} line(s) ticked';
$string['reassignscope'] = 'Lines concerned';
$string['reassignscopechecked'] = 'The lines ticked on this page';
$string['reassignscopeall'] = 'All the lines found ({$a}), on every page';
$string['error:reassigntoomany'] = 'Too many lines found: narrow the search (at most {$a} lines at a time).';
$string['reassignnochange'] = 'Nothing to change: the chosen lines are already assigned this way, or do not concern you.';
$string['reassignproposed'] = 'Proposal sent for {$a->count} line(s) ({$a->agent}). The colleagues concerned will confirm it; nothing changes until then.';
$string['reassignproposedarbitration'] = 'Proposal sent for {$a->count} line(s) ({$a->agent}). A colleague concerned has no account: the source manager will decide.';
$string['reassignconfirmproposal'] = 'This is a proposal: the colleagues concerned receive a message to confirm or contest it. If they disagree, the source manager decides.';
$string['reassignproposal_help'] = 'You see your lines and the lines whose name is not recognised. To find a course assigned to a colleague, search for precise words (at least three characters): title, module…';
$string['reassignproposals'] = 'Proposals';
$string['reassignproposal'] = 'Reassignment proposal';
$string['reassignproposer'] = 'Proposed by';
$string['reassigntargets'] = 'Belongs to';
$string['reassignlines'] = 'Lines';
$string['reassignshared'] = 'shared';
$string['reassignstate_pending'] = 'Waiting for colleagues';
$string['reassignstate_arbitration'] = 'To be decided';
$string['reassignstate_accepted'] = 'Applied';
$string['reassignstate_refused'] = 'Refused';
$string['reassignstate_cancelled'] = 'Withdrawn';
$string['reassignstate_pending_help'] = 'Not all the colleagues concerned have answered. Nothing changes until then.';
$string['reassignstate_arbitration_help'] = 'Contested, or a colleague concerned has no account: the source manager decides.';
$string['reassignstate_accepted_help'] = 'The lines now count for the people chosen.';
$string['reassignstate_refused_help'] = 'The source manager refused: the lines stay as the source gives them.';
$string['reassignstate_cancelled_help'] = 'Withdrawn by its author.';
$string['reassignanswer'] = 'Answer';
$string['reassignwaiting'] = '{$a} reassignment proposal(s) are waiting for your answer.';
$string['reassigntoarbitrate'] = '{$a} contested proposal(s) to decide.';
$string['reassignseeproposals'] = 'See the proposals';
$string['reassignbacktolist'] = '← Back to reassignments';
$string['reassignarbitercomment'] = 'Manager\'s decision';
$string['reassignfromnow'] = 'Assigned by the source to';
$string['reassignnolines'] = 'The lines have since been replaced by another decision.';
$string['reassignasks'] = 'Answers from the colleagues concerned';
$string['reassigncolleague'] = 'Colleague';
$string['reassignanswerlabel'] = 'Answer';
$string['reassigncomment'] = 'Comment';
$string['reassignanswer_waiting'] = 'Waiting';
$string['reassignanswer_yes'] = 'Confirmed';
$string['reassignanswer_no'] = 'Contested';
$string['reassignanswer_noaccount'] = 'No account';
$string['reassignyouranswer'] = 'Your answer';
$string['reassignyouranswer_help'] = 'Confirm if the proposal is right. If you contest it, say why: the source manager will decide.';
$string['reassignagree'] = 'I confirm';
$string['reassigncontest'] = 'I contest';
$string['reassignarbitrate'] = 'Decision';
$string['reassignarbitrate_help'] = 'Your decision applies at once, even if some colleagues have not answered. The comment is sent to the people concerned; it is required for a refusal.';
$string['reassignaccept'] = 'Apply';
$string['reassignrefuse'] = 'Refuse';
$string['reassigncancel'] = 'Withdraw the proposal';
$string['reassigncancel_help'] = 'Until it is decided, you can withdraw your proposal.';
$string['reassignanswered'] = 'Thank you, your confirmation is recorded.';
$string['reassigncontested'] = 'Contest recorded: the source manager will decide.';
$string['reassignarbitrated'] = 'Decision recorded and sent to the people concerned.';
$string['reassigncancelled'] = 'Proposal withdrawn.';
$string['error:commentrequired'] = 'Say why in the comment.';
$string['error:reassignnotpending'] = 'This proposal is no longer waiting for an answer.';
$string['reassignteacher'] = 'A course assigned to the wrong person?';
$string['reassignteacher_help'] = 'If a course of yours is assigned to a colleague, or the other way round, propose the correction: the colleague concerned confirms it, the manager decides if you disagree. A course taught by several people is declared the same way.';
$string['reassignteacherbutton'] = 'Propose a correction';
$string['reassignanswerrequests'] = 'Answer the requests';
$string['reassignmsg_ask_subject'] = 'Confirm a course reassignment';
$string['reassignmsg_ask_body'] = '{$a->proposer} proposes to assign {$a->count} line(s) to {$a->targets} ({$a->campaign}).
Reason: {$a->reason}

You are concerned: confirm or contest the proposal on this page:
{$a->url}';
$string['reassignmsg_arbitration_subject'] = 'Reassignment to decide';
$string['reassignmsg_arbitration_body'] = 'The proposal by {$a->proposer} to assign {$a->count} line(s) to {$a->targets} ({$a->campaign}) is contested, or a colleague concerned has no account.
Reason: {$a->reason}

Read the answers and decide:
{$a->url}';
$string['reassignmsg_contested_subject'] = 'Your reassignment proposal is contested';
$string['reassignmsg_contested_body'] = 'Your proposal to assign {$a->count} line(s) to {$a->targets} ({$a->campaign}) is contested by a colleague, or a colleague concerned has no account. The source manager will decide.

{$a->url}';
$string['reassignmsg_accepted_subject'] = 'Reassignment applied';
$string['reassignmsg_accepted_body'] = 'The proposal to assign {$a->count} line(s) to {$a->targets} ({$a->campaign}) is applied.
{$a->comment}

{$a->url}';
$string['reassignmsg_refused_subject'] = 'Reassignment refused';
$string['reassignmsg_refused_body'] = 'The source manager refused the proposal to assign {$a->count} line(s) to {$a->targets} ({$a->campaign}).
{$a->comment}

{$a->url}';
$string['reassignmsg_applied_subject'] = 'Lines of your sources were reassigned';
$string['reassignmsg_applied_body'] = '{$a->proposer} assigned {$a->count} line(s) to {$a->targets} ({$a->campaign}).
Reason: {$a->reason}

{$a->url}';
$string['messageprovider:reassignrequest'] = 'Course reassignment: confirmation requests and decisions';
$string['messageprovider:reassignarbitration'] = 'Course reassignment: proposals to decide';
$string['action_reassign_proposed'] = 'Reassignment proposed';
$string['action_reassign_confirmed'] = 'Reassignment confirmed by a colleague';
$string['action_reassign_contested'] = 'Reassignment contested';
$string['action_reassign_arbitrated'] = 'Reassignment decided';
$string['action_reassign_cancelled'] = 'Reassignment withdrawn';
$string['privacy:metadata:ose_reassign_proposal'] = 'Line reassignment proposals.';
$string['privacy:metadata:ose_reassign_proposal:proposerid'] = 'Author of the proposal.';
$string['privacy:metadata:ose_reassign_proposal:arbiterid'] = 'Manager who decided.';
$string['privacy:metadata:ose_reassign_proposal:arbitercomment'] = 'Manager\'s comment.';
$string['privacy:metadata:ose_reassign_proposal:reason'] = 'Reason for the proposal.';
$string['privacy:metadata:ose_reassign_ask'] = 'Confirmation requests to the colleagues concerned.';
$string['privacy:metadata:ose_reassign_ask:userid'] = 'Colleague asked.';
$string['privacy:metadata:ose_reassign_ask:answer'] = 'Their answer.';
$string['privacy:metadata:ose_reassign_ask:comment'] = 'Their comment.';
$string['privacy:metadata:ose_reassign_ask:timeanswered'] = 'Date of the answer.';
$string['privacy:path:reassignments'] = 'Reassignments';

// Préremplissage et publication des initiales.
$string['task:generateprefill'] = 'Pre-filling generation';
$string['eventprefillgenerated'] = 'Pre-filling generated';
$string['eventprefillproposaldecided'] = 'Arbitration proposal decided';
$string['eventinitialpublished'] = 'Initial declarations published';
$string['eventcomplementadded'] = 'Complement added to a declaration';
$string['messageprovider:declarationnotice'] = 'Declaration: publication of your pre-filled declaration and lines added by the establishment';
$string['prefill:previouscomment'] = 'Carried over from the previous year';
$string['prefill:arbitrated'] = 'Validator\'s decision: {$a}';
$string['prefill:p1:summary'] = 'Leave from {$a->start} to {$a->end} ({$a->days} days): courses planned over the period {$a->planned} eqTD; weekly allowance {$a->weekly} eqTD.';
$string['prefill:p2:summary'] = 'Clinical overload, service {$a->service}: {$a->hours} h against an average of {$a->mean} h, a gap of {$a->excess} h (benchmark {$a->benchmark} eqTD).';
$string['prefill:p3:summary'] = '{$a->count} “{$a->from}” session(s) in the summer period ({$a->hours} h) to change to “{$a->to}”.';
$string['prefill:p4:summary'] = '{$a->count} uncounted flagged session(s) ({$a->signals}) to add to the courses.';
$string['prefill:p5:summary'] = 'Activity of {$a->total} eqTD of courses, below the threshold of {$a->threshold}: exclude the agent from the campaign?';
$string['prefillcontrol:unmatched'] = 'Unmatched names';
$string['prefillcontrol:nodept'] = 'Agents without a department';
$string['prefillcontrol:noemail'] = 'Agents without an email address or an account';
$string['prefillcontrol:nostatus'] = 'Agents without a status';
$string['prefillcontrol:lowactivity'] = 'Low-activity agents not decided';
$string['prefillcontrol:proposals'] = 'Other pending arbitration proposals';
$string['prefillcontrol:multiple'] = 'Sessions with several teachers';
$string['prefillcontrol:overlap'] = 'Overlapping sessions';
$string['prefillcontrol:outofperiod'] = 'Lines outside the period';
$string['prefillcontrol:nomeeting'] = 'Working group members without an assigned meeting';
$string['prefillcontrol:nopublication'] = 'Lecturers without a publication';
$string['error:prefillstate'] = 'The pre-filling is generated when the campaign is in control or declaration.';
$string['error:prefillbusy'] = 'The pre-filling generation is already running.';
$string['error:publishstate'] = 'Publication happens when the campaign is in control or declaration.';
$string['error:publishnorun'] = 'The pre-filling has not been generated yet, or a generation is running.';
$string['error:publishnoagent'] = 'No agent to publish in this scope: all are already published or excluded.';
$string['error:publishblocked'] = 'Blocking control not cleared: {$a}.';
$string['error:publishrecipients'] = '{$a} agent(s) cannot receive the email (no email address or no account).';
$string['error:publishrefused'] = 'Publication refused: {$a}';
$string['mailtype_published'] = 'Pre-filled declaration published (agent)';
$string['mailtype_publishedcopy'] = 'Pre-filled declaration published (copy to heads)';
$string['mailtype_complement'] = 'Lines added by the establishment';
$string['mailplaceholder_agent'] = 'agent whose declaration is published';
$string['mailplaceholder_count'] = 'number of lines published or added';
$string['mail:published:subject'] = '{campaign}: your pre-filled declaration is to be checked before {duedate}';
$string['mail:published:body'] = 'Hello {firstname},

Your service declaration for {campaign} has been pre-filled ({count} lines) from the establishment\'s sources. Please check and complete it before {duedate}:
{url}

Please note:
- the summary cannot be edited: it is recalculated from your lines;
- only the sections are to be checked and completed;
- training, expertise and publications do not give entitlement to OSE;
- submitting on time is a condition for the payment of overtime hours.

Best regards';
$string['mail:publishedcopy:subject'] = '{campaign}: pre-filled declaration of {agent} published';
$string['mail:publishedcopy:body'] = 'Hello {firstname},

For your information, the pre-filled declaration of {agent} ({count} lines) has just been published for {campaign}. It is to be checked and completed before {duedate}.
{url}

Best regards';
$string['mail:complement:subject'] = '{campaign}: {count} line(s) added to your declaration';
$string['mail:complement:body'] = 'Hello {firstname},

The establishment has added {count} line(s) to your declaration for {campaign}, following a source complement. Your own changes are kept. Please check these lines before {duedate}:
{url}

Best regards';

// Écrans du préremplissage.
$string['prefill'] = 'Pre-filling';
$string['prefillof'] = 'Pre-filling control {$a}';
$string['prefill_help'] = 'Generate the pre-filling from the accepted batches, clear the blocking controls, decide on the proposals, then publish the declarations: first to one agent as a trial, then to a department or to everyone.';
$string['prefillgeneration'] = 'Generation';
$string['prefillnorun'] = 'The pre-filling has not been generated yet.';
$string['prefillrun_queued'] = 'Queued';
$string['prefillrun_running'] = 'Running';
$string['prefillrun_done'] = 'Done';
$string['prefillrun_failed'] = 'Failed';
$string['prefillrundetail_queued'] = 'The generation will start at the next task run.';
$string['prefillrundetail_running'] = 'Step {$a->stage} of {$a->stages}.';
$string['prefillrundetail_done'] = 'On {$a->date}: {$a->lines} line(s).';
$string['prefillrundetail_failed'] = 'Step {$a->stage} of {$a->stages}: {$a->message}. When resumed, the generation will continue where it stopped.';
$string['prefillgenerate'] = 'Generate the pre-filling';
$string['prefillresume'] = 'Resume the generation';
$string['prefillqueued'] = 'Generation started: it continues in the background.';
$string['prefillcontrols'] = 'Checks before publication';
$string['prefillcontrol'] = 'Check';
$string['prefillcases'] = 'Cases';
$string['prefillstatus_blocking'] = 'Blocking';
$string['prefillstatus_warning'] = 'To review';
$string['prefillstatus_none'] = 'Not applicable';
$string['prefillpublication'] = 'Publication';
$string['prefillpublishedcount'] = '{$a->published} agent(s) published out of {$a->agents}.';
$string['prefillblocked'] = 'Publication waits for these blocking checks to be cleared:';
$string['prefillpublish'] = 'Publish';
$string['prefillproposals'] = 'Arbitration proposals';
$string['prefillproposalsof'] = 'Arbitration proposals {$a}';
$string['prefillproposals_help'] = 'No special rule is applied without you: tick the proposals, then accept or dismiss them. Each decision requires a reason; an accepted proposal creates or changes the lines with the mention “validator\'s decision”.';
$string['prefillproposalsall'] = 'All proposals';
$string['prefillkind'] = 'Rule';
$string['prefillkind_p1'] = 'P1 · Leave';
$string['prefillkind_p2'] = 'P2 · Clinical overload';
$string['prefillkind_p3'] = 'P3 · Summer sessions';
$string['prefillkind_p4'] = 'P4 · Flagged sessions';
$string['prefillkind_p5'] = 'P5 · Low activity';
$string['prefillproposal'] = 'Proposal';
$string['prefilllines'] = 'Lines';
$string['prefilldecision'] = 'Decision';
$string['prefillproposalstate_pending'] = 'Pending';
$string['prefillproposalstate_accepted'] = 'Accepted';
$string['prefillproposalstate_dismissed'] = 'Dismissed';
$string['prefillselect'] = 'Select the proposal of {$a}';
$string['prefillalreadypublished'] = 'Declaration already published';
$string['prefillaccept'] = 'Accept the selection';
$string['prefilldismiss'] = 'Dismiss the selection';
$string['prefillnoproposal'] = 'No proposal.';
$string['prefillnoselection'] = 'Tick at least one pending proposal.';
$string['prefillconfirm_accept'] = 'Accept the proposals';
$string['prefillconfirm_dismiss'] = 'Dismiss the proposals';
$string['prefillconfirmcount'] = '{$a->proposals} proposal(s), {$a->agents} agent(s), {$a->lines} line(s) concerned.';
$string['prefillvalue_p1'] = 'Leave eqTD retained';
$string['prefillvalue_p2'] = 'Recognised overload hours';
$string['prefillvalue_help'] = 'Leave empty to retain the proposed value.';
$string['error:prefillvalue'] = 'The value entered is not a number.';
$string['prefilldecided_accept'] = '{$a} proposal(s) accepted.';
$string['prefilldecided_dismiss'] = '{$a} proposal(s) dismissed.';
$string['prefillsummary'] = 'Summary by agent';
$string['prefilltotal'] = 'Total eqTD';
$string['prefillprevious'] = 'Validated last year';
$string['prefilldiff'] = 'Difference';
$string['prefillcell'] = '{$a->count} line(s) · {$a->eqtd}';
$string['prefillback'] = 'Back to the pre-filling control';
$string['prefillnocase'] = 'No case.';
$string['prefillcontrol:unmatched_help'] = 'Names read in the accepted batches and matched to no agent: their lines are not pre-filled. Match or dismiss them in name matching, then run the generation again.';
$string['prefillcontrol:nodept_help'] = 'Included agents without a department: their heads would not receive the copy of the email.';
$string['prefillcontrol:noemail_help'] = 'Included agents without an account, with a suspended account, or without an address: they would not receive the publication email.';
$string['prefillcontrol:nostatus_help'] = 'Agents whose status is empty or not in the status list: their service obligation cannot be calculated.';
$string['prefillcontrol:lowactivity_help'] = 'Agents whose pre-filled courses remain below the low-activity threshold, without a validator decision.';
$string['prefillcontrol:proposals_help'] = 'P1 to P4 proposals waiting for a decision.';
$string['prefillcontrol:multiple_help'] = 'Sessions assigned to several teachers: each finds it “to be confirmed”.';
$string['prefillcontrol:overlap_help'] = 'Sessions of the same agent in the same slot.';
$string['prefillcontrol:outofperiod_help'] = 'Lines dated outside the campaign period.';
$string['prefillcontrol:nomeeting_help'] = 'Members of a working group for whom no meeting of that group is assigned.';
$string['prefillcontrol:nopublication_help'] = 'Agents whose status calls for a publication check and who have none.';
$string['prefillcolumn_name'] = 'Name read';
$string['prefillcolumn_source'] = 'Source';
$string['prefillcolumn_lines'] = 'Lines';
$string['prefillcolumn_agent'] = 'Agent';
$string['prefillcolumn_status'] = 'Status';
$string['prefillcolumn_email'] = 'Email';
$string['prefillcolumn_kind'] = 'Rule';
$string['prefillcolumn_summary'] = 'Proposal';
$string['prefillcolumn_ref'] = 'Identifier';
$string['prefillcolumn_rubric'] = 'Section';
$string['prefillcolumn_line'] = 'Line';
$string['prefillpublishof'] = 'Publication of the initial declarations {$a}';
$string['prefillpublish_help'] = 'Publication freezes each agent\'s initial declaration, creates their working declaration and sends them the email, with a copy to the heads of their department. An agent is never published twice. Start with one agent, for example a test account.';
$string['prefillscope_agent'] = 'One agent';
$string['prefillscope_dept'] = 'One department';
$string['prefillscope_all'] = 'All the agents still to publish ({$a})';
$string['prefillscopeis_agent'] = 'Scope: the agent {$a}.';
$string['prefillscopeis_dept'] = 'Scope: the department {$a}.';
$string['prefillscopeis_all'] = 'Scope: all the agents still to publish.';
$string['prefillpublishcount'] = '{$a->agents} agent(s), {$a->lines} line(s).';
$string['prefillpublishrefused'] = 'Publication is not possible:';
$string['prefillmailpreview'] = 'Email as it will be sent (example: {$a})';
$string['prefillpublishconfirm'] = 'Publish the declaration of {$a} agent(s) and send the emails? The published initial declaration can no longer be changed.';
$string['prefillpublished'] = '{$a->published} declaration(s) published; {$a->skipped} already being published.';
$string['prefillagentof'] = 'Pre-filling of {$a}';
$string['prefillagentpublished'] = 'Declaration published on {$a->date} ({$a->lines} lines); {$a->added} line(s) added by the establishment since.';
$string['prefillagentexcluded'] = 'Agent excluded from the campaign: {$a}';
$string['prefillagentnoline'] = 'No pre-filled line for this agent.';
$string['prefillref'] = 'Identifier';
$string['prefilleqtd'] = 'eqTD';
$string['prefillflags'] = 'Flags';
$string['prefillflag_multiple'] = 'Several teachers';
$string['prefillflag_outofperiod'] = 'Outside the period';
$string['prefillflag_overlap'] = 'Overlap';
$string['prefillflag_nomeeting'] = 'No meeting';
$string['prefillflag_previous'] = 'Carried over';
$string['prefillflag_arbitrated'] = 'Validator\'s decision';
$string['mydeclarationpublished'] = 'Your pre-filled declaration was published on {$a->date} ({$a->lines} lines).';
$string['mydeclarationadded'] = '{$a} line(s) have since been added by the establishment.';
$string['privacy:path:declaration'] = 'Declaration';
$string['privacy:metadata:ose_prefill_run'] = 'Pre-filling generations.';
$string['privacy:metadata:ose_prefill_run:userid'] = 'Person who started the generation.';
$string['privacy:metadata:ose_prefill_run:timecreated'] = 'Start date.';
$string['privacy:metadata:ose_prefill_line'] = 'Pre-filled lines before publication.';
$string['privacy:metadata:ose_prefill_line:agentid'] = 'Agent concerned.';
$string['privacy:metadata:ose_prefill_line:data'] = 'Values of the line.';
$string['privacy:metadata:ose_prefill_line:eqtd'] = 'Calculated eqTD.';
$string['privacy:metadata:ose_prefill_proposal'] = 'Validator arbitration proposals.';
$string['privacy:metadata:ose_prefill_proposal:agentid'] = 'Agent concerned.';
$string['privacy:metadata:ose_prefill_proposal:data'] = 'Benchmarks of the proposal.';
$string['privacy:metadata:ose_prefill_proposal:reason'] = 'Reason for the decision.';
$string['privacy:metadata:ose_prefill_proposal:decidedby'] = 'Validator who decided.';
$string['privacy:metadata:ose_publication'] = 'Publications of the pre-filled declarations.';
$string['privacy:metadata:ose_publication:agentid'] = 'Agent published.';
$string['privacy:metadata:ose_publication:userid'] = 'Person who published.';
$string['privacy:metadata:ose_publication:timepublished'] = 'Publication date.';
$string['privacy:metadata:ose_line_initial'] = 'Published initial snapshot of the declaration.';
$string['privacy:metadata:ose_line_initial:agentid'] = 'Agent concerned.';
$string['privacy:metadata:ose_line_initial:data'] = 'Initial values of the line.';
$string['privacy:metadata:ose_line_initial:eqtd'] = 'Initial eqTD.';
$string['privacy:metadata:ose_line'] = 'Working declaration of the agent.';
$string['privacy:metadata:ose_line:agentid'] = 'Agent concerned.';
$string['privacy:metadata:ose_line:data'] = 'Declared values.';
$string['privacy:metadata:ose_line:eqtd'] = 'Calculated eqTD.';
$string['privacy:metadata:ose_line:usermodified'] = 'Last person who changed the line.';

// Déclaration des agents.
$string['declarationsummary'] = 'Summary';
$string['declarationof'] = 'Declaration of {$a}';
$string['declarationopen'] = 'Open my declaration';
$string['declarationnosheet'] = 'You have no agent record in this campaign: no declaration is expected from you.';
$string['declarationnotpublished'] = 'Your declaration has not been published yet. You will be notified by email as soon as it is.';
$string['declarationnotpublishedreader'] = 'This declaration has not been published yet.';
$string['declarationdueon'] = 'Due date: {$a}.';
$string['declarationsubmittedon'] = 'Submitted on {$a}.';
$string['declarationconfidential'] = 'The categories without OSE (training, expert work, publications) are not shown to heads of department.';
$string['declarationforecastonly'] = 'The year is closed: only the forecast columns and the comment can still be changed.';
$string['declarationstate'] = 'Declaration state';
$string['declarationview'] = 'View the declaration';
$string['declarations'] = 'Declarations';
$string['declarationsof'] = 'Declarations {$a}';
$string['declarationsnone'] = 'No declaration matches these criteria.';
$string['declarationtreat'] = 'Process on the basis of the initial declaration';
$string['declarationtreatconfirm'] = 'The declaration of {$a} was not submitted. It will go to review as it is, on the basis of the initial declaration. Continue?';
$string['declarationtreated'] = 'The declaration of {$a} is processed on the basis of the initial declaration.';
$string['declarationreminderdays'] = 'Declaration reminders (days before the due date)';
$string['declarationreminderdays_desc'] = 'Days before the due date on which agents who have not submitted their declaration receive a reminder, separated by commas. At the last reminder, heads of department receive a copy.';
$string['declstate_unpublished'] = 'Not published';
$string['declstate_tocomplete'] = 'To complete';
$string['declstate_submitted'] = 'Submitted';
$string['declstate_inreview'] = 'Under review';
$string['declstate_awaiting'] = 'Awaiting confirmation';
$string['declstate_validated'] = 'Validated';
$string['declstate_reopened'] = 'Reopened';
$string['declstate_notsubmitted'] = 'Not submitted';
$string['declstatehelp_unpublished'] = 'Your declaration has not been published yet.';
$string['declstatehelp_tocomplete'] = 'Check each category, confirm or correct the lines, add what is missing, then submit your declaration.';
$string['declstatehelp_submitted'] = 'Your declaration is submitted. You can recall it to change it until the due date has passed.';
$string['declstatehelp_inreview'] = 'The institution is reviewing your declaration.';
$string['declstatehelp_awaiting'] = 'The institution is waiting for your confirmation on points of your declaration.';
$string['declstatehelp_validated'] = 'Your declaration is validated.';
$string['declstatehelp_reopened'] = 'Your declaration has been reopened: correct it, then submit it again before the due date.';
$string['declstatehelp_notsubmitted'] = 'Your declaration was not submitted in time. The manager will process it on the basis of the initial declaration, or reopen it.';
$string['declstatehelp_forecast'] = 'The year is closed; next year\'s forecast is still to be completed.';
$string['declstatehelp_closed'] = 'Declarations are closed: only a reopening by the manager allows changes.';
$string['declstatereader_unpublished'] = 'Declaration not published yet.';
$string['declstatereader_tocomplete'] = 'The agent is completing the declaration.';
$string['declstatereader_submitted'] = 'The agent has submitted the declaration.';
$string['declstatereader_inreview'] = 'Declaration under review.';
$string['declstatereader_awaiting'] = 'Awaiting the agent\'s confirmation.';
$string['declstatereader_validated'] = 'Declaration validated.';
$string['declstatereader_reopened'] = 'Declaration reopened to the agent.';
$string['declstatereader_notsubmitted'] = 'Declaration not submitted by the due date.';
$string['declstatereader_forecast'] = 'The agent is completing the forecast.';
$string['declstatereader_closed'] = 'Declaration not submitted; declarations are closed.';
$string['todo'] = 'Still to do:';
$string['todo_toconfirm'] = '{$a} line(s) to confirm';
$string['todo_incomplete'] = '{$a} incomplete line(s)';
$string['todo_all_title'] = 'Lines to confirm or incomplete';
$string['todo_toconfirm_title'] = 'Lines to confirm';
$string['todo_incomplete_title'] = 'Incomplete lines';
$string['todonone'] = 'Nothing left to confirm or complete.';
$string['tabtoconfirm'] = '{$a} to confirm';
$string['summaryidentity'] = 'Situation';
$string['summaryindicators'] = 'Indicators';
$string['summaryindicator'] = 'Indicator';
$string['summaryrealised'] = 'Current year';
$string['summaryforecast'] = 'Next year\'s forecast';
$string['summarycontext'] = 'Context';
$string['summarytoconfirm'] = 'To confirm (eqTD)';
$string['summarytotal'] = 'Total (excluding categories without OSE)';
$string['summarynoline'] = 'No line.';
$string['rubric'] = 'Category';
$string['rubricnoose'] = 'Reminder: the activities of this category must be declared but do not give rise to OSE and do not count towards the service.';
$string['eqtd'] = 'eqTD';

// Grille de la déclaration.
$string['save'] = 'Save';
$string['lineref'] = 'Identifier';
$string['linestate'] = 'State';
$string['linedetails'] = 'Details';
$string['gridsearch'] = 'Identifier or value';
$string['gridfilter_all'] = 'All lines';
$string['gridfilter_toconfirm'] = 'To confirm';
$string['gridfilter_incomplete'] = 'Incomplete';
$string['gridfilter_changed'] = 'Changed';
$string['gridfilter_added'] = 'Added by the agent';
$string['gridcount'] = '{$a->shown} line(s) shown out of {$a->total} selected ({$a->all} in the category). Saving covers the page shown.';
$string['gridempty'] = 'No line in this category.';
$string['gridnomatch'] = 'No line matches these criteria.';
$string['gridnotinlist'] = '{$a} (not in the list)';
$string['gridsaved'] = '{$a} line(s) saved.';
$string['gridsavefailed'] = '{$a->saved} line(s) saved, {$a->failed} refused: the refused values remain in the grid, with the reason.';
$string['gridsaving'] = 'Saving…';
$string['gridsavedline'] = 'Line {$a} saved.';
$string['gridfailedline'] = 'Line {$a->ref} not saved: {$a->reason}';
$string['linestatus_toconfirm'] = 'To confirm';
$string['linestatus_incomplete'] = 'Incomplete';
$string['lineorigin_agent'] = 'Added by the agent';
$string['lineorigin_establishment'] = 'Added by the institution';
$string['lineorigin_prefill'] = 'Pre-filled';
$string['linechanged'] = 'Changed';
$string['lineeqtdentered'] = 'eqTD entered, subject to validation';
$string['linemissingfield'] = '“{$a}” must be filled in.';
$string['linenotinlist'] = '“{$a->value}” is not an allowed value for “{$a->field}”.';
$string['linenotcalculable'] = 'The eqTD cannot be calculated: {$a}';

// Ligne de la déclaration.
$string['linetitle'] = 'Line {$a->ref} · {$a->rubric}';
$string['linefield'] = 'Field';
$string['lineinitial'] = 'Initial value';
$string['linedeclared'] = 'Declared value';
$string['linetrace'] = 'eqTD calculation';
$string['linenotrace'] = 'This category has no eqTD calculation.';
$string['lineedit'] = 'Edit the line';
$string['linesave'] = 'Save the line';
$string['linesaved'] = 'Line {$a} saved.';
$string['linehistory'] = 'History';
$string['linehistoryaction'] = 'Action';
$string['linehistorychanges'] = 'Changes';
$string['linehistorychange'] = '{$a->field}: “{$a->old}” → “{$a->new}”';
$string['linehistory_add'] = 'Added';
$string['linehistory_update'] = 'Changed';
$string['linehistory_delete'] = 'Deleted';
$string['linedateformat'] = 'Date as YYYY-MM-DD or DD/MM/YYYY.';
$string['linecommenthelp'] = 'The comment is required as soon as a pre-filled value is changed: say why.';
$string['linecommenthelpadded'] = 'The comment is required for a line you add.';
$string['linedeletetitle'] = 'Delete the line {$a}';
$string['linedeleteconfirm'] = 'Delete the line {$a}, which you added?';
$string['linedeleted'] = 'Line {$a} deleted.';
$string['lineadd'] = 'Add a line';
$string['lineaddforecast'] = 'Add a forecast-only line';
$string['lineaddtitle'] = 'Add a line · {$a}';
$string['lineaddforecasttitle'] = 'Add a forecast-only line · {$a}';
$string['lineadd_help'] = 'Add an activity the institution did not include. The line will be marked “added by the agent”; say in the comment where it comes from.';
$string['lineaddforecast_help'] = 'Add an activity you do not do this year but will do next year. It only counts in the forecast.';
$string['lineaddsubmit'] = 'Add the line';
$string['lineadded'] = 'Line {$a} added.';
$string['lineaddedincomplete'] = 'Line {$a} added, but incomplete: it prevents submission until it is completed.';

// Soumission de la déclaration.
$string['submitdeclaration'] = 'Submit my declaration';
$string['submitdeclarationconfirm'] = 'Submit';
$string['submitblocked'] = 'Submission waits for all lines to be confirmed and complete:';
$string['submitrecap'] = 'Differences with your initial declaration';
$string['submitrecapchange'] = 'Difference';
$string['submitrecapnone'] = 'No difference: you are submitting the initial declaration as it was published.';
$string['declarationattestation'] = 'I certify on my honour that this declaration is accurate.';
$string['declarationsubmitted'] = 'Declaration submitted on {$a}. An acknowledgement is being sent to you.';
$string['declarationalreadysubmitted'] = 'Your declaration is already submitted.';
$string['recalldeclaration'] = 'Recall my declaration';
$string['recalldeclarationconfirm'] = 'Recall your declaration to change it? It goes back to “to complete”: remember to submit it again before {$a}.';
$string['declarationrecalled'] = 'Declaration recalled: you can change it again.';

// Import et export xlsx de la déclaration.
$string['declarationexport'] = 'Export (xlsx)';
$string['declarationimport'] = 'Import (xlsx)';
$string['declarationimport_help'] = 'Upload the workbook exported from this page, once completed. The differences with your declaration will be shown before anything is saved; the calculated columns (eqTD, state) are not imported.';
$string['declarationfilename'] = 'declaration-{$a->campaign}-{$a->agent}';
$string['xlsxpreview'] = 'Differences found in {$a}';
$string['xlsxconfirm'] = 'Import these differences';
$string['xlsxnochange'] = 'No difference with your declaration.';
$string['xlsxerrors'] = 'These parts of the workbook could not be read:';
$string['xlsxunknownsheet'] = 'Sheet “{$a}”: it matches no category.';
$string['xlsxbadheaders'] = 'Sheet “{$a}”: the column headers are not those of the form.';
$string['xlsxunknownref'] = 'Sheet “{$a->sheet}”, row {$a->row}: the identifier {$a->ref} is not a line of this category in your declaration.';
$string['xlsxrow'] = 'Sheet “{$a->sheet}”, row {$a->row}';
$string['xlsxnewline'] = 'New line';
$string['xlsximported'] = '{$a} line(s) imported.';
$string['xlsximportedpartly'] = '{$a->ok} line(s) imported, {$a->failed} refused:';

// Prévisionnel.
$string['forecastsummary'] = 'Forecast summary';
$string['forecastsummaryof'] = 'Forecast summary {$a}';
$string['forecastnotclosed'] = 'The forecast is not closed yet: these figures may still change.';
$string['forecastexport'] = 'Export (xlsx)';
$string['forecastfilename'] = 'forecast-{$a}';
$string['forecastbyagent'] = 'By agent';
$string['forecastbydept'] = 'By department';
$string['forecastbygroup'] = 'By programme and module';
$string['forecastreassign'] = 'Activities to reassign';
$string['forecastdue'] = 'Service due';
$string['forecastgap'] = 'Gap';
$string['forecastchoice'] = 'Forecast';
$string['forecastnothing'] = 'Nothing to show.';

// Mon département : déclarations.
$string['mydepartmentdeclarations'] = 'Declarations';
$string['mydepartmentagents'] = 'Agents';

// Erreurs de la déclaration.
$string['error:linenotyours'] = 'This line does not belong to your declaration.';
$string['error:linestale'] = 'This line was changed elsewhere since it was displayed: nothing was saved, the current value is shown.';
$string['error:linefieldlocked'] = '“{$a}” cannot be changed here.';
$string['error:linenumber'] = '“{$a}” expects a number.';
$string['error:linedate'] = '“{$a}” expects a date (YYYY-MM-DD or DD/MM/YYYY).';
$string['error:linetoolong'] = '“{$a}” is too long.';
$string['error:linecommentrequired'] = 'A pre-filled value has changed: say why in the comment.';
$string['error:linecommentadded'] = 'An added line must have a comment.';
$string['error:lineprefilleddelete'] = 'A line from the institution cannot be deleted: set it to “No”.';
$string['error:rubricclosed'] = 'This category is not open.';
$string['error:declarationnotopen'] = 'Your declaration cannot be changed at the moment.';
$string['error:declarationnotready'] = 'Cannot submit: {$a->toconfirm} line(s) to confirm and {$a->incomplete} incomplete line(s).';
$string['error:declarationnotrecallable'] = 'This declaration can no longer be recalled.';
$string['error:attestationrequired'] = 'Tick the certification to submit.';

// Événements et tâches de la déclaration.
$string['eventlineupdated'] = 'Declaration line updated';
$string['eventlineadded'] = 'Declaration line added';
$string['eventlinedeleted'] = 'Declaration line deleted';
$string['eventdeclarationsubmitted'] = 'Declaration submitted';
$string['eventdeclarationrecalled'] = 'Declaration recalled';
$string['eventdeclarationviewed'] = 'Another person\'s declaration viewed';
$string['task:refreshlines'] = 'Recalculation of declaration lines';
$string['task:recalculate'] = 'Full recalculation of a campaign';
$string['action_declaration_submitted'] = 'Declaration submitted';
$string['action_declaration_recalled'] = 'Declaration recalled';
$string['action_declaration_treated_initial'] = 'Declaration processed on the basis of the initial one';

// Courriels de la déclaration.
$string['mailtype_submitted'] = 'Declaration acknowledgement';
$string['mailtype_declreminder'] = 'Reminder before the declaration due date';
$string['mailtype_declremindercopy'] = 'Declaration reminder (copy to heads)';
$string['mail:submitted:subject'] = '{campaign}: declaration received';
$string['mail:submitted:body'] = 'Hello {firstname},

We have received your service declaration for {campaign} ({count} lines). You can recall it to change it until {duedate}:
{url}

Kind regards';
$string['mail:declreminder:subject'] = '{campaign}: your declaration must be submitted before {duedate}';
$string['mail:declreminder:body'] = 'Hello {firstname},

Your service declaration for {campaign} has not been submitted yet. {count} line(s) are still to confirm or complete. It must be submitted before {duedate}:
{url}

Kind regards';
$string['mail:declremindercopy:subject'] = '{campaign}: declaration of {agent} not submitted';
$string['mail:declremindercopy:body'] = 'Hello {firstname},

For information, the declaration of {agent} for {campaign} has not been submitted yet; the due date is {duedate}.
{url}

Kind regards';

// Déclaration : compléments.
$string['declcelllabel'] = '{$a->field}, line {$a->ref}';
$string['error:declarationlocked'] = 'Your declaration is being saved elsewhere: try again in a moment.';

// Confidentialité de la déclaration.
$string['privacy:metadata:ose_line:origdata'] = 'Values of the line when it arrived in the declaration.';
$string['privacy:metadata:ose_line_history'] = 'History of the declaration lines.';
$string['privacy:metadata:ose_line_history:agentid'] = 'Agent concerned.';
$string['privacy:metadata:ose_line_history:olddata'] = 'Values before the change.';
$string['privacy:metadata:ose_line_history:newdata'] = 'Values after the change.';
$string['privacy:metadata:ose_line_history:userid'] = 'Person who made the change.';
$string['privacy:metadata:ose_line_history:timecreated'] = 'Date of the change.';
$string['privacy:metadata:ose_declaration'] = 'State of each agent\'s declaration.';
$string['privacy:metadata:ose_declaration:agentid'] = 'Agent concerned.';
$string['privacy:metadata:ose_declaration:state'] = 'State of the declaration.';
$string['privacy:metadata:ose_declaration:timesubmitted'] = 'Submission date.';
$string['privacy:metadata:ose_declaration:submittedby'] = 'Person who submitted.';
$string['privacy:metadata:ose_declaration:attestation'] = 'Certification on honour ticked.';
$string['privacy:metadata:ose_declaration:usermodified'] = 'Last person who changed the state.';
$string['privacy:metadata:ose_result'] = 'Calculated results of an agent: summary indicators and caps.';
$string['privacy:metadata:ose_result:agentid'] = 'Agent.';
$string['privacy:metadata:ose_result:kind'] = 'Set: initial, declared or validated.';
$string['privacy:metadata:ose_result:item'] = 'Indicator.';
$string['privacy:metadata:ose_result:value'] = 'Value.';
$string['privacy:metadata:ose_recalc_run'] = 'Full recalculations of a campaign.';
$string['privacy:metadata:ose_recalc_run:userid'] = 'Person who started the recalculation.';
$string['privacy:metadata:ose_recalc_run:confirmedby'] = 'Person who confirmed the report.';
$string['backtodeclaration'] = 'Back to the declaration';
$string['error:indicatorunknown'] = 'Unknown indicator: {$a}.';
$string['calctraceof'] = 'Calculation details — {$a->agent}, {$a->period}';
$string['calccaps'] = 'Category caps';
$string['recalc'] = 'Full recalculation';
$string['recalcof'] = 'Full recalculation of campaign {$a}';
$string['recalc_desc'] = 'The recalculation recomputes the eqTD and state of every line and the results of every agent (initial, declared, validated; realised and forecast) with the current parameters. It runs in the background. From the "Declaration" state on, nothing is replaced until you confirm its report.';
$string['recalcstart'] = 'Start a full recalculation';
$string['recalcapply'] = 'Confirm and replace';
$string['recalcdiscard'] = 'Discard this recalculation';
$string['recalcstartconfirm'] = 'Start a full recalculation of the campaign? A recalculation in progress or awaiting confirmation will be discarded.';
$string['recalcapplyconfirm'] = 'Replace eqTD values, line states and results with those of the report? A line changed since the calculation keeps its value.';
$string['recalcdiscardconfirm'] = 'Discard this recalculation? Nothing will be replaced.';
$string['recalcstarted'] = 'Recalculation started: it runs in the background.';
$string['recalcconfirmed'] = 'Report confirmed: the differences are applied in the background.';
$string['recalcstale'] = 'This recalculation was no longer awaiting confirmation.';
$string['recalcdiscarded'] = 'Recalculation discarded: nothing was replaced.';
$string['recalcnone'] = 'No full recalculation for this campaign.';
$string['recalcstatus'] = 'State';
$string['recalcstatus_queued'] = 'Queued';
$string['recalcstatus_computing'] = 'Computing';
$string['recalcstatus_ready'] = 'Report to confirm';
$string['recalcstatus_applying'] = 'Applying';
$string['recalcstatus_applied'] = 'Applied';
$string['recalcstatus_discarded'] = 'Discarded';
$string['recalcstatus_failed'] = 'Failed';
$string['recalcversion'] = 'Parameters version';
$string['recalcprogress'] = 'Agents calculated';
$string['recalcprogressvalue'] = '{$a->done} of {$a->total}';
$string['recalcstarted_at'] = 'Started on';
$string['recalcupdated_at'] = 'Last step';
$string['recalcwaiting'] = 'The report awaits your confirmation: nothing is replaced until it is confirmed.';
$string['recalcreport'] = 'Before / after report';
$string['recalcreport_agents'] = 'Agents in the campaign';
$string['recalcreport_agentschanged'] = 'Agents with a changed result';
$string['recalcreport_lineschanged'] = 'Lines whose eqTD or state changes';
$string['recalcreport_resultschanged'] = 'Agent results that change';
$string['recalcreport_totaldiff'] = 'Total difference in line eqTD';
$string['recalctop'] = 'Largest differences';
$string['recalclinediff'] = 'Difference in the eqTD of their lines';
$string['recalcindicators'] = 'Declaration indicators';
$string['recalcperiod'] = 'Period';
$string['recalcindicatorcount'] = 'Agents concerned';
$string['recalcindicatordiff'] = 'Total difference';
$string['recalccap'] = 'Cap {$a}';
