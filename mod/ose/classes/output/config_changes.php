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

use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Tableau des changements entre deux paramétrages (gabarit mod_ose/config_changes) : élément,
 * nature du changement, puis chaque valeur, ancienne → nouvelle.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_changes implements renderable, templatable {
    /** @var array Changements (config_manager::describe_changes()). */
    private $changes;

    /**
     * Constructeur.
     *
     * @param array $changes Changements décrits.
     */
    public function __construct(array $changes) {
        $this->changes = $changes;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $rows = [];
        foreach ($this->changes as $change) {
            // Sections du paramétrage, plus son libellé et ses départements, chacun sa chaîne.
            $sectionname = get_string('configsection_' . $change['section'], 'mod_ose');
            $details = [];
            foreach ($change['details'] ?? [] as $detail) {
                $details[] = ['field' => $detail['field'],
                    'old' => $detail['old'] === '' ? get_string('configvalueabsent', 'mod_ose') : $detail['old'],
                    'new' => $detail['new'] === '' ? get_string('configvalueabsent', 'mod_ose') : $detail['new']];
            }
            $rows[] = ['section' => $sectionname, 'id' => $change['id'] === '*' ? '' : $change['id'],
                'change' => get_string('configchange_' . $change['change'], 'mod_ose'), 'details' => $details,
                'hasdetails' => (bool) $details];
        }
        return (object) ['rows' => $rows, 'hasrows' => (bool) $rows];
    }
}
