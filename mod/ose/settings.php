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
    if (!\mod_ose\local\timezone_check::forced()) {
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

    // Rappels automatiques aux agents qui n'ont pas soumis leur déclaration, en jours avant
    // l'échéance ; le dernier part aussi en copie aux responsables de département.
    $settings->add(new admin_setting_configtext(
        'mod_ose/declarationreminderdays',
        get_string('declarationreminderdays', 'mod_ose'),
        get_string('declarationreminderdays_desc', 'mod_ose'),
        '14,7,1',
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

    // Exports : un export bloqué par l'arrêt de sa tâche est déclaré échoué après ce délai, et
    // les fichiers d'export, que l'on peut toujours refaire, ne sont pas gardés sans fin.
    $settings->add(new admin_setting_configtext(
        'mod_ose/exporttimeout',
        get_string('exporttimeout', 'mod_ose'),
        get_string('exporttimeout_desc', 'mod_ose'),
        120,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'mod_ose/exportretentiondays',
        get_string('exportretentiondays', 'mod_ose'),
        get_string('exportretentiondays_desc', 'mod_ose'),
        365,
        PARAM_INT
    ));

    // Connecteurs : ce qui sort de Moodle va vers ces deux services, et nulle part ailleurs.
    $settings->add(new admin_setting_heading(
        'mod_ose/connectorsheading',
        get_string('settings:connectors', 'mod_ose'),
        get_string('settings:connectors_desc', 'mod_ose')
    ));
    $settings->add(new admin_setting_configtext(
        'mod_ose/hpurl',
        get_string('settings:hpurl', 'mod_ose'),
        get_string('settings:hpurl_desc', 'mod_ose'),
        '',
        PARAM_URL
    ));
    $settings->add(new admin_setting_configtext(
        'mod_ose/hpuser',
        get_string('settings:hpuser', 'mod_ose'),
        get_string('settings:hpuser_desc', 'mod_ose'),
        '',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'mod_ose/hppassword',
        get_string('settings:hppassword', 'mod_ose'),
        get_string('settings:hppassword_desc', 'mod_ose'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'mod_ose/halurl',
        get_string('settings:halurl', 'mod_ose'),
        get_string('settings:halurl_desc', 'mod_ose'),
        'https://api.archives-ouvertes.fr/search',
        PARAM_URL
    ));
    $settings->add(new admin_setting_configtext(
        'mod_ose/halcollection',
        get_string('settings:halcollection', 'mod_ose'),
        get_string('settings:halcollection_desc', 'mod_ose'),
        '',
        PARAM_ALPHANUMEXT
    ));
    $settings->add(new admin_setting_configtext(
        'mod_ose/haldoctype',
        get_string('settings:haldoctype', 'mod_ose'),
        get_string('settings:haldoctype_desc', 'mod_ose'),
        'ART',
        PARAM_ALPHANUMEXT
    ));
    $settings->add(new admin_setting_configtext(
        'mod_ose/halyearsback',
        get_string('settings:halyearsback', 'mod_ose'),
        get_string('settings:halyearsback_desc', 'mod_ose'),
        2,
        PARAM_INT
    ));
    // Sorties : logo et mentions de l'établissement imprimés sur les PDF (OSE individuel,
    // tableau CNECA, bilan).
    $settings->add(new admin_setting_heading(
        'mod_ose/pdfheading',
        get_string('settings:pdf', 'mod_ose'),
        get_string('settings:pdf_desc', 'mod_ose')
    ));
    $settings->add(new admin_setting_configstoredfile(
        'mod_ose/pdflogo',
        get_string('settings:pdflogo', 'mod_ose'),
        get_string('settings:pdflogo_desc', 'mod_ose'),
        \mod_ose\pdf\base_pdf::LOGO_AREA,
        0,
        ['maxfiles' => 1, 'accepted_types' => ['.png', '.jpg', '.jpeg']]
    ));
    $settings->add(new admin_setting_configtextarea(
        'mod_ose/pdfmentions',
        get_string('settings:pdfmentions', 'mod_ose'),
        get_string('settings:pdfmentions_desc', 'mod_ose'),
        ''
    ));
    // Extrait annuel HTML : le logo y est intégré au fichier, qui peut donc accepter le SVG,
    // que le moteur PDF ne lit pas ; sans logo propre, celui des PDF est repris.
    $settings->add(new admin_setting_configtext(
        'mod_ose/institution',
        get_string('settings:institution', 'mod_ose'),
        get_string('settings:institution_desc', 'mod_ose'),
        '',
        PARAM_TEXT
    ));
    $settings->add(new admin_setting_configstoredfile(
        'mod_ose/extractlogo',
        get_string('settings:extractlogo', 'mod_ose'),
        get_string('settings:extractlogo_desc', 'mod_ose'),
        \mod_ose\local\output\annual_extract::LOGO_AREA,
        0,
        ['maxfiles' => 1, 'maxbytes' => \mod_ose\local\output\annual_extract::LOGO_MAXBYTES,
            'accepted_types' => ['.png', '.jpg', '.jpeg', '.gif', '.webp', '.svg']]
    ));
    // Filigrane du tableau CNECA : le logo de l'école seul, sans le bloc « République française ».
    $settings->add(new admin_setting_configstoredfile(
        'mod_ose/watermarklogo',
        get_string('settings:watermarklogo', 'mod_ose'),
        get_string('settings:watermarklogo_desc', 'mod_ose'),
        \mod_ose\local\output\annual_extract::WATERMARK_AREA,
        0,
        ['maxfiles' => 1, 'maxbytes' => \mod_ose\local\output\annual_extract::LOGO_MAXBYTES,
            'accepted_types' => ['.png', '.jpg', '.jpeg', '.gif', '.webp', '.svg']]
    ));
}
