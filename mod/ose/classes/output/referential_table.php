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

use mod_ose\local\config\config_manager;
use mod_ose\local\config\referential;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Référentiel d'équivalences horaires d'une campagne, rubrique par rubrique (gabarit
 * mod_ose/referential_table) : la phrase du référentiel, la valeur que le barème lui applique,
 * son unité et si elle ouvre droit à des OSE.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class referential_table implements renderable, templatable {
    /** @var array Paramétrage normalisé. */
    private $content;

    /**
     * Prépare le référentiel.
     *
     * @param array $content Paramétrage normalisé de la campagne.
     */
    public function __construct(array $content) {
        $this->content = $content;
    }

    /**
     * Libellé et classe du badge qui dit si une phrase ouvre droit à des OSE.
     *
     * @param array $item Phrase du référentiel.
     * @return string[] [libellé, classe]
     */
    public static function counted_badge(array $item): array {
        return $item['counted'] ? [get_string('referentialcounted', 'mod_ose'), 'badge-success']
            : [get_string('referentialinfo', 'mod_ose'), 'badge-secondary'];
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $data = new stdClass();
        $data->groups = [];
        foreach (referential::groups($this->content) as $index => $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                [$badge, $class] = self::counted_badge($item);
                $items[] = [
                    'label' => $item['label'],
                    'valuelabel' => get_string('referentialvalue', 'mod_ose', $item['label']),
                    'text' => $item['text'] !== '' ? $item['text'] : $item['label'],
                    'hastext' => $item['text'] !== '' && $item['text'] !== $item['label'],
                    'value' => $item['value'] === null || $item['value'] === '' ? '–'
                        : config_manager::format_scalar($item['value']),
                    'unit' => $item['unit'],
                    'badge' => $badge,
                    'badgeclass' => $class,
                    'description' => $item['description'],
                ];
            }
            $data->groups[] = [
                'headingid' => 'ose-referential-' . $index,
                'heading' => $group['rubric'] === '' ? get_string('referentialgeneral', 'mod_ose') : $group['label'],
                'items' => $items,
            ];
        }
        $data->hasgroups = (bool) $data->groups;
        return $data;
    }
}
