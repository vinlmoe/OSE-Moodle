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
    global $USER;

    $campaign = campaign_manager::get_current($cm->instance);
    $manages = has_capability('mod/ose:managecampaign', $context);

    // Destination : [page, visible pour cet utilisateur]. Déposer et suivre un département ne
    // sont proposés qu'à ceux à qui les données en donnent la responsabilité.
    $destinations = [
        'navcampaign' => ['campaign.php', $manages],
        'navdeclaration' => ['view.php', has_capability('mod/ose:declare', $context)],
        'navdeposits' => ['deposits.php', $campaign && has_capability('mod/ose:deposit', $context)
            && responsibility::sources_to_deposit($campaign->id, $USER->id)],
        'navdepartment' => ['department.php', $campaign && has_capability('mod/ose:viewdepartment', $context)
            && responsibility::departments_headed($campaign->id, $USER->id)],
        'navsources' => ['sources.php', has_capability('mod/ose:managesources', $context)],
        'navprefill' => ['prefill.php', has_capability('mod/ose:prefill', $context)],
        'navverification' => ['verification.php', has_capability('mod/ose:verify', $context)],
        'navdashboard' => ['dashboard.php', has_capability('mod/ose:viewdashboard', $context)],
        'navexports' => ['exports.php', has_capability('mod/ose:export', $context)],
        'navadministration' => ['administration.php', $manages || has_capability('mod/ose:managehr', $context)],
    ];

    $links = [];
    foreach ($destinations as $key => [$script, $visible]) {
        if ($visible && file_exists(__DIR__ . '/' . $script)) {
            $links[get_string($key, 'mod_ose')] = new moodle_url('/mod/ose/' . $script, ['id' => $cm->id]);
        }
    }
    if (!$links) {
        return '';
    }
    return html_writer::div(ose_render_actions($links, 'btn btn-secondary mr-1 mb-1'), 'ose-navlinks mb-3');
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

    return $OUTPUT->header() . $OUTPUT->heading($heading) . ose_render_navlinks($cm, $context);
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
 * arrière en bouton secondaire.
 *
 * @param array $allowed État d'arrivée => vrai si c'est un retour en arrière.
 * @param string $machine « state » ou « forecast ».
 * @param string $from État en cours.
 * @param moodle_url $transitionurl Page de confirmation.
 * @return string HTML
 */
function ose_campaign_transition_buttons(array $allowed, string $machine, string $from, moodle_url $transitionurl): string {
    $html = '';
    foreach ($allowed as $to => $backward) {
        $label = $machine === 'state' ? ose_state_label($to) : ose_forecast_label($to);
        $html .= html_writer::link(
            new moodle_url($transitionurl, ['machine' => $machine, 'from' => $from, 'to' => $to]),
            get_string($backward ? 'transitionback' : 'transitionforward', 'mod_ose', $label),
            ['class' => 'btn mr-1 mb-1 ' . ($backward ? 'btn-secondary' : 'btn-primary')]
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
