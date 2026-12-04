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

use mod_ose\local\source\batch_manager;

/**
 * Compteurs du suivi d'une campagne, affichés au gestionnaire.
 *
 * Un compteur dont les données n'existent pas encore dans le module vaut nul et s'affiche par un
 * tiret : la page annonce déjà tout le suivi, sans chiffre inventé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_counters {
    /**
     * Compteurs d'une campagne, dans l'ordre d'affichage.
     *
     * @param \stdClass $campaign Campagne.
     * @return array Clé du libellé => valeur, nulle si elle n'est pas encore calculable.
     */
    public static function get(\stdClass $campaign): array {
        global $DB;

        return [
            'countsourcesexpected' => $DB->count_records('ose_source_def', ['campaignid' => $campaign->id]),
            'countsourcesreceived' => $DB->count_records_sql(
                'SELECT COUNT(DISTINCT sourcedefid)
                   FROM {ose_source_batch}
                  WHERE campaignid = :campaignid AND state IN (:s1, :s2, :s3)',
                ['campaignid' => $campaign->id, 's1' => batch_manager::STATE_SUBMITTED, 's2' => batch_manager::STATE_CHECKED,
                    's3' => batch_manager::STATE_ACCEPTED]
            ),
            'countsourcestocheck' => self::batches_to_check((int) $campaign->id),
            'countdeclarationspublished' => null,
            'countdeclarationssubmitted' => null,
            'countdeclarationstoverify' => null,
            'countdeclarationsvalidated' => null,
            'countreopenings' => $DB->count_records_select(
                'ose_reopening',
                'campaignid = :campaignid AND deadline > :now',
                ['campaignid' => $campaign->id, 'now' => time()]
            ),
        ];
    }

    /**
     * Nombre de dépôts contrôlés qui attendent la décision du gestionnaire.
     *
     * @param int $campaignid Campagne.
     * @return int
     */
    public static function batches_to_check(int $campaignid): int {
        global $DB;

        return $DB->count_records('ose_source_batch', ['campaignid' => $campaignid, 'state' => batch_manager::STATE_CHECKED]);
    }
}
