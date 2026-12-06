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

    /**
     * Cache de la requête : campagne => libellé normalisé => justificatif attendu. Un cache de
     * requête Moodle, et non une propriété statique, pour qu'il ne survive ni d'un test à l'autre ni
     * d'une tâche longue à la suivante.
     *
     * @return \cache
     */
    private static function cache(): \cache {
        return \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_ose', 'proofmodes');
    }

    /**
     * Oublie les justificatifs lus : à appeler quand le catalogue des missions change.
     */
    public static function reset(): void {
        self::cache()->purge();
    }

    /**
     * Libellé de mission normalisé : sans casse, sans accents, espaces réduits. C'est par lui qu'une
     * ligne est rapprochée du catalogue.
     *
     * @param string $label Libellé.
     * @return string
     */
    public static function normalise(string $label): string {
        $label = \core_text::specialtoascii(trim($label));
        return \core_text::strtolower((string) preg_replace('/\s+/u', ' ', $label));
    }

    /**
     * Justificatifs exigés par le catalogue d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return string[] Libellé normalisé => justificatif attendu.
     */
    public static function modes(int $campaignid): array {
        global $DB;

        $cache = self::cache();
        $modes = $cache->get($campaignid);
        if ($modes === false) {
            $modes = [];
            $missions = $DB->get_records('ose_mission', ['campaignid' => $campaignid], 'id', 'id, label, proofmode');
            foreach ($missions as $mission) {
                if ((string) $mission->proofmode !== self::MISSION_NONE) {
                    $modes[self::normalise((string) $mission->label)] = (string) $mission->proofmode;
                }
            }
            $cache->set($campaignid, $modes);
        }
        return $modes;
    }

    /**
     * Justificatif attendu d'une ligne de mission, d'après la mission du catalogue qu'elle nomme.
     *
     * @param \stdClass $line Ligne (campaignid, rubric, data).
     * @return string Un des MISSION_*, MISSION_NONE pour une autre rubrique ou une mission hors catalogue.
     */
    public static function mission_mode(\stdClass $line): string {
        if ((string) $line->rubric !== line_builder::MISSIONS || empty($line->campaignid)) {
            return self::MISSION_NONE;
        }
        $data = (array) json_decode((string) $line->data, true);
        return self::modes((int) $line->campaignid)[self::normalise((string) ($data['mission'] ?? ''))] ?? self::MISSION_NONE;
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
     * Références des lignes dont le justificatif de mission manque, parmi des lignes de déclaration.
     *
     * @param int $campaignid Campagne.
     * @param int[] $lineids Lignes de déclaration (0 ignoré).
     * @param bool[]|null $withfiles Lignes qui ont un fichier, déjà lues (nul : lues ici).
     * @return string[] Ligne => référence.
     */
    public static function missions_missing(int $campaignid, array $lineids, ?array $withfiles = null): array {
        global $DB;

        $lineids = array_filter(array_map('intval', $lineids));
        if (!$lineids || !self::modes($campaignid)) {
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
        $withfiles = $withfiles ?? self::campaign_files($campaignid);
        $missing = [];
        foreach ($lines as $line) {
            if (self::mission_missing($line, $withfiles)) {
                $missing[(int) $line->id] = (string) $line->ref;
            }
        }
        return $missing;
    }

    /**
     * Lignes de mission d'un agent dont le justificatif manque : ce qu'il lui reste à verser pour que
     * ses missions puissent être validées.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return string[] Ligne => référence.
     */
    public static function agent_missions_missing(int $campaignid, int $agentid): array {
        global $DB;

        if (!self::modes($campaignid)) {
            return [];
        }
        $ids = $DB->get_fieldset_select(
            'ose_line',
            'id',
            'campaignid = :campaignid AND agentid = :agentid AND rubric = :rubric',
            ['campaignid' => $campaignid, 'agentid' => $agentid, 'rubric' => line_builder::MISSIONS]
        );
        return self::missions_missing($campaignid, $ids);
    }

    /**
     * Références des lignes initiales de mission dont le justificatif manque : une déclaration
     * traitée sur la base de l'initiale n'en a aucun, sauf s'il a été versé sur sa ligne de travail.
     *
     * @param int $campaignid Campagne.
     * @param int[] $initialids Lignes initiales (0 ignoré).
     * @param bool[]|null $withfiles Lignes qui ont un fichier, déjà lues (nul : lues ici).
     * @return string[] Ligne initiale => référence.
     */
    public static function initial_missions_missing(int $campaignid, array $initialids, ?array $withfiles = null): array {
        global $DB;

        $initialids = array_filter(array_map('intval', $initialids));
        if (!$initialids || !self::modes($campaignid)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($initialids, SQL_PARAMS_NAMED);
        $initials = $DB->get_records_select(
            'ose_line_initial',
            "id $insql AND campaignid = :campaignid AND rubric = :rubric",
            $params + ['campaignid' => $campaignid, 'rubric' => line_builder::MISSIONS],
            'id',
            'id, campaignid, rubric, ref, data'
        );
        if (!$initials) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($initials), SQL_PARAMS_NAMED);
        $working = [];
        foreach (
            $DB->get_records_select(
                'ose_line',
                "initialid $insql AND campaignid = :campaignid",
                $params + ['campaignid' => $campaignid],
                'id',
                'id, initialid, proofnote'
            ) as $line
        ) {
            $working[(int) $line->initialid] = $line;
        }
        $withfiles = $withfiles ?? self::campaign_files($campaignid);
        $missing = [];
        foreach ($initials as $initial) {
            $probe = clone $initial;
            $probe->id = isset($working[(int) $initial->id]) ? (int) $working[(int) $initial->id]->id : 0;
            $probe->proofnote = isset($working[(int) $initial->id]) ? $working[(int) $initial->id]->proofnote : '';
            if (self::mission_missing($probe, $withfiles)) {
                $missing[(int) $initial->id] = (string) $initial->ref;
            }
        }
        return $missing;
    }

    /**
     * Lignes d'une campagne qui portent un fichier de preuve.
     *
     * @param int $campaignid Campagne.
     * @return bool[] Ligne => vrai.
     */
    public static function campaign_files(int $campaignid): array {
        global $DB;
        $oseid = (int) $DB->get_field('ose_campaign', 'oseid', ['id' => $campaignid], MUST_EXIST);
        return self::lines_with_files((int) \mod_ose\local\campaign_manager::context($oseid)->id);
    }

    /**
     * La preuve d'une ligne est-elle figée ? Sur une campagne clôturée, toujours ; le justificatif
     * d'une mission, dès que sa ligne ou son agent est validé : il fonde des eqTD déjà retenus.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne.
     * @return bool
     */
    public static function frozen(\stdClass $campaign, \stdClass $line): bool {
        global $DB;

        if ($campaign->state === \mod_ose\local\campaign_manager::STATE_CLOTUREE) {
            return true;
        }
        if (self::mission_mode($line) === self::MISSION_NONE) {
            return false;
        }
        $agentstate = $DB->get_field('ose_verif_agent', 'state', ['campaignid' => $campaign->id, 'agentid' => $line->agentid]);
        if ($agentstate === \mod_ose\local\verification\vocabulary::AGENT_VALIDATED) {
            return true;
        }
        return $DB->record_exists('ose_verif_line', ['campaignid' => $campaign->id, 'lineid' => $line->id, 'replacedby' => 0,
            'status' => \mod_ose\local\verification\vocabulary::STATUS_VALIDATED]);
    }

    /**
     * Empreinte de la preuve d'une ligne : fichiers et description. Le formulaire la transmet ; un
     * enregistrement sur une empreinte périmée est refusé, pour ne pas effacer ce qu'un autre a versé.
     *
     * @param int $contextid Contexte du module.
     * @param \stdClass $line Ligne (id, proofnote).
     * @return string
     */
    public static function stamp(int $contextid, \stdClass $line): string {
        $parts = [trim((string) ($line->proofnote ?? ''))];
        foreach (self::files($contextid, (int) $line->id) as $file) {
            $parts[] = $file->get_filename() . ':' . $file->get_contenthash();
        }
        return sha1(implode("\x1f", $parts));
    }

    /**
     * Enregistre la preuve d'une ligne : fichiers et, pour une mission qui l'admet, description de
     * l'activité. Refusé sur une preuve figée ou périmée ; tracé dans l'historique de la ligne
     * (avant / après), au journal et par un événement ; la validation d'office est rejouée.
     *
     * @param \context_module $context Contexte du module.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param int $lineid Ligne.
     * @param int|null $draftid Brouillon des fichiers, nul si la preuve n'admet pas de fichier.
     * @param string|null $note Description de l'activité, nulle si la preuve n'en admet pas.
     * @param string $stamp Empreinte lue à l'affichage.
     * @param int $userid Auteur.
     */
    public static function save(
        \context_module $context,
        \stdClass $campaign,
        \stdClass $agent,
        int $lineid,
        ?int $draftid,
        ?string $note,
        string $stamp,
        int $userid
    ): void {
        $mission = false;
        \mod_ose\local\declaration\declaration_manager::locked((int) $agent->id, function () use (
            $context,
            $campaign,
            $agent,
            $lineid,
            $draftid,
            $note,
            $stamp,
            $userid,
            &$mission
        ): void {
            global $DB;

            $line = $DB->get_record(
                'ose_line',
                ['id' => $lineid, 'campaignid' => $campaign->id, 'agentid' => $agent->id],
                '*',
                MUST_EXIST
            );
            $campaign = $DB->get_record('ose_campaign', ['id' => $campaign->id], '*', MUST_EXIST);
            if (self::frozen($campaign, $line)) {
                throw new \moodle_exception('error:prooffrozen', 'mod_ose');
            }
            if (!hash_equals(self::stamp((int) $context->id, $line), $stamp)) {
                throw new \moodle_exception('error:proofstale', 'mod_ose');
            }
            $mission = self::mission_mode($line) !== self::MISSION_NONE;
            $before = self::snapshot((int) $context->id, $line);
            $transaction = $DB->start_delegated_transaction();
            if ($draftid !== null) {
                file_save_draft_area_files($draftid, $context->id, 'mod_ose', self::AREA, $line->id, self::options());
            }
            if ($note !== null) {
                $line->proofnote = trim($note);
                $DB->set_field('ose_line', 'proofnote', $line->proofnote, ['id' => $line->id]);
            }
            $after = self::snapshot((int) $context->id, $line);
            if ($before !== $after) {
                $now = time();
                $DB->insert_record('ose_line_history', (object) ['campaignid' => $line->campaignid,
                    'agentid' => $line->agentid, 'lineid' => $line->id, 'ref' => $line->ref, 'action' => 'proof',
                    'olddata' => $before, 'newdata' => $after, 'oldeqtd' => $line->eqtd, 'neweqtd' => $line->eqtd,
                    'userid' => $userid, 'timecreated' => $now]);
                \mod_ose\local\journal::add(
                    (int) $campaign->oseid,
                    (int) $campaign->id,
                    'proof_saved',
                    'line',
                    (int) $line->id,
                    ['ref' => $line->ref]
                );
            }
            $transaction->allow_commit();
            if ($before !== $after) {
                $declaration = \mod_ose\local\declaration\declaration_manager::get((int) $campaign->id, (int) $agent->id);
                if ($declaration) {
                    \mod_ose\local\declaration\declaration_manager::trigger(
                        \mod_ose\event\line_proof_saved::class,
                        $campaign,
                        $agent,
                        $declaration,
                        ['ref' => $line->ref]
                    );
                }
            }
        });
        if ($mission && \mod_ose\local\verification\verification_manager::writable($campaign)) {
            // Le justificatif lève, ou rétablit, le blocage de la validation d'office de la ligne.
            \mod_ose\local\verification\verification_manager::refresh_agent((int) $campaign->id, (int) $agent->id);
        }
    }

    /**
     * Options de la zone de fichiers des preuves.
     *
     * @return array
     */
    public static function options(): array {
        return ['subdirs' => 0, 'maxfiles' => self::MAXFILES, 'accepted_types' => ['.pdf', '.jpg', '.jpeg', '.png'],
            'maxbytes' => 0];
    }

    /**
     * État de la preuve d'une ligne pour l'historique : description et noms des fichiers.
     *
     * @param int $contextid Contexte du module.
     * @param \stdClass $line Ligne.
     * @return string JSON.
     */
    private static function snapshot(int $contextid, \stdClass $line): string {
        $files = array_values(array_map(static function (\stored_file $file): string {
            return $file->get_filename();
        }, self::files($contextid, (int) $line->id)));
        return json_encode(
            ['proofnote' => trim((string) ($line->proofnote ?? '')), 'files' => $files],
            JSON_UNESCAPED_UNICODE
        );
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
     * @param bool $detail Montrer fichiers et description (lecteur autorisé par can_view) ; sinon l'état seul.
     * @return string HTML, vide si la ligne n'attend pas de preuve.
     */
    public static function html(
        \context $context,
        settings $settings,
        \stdClass $line,
        array $withfiles,
        bool $detail = true
    ): string {
        if (self::deposited($line)) {
            return \html_writer::span(get_string('proofdeposited', 'mod_ose'), 'badge badge-success');
        }
        if (!self::expected($settings, $line)) {
            return '';
        }
        if (self::missing($settings, $line, $withfiles)) {
            return \html_writer::span(get_string('proofmissing', 'mod_ose'), 'badge badge-warning');
        }
        if (!$detail) {
            // Un responsable de département sait que la preuve est versée, sans en lire le contenu.
            return \html_writer::span(get_string('proofgiven', 'mod_ose'), 'badge badge-success');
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
