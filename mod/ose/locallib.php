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
 * Aides de navigation et de rendu de mod_ose, préfixées ose_. La logique métier n'a pas sa place
 * ici : elle vit dans les classes de \mod_ose\local.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/lib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\responsibility;

/**
 * Retrouve ce qu'une page de l'activité désigne : module de cours, cours et instance.
 *
 * La connexion et le contrôle des droits restent à la charge de la page, juste après cet appel.
 *
 * @param int $id Identifiant du module de cours.
 * @return array [$cm, $course, $ose].
 */
function ose_get_page(int $id): array {
    global $DB;

    $cm = get_coursemodule_from_id('ose', $id, 0, false, MUST_EXIST);
    $course = get_course($cm->course);
    $ose = $DB->get_record('ose', ['id' => $cm->instance], '*', MUST_EXIST);

    return [$cm, $course, $ose];
}

/**
 * Campagne désignée par l'URL, ou campagne à montrer par défaut.
 *
 * @param stdClass $ose Instance du module.
 * @param int $campaignid Identifiant demandé, 0 pour la campagne par défaut.
 * @return stdClass|null Nul si l'instance n'a encore aucune campagne.
 */
function ose_get_campaign(stdClass $ose, int $campaignid = 0): ?stdClass {
    global $DB;

    if ($campaignid) {
        return $DB->get_record('ose_campaign', ['id' => $campaignid, 'oseid' => $ose->id], '*', MUST_EXIST);
    }
    return campaign_manager::get_current($ose->id);
}

/**
 * Libellé d'un état du réalisé.
 *
 * @param string $state État.
 * @return string
 */
function ose_state_label(string $state): string {
    return get_string('state_' . $state, 'mod_ose');
}

/**
 * Libellé d'un état du prévisionnel.
 *
 * @param string $state État.
 * @return string
 */
function ose_forecast_label(string $state): string {
    return get_string('forecast_' . $state, 'mod_ose');
}

/**
 * Date d'une campagne ou d'une échéance, ou un tiret si elle n'est pas fixée.
 *
 * @param int $timestamp Date.
 * @return string
 */
function ose_format_date(int $timestamp): string {
    return $timestamp ? userdate($timestamp, get_string('strftimedatefullshort', 'langconfig')) : '–';
}

/**
 * Boutons d'action (gabarit mod_ose/actions), ou le texte de repli s'il n'y en a aucun.
 *
 * @param array $links Libellé => URL.
 * @param string $class Classes CSS de chaque bouton.
 * @param string $empty Texte affiché sans action.
 * @return string HTML
 */
function ose_render_actions(array $links, string $class = 'btn btn-sm btn-secondary mr-1 mb-1', string $empty = '–'): string {
    global $OUTPUT;

    $actions = [];
    foreach ($links as $label => $url) {
        $actions[] = ['label' => $label, 'url' => (new moodle_url($url))->out(false), 'class' => $class];
    }
    return $OUTPUT->render_from_template('mod_ose/actions', ['actions' => $actions, 'empty' => $empty]);
}

/**
 * Classe du badge d'état d'une proposition de réattribution.
 *
 * @param string $state État.
 * @return string
 */
function ose_reassign_state_class(string $state): string {
    return [
        'pending' => 'badge-warning',
        'arbitration' => 'badge-danger',
        'accepted' => 'badge-success',
        'refused' => 'badge-dark',
        'cancelled' => 'badge-secondary',
    ][$state] ?? 'badge-secondary';
}

/**
 * Badge d'état (gabarit mod_ose/status_badge). Le libellé dit l'état : la couleur ne fait que
 * l'appuyer.
 *
 * @param string $label Libellé.
 * @param string $class Classe du badge : badge-success, badge-warning, badge-secondary…
 * @return string HTML
 */
function ose_render_status_badge(string $label, string $class = 'badge-secondary'): string {
    global $OUTPUT;

    return $OUTPUT->render_from_template('mod_ose/status_badge', ['label' => $label, 'class' => $class]);
}

