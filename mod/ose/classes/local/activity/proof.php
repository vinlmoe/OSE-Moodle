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

namespace mod_ose\local\activity;

use mod_ose\local\prefill\line_builder;
use mod_ose\local\prefill\settings;

/**
 * Preuves de formation versées par l'agent : une zone de fichiers par ligne de déclaration.
 *
 * Une ligne de la rubrique des formations attend une preuve de l'agent quand son intitulé
 * relève d'un type de formation « preuve versée par l'agent » et qu'elle n'est pas arrivée
 * d'une attestation déposée (S13).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proof {
    /** Zone de fichiers des preuves ; l'élément est la ligne de déclaration. */
    const AREA = 'proof';

    /** Nombre de fichiers admis par ligne. */
    const MAXFILES = 5;

    /**
     * Rubrique des formations suivies.
     *
     * @param settings $settings Paramétrage.
     * @return string
     */
    public static function rubric(settings $settings): string {
        return $settings->text('rubrique_formations') ?: 'formations';
    }

    /**
     * Type de formation d'une ligne de la rubrique des formations.
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $line Ligne de ose_line.
     * @return array|null Nul pour une ligne d'une autre rubrique ou sans type reconnu.
     */
    public static function type(settings $settings, \stdClass $line): ?array {
        if ((string) $line->rubric !== self::rubric($settings)) {
            return null;
        }
        $data = (array) json_decode((string) $line->data, true);
        $title = (string) ($data[$settings->text('champ_formation') ?: 'formation'] ?? '');
        return training::match($settings->content, $title);
    }

    /**
     * La ligne attend-elle une preuve de l'agent ?
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $line Ligne.
     * @return bool
     */
    public static function expected(settings $settings, \stdClass $line): bool {
        $type = self::type($settings, $line);
        return $type !== null && $type['proof'] === training::PROOF_AGENT && !self::deposited($line);
    }

    /**
     * La preuve a-t-elle été versée par un déposant (ligne issue d'une attestation S13) ?
     *
     * @param \stdClass $line Ligne.
     * @return bool
     */
    public static function deposited(\stdClass $line): bool {
        return in_array(line_builder::FLAG_PROOF, explode(',', (string) $line->flags), true);
    }

    /**
     * Lignes d'une activité qui portent au moins un fichier de preuve.
     *
     * @param int $contextid Contexte du module.
     * @return bool[] Ligne => vrai.
     */
    public static function lines_with_files(int $contextid): array {
        global $DB;
        $sql = "SELECT DISTINCT itemid
                  FROM {files}
                 WHERE contextid = :contextid AND component = 'mod_ose' AND filearea = :area AND filename <> '.'";
        $ids = $DB->get_fieldset_sql($sql, ['contextid' => $contextid, 'area' => self::AREA]);
        return array_fill_keys(array_map('intval', $ids), true);
    }

    /**
     * Fichiers de preuve d'une ligne.
     *
     * @param int $contextid Contexte du module.
     * @param int $lineid Ligne.
     * @return \stored_file[]
     */
    public static function files(int $contextid, int $lineid): array {
        return get_file_storage()->get_area_files($contextid, 'mod_ose', self::AREA, $lineid, 'filename', false);
    }

    /**
     * Preuve attendue et absente ?
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $line Ligne.
     * @param bool[] $withfiles Lignes qui ont un fichier (lines_with_files).
     * @return bool
     */
    public static function missing(settings $settings, \stdClass $line, array $withfiles): bool {
        return self::expected($settings, $line) && empty($withfiles[(int) $line->id]);
    }

    /**
     * Qui peut verser ou retirer une preuve : l'agent lui-même, ou le gestionnaire de campagne.
     *
     * @param \context $context Contexte du module.
     * @param \stdClass $agent Agent.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_manage(\context $context, \stdClass $agent, int $userid): bool {
        return ((int) $agent->userid && (int) $agent->userid === $userid)
            || has_capability('mod/ose:managecampaign', $context, $userid);
    }

    /**
     * Qui peut lire une preuve : qui peut la verser, le validateur, la direction.
     *
     * @param \context $context Contexte du module.
     * @param \stdClass $agent Agent.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_view(\context $context, \stdClass $agent, int $userid): bool {
        return self::can_manage($context, $agent, $userid)
            || has_any_capability(['mod/ose:verify', 'mod/ose:viewall'], $context, $userid);
    }

    /**
     * Badge et liens de la preuve d'une ligne, pour la file du validateur et le détail d'une ligne.
     *
     * @param \context $context Contexte du module.
     * @param settings $settings Paramétrage.
     * @param \stdClass $line Ligne (avec flags, data, rubric).
     * @param bool[] $withfiles Lignes qui ont un fichier.
     * @return string HTML, vide si la ligne n'attend pas de preuve.
     */
    public static function html(\context $context, settings $settings, \stdClass $line, array $withfiles): string {
        if (self::deposited($line)) {
            return self::badge('proofdeposited', 'badge-success');
        }
        if (!self::expected($settings, $line)) {
            return '';
        }
        if (empty($withfiles[(int) $line->id])) {
            return self::badge('proofmissing', 'badge-warning');
        }
        $links = [];
        foreach (self::files($context->id, (int) $line->id) as $file) {
            $url = \moodle_url::make_pluginfile_url(
                $context->id,
                'mod_ose',
                self::AREA,
                (int) $line->id,
                '/',
                $file->get_filename(),
                true
            );
            $links[] = \html_writer::link($url, s($file->get_filename()));
        }
        return self::badge('proofgiven', 'badge-success') . ' ' . implode(', ', $links);
    }

    /**
     * Badge d'état de la preuve, par le gabarit commun des badges.
     *
     * @param string $identifier Chaîne du libellé.
     * @param string $class Classe Bootstrap du badge.
     * @return string HTML.
     */
    private static function badge(string $identifier, string $class): string {
        global $OUTPUT;

        return $OUTPUT->render_from_template('mod_ose/status_badge', ['label' => get_string($identifier, 'mod_ose'),
            'class' => $class]);
    }
}
