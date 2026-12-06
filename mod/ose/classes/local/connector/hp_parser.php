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

namespace mod_ose\local\connector;

/**
 * Lecture des cellules de l'extraction d'emploi du temps : durée écrite « 1h30 », période
 * écrite en date simple, en numéro de série de tableur ou en plages « du … au … ».
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hp_parser {
    /** @var string[] Mois tels que l'extraction les écrit, sans accent ; une abréviation en est le début. */
    const MONTHS = ['janvier', 'fevrier', 'mars', 'avril', 'mai', 'juin', 'juillet', 'aout', 'septembre', 'octobre',
        'novembre', 'decembre'];

    /** @var int Numéro de série du 1er janvier 1970 dans un tableur. */
    const SERIAL_EPOCH = 25569;

    /**
     * Durée en heures.
     *
     * @param string $text « 1h30 », « 2h », « 1:30 », « 1,5 ».
     * @return float|null Nul si la cellule est illisible.
     */
    public static function duration(string $text): ?float {
        $text = \core_text::strtolower(trim($text));
        if (preg_match('/^(\d{1,3})\s*(?:h|:)\s*(\d{1,2})?(?:\s*(?:min|mn))?$/', $text, $match)) {
            return (int) $match[1] + (int) ($match[2] ?? 0) / MINSECS;
        }
        if (preg_match('/^(\d{1,4})\s*(?:min|mn)$/', $text, $match)) {
            return (int) $match[1] / MINSECS;
        }
        $number = str_replace(',', '.', $text);
        return is_numeric($number) ? (float) $number : null;
    }

    /**
     * Vrai si le créneau porte une heure.
     *
     * @param string $slot « lundi 08h00 », « 14:30 »…
     * @return bool
     */
    public static function has_time(string $slot): bool {
        return (bool) preg_match('/\d{1,2}\s*(?:h|:)\s*\d{0,2}/i', $slot);
    }

    /**
     * Jours d'une période. Une plage donne une séance tous les sept jours, du début à la fin.
     *
     * @param string $text Date simple, numéro de série, ou plages séparées par « - ».
     * @return string[] Jours « AAAA-MM-JJ », dans l'ordre ; vide si rien n'a pu être lu.
     */
    public static function dates(string $text): array {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        if (preg_match('/^\d{5}(?:[.,]\d+)?$/', $text)) {
            return [gmdate('Y-m-d', ((int) $text - self::SERIAL_EPOCH) * DAYSECS)];
        }
        $days = [];
        foreach (preg_split('/\s+-\s+|\s*;\s*|\R/u', $text) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $range = self::range($part);
            if ($range === null) {
                return [];
            }
            for ($day = $range[0]; $day <= $range[1]; $day += WEEKSECS) {
                $days[gmdate('Y-m-d', $day)] = true;
            }
        }
        ksort($days);
        return array_keys($days);
    }

    /**
     * Bornes d'une plage, ou deux fois le même jour pour une date simple.
     *
     * @param string $part « 12 sept. 2025 » ou « 12 sept. au 28 nov. 2025 ».
     * @return int[]|null [début, fin] en secondes UTC, nul si la plage est illisible.
     */
    private static function range(string $part): ?array {
        $part = preg_replace('/^du\s+/iu', '', $part);
        if (!preg_match('/^(.+?)\s+au\s+(.+)$/iu', $part, $match)) {
            $day = self::day($part);
            return $day === null || $day[0] === null ? null : [self::stamp($day), self::stamp($day)];
        }
        $end = self::day($match[2]);
        $start = self::day($match[1]);
        if ($start === null && $end !== null && preg_match('/^(\d{1,2})(?:er)?$/u', trim($match[1]), $bare)) {
            // Plage dans un même mois : Hyperplanning n'écrit que le jour du début
            // (« 01 au 08 oct. 2025 »), le mois et l'année sont ceux de la fin.
            $start = [$end[0], $end[1], (int) $bare[1]];
        }
        if ($end === null || $end[0] === null || $start === null) {
            return null;
        }
        if ($start[0] === null) {
            // L'année n'est écrite qu'une fois, à la fin : un début dont le mois suit celui de la
            // fin appartient à l'année précédente (« 12 nov. au 15 janv. 2026 »).
            $start[0] = $start[1] > $end[1] ? $end[0] - 1 : $end[0];
        }
        if (!checkdate($start[1], $start[2], $start[0])) {
            return null;
        }
        $bounds = [self::stamp($start), self::stamp($end)];
        return $bounds[0] <= $bounds[1] ? $bounds : null;
    }

    /**
     * Lit un jour.
     *
     * @param string $text « 12 sept. 2025 », « ven. 12 septembre », « 12/09/2025 », « 2025-09-12 ».
     * @return array|null [année ou nul, mois, jour], nul si le texte est illisible.
     */
    private static function day(string $text): ?array {
        $text = trim($text);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m)) {
            $day = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else if (preg_match('#^(\d{1,2})[/.](\d{1,2})(?:[/.](\d{4}))?$#', $text, $m)) {
            $day = [isset($m[3]) ? (int) $m[3] : null, (int) $m[2], (int) $m[1]];
        } else {
            $plain = \core_text::strtolower(\core_text::specialtoascii($text));
            if (!preg_match('/(\d{1,2})(?:er)?\s+([a-z]{3,9})\.?(?:\s+(\d{4}))?$/', $plain, $m)) {
                return null;
            }
            $month = 0;
            foreach (self::MONTHS as $index => $name) {
                if (strpos($name, $m[2]) === 0) {
                    $month = $index + 1;
                    break;
                }
            }
            if (!$month) {
                return null;
            }
            $day = [isset($m[3]) ? (int) $m[3] : null, $month, (int) $m[1]];
        }
        // Sans année, le jour est vérifié sur une année bissextile : l'année réelle est fixée ensuite.
        return checkdate($day[1], $day[2], $day[0] ?? 2000) ? $day : null;
    }

    /**
     * Secondes UTC d'un jour.
     *
     * @param array $day [année, mois, jour].
     * @return int
     */
    private static function stamp(array $day): int {
        return gmmktime(0, 0, 0, $day[1], $day[2], $day[0]);
    }
}