/**
 * Barre de navigation commune à toutes les pages de l'activité.
 *
 * Les destinations sont des boutons, dans l'ordre du travail quotidien (ce qui attend, déposer,
 * déclarer, vérifier, piloter), puis les usages ponctuels (exports), l'administration en
 * dernier. Une destination dont la page n'est pas encore livrée est masquée : la barre annonce
 * déjà toute la navigation du module, sans lien mort.
 *
 * @param stdClass $cm Module de cours.
 * @param context $context Contexte de l'activité.
 * @return string HTML
 */
function ose_render_navlinks(stdClass $cm, context $context): string {
    global $USER, $PAGE, $OUTPUT, $DB;

    $campaign = campaign_manager::get_current($cm->instance);
    $manages = has_capability('mod/ose:managecampaign', $context);
    // Une campagne autre que la courante est consultée : la barre la garde d'une page à l'autre.
    $extra = [];
    $consulted = optional_param('campaignid', 0, PARAM_INT);
    if ($consulted && (!$campaign || (int) $campaign->id !== $consulted)) {
        $other = $DB->get_record('ose_campaign', ['id' => $consulted, 'oseid' => $cm->instance]);
        if ($other) {
            $extra = ['campaignid' => $consulted];
            $campaign = $other;
        }
    }
    $myagent = $campaign && has_capability('mod/ose:declare', $context)
        ? \mod_ose\local\agent_manager::get_for_user((int) $campaign->id, (int) $USER->id) : null;

    // Destination : [page, visible pour cet utilisateur]. Déposer et suivre un département ne
    // sont proposés qu'à ceux à qui les données en donnent la responsabilité.
    $destinations = [
        'navcampaign' => ['campaign.php', $manages],
        'navdeclaration' => ['declaration.php', has_capability('mod/ose:declare', $context)],
        'navplan' => ['plan.php', $campaign && $campaign->planstate !== campaign_manager::PLAN_FERME
            && has_capability('mod/ose:declare', $context)
            && \mod_ose\local\agent_manager::get_for_user((int) $campaign->id, (int) $USER->id)],
        'navrecords' => ['record.php', has_capability('mod/ose:managerecords', $context) || ($campaign
            && has_capability('mod/ose:declare', $context)
            && \mod_ose\local\record\record_manager::agent_for_user((int) $cm->instance, (int) $campaign->id, (int) $USER->id))],
        'navdeposits' => ['deposits.php', $campaign && has_capability('mod/ose:deposit', $context)
            && responsibility::sources_to_deposit($campaign->id, $USER->id)],
        'navdepartment' => ['department.php', $campaign && has_capability('mod/ose:viewdepartment', $context)
            && responsibility::departments_headed($campaign->id, $USER->id)],
        'navsources' => ['sources.php', has_capability('mod/ose:managesources', $context)],
        'navprefill' => ['prefill.php', has_capability('mod/ose:prefill', $context)],
        'navplanadmin' => ['plan_admin.php', has_capability('mod/ose:validateplan', $context) || $manages],
        'navdeclarations' => ['declarations.php', has_any_capability(['mod/ose:managecampaign', 'mod/ose:verify',
            'mod/ose:viewall'], $context)],
        'navverification' => ['verification.php', has_capability('mod/ose:verify', $context)],
        // L'OSE individuel n'apparaît à l'agent qu'une fois mis à disposition.
        'navindividual' => ['individual.php', $myagent
            && \mod_ose\local\output\individual::published((int) $campaign->id, (int) $myagent->id)],
        'navbilan' => ['bilan.php', has_capability('mod/ose:export', $context) || has_capability('mod/ose:verify', $context)],
        'navappeals' => ['claims.php', has_capability('mod/ose:manageappeals', $context)
            || has_capability('mod/ose:verify', $context)],
        'navdashboard' => ['dashboard.php', has_capability('mod/ose:viewdashboard', $context) || ($campaign
            && has_capability('mod/ose:viewdepartment', $context) && responsibility::departments_headed($campaign->id, $USER->id))],
        'navexports' => ['exports.php', has_capability('mod/ose:export', $context)],
        'navadministration' => ['administration.php', $manages || has_capability('mod/ose:managehr', $context)],
    ];

    // Pages rattachées à une destination : elle reste mise en évidence quand on y travaille.
    $children = [
        'declaration.php' => ['view.php', 'declaration_line.php', 'declaration_add.php', 'declaration_submit.php',
            'declaration_xlsx.php', 'declaration_calc.php', 'line_changes.php'],
        'campaign.php' => ['campaign_reopen.php', 'campaign_transition.php', 'forecast.php', 'recalc.php'],
        'deposits.php' => ['deposit.php', 'deposit_grid.php'],
        'plan.php' => ['plan_line.php'],
        'record.php' => ['record_edit.php'],
        'plan_admin.php' => ['plan_settings.php'],
        'sources.php' => ['batch.php', 'batch_decide.php', 'source_definitions.php', 'sourcedef_edit.php', 'names.php',
            'name_resolve.php', 'reassign.php', 'reassign_proposal.php', 'missions.php', 'connector_options.php',
            'activity_tables.php', 'sources_self.php'],
        'prefill.php' => ['prefill_cases.php', 'prefill_proposals.php', 'prefill_publish.php', 'prefill_agent.php',
            'plan_compare.php'],
        'verification.php' => ['verify_queue.php', 'verify_agent.php', 'verify_decide.php', 'verify_bulk.php',
            'verify_ready.php', 'verify_validate.php',
            'verify_agent_state.php', 'verify_requests.php', 'verify_history.php', 'arbitrations.php', 'arbitration_edit.php',
            'arbitration.php', 'arbitrate_rule.php'],
        'individual.php' => ['cneca.php', 'claim.php'],
        'bilan.php' => ['bilan_agent.php', 'individual_publish.php', 'cneca_fix.php'],
        'claims.php' => ['appeal_extend.php'],
    ];
    if ($destinations['navappeals'][1]) {
        // Le gestionnaire ouvre un appel depuis la page des appels.
        $children['individual.php'] = ['cneca.php'];
        $children['claims.php'][] = 'claim.php';
    }
    $current = $PAGE->has_set_url() ? basename((string) $PAGE->url->get_path()) : '';
    if (!$destinations['navsources'][1]) {
        // Sans la page des sources, le rapport d'un dépôt et la réattribution relèvent de « Mes dépôts ».
        $children['deposits.php'] = array_merge($children['deposits.php'], ['batch.php', 'reassign.php', 'reassign_proposal.php']);
        if (!$destinations['navdeposits'][1]) {
            // Un enseignant y vient depuis sa déclaration.
            $children['declaration.php'] = array_merge($children['declaration.php'], ['reassign.php', 'reassign_proposal.php']);
        }
    }
    $actions = [];
    foreach ($destinations as $key => [$script, $visible]) {
        if ($visible && file_exists(__DIR__ . '/' . $script)) {
            $active = $current === $script || in_array($current, $children[$script] ?? [], true);
            $actions[] = ['label' => get_string($key, 'mod_ose'), 'class' => 'btn mr-1 mb-1 '
                . ($active ? 'btn-primary' : 'btn-secondary'), 'current' => $active,
                'url' => (new moodle_url('/mod/ose/' . $script, ['id' => $cm->id] + $extra))->out(false)];
        }
    }
    if (!$actions) {
        return '';
    }
    return html_writer::div(
        $OUTPUT->render_from_template('mod_ose/actions', ['actions' => $actions, 'empty' => '']),
        'ose-navlinks mb-3'
    );
}

