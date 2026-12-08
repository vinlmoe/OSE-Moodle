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

/**
 * Bloc d'un connecteur sur la page « Connecteurs » (gabarit mod_ose/connector_card) : état,
 * dernières synchronisations, âge du cache, actions et liens vers ses écrans.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connector_card implements renderable, templatable {
    /** @var string Nom du connecteur. */
    private $title;

    /** @var string Ce que le connecteur va chercher. */
    private $description;

    /** @var status_badge État. */
    private $badge;

    /** @var array Liste de ['label', 'value']. */
    private $facts;

    /** @var string Avertissement, vide s'il n'y en a pas. */
    private $warning;

    /** @var string Boutons d'action, déjà rendus (formulaires POST avec clé de session). */
    private $buttons;

    /** @var array Libellé => URL des écrans du connecteur. */
    private $links;

    /**
     * Bloc.
     *
     * @param string $title Nom du connecteur.
     * @param string $description Ce que le connecteur va chercher.
     * @param status_badge $badge État.
     * @param array $facts Liste de ['label', 'value'].
     * @param string $warning Avertissement, vide s'il n'y en a pas.
     * @param string $buttons Boutons d'action, déjà rendus.
     * @param array $links Libellé => URL des écrans du connecteur.
     */
    public function __construct(
        string $title,
        string $description,
        status_badge $badge,
        array $facts,
        string $warning,
        string $buttons,
        array $links
    ) {
        $this->title = $title;
        $this->description = $description;
        $this->badge = $badge;
        $this->facts = $facts;
        $this->warning = $warning;
        $this->buttons = $buttons;
        $this->links = $links;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'badge' => $output->render($this->badge),
            'facts' => $this->facts,
            'warning' => $this->warning,
            'buttons' => $this->buttons,
            'links' => $output->render(new actions($this->links, 'btn btn-sm btn-secondary mr-1 mb-1', '')),
        ];
    }
}
