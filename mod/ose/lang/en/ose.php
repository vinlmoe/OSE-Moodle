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