/**
 * En-tête commun d'une page : en-tête Moodle, titre et barre de navigation.
 *
 * @param stdClass $cm Module de cours.
 * @param context $context Contexte de l'activité.
 * @param string $heading Titre de la page.
 * @return string HTML
 */
function ose_page_header(stdClass $cm, context $context, string $heading): string {
    global $OUTPUT;

    return $OUTPUT->header() . $OUTPUT->heading($heading) . ose_render_navlinks($cm, $context) . ose_render_requests_notice($cm);
}

/**
 * Avis des demandes de confirmation qui attendent la réponse de l'utilisateur : il les trouve
 * dès sa page d'arrivée, et sur toutes les pages de l'activité.
 *
 * @param stdClass $cm Module de cours.
 * @return string HTML
 */
function ose_render_requests_notice(stdClass $cm): string {
    global $USER, $OUTPUT, $PAGE;

    $campaign = campaign_manager::get_current($cm->instance);
    if (!$campaign || ($PAGE->has_set_url() && basename((string) $PAGE->url->get_path()) === 'confirm_answer.php')) {
        return '';
    }
    $count = count(\mod_ose\local\verification\request_manager::for_user((int) $campaign->id, (int) $USER->id));
    if (!$count) {
        return '';
    }
    $link = html_writer::link(
        new moodle_url('/mod/ose/confirm_answer.php', ['id' => $cm->id, 'campaignid' => $campaign->id]),
        get_string('verifmyrequestsopen', 'mod_ose')
    );
    return $OUTPUT->notification(get_string('verifmyrequestscount', 'mod_ose', $count) . ' ' . $link, 'warning', false);
}

