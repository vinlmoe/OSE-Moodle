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

namespace mod_ose\local\output;

/**
 * Tableau CNECA « conforme » en image SVG, pour l'extrait annuel HTML : même contenu que le
 * PDF conforme (logo de l'établissement, titre, agent et département, date d'édition, tableau,
 * mention de conformité, code de vérification, mentions de l'établissement) sous un double
 * filigrane : le logo de l'école (sans le bloc « République française ») au centre et le texte de conformité en travers.
 *
 * L'image est autonome (logo intégré en data URI, polices génériques) et toujours sur fond
 * blanc : elle se colle telle quelle dans un rapport, quel que soit le thème du lecteur.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cneca_svg {
    /** Largeur de l'image (pixels). */
    const WIDTH = 1120;

    /** Marge. */
    const MARGIN = 30;

    /** Largeur de la colonne des activités. */
    const LABELWIDTH = 470;

    /** Opacité du logo en filigrane : visible sans gêner la lecture des chiffres. */
    const LOGO_OPACITY = '0.09';

    /** Hauteur d'une ligne du tableau. */
    const ROWHEIGHT = 24;

    /**
     * Dessine l'image.
     *
     * @param \stdClass $campaign Campagne du tableau.
     * @param string $agentname Nom de l'agent.
     * @param string $department Département, vide si aucun.
     * @param array $table Tableau (cneca::table()).
     * @param \stdClass|null $edition Édition conforme dont les chiffres sont ceux du tableau, nulle pour un aperçu.
     * @param string|null $logo Logo (data URI).
     * @param string $institution Nom de l'établissement.
     * @param string|null $watermarklogo Logo de l'école en filigrane (data URI), nul pour aucun.
     * @return string SVG
     */
    public static function render(
        \stdClass $campaign,
        string $agentname,
        string $department,
        array $table,
        ?\stdClass $edition,
        ?string $logo,
        string $institution,
        ?string $watermarklogo = null
    ): string {
        $m = self::MARGIN;
        $svg = '';
        // En-tête : logo à gauche, titre et établissement à droite du logo.
        $x = $m;
        if ($logo !== null) {
            $svg .= '<image x="' . $m . '" y="20" width="200" height="64" preserveAspectRatio="xMinYMid meet" href="'
                . s($logo) . '"/>';
            $x = $m + 220;
        }
        $svg .= self::text($x, 48, get_string('cnecapdftitle', 'mod_ose', format_string($campaign->label)), 20, 'bold');
        if ($institution !== '') {
            $svg .= self::text($x, 72, $institution, 14, 'normal', '#555555');
        }
        $y = 118;
        $svg .= self::text($m, $y, $agentname . ($department !== '' ? ' — ' . $department : ''), 15, 'bold');
        $time = $edition ? (int) $edition->timecreated : time();
        $y += 22;
        $svg .= self::text(
            $m,
            $y,
            get_string('cnecaissuedon', 'mod_ose', userdate($time, get_string('strftimedate', 'langconfig'))),
            13
        );

        // Tableau : en-tête, lignes, sous-totaux en capitales sur fond gris.
        $y += 18;
        $columns = $table['columns'];
        $count = max(1, count($columns));
        $cellwidth = (self::WIDTH - 2 * $m - self::LABELWIDTH) / $count;
        $h = self::ROWHEIGHT;
        $svg .= '<rect x="' . $m . '" y="' . $y . '" width="' . (self::WIDTH - 2 * $m) . '" height="' . $h
            . '" fill="#e9e9e9"/>';
        $svg .= self::text($m + 6, $y + 16, get_string('cnecaactivity', 'mod_ose'), 13, 'bold');
        $index = 0;
        foreach ($columns as $label) {
            $svg .= self::text(
                $m + self::LABELWIDTH + ($index + 1) * $cellwidth - 6,
                $y + 16,
                $label,
                12,
                'bold',
                '#000000',
                'end'
            );
            $index++;
        }
        $top = $y;
        $y += $h;
        foreach ($table['rows'] as $row => [$label, $axis]) {
            if ($row === vocabulary::CNECA_UNCLASSIFIED && $table['cells'][$row][vocabulary::CNECA_TOTAL]->is_zero()) {
                continue;
            }
            $subtotal = $axis === vocabulary::AXIS_SUBTOTAL;
            if ($subtotal) {
                $svg .= '<rect x="' . $m . '" y="' . $y . '" width="' . (self::WIDTH - 2 * $m) . '" height="' . $h
                    . '" fill="#f2f2f2"/>';
            }
            $weight = $subtotal ? 'bold' : 'normal';
            $svg .= self::text($m + 6, $y + 16, $subtotal ? \core_text::strtoupper($label) : $label, 13, $weight);
            $index = 0;
            foreach (array_keys($columns) as $column) {
                $value = cneca::format($table['cells'][$row][$column]);
                $last = $column === vocabulary::CNECA_TOTAL;
                $svg .= self::text(
                    $m + self::LABELWIDTH + ($index + 1) * $cellwidth - 6,
                    $y + 16,
                    $value,
                    13,
                    $subtotal || $last ? 'bold' : 'normal',
                    $value === '–' ? '#999999' : '#000000',
                    'end'
                );
                $index++;
            }
            $y += $h;
            $svg .= '<line x1="' . $m . '" x2="' . (self::WIDTH - $m) . '" y1="' . $y . '" y2="' . $y
                . '" stroke="#cccccc" stroke-width="1"/>';
        }
        // Cadre et séparations verticales.
        $svg .= '<rect x="' . $m . '" y="' . $top . '" width="' . (self::WIDTH - 2 * $m) . '" height="' . ($y - $top)
            . '" fill="none" stroke="#555555" stroke-width="1"/>';
        for ($i = 0; $i < $count; $i++) {
            $vx = self::n($m + self::LABELWIDTH + $i * $cellwidth);
            $svg .= '<line x1="' . $vx . '" x2="' . $vx . '" y1="' . $top . '" y2="' . $y . '" stroke="#cccccc" stroke-width="1"/>';
        }

        // Mentions de conformité, code de vérification, mentions de l'établissement.
        $y += 26;
        $svg .= self::text(
            $m,
            $y,
            get_string('cnecaconform', 'mod_ose', format_string($campaign->label)),
            13,
            'normal',
            '#000000',
            'start',
            true
        );
        if ($edition) {
            $y += 20;
            $svg .= self::text($m, $y, get_string('cnecacheckcode', 'mod_ose', (object) ['code' => $edition->token,
                'url' => cneca::check_url($edition)->out(false)]), 11, 'normal', '#333333');
        }
        $mentions = trim((string) get_config('mod_ose', 'pdfmentions'));
        foreach ($mentions !== '' ? preg_split('~\R~', $mentions) : [] as $line) {
            $y += 16;
            $svg .= self::text($m, $y, $line, 10, 'normal', '#555555');
        }
        $height = (int) $y + 24;

        // Filigrane en travers, au-dessus du contenu mais assez pâle pour le laisser lire.
        $watermark = $edition ? get_string('cnecawatermark', 'mod_ose') : get_string('cnecapreview', 'mod_ose');
        if ($institution !== '' && $edition) {
            $watermark = $institution . ' · ' . $watermark;
        }
        $cx = self::WIDTH / 2;
        $cy = $height / 2;
        $svg .= '<text x="' . $cx . '" y="' . self::n($cy) . '" text-anchor="middle" dominant-baseline="middle" '
            . 'font-family="Arial, Helvetica, sans-serif" font-size="64" font-weight="bold" fill="#000000" '
            . 'fill-opacity="0.08" transform="rotate(-25 ' . $cx . ' ' . self::n($cy) . ')">' . s($watermark) . '</text>';

        // Logo de l'école en filigrane, sous le contenu : grand, centré, très pâle.
        $background = '';
        if ($watermarklogo !== null) {
            // Cadre centré : trois cinquièmes de la largeur, sept dixièmes de la hauteur.
            $background = '<image x="' . self::n(self::WIDTH / 5) . '" y="' . self::n($height * 3 / 20) . '" width="'
                . self::n(self::WIDTH * 3 / 5) . '" height="' . self::n($height * 7 / 10) . '" preserveAspectRatio="xMidYMid meet" '
                . 'opacity="' . self::LOGO_OPACITY . '" href="' . s($watermarklogo) . '"/>';
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . self::WIDTH . '" height="' . $height . '" viewBox="0 0 '
            . self::WIDTH . ' ' . $height . '"><rect width="100%" height="100%" fill="#ffffff"/>' . $background . $svg . '</svg>';
    }

    /**
     * Image en data URI, pour une balise img ou un lien de téléchargement.
     *
     * @param string $svg SVG.
     * @return string
     */
    public static function data_uri(string $svg): string {
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Texte SVG.
     *
     * @param float $x Abscisse.
     * @param float $y Ordonnée (ligne de base).
     * @param string $text Texte.
     * @param int $size Taille.
     * @param string $weight Graisse.
     * @param string $colour Couleur.
     * @param string $anchor Ancrage (start, end, middle).
     * @param bool $italic Italique.
     * @return string
     */
    private static function text(
        float $x,
        float $y,
        string $text,
        int $size,
        string $weight = 'normal',
        string $colour = '#000000',
        string $anchor = 'start',
        bool $italic = false
    ): string {
        return '<text x="' . self::n($x) . '" y="' . self::n($y) . '" font-family="Arial, Helvetica, sans-serif" font-size="'
            . $size . '" font-weight="' . $weight . '" fill="' . $colour . '" text-anchor="' . $anchor . '"'
            . ($italic ? ' font-style="italic"' : '') . '>' . s($text) . '</text>';
    }

    /**
     * Nombre écrit pour un attribut SVG.
     *
     * @param float $value Valeur.
     * @return string
     */
    private static function n(float $value): string {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
