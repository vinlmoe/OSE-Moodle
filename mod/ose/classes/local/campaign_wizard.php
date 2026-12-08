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
 * Réponses de l'assistant de création d'une campagne, gardées en session d'une étape à l'autre,
 * par instance du module : deux assistants ouverts sur deux activités ne se mêlent pas.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_wizard {
    /** Champs du formulaire qui ne sont pas des réponses. */
    const TECHNICAL = ['id', 'step', 'submitbutton', 'previousstep', 'sesskey'];

    /**
     * Réponses déjà données.
     *
     * @param int $cmid Module de cours.
     * @return array
     */
    public static function answers(int $cmid): array {
        global $SESSION;

        return $SESSION->mod_ose_newcampaign[$cmid] ?? [];
    }

    /**
     * Garde les réponses d'une étape.
     *
     * @param int $cmid Module de cours.
     * @param array $answers Réponses déjà gardées.
     * @param \stdClass|null $data Données de l'étape.
     * @return array Réponses à jour.
     */
    public static function keep(int $cmid, array $answers, ?\stdClass $data): array {
        global $SESSION;

        foreach ((array) $data as $name => $value) {
            if (!in_array($name, self::TECHNICAL, true) && strpos($name, '_qf__') !== 0) {
                $answers[$name] = $value;
            }
        }
        if (!isset($SESSION->mod_ose_newcampaign)) {
            $SESSION->mod_ose_newcampaign = [];
        }
        $SESSION->mod_ose_newcampaign[$cmid] = $answers;
        return $answers;
    }

    /**
     * Oublie les réponses : campagne créée ou assistant abandonné.
     *
     * @param int $cmid Module de cours.
     */
    public static function forget(int $cmid): void {
        global $SESSION;

        unset($SESSION->mod_ose_newcampaign[$cmid]);
    }
}