/**
 * URL de retour transmise par la page appelante, ou la page par défaut si elle est absente ou
 * extérieure au site.
 *
 * @param moodle_url $default Page par défaut.
 * @return moodle_url
 */
function ose_get_returnurl(moodle_url $default): moodle_url {
    $returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
    return $returnurl !== '' ? new moodle_url($returnurl) : $default;
}

/**
 * Boutons des transitions permises d'une machine : l'avancée en bouton principal, le retour en
 * arrière en bouton secondaire. Une transition entravée est un bouton désactivé suivi de son
 * motif : on sait avant tout envoi pourquoi elle n'est pas possible.
 *
 * @param array $allowed État d'arrivée => vrai si c'est un retour en arrière.
 * @param string $machine « state » ou « forecast ».
 * @param string $from État en cours.
 * @param moodle_url $transitionurl Page de confirmation.
 * @param array $blockers État d'arrivée => motifs qui l'empêchent (campaign_manager::blockers()).
 * @return string HTML
 */
function ose_campaign_transition_buttons(
    array $allowed,
    string $machine,
    string $from,
    moodle_url $transitionurl,
    array $blockers = []
): string {
    $html = '';
    foreach ($allowed as $to => $backward) {
        $label = get_string(
            $backward ? 'transitionback' : 'transitionforward',
            'mod_ose',
            $machine === 'state' ? ose_state_label($to) : ose_forecast_label($to)
        );
        $class = 'btn mr-1 mb-1 ' . ($backward ? 'btn-secondary' : 'btn-primary');
        if (!empty($blockers[$to])) {
            $reasons = array_map(static function (array $blocker): string {
                return s($blocker['message']);
            }, $blockers[$to]);
            $html .= html_writer::span($label, $class . ' disabled', ['aria-disabled' => 'true'])
                . html_writer::span(
                    get_string('transitionblocked', 'mod_ose', implode(' ', $reasons)),
                    'small text-muted mr-3'
                );
            continue;
        }
        $html .= html_writer::link(
            new moodle_url($transitionurl, ['machine' => $machine, 'from' => $from, 'to' => $to]),
            $label,
            ['class' => $class]
        );
    }
    return $html;
}

/**
 * Garde en session les réponses d'une étape.
 *
 * @param int $cmid Module de cours.
 * @param array $answers Réponses déjà gardées.
 * @param stdClass|null $data Données de l'étape.
 * @return array Réponses à jour.
 */
function ose_wizard_keep(int $cmid, array $answers, ?stdClass $data): array {
    global $SESSION;

    foreach ((array) $data as $name => $value) {
        if (!in_array($name, ['id', 'step', 'submitbutton', 'previousstep', 'sesskey'], true) && strpos($name, '_qf__') !== 0) {
            $answers[$name] = $value;
        }
    }
    $SESSION->mod_ose_newcampaign[$cmid] = $answers;
    return $answers;
}

