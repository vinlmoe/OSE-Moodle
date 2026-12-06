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

namespace mod_ose\local;

/**
 * Fuseau horaire du site et dates de campagne.
 *
 * Les dates d'une campagne et ses échéances sont des jours, enregistrés à minuit du fuseau de la
 * personne qui les saisit : tant que chacun choisit son fuseau, une échéance ne tombe pas au même
 * instant pour tous. Les pages où l'on saisit ces dates (réglages du module, création et
 * modification d'une campagne) le rappellent tant que le fuseau n'est pas imposé.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timezone_check {
    /** Valeur de forcetimezone qui laisse chacun choisir son fuseau. */
    const NOT_FORCED = '99';

    /**
     * Le fuseau horaire du site est-il imposé ?
     *
     * @return bool
     */
    public static function forced(): bool {
        global $CFG;

        return !empty($CFG->forcetimezone) && (string) $CFG->forcetimezone !== self::NOT_FORCED;
    }

    /**
     * Avertissement à afficher sur une page où l'on saisit des dates, vide si le fuseau est imposé.
     *
     * @return string HTML
     */
    public static function warning(): string {
        global $OUTPUT;

        return self::forced() ? '' : $OUTPUT->notification(get_string('timezonewarning_desc', 'mod_ose'), 'warning', false);
    }
}
