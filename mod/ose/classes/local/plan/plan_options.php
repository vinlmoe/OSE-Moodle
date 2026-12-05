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

namespace mod_ose\local\plan;

use mod_ose\local\campaign_manager;
use mod_ose\local\journal;

/**
 * Paramètres du prévisionnel amont, fixés par le gestionnaire pour chaque campagne.
 *
 * Rangés en JSON dans ose_campaign.planoptions ; une clé absente prend sa valeur par défaut,
 * celle qui reproduit le circuit d'origine (la direction ne valide que les changements).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_options {
    /** Validation : seules les lignes ajoutées, modifiées ou supprimées par l'enseignant. */
    const VALIDATION_CHANGES = 'changes';
    /** Validation : toutes les lignes, propositions de l'administration comprises. */
    const VALIDATION_ALL = 'all';
    /** Validation : aucune, le prévisionnel soumis est validé d'office. */
    const VALIDATION_NONE = 'none';

    /** Valeurs par défaut. */
    const DEFAULTS = [
        // Consignes affichées en tête du prévisionnel de chaque enseignant.
        'instructions' => '',
        // Date limite de soumission (0 : aucune) et fermeture de la saisie passé cette date.
        'deadline' => 0,
        'lockafterdeadline' => 0,
        // Rubriques ouvertes au prévisionnel ; vide : toutes celles du paramétrage.
        'rubrics' => [],
        // Ce que l'enseignant peut faire : ajouter des lignes, modifier ou supprimer les propositions.
        'canadd' => 1,
        'canedit' => 1,
        'candelete' => 1,
        // Ce que la direction valide.
        'validation' => self::VALIDATION_CHANGES,
        // Préremplissage administratif : lignes annoncées au prévisionnel l'an passé, rubriques reprises.
        'prefillforecast' => 1,
        'prefillrecurring' => 1,
        // eqTD prévu affiché à l'enseignant.
        'showeqtd' => 1,
        // Fin d'année : le prévisionnel validé sert au préremplissage, et signale les lignes non retrouvées.
        'useinprefill' => 1,
        'flagmissing' => 1,
    ];

    /**
     * Paramètres d'une campagne, complétés des valeurs par défaut.
     *
     * @param \stdClass $campaign Campagne.
     * @return array
     */
    public static function get(\stdClass $campaign): array {
        $stored = json_decode((string) ($campaign->planoptions ?? ''), true);
        return self::normalise(is_array($stored) ? $stored : []);
    }

    /**
     * Ne garde que les clés connues, au bon type.
     *
     * @param array $values Valeurs.
     * @return array
     */
    public static function normalise(array $values): array {
        $options = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = $values[$key] ?? $default;
            if (is_array($default)) {
                $value = array_values(array_unique(array_filter(array_map('strval', (array) $value), 'strlen')));
            } else if (is_int($default)) {
                $value = (int) $value;
            } else {
                $value = trim((string) $value);
            }
            $options[$key] = $value;
        }
        if (!in_array($options['validation'], [self::VALIDATION_CHANGES, self::VALIDATION_ALL, self::VALIDATION_NONE], true)) {
            $options['validation'] = self::VALIDATION_CHANGES;
        }
        foreach (array_keys(self::DEFAULTS) as $key) {
            if (is_int(self::DEFAULTS[$key]) && $key !== 'deadline') {
                $options[$key] = $options[$key] ? 1 : 0;
            }
        }
        $options['deadline'] = max(0, $options['deadline']);
        return $options;
    }

    /**
     * Enregistre les paramètres.
     *
     * @param \stdClass $campaign Campagne.
     * @param array $values Valeurs.
     * @return array Paramètres enregistrés.
     */
    public static function save(\stdClass $campaign, array $values): array {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        $options = self::normalise($values);
        $campaign->planoptions = json_encode($options, JSON_UNESCAPED_UNICODE);
        $DB->update_record('ose_campaign', (object) ['id' => $campaign->id, 'planoptions' => $campaign->planoptions,
            'timemodified' => time(), 'usermodified' => $USER->id]);
        journal::add($campaign->oseid, $campaign->id, 'plan_options_saved', 'campaign', $campaign->id, array_diff_key(
            $options,
            ['instructions' => true]
        ));
        return $options;
    }

    /**
     * La rubrique est-elle ouverte au prévisionnel ?
     *
     * @param array $options Paramètres.
     * @param string $rubricid Rubrique.
     * @return bool
     */
    public static function rubric_open(array $options, string $rubricid): bool {
        return !$options['rubrics'] || in_array($rubricid, $options['rubrics'], true);
    }

    /**
     * La date limite est-elle passée et la saisie fermée pour autant ?
     *
     * @param array $options Paramètres.
     * @param int|null $now Instant, maintenant par défaut.
     * @return bool
     */
    public static function locked_by_deadline(array $options, ?int $now = null): bool {
        return $options['lockafterdeadline'] && $options['deadline'] && ($now ?? time()) > $options['deadline'];
    }
}
