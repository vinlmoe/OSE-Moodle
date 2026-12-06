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
 * Récapitulatif de l'assistant de création d'une campagne (gabarit mod_ose/wizard_recap) : la
 * campagne qui va être créée, la campagne reprise et, pour chaque reprise cochée, le nombre
 * d'éléments copiés. Rien n'est écrit avant la confirmation.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wizard_recap implements renderable, templatable {
    /** @var array Réponses de l'assistant. */
    private $answers;

    /** @var string Libellé de la campagne reprise, vide sans reprise. */
    private $previouslabel;

    /** @var int[] Reprise => nombre d'éléments (campaign_seeder::preview()). */
    private $counts;

    /**
     * Constructeur.
     *
     * @param array $answers Réponses de l'assistant : label, startdate, enddate.
     * @param string $previouslabel Libellé de la campagne reprise, vide sans reprise.
     * @param int[] $counts Reprise => nombre d'éléments.
     */
    public function __construct(array $answers, string $previouslabel, array $counts) {
        $this->answers = $answers;
        $this->previouslabel = $previouslabel;
        $this->counts = $counts;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $format = get_string('strftimedate', 'langconfig');
        $items = [];
        foreach ($this->counts as $key => $count) {
            $items[] = ['label' => get_string('seed_' . $key, 'mod_ose'), 'count' => $count];
        }
        return (object) [
            'label' => format_string((string) ($this->answers['label'] ?? '')),
            'period' => get_string('wizardrecapperiod', 'mod_ose', (object) [
                'start' => userdate((int) ($this->answers['startdate'] ?? 0), $format),
                'end' => userdate((int) ($this->answers['enddate'] ?? 0), $format),
            ]),
            'previous' => $this->previouslabel,
            'hasprevious' => $this->previouslabel !== '',
            'items' => $items,
            'hasitems' => (bool) $items,
        ];
    }
}
