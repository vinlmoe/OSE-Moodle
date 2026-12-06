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

use mod_ose\local\calc\decimal;
use mod_ose\local\campaign_manager;
use mod_ose\local\prefill\run_context;

/**
 * Missions d'une campagne : catalogue (libellé, eqTD par défaut, description, justificatif attendu) et affectations
 * aux agents (eqTD accordés, commentaire). Le connecteur interne « missions » en tire un lot de
 * source C5 ; rien n'est écrit dans les déclarations.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mission_manager {
    /**
     * Missions d'une campagne, dans l'ordre.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function missions(int $campaignid): array {
        global $DB;
        return $DB->get_records('ose_mission', ['campaignid' => $campaignid], 'sortorder ASC, id ASC');
    }

    /**
     * Enregistre une mission (ajout si id est vide).
     *
     * @param \stdClass $campaign Campagne.
     * @param array $data label, eqtd et c2points (texte ou nombre, vide pour aucun), c2group, description,
     *                    proofmode (justificatif attendu, proof::MISSION_*), id.
     * @param int $userid Auteur.
     * @return int Identifiant.
     */
    public static function save_mission(\stdClass $campaign, array $data, int $userid): int {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $label = trim((string) ($data['label'] ?? ''));
        if ($label === '') {
            throw new \moodle_exception('error:missionlabel', 'mod_ose');
        }
        $now = time();
        $record = (object) ['campaignid' => $campaign->id, 'label' => \core_text::substr($label, 0, 255),
            'eqtd' => self::number($data['eqtd'] ?? ''), 'description' => trim((string) ($data['description'] ?? '')),
            'c2points' => self::number($data['c2points'] ?? '', 'error:missionc2points'),
            'c2group' => trim((string) ($data['c2group'] ?? '')) === '' ? null
                : \core_text::substr(trim((string) $data['c2group']), 0, 30),
            'proofmode' => self::proofmode((string) ($data['proofmode'] ?? '')),
            'usermodified' => $userid, 'timemodified' => $now];
        // Les lignes de déclaration rejoignent le catalogue par le libellé normalisé : deux missions de
        // même libellé seraient indiscernables.
        $key = proof::normalise($record->label);
        foreach (self::missions((int) $campaign->id) as $other) {
            if ((int) $other->id !== (int) ($data['id'] ?? 0) && proof::normalise((string) $other->label) === $key) {
                throw new \moodle_exception('error:missionlabelduplicate', 'mod_ose', '', s($record->label));
            }
        }
        $previousmode = proof::MISSION_NONE;
        if (!empty($data['id'])) {
            $old = $DB->get_record('ose_mission', ['id' => $data['id'], 'campaignid' => $campaign->id], '*', MUST_EXIST);
            $record->id = (int) $old->id;
            $previousmode = (string) $old->proofmode;
            if (proof::normalise((string) $old->label) !== $key && self::lines_using($campaign, (string) $old->label)) {
                // Renommer détacherait des lignes déjà déclarées de leur justificatif attendu.
                throw new \moodle_exception('error:missionrenameused', 'mod_ose', '', s($old->label));
            }
            $DB->update_record('ose_mission', $record);
            $action = 'updated';
        } else {
            $record->sortorder = (int) $DB->get_field(
                'ose_mission',
                'COALESCE(MAX(sortorder), 0)',
                ['campaignid' => $campaign->id]
            ) + 1;
            $record->timecreated = $now;
            $record->id = (int) $DB->insert_record('ose_mission', $record);
            $action = 'created';
        }
        proof::reset();
        self::proof_changed($campaign, $previousmode, (string) $record->proofmode);
        \mod_ose\event\referential_changed::fire((int) $campaign->oseid, $campaign, 'missions', $action, 1, $record->label);
        return (int) $record->id;
    }

    /**
     * Lignes de déclaration (ou de l'initiale) qui nomment une mission du catalogue.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $label Libellé de la mission.
     * @return int
     */
    public static function lines_using(\stdClass $campaign, string $label): int {
        global $DB;

        $key = proof::normalise($label);
        $count = 0;
        foreach (['ose_line', 'ose_line_initial'] as $table) {
            $rs = $DB->get_recordset(
                $table,
                ['campaignid' => $campaign->id, 'rubric' => \mod_ose\local\prefill\line_builder::MISSIONS],
                '',
                'id, data'
            );
            foreach ($rs as $line) {
                $data = (array) json_decode((string) $line->data, true);
                if (proof::normalise((string) ($data['mission'] ?? '')) === $key) {
                    $count++;
                }
            }
            $rs->close();
        }
        return $count;
    }

    /**
     * Le justificatif attendu d'une mission a changé : la validation d'office est rejouée, pour
     * bloquer ou libérer les lignes qui la nomment.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $before Justificatif attendu avant.
     * @param string $after Justificatif attendu après.
     */
    private static function proof_changed(\stdClass $campaign, string $before, string $after): void {
        if ($before !== $after && \mod_ose\local\verification\verification_manager::writable($campaign)) {
            \mod_ose\local\verification\verification_manager::queue((int) $campaign->id);
        }
    }

    /**
     * Justificatif attendu, contrôlé.
     *
     * @param string $mode Valeur saisie.
     * @return string Un des proof::MISSION_*.
     */
    public static function proofmode(string $mode): string {
        if (!in_array($mode, proof::MISSION_MODES, true)) {
            throw new \moodle_exception('error:missionproofmode', 'mod_ose');
        }
        return $mode;
    }

    /**
     * Supprime une mission et ses affectations.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $missionid Mission.
     */
    public static function delete_mission(\stdClass $campaign, int $missionid): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $mission = $DB->get_record('ose_mission', ['campaignid' => $campaign->id, 'id' => $missionid], '*', MUST_EXIST);
        // La mission et ses affectations partent ensemble : une panne entre les deux ne laisse ni
        // affectation orpheline ni mission vidée de ses agents.
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('ose_mission_agent', ['campaignid' => $campaign->id, 'missionid' => $missionid]);
        $DB->delete_records('ose_mission', ['campaignid' => $campaign->id, 'id' => $missionid]);
        $transaction->allow_commit();
        proof::reset();
        self::proof_changed($campaign, (string) $mission->proofmode, proof::MISSION_NONE);
        \mod_ose\event\referential_changed::fire(
            (int) $campaign->oseid,
            $campaign,
            'missions',
            'deleted',
            1,
            (string) $mission->label
        );
    }

    /**
     * Nombre d'affectations d'une mission, annoncé avant sa suppression.
     *
     * @param int $campaignid Campagne.
     * @param int $missionid Mission.
     * @return int
     */
    public static function count_assignments(int $campaignid, int $missionid): int {
        global $DB;
        return $DB->count_records('ose_mission_agent', ['campaignid' => $campaignid, 'missionid' => $missionid]);
    }

    /**
     * Copie dans une nouvelle campagne le catalogue des missions d'une autre et les affectations
     * des agents repris. À appeler dans la transaction qui crée la campagne : la copie des agents
     * est déjà faite et donne la correspondance.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @param int[] $agentmap Ancien identifiant d'agent => nouvel identifiant (vide : catalogue seul).
     * @param int $userid Auteur.
     * @return int Nombre de missions copiées.
     */
    public static function copy_catalogue(\stdClass $campaign, \stdClass $previous, array $agentmap, int $userid): int {
        global $DB;

        $now = time();
        $map = [];
        foreach (self::missions((int) $previous->id) as $mission) {
            $oldid = (int) $mission->id;
            unset($mission->id);
            $mission->campaignid = $campaign->id;
            $mission->usermodified = $userid;
            $mission->timecreated = $now;
            $mission->timemodified = $now;
            $map[$oldid] = (int) $DB->insert_record('ose_mission', $mission);
        }
        $rs = $DB->get_recordset('ose_mission_agent', ['campaignid' => $previous->id], 'id');
        foreach ($rs as $assignment) {
            // Un agent non repris perd son affectation : elle désignerait une fiche de l'an passé.
            if (!isset($map[(int) $assignment->missionid]) || !isset($agentmap[(int) $assignment->agentid])) {
                continue;
            }
            unset($assignment->id);
            $assignment->campaignid = $campaign->id;
            $assignment->missionid = $map[(int) $assignment->missionid];
            $assignment->agentid = $agentmap[(int) $assignment->agentid];
            $assignment->usermodified = $userid;
            $assignment->timecreated = $now;
            $assignment->timemodified = $now;
            $DB->insert_record('ose_mission_agent', $assignment);
        }
        $rs->close();
        return count($map);
    }

    /**
     * Affectations d'une campagne, avec la mission et l'agent.
     *
     * @param int $campaignid Campagne.
     * @param int $missionid Mission, 0 pour toutes.
     * @return \stdClass[] id, missionid, agentid, eqtd (accordés, nul : quote-part de ceux de la mission), share
     *                     (nul : 100), c2points (nul : quote-part de ceux de la mission), comment, label, missioneqtd,
     *                     missionc2points, c2group, lastname, firstname, userid, hrid.
     */
    public static function assignments(int $campaignid, int $missionid = 0): array {
        global $DB;

        $params = ['campaignid' => $campaignid];
        $where = 'ma.campaignid = :campaignid';
        if ($missionid) {
            $where .= ' AND ma.missionid = :missionid';
            $params['missionid'] = $missionid;
        }
        $sql = "SELECT ma.id, ma.missionid, ma.agentid, ma.eqtd, ma.share, ma.c2points, ma.comment, m.label,
                       m.eqtd AS missioneqtd, m.c2points AS missionc2points, m.c2group, m.sortorder,
                       a.lastname, a.firstname, a.userid, a.hrid
                  FROM {ose_mission_agent} ma
                  JOIN {ose_mission} m ON m.id = ma.missionid
                  JOIN {ose_agent} a ON a.id = ma.agentid
                 WHERE $where
              ORDER BY m.sortorder, m.id, a.lastname, a.firstname, ma.id";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Quote-part d'une affectation, en pourcentage.
     *
     * @param \stdClass $assignment Affectation (assignments()).
     * @return float 100 quand elle n'est pas renseignée.
     */
    public static function share(\stdClass $assignment): float {
        return isset($assignment->share) && $assignment->share !== null ? (float) $assignment->share : 100.0;
    }

    /**
     * Valeur accordée par une affectation : la sienne, sinon la quote-part de celle de la mission.
     *
     * @param \stdClass $assignment Affectation (assignments()).
     * @param string $field eqtd ou c2points.
     * @return float|null Nul si ni l'une ni l'autre n'en donne.
     */
    public static function granted(\stdClass $assignment, string $field): ?float {
        if (isset($assignment->$field) && $assignment->$field !== null) {
            return (float) $assignment->$field;
        }
        $mission = $assignment->{'mission' . $field} ?? null;
        return $mission === null ? null : round((float) $mission * self::share($assignment) / 100, 4);
    }

    /**
     * eqTD accordés par une affectation : les siens, sinon la quote-part de ceux de la mission.
     *
     * @param \stdClass $assignment Affectation (assignments()).
     * @return string Vide si ni l'une ni l'autre n'en donne.
     */
    public static function eqtd(\stdClass $assignment): string {
        // Calcul décimal de bout en bout : cette valeur devient la base d'une ligne de mission.
        if (isset($assignment->eqtd) && $assignment->eqtd !== null) {
            return decimal::of((string) $assignment->eqtd)->to_string();
        }
        $mission = $assignment->missioneqtd ?? null;
        if ($mission === null) {
            return '';
        }
        $share = isset($assignment->share) && $assignment->share !== null ? (string) $assignment->share : '100';
        return decimal::of((string) $mission)->mul(decimal::of($share))->div(decimal::of('100'))
            ->round()->to_string();
    }

    /**
     * Points RIPEC C2 accordés par une affectation : les siens, sinon la quote-part de ceux de la mission.
     *
     * @param \stdClass $assignment Affectation (assignments()).
     * @return float 0 si ni l'une ni l'autre n'en donne.
     */
    public static function points(\stdClass $assignment): float {
        return (float) self::granted($assignment, 'c2points');
    }

    /**
     * Somme des quotes-parts attribuées, par mission.
     *
     * @param int $campaignid Campagne.
     * @return float[] Mission => pourcentage.
     */
    public static function shares(int $campaignid): array {
        $shares = [];
        foreach (self::assignments($campaignid) as $assignment) {
            $shares[$assignment->missionid] = ($shares[$assignment->missionid] ?? 0) + self::share($assignment);
        }
        return $shares;
    }

    /**
     * Affecte une mission à un agent, ou met l'affectation à jour.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $missionid Mission.
     * @param int $agentid Agent.
     * @param string $eqtd eqTD accordés, vide pour la quote-part de ceux de la mission.
     * @param string $comment Commentaire.
     * @param int $userid Auteur.
     * @param string $share Quote-part en pourcentage, vide pour 100.
     * @param string $c2points Points RIPEC C2 accordés, vide pour la quote-part de ceux de la mission.
     * @return int Identifiant de l'affectation.
     */
    public static function assign(
        \stdClass $campaign,
        int $missionid,
        int $agentid,
        string $eqtd,
        string $comment,
        int $userid,
        string $share = '',
        string $c2points = ''
    ): int {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $DB->get_record('ose_mission', ['id' => $missionid, 'campaignid' => $campaign->id], 'id', MUST_EXIST);
        $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaign->id], 'id', MUST_EXIST);
        $now = time();
        $record = (object) ['campaignid' => $campaign->id, 'missionid' => $missionid, 'agentid' => $agentid,
            'eqtd' => self::number($eqtd), 'share' => self::percent($share),
            'c2points' => self::number($c2points, 'error:missionc2points'), 'comment' => trim($comment),
            'usermodified' => $userid, 'timemodified' => $now];
        $existing = $DB->get_record('ose_mission_agent', ['missionid' => $missionid, 'agentid' => $agentid], 'id');
        if ($existing) {
            $record->id = (int) $existing->id;
            $DB->update_record('ose_mission_agent', $record);
        } else {
            $record->timecreated = $now;
            $record->id = (int) $DB->insert_record('ose_mission_agent', $record);
        }
        \mod_ose\event\referential_changed::fire(
            (int) $campaign->oseid,
            $campaign,
            'mission_assignments',
            $existing ? 'updated' : 'created'
        );
        return (int) $record->id;
    }

    /**
     * Retire une affectation.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $assignmentid Affectation.
     */
    public static function unassign(\stdClass $campaign, int $assignmentid): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $DB->delete_records('ose_mission_agent', ['id' => $assignmentid, 'campaignid' => $campaign->id]);
        \mod_ose\event\referential_changed::fire((int) $campaign->oseid, $campaign, 'mission_assignments', 'deleted');
    }

    /**
     * Reprend le catalogue et les affectations de la campagne précédente ; les agents sont
     * rapprochés par matricule, compte puis nom. Une mission de même libellé n'est pas dupliquée.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Auteur.
     * @return array [missions copiées, affectations copiées, affectations sans agent retrouvé]
     */
    public static function copy_from_previous(\stdClass $campaign, int $userid): array {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        if (empty($campaign->previousid) || !($previous = $DB->get_record('ose_campaign', ['id' => $campaign->previousid]))) {
            throw new \moodle_exception('error:missionnoprevious', 'mod_ose');
        }
        $keys = [];
        foreach ($DB->get_records('ose_agent', ['campaignid' => $campaign->id], 'id') as $agent) {
            foreach (run_context::identity_keys($agent) as $key) {
                $keys[$key] = $keys[$key] ?? (int) $agent->id;
            }
        }
        $existing = [];
        foreach (self::missions((int) $campaign->id) as $mission) {
            $existing[proof::normalise((string) $mission->label)] = (int) $mission->id;
        }
        $copied = 0;
        $assigned = 0;
        $lost = 0;
        $transaction = $DB->start_delegated_transaction();
        $map = [];
        foreach (self::missions((int) $previous->id) as $mission) {
            $key = proof::normalise((string) $mission->label);
            if (!isset($existing[$key])) {
                $existing[$key] = self::save_mission($campaign, ['label' => $mission->label, 'eqtd' => $mission->eqtd ?? '',
                    'description' => $mission->description, 'c2points' => $mission->c2points ?? '',
                    'c2group' => (string) $mission->c2group, 'proofmode' => (string) $mission->proofmode], $userid);
                $copied++;
            }
            $map[(int) $mission->id] = $existing[$key];
        }
        foreach (self::assignments((int) $previous->id) as $old) {
            $agent = $DB->get_record('ose_agent', ['id' => $old->agentid], 'id, hrid, userid, lastname, firstname');
            $agentid = 0;
            foreach ($agent ? run_context::identity_keys($agent) : [] as $key) {
                if (isset($keys[$key])) {
                    $agentid = $keys[$key];
                    break;
                }
            }
            if (!$agentid) {
                $lost++;
                continue;
            }
            self::assign(
                $campaign,
                $map[(int) $old->missionid],
                $agentid,
                $old->eqtd === null ? '' : (string) $old->eqtd,
                (string) $old->comment,
                $userid,
                $old->share === null ? '' : (string) $old->share,
                $old->c2points === null ? '' : (string) $old->c2points
            );
            $assigned++;
        }
        $transaction->allow_commit();
        return [$copied, $assigned, $lost];
    }

    /**
     * Supprime les missions d'une campagne.
     *
     * @param int $campaignid Campagne.
     */
    public static function delete_campaign(int $campaignid): void {
        global $DB;
        $DB->delete_records('ose_mission_agent', ['campaignid' => $campaignid]);
        $DB->delete_records('ose_mission', ['campaignid' => $campaignid]);
    }

    /**
     * Erreur de saisie d'un nombre, pour les formulaires : la règle est celle de l'enregistrement,
     * qui la contrôle de nouveau.
     *
     * @param string $value Valeur saisie.
     * @param string $error Chaîne de l'erreur (error:missioneqtd, error:missionc2points, error:missionshare).
     * @return string|null Message, nul si la valeur est acceptée.
     */
    public static function input_error(string $value, string $error): ?string {
        try {
            if ($error === 'error:missionshare') {
                self::percent($value);
            } else {
                self::number($value, $error);
            }
        } catch (\moodle_exception $e) {
            return $e->getMessage();
        }
        return null;
    }

    /**
     * Nombre saisi (virgule admise) ; nul pour une saisie vide. Il est gardé en texte décimal
     * jusqu'à la base : un passage par un flottant changerait 0,1 en 0,1000000000000000055.
     *
     * @param mixed $value Valeur.
     * @param string $error Chaîne de l'erreur.
     * @return string|null Écriture décimale arrondie au dix-millième.
     */
    private static function number($value, string $error = 'error:missioneqtd'): ?string {
        $text = str_replace([' ', '%'], '', trim((string) $value));
        if ($text === '') {
            return null;
        }
        $number = decimal::of($text);
        if ($number === null || $number->cmp(decimal::zero()) < 0) {
            throw new \moodle_exception($error, 'mod_ose');
        }
        return $number->stored();
    }

    /**
     * Quote-part saisie, entre 0 (exclu) et 100 ; nulle pour une saisie vide ou 100.
     *
     * @param string $value Valeur.
     * @return string|null
     */
    private static function percent(string $value): ?string {
        $share = self::number($value, 'error:missionshare');
        if ($share === null) {
            return null;
        }
        $number = decimal::of($share);
        $whole = decimal::of('100');
        if ($number->is_zero() || $number->cmp($whole) > 0) {
            throw new \moodle_exception('error:missionshare', 'mod_ose');
        }
        return $number->cmp($whole) === 0 ? null : $share;
    }
}
