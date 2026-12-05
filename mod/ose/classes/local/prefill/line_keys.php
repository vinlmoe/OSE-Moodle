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

/**
 * Registre des identifiants de ligne d'une campagne (COURS_00001, REU_00001…).
 *
 * Une clé d'origine reçoit son identifiant une fois pour toutes : le registre n'est jamais vidé,
 * de sorte qu'une ligne qui disparaît puis revient retrouve le sien et qu'aucun identifiant
 * n'est réutilisé pour une autre ligne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_keys {
    /** Nombre de chiffres du numéro. */
    const DIGITS = 5;

    /**
     * Identifiant d'une clé d'origine, attribué à la première demande.
     *
     * @param int $campaignid Campagne.
     * @param string $sourcekey Clé d'origine.
     * @param string $prefix Préfixe de la rubrique.
     * @return string
     */
    public static function ref(int $campaignid, string $sourcekey, string $prefix): string {
        global $DB;

        $ref = $DB->get_field('ose_line_key', 'ref', ['campaignid' => $campaignid, 'sourcekey' => $sourcekey]);
        if ($ref !== false) {
            return $ref;
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_prefill')->get_lock('ose_refs_' . $campaignid, 30);
        if (!$lock) {
            throw new \moodle_exception('error:locktimeout', 'mod_ose');
        }
        try {
            $ref = $DB->get_field('ose_line_key', 'ref', ['campaignid' => $campaignid, 'sourcekey' => $sourcekey]);
            if ($ref !== false) {
                return $ref;
            }
            $like = $DB->sql_like('ref', ':pattern');
            $count = $DB->count_records_select(
                'ose_line_key',
                "campaignid = :campaignid AND $like",
                ['campaignid' => $campaignid, 'pattern' => $prefix . '\_%']
            );
            $ref = $prefix . '_' . str_pad((string) ($count + 1), self::DIGITS, '0', STR_PAD_LEFT);
            $DB->insert_record('ose_line_key', (object) ['campaignid' => $campaignid, 'sourcekey' => $sourcekey,
                'ref' => $ref, 'timecreated' => time()]);
            return $ref;
        } finally {
            $lock->release();
        }
    }
}
