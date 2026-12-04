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

/**
 * Réglages de mod_ose à l'échelle du site.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    // Les dates d'une campagne et ses échéances sont des jours, enregistrés à minuit du fuseau
    // de la personne qui les saisit : tant que chacun choisit son fuseau, une échéance ne tombe
    // pas au même instant pour tous.
    if (empty($CFG->forcetimezone) || $CFG->forcetimezone == 99) {
        $settings->add(new admin_setting_heading(
            'mod_ose/timezonewarning',
            get_string('timezonewarning', 'mod_ose'),
            $OUTPUT->notification(get_string('timezonewarning_desc', 'mod_ose'), 'warning', false)
        ));
    } else {
        $settings->add(new admin_setting_heading(
            'mod_ose/timezoneok',
            get_string('timezonewarning', 'mod_ose'),
            get_string('timezoneok_desc', 'mod_ose', $CFG->forcetimezone)
        ));
    }

    // Rappels automatiques avant l'échéance d'un dépôt, en jours.
    $settings->add(new admin_setting_configtext(
        'mod_ose/reminderdays',
        get_string('reminderdays', 'mod_ose'),
        get_string('reminderdays_desc', 'mod_ose'),
        '7,1',
        '/^\\d+(\\s*,\\s*\\d+)*$/'
    ));

    // Au-delà de ce nombre de lignes, un dépôt est analysé par une tâche et non dans la page.
    $settings->add(new admin_setting_configtext(
        'mod_ose/analysisthreshold',
        get_string('analysisthreshold', 'mod_ose'),
        get_string('analysisthreshold_desc', 'mod_ose'),
        2000,
        PARAM_INT
    ));
}