/**
 * Campagne sur laquelle une page de l'administration travaille. Sans campagne, la page renvoie
 * au suivi des campagnes, où l'on peut en créer une.
 *
 * @param stdClass $ose Instance du module.
 * @param stdClass $cm Module de cours.
 * @param int $campaignid Identifiant demandé, 0 pour la campagne par défaut.
 * @return stdClass
 */
function ose_require_campaign(stdClass $ose, stdClass $cm, int $campaignid = 0): stdClass {
    $campaign = ose_get_campaign($ose, $campaignid);
    if (!$campaign) {
        redirect(
            new moodle_url('/mod/ose/view.php', ['id' => $cm->id]),
            get_string('error:nocampaign', 'mod_ose'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
    return $campaign;
}

/**
 * Personnes inscrites à l'activité, pour une liste déroulante.
 *
 * @param context $context Contexte de l'activité.
 * @return string[] Identifiant d'utilisateur => nom complet.
 */
function ose_user_menu(context $context): array {
    $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
    $menu = [];
    foreach (get_enrolled_users($context, 'mod/ose:view', 0, 'u.id, ' . $fields, 'u.lastname, u.firstname') as $user) {
        $menu[$user->id] = fullname($user);
    }
    return $menu;
}

/**
 * En-tête de colonne triable : un lien qui trie sur la colonne, ou inverse le tri en cours.
 *
 * @param moodle_url $listurl URL de la liste, filtres compris.
 * @param string $column Colonne.
 * @param string $label Libellé.
 * @param string $sort Colonne du tri en cours.
 * @param string $dir Sens du tri en cours.
 * @return string HTML
 */
function ose_sort_header(moodle_url $listurl, string $column, string $label, string $sort, string $dir): string {
    $next = ($sort === $column && $dir === 'ASC') ? 'DESC' : 'ASC';
    $suffix = '';
    if ($sort === $column) {
        $suffix = ' ' . html_writer::span(get_string($dir === 'ASC' ? 'sortasc' : 'sortdesc', 'mod_ose'), 'sr-only')
            . html_writer::span($dir === 'ASC' ? '▲' : '▼', '', ['aria-hidden' => 'true']);
    }
    return html_writer::link(new moodle_url($listurl, ['tsort' => $column, 'tdir' => $next]), $label) . $suffix;
}

/**
 * Exige au moins une capacité parmi plusieurs ; à défaut, l'accès est refusé au nom de la première.
 *
 * @param string[] $capabilities Capacités dont une suffit.
 * @param context $context Contexte.
 */
function ose_require_any_capability(array $capabilities, context $context): void {
    if (!has_any_capability($capabilities, $context)) {
        throw new required_capability_exception($context, reset($capabilities), 'nopermissions', '');
    }
}

/**
 * Onglets du paramétrage : une page par section, puis les versions.
 *
 * @param stdClass $cm Module de cours.
 * @param stdClass $campaign Campagne.
 * @param string $current Onglet affiché.
 * @param int $version Version consultée en lecture seule, 0 pour le paramétrage en cours.
 * @return string HTML
 */
function ose_parameter_tabs(stdClass $cm, stdClass $campaign, string $current, int $version = 0): string {
    global $OUTPUT;

    $tabs = [];
    $params = ['id' => $cm->id, 'campaignid' => $campaign->id];
    $versionparam = $version ? ['version' => $version] : [];
    foreach (\mod_ose\local\config\config_manager::SECTIONS as $section) {
        // Une version ancienne se parcourt page par page : les onglets la gardent.
        $url = new moodle_url('/mod/ose/parameters.php', $params + ['section' => $section] + $versionparam);
        $tabs[] = new tabobject($section, $url, get_string('configsection_' . $section, 'mod_ose'));
    }
    $tabs[] = new tabobject(
        'versions',
        new moodle_url('/mod/ose/parameters_versions.php', $params),
        get_string('configversions', 'mod_ose')
    );
    return $OUTPUT->tabtree($tabs, $current);
}

/**
 * Aide à la saisie d'une formule : ce qu'elle peut lire (gabarit mod_ose/formula_help).
 *
 * @param array $available Groupes rendus par item_codec::available().
 * @return string HTML
 */
function ose_render_formula_help(array $available): string {
    global $OUTPUT;

    $groups = [];
    foreach ($available as $key => $names) {
        if ($names) {
            $groups[] = ['title' => get_string('formulahelp_' . $key, 'mod_ose'), 'names' => implode(', ', $names)];
        }
    }
    return $OUTPUT->render_from_template('mod_ose/formula_help', ['groups' => $groups]);
}

/**
 * Détail d'un calcul (gabarit mod_ose/calc_trace).
 *
 * @param \mod_ose\local\calc\trace $trace Trace rendue par l'interpréteur.
 * @return string HTML
 */
function ose_render_calc_trace(\mod_ose\local\calc\trace $trace): string {
    global $OUTPUT;

    $format = static function ($value): string {
        if ($value === null) {
            return get_string('calcempty', 'mod_ose');
        }
        if (is_bool($value)) {
            return get_string($value ? 'yes' : 'no');
        }
        if ($value instanceof \mod_ose\local\calc\decimal || is_float($value) || is_int($value)) {
            return \mod_ose\local\calc\decimal::format($value, 4);
        }
        return (string) $value;
    };
    $substitutions = [];
    foreach ($trace->substitutions as $name => $value) {
        $substitutions[] = ['name' => $name, 'value' => $format($value)];
    }
    $lookups = [];
    foreach ($trace->lookups as $lookup) {
        $lookups[] = ['table' => $lookup['table'], 'keys' => implode(' ; ', $lookup['keys']), 'found' => $lookup['found'],
            'value' => $format($lookup['value'])];
    }
    $aggregates = [];
    foreach ($trace->aggregates as $aggregate) {
        $aggregates[] = ['function' => $aggregate['function'], 'field' => $aggregate['field'],
            'criteria' => $aggregate['criteria'], 'count' => $aggregate['count'],
            'value' => \mod_ose\local\calc\decimal::format($aggregate['value'], 4)];
    }
    return $OUTPUT->render_from_template('mod_ose/calc_trace', [
        'label' => $trace->label !== '' ? format_string($trace->label) : '',
        'formula' => $trace->formula,
        'hasresult' => !$trace->error,
        'result' => $format($trace->exact ?? $trace->value),
        'error' => $trace->error ? $trace->error->get_message() : '',
        'substitutions' => $substitutions,
        'lookups' => $lookups,
        'aggregates' => $aggregates,
        'version' => $trace->version,
    ]);
}

/**
 * Badge de l'état d'une source attendue ou d'un lot de dépôt.
 *
 * @param string $status « missing », « late » ou un état de lot.
 * @return string HTML
 */
function ose_source_status_badge(string $status): string {
    $classes = ['missing' => 'badge-secondary', 'late' => 'badge-danger', 'draft' => 'badge-secondary',
        'submitted' => 'badge-info', 'checked' => 'badge-warning', 'accepted' => 'badge-success', 'rejected' => 'badge-danger',
        'replaced' => 'badge-secondary'];
    return ose_render_status_badge(get_string('sourcestatus_' . $status, 'mod_ose'), $classes[$status] ?? 'badge-secondary');
}

/**
 * Liens vers les fichiers d'un lot de dépôt.
 *
 * @param context $context Contexte de l'activité.
 * @param int $batchid Lot.
 * @param string $area Zone de fichiers.
 * @return string[] Liens HTML.
 */
function ose_batch_file_links(context $context, int $batchid, string $area): array {
    $links = [];
    foreach (get_file_storage()->get_area_files($context->id, 'mod_ose', $area, $batchid, 'filename', false) as $file) {
        $url = moodle_url::make_pluginfile_url($context->id, 'mod_ose', $area, $batchid, '/', $file->get_filename(), true);
        $links[] = html_writer::link($url, s($file->get_filename()));
    }
    return $links;
}

/**
 * Données du gabarit mod_ose/cneca_table : en-têtes, lignes (sous-totaux en gras), valeurs à une
 * décimale, « – » pour zéro ; la ligne « Non classé » est masquée si elle est nulle.
 *
 * @param array $table Tableau (\mod_ose\local\output\cneca::table()).
 * @param string $caption Légende.
 * @return array
 */
function ose_cneca_template(array $table, string $caption = ''): array {
    $vocabulary = \mod_ose\local\output\vocabulary::class;
    $columns = [];
    foreach ($table['columns'] as $label) {
        $columns[] = ['label' => $label];
    }
    $rows = [];
    foreach ($table['rows'] as $row => [$label, $axis]) {
        if ($row === $vocabulary::CNECA_UNCLASSIFIED && $table['cells'][$row][$vocabulary::CNECA_TOTAL]->is_zero()) {
            continue;
        }
        $cells = [];
        foreach (array_keys($table['columns']) as $column) {
            $cells[] = ['value' => \mod_ose\local\output\cneca::format($table['cells'][$row][$column]),
                'key' => $row . '|' . $column];
        }
        $rows[] = ['label' => $label, 'subtotal' => $axis === $vocabulary::AXIS_SUBTOTAL, 'cells' => $cells];
    }
    return ['caption' => $caption, 'activity' => get_string('cnecaactivity', 'mod_ose'), 'columns' => $columns,
        'rows' => $rows];
}

/**
 * Encadré du dossier permanent dans l'onglet d'une rubrique de la déclaration : les entrées de
 * l'année et le lien pour en déclarer, à tout moment.
 *
 * @param stdClass $cm Module de cours.
 * @param stdClass $campaign Campagne.
 * @param stdClass $access Résultat de declaration_view::access().
 * @param string $rubricid Rubrique.
 * @return string HTML
 */
function ose_record_summary(stdClass $cm, stdClass $campaign, stdClass $access, string $rubricid): string {
    global $OUTPUT;

    $manager = \mod_ose\local\record\record_manager::class;
    $settings = $access->settings;
    $rubric = $settings->rubric($rubricid);
    $datefield = $manager::date_field($settings, $rubricid);
    $items = [];
    foreach ($manager::for_person((int) $campaign->oseid, $access->agent) as $record) {
        if ($record->rubric !== $rubricid || !$manager::overlaps($record, $campaign)) {
            continue;
        }
        $data = (array) json_decode((string) $record->data, true);
        unset($data[$datefield]);
        $values = array_filter(array_map('strval', $data), 'strlen');
        $badge = $manager::is_pending($record)
            ? ' ' . ose_render_status_badge(get_string('recordpending', 'mod_ose'), 'badge-warning') : '';
        $items[] = s($manager::period($record)) . ' · ' . s(implode(' · ', $values)) . $badge;
    }
    $html = html_writer::tag('p', get_string('recordinyear', 'mod_ose', format_string($rubric['label'])));
    $html .= $items ? html_writer::alist($items) : html_writer::tag(
        'p',
        get_string('recordnone', 'mod_ose'),
        ['class' => 'text-muted']
    );
    $params = ['id' => $cm->id, 'campaignid' => $campaign->id] + ($access->own ? [] : ['agentid' => $access->agent->id]);
    $links = [];
    if ($access->own) {
        $links[get_string('recordadd', 'mod_ose')] = new moodle_url('/mod/ose/record_edit.php', $params + ['rubric' => $rubricid]);
    }
    $context = context_module::instance($cm->id);
    if ($access->own || has_capability('mod/ose:managerecords', $context)) {
        $links[get_string('recordsopen', 'mod_ose')] = new moodle_url('/mod/ose/record.php', $params);
    }
    $html .= ose_render_actions($links, 'btn btn-sm btn-secondary mr-1 mb-1', '');
    return $OUTPUT->box($html, 'generalbox ose-record-summary');
}
