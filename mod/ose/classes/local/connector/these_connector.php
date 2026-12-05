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

namespace mod_ose\local\connector;

use mod_ose\local\source\c4;

/**
 * Connecteur « these » : lit dans mod_these (ThesisManager) les rôles tenus dans les thèses
 * soutenues pendant la campagne — direction, présidence et membres du jury — pour les dossiers
 * parvenus à l'état minimal choisi. Les membres sans compte Moodle sont écartés et comptés ;
 * le titre d'un dossier confidentiel n'est pas copié.
 *
 * Lecture seule des tables these_dossier et these_jury.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class these_connector extends activity_connector {
    /** Rôle : direction de la thèse. */
    const ROLE_DIRECTOR = 'director';
    /** Rôle : présidence du jury. */
    const ROLE_PRESIDENT = 'president';
    /** Rôle : membre du jury. */
    const ROLE_MEMBER = 'member';
    /** Rôles retenus (les invités ne le sont pas). */
    const ROLES = [self::ROLE_DIRECTOR, self::ROLE_PRESIDENT, self::ROLE_MEMBER];

    /** Variables du paramétrage : type d'encadrement de chaque rôle. */
    const ROLE_VARIABLES = [
        self::ROLE_DIRECTOR => 'these_role_director',
        self::ROLE_PRESIDENT => 'these_role_president',
        self::ROLE_MEMBER => 'these_role_members',
    ];

    /** État minimal par défaut : soutenance programmée (THESE_STATUS_SCHEDULED de mod_these). */
    const DEFAULT_MINSTATUS = 90;
    /** Dossier annulé (THESE_STATUS_CANCELLED de mod_these). */
    const STATUS_CANCELLED = -1;
    /** États proposés comme minimum : soutenance validée, conforme, programmée, clos. */
    const MINSTATUSES = [70, 80, 90, 100];

    /**
     * Nom technique.
     *
     * @return string
     */
    public function name(): string {
        return 'these';
    }

    /**
     * Type de source alimenté.
     *
     * @return string|null
     */
    public function source_type(): ?string {
        return c4::CODE;
    }

    /**
     * Composant lu.
     *
     * @return string
     */
    public function component(): string {
        return 'mod_these';
    }

    /**
     * Tables lues.
     *
     * @return string[]
     */
    protected function tables(): array {
        return ['these', 'these_dossier', 'these_jury'];
    }

    /**
     * État minimal choisi pour la campagne.
     *
     * @param int $campaignid Campagne.
     * @return int
     */
    public static function minstatus(int $campaignid): int {
        $options = sync_manager::options($campaignid, 'these');
        return isset($options['minstatus']) ? (int) $options['minstatus'] : self::DEFAULT_MINSTATUS;
    }

    /**
     * Rôles tenus dans les thèses retenues, à cet instant.
     *
     * @param \stdClass $campaign Campagne.
     * @return string
     */
    public function fetch(\stdClass $campaign): string {
        global $DB;

        if (!$this->is_configured()) {
            throw new connector_exception('moduleabsent', $this->component());
        }
        [$insql, $params] = $DB->get_in_or_equal($this->chosen($campaign), SQL_PARAMS_NAMED);
        $params += ['minstatus' => self::minstatus((int) $campaign->id), 'cancelled' => self::STATUS_CANCELLED,
            'start' => (int) $campaign->startdate, 'end' => (int) $campaign->enddate];
        $sql = "SELECT d.id, d.theseid, d.userid, d.title, d.confidential, d.defensedate, d.directorid, d.externaldirector
                  FROM {these_dossier} d
                 WHERE d.theseid $insql AND d.status >= :minstatus AND d.status <> :cancelled
                       AND d.defensedate > 0 AND d.defensedate >= :start AND d.defensedate <= :end
              ORDER BY d.defensedate, d.id";
        $dossiers = $DB->get_records_sql($sql, $params);
        $jury = [];
        if ($dossiers) {
            [$dsql, $dparams] = $DB->get_in_or_equal(array_keys($dossiers), SQL_PARAMS_NAMED);
            $jury = $DB->get_records_select(
                'these_jury',
                "dossierid $dsql",
                $dparams,
                'dossierid, sortorder, id',
                'id, dossierid, juryrole, fullname, userid'
            );
        }
        $userids = array_merge(
            array_column($dossiers, 'userid'),
            array_column($dossiers, 'directorid'),
            array_column($jury, 'userid')
        );
        $names = self::user_names($userids);

        $roles = [];
        $ignored = 0;
        $seen = [];
        $add = static function (\stdClass $dossier, string $role, int $userid, string $fullname) use (&$roles, &$seen, $names) {
            $key = $dossier->id . '/' . $role . '/' . $userid;
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $confidential = (int) $dossier->confidential ? 1 : 0;
            $roles[] = ['theseid' => (int) $dossier->theseid, 'dossierid' => (int) $dossier->id,
                'studentid' => (int) $dossier->userid, 'studentname' => $names[(int) $dossier->userid] ?? '',
                'title' => $confidential ? '' : trim((string) $dossier->title), 'confidential' => $confidential,
                'defensedate' => (int) $dossier->defensedate, 'role' => $role, 'teacherid' => $userid,
                'teachername' => $names[$userid] ?? $fullname];
        };
        foreach ($dossiers as $dossier) {
            if ((int) $dossier->directorid && !(int) $dossier->externaldirector) {
                $add($dossier, self::ROLE_DIRECTOR, (int) $dossier->directorid, '');
            }
        }
        foreach ($jury as $member) {
            if (!in_array($member->juryrole, self::ROLES, true)) {
                continue;
            }
            if (!(int) $member->userid) {
                $ignored++;
                continue;
            }
            $add($dossiers[$member->dossierid], (string) $member->juryrole, (int) $member->userid, (string) $member->fullname);
        }
        return json_encode(['roles' => $roles, 'ignored' => $ignored], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Une ligne de source par rôle tenu.
     *
     * @param string $raw Réponse de fetch().
     * @param \stdClass $campaign Campagne.
     * @return array
     */
    public function map(string $raw, \stdClass $campaign): array {
        $agents = self::agents_by_user((int) $campaign->id);
        $types = [];
        foreach (self::ROLE_VARIABLES as $role => $variable) {
            $types[$role] = self::variable($campaign, $variable);
        }
        $rows = [];
        foreach (self::decode($raw, 'roles') as $entry) {
            $agent = $agents[(int) ($entry['teacherid'] ?? 0)] ?? null;
            $role = (string) ($entry['role'] ?? '');
            $rows[] = ['line' => count($rows) + 1, 'sheet' => '', 'data' => [
                'role' => $role,
                'supervisiontype' => $types[$role] ?? '',
                'student' => (string) ($entry['studentname'] ?? ''),
                'title' => (string) ($entry['title'] ?? ''),
                'date' => !empty($entry['defensedate']) ? date('Y-m-d', (int) $entry['defensedate']) : '',
                'agentid' => $agent ? (string) $agent->id : '',
                'agentname' => (string) ($entry['teachername'] ?? ''),
                'dossierid' => (string) (int) ($entry['dossierid'] ?? 0),
            ]];
        }
        return $rows;
    }

    /**
     * Instantané des rôles de thèse : remplace le précédent de la campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $raw Réponse de fetch().
     * @param int $time Date de l'instantané.
     * @return array
     */
    public function snapshot(\stdClass $campaign, string $raw, int $time): array {
        global $DB;

        $agents = self::agents_by_user((int) $campaign->id);
        $payload = json_decode($raw, true);
        $DB->delete_records('ose_thesis_role', ['campaignid' => $campaign->id]);
        $count = 0;
        $unmatched = [];
        foreach (self::decode($raw, 'roles') as $entry) {
            $agent = $agents[(int) $entry['teacherid']] ?? null;
            $DB->insert_record('ose_thesis_role', (object) ['campaignid' => $campaign->id, 'theseid' => (int) $entry['theseid'],
                'dossierid' => (int) $entry['dossierid'], 'studentid' => (int) $entry['studentid'],
                'studentname' => \core_text::substr((string) $entry['studentname'], 0, 255),
                'title' => (string) $entry['title'], 'confidential' => (int) $entry['confidential'],
                'defensedate' => (int) $entry['defensedate'], 'role' => (string) $entry['role'],
                'teacherid' => (int) $entry['teacherid'],
                'teachername' => \core_text::substr((string) $entry['teachername'], 0, 255),
                'agentid' => $agent ? (int) $agent->id : null, 'timesnapshot' => $time]);
            $count++;
            if (!$agent) {
                $unmatched[(int) $entry['teacherid']] = true;
            }
        }
        $ignored = (int) ($payload['ignored'] ?? 0);
        \mod_ose\event\theses_snapshot_saved::create([
            'objectid' => $campaign->id,
            'context' => \mod_ose\local\campaign_manager::context((int) $campaign->oseid),
            'other' => ['label' => $campaign->label, 'count' => $count, 'unmatched' => count($unmatched),
                'ignored' => $ignored],
        ])->trigger();
        return ['count' => $count, 'unmatched' => count($unmatched), 'ignored' => $ignored];
    }
}
