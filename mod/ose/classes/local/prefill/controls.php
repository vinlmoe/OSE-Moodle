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

namespace mod_ose\local\prefill;

use mod_ose\local\campaign_manager;
use mod_ose\local\source\analyser;
use mod_ose\local\source\batch_manager;

/**
 * Contrôles du préremplissage avant publication.
 *
 * Chaque contrôle compte ses cas et dit s'il est bloquant (selon le paramétrage), à regarder,
 * ou sans objet quand il n'a aucun cas. Les contrôles portant sur des agents peuvent être
 * restreints à un périmètre de publication.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class controls {
    /** Contrôles, dans l'ordre d'affichage à gravité égale. */
    const IDS = ['unmatched', 'nodept', 'noemail', 'nostatus', 'lowactivity', 'proposals', 'multiple', 'overlap',
        'outofperiod', 'nomeeting', 'nopublication'];

    /** Contrôles qui lisent un signalement des lignes préremplies. */
    const FLAGS = ['multiple' => line_builder::FLAG_MULTIPLE, 'overlap' => line_builder::FLAG_OVERLAP,
        'outofperiod' => line_builder::FLAG_OUTOFPERIOD, 'nomeeting' => line_builder::FLAG_NOMEETING];

    /** Bloquant. */
    const STATUS_BLOCKING = 'blocking';
    /** À regarder. */
    const STATUS_WARNING = 'warning';
    /** Sans objet. */
    const STATUS_NONE = 'none';

    /** Colonnes des cas, par famille de contrôles (voir case_family()), dans l'ordre d'affichage. */
    const CASE_COLUMNS = [
        'unmatched' => ['name', 'source', 'lines'],
        'agents' => ['agent', 'status', 'email'],
        'proposals' => ['agent', 'kind', 'summary'],
        'flags' => ['agent', 'ref', 'rubric', 'line'],
    ];

    /** Colonnes de cas triables, par famille : colonne => expressions SQL. */
    const CASE_SORTS = [
        'unmatched' => ['name' => ['l.rawname'], 'source' => ['l.sourcetype'], 'lines' => ['COUNT(1)']],
        'agents' => ['agent' => ['a.lastname', 'a.firstname'], 'status' => ['a.status'], 'email' => ['a.email']],
        'proposals' => ['agent' => ['a.lastname', 'a.firstname'], 'kind' => ['p.kind']],
        'flags' => ['agent' => ['a.lastname', 'a.firstname'], 'ref' => ['l.ref'], 'rubric' => ['l.rubric']],
    ];

    /** Colonnes de tri de la synthèse par agent : clé => expressions SQL. */
    const SUMMARY_SORTS = [
        'name' => ['a.lastname', 'a.firstname'],
        'total' => ['COALESCE(s.eqtd, 0)'],
    ];

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var settings Paramétrage. */
    private $settings;

    /**
     * Constructeur.
     *
     * @param \stdClass $campaign Campagne.
     * @param settings|null $settings Paramétrage, lu s'il n'est pas donné.
     */
    public function __construct(\stdClass $campaign, ?settings $settings = null) {
        $this->campaign = $campaign;
        $this->settings = $settings ?? new settings((int) $campaign->id);
    }

    /**
     * Tous les contrôles, les bloquants en tête.
     *
     * @param int[]|null $agentids Périmètre, nul pour toute la campagne.
     * @return \stdClass[] id, label, count, status.
     */
    public function all(?array $agentids = null): array {
        $blocking = $this->settings->blocking();
        $result = [];
        foreach (self::IDS as $id) {
            [$count] = $this->cases($id, $agentids, 0, 0, true);
            $status = !$count ? self::STATUS_NONE : (in_array($id, $blocking, true) ? self::STATUS_BLOCKING : self::STATUS_WARNING);
            $result[] = (object) ['id' => $id, 'label' => get_string('prefillcontrol:' . $id, 'mod_ose'), 'count' => $count,
                'status' => $status, 'isblocking' => in_array($id, $blocking, true)];
        }
        $rank = [self::STATUS_BLOCKING => 0, self::STATUS_WARNING => 1, self::STATUS_NONE => 2];
        usort($result, static function (\stdClass $a, \stdClass $b) use ($rank): int {
            return [$rank[$a->status], array_search($a->id, self::IDS)] <=> [$rank[$b->status], array_search($b->id, self::IDS)];
        });
        return $result;
    }

    /**
     * Contrôles bloquants qui ont encore des cas.
     *
     * @param int[]|null $agentids Périmètre.
     * @return \stdClass[]
     */
    public function blocking(?array $agentids = null): array {
        return array_values(array_filter($this->all($agentids), static function (\stdClass $control): bool {
            return $control->status === self::STATUS_BLOCKING;
        }));
    }

    /**
     * Cas d'un contrôle.
     *
     * @param string $id Contrôle.
     * @param int[]|null $agentids Périmètre.
     * @param int $limitfrom Début.
     * @param int $limitnum Nombre, zéro pour tous.
     * @param bool $countonly Vrai pour ne compter que les cas.
     * @param string $search Texte cherché (nom, adresse ou référence selon le contrôle), sans casse ni accents.
     * @param string $sort Colonne de tri, parmi CASE_SORTS de la famille ; vide pour l'ordre par défaut.
     * @param string $dir ASC ou DESC.
     * @return array [nombre de cas, lignes (colonne => texte)].
     */
    public function cases(
        string $id,
        ?array $agentids = null,
        int $limitfrom = 0,
        int $limitnum = 0,
        bool $countonly = false,
        string $search = '',
        string $sort = '',
        string $dir = 'ASC'
    ): array {
        global $DB;

        $campaignid = (int) $this->campaign->id;
        $family = self::case_family($id);
        $like = '%' . $DB->sql_like_escape($search) . '%';
        if ($agentids === []) {
            return [0, []];
        }
        $agentsql = '';
        $agentparams = [];
        if ($agentids !== null) {
            [$insql, $agentparams] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED, 'ag');
            $agentsql = " AND a.id $insql";
        }
        $base = ['campaignid' => $campaignid] + $agentparams;
        $agentfields = 'a.id, a.lastname, a.firstname, a.status, a.email';

        switch ($id) {
            case 'unmatched':
                $batchids = $this->accepted_batches();
                if (!$batchids) {
                    return [0, []];
                }
                [$insql, $params] = $DB->get_in_or_equal($batchids, SQL_PARAMS_NAMED);
                $params['unmatched'] = analyser::STATUS_UNMATCHED;
                $from = "FROM {ose_source_line} l WHERE l.batchid $insql AND l.status = :unmatched";
                if ($search !== '') {
                    $from .= ' AND ' . $DB->sql_like('l.rawname', ':search', false, false);
                    $params['search'] = $like;
                }
                $order = self::case_order($family, $sort, $dir, ['l.rawname', 'l.sourcetype'])
                    ?? 'l.rawname, l.sourcetype';
                $count = $DB->count_records_sql("SELECT COUNT(1) FROM (SELECT l.rawname, l.sourcetype $from
                    GROUP BY l.rawname, l.sourcetype) n", $params);
                if ($countonly) {
                    return [$count, []];
                }
                $rows = $DB->get_records_sql("SELECT " . $DB->sql_concat('l.sourcetype', "'|'", 'l.rawname') . " AS k,
                        l.rawname, l.sourcetype, COUNT(1) AS linecount $from GROUP BY l.rawname, l.sourcetype
                        ORDER BY $order", $params, $limitfrom, $limitnum);
                return [$count, array_map(static function (\stdClass $row): array {
                    return ['name' => $row->rawname, 'source' => $row->sourcetype, 'lines' => (int) $row->linecount];
                }, array_values($rows))];

            case 'nodept':
            case 'noemail':
            case 'nostatus':
            case 'nopublication':
                [$where, $params] = $this->agent_condition($id);
                $from = "FROM {ose_agent} a LEFT JOIN {user} u ON u.id = a.userid
                        WHERE a.campaignid = :campaignid AND a.included = 1 $agentsql AND ($where)";
                $params += $base;
                if ($search !== '') {
                    $from .= ' AND (' . $DB->sql_like('a.lastname', ':s1', false, false)
                        . ' OR ' . $DB->sql_like('a.firstname', ':s2', false, false)
                        . ' OR ' . $DB->sql_like('a.email', ':s3', false, false) . ')';
                    $params += ['s1' => $like, 's2' => $like, 's3' => $like];
                }
                $order = self::case_order($family, $sort, $dir, ['a.lastname', 'a.firstname', 'a.id'])
                    ?? 'a.lastname, a.firstname';
                $count = $DB->count_records_sql("SELECT COUNT(1) $from", $params);
                if ($countonly) {
                    return [$count, []];
                }
                $rows = $DB->get_records_sql(
                    "SELECT $agentfields $from ORDER BY $order",
                    $params,
                    $limitfrom,
                    $limitnum
                );
                return [$count, array_map(static function (\stdClass $row): array {
                    return ['agent' => trim($row->lastname . ' ' . $row->firstname), 'agentid' => (int) $row->id,
                        'status' => (string) $row->status, 'email' => (string) $row->email];
                }, array_values($rows))];

            case 'lowactivity':
            case 'proposals':
                $kinds = $id === 'lowactivity' ? [proposals::P5] : [proposals::P1, proposals::P2, proposals::P3, proposals::P4];
                [$kindsql, $params] = $DB->get_in_or_equal($kinds, SQL_PARAMS_NAMED, 'kind');
                $params += $base + ['pending' => proposals::STATE_PENDING];
                $from = "FROM {ose_prefill_proposal} p JOIN {ose_agent} a ON a.id = p.agentid
                        WHERE p.campaignid = :campaignid AND p.state = :pending AND p.kind $kindsql AND a.included = 1 $agentsql";
                if ($search !== '') {
                    $from .= ' AND (' . $DB->sql_like('a.lastname', ':s1', false, false)
                        . ' OR ' . $DB->sql_like('a.firstname', ':s2', false, false) . ')';
                    $params += ['s1' => $like, 's2' => $like];
                }
                $order = self::case_order($family, $sort, $dir, ['a.lastname', 'a.firstname', 'p.id'])
                    ?? 'a.lastname, a.firstname, p.id';
                $count = $DB->count_records_sql("SELECT COUNT(1) $from", $params);
                if ($countonly) {
                    return [$count, []];
                }
                $rows = $DB->get_records_sql(
                    "SELECT p.*, a.lastname, a.firstname $from ORDER BY $order",
                    $params,
                    $limitfrom,
                    $limitnum
                );
                return [$count, array_map(static function (\stdClass $row): array {
                    return ['agent' => trim($row->lastname . ' ' . $row->firstname), 'agentid' => (int) $row->agentid,
                        'kind' => \core_text::strtoupper($row->kind), 'summary' => proposals::describe($row)];
                }, array_values($rows))];

            default:
                if (!isset(self::FLAGS[$id])) {
                    throw new \coding_exception('Unknown control: ' . $id);
                }
                $params = $base + ['flag' => '%' . $DB->sql_like_escape(self::FLAGS[$id]) . '%'];
                $from = "FROM {ose_prefill_line} l JOIN {ose_agent} a ON a.id = l.agentid
                        WHERE l.campaignid = :campaignid AND a.included = 1 $agentsql AND " . $DB->sql_like('l.flags', ':flag');
                if ($search !== '') {
                    $from .= ' AND (' . $DB->sql_like('a.lastname', ':s1', false, false)
                        . ' OR ' . $DB->sql_like('a.firstname', ':s2', false, false)
                        . ' OR ' . $DB->sql_like('l.ref', ':s3', false, false) . ')';
                    $params += ['s1' => $like, 's2' => $like, 's3' => $like];
                }
                $order = self::case_order($family, $sort, $dir, ['a.lastname', 'a.firstname', 'l.ref', 'l.id'])
                    ?? 'a.lastname, a.firstname, l.ref';
                $count = $DB->count_records_sql("SELECT COUNT(1) $from", $params);
                if ($countonly) {
                    return [$count, []];
                }
                $rows = $DB->get_records_sql("SELECT l.id, l.ref, l.rubric, l.data, a.lastname, a.firstname, a.id AS agentid
                        $from ORDER BY $order", $params, $limitfrom, $limitnum);
                return [$count, array_map(function (\stdClass $row): array {
                    $data = (array) json_decode((string) $row->data, true);
                    return ['agent' => trim($row->lastname . ' ' . $row->firstname), 'agentid' => (int) $row->agentid,
                        'ref' => $row->ref, 'rubric' => $this->rubric_label($row->rubric),
                        'line' => self::line_summary($data)];
                }, array_values($rows))];
        }
    }

    /**
     * Famille d'un contrôle : les contrôles d'une même famille rendent les mêmes colonnes.
     *
     * @param string $id Contrôle.
     * @return string unmatched, agents, proposals ou flags.
     */
    public static function case_family(string $id): string {
        if ($id === 'unmatched') {
            return 'unmatched';
        }
        if (in_array($id, ['nodept', 'noemail', 'nostatus', 'nopublication'], true)) {
            return 'agents';
        }
        if (in_array($id, ['lowactivity', 'proposals'], true)) {
            return 'proposals';
        }
        return 'flags';
    }

    /**
     * Clause ORDER BY d'une liste de cas, sur une colonne permise.
     *
     * @param string $family Famille du contrôle.
     * @param string $sort Colonne demandée.
     * @param string $dir ASC ou DESC.
     * @param string[] $tiebreak Expressions qui départagent les égalités, toujours en ordre croissant.
     * @return string|null Clause, ou null si la colonne n'est pas permise (ordre par défaut).
     */
    private static function case_order(string $family, string $sort, string $dir, array $tiebreak): ?string {
        if (!isset(self::CASE_SORTS[$family][$sort])) {
            return null;
        }
        $dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $order = [];
        foreach (self::CASE_SORTS[$family][$sort] as $expression) {
            $order[] = $expression . ' ' . $dir;
        }
        return implode(', ', array_merge($order, $tiebreak));
    }

    /**
     * Condition SQL d'un contrôle portant sur la fiche des agents.
     *
     * @param string $id Contrôle.
     * @return array [condition, paramètres].
     */
    private function agent_condition(string $id): array {
        global $DB;

        switch ($id) {
            case 'nodept':
                return ['a.deptid IS NULL OR a.deptid = 0', []];
            case 'noemail':
                return ["a.userid IS NULL OR u.id IS NULL OR u.deleted = 1 OR u.suspended = 1
                    OR (a.email = '' AND (u.email IS NULL OR u.email = ''))", []];
            case 'nostatus':
                $statuses = $this->settings->list('statuts_agent');
                if (!$statuses) {
                    return ["a.status = ''", []];
                }
                [$insql, $params] = $DB->get_in_or_equal($statuses, SQL_PARAMS_NAMED, 'st', false);
                return ["a.status = '' OR a.status $insql", $params];
            case 'nopublication':
                $statuses = $this->settings->words('hal_statuts_controle');
                if (!$statuses) {
                    return ['1 = 0', []];
                }
                [$insql, $params] = $DB->get_in_or_equal($statuses, SQL_PARAMS_NAMED, 'hs');
                return ["a.status $insql AND NOT EXISTS (SELECT 1 FROM {ose_prefill_line} pl
                    WHERE pl.campaignid = a.campaignid AND pl.agentid = a.id AND pl.rubric = :pubrubric)",
                    $params + ['pubrubric' => line_builder::PUBLICATIONS]];
        }
        return ['1 = 0', []];
    }

    /**
     * Agents d'un périmètre qui ne peuvent pas recevoir le courriel de publication.
     *
     * @param int[] $agentids Agents.
     * @return array Agent => nom.
     */
    public function recipient_problems(array $agentids): array {
        $problems = [];
        foreach ($this->cases('noemail', $agentids)[1] as $row) {
            $problems[$row['agentid']] = $row['agent'];
        }
        return $problems;
    }

    /**
     * Lots acceptés en vigueur de la campagne.
     *
     * @return int[]
     */
    private function accepted_batches(): array {
        global $DB;

        $sourcedefs = $DB->get_records('ose_source_def', ['campaignid' => $this->campaign->id], '', 'id');
        $ids = [];
        foreach (batch_manager::current_batches(array_keys($sourcedefs)) as $batch) {
            if ($batch->state === batch_manager::STATE_ACCEPTED) {
                $ids[] = (int) $batch->id;
            }
        }
        return $ids;
    }

    /**
     * Libellé d'une rubrique.
     *
     * @param string $id Rubrique.
     * @return string
     */
    public function rubric_label(string $id): string {
        $rubric = $this->settings->rubric($id);
        return $rubric ? format_string($rubric['label']) : $id;
    }

    /**
     * Résumé d'une ligne : ses valeurs non vides, dans l'ordre de la rubrique.
     *
     * @param array $data Champs.
     * @return string
     */
    public static function line_summary(array $data): string {
        $info = (array) ($data['_info'] ?? []);
        unset($data['_info']);
        $values = array_filter(array_map('strval', array_merge($data, $info)), 'strlen');
        return \core_text::substr(implode(' · ', $values), 0, 200);
    }

    /**
     * Synthèse par agent : nombre de lignes et eqTD par rubrique, comparaison avec la campagne précédente.
     *
     * @param int $limitfrom Début.
     * @param int $limitnum Nombre.
     * @param string $search Texte cherché dans le nom, le prénom ou le matricule, sans casse ni accents.
     * @param string $sort Colonne de tri, parmi les clés de SUMMARY_SORTS ; une autre valeur trie par nom.
     * @param string $dir ASC ou DESC.
     * @return array [agents (\stdClass : id, name, rubrics [rubrique => [count, eqtd]], total, previous, diff, percent), total].
     */
    public function summary(
        int $limitfrom = 0,
        int $limitnum = 0,
        string $search = '',
        string $sort = 'name',
        string $dir = 'ASC'
    ): array {
        global $DB;

        $campaignid = (int) $this->campaign->id;
        $where = 'a.campaignid = :campaignid AND a.included = 1';
        $params = ['campaignid' => $campaignid, 'linecampaignid' => $campaignid];
        if ($search !== '') {
            $where .= ' AND (' . $DB->sql_like('a.lastname', ':s1', false, false)
                . ' OR ' . $DB->sql_like('a.firstname', ':s2', false, false)
                . ' OR ' . $DB->sql_like('a.hrid', ':s3', false, false) . ')';
            $like = '%' . $DB->sql_like_escape($search) . '%';
            $params += ['s1' => $like, 's2' => $like, 's3' => $like];
        }
        $dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $order = [];
        foreach (array_merge(self::SUMMARY_SORTS[$sort] ?? self::SUMMARY_SORTS['name'], ['a.id']) as $expression) {
            $order[] = $expression . ' ' . $dir;
        }
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {ose_agent} a WHERE $where", $params);
        // Le total prérempli est calculé en SQL pour que le tri porte sur toute la campagne, pas
        // sur la seule page affichée ; un agent sans ligne vaut zéro, jamais NULL.
        $agents = $DB->get_records_sql(
            "SELECT a.id, a.hrid, a.userid, a.lastname, a.firstname
               FROM {ose_agent} a
          LEFT JOIN (SELECT agentid, SUM(eqtd) AS eqtd
                       FROM {ose_prefill_line}
                      WHERE campaignid = :linecampaignid
                   GROUP BY agentid) s ON s.agentid = a.id
              WHERE $where
           ORDER BY " . implode(', ', $order),
            $params,
            $limitfrom,
            $limitnum
        );
        if (!$agents) {
            return [[], $total];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($agents), SQL_PARAMS_NAMED);
        $sums = $DB->get_recordset_sql("SELECT agentid, rubric, COUNT(1) AS linecount, SUM(eqtd) AS eqtd
                                          FROM {ose_prefill_line}
                                         WHERE campaignid = :campaignid AND agentid $insql
                                      GROUP BY agentid, rubric", $params + ['campaignid' => $campaignid]);
        $rows = [];
        foreach ($agents as $agent) {
            $rows[$agent->id] = (object) ['id' => (int) $agent->id, 'name' => trim($agent->lastname . ' ' . $agent->firstname),
                'rubrics' => [], 'total' => 0.0, 'previous' => null, 'diff' => null, 'percent' => null];
        }
        foreach ($sums as $sum) {
            $rows[$sum->agentid]->rubrics[$sum->rubric] = [(int) $sum->linecount, round((float) $sum->eqtd, 2)];
            $rows[$sum->agentid]->total += (float) $sum->eqtd;
        }
        $sums->close();
        foreach ($this->previous_totals($agents) as $agentid => $previous) {
            $row = $rows[$agentid];
            $row->previous = round($previous, 2);
            $row->diff = round($row->total - $previous, 2);
            $row->percent = abs($previous) > 0 ? round(($row->total - $previous) / $previous * 100, 1) : null;
        }
        foreach ($rows as $row) {
            $row->total = round($row->total, 2);
        }
        return [array_values($rows), $total];
    }

    /**
     * Totaux validés de la campagne précédente pour des agents de la campagne.
     *
     * @param \stdClass[] $agents Agents (id, hrid, userid, lastname, firstname).
     * @return array Agent => total eqTD.
     */
    private function previous_totals(array $agents): array {
        global $DB;

        $previous = empty($this->campaign->previousid) ? null : $DB->get_record(
            'ose_campaign',
            ['id' => $this->campaign->previousid]
        );
        if (!$previous || !in_array($previous->state, [campaign_manager::STATE_VALIDEE, campaign_manager::STATE_CLOTUREE], true)) {
            return [];
        }
        $keys = [];
        foreach ($agents as $agent) {
            foreach (run_context::identity_keys($agent) as $key) {
                $keys[$key] = $keys[$key] ?? (int) $agent->id;
            }
        }
        $map = [];
        $olds = $DB->get_records('ose_agent', ['campaignid' => $previous->id], '', 'id, hrid, userid, lastname, firstname');
        foreach ($olds as $old) {
            foreach (run_context::identity_keys($old) as $key) {
                if (isset($keys[$key])) {
                    $map[(int) $old->id] = $keys[$key];
                    break;
                }
            }
        }
        if (!$map) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($map), SQL_PARAMS_NAMED);
        $totals = [];
        $records = $DB->get_records_sql_menu("SELECT agentid, SUM(eqtd) FROM {ose_line}
            WHERE campaignid = :campaignid AND agentid $insql GROUP BY agentid", $params + ['campaignid' => $previous->id]);
        foreach ($records as $oldid => $sum) {
            $totals[$map[$oldid]] = ($totals[$map[$oldid]] ?? 0) + (float) $sum;
        }
        return $totals;
    }
}
