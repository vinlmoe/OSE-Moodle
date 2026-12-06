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

namespace mod_ose\local\verification;

use mod_ose\local\calc\decimal;
use mod_ose\local\campaign_manager;
use mod_ose\local\journal;

/**
 * Conservation des preuves d'un arbitrage : sceau, pièces justificatives, dossier.
 *
 * Un arbitrage sort du barème : il doit pouvoir être justifié des années plus tard, devant l'agent,
 * la CNECA ou un contrôle. Trois garanties :
 *
 * - le sceau : à l'enregistrement, une empreinte SHA-256 du contenu de l'arbitrage (valeurs, motif,
 *   aides figées) est chaînée à celle de l'arbitrage précédent de la campagne. Modifier, supprimer
 *   ou insérer un arbitrage après coup rompt la chaîne, et la page du dossier le dit ;
 * - les pièces : ajoutées à l'arbitrage, jamais modifiées ni retirées (aucune interface ne le
 *   permet), chacune avec l'empreinte de son contenu, chaînée au sceau et à la pièce précédente ;
 * - le dossier : une archive autonome (récapitulatif, manifeste des empreintes, pièces) qui se
 *   conserve hors de Moodle et se vérifie sans lui.
 *
 * Le sceau ne porte ni identifiant de base ni auteur : il survit à une sauvegarde restaurée
 * ailleurs et à l'effacement des données personnelles du validateur ; l'auteur reste attesté par
 * le journal et par les événements Moodle.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class arbitration_evidence {
    /** Zone de fichiers des pièces ; l'élément est l'arbitrage. */
    const AREA = 'arbitration';

    /** Nombre de fichiers par envoi. */
    const MAXFILES = 10;

    /** État d'intégrité : intact. */
    const INTACT = 'intact';

    /** État d'intégrité : altéré (contenu ou chaîne). */
    const ALTERED = 'altered';

    /** État d'intégrité : fichier introuvable. */
    const MISSING = 'missing';

    /** État d'intégrité : arbitrage antérieur au scellement (0.18.0). */
    const UNSEALED = 'unsealed';

    /**
     * Verrou de la chaîne des sceaux d'une campagne : deux arbitrages enregistrés en même temps ne
     * se chaînent pas au même prédécesseur. À rendre après la validation de la transaction.
     *
     * @param int $campaignid Campagne.
     * @return \core\lock\lock
     */
    public static function lock(int $campaignid): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_arbitration')->get_lock('ose_arbseal_' . $campaignid, 10);
        if (!$lock) {
            throw new \moodle_exception('error:arbitrationlocked', 'mod_ose');
        }
        return $lock;
    }

    /** @var bool[] Campagnes dont ce processus tient déjà le verrou des sceaux. */
    private static $held = [];

    /**
     * Exécute une action sous le verrou de la chaîne des sceaux, réentrant : un lot qui annule puis
     * enregistre dans une seule transaction garde le verrou jusqu'à sa validation.
     *
     * @param int $campaignid Campagne.
     * @param callable $action Action.
     * @return mixed Ce que rend l'action.
     */
    public static function locked(int $campaignid, callable $action) {
        if (isset(self::$held[$campaignid])) {
            return $action();
        }
        $lock = self::lock($campaignid);
        self::$held[$campaignid] = true;
        try {
            return $action();
        } finally {
            unset(self::$held[$campaignid]);
            $lock->release();
        }
    }

    /**
     * Contenu scellé d'un arbitrage, sous une forme stable : clés triées. Depuis la version 2 du
     * sceau, l'agent, l'auteur et les lignes visées en font partie : un arbitrage déplacé sur un autre
     * agent ou attribué à un autre auteur est vu altéré. Une restauration, qui change ces identifiants,
     * rescelle la chaîne (reseal_campaign()).
     *
     * @param \stdClass $arbitration Arbitrage, tel qu'enregistré.
     * @return string JSON.
     */
    public static function canonical(\stdClass $arbitration): string {
        $eqtd = $arbitration->eqtd !== null && $arbitration->eqtd !== '' ? decimal::of((string) $arbitration->eqtd) : null;
        $content = [
            'type' => (string) $arbitration->type,
            'ref' => (string) $arbitration->ref,
            'rubric' => (string) $arbitration->rubric,
            'data' => $arbitration->data !== null ? json_decode((string) $arbitration->data, true) : null,
            'eqtd' => $eqtd ? $eqtd->stored() : null,
            'circuit' => (string) $arbitration->circuit,
            'reason' => (string) $arbitration->reason,
            'model' => (int) $arbitration->model,
            'timecreated' => (int) $arbitration->timecreated,
            'aids' => $arbitration->aids !== null ? json_decode((string) $arbitration->aids, true) : null,
        ];
        if ((int) ($arbitration->sealversion ?? 1) >= 2) {
            $verifids = array_map('intval', (array) json_decode((string) $arbitration->verifids, true));
            sort($verifids);
            $content += ['agentid' => (int) $arbitration->agentid, 'userid' => (int) $arbitration->userid,
                'verifids' => $verifids];
        }
        return json_encode(self::sorted($content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Sceau d'un arbitrage.
     *
     * @param string $previous Sceau de l'arbitrage précédent de la campagne ; vide pour le premier.
     * @param \stdClass $arbitration Arbitrage.
     * @return string Empreinte hexadécimale.
     */
    public static function compute_seal(string $previous, \stdClass $arbitration): string {
        return hash('sha256', $previous . "\n" . self::canonical($arbitration));
    }

    /**
     * Sceau de l'annulation d'un arbitrage, chaîné à son sceau : l'auteur, la date et le motif de
     * l'annulation ne se réécrivent pas sans que la vérification le voie.
     *
     * @param \stdClass $arbitration Arbitrage annulé.
     * @return string Empreinte hexadécimale.
     */
    public static function compute_revoke_seal(\stdClass $arbitration): string {
        $content = ['revokedby' => (int) $arbitration->revokedby, 'timerevoked' => (int) $arbitration->timerevoked,
            'revokereason' => (string) $arbitration->revokereason];
        return hash('sha256', (string) $arbitration->seal . "\n"
            . json_encode(self::sorted($content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Scelle l'annulation d'un arbitrage. À appeler dans la transaction de l'annulation.
     *
     * @param int $arbitrationid Arbitrage.
     */
    public static function seal_revocation(int $arbitrationid): void {
        global $DB;

        $arbitration = $DB->get_record('ose_arbitration', ['id' => $arbitrationid], '*', MUST_EXIST);
        if ((string) $arbitration->seal !== '') {
            $DB->set_field('ose_arbitration', 'revokeseal', self::compute_revoke_seal($arbitration), ['id' => $arbitrationid]);
        }
    }

    /**
     * État de l'annulation d'un arbitrage scellé : intacte, ou altérée (sceau d'annulation absent sur
     * un arbitrage annulé en version 2, présent sur un arbitrage en vigueur, ou qui ne correspond pas).
     *
     * @param \stdClass $arbitration Arbitrage.
     * @return bool
     */
    private static function revocation_intact(\stdClass $arbitration): bool {
        $revokeseal = (string) ($arbitration->revokeseal ?? '');
        if (!(int) $arbitration->revoked) {
            return $revokeseal === '';
        }
        if ($revokeseal === '') {
            // Annulation antérieure au sceau des annulations (0.22.0).
            return (int) ($arbitration->sealversion ?? 1) < 2;
        }
        return hash_equals($revokeseal, self::compute_revoke_seal($arbitration));
    }

    /**
     * Rescelle la chaîne d'une campagne après une restauration : les identifiants d'agent, d'auteur et
     * de lignes y ont changé. Les arbitrages non scellés (antérieurs à la 0.18.0) le restent.
     *
     * @param int $campaignid Campagne.
     * @return int Arbitrages rescellés.
     */
    public static function reseal_campaign(int $campaignid): int {
        global $DB;

        $count = 0;
        $previous = '';
        $records = $DB->get_records('ose_arbitration', ['campaignid' => $campaignid], 'id');
        foreach ($records as $arbitration) {
            if ((string) $arbitration->seal === '') {
                continue;
            }
            $arbitration->seal = self::compute_seal($previous, $arbitration);
            $update = (object) ['id' => $arbitration->id, 'seal' => $arbitration->seal];
            if ((int) $arbitration->revoked && ((string) $arbitration->revokeseal !== '' || (int) $arbitration->sealversion >= 2)) {
                $update->revokeseal = self::compute_revoke_seal($arbitration);
            }
            $DB->update_record('ose_arbitration', $update);
            // Les pièces sont chaînées au sceau de leur arbitrage : leur chaîne suit.
            $chain = '';
            foreach (self::pieces((int) $arbitration->id) as $piece) {
                $chain = self::compute_chain($arbitration->seal, $chain, $piece);
                $DB->set_field('ose_arbitration_piece', 'chain', $chain, ['id' => $piece->id]);
            }
            $previous = $arbitration->seal;
            $count++;
        }
        return $count;
    }

    /**
     * Sceau précédent dans la chaîne de la campagne.
     *
     * @param int $campaignid Campagne.
     * @param int $arbitrationid Arbitrage.
     * @return string Vide s'il n'y en a pas.
     */
    public static function previous_seal(int $campaignid, int $arbitrationid): string {
        global $DB;

        $records = $DB->get_records_select(
            'ose_arbitration',
            "campaignid = :campaignid AND id < :id AND seal <> ''",
            ['campaignid' => $campaignid, 'id' => $arbitrationid],
            'id DESC',
            'id, seal',
            0,
            1
        );
        return $records ? (string) reset($records)->seal : '';
    }

    /**
     * Scelle un arbitrage qui vient d'être enregistré. À appeler sous lock(), dans la transaction.
     *
     * @param int $arbitrationid Arbitrage.
     * @return string Sceau.
     */
    public static function seal(int $arbitrationid): string {
        global $DB;

        $arbitration = $DB->get_record('ose_arbitration', ['id' => $arbitrationid], '*', MUST_EXIST);
        $seal = self::compute_seal(self::previous_seal((int) $arbitration->campaignid, $arbitrationid), $arbitration);
        $DB->set_field('ose_arbitration', 'seal', $seal, ['id' => $arbitrationid]);
        return $seal;
    }

    /**
     * Intégrité d'un arbitrage : son contenu et sa place dans la chaîne.
     *
     * @param \stdClass $arbitration Arbitrage.
     * @return string INTACT, ALTERED ou UNSEALED.
     */
    public static function check(\stdClass $arbitration): string {
        if ((string) $arbitration->seal === '') {
            return self::UNSEALED;
        }
        $previous = self::previous_seal((int) $arbitration->campaignid, (int) $arbitration->id);
        return hash_equals((string) $arbitration->seal, self::compute_seal($previous, $arbitration))
            && self::revocation_intact($arbitration) ? self::INTACT : self::ALTERED;
    }

    /**
     * Intégrité de toute la chaîne d'une campagne, arbitrage par arbitrage.
     *
     * @param int $campaignid Campagne.
     * @return string[] Arbitrage => état.
     */
    public static function check_campaign(int $campaignid): array {
        global $DB;

        $states = [];
        $previous = '';
        $records = $DB->get_recordset('ose_arbitration', ['campaignid' => $campaignid], 'id');
        foreach ($records as $arbitration) {
            if ((string) $arbitration->seal === '') {
                $states[(int) $arbitration->id] = self::UNSEALED;
                continue;
            }
            $states[(int) $arbitration->id] = hash_equals((string) $arbitration->seal, self::compute_seal(
                $previous,
                $arbitration
            )) && self::revocation_intact($arbitration) ? self::INTACT : self::ALTERED;
            // La chaîne se poursuit sur le sceau enregistré : un arbitrage réécrit avec un sceau
            // recalculé rompt la chaîne au suivant.
            $previous = (string) $arbitration->seal;
        }
        $records->close();
        return $states;
    }

    /**
     * Ajoute des pièces à un arbitrage, depuis une zone de brouillon. Rien n'est remplacé : un
     * fichier du même nom est renommé.
     *
     * @param \context $context Contexte du module.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $arbitration Arbitrage.
     * @param int $draftitemid Zone de brouillon de l'utilisateur.
     * @param string $description Ce que prouvent les pièces.
     * @param int $userid Auteur de l'ajout.
     * @return int Nombre de pièces ajoutées.
     */
    public static function attach(
        \context $context,
        \stdClass $campaign,
        \stdClass $arbitration,
        int $draftitemid,
        string $description,
        int $userid
    ): int {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        if ((int) $arbitration->campaignid !== (int) $campaign->id) {
            throw new \moodle_exception('error:arbitrationunknown', 'mod_ose');
        }
        $storage = get_file_storage();
        $drafts = $storage->get_area_files(
            \context_user::instance($userid)->id,
            'user',
            'draft',
            $draftitemid,
            'id',
            false
        );
        if (!$drafts) {
            return 0;
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_arbitration')
            ->get_lock('ose_arbpiece_' . (int) $arbitration->id, 10);
        if (!$lock) {
            throw new \moodle_exception('error:arbitrationlocked', 'mod_ose');
        }
        $created = [];
        try {
            $transaction = $DB->start_delegated_transaction();
            $chain = self::last_chain((int) $arbitration->id);
            $now = time();
            foreach (array_slice($drafts, 0, self::MAXFILES) as $draft) {
                $filename = self::free_name($context, (int) $arbitration->id, $draft->get_filename());
                $file = $storage->create_file_from_storedfile([
                    'contextid' => $context->id,
                    'component' => 'mod_ose',
                    'filearea' => self::AREA,
                    'itemid' => (int) $arbitration->id,
                    'filepath' => '/',
                    'filename' => $filename,
                    'userid' => $userid,
                ], $draft);
                $created[] = $file;
                $piece = (object) [
                    'campaignid' => (int) $campaign->id,
                    'arbitrationid' => (int) $arbitration->id,
                    'agentid' => (int) $arbitration->agentid,
                    'filename' => $filename,
                    'filesize' => (int) $file->get_filesize(),
                    'mimetype' => \core_text::substr((string) $file->get_mimetype(), 0, 100),
                    'description' => trim($description),
                    'sha256' => self::file_hash($file),
                    'chain' => '',
                    'userid' => $userid,
                    'timecreated' => $now,
                ];
                $piece->chain = self::compute_chain((string) $arbitration->seal, $chain, $piece);
                $chain = $piece->chain;
                $piece->id = $DB->insert_record('ose_arbitration_piece', $piece);
            }
            $transaction->allow_commit();
        } catch (\Throwable $error) {
            // Rien d'enregistré : les fichiers copiés disparaissent avec la transaction, aucun ne
            // reste sans son empreinte.
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($error);
            }
            throw $error;
        } finally {
            $lock->release();
        }
        journal::add($campaign->oseid, $campaign->id, 'verif_arbitration_evidence', 'arbitration', (int) $arbitration->id, [
            'pieces' => count($created), 'agentid' => (int) $arbitration->agentid,
        ]);
        verification_manager::trigger(
            '\mod_ose\event\arbitration_evidence_added',
            $campaign,
            (int) $arbitration->agentid,
            (int) $arbitration->id,
            ['pieces' => count($created)]
        );
        return count($created);
    }

    /**
     * Pièces d'un arbitrage, dans l'ordre d'ajout.
     *
     * @param int $arbitrationid Arbitrage.
     * @return \stdClass[]
     */
    public static function pieces(int $arbitrationid): array {
        global $DB;

        return $DB->get_records('ose_arbitration_piece', ['arbitrationid' => $arbitrationid], 'id');
    }

    /**
     * Intégrité de chaque pièce d'un arbitrage : fichier présent, contenu inchangé, chaîne suivie.
     *
     * @param \context $context Contexte du module.
     * @param \stdClass $arbitration Arbitrage.
     * @param \stdClass[] $pieces Pièces (pieces()).
     * @return string[] Pièce => INTACT, ALTERED ou MISSING.
     */
    public static function check_pieces(\context $context, \stdClass $arbitration, array $pieces): array {
        $states = [];
        $chain = '';
        foreach ($pieces as $piece) {
            $file = self::file($context, $piece);
            if (!$file) {
                $states[(int) $piece->id] = self::MISSING;
            } else if (
                !hash_equals((string) $piece->sha256, self::file_hash($file))
                    || !hash_equals((string) $piece->chain, self::compute_chain((string) $arbitration->seal, $chain, $piece))
            ) {
                $states[(int) $piece->id] = self::ALTERED;
            } else {
                $states[(int) $piece->id] = self::INTACT;
            }
            $chain = (string) $piece->chain;
        }
        return $states;
    }

    /**
     * Fichier d'une pièce.
     *
     * @param \context $context Contexte du module.
     * @param \stdClass $piece Pièce.
     * @return \stored_file|null
     */
    public static function file(\context $context, \stdClass $piece): ?\stored_file {
        $file = get_file_storage()->get_file(
            $context->id,
            'mod_ose',
            self::AREA,
            (int) $piece->arbitrationid,
            '/',
            (string) $piece->filename
        );
        return $file ?: null;
    }

    /**
     * Prépare le dossier de preuve d'un arbitrage : récapitulatif HTML, manifeste des empreintes et
     * pièces, dans une archive zip.
     *
     * @param \context $context Contexte du module.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $arbitration Arbitrage.
     * @param string $summary Récapitulatif HTML complet.
     * @return string Chemin de l'archive temporaire.
     */
    public static function dossier(\context $context, \stdClass $campaign, \stdClass $arbitration, string $summary): string {
        $pieces = self::pieces((int) $arbitration->id);
        $states = self::check_pieces($context, $arbitration, $pieces);
        $manifest = [
            'campaign' => (string) $campaign->label,
            'ref' => (string) $arbitration->ref,
            'state' => self::check($arbitration),
            'seal' => (string) $arbitration->seal,
            'previousseal' => self::previous_seal((int) $arbitration->campaignid, (int) $arbitration->id),
            'sealed' => json_decode(self::canonical($arbitration), true),
            'pieces' => [],
        ];
        $files = ['recapitulatif.html' => [$summary]];
        foreach ($pieces as $piece) {
            $manifest['pieces'][] = ['filename' => (string) $piece->filename, 'size' => (int) $piece->filesize,
                'sha256' => (string) $piece->sha256, 'chain' => (string) $piece->chain,
                'description' => (string) $piece->description,
                'timecreated' => (int) $piece->timecreated, 'state' => $states[(int) $piece->id]];
            $file = self::file($context, $piece);
            if ($file) {
                $files['pieces/' . $piece->filename] = $file;
            }
        }
        $files['manifeste.json'] = [json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        $path = make_request_directory() . '/dossier.zip';
        $packer = get_file_packer('application/zip');
        if (!$packer->archive_to_pathname($files, $path)) {
            throw new \moodle_exception('error:arbitrationdossier', 'mod_ose');
        }
        journal::add($campaign->oseid, $campaign->id, 'verif_arbitration_dossier', 'arbitration', (int) $arbitration->id, [
            'agentid' => (int) $arbitration->agentid,
        ]);
        return $path;
    }

    /**
     * Empreinte chaînée d'une pièce.
     *
     * @param string $seal Sceau de l'arbitrage.
     * @param string $previous Empreinte chaînée de la pièce précédente ; vide pour la première.
     * @param \stdClass $piece Pièce.
     * @return string
     */
    public static function compute_chain(string $seal, string $previous, \stdClass $piece): string {
        return hash('sha256', implode("\n", [$seal, $previous, (string) $piece->sha256, (string) $piece->filename,
            (string) $piece->description, (string) (int) $piece->timecreated]));
    }

    /**
     * Empreinte SHA-256 du contenu d'un fichier, lu en flux.
     *
     * @param \stored_file $file Fichier.
     * @return string
     */
    public static function file_hash(\stored_file $file): string {
        $context = hash_init('sha256');
        $handle = $file->get_content_file_handle();
        hash_update_stream($context, $handle);
        fclose($handle);
        return hash_final($context);
    }

    /**
     * Dernière empreinte chaînée des pièces d'un arbitrage.
     *
     * @param int $arbitrationid Arbitrage.
     * @return string
     */
    private static function last_chain(int $arbitrationid): string {
        global $DB;

        $records = $DB->get_records('ose_arbitration_piece', ['arbitrationid' => $arbitrationid], 'id DESC', 'id, chain', 0, 1);
        return $records ? (string) reset($records)->chain : '';
    }

    /**
     * Nom libre dans la zone d'un arbitrage : une pièce n'en remplace jamais une autre.
     *
     * @param \context $context Contexte du module.
     * @param int $arbitrationid Arbitrage.
     * @param string $filename Nom voulu.
     * @return string
     */
    private static function free_name(\context $context, int $arbitrationid, string $filename): string {
        $storage = get_file_storage();
        $name = $filename;
        $dot = strrpos($filename, '.');
        $stem = $dot === false ? $filename : substr($filename, 0, $dot);
        $extension = $dot === false ? '' : substr($filename, $dot);
        for ($i = 2; $storage->file_exists($context->id, 'mod_ose', self::AREA, $arbitrationid, '/', $name); $i++) {
            $name = $stem . ' (' . $i . ')' . $extension;
        }
        return $name;
    }

    /**
     * Tableau trié récursivement par clé, les listes gardant leur ordre.
     *
     * @param mixed $value Valeur.
     * @return mixed
     */
    private static function sorted($value) {
        if (!is_array($value)) {
            return $value;
        }
        $value = array_map([self::class, 'sorted'], $value);
        if (array_keys($value) !== range(0, count($value) - 1)) {
            ksort($value, SORT_STRING);
        }
        return $value;
    }
}
