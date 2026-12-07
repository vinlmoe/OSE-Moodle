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

namespace mod_ose\output;

use mod_ose\local\campaign_manager;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Frise des états du réalisé d'une campagne (gabarit mod_ose/campaign_timeline).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_timeline implements renderable, templatable {
    /** @var string État en cours du réalisé. */
    private $state;

    /**
     * Prépare la frise.
     *
     * @param stdClass $campaign Campagne.
     */
    public function __construct(stdClass $campaign) {
        $this->state = $campaign->state;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $current = array_search($this->state, campaign_manager::STATES, true);
        $data = new stdClass();
        $data->currentsentence = get_string('currentstate', 'mod_ose', get_string('state_' . $this->state, 'mod_ose'));
        $data->steps = [];
        foreach (campaign_manager::STATES as $index => $state) {
            if ($index < $current) {
                [$status, $class] = ['stepdone', 'badge-success'];
            } else if ($index === $current) {
                [$status, $class] = ['stepcurrent', 'badge-info'];
            } else {
                [$status, $class] = ['steptocome', 'badge-secondary'];
            }
            $data->steps[] = [
                'number' => $index + 1,
                'label' => get_string('state_' . $state, 'mod_ose'),
                'description' => get_string('state_' . $state . '_desc', 'mod_ose'),
                'badge' => (new status_badge(get_string($status, 'mod_ose'), $class))->export_for_template($output),
                'current' => $index === $current,
            ];
        }
        return $data;
    }
}
