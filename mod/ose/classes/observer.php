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

namespace mod_ose;

use mod_ose\local\prefill\generator;

/**
 * Observateurs du module.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Un lot accepté après une génération relance le préremplissage, pour que les déclarations
     * déjà publiées reçoivent le complément.
     *
     * @param \mod_ose\event\batch_accepted $event Événement.
     */
    public static function batch_accepted(\mod_ose\event\batch_accepted $event): void {
        global $DB;

        $campaignid = (int) ($event->other['campaignid'] ?? 0);
        if (!$campaignid) {
            $campaignid = (int) $DB->get_field('ose_source_batch', 'campaignid', ['id' => $event->objectid]);
        }
        $campaign = $campaignid ? $DB->get_record('ose_campaign', ['id' => $campaignid]) : null;
        if ($campaign) {
            generator::requeue_if_needed($campaign);
        }
    }

    /**
     * Un paramétrage enregistré change le calcul et l'état des lignes de déclaration : elles sont
     * recalculées en tâche de fond.
     *
     * @param \mod_ose\event\config_saved $event Événement.
     */
    public static function config_saved(\mod_ose\event\config_saved $event): void {
        global $DB;

        $campaignid = (int) $DB->get_field('ose_config', 'campaignid', ['id' => $event->objectid]);
        if ($campaignid) {
            \mod_ose\task\refresh_lines::queue($campaignid);
        }
    }
}
