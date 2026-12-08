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
 * Structure de la sauvegarde de mod_ose.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure d'une activité OSE : l'instance, ses campagnes, leurs départements et sources
 * attendues. Avec les données utilisateur : responsables, déposants, réouvertures et journal.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_ose_activity_structure_step extends backup_activity_structure_step {
    /**
     * Définit la structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $ose = new backup_nested_element('ose', ['id'], ['name', 'intro', 'introformat', 'timecreated', 'timemodified']);

        $campaigns = new backup_nested_element('campaigns');
        $campaign = new backup_nested_element('campaign', ['id'], [
            'label', 'startdate', 'enddate', 'state', 'forecaststate', 'sourcesdue', 'declarationsdue', 'verificationdue',
            'previousid', 'seedoptions', 'statetime', 'stateuser', 'forecasttime', 'forecastuser', 'planstate', 'plantime',
            'planuser', 'planoptions', 'timecreated', 'timemodified', 'usermodified',
        ]);

        $depts = new backup_nested_element('depts');
        $dept = new backup_nested_element('dept', ['id'], ['name', 'campus', 'sortorder', 'timecreated', 'timemodified']);
        $heads = new backup_nested_element('heads');
        $head = new backup_nested_element('head', ['id'], ['userid', 'timecreated']);

        $sourcedefs = new backup_nested_element('sourcedefs');
        $sourcedef = new backup_nested_element('sourcedef', ['id'], [
            'sourcetype', 'title', 'depositorid', 'deptid', 'duedate', 'mandatory', 'sortorder', 'selfdeposit', 'restrictions',
            'instructions', 'timecreated', 'timemodified',
        ]);

        $reopenings = new backup_nested_element('reopenings');
        $reopening = new backup_nested_element('reopening', ['id'], ['userid', 'deadline', 'reason', 'createdby', 'timecreated']);

        $configs = new backup_nested_element('configs');
        $config = new backup_nested_element('config', ['id'], ['version', 'content', 'reason', 'changes', 'usermodified',
            'timecreated']);

        $agents = new backup_nested_element('agents');
        $agent = new backup_nested_element('agent', ['id'], [
            'userid', 'hrid', 'lastname', 'firstname', 'shortname', 'email', 'campus', 'status', 'corps', 'discipline', 'deptid',
            'parttime', 'quota', 'januaryentry', 'onleave', 'leavestart', 'leaveend', 'leaveeqtd', 'included', 'exclusionreason',
            'timecreated', 'timemodified', 'usermodified',
        ]);

        $aliases = new backup_nested_element('aliases');
        $alias = new backup_nested_element('alias', ['id'], ['normkey', 'outcome', 'agentid', 'timecreated', 'usermodified']);

        $unmatcheds = new backup_nested_element('unmatcheds');
        $unmatched = new backup_nested_element('unmatched', ['id'], ['rawname', 'normkey', 'source', 'linerefs', 'status',
            'timecreated', 'timemodified']);

        $proposals = new backup_nested_element('proposals');
        $proposal = new backup_nested_element('proposal', ['id'], ['toagentid', 'coagentids', 'keepboth', 'reason', 'state',
            'proposerid', 'arbiterid', 'arbitercomment', 'timecreated', 'timemodified']);
        $asks = new backup_nested_element('asks');
        $ask = new backup_nested_element('ask', ['id'], ['agentid', 'userid', 'answer', 'comment', 'timeanswered']);

        $reassigns = new backup_nested_element('reassigns');
        $reassign = new backup_nested_element('reassign', ['id'], ['sourcedefid', 'linekey', 'summary', 'fromagentid',
            'rawname', 'toagentid', 'keepboth', 'reason', 'usermodified', 'timecreated', 'proposalid', 'coagentids']);

        $batches = new backup_nested_element('batches');
        $batch = new backup_nested_element('batch', ['id'], [
            'sourcedefid', 'userid', 'state', 'origin', 'filename', 'content', 'report', 'rejectreason', 'replacedby',
            'decidedby', 'timedecided', 'timesubmitted', 'timeanalysed', 'timecreated', 'timemodified',
        ]);
        $lines = new backup_nested_element('lines');
        $line = new backup_nested_element('line', ['id'], [
            'sourcetype', 'sheet', 'linenum', 'agentid', 'rawname', 'status', 'outofperiod', 'nodate', 'cointervention',
            'linedate', 'data', 'messages', 'reassignid', 'timecreated',
        ]);

        $prefillruns = new backup_nested_element('prefillruns');
        $prefillrun = new backup_nested_element('prefillrun', ['id'], ['userid', 'state', 'stages', 'stage', 'position',
            'linecount', 'message', 'timecreated', 'timestarted', 'timefinished', 'timemodified']);
        $linekeys = new backup_nested_element('linekeys');
        $linekey = new backup_nested_element('linekey', ['id'], ['sourcekey', 'ref', 'timecreated']);
        $prefillproposals = new backup_nested_element('prefillproposals');
        $prefillproposal = new backup_nested_element('prefillproposal', ['id'], ['runid', 'agentid', 'kind', 'proposalkey',
            'data', 'linecount', 'state', 'value', 'reason', 'decidedby', 'timedecided', 'timecreated', 'timemodified']);
        $prefilllines = new backup_nested_element('prefilllines');
        $prefillline = new backup_nested_element('prefillline', ['id'], ['runid', 'agentid', 'rubric', 'ref', 'sourcekey',
            'sourcetype', 'origin', 'data', 'eqtd', 'flags', 'proposalid', 'timecreated', 'timemodified']);
        $publications = new backup_nested_element('publications');
        $publication = new backup_nested_element('publication', ['id'], ['agentid', 'runid', 'scope', 'linecount', 'userid',
            'timepublished']);
        $initials = new backup_nested_element('initials');
        $initial = new backup_nested_element('initial', ['id'], ['agentid', 'publicationid', 'rubric', 'ref', 'origin', 'data',
            'eqtd', 'flags', 'timecreated']);
        $worklines = new backup_nested_element('worklines');
        $workline = new backup_nested_element('workline', ['id'], ['agentid', 'rubric', 'ref', 'origin', 'initialid', 'runid',
            'data', 'origdata', 'eqtd', 'flags', 'version', 'status', 'changed', 'timecreated', 'timemodified', 'usermodified']);
        $linehistories = new backup_nested_element('linehistories');
        $linehistory = new backup_nested_element('linehistory', ['id'], ['agentid', 'lineid', 'ref', 'action', 'olddata',
            'newdata', 'oldeqtd', 'neweqtd', 'userid', 'timecreated']);
        $declarations = new backup_nested_element('declarations');
        $declaration = new backup_nested_element('declaration', ['id'], ['agentid', 'state', 'duedate', 'submitcount',
            'timesubmitted', 'submittedby', 'attestation', 'timerecalled', 'treatment', 'timecreated', 'timemodified',
            'usermodified']);

        // Vérification : agents, arbitrages, lignes, décisions et demandes, dans l'ordre où ils se désignent.
        $verifagents = new backup_nested_element('verifagents');
        $verifagent = new backup_nested_element('verifagent', ['id'], ['agentid', 'state', 'alert', 'initialeqtd', 'declaredeqtd',
            'leaveeqtd', 'excluded', 'userid', 'timevalidated', 'reopenreason', 'reopenedby', 'timereopened', 'timemodified']);
        $arbitrations = new backup_nested_element('arbitrations');
        $arbitration = new backup_nested_element('arbitration', ['id'], ['agentid', 'type', 'ref', 'verifids', 'rubric', 'data',
            'eqtd', 'circuit', 'reason', 'model', 'previous', 'userid', 'timecreated', 'revoked', 'revokedby', 'timerevoked',
            'revokereason']);
        $veriflines = new backup_nested_element('veriflines');
        $verifline = new backup_nested_element('verifline', ['id'], ['agentid', 'lineid', 'initialid', 'arbitrationid', 'ref',
            'rubric', 'nature', 'category', 'uncertain', 'declaredeqtd', 'initialeqtd', 'autostatus', 'autocircuit', 'autorule',
            'status', 'circuit', 'source', 'decisionid', 'data', 'eqtd', 'replacedby', 'excluded', 'version', 'timemodified',
            'usermodified']);
        $verifdecisions = new backup_nested_element('verifdecisions');
        $verifdecision = new backup_nested_element('verifdecision', ['id'], ['agentid', 'verifid', 'rubric', 'scope', 'action',
            'circuit', 'data', 'reason', 'previous', 'version', 'arbitrationid', 'userid', 'timecreated', 'revoked', 'revokedby',
            'timerevoked', 'revokereason']);
        $confirmrequests = new backup_nested_element('confirmrequests');
        $confirmrequest = new backup_nested_element('confirmrequest', ['id'], ['agentid', 'verifid', 'decisionid', 'recipient',
            'userid', 'question', 'answer', 'comment', 'state', 'askedby', 'timecreated', 'timeanswered', 'timereminded',
            'reminders']);

        // Sorties : OSE mis à disposition, réclamations et leur fil, tableaux CNECA édités et
        // corrections de leur ventilation. Les exports, refaits à la demande, ne suivent pas.
        $individuals = new backup_nested_element('individuals');
        $individual = new backup_nested_element('individual', ['id'], ['agentid', 'hash', 'figures', 'userid', 'timepublished',
            'claimdue']);
        $claims = new backup_nested_element('claims');
        $claim = new backup_nested_element('claim', ['id'], ['agentid', 'individualid', 'state', 'userid', 'filedby',
            'decision', 'decidedby', 'timedecided', 'timecreated', 'timemodified']);
        $claimmessages = new backup_nested_element('claimmessages');
        $claimmessage = new backup_nested_element('claimmessage', ['id'], ['userid', 'message', 'timecreated']);
        $cnecaeditions = new backup_nested_element('cnecaeditions');
        $cnecaedition = new backup_nested_element('cnecaedition', ['id'], ['agentid', 'token', 'hash', 'userid', 'timecreated']);
        $cnecafixes = new backup_nested_element('cnecafixes');
        $cnecafix = new backup_nested_element('cnecafix', ['id'], ['agentid', 'verifid', 'ref', 'rowid', 'colid', 'reason',
            'userid', 'timecreated', 'revoked', 'revokedby', 'timerevoked']);
        $missions = new backup_nested_element('missions');
        $mission = new backup_nested_element('mission', ['id'], ['label', 'eqtd', 'description', 'c2points', 'c2group',
            'sortorder', 'usermodified', 'timecreated', 'timemodified']);
        $missionagents = new backup_nested_element('missionagents');
        $missionagent = new backup_nested_element('missionagent', ['id'], ['missionid', 'agentid', 'eqtd', 'share', 'c2points',
            'comment', 'usermodified', 'timecreated', 'timemodified']);
        $councils = new backup_nested_element('councils');
        $council = new backup_nested_element('council', ['id'], ['name', 'aliases', 'description', 'sortorder', 'usermodified',
            'timecreated', 'timemodified']);
        $councilmembers = new backup_nested_element('councilmembers');
        $councilmember = new backup_nested_element('councilmember', ['id'], ['councilid', 'agentid', 'meetingstatus',
            'mandatestart', 'mandateend', 'comment', 'usermodified', 'timecreated', 'timemodified']);
        $plans = new backup_nested_element('plans');
        $plan = new backup_nested_element('plan', ['id'], ['agentid', 'state', 'timesubmitted', 'submittedby', 'timedecided',
            'decidedby', 'timecreated', 'timemodified']);
        $planlines = new backup_nested_element('planlines');
        $planline = new backup_nested_element('planline', ['id'], ['planid', 'agentid', 'rubric', 'origin', 'prevref', 'data',
            'origdata', 'deleted', 'state', 'reason', 'decidedby', 'timedecided', 'usermodified', 'timecreated', 'timemodified']);
        $linechanges = new backup_nested_element('linechanges');
        $linechange = new backup_nested_element('linechange', ['id'], ['agentid', 'lineid', 'ref', 'kind', 'newref', 'basedata',
            'sourcedata', 'linedata', 'runid', 'state', 'decidedby', 'timedecided', 'timecreated', 'timemodified']);
        $referents = new backup_nested_element('referents');
        $referent = new backup_nested_element('referent', ['id'], ['stageid', 'stagename', 'studentid', 'studentname',
            'teacherid', 'teachername', 'agentid', 'timesnapshot']);
        $thesisroles = new backup_nested_element('thesisroles');
        $thesisrole = new backup_nested_element('thesisrole', ['id'], ['theseid', 'dossierid', 'studentid', 'studentname',
            'title', 'confidential', 'defensedate', 'role', 'teacherid', 'teachername', 'agentid', 'timesnapshot']);

        $notifications = new backup_nested_element('notifications');
        $notification = new backup_nested_element('notification', ['id'], [
            'userid', 'type', 'sourcedefid', 'refkey', 'status', 'attempts', 'timecreated', 'timesent',
        ]);

        // Résultats enregistrés et état des connecteurs : une campagne clôturée ne se recalcule ni
        // ne se synchronise plus, et les décisions prises sur les publications HAL sont dans les
        // réglages du connecteur. La réponse brute mise en cache, elle, ne suit pas.
        $results = new backup_nested_element('results');
        $result = new backup_nested_element('result', ['id'], ['agentid', 'kind', 'mode', 'item', 'value', 'error',
            'configversion', 'timemodified']);
        $connectorstates = new backup_nested_element('connectorstates');
        $connectorstate = new backup_nested_element('connectorstate', ['id'], ['connector', 'timesuccess', 'timefailure',
            'failuremessage', 'usedcache', 'batchid', 'batchhash', 'options', 'timemodified']);

        $hprules = new backup_nested_element('hprules');
        $hprule = new backup_nested_element('hprule', ['id'], ['sortorder', 'name', 'fields', 'pattern', 'effect', 'value',
            'altvalue', 'scopetypes', 'scopecursus', 'enabled', 'usermodified', 'timemodified']);

        $mailtemplates = new backup_nested_element('mailtemplates');
        $mailtemplate = new backup_nested_element('mailtemplate', ['id'], ['type', 'subject', 'body', 'usermodified',
            'timemodified']);

        $importmaps = new backup_nested_element('importmaps');
        $importmap = new backup_nested_element('importmap', ['id'], ['importtype', 'mapping', 'timemodified']);

        // Dossier permanent : il appartient à l'activité, pas à une campagne.
        $records = new backup_nested_element('records');
        $record = new backup_nested_element('record', ['id'], ['userid', 'hrid', 'lastname', 'firstname', 'rubric', 'data',
            'startdate', 'enddate', 'origin', 'state', 'createdby', 'timecreated', 'timemodified', 'usermodified', 'validated',
            'validatedby']);
        $recordhistories = new backup_nested_element('recordhistories');
        $recordhistory = new backup_nested_element('recordhistory', ['id'], ['action', 'olddata', 'newdata', 'userid',
            'timecreated']);

        $logs = new backup_nested_element('logs');
        $log = new backup_nested_element('log', ['id'], [
            'campaignid', 'userid', 'action', 'objecttype', 'objectid', 'detail', 'timecreated',
        ]);

        $ose->add_child($campaigns);
        $campaigns->add_child($campaign);
        $campaign->add_child($depts);
        $depts->add_child($dept);
        $dept->add_child($heads);
        $heads->add_child($head);
        $campaign->add_child($sourcedefs);
        $sourcedefs->add_child($sourcedef);
        $campaign->add_child($reopenings);
        $reopenings->add_child($reopening);
        $campaign->add_child($hprules);
        $hprules->add_child($hprule);
        $campaign->add_child($configs);
        $configs->add_child($config);
        $campaign->add_child($agents);
        $agents->add_child($agent);
        $campaign->add_child($aliases);
        $aliases->add_child($alias);
        $campaign->add_child($unmatcheds);
        $unmatcheds->add_child($unmatched);
        // Les propositions avant les décisions qui en viennent, et celles-ci avant les lots : une
        // ligne restaurée retrouve la réattribution qui lui a été appliquée.
        $campaign->add_child($proposals);
        $proposals->add_child($proposal);
        $proposal->add_child($asks);
        $asks->add_child($ask);
        $campaign->add_child($reassigns);
        $reassigns->add_child($reassign);
        $campaign->add_child($batches);
        $batches->add_child($batch);
        $batch->add_child($lines);
        $lines->add_child($line);
        foreach (
            [[$prefillruns, $prefillrun], [$linekeys, $linekey], [$prefillproposals, $prefillproposal],
                [$prefilllines, $prefillline], [$publications, $publication], [$initials, $initial],
                [$worklines, $workline], [$linehistories, $linehistory], [$declarations, $declaration],
                [$verifagents, $verifagent], [$arbitrations, $arbitration], [$veriflines, $verifline],
                [$verifdecisions, $verifdecision], [$confirmrequests, $confirmrequest], [$individuals, $individual],
                [$claims, $claim], [$cnecaeditions, $cnecaedition], [$cnecafixes, $cnecafix], [$missions, $mission],
                [$missionagents, $missionagent], [$councils, $council], [$councilmembers, $councilmember],
                [$referents, $referent], [$thesisroles, $thesisrole], [$plans, $plan],
                [$planlines, $planline], [$linechanges, $linechange], [$results, $result],
                [$connectorstates, $connectorstate]] as [$wrapper, $element]
        ) {
            $campaign->add_child($wrapper);
            $wrapper->add_child($element);
        }
        $claim->add_child($claimmessages);
        $claimmessages->add_child($claimmessage);
        $campaign->add_child($notifications);
        $notifications->add_child($notification);
        $ose->add_child($mailtemplates);
        $mailtemplates->add_child($mailtemplate);
        $ose->add_child($importmaps);
        $importmaps->add_child($importmap);
        $ose->add_child($logs);
        $logs->add_child($log);
        $ose->add_child($records);
        $records->add_child($record);
        $record->add_child($recordhistories);
        $recordhistories->add_child($recordhistory);

        $ose->set_source_table('ose', ['id' => backup::VAR_ACTIVITYID]);
        // Dans l'ordre de création : une campagne est restaurée après celle qu'elle reprend.
        $campaign->set_source_table('ose_campaign', ['oseid' => backup::VAR_PARENTID], 'id ASC');
        $dept->set_source_table('ose_dept', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
        $sourcedef->set_source_table('ose_source_def', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
        // Le paramétrage et la correspondance des colonnes sont de la structure : ils suivent toujours.
        $config->set_source_table('ose_config', ['campaignid' => backup::VAR_PARENTID], 'version ASC');
        // Les règles de classement aussi. L'état des connecteurs suit avec les données utilisateur.
        $hprule->set_source_table('ose_hp_rule', ['campaignid' => backup::VAR_PARENTID], 'sortorder ASC, id ASC');
        $importmap->set_source_table('ose_import_map', ['oseid' => backup::VAR_PARENTID], 'id ASC');
        $mailtemplate->set_source_table('ose_mail_template', ['oseid' => backup::VAR_PARENTID], 'id ASC');
        if ($userinfo) {
            // Les dépôts, leurs lignes et les envois déjà faits suivent les données utilisateur : une
            // instance restaurée ne relance personne pour ce qui a déjà été envoyé.
            $batch->set_source_table('ose_source_batch', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $line->set_source_table('ose_source_line', ['batchid' => backup::VAR_PARENTID], 'id ASC');
            $notification->set_source_table('ose_notification', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            // Les agents sont des personnes : eux, leurs alias et les noms lus dans les sources ne
            // suivent qu'avec les données utilisateur.
            $agent->set_source_table('ose_agent', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $alias->set_source_table('ose_alias', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $unmatched->set_source_table('ose_unmatched', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $proposal->set_source_table('ose_reassign_proposal', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $ask->set_source_table('ose_reassign_ask', ['proposalid' => backup::VAR_PARENTID], 'id ASC');
            $reassign->set_source_table('ose_line_reassign', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $head->set_source_table('ose_dept_head', ['deptid' => backup::VAR_PARENTID], 'id ASC');
            $reopening->set_source_table('ose_reopening', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $log->set_source_table('ose_log', ['oseid' => backup::VAR_PARENTID], 'id ASC');
            // Le préremplissage, les publications et les déclarations désignent des agents.
            $prefillrun->set_source_table('ose_prefill_run', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $linekey->set_source_table('ose_line_key', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $prefillproposal->set_source_table('ose_prefill_proposal', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $prefillline->set_source_table('ose_prefill_line', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $publication->set_source_table('ose_publication', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $initial->set_source_table('ose_line_initial', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $workline->set_source_table('ose_line', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $linehistory->set_source_table('ose_line_history', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $declaration->set_source_table('ose_declaration', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $verifagent->set_source_table('ose_verif_agent', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $arbitration->set_source_table('ose_arbitration', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $verifline->set_source_table('ose_verif_line', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $verifdecision->set_source_table('ose_verif_decision', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $confirmrequest->set_source_table('ose_confirm_request', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $individual->set_source_table('ose_individual', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $claim->set_source_table('ose_claim', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $claimmessage->set_source_table('ose_claim_message', ['claimid' => backup::VAR_PARENTID], 'id ASC');
            $cnecaedition->set_source_table('ose_cneca_edition', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $cnecafix->set_source_table('ose_cneca_fix', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $mission->set_source_table('ose_mission', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $missionagent->set_source_table('ose_mission_agent', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $council->set_source_table('ose_council', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $councilmember->set_source_table('ose_council_member', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $referent->set_source_table('ose_referent', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $thesisrole->set_source_table('ose_thesis_role', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $plan->set_source_table('ose_plan', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $planline->set_source_table('ose_plan_line', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $linechange->set_source_table('ose_line_change', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $result->set_source_table('ose_result', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $connectorstate->set_source_table('ose_connector_state', ['campaignid' => backup::VAR_PARENTID], 'id ASC');
            $record->set_source_table('ose_record', ['oseid' => backup::VAR_PARENTID], 'id ASC');
            $recordhistory->set_source_table('ose_record_history', ['recordid' => backup::VAR_PARENTID], 'id ASC');
        }

        $campaign->annotate_ids('user', 'stateuser');
        $campaign->annotate_ids('user', 'forecastuser');
        $campaign->annotate_ids('user', 'planuser');
        $plan->annotate_ids('user', 'submittedby');
        $plan->annotate_ids('user', 'decidedby');
        $planline->annotate_ids('user', 'decidedby');
        $planline->annotate_ids('user', 'usermodified');
        $linechange->annotate_ids('user', 'decidedby');
        $record->annotate_ids('user', 'userid');
        $record->annotate_ids('user', 'createdby');
        $record->annotate_ids('user', 'usermodified');
        $record->annotate_ids('user', 'validatedby');
        $recordhistory->annotate_ids('user', 'userid');
        $campaign->annotate_ids('user', 'usermodified');
        $head->annotate_ids('user', 'userid');
        $sourcedef->annotate_ids('user', 'depositorid');
        $reopening->annotate_ids('user', 'userid');
        $reopening->annotate_ids('user', 'createdby');
        $log->annotate_ids('user', 'userid');
        $config->annotate_ids('user', 'usermodified');
        $agent->annotate_ids('user', 'userid');
        $agent->annotate_ids('user', 'usermodified');
        $alias->annotate_ids('user', 'usermodified');

        $batch->annotate_ids('user', 'userid');
        $batch->annotate_ids('user', 'decidedby');
        $notification->annotate_ids('user', 'userid');
        $mailtemplate->annotate_ids('user', 'usermodified');
        $hprule->annotate_ids('user', 'usermodified');
        $reassign->annotate_ids('user', 'usermodified');
        $proposal->annotate_ids('user', 'proposerid');
        $proposal->annotate_ids('user', 'arbiterid');
        $ask->annotate_ids('user', 'userid');
        $prefillrun->annotate_ids('user', 'userid');
        $prefillproposal->annotate_ids('user', 'decidedby');
        $publication->annotate_ids('user', 'userid');
        $workline->annotate_ids('user', 'usermodified');
        $linehistory->annotate_ids('user', 'userid');
        $declaration->annotate_ids('user', 'submittedby');
        $declaration->annotate_ids('user', 'usermodified');
        $verifagent->annotate_ids('user', 'userid');
        $verifagent->annotate_ids('user', 'reopenedby');
        $arbitration->annotate_ids('user', 'userid');
        $arbitration->annotate_ids('user', 'revokedby');
        $verifline->annotate_ids('user', 'usermodified');
        $verifdecision->annotate_ids('user', 'userid');
        $verifdecision->annotate_ids('user', 'revokedby');
        $confirmrequest->annotate_ids('user', 'userid');
        $confirmrequest->annotate_ids('user', 'askedby');
        $individual->annotate_ids('user', 'userid');
        $claim->annotate_ids('user', 'userid');
        $claim->annotate_ids('user', 'decidedby');
        $claim->annotate_ids('user', 'filedby');
        $claimmessage->annotate_ids('user', 'userid');
        $cnecaedition->annotate_ids('user', 'userid');
        $cnecafix->annotate_ids('user', 'userid');
        $cnecafix->annotate_ids('user', 'revokedby');
        $mission->annotate_ids('user', 'usermodified');
        $missionagent->annotate_ids('user', 'usermodified');
        $council->annotate_ids('user', 'usermodified');
        $councilmember->annotate_ids('user', 'usermodified');
        foreach ([$referent, $thesisrole] as $element) {
            $element->annotate_ids('user', 'studentid');
            $element->annotate_ids('user', 'teacherid');
        }

        $ose->annotate_files('mod_ose', 'intro', null);
        $batch->annotate_files('mod_ose', 'batchfile', 'id');
        $batch->annotate_files('mod_ose', 'attachment', 'id');
        $cnecaedition->annotate_files('mod_ose', 'cneca', 'id');
        $workline->annotate_files('mod_ose', \mod_ose\local\activity\proof::AREA, 'id');

        return $this->prepare_activity_structure($ose);
    }
}
