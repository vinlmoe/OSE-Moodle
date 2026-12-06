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
 * Textes libres écrits dans un tableur : neutralisation des formules.
 *
 * Un commentaire, un motif ou une réponse saisis par un agent finissent dans les exports ouverts
 * par la direction ou la RH. Un tableur exécute une cellule qui commence par « = », « + », « - »
 * ou « @ » : =HYPERLINK(...) suffit à envoyer le contenu d'une autre cellule vers un site
 * extérieur au premier clic. Ces textes sont préfixés d'une apostrophe, comme le recommande
 * l'OWASP et comme le fait Moodle depuis la 4.5.17 pour ses propres exports xlsx et ods (le
 * module accepte des versions antérieures, et le CSV n'en bénéficie pas).
 *
 * Les exports xlsx du module écrivent en plus chaque texte comme une cellule de texte
 * (xlsx_stream), ce qui suffit pour Excel ; la neutralisation sert aux exports de l'API
 * dataformat, dont le CSV.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class spreadsheet_text {
    /** Premiers caractères qui font d'un texte une formule. */
    private const FORMULA = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Neutralise un texte ; les nombres et les valeurs vides passent tels quels.
     *
     * @param mixed $value Valeur.
     * @return mixed
     */
    public static function value($value) {
        if (!is_string($value) || $value === '' || $value === '-' || is_numeric($value)) {
            return $value;
        }
        $first = ltrim($value, ' ');
        if ($first !== '' && in_array($first[0], self::FORMULA, true)) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * Neutralise chaque valeur d'une ligne.
     *
     * @param array|\stdClass $row Ligne.
     * @return array|\stdClass Ligne du même type.
     */
    public static function row($row) {
        if (is_object($row)) {
            foreach (get_object_vars($row) as $key => $value) {
                $row->$key = self::value($value);
            }
            return $row;
        }
        return array_map([self::class, 'value'], $row);
    }
}
