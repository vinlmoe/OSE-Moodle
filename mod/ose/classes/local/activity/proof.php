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
 * Preuves versées par l'agent : une zone de fichiers par ligne de déclaration, et pour les missions
 * une description de l'activité.
 *
 * Une ligne de la rubrique des formations attend une preuve de l'agent quand son intitulé
 * relève d'un type de formation « preuve versée par l'agent » et qu'elle n'est pas arrivée
 * d'une attestation déposée (S13).
 *
 * Une ligne de mission attend un justificatif quand la mission du catalogue le demande : la lettre
 * de mission (fichier), une description de l'activité réalisée (texte), ou l'une ou l'autre. Tant
 * qu'il manque, la ligne n'est validée ni d'office ni par le validateur : c'est le justificatif qui
 * fonde les eqTD saisis directement dans cette rubrique.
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

    /** Mission sans justificatif. */
    const MISSION_NONE = '';

    /** Mission justifiée par sa lettre (fichier). */
    const MISSION_LETTER = 'letter';

    /** Mission justifiée par une description de l'activité (texte). */
    const MISSION_ACTIVITY = 'activity';

    /** Mission justifiée par l'une ou l'autre. */
    const MISSION_EITHER = 'either';

    /** Justificatifs possibles d'une mission. */
    const MISSION_MODES = [self::MISSION_NONE, self::MISSION_LETTER, self::MISSION_ACTIVITY, self::MISSION_EITHER];

    /** @var array[] Campagne => libellé de mission en minuscules => justificatif attendu. */
    private static $modes = [];

    /**
     * Oublie les justificatifs lus : à appeler quand le catalogue des missions change.
     */
    public static function reset(): void {
        self::$modes = [];
    }

    /**
     * Justificatif attendu d'une ligne de mission, d'après la mission du catalogue qu'elle nomme.
     *
     * @param \stdClass $line Ligne (campaignid, rubric, data).
     * @return string Un des MISSION_*, MISSION_NONE pour une autre rubrique ou une mission hors catalogue.
     */
    public static function mission_mode(\stdClass $line): string {
        global $DB;

        if ((string) $line->rubric !== line_builder::MISSIONS || empty($line->campaignid)) {
            return self::MISSION_NONE;
        }
        $campaignid = (int) $line->campaignid;
        if (!isset(self::$modes[$campaignid])) {
            self::$modes[$campaignid] = [];
            $missions = $DB->get_records('ose_mission', ['campaignid' => $campaignid], 'id', 'id, label, proofmode');
            foreach ($missions as $mission) {
                if ((string) $mission->proofmode !== self::MISSION_NONE) {
                    self::$modes[$campaignid][\core_text::strtolower(trim($mission->label))] = (string) $mission->proofmode;
                }
            }
        }
        $data = (array) json_decode((string) $line->data, true);
        $label = \core_text::strtolower(trim((string) ($data['mission'] ?? '')));
        return self::$modes[$campaignid][$label] ?? self::MISSION_NONE;
    }

    /**
     * Le justificatif de mission d'une ligne manque-t-il ?
     *
     * @param \stdClass $line Ligne (id, campaignid, rubric, data, proofnote).
     * @param bool[] $withfiles Lignes qui ont un fichier (lines_with_files).
     * @return bool
     */
    public static function mission_missing(\stdClass $line, array $withfiles): bool {
        $mode = self::mission_mode($line);
        if ($mode === self::MISSION_NONE) {
            return false;
        }
        $letter = !empty($withfiles[(int) ($line->id ?? 0)]);
        $activity = trim((string) ($line->proofnote ?? '')) !== '';
        switch ($mode) {
            case self::MISSION_LETTER:
                return !$letter;
            case self::MISSION_ACTIVITY:
                return !$activity;
            default:
                return !$letter && !$activity;
        }
    }

    /**
     * Le justificatif admet-il une lettre (fichier) ? une description de l'activité ?
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $line Ligne.
     * @return bool[] [fichiers, texte]
     */
    public static function accepts(settings $settings, \stdClass $line): array {
        $mode = self::mission_mode($line);
        if ($mode !== self::MISSION_NONE) {
            return [$mode !== self::MISSION_ACTIVITY, $mode !== self::MISSION_LETTER];
        }
        return [self::expected($settings, $line), false];
    }

    /**
     * Références des lignes d'un agent dont le justificatif de mission manque, parmi des lignes
     * de déclaration.
     *
     * @param int $campaignid Campagne.
     * @param int[] $lineids Lignes de déclaration (0 ignoré).
     * @return string[] Ligne => référence.
     */
    public static function missions_missing(int $campaignid, array $lineids): array {
        global $DB;

        $lineids = array_filter(array_map('intval', $lineids));
        if (!$lineids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($lineids, SQL_PARAMS_NAMED);
        $lines = $DB->get_records_select(
            'ose_line',
            "id $insql AND campaignid = :campaignid AND rubric = :rubric",
            $params + ['campaignid' => $campaignid, 'rubric' => line_builder::MISSIONS],
            'id',
            'id, campaignid, rubric, ref, data, proofnote'
        );
        if (!$lines) {
            return [];
        }
        $oseid = (int) $DB->get_field('ose_campaign', 'oseid', ['id' => $campaignid], MUST_EXIST);
        $withfiles = self::lines_with_files((int) \mod_ose\local\campaign_manager::context($oseid)->id);
        $missing = [];
        foreach ($lines as $line) {
            if (self::mission_missing($line, $withfiles)) {
                $missing[(int) $line->id] = (string) $line->ref;
            }
        }
        return $missing;
    }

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
        if (self::mission_mode($line) !== self::MISSION_NONE) {
            return true;
        }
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
        if (self::mission_mode($line) !== self::MISSION_NONE) {
            return self::mission_missing($line, $withfiles);
        }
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
            return \html_writer::span(get_string('proofdeposited', 'mod_ose'), 'badge badge-success');
        }
        if (!self::expected($settings, $line)) {
            return '';
        }
        if (self::missing($settings, $line, $withfiles)) {
            return \html_writer::span(get_string('proofmissing', 'mod_ose'), 'badge badge-warning');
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
        $html = \html_writer::span(get_string('proofgiven', 'mod_ose'), 'badge badge-success') . ' ' . implode(', ', $links);
        $note = trim((string) ($line->proofnote ?? ''));
        if ($note !== '') {
            // La description de l'activité est lue par le validateur avec la ligne qu'elle justifie.
            $html .= \html_writer::div(get_string('proofnoteshort', 'mod_ose', s(shorten_text($note, 300))), 'small');
        }
        return $html;
    }
}
