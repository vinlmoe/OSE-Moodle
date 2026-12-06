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

namespace mod_ose\local\declaration;

use mod_ose\local\agent_manager;
use mod_ose\local\prefill\settings;

/**
 * Ce que les pages de la déclaration ont en commun : qui lit quelle déclaration, l'en-tête
 * (état, échéance, reste à faire) et les onglets.
 *
 * L'agent lit et modifie la sienne ; le responsable d'un département lit celles de son
 * département, sans les rubriques confidentielles quand le paramétrage le demande ; le
 * gestionnaire, le validateur et la RH lisent toutes les déclarations. Personne d'autre.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_view {
    /** Onglet de la synthèse. */
    const TAB_SUMMARY = 'summary';

    /** Onglet du reste à faire : lignes à confirmer ou incomplètes, toutes rubriques. */
    const TAB_TODO = 'todo';

    /** Classes des badges d'état. */
    const STATE_CLASSES = [
        declaration_manager::STATE_UNPUBLISHED => 'badge-secondary',
        declaration_manager::STATE_TOCOMPLETE => 'badge-warning',
        declaration_manager::STATE_SUBMITTED => 'badge-info',
        declaration_manager::STATE_INREVIEW => 'badge-info',
        declaration_manager::STATE_AWAITING => 'badge-warning',
        declaration_manager::STATE_VALIDATED => 'badge-success',
        declaration_manager::STATE_REOPENED => 'badge-warning',
        declaration_manager::STATE_NOTSUBMITTED => 'badge-danger',
    ];

    /**
     * Déclaration demandée et droits de la personne qui la lit. Un accès non permis lève une exception.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Personne qui lit.
     * @param int $agentid Agent demandé, 0 pour soi.
     * @return \stdClass agent (nul si la personne n'a pas de fiche), own (sa propre déclaration),
     *      hidden (rubriques masquées au lecteur), rules, settings.
     */
    public static function access(\context_module $context, \stdClass $campaign, int $userid, int $agentid): \stdClass {
        global $DB;

        $settings = new settings((int) $campaign->id);
        $result = (object) ['agent' => null, 'own' => true, 'hidden' => [], 'settings' => $settings,
            'rules' => new line_rules($settings)];
        if (!$agentid) {
            require_capability('mod/ose:declare', $context, $userid);
            $result->agent = agent_manager::get_for_user((int) $campaign->id, $userid);
            return $result;
        }
        $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id]);
        if ($agent && (int) $agent->userid === $userid) {
            require_capability('mod/ose:declare', $context, $userid);
            $result->agent = $agent;
            return $result;
        }
        if (!$agent || !agent_manager::can_view($context, $agent, $userid)) {
            throw new \required_capability_exception($context, 'mod/ose:viewdepartment', 'nopermissions', '');
        }
        $result->own = false;
        $result->agent = agent_manager::for_reader($context, $agent, $userid);
        if (!self::reads_all($context, $userid) && $settings->text('confidentialite_responsables') === '1') {
            $result->hidden = $settings->words('rubriques_sans_ose');
        }
        return $result;
    }

    /**
     * La personne lit-elle toutes les déclarations (gestion, vérification, RH, direction) ?
     *
     * @param \context_module $context Contexte.
     * @param int $userid Personne.
     * @return bool
     */
    public static function reads_all(\context_module $context, int $userid): bool {
        return has_any_capability(
            ['mod/ose:managehr', 'mod/ose:managecampaign', 'mod/ose:verify', 'mod/ose:viewall'],
            $context,
            $userid
        );
    }

    /**
     * Badge de l'état d'une déclaration.
     *
     * @param string $state État.
     * @return string HTML
     */
    public static function state_badge(string $state): string {
        return ose_render_status_badge(
            get_string('declstate_' . $state, 'mod_ose'),
            self::STATE_CLASSES[$state] ?? 'badge-secondary'
        );
    }

    /**
     * En-tête de la déclaration : état et phrase qui dit ce qu'on attend, échéance, reste à
     * faire (chaque compteur mène à la liste filtrée) et boutons de la soumission.
     *
     * @param \stdClass $cm Module de cours.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $access Résultat de access().
     * @param \stdClass|null $declaration Déclaration.
     * @param array $counts État => nombre de lignes (toconfirm, incomplete).
     * @return string HTML
     */
    public static function header(
        \stdClass $cm,
        \stdClass $campaign,
        \stdClass $access,
        ?\stdClass $declaration,
        array $counts
    ): string {
        global $OUTPUT;

        $state = declaration_manager::state($declaration);
        $mode = declaration_manager::mode($campaign, $declaration);
        $params = ['id' => $cm->id, 'campaignid' => $campaign->id] + ($access->own ? [] : ['agentid' => $access->agent->id]);
        $prefix = $access->own ? 'declstatehelp_' : 'declstatereader_';
        if ($state === declaration_manager::STATE_TOCOMPLETE && $mode === declaration_manager::MODE_FORECAST) {
            $key = $prefix . 'forecast';
        } else if ($state === declaration_manager::STATE_TOCOMPLETE && $mode === declaration_manager::MODE_READONLY) {
            $key = $prefix . 'closed';
        } else {
            $key = $prefix . $state;
        }
        $sentence = self::state_badge($state) . ' ' . get_string($key, 'mod_ose');
        $html = \html_writer::tag('p', $sentence, ['data-ose-decl-state' => '']);
        $due = declaration_manager::due($campaign, $declaration);
        if ($due && $declaration) {
            $html .= \html_writer::tag('p', get_string('declarationdueon', 'mod_ose', ose_format_date($due)));
        }
        $reason = self::reopen_reason($campaign, $access->agent, $declaration);
        if ($reason !== '') {
            // L'agent sait pourquoi sa déclaration lui est rendue, sans avoir à le demander.
            $html .= $OUTPUT->notification(get_string('declarationreopenedreason', 'mod_ose', s($reason)), 'warning', false);
        }
        if ($declaration && !empty($declaration->timesubmitted)) {
            $html .= \html_writer::tag('p', get_string(
                'declarationsubmittedon',
                'mod_ose',
                userdate((int) $declaration->timesubmitted)
            ), ['class' => 'small text-muted']);
        }
        if ($declaration) {
            $items = [];
            foreach ([line_rules::STATUS_TOCONFIRM, line_rules::STATUS_INCOMPLETE] as $status) {
                $url = new \moodle_url('/mod/ose/declaration.php', $params + ['tab' => self::TAB_TODO, 'filter' => $status]);
                $text = \html_writer::span((string) $counts[$status], '', ['data-ose-todo-count' => $status]);
                $items[] = \html_writer::link($url, get_string('todo_' . $status, 'mod_ose', $text));
            }
            $missions = \mod_ose\local\activity\proof::agent_missions_missing((int) $campaign->id, (int) $access->agent->id);
            if ($missions) {
                $items[] = \html_writer::link(
                    new \moodle_url('/mod/ose/declaration.php', $params + ['tab' => \mod_ose\local\prefill\line_builder::MISSIONS]),
                    get_string('todo_missionproofs', 'mod_ose', count($missions))
                );
            }
            $html .= \html_writer::tag(
                'p',
                get_string('todo', 'mod_ose') . ' ' . implode(' · ', $items),
                ['data-ose-todo' => '']
            );
        }
        $buttons = [];
        if ($access->own && $mode === declaration_manager::MODE_FULL) {
            $buttons[get_string('submitdeclaration', 'mod_ose')] = new \moodle_url('/mod/ose/declaration_submit.php', $params);
        }
        if ($access->own && declaration_manager::can_recall($campaign, $declaration)) {
            $buttons[get_string('recalldeclaration', 'mod_ose')] = new \moodle_url(
                '/mod/ose/declaration_submit.php',
                $params + ['action' => 'recall']
            );
        }
        if ($declaration) {
            $buttons[get_string('declarationexport', 'mod_ose')] = new \moodle_url('/mod/ose/declaration_xlsx.php', $params);
        }
        if ($access->own && $mode !== declaration_manager::MODE_READONLY) {
            $buttons[get_string('declarationimport', 'mod_ose')] = new \moodle_url(
                '/mod/ose/declaration_xlsx.php',
                $params + ['action' => 'import']
            );
        }
        if ($buttons) {
            $html .= \html_writer::div(ose_render_actions($buttons, 'btn btn-secondary mr-1 mb-1', ''), 'mb-2');
        }
        return $OUTPUT->box($html, 'generalbox ose-declaration-header');
    }

    /**
     * Motif de la réouverture individuelle d'une déclaration rouverte, vide sinon.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass|null $agent Agent.
     * @param \stdClass|null $declaration Déclaration.
     * @return string
     */
    public static function reopen_reason(\stdClass $campaign, ?\stdClass $agent, ?\stdClass $declaration): string {
        global $DB;

        if (!$agent || !$agent->userid || declaration_manager::state($declaration) !== declaration_manager::STATE_REOPENED) {
            return '';
        }
        return (string) $DB->get_field('ose_reopening', 'reason', ['campaignid' => $campaign->id, 'userid' => $agent->userid]);
    }

    /**
     * Onglets : la synthèse d'abord, puis une rubrique par onglet, avec le nombre de ses lignes à confirmer.
     *
     * @param \stdClass $cm Module de cours.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $access Résultat de access().
     * @param array $bystatus Rubrique => [toconfirm => n, incomplete => n].
     * @param string $current Onglet courant.
     * @return string HTML
     */
    public static function tabs(\stdClass $cm, \stdClass $campaign, \stdClass $access, array $bystatus, string $current): string {
        global $OUTPUT;

        $params = ['id' => $cm->id, 'campaignid' => $campaign->id] + ($access->own ? [] : ['agentid' => $access->agent->id]);
        $tabs = [new \tabobject(
            self::TAB_SUMMARY,
            new \moodle_url('/mod/ose/declaration.php', $params + ['tab' => self::TAB_SUMMARY]),
            get_string('declarationsummary', 'mod_ose')
        )];
        foreach ($access->settings->rubrics() as $rubricid => $rubric) {
            if (in_array($rubricid, $access->hidden, true)) {
                continue;
            }
            $count = (int) ($bystatus[$rubricid][line_rules::STATUS_TOCONFIRM] ?? 0);
            $label = format_string($rubric['label']) . ' ' . \html_writer::span(
                get_string('tabtoconfirm', 'mod_ose', $count),
                'badge ' . ($count ? 'badge-warning' : 'badge-light'),
                ['data-ose-tab-count' => $rubricid]
            );
            $tabs[] = new \tabobject(
                $rubricid,
                new \moodle_url('/mod/ose/declaration.php', $params + ['tab' => $rubricid]),
                $label,
                format_string($rubric['label'])
            );
        }
        return $OUTPUT->tabtree($tabs, $current);
    }

    /**
     * Données du gabarit de la synthèse.
     *
     * @param \stdClass $access Résultat de access().
     * @param bool $sensitive La personne lit-elle les dates d'absence ?
     * @param \moodle_url|null $detail Page du détail d'un calcul, à compléter par la période et l'indicateur.
     * @return array
     */
    public static function summary(\stdClass $access, bool $sensitive, ?\moodle_url $detail = null): array {
        $agent = $access->agent;
        $result = synthesis::compute($access->rules, $agent, $access->hidden);
        $depts = \mod_ose\local\department_manager::menu((int) $agent->campaignid);
        $identity = [
            ['label' => get_string('agent', 'mod_ose'), 'value' => s(trim($agent->lastname . ' ' . $agent->firstname))],
            ['label' => get_string('agentstatus', 'mod_ose'), 'value' => s(trim($agent->status . ' ' . $agent->corps))],
            ['label' => get_string('department', 'mod_ose'),
                'value' => $depts[$agent->deptid] ?? get_string('nodepartment', 'mod_ose')],
            ['label' => get_string('agentquota', 'mod_ose'), 'value' => format_float((float) $agent->quota, 2, true, true) . ' %'],
        ];
        if ($sensitive && !empty($agent->onleave)) {
            $identity[] = ['label' => get_string('agentleave', 'mod_ose'), 'value' => get_string(
                'periodfromto',
                'mod_ose',
                ['from' => ose_format_date((int) $agent->leavestart), 'to' => ose_format_date((int) $agent->leaveend)]
            )];
        }
        if (!empty($agent->januaryentry)) {
            $identity[] = ['label' => get_string('agentjanuaryentry', 'mod_ose'), 'value' => get_string('yes')];
        }
        $indicators = [];
        foreach ($result->indicators as $indicator) {
            $row = ['label' => $indicator['label']];
            foreach (['value' => 'realised', 'forecast' => 'forecast'] as $key => $mode) {
                $row[$key] = $indicator[$key] === null ? '–' : (is_bool($indicator[$key])
                    ? get_string($indicator[$key] ? 'yes' : 'no') : line_presenter::eqtd($indicator[$key]));
                $row[$key . 'url'] = $detail ? (new \moodle_url($detail, ['mode' => $mode, 'item' => $indicator['id']]))->out(false)
                    : '';
            }
            $indicators[] = $row;
        }
        $blocks = [];
        foreach (['realised' => true, 'forecast' => false] as $name => $toconfirm) {
            $block = $result->$name;
            $rows = [];
            foreach ($block->rows as $row) {
                $rows[] = ['rubric' => $row['rubriclabel'], 'context' => s($row['context']),
                    'hours' => self::hours($result->types, $row['hours']), 'toconfirm' => line_presenter::eqtd($row['toconfirm']),
                    'eqtd' => line_presenter::eqtd($row['eqtd'])];
            }
            $blocks[] = [
                'title' => get_string('summary' . $name, 'mod_ose'),
                'showtoconfirm' => $toconfirm,
                'types' => array_map(static function (string $type): array {
                    return ['label' => $type === '' ? '–' : s($type)];
                }, $result->types),
                'rows' => $rows,
                'hasrows' => (bool) $rows,
                'total' => ['hours' => self::hours($result->types, $block->total['hours']),
                    'toconfirm' => line_presenter::eqtd($block->total['toconfirm']),
                    'eqtd' => line_presenter::eqtd($block->total['eqtd'])],
                'empty' => get_string('summarynoline', 'mod_ose'),
            ];
        }
        return ['identity' => $identity, 'indicators' => $indicators, 'hasindicators' => (bool) $indicators, 'blocks' => $blocks];
    }

    /**
     * Heures d'une ligne de la synthèse, dans l'ordre des colonnes.
     *
     * @param string[] $types Colonnes.
     * @param array $hours Type => heures.
     * @return array [{value}].
     */
    private static function hours(array $types, array $hours): array {
        $cells = [];
        foreach ($types as $type) {
            $cells[] = ['value' => isset($hours[$type]) ? format_float($hours[$type], 2, true, true) : ''];
        }
        return $cells;
    }

    /**
     * Nombre de lignes par page de la grille : au plus 100, et assez peu pour que le formulaire
     * reste sous la limite max_input_vars de PHP.
     *
     * @param int $inputs Champs envoyés par ligne, au plus.
     * @return int
     */
    public static function per_page(int $inputs): int {
        $limit = (int) ini_get('max_input_vars') ?: 1000;
        return max(10, min(100, intdiv($limit - 50, max(1, $inputs + 1))));
    }

    /**
     * Filtres de la grille.
     *
     * @return string[] Filtre => clé de chaîne.
     */
    public static function filters(): array {
        return ['' => 'gridfilter_all', line_rules::STATUS_TOCONFIRM => 'gridfilter_toconfirm',
            line_rules::STATUS_INCOMPLETE => 'gridfilter_incomplete', 'changed' => 'gridfilter_changed',
            line_rules::ORIGIN_AGENT => 'gridfilter_added',
            \mod_ose\local\prefill\publisher::ORIGIN_ESTABLISHMENT => 'gridfilter_establishment'];
    }

    /**
     * Filtre et trie les lignes d'une rubrique.
     *
     * @param \stdClass[] $lines Lignes.
     * @param string $filter Un des filtres de filters().
     * @param string $search Texte cherché dans l'identifiant et les valeurs.
     * @param string $sort « ref », « eqtd » ou un champ.
     * @param string $dir ASC ou DESC.
     * @return \stdClass[]
     */
    public static function filter_lines(array $lines, string $filter, string $search, string $sort, string $dir): array {
        $search = \core_text::strtolower(trim($search));
        $lines = array_values(array_filter($lines, static function (\stdClass $line) use ($filter, $search): bool {
            if ($filter === 'changed' && empty($line->changed)) {
                return false;
            }
            if ($filter === line_rules::ORIGIN_AGENT && line_rules::is_prefilled($line)) {
                return false;
            }
            // Lignes ajoutées par l'établissement après la publication, annoncées sur la page d'arrivée.
            $establishment = \mod_ose\local\prefill\publisher::ORIGIN_ESTABLISHMENT;
            if ($filter === $establishment && $line->origin !== $establishment) {
                return false;
            }
            $bystatus = in_array($filter, [line_rules::STATUS_TOCONFIRM, line_rules::STATUS_INCOMPLETE], true);
            if ($bystatus && $line->status !== $filter) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $text = $line->ref . ' ' . implode(' ', array_map('strval', array_filter(
                (array) json_decode((string) $line->data, true),
                'is_scalar'
            )));
            return strpos(\core_text::strtolower($text), $search) !== false;
        }));
        usort($lines, static function (\stdClass $a, \stdClass $b) use ($sort): int {
            if ($sort === 'eqtd') {
                return [(float) $a->eqtd, $a->ref] <=> [(float) $b->eqtd, $b->ref];
            }
            if ($sort === 'ref') {
                return strcmp($a->ref, $b->ref);
            }
            $va = (string) (json_decode((string) $a->data, true)[$sort] ?? '');
            $vb = (string) (json_decode((string) $b->data, true)[$sort] ?? '');
            $cmp = is_numeric($va) && is_numeric($vb) ? (float) $va <=> (float) $vb : strcoll($va, $vb);
            return $cmp ?: strcmp($a->ref, $b->ref);
        });
        return $dir === 'DESC' ? array_reverse($lines) : $lines;
    }

    /**
     * Tableau des déclarations d'une liste d'agents : nom, état (badge), lignes à confirmer et
     * incomplètes, lien vers la déclaration, et actions propres à la page qui l'affiche.
     *
     * @param \stdClass $cm Module de cours.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $agents Agents.
     * @param string $state État retenu, vide pour tous.
     * @param callable|null $actions Fonction (agent, déclaration) => [libellé => URL] d'actions en plus.
     * @return \html_table|null Nul si aucun agent ne répond.
     */
    public static function list_table(
        \stdClass $cm,
        \stdClass $campaign,
        array $agents,
        string $state,
        ?callable $actions = null
    ): ?\html_table {
        global $DB;

        $declarations = [];
        foreach ($DB->get_records('ose_declaration', ['campaignid' => $campaign->id]) as $declaration) {
            $declarations[$declaration->agentid] = $declaration;
        }
        $counts = [];
        $rows = $DB->get_recordset_sql(
            "SELECT agentid, status, COUNT(1) AS n FROM {ose_line}
             WHERE campaignid = :campaignid AND status <> :ok GROUP BY agentid, status",
            ['campaignid' => $campaign->id, 'ok' => line_rules::STATUS_OK]
        );
        foreach ($rows as $row) {
            $counts[$row->agentid][$row->status] = (int) $row->n;
        }
        $rows->close();
        $table = new \html_table();
        $table->attributes['class'] = 'generaltable ose-declarations';
        $table->head = [get_string('agent', 'mod_ose'), get_string('declarationstate', 'mod_ose'),
            get_string('gridfilter_toconfirm', 'mod_ose'), get_string('gridfilter_incomplete', 'mod_ose'), get_string('actions')];
        foreach ($agents as $agent) {
            $declaration = $declarations[$agent->id] ?? null;
            $current = declaration_manager::state($declaration);
            if ($state !== '' && $current !== $state) {
                continue;
            }
            $links = [];
            if ($declaration) {
                $links[get_string('declarationview', 'mod_ose')] = new \moodle_url(
                    '/mod/ose/declaration.php',
                    ['id' => $cm->id, 'campaignid' => $campaign->id, 'agentid' => $agent->id]
                );
            }
            if ($actions) {
                $links += $actions($agent, $declaration);
            }
            $table->data[] = [
                s(trim($agent->lastname . ' ' . $agent->firstname)),
                self::state_badge($current),
                (string) ($counts[$agent->id][line_rules::STATUS_TOCONFIRM] ?? 0),
                (string) ($counts[$agent->id][line_rules::STATUS_INCOMPLETE] ?? 0),
                ose_render_actions($links),
            ];
        }
        return $table->data ? $table : null;
    }

    /**
     * Choix du filtre d'état d'une liste de déclarations.
     *
     * @return string[] État => libellé.
     */
    public static function state_menu(): array {
        $menu = ['' => get_string('all')];
        foreach (declaration_manager::STATES as $state) {
            $menu[$state] = get_string('declstate_' . $state, 'mod_ose');
        }
        return $menu;
    }
}
