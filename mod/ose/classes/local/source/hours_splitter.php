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

namespace mod_ose\local\source;

use mod_ose\local\import\table_reader;

/**
 * Scission d'une ligne qui mêle plusieurs types d'heure : « 2/1 » heures de types « A/B »
 * donnent deux lignes, chacune avec son type, donc son coefficient.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hours_splitter {
    /** Liste du paramétrage qui donne les types d'heure admis. */
    const HOURTYPES = 'types_heure';

    /**
     * Scinde une ligne selon ses types d'heure.
     *
     * @param source_type $type Type de source.
     * @param array $data Champs, dont « hours » et « hourtype ».
     * @return array Liste de ['data' => array, 'messages' => string[]].
     */
    public static function split(source_type $type, array $data): array {
        $types = self::parts($data['hourtype']);
        $hours = self::parts($data['hours']);
        if (count($types) !== count($hours)) {
            // Autant de volumes que de types : sans cela, rien ne dit quelle part revient à chacun.
            return [['data' => $data, 'messages' => [get_string('sourceanomaly:split', 'mod_ose')]]];
        }
        $allowed = $type->list_values(self::HOURTYPES);
        $lines = [];
        foreach ($types as $index => $hourtype) {
            $messages = [];
            $number = table_reader::parse_number($hours[$index]);
            if ($number === null) {
                $messages[] = get_string('sourceanomaly:number', 'mod_ose', (object) ['field' => $type->label('hours'),
                    'value' => $hours[$index]]);
            }
            if ($allowed !== null) {
                $found = analyser::find_in_list($hourtype, $allowed);
                if ($found === null) {
                    $messages[] = get_string('sourceanomaly:choice', 'mod_ose', (object) ['field' => $type->label('hourtype'),
                        'value' => $hourtype]);
                } else {
                    $hourtype = $found;
                }
            }
            $line = ['hours' => $number === null ? $hours[$index] : (string) $number, 'hourtype' => $hourtype] + $data;
            $lines[] = ['data' => $line, 'messages' => $messages];
        }
        return $lines;
    }

    /**
     * Valeurs d'une cellule qui en porte plusieurs, séparées par une barre oblique ou un plus.
     *
     * @param string $text Texte de la cellule.
     * @return string[]
     */
    private static function parts(string $text): array {
        return array_values(array_filter(array_map('trim', preg_split('#[/+]#', $text)), 'strlen'));
    }
}
