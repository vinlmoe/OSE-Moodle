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

namespace mod_ose\local;

/**
 * Journal du module (table ose_log) : toute transition, publication, décision, import, export et
 * envoi y laisse une ligne, en plus de l'événement Moodle déclenché par l'appelant.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class journal {
    /**
     * Colonnes de tri permises : clé => expressions SQL. Une ligne sans acteur ou sans campagne
     * (tâche système, action hors campagne) vaut une chaîne vide, jamais NULL : elle se trie au
     * même endroit sous PostgreSQL et sous MariaDB.
     */
    const SORTS = [
        'date' => ['l.timecreated'],
        'actor' => ["COALESCE(u.lastname, '')", "COALESCE(u.firstname, '')"],
        'campaign' => ["COALESCE(c.label, '')"],
        'action' => ['l.action'],
    ];

    /**
     * Ajoute une ligne au journal.
     *
     * @param int $oseid Instance du module.
     * @param int $campaignid Campagne concernée, 0 si aucune.
     * @param string $action Action, par exemple « campaign_state_changed ».
     * @param string $objecttype Type de l'objet touché, par exemple « campaign ».
     * @param int $objectid Identifiant de l'objet touché.
     * @param array $detail Détail, enregistré en JSON.
     * @param int|null $userid Acteur ; l'utilisateur courant par défaut.
     * @return int Identifiant de la ligne.
     */
    public static function add(
        int $oseid,
        int $campaignid,
        string $action,
        string $objecttype,
        int $objectid,
        array $detail = [],
        ?int $userid = null
    ): int {
        global $DB, $USER;

        return $DB->insert_record('ose_log', (object) [
            'oseid' => $oseid,
            'campaignid' => $campaignid,
            'userid' => $userid ?? (int) $USER->id,
            'action' => $action,
            'objecttype' => $objecttype,
            'objectid' => $objectid,
            'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'timecreated' => time(),
        ]);
    }

    /**
     * Compte les lignes du journal d'une instance qui répondent aux filtres.
     *
     * @param int $oseid Instance du module.
     * @param int $campaignid Campagne, 0 pour toutes.
     * @param string $search Texte recherché dans l'action.
     * @return int
     */
    public static function count(int $oseid, int $campaignid = 0, string $search = ''): int {
        global $DB;

        [$where, $params] = self::filter_sql($oseid, $campaignid, $search);
        return $DB->count_records_select('ose_log', $where, $params);
    }

    /**
     * Lignes du journal d'une instance, la plus récente en tête par défaut.
     *
     * @param int $oseid Instance du module.
     * @param int $campaignid Campagne, 0 pour toutes.
     * @param string $search Texte recherché dans l'action.
     * @param int $limitfrom Première ligne.
     * @param int $limitnum Nombre de lignes.
     * @param string $sort Colonne de tri, parmi les clés de SORTS ; une autre valeur trie par date.
     * @param string $dir ASC ou DESC.
     * @return \stdClass[]
     */
    public static function get(
        int $oseid,
        int $campaignid = 0,
        string $search = '',
        int $limitfrom = 0,
        int $limitnum = 0,
        string $sort = 'date',
        string $dir = 'DESC'
    ): array {
        global $DB;

        [$where, $params] = self::filter_sql($oseid, $campaignid, $search, 'l.');
        $dir = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
        $order = [];
        // L'identifiant départage les lignes égales, dans le sens demandé.
        foreach (array_merge(self::SORTS[$sort] ?? self::SORTS['date'], ['l.id']) as $expression) {
            $order[] = $expression . ' ' . $dir;
        }
        return $DB->get_records_sql("SELECT l.*
                                       FROM {ose_log} l
                                  LEFT JOIN {user} u ON u.id = l.userid
                                  LEFT JOIN {ose_campaign} c ON c.id = l.campaignid
                                      WHERE $where
                                   ORDER BY " . implode(', ', $order), $params, $limitfrom, $limitnum);
    }

    /**
     * Clause de filtre commune au comptage et à la lecture.
     *
     * @param int $oseid Instance du module.
     * @param int $campaignid Campagne, 0 pour toutes.
     * @param string $search Texte recherché dans l'action.
     * @param string $alias Préfixe des colonnes (« l. » dans une jointure).
     * @return array [clause, paramètres].
     */
    private static function filter_sql(int $oseid, int $campaignid, string $search, string $alias = ''): array {
        global $DB;

        $where = $alias . 'oseid = :oseid';
        $params = ['oseid' => $oseid];
        if ($campaignid) {
            $where .= ' AND ' . $alias . 'campaignid = :campaignid';
            $params['campaignid'] = $campaignid;
        }
        if ($search !== '') {
            // Ni la casse ni les accents ne comptent, quelle que soit la collation de la base.
            $where .= ' AND ' . $DB->sql_like($alias . 'action', ':search', false, false);
            $params['search'] = '%' . $DB->sql_like_escape($search) . '%';
        }
        return [$where, $params];
    }
}
