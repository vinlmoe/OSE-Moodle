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
use templatable;
use moodle_url;

/**
 * Boutons d'action d'une ligne de liste (gabarit mod_ose/actions), ou le texte de repli s'il
 * n'y en a aucun.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class actions implements renderable, templatable {
    /** @var array Libellé => URL. */
    private $links;

    /** @var string Classes de chaque bouton. */
    private $class;

    /** @var string Texte affiché sans action. */
    private $empty;

    /**
     * Boutons.
     *
     * @param array $links Libellé => URL (moodle_url ou texte).
     * @param string $class Classes de chaque bouton.
     * @param string $empty Texte affiché sans action.
     */
    public function __construct(array $links, string $class = 'btn btn-sm btn-secondary mr-1 mb-1', string $empty = '–') {
        $this->links = $links;
        $this->class = $class;
        $this->empty = $empty;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $actions = [];
        foreach ($this->links as $label => $url) {
            $actions[] = ['label' => $label, 'url' => (new moodle_url($url))->out(false), 'class' => $this->class];
        }
        return ['actions' => $actions, 'empty' => $this->empty];
    }
}
