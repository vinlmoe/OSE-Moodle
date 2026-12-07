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

use mod_ose\local\calc\recalc_manager;
use mod_ose\local\output\claim_manager;
use mod_ose\local\source\line_reassigner;

/**
 * Actions en attente du gestionnaire sur une campagne, la plus pressante d'abord : ce qui a un
 * délai ou bloque d'autres personnes (appels, arbitrages de réattribution), puis ce qui bloque
 * la suite du processus (dépôts à contrôler, noms à rapprocher, recalcul à confirmer).
 *
 * Chaque action n'est proposée qu'à qui a le droit de la faire.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pending_actions {
    /**
     * Actions en attente, dans l'ordre de priorité ; seules celles qui ont au moins un objet.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $cm Module de cours.
     * @param \stdClass $campaign Campagne.
     * @return array Libellé (nombre compris) => adresse de la page où agir.
     */
    public static function get(\context_module $context, \stdClass $cm, \stdClass $campaign): array {
        global $DB;

        $base = ['id' => $cm->id, 'campaignid' => $campaign->id];
        $candidates = [];
        if (has_capability('mod/ose:verify', $context)) {
            $candidates[] = ['pendingclaims', $DB->count_records('ose_claim', ['campaignid' => $campaign->id,
                'state' => claim_manager::STATE_OPEN]), new \moodle_url('/mod/ose/claims.php', $base)];
        }
        if (has_capability('mod/ose:managesources', $context)) {
            $candidates[] = ['pendingarbitrations', line_reassigner::arbitration_count($campaign),
                new \moodle_url('/mod/ose/reassign.php', $base)];
            $candidates[] = ['pendingbatches', campaign_counters::batches_to_check((int) $campaign->id),
                new \moodle_url('/mod/ose/sources.php', $base + ['status' => 'checked'])];
            $candidates[] = ['pendingnames', $DB->count_records('ose_unmatched', ['campaignid' => $campaign->id,
                'status' => \mod_ose\local\matching\name_matcher::STATUS_PENDING]), new \moodle_url('/mod/ose/names.php', $base)];
        }
        if (has_capability('mod/ose:managecampaign', $context)) {
            $candidates[] = ['pendingrecalc', $DB->count_records('ose_recalc_run', ['campaignid' => $campaign->id,
                'status' => recalc_manager::STATUS_READY]), new \moodle_url('/mod/ose/recalc.php', $base)];
        }
        $actions = [];
        foreach ($candidates as [$identifier, $count, $url]) {
            if ($count > 0) {
                $actions[get_string($identifier, 'mod_ose', $count)] = $url;
            }
        }
        return $actions;
    }
}
