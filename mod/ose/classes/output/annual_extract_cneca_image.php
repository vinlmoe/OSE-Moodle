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
use mod_ose\local\output\cneca_svg;

/**
 * Image conforme du tableau CNECA dans l'extrait annuel (gabarit partiel
 * mod_ose/annual_extract_cneca_image) : l'image SVG, son nom de fichier, son texte de
 * remplacement et la mention de conformité.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annual_extract_cneca_image implements renderable, templatable {
    /** @var string Identifiant du bloc. */
    private $id;

    /** @var string Image (SVG). */
    private $svg;

    /** @var string Nom du fichier, sans extension. */
    private $file;

    /** @var string Texte de remplacement. */
    private $alt;

    /** @var bool Édition conforme (et non aperçu). */
    private $conform;

    /**
     * Image.
     *
     * @param string $id Identifiant du bloc.
     * @param string $svg Image (SVG).
     * @param string $file Nom du fichier, sans extension.
     * @param string $alt Texte de remplacement.
     * @param bool $conform Édition conforme.
     */
    public function __construct(string $id, string $svg, string $file, string $alt, bool $conform) {
        $this->id = $id;
        $this->svg = $svg;
        $this->file = $file;
        $this->alt = $alt;
        $this->conform = $conform;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base|null $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(?renderer_base $output = null): array {
        return ['id' => $this->id, 'image' => cneca_svg::data_uri($this->svg), 'imagefile' => $this->file,
            'imagealt' => $this->alt, 'conform' => $this->conform];
    }
}
