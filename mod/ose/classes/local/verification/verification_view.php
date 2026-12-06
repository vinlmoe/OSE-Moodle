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

namespace mod_ose\local\verification;

use mod_ose\local\calc\decimal;

/**
 * Présentation de la vérification : libellés, badges, résumé des lignes, file de travail,
 * compteurs de la page d'arrivée et graphique initial / déclaré.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verification_view {
    /** Classes des badges d'état. */
    const STATUS_CLASSES = [
        vocabulary::STATUS_VALIDATED => 'badge-success',
        vocabulary::STATUS_TOCHECK => 'badge-warning',
        vocabulary::STATUS_INCOMPLETE => 'badge-danger',
        vocabulary::STATUS_WAITING => 'badge-info',
        vocabulary::STATUS_NOTCOUNTED => 'badge-secondary',
        vocabulary::STATUS_REPLACED => 'badge-secondary',
        vocabulary::STATUS_REFUSED => 'badge-dark',
    ];

    /** Colonnes triables de la file. */
    const SORTS = ['agent' => 'a.lastname, a.firstname, v.id', 'ref' => 'v.ref', 'rubric' => 'v.rubric, v.id',
        'nature' => 'v.nature, v.id', 'status' => 'v.status, v.id', 'declared' => 'v.declaredeqtd',
        'priority' => 'va.alert DESC, a.lastname, a.firstname, v.id'];

    /**
     * Badge.
     *
     * @param string $label Libellé.
     * @param string $class Classe du badge.
     * @return string HTML
     */
    public static function badge(string $label, string $class): string {
        global $OUTPUT;

        return $OUTPUT->render_from_template('mod_ose/status_badge', ['label' => $label, 'class' => $class]);
    }

    /**
     * Badge d'état d'une ligne.
     *
     * @param string $status État.
     * @return string HTML
     */
    public static function status_badge(string $status): string {
        if ($status === '') {
            return '';
        }
        return self::badge(
            get_string('verifstatus_' . $status, 'mod_ose'),
            self::STATUS_CLASSES[$status] ?? 'badge-secondary'
        );
    }

    /**
     * Badge de nature d'écart.
     *
     * @param \stdClass $row Ligne en vérification.
     * @return string HTML
     */
    public static function nature_badge(\stdClass $row): string {
        $class = $row->nature === classifier::NATURE_IDENTICAL ? 'badge-light' : 'badge-primary';
        $html = self::badge(get_string('verifnature_' . $row->nature, 'mod_ose'), $class);
        if (!empty($row->uncertain)) {
            $html .= ' ' . self::badge(get_string('verifuncertain', 'mod_ose'), 'badge-warning');
        }
        return $html;
    }

    /**
     * Libellé d'un circuit.
     *
     * @param \stdClass $tools Outils.
     * @param string $circuit Circuit.
     * @return string
     */
    public static function circuit_label(\stdClass $tools, string $circuit): string {
        if ($circuit === '') {
            return '';
        }
        return format_string((string) ($tools->circuits[$circuit]['label'] ?? $circuit));
    }

    /**
     * Circuits pour une liste déroulante.
     *
     * @param \stdClass $tools Outils.
     * @return string[]
     */
    public static function circuit_menu(\stdClass $tools): array {
        $menu = [];
        foreach ($tools->circuits as $id => $circuit) {
            $menu[$id] = format_string((string) $circuit['label']);
        }
        return $menu;
    }

    /**
     * Libellé d'une rubrique.
     *
     * @param \stdClass $tools Outils.
     * @param string $rubric Rubrique.
     * @return string
     */
    public static function rubric_label(\stdClass $tools, string $rubric): string {
        $definition = $tools->settings->rubric($rubric);
        return $definition ? format_string((string) $definition['label']) : s($rubric);
    }

    /**
     * Rubriques pour une liste déroulante.
     *
     * @param \stdClass $tools Outils.
     * @return string[]
     */
    public static function rubric_menu(\stdClass $tools): array {
        $menu = [];
        foreach ($tools->settings->rubrics() as $id => $rubric) {
            $menu[$id] = format_string((string) $rubric['label']);
        }
        return $menu;
    }

    /**
     * Nombre arrondi pour l'affichage.
     *
     * @param mixed $value Valeur.
     * @return string
     */
    public static function number($value): string {
        if ($value === null || $value === '') {
            return '–';
        }
        $decimal = $value instanceof decimal ? $value : decimal::of((string) $value);
        return $decimal ? format_float($decimal->to_float(), 2, true, true) : s((string) $value);
    }

    /**
     * Résumé d'une ligne : ses valeurs non vides, séparées par des points médians.
     *
     * @param \stdClass $tools Outils.
     * @param string $rubric Rubrique.
     * @param array|null $data Valeurs.
     * @return string HTML
     */
    public static function summary(\stdClass $tools, string $rubric, ?array $data): string {
        if ($data === null) {
            return '–';
        }
        $parts = [];
        $comment = $tools->calculator->rules->comment_field($rubric);
        foreach ($tools->settings->rubric($rubric)['fields'] ?? [] as $field) {
            $value = trim((string) ($data[$field['id']] ?? ''));
            if ($value === '' || $field['id'] === $comment) {
                continue;
            }
            $parts[] = \html_writer::span(format_string((string) $field['label']) . ' : ', 'text-muted') . s($value);
        }
        return implode(' · ', $parts);
    }

    /**
     * Lignes initiales, déclarées et arbitrages de lignes en vérification, lus en trois requêtes
     * pour values() (une page qui montre toutes les lignes d'un agent).
     *
     * @param \stdClass[] $rows Lignes en vérification.
     * @return array initial, line (avec flags), arbitration : identifiant => enregistrement.
     */
    public static function prefetch(array $rows): array {
        global $DB;

        $ids = ['initial' => [], 'line' => [], 'arbitration' => []];
        foreach ($rows as $row) {
            foreach (['initial' => 'initialid', 'line' => 'lineid', 'arbitration' => 'arbitrationid'] as $kind => $field) {
                if (!empty($row->$field)) {
                    $ids[$kind][] = (int) $row->$field;
                }
            }
        }
        $tables = ['initial' => ['ose_line_initial', 'id, rubric, data'],
            'line' => ['ose_line', 'id, campaignid, rubric, data, flags, proofnote'],
            'arbitration' => ['ose_arbitration', 'id, rubric, data']];
        $cache = [];
        foreach ($tables as $kind => [$table, $fields]) {
            $cache[$kind] = $ids[$kind] ? $DB->get_records_list($table, 'id', array_unique($ids[$kind]), '', $fields) : [];
        }
        return $cache;
    }

    /**
     * Valeurs d'une ligne en vérification : initiale, déclarée et validée.
     *
     * @param \stdClass $row Ligne.
     * @param array|null $cache Enregistrements lus par prefetch() ; sinon lus ici.
     * @return array [initial [rubric, data]|null, declared [rubric, data]|null, validated [rubric, data]|null]
     */
    public static function values(\stdClass $row, ?array $cache = null): array {
        global $DB;

        $read = static function (?\stdClass $record): ?array {
            return $record ? ['rubric' => (string) $record->rubric, 'data' => (array) json_decode((string) $record->data, true)]
                : null;
        };
        $fetch = static function (string $kind, string $table, int $id) use ($cache, $DB): ?\stdClass {
            if ($cache !== null) {
                return $cache[$kind][$id] ?? null;
            }
            return $DB->get_record($table, ['id' => $id], 'id, rubric, data') ?: null;
        };
        $initial = null;
        if ($row->initialid) {
            $initial = $read($fetch('initial', 'ose_line_initial', (int) $row->initialid));
        }
        if ($row->arbitrationid) {
            $declared = $read($fetch('arbitration', 'ose_arbitration', (int) $row->arbitrationid));
        } else if ($row->lineid) {
            $declared = $read($fetch('line', 'ose_line', (int) $row->lineid));
        } else {
            $declared = $row->nature === classifier::NATURE_DELETED ? null : $initial;
        }
        $validated = null;
        if ($row->data) {
            $decoded = (array) json_decode((string) $row->data, true);
            $validated = ['rubric' => (string) ($decoded['rubric'] ?? $row->rubric), 'data' => (array) ($decoded['values'] ?? [])];
        }
        return [$initial, $declared, $validated];
    }

    /**
     * Commentaire de l'agent sur une ligne.
     *
     * @param \stdClass $tools Outils.
     * @param array|null $declared Ligne déclarée.
     * @return string
     */
    public static function comment(\stdClass $tools, ?array $declared): string {
        if (!$declared) {
            return '';
        }
        $field = $tools->calculator->rules->comment_field($declared['rubric']);
        return $field === '' ? '' : trim((string) ($declared['data'][$field] ?? ''));
    }

    /**
     * Écart en eqTD : déclaré moins initial.
     *
     * @param \stdClass $row Ligne.
     * @return string
     */
    public static function gap(\stdClass $row): string {
        $declared = $row->declaredeqtd !== null && $row->nature !== classifier::NATURE_NOTREALISED
            ? decimal::of((string) $row->declaredeqtd) : decimal::zero();
        $initial = $row->initialeqtd !== null ? decimal::of((string) $row->initialeqtd) : decimal::zero();
        $gap = $declared->sub($initial);
        if ($gap->is_zero()) {
            return '0';
        }
        return ($gap->cmp(decimal::zero()) > 0 ? '+' : '') . self::number($gap);
    }

    /**
     * File de travail : lignes en vérification filtrées.
     *
     * @param int $campaignid Campagne.
     * @param array $filters search, deptid, rubric, nature, status, agentid, alert, pending.
     * @param string $sort Colonne de tri.
     * @param string $dir Sens.
     * @param int $page Page.
     * @param int $perpage Lignes par page (0 : toutes).
     * @return array [total, lignes]
     */
    public static function queue(int $campaignid, array $filters, string $sort, string $dir, int $page, int $perpage): array {
        global $DB;

        $where = ['v.campaignid = :campaignid'];
        $params = ['campaignid' => $campaignid];
        if (($filters['search'] ?? '') !== '') {
            $where[] = '(' . $DB->sql_like('a.lastname', ':s1', false) . ' OR ' . $DB->sql_like('a.firstname', ':s2', false)
                . ' OR ' . $DB->sql_like('v.ref', ':s3', false) . ')';
            $like = '%' . $DB->sql_like_escape($filters['search']) . '%';
            $params += ['s1' => $like, 's2' => $like, 's3' => $like];
        }
        if (!empty($filters['alert'])) {
            $where[] = 'va.alert = 1';
        }
        foreach (['deptid' => 'a.deptid', 'agentid' => 'v.agentid'] as $name => $column) {
            if (!empty($filters[$name])) {
                $where[] = "$column = :$name";
                $params[$name] = (int) $filters[$name];
            }
        }
        foreach (['rubric' => 'v.rubric', 'nature' => 'v.nature', 'status' => 'v.status'] as $name => $column) {
            if (($filters[$name] ?? '') !== '') {
                $where[] = "$column = :$name";
                $params[$name] = (string) $filters[$name];
            }
        }
        if (($filters['status'] ?? '') === '' && !empty($filters['pending'])) {
            [$insql, $inparams] = $DB->get_in_or_equal(vocabulary::PENDING, SQL_PARAMS_NAMED, 'pending');
            $where[] = "v.status $insql AND v.replacedby = 0";
            $params += $inparams;
        }
        $from = '{ose_verif_line} v
                  JOIN {ose_agent} a ON a.id = v.agentid
             LEFT JOIN {ose_verif_agent} va ON va.campaignid = v.campaignid AND va.agentid = v.agentid';
        $wheresql = implode(' AND ', $where);
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM $from WHERE $wheresql", $params);
        $order = self::SORTS[$sort] ?? self::SORTS['priority'];
        if ($sort !== 'priority' && $dir === 'DESC') {
            $order = implode(', ', array_map(static function (string $column): string {
                return trim($column) . ' DESC';
            }, explode(',', $order)));
        }
        $rows = $DB->get_records_sql(
            "SELECT v.*, a.lastname, a.firstname, a.deptid, va.alert, va.state AS agentstate
               FROM $from
              WHERE $wheresql
           ORDER BY $order",
            $params,
            $perpage ? $page * $perpage : 0,
            $perpage
        );
        return [$total, $rows];
    }

    /**
     * Compteurs des actions en attente du validateur, par priorité.
     *
     * @param int $campaignid Campagne.
     * @return array Clé => nombre.
     */
    public static function counters(int $campaignid): array {
        global $DB;

        $params = ['campaignid' => $campaignid, 'pending' => vocabulary::AGENT_PENDING];
        $alert = $DB->count_records('ose_verif_agent', ['campaignid' => $campaignid, 'alert' => 1,
            'state' => vocabulary::AGENT_PENDING]);
        $answers = $DB->count_records('ose_confirm_request', ['campaignid' => $campaignid,
            'state' => vocabulary::REQUEST_ANSWERED]);
        $tocheck = $DB->count_records('ose_verif_line', ['campaignid' => $campaignid, 'status' => vocabulary::STATUS_TOCHECK,
            'replacedby' => 0]);
        $incomplete = $DB->count_records('ose_verif_line', ['campaignid' => $campaignid,
            'status' => vocabulary::STATUS_INCOMPLETE, 'replacedby' => 0]);
        [$insql, $inparams] = $DB->get_in_or_equal(vocabulary::PENDING, SQL_PARAMS_NAMED);
        $ready = $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {ose_verif_agent} va
              WHERE va.campaignid = :campaignid AND va.state = :pending
                AND NOT EXISTS (SELECT 1 FROM {ose_verif_line} v
                                 WHERE v.campaignid = va.campaignid AND v.agentid = va.agentid
                                   AND v.replacedby = 0 AND v.status $insql)",
            $params + $inparams
        );
        $claims = $DB->count_records('ose_claim', ['campaignid' => $campaignid,
            'state' => \mod_ose\local\output\claim_manager::STATE_OPEN]);
        return ['alert' => $alert, 'answers' => $answers, 'claims' => $claims, 'tocheck' => $tocheck,
            'incomplete' => $incomplete, 'ready' => $ready];
    }

    /**
     * Agents prêts à valider : aucune ligne en attente.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function ready_agents(int $campaignid): array {
        global $DB;

        [$insql, $inparams] = $DB->get_in_or_equal(vocabulary::PENDING, SQL_PARAMS_NAMED);
        return $DB->get_records_sql(
            "SELECT a.id, a.lastname, a.firstname, va.initialeqtd, va.declaredeqtd
               FROM {ose_verif_agent} va
               JOIN {ose_agent} a ON a.id = va.agentid
              WHERE va.campaignid = :campaignid AND va.state = :pending
                AND NOT EXISTS (SELECT 1 FROM {ose_verif_line} v
                                 WHERE v.campaignid = va.campaignid AND v.agentid = va.agentid
                                   AND v.replacedby = 0 AND v.status $insql)
           ORDER BY a.lastname, a.firstname",
            ['campaignid' => $campaignid, 'pending' => vocabulary::AGENT_PENDING] + $inparams
        );
    }

    /** Colonnes triables de la liste des agents prêts. */
    const READY_SORTS = ['name' => 'a.lastname, a.firstname, a.id', 'department' => 'deptname, a.lastname, a.firstname, a.id',
        'declared' => 'declaredsort, a.lastname, a.firstname, a.id'];

    /**
     * Agents prêts à valider, filtrés, triés et paginés.
     *
     * @param int $campaignid Campagne.
     * @param array $filters search (nom), deptid.
     * @param string $sort Colonne de tri (READY_SORTS).
     * @param string $dir Sens.
     * @param int $page Page.
     * @param int $perpage Lignes par page (0 : toutes).
     * @return array [total, agents (id, lastname, firstname, deptname, initialeqtd, declaredeqtd)]
     */
    public static function ready_list(
        int $campaignid,
        array $filters,
        string $sort = 'name',
        string $dir = 'ASC',
        int $page = 0,
        int $perpage = 0
    ): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(vocabulary::PENDING, SQL_PARAMS_NAMED);
        $params += ['campaignid' => $campaignid, 'state' => vocabulary::AGENT_PENDING];
        $where = ['va.campaignid = :campaignid', 'va.state = :state', "NOT EXISTS (SELECT 1 FROM {ose_verif_line} v
            WHERE v.campaignid = va.campaignid AND v.agentid = va.agentid AND v.replacedby = 0 AND v.status $insql)"];
        if (($filters['search'] ?? '') !== '') {
            $where[] = '(' . $DB->sql_like('a.lastname', ':s1', false, false) . ' OR '
                . $DB->sql_like('a.firstname', ':s2', false, false) . ')';
            $like = '%' . $DB->sql_like_escape((string) $filters['search']) . '%';
            $params += ['s1' => $like, 's2' => $like];
        }
        if (!empty($filters['deptid'])) {
            $where[] = 'a.deptid = :deptid';
            $params['deptid'] = (int) $filters['deptid'];
        }
        $from = '{ose_verif_agent} va
                  JOIN {ose_agent} a ON a.id = va.agentid
             LEFT JOIN {ose_dept} d ON d.id = a.deptid';
        $wheresql = implode(' AND ', $where);
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM $from WHERE $wheresql", $params);
        $order = self::READY_SORTS[$sort] ?? self::READY_SORTS['name'];
        if ($dir === 'DESC') {
            $order = implode(', ', array_map(static function (string $column): string {
                return trim($column) . ' DESC';
            }, explode(',', $order)));
        }
        $rows = $DB->get_records_sql(
            "SELECT a.id, a.lastname, a.firstname, a.deptid, COALESCE(d.name, '') AS deptname, va.initialeqtd,
                    va.declaredeqtd, COALESCE(va.declaredeqtd, 0) AS declaredsort
               FROM $from
              WHERE $wheresql
           ORDER BY $order",
            $params,
            $perpage ? $page * $perpage : 0,
            $perpage
        );
        return [$total, $rows];
    }

    /**
     * Agent prêt suivant à valider : le premier, dans l'ordre alphabétique, après celui qu'on
     * quitte, puis on reprend au début.
     *
     * @param int $campaignid Campagne.
     * @param \stdClass $after Agent que l'on quitte (lastname, firstname, id).
     * @param int $deptid Département de la file, 0 pour tous.
     * @return int Agent, 0 s'il n'y en a plus.
     */
    public static function next_ready(int $campaignid, \stdClass $after, int $deptid = 0): int {
        [, $ready] = self::ready_list($campaignid, ['deptid' => $deptid]);
        $first = 0;
        foreach ($ready as $agent) {
            if ((int) $agent->id === (int) $after->id) {
                continue;
            }
            $first = $first ?: (int) $agent->id;
            $key = [\core_text::strtolower((string) $agent->lastname), \core_text::strtolower((string) $agent->firstname),
                (int) $agent->id];
            $ref = [\core_text::strtolower((string) $after->lastname), \core_text::strtolower((string) $after->firstname),
                (int) $after->id];
            if ($key > $ref) {
                return (int) $agent->id;
            }
        }
        return $first;
    }

    /**
     * Agents voisins dans la liste des agents en vérification (ordre alphabétique, département
     * de la file s'il est choisi) : pour « Précédent » et « Suivant ».
     *
     * @param int $campaignid Campagne.
     * @param \stdClass $agent Agent affiché.
     * @param int $deptid Département, 0 pour tous.
     * @return int[] [précédent, suivant], 0 en bout de liste.
     */
    public static function neighbours(int $campaignid, \stdClass $agent, int $deptid = 0): array {
        global $DB;

        $params = ['campaignid' => $campaignid];
        $where = 'va.campaignid = :campaignid';
        if ($deptid) {
            $where .= ' AND a.deptid = :deptid';
            $params['deptid'] = $deptid;
        }
        $ids = array_map('intval', $DB->get_fieldset_sql(
            "SELECT a.id
               FROM {ose_verif_agent} va
               JOIN {ose_agent} a ON a.id = va.agentid
              WHERE $where
           ORDER BY a.lastname, a.firstname, a.id",
            $params
        ));
        $index = array_search((int) $agent->id, $ids, true);
        if ($index === false) {
            return [0, 0];
        }
        return [$ids[$index - 1] ?? 0, $ids[$index + 1] ?? 0];
    }

    /**
     * Agents au-delà du seuil d'alerte, du plus grand écart au plus petit.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function alert_agents(int $campaignid): array {
        global $DB;

        $agents = $DB->get_records_sql(
            "SELECT a.id, a.lastname, a.firstname, va.initialeqtd, va.declaredeqtd, va.state
               FROM {ose_verif_agent} va
               JOIN {ose_agent} a ON a.id = va.agentid
              WHERE va.campaignid = :campaignid AND va.alert = 1 AND va.state = :pending
           ORDER BY a.lastname, a.firstname",
            ['campaignid' => $campaignid, 'pending' => vocabulary::AGENT_PENDING]
        );
        uasort($agents, static function ($a, $b): int {
            return ((float) $b->declaredeqtd - (float) $b->initialeqtd) <=> ((float) $a->declaredeqtd - (float) $a->initialeqtd);
        });
        return $agents;
    }

    /**
     * Graphique initial / déclaré, toujours suivi du tableau de ses valeurs.
     *
     * @param array $points Libellé => [initial, déclaré, validé|null].
     * @param string $caption Légende du tableau.
     * @return string HTML
     */
    public static function chart(array $points, string $caption): string {
        global $OUTPUT;

        if (!$points) {
            return '';
        }
        $labels = array_keys($points);
        $initial = [];
        $declared = [];
        $validated = [];
        $withvalidated = false;
        foreach ($points as [$i, $d, $v]) {
            $initial[] = round((float) $i, 2);
            $declared[] = round((float) $d, 2);
            $validated[] = round((float) $v, 2);
            $withvalidated = $withvalidated || $v !== null;
        }
        $chart = new \core\chart_bar();
        $chart->set_labels($labels);
        $chart->add_series(new \core\chart_series(get_string('verifinitial', 'mod_ose'), $initial));
        $chart->add_series(new \core\chart_series(get_string('verifdeclared', 'mod_ose'), $declared));
        if ($withvalidated) {
            $chart->add_series(new \core\chart_series(get_string('verifvalidated', 'mod_ose'), $validated));
        }
        $table = new \html_table();
        $table->attributes['class'] = 'generaltable ose-chart-values';
        $table->caption = $caption;
        $table->head = [get_string('verifagent', 'mod_ose'), get_string('verifinitial', 'mod_ose'),
            get_string('verifdeclared', 'mod_ose')];
        if ($withvalidated) {
            $table->head[] = get_string('verifvalidated', 'mod_ose');
        }
        foreach ($points as $label => [$i, $d, $v]) {
            $row = [s($label), self::number($i), self::number($d)];
            if ($withvalidated) {
                $row[] = self::number($v);
            }
            $table->data[] = $row;
        }
        return $OUTPUT->render_chart($chart, false) . \html_writer::table($table);
    }

    /**
     * Pièces du lot d'origine d'une ligne : le lot de la source qui l'a apportée au
     * préremplissage, et ses fichiers.
     *
     * @param \context_module $context Contexte.
     * @param \stdClass $row Ligne en vérification.
     * @return string[] Liens HTML.
     */
    public static function origin_links(\context_module $context, \stdClass $row): array {
        global $DB;

        $sql = "SELECT b.id
                  FROM {ose_prefill_line} p
                  JOIN {ose_source_line} l ON l.id = p.sourcelineid
                  JOIN {ose_source_batch} b ON b.id = l.batchid
                 WHERE p.campaignid = :campaignid AND p.agentid = :agentid AND p.ref = :ref
              ORDER BY p.id DESC";
        $batchids = $DB->get_fieldset_sql($sql, ['campaignid' => $row->campaignid, 'agentid' => $row->agentid,
            'ref' => $row->ref], 0, 1);
        if (!$batchids) {
            return [];
        }
        $batchid = (int) reset($batchids);
        $links = [\html_writer::link(
            new \moodle_url('/mod/ose/batch.php', ['id' => $context->instanceid, 'batchid' => $batchid]),
            get_string('verifbatch', 'mod_ose', $batchid)
        )];
        $areas = [\mod_ose\local\source\batch_manager::AREA_FILE, \mod_ose\local\source\batch_manager::AREA_ATTACHMENT];
        foreach ($areas as $area) {
            foreach (get_file_storage()->get_area_files($context->id, 'mod_ose', $area, $batchid, 'filename', false) as $file) {
                $url = \moodle_url::make_pluginfile_url($context->id, 'mod_ose', $area, $batchid, '/', $file->get_filename(), true);
                $links[] = \html_writer::link($url, s($file->get_filename()));
            }
        }
        return $links;
    }

    /**
     * Initiale et déclarée côte à côte, avec la ligne validée.
     *
     * @param \stdClass $tools Outils.
     * @param \stdClass $row Ligne en vérification.
     * @return \html_table
     */
    public static function comparison(\stdClass $tools, \stdClass $row): \html_table {
        [$initial, $declared, $validated] = self::values($row);
        $table = new \html_table();
        $table->attributes['class'] = 'generaltable ose-verif-compare';
        $table->head = ['', get_string('verifinitial', 'mod_ose'), get_string('verifdeclared', 'mod_ose'),
            get_string('verifvalidated', 'mod_ose')];
        $cell = static function (?array $line) use ($tools): string {
            return $line ? self::rubric_label($tools, $line['rubric']) . '<br>' . self::summary(
                $tools,
                $line['rubric'],
                $line['data']
            ) : '–';
        };
        $table->data[] = [get_string('verifvalues', 'mod_ose'), $cell($initial), $cell($declared), $cell($validated)];
        $table->data[] = [get_string('verifeqtd', 'mod_ose'), self::number($row->initialeqtd),
            self::number($row->declaredeqtd), self::number($row->eqtd)];
        return $table;
    }

    /**
     * Correction en vigueur d'une ligne : « base → eqTD (avant : x) ».
     *
     * @param \stdClass $tools Outils.
     * @param \stdClass $row Ligne en vérification.
     * @return string Vide si la ligne n'est ni corrigée ni déplacée.
     */
    public static function correction(\stdClass $tools, \stdClass $row): string {
        global $DB;

        if (!$row->decisionid || !$row->data) {
            return '';
        }
        $action = (string) $DB->get_field('ose_verif_decision', 'action', ['id' => $row->decisionid]);
        if (!in_array($action, [vocabulary::ACTION_CORRECT, vocabulary::ACTION_MOVE], true)) {
            return '';
        }
        $decoded = (array) json_decode((string) $row->data, true);
        $rubric = (string) ($decoded['rubric'] ?? $row->rubric);
        $field = $tools->classifier->base_field($rubric);
        $unit = (string) ($tools->settings->rubric($rubric)['unit'] ?? '');
        $base = $field !== '' ? (string) ($decoded['values'][$field] ?? '') : '';
        return get_string('verifcorrection', 'mod_ose', [
            'base' => trim(self::number($base) . ' ' . $unit),
            'eqtd' => self::number($row->eqtd),
            'before' => self::number($row->declaredeqtd),
        ]);
    }
}
