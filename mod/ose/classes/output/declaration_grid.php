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
 * Grille de la déclaration (gabarit mod_ose/declaration_grid) : un formulaire qui s'enregistre
 * par « Enregistrer » ; le module AMD declaration_grid l'enregistre en place quand il est chargé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class declaration_grid implements renderable, templatable {
    /** @var array Paramètres renvoyés en champs cachés (liste, page, clé de session). */
    private $params;

    /** @var bool Grille modifiable. */
    private $editable;

    /** @var string En-tête triable de la référence. */
    private $refheader;

    /** @var string En-tête triable de l'eqTD. */
    private $eqtdheader;

    /** @var array Colonnes de la rubrique. */
    private $columns;

    /** @var array Lignes rendues par line_presenter. */
    private $rows;

    /** @var int Module de cours. */
    private $cmid;

    /**
     * Grille.
     *
     * @param array $params Nom => valeur des champs cachés.
     * @param bool $editable Grille modifiable.
     * @param string $refheader En-tête triable de la référence (HTML).
     * @param string $eqtdheader En-tête triable de l'eqTD (HTML).
     * @param array $columns Colonnes de la rubrique.
     * @param array $rows Lignes.
     * @param int $cmid Module de cours.
     */
    public function __construct(
        array $params,
        bool $editable,
        string $refheader,
        string $eqtdheader,
        array $columns,
        array $rows,
        int $cmid
    ) {
        $this->params = $params;
        $this->editable = $editable;
        $this->refheader = $refheader;
        $this->eqtdheader = $eqtdheader;
        $this->columns = $columns;
        $this->rows = $rows;
        $this->cmid = $cmid;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $hidden = [];
        foreach ($this->params as $name => $value) {
            $hidden[] = ['name' => $name, 'value' => $value];
        }
        return [
            'formurl' => (new \moodle_url('/mod/ose/declaration.php'))->out(false),
            'hidden' => $hidden,
            'editable' => $this->editable,
            'refheader' => $this->refheader,
            'eqtdheader' => $this->eqtdheader,
            'columns' => $this->columns,
            'rows' => $this->rows,
            // Colonnes de la rubrique, plus référence, eqTD, état et actions.
            'colspan' => count($this->columns) + 4,
            'cmid' => $this->cmid,
        ];
    }
}
