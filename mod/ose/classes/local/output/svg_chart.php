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
 * Graphiques SVG de l'extrait annuel HTML, dessinés par le serveur.
 *
 * L'extrait est un fichier que l'agent garde et rouvre sans connexion : ses graphiques ne
 * dépendent donc ni de JavaScript ni d'une bibliothèque, s'impriment tels qu'ils s'affichent
 * et portent leur valeur au survol (élément title). Les couleurs sont des classes (c1 à c8)
 * que la feuille de style de l'extrait associe aux teintes claires et sombres.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class svg_chart {
    /** Largeur de dessin (unités du viewBox), celle d'une carte pleine largeur de l'extrait. */
    const WIDTH = 960;

    /** Nombre de teintes de la palette. */
    const COLOURS = 8;

    /**
     * Classe de couleur d'un rang.
     *
     * @param int $index Rang, à partir de 0.
     * @return string
     */
    public static function colour(int $index): string {
        return 'c' . (($index % self::COLOURS) + 1);
    }

    /**
     * Barre unique empilée (du réalisé au paiement).
     *
     * @param array $segments Liste de [libellé, valeur, classe de couleur, texte de la valeur].
     * @param string $label Description du graphique.
     * @return string SVG, vide si le total est nul.
     */
    public static function stacked(array $segments, string $label): string {
        $total = 0.0;
        foreach ($segments as [, $value]) {
            $total += max(0.0, (float) $value);
        }
        if ($total <= 0) {
            return '';
        }
        $height = 28;
        $svg = '';
        $x = 0.0;
        foreach ($segments as [$text, $value, $class, $shown]) {
            $value = max(0.0, (float) $value);
            if ($value <= 0) {
                continue;
            }
            $width = $value / $total * self::WIDTH;
            $svg .= '<rect class="' . s($class) . '" x="' . self::n($x) . '" y="0" width="' . self::n($width)
                . '" height="' . $height . '"><title>' . s($text . ' : ' . $shown) . '</title></rect>';
            // Valeur sous le segment quand il est assez large pour la porter.
            if ($width > 46) {
                $svg .= '<text class="val" x="' . self::n($x + 6) . '" y="' . ($height + 18) . '">' . s($shown) . '</text>';
            }
            $x += $width;
        }
        return self::wrap($svg, self::WIDTH, $height + 26, $label);
    }

    /**
     * Barres horizontales, une par libellé.
     *
     * @param array $items Liste de [libellé, valeur, classe de couleur, texte de la valeur].
     * @param string $label Description du graphique.
     * @return string SVG, vide sans valeur positive.
     */
    public static function bars(array $items, string $label): string {
        $items = array_values(array_filter($items, static function (array $item): bool {
            return (float) $item[1] > 0;
        }));
        if (!$items) {
            return '';
        }
        $max = max(array_map(static function (array $item): float {
            return (float) $item[1];
        }, $items));
        $labelwidth = 260;
        $valuewidth = 70;
        $rowheight = 30;
        $barheight = 16;
        $plot = self::WIDTH - $labelwidth - $valuewidth;
        $height = count($items) * $rowheight + 4;
        $svg = '<line class="axis" x1="' . $labelwidth . '" x2="' . $labelwidth . '" y1="0" y2="' . ($height - 4) . '"/>';
        foreach ($items as $index => [$text, $value, $class, $shown]) {
            $y = $index * $rowheight;
            $width = max(1.0, (float) $value / $max * $plot);
            $svg .= '<g><title>' . s($text . ' : ' . $shown) . '</title>'
                . '<rect class="hit" x="0" y="' . $y . '" width="' . self::WIDTH . '" height="' . $rowheight . '"/>'
                . '<text class="lab" x="0" y="' . ($y + $rowheight / 2 + 4) . '">' . s(self::truncate($text, 34)) . '</text>'
                . '<rect class="' . s($class) . '" x="' . $labelwidth . '" y="' . ($y + ($rowheight - $barheight) / 2)
                . '" width="' . self::n($width) . '" height="' . $barheight . '" rx="3"/>'
                . '<text class="val" x="' . self::n($labelwidth + $width + 6) . '" y="' . ($y + $rowheight / 2 + 4) . '">'
                . s($shown) . '</text></g>';
        }
        return self::wrap($svg, self::WIDTH, $height, $label);
    }

    /**
     * Colonnes verticales (répartition par mois), avec graduations.
     *
     * @param array $items Liste de [libellé, valeur, classe de couleur, texte de la valeur].
     * @param string $label Description du graphique.
     * @return string SVG, vide sans valeur positive.
     */
    public static function columns(array $items, string $label): string {
        $values = array_map(static function (array $item): float {
            return max(0.0, (float) $item[1]);
        }, $items);
        if (!$items || max($values) <= 0) {
            return '';
        }
        $height = 250;
        $left = 40;
        $top = 14;
        $bottom = 38;
        $plot = $height - $top - $bottom;
        $max = max($values) * 1.1;
        $step = (self::WIDTH - $left) / count($items);
        $barwidth = min(40, $step * 0.6);
        $svg = '';
        foreach (self::ticks($max, 4) as $tick) {
            $y = $top + $plot - $tick / $max * $plot;
            $svg .= '<line class="' . ($tick ? 'grid' : 'axis') . '" x1="' . $left . '" x2="' . self::WIDTH . '" y1="'
                . self::n($y) . '" y2="' . self::n($y) . '"/>'
                . '<text x="' . ($left - 6) . '" y="' . self::n($y + 4) . '" text-anchor="end">'
                . s(format_float($tick, 0, true)) . '</text>';
        }
        foreach ($items as $index => [$text, $value, $class, $shown]) {
            $cx = $left + $step * $index + $step / 2;
            // Libellé sur deux lignes (« octobre » / « 2025 ») : douze mois tiennent côte à côte.
            $parts = preg_split('~\s+(?=\S+$)~u', trim($text), 2);
            $svg .= '<text x="' . self::n($cx) . '" y="' . ($height - 20) . '" text-anchor="middle">'
                . s(self::truncate($parts[0], 10)) . '</text>';
            if (isset($parts[1])) {
                $svg .= '<text x="' . self::n($cx) . '" y="' . ($height - 6) . '" text-anchor="middle">' . s($parts[1]) . '</text>';
            }
            $value = max(0.0, (float) $value);
            if ($value <= 0) {
                continue;
            }
            $barheight = $value / $max * $plot;
            $svg .= '<g><title>' . s($text . ' : ' . $shown) . '</title>'
                . '<rect class="hit" x="' . self::n($left + $step * $index) . '" y="' . $top . '" width="' . self::n($step)
                . '" height="' . $plot . '"/>'
                . '<rect class="' . s($class) . '" x="' . self::n($cx - $barwidth / 2) . '" y="'
                . self::n($top + $plot - $barheight) . '" width="' . self::n($barwidth) . '" height="' . self::n($barheight)
                . '" rx="3"/>'
                . '<text class="val" x="' . self::n($cx) . '" y="' . self::n($top + $plot - $barheight - 5)
                . '" text-anchor="middle">' . s($shown) . '</text></g>';
        }
        return self::wrap($svg, self::WIDTH, $height, $label);
    }

    /**
     * Graduations rondes de 0 à max.
     *
     * @param float $max Maximum.
     * @param int $count Nombre de graduations visé.
     * @return float[]
     */
    public static function ticks(float $max, int $count): array {
        if ($max <= 0) {
            return [0.0];
        }
        $raw = $max / $count;
        $power = pow(10, floor(log10($raw)));
        $step = $power * 10;
        foreach ([1, 2, 2.5, 5, 10] as $multiple) {
            if ($multiple * $power >= $raw) {
                $step = $multiple * $power;
                break;
            }
        }
        $ticks = [];
        for ($tick = 0.0; $tick <= $max + 1e-9; $tick += $step) {
            $ticks[] = $tick;
        }
        return $ticks;
    }

    /**
     * Enveloppe SVG : s'adapte à la largeur de la carte, décrit pour les lecteurs d'écran.
     *
     * @param string $content Contenu.
     * @param int $width Largeur.
     * @param int $height Hauteur.
     * @param string $label Description.
     * @return string
     */
    private static function wrap(string $content, int $width, int $height, string $label): string {
        return '<svg class="chart" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-label="' . s($label)
            . '" xmlns="http://www.w3.org/2000/svg">' . $content . '</svg>';
    }

    /**
     * Nombre écrit pour un attribut SVG (point décimal, deux décimales au plus).
     *
     * @param float $value Valeur.
     * @return string
     */
    private static function n(float $value): string {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /**
     * Libellé raccourci pour tenir dans sa colonne ; le titre de survol garde le libellé entier.
     *
     * @param string $text Libellé.
     * @param int $length Longueur maximale.
     * @return string
     */
    private static function truncate(string $text, int $length): string {
        return \core_text::strlen($text) > $length ? \core_text::substr($text, 0, $length - 1) . '…' : $text;
    }
}
