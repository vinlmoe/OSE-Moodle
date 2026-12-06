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

namespace mod_ose\local\record;

use mod_ose\local\declaration\line_rules;
use mod_ose\local\journal;
use mod_ose\local\prefill\settings;

/**
 * Dossier permanent : les activités qui ne dépendent d'aucune campagne (formations suivies,
 * expertises), déclarées à tout moment par l'agent ou par la direction et conservées d'une
 * année sur l'autre.
 *
 * Une entrée appartient à une personne (compte, identifiant RH, nom), pas à un agent d'une
 * campagne : chaque campagne en lit les entrées dont la période la recoupe. Une entrée sans
 * date de fin est en cours et vaut pour chaque année. Rien n'est effacé : une suppression est
 * un état, et chaque geste est écrit à l'historique avec les valeurs avant et après.
 *
 * Validation : une entrée saisie par l'agent reste modifiable par lui tant que la direction ne
 * l'a pas validée ; une fois validée, ou si la direction l'a saisie ou modifiée, seule la
 * direction peut encore la mettre à jour.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_manager {
    /** Entrée saisie par l'agent. */
    const ORIGIN_AGENT = 'agent';
    /** Entrée saisie par la direction : l'agent la lit sans la modifier. */
    const ORIGIN_DIRECTION = 'direction';

    /** Entrée en vigueur. */
    const STATE_ACTIVE = 'active';
    /** Entrée supprimée, gardée pour la trace. */
    const STATE_DELETED = 'deleted';

    /** Rubriques du dossier permanent quand le paramétrage ne les nomme pas. */
    const DEFAULT_RUBRICS = ['formations', 'expertises'];

    /**
     * Rubriques du dossier permanent : variable « rubriques_permanentes » (« aucune » le
     * désactive), formations et expertises si le paramétrage ne la définit pas ; seules les
     * rubriques actives.
     *
     * @param settings $settings Paramétrage.
     * @return string[]
     */
    public static function rubrics(settings $settings): array {
        $wanted = array_key_exists('rubriques_permanentes', $settings->variables())
            ? $settings->words('rubriques_permanentes') : self::DEFAULT_RUBRICS;
        return array_values(array_filter($wanted, static function (string $rubricid) use ($settings): bool {
            return $settings->rubric($rubricid) !== null;
        }));
    }

    /**
     * La rubrique relève-t-elle du dossier permanent ?
     *
     * @param settings $settings Paramétrage.
     * @param string $rubricid Rubrique.
     * @return bool
     */
    public static function is_permanent(settings $settings, string $rubricid): bool {
        return in_array($rubricid, self::rubrics($settings), true);
    }

    /**
     * Champ date de la rubrique : il donne la date d'une entrée ponctuelle (une formation).
     *
     * @param settings $settings Paramétrage.
     * @param string $rubricid Rubrique.
     * @return string Vide si la rubrique n'a pas de champ date : l'entrée a alors une période.
     */
    public static function date_field(settings $settings, string $rubricid): string {
        foreach (($settings->rubric($rubricid)['fields'] ?? []) as $field) {
            if ($field['type'] === 'date') {
                return (string) $field['id'];
            }
        }
        return '';
    }

    /**
     * Identité d'une personne d'après un agent d'une campagne.
     *
     * @param \stdClass $agent Agent.
     * @return array userid, hrid, lastname, firstname.
     */
    public static function person(\stdClass $agent): array {
        return ['userid' => (int) ($agent->userid ?? 0), 'hrid' => trim((string) ($agent->hrid ?? '')),
            'lastname' => (string) ($agent->lastname ?? ''), 'firstname' => (string) ($agent->firstname ?? '')];
    }

    /**
     * Clés d'identité : identifiant RH, compte, sinon nom.
     *
     * @param \stdClass $person Agent ou entrée du dossier.
     * @return string[]
     */
    public static function keys(\stdClass $person): array {
        $keys = [];
        if (trim((string) ($person->hrid ?? '')) !== '') {
            $keys[] = 'hr:' . trim((string) $person->hrid);
        }
        if (!empty($person->userid)) {
            $keys[] = 'user:' . (int) $person->userid;
        }
        if (!$keys) {
            $keys[] = 'name:' . \core_text::strtolower(trim($person->lastname . ' ' . $person->firstname));
        }
        return $keys;
    }

    /**
     * Entrées d'une personne.
     *
     * @param int $oseid Activité.
     * @param \stdClass $agent Agent de n'importe quelle campagne de l'activité.
     * @param bool $withdeleted Avec les entrées supprimées.
     * @return \stdClass[] Par identifiant, les plus récentes d'abord.
     */
    public static function for_person(int $oseid, \stdClass $agent, bool $withdeleted = false): array {
        global $DB;

        $person = (object) self::person($agent);
        $where = [];
        $params = ['oseid' => $oseid];
        if ($person->hrid !== '') {
            $where[] = 'hrid = :hrid';
            $params['hrid'] = $person->hrid;
        }
        if ($person->userid) {
            $where[] = 'userid = :userid';
            $params['userid'] = $person->userid;
        }
        if (!$where) {
            $where[] = "userid = 0 AND (hrid IS NULL OR hrid = '') AND lastname = :lastname AND firstname = :firstname";
            $params += ['lastname' => $person->lastname, 'firstname' => $person->firstname];
        }
        $select = 'oseid = :oseid AND (' . implode(' OR ', $where) . ')';
        if (!$withdeleted) {
            $select .= ' AND state = :state';
            $params['state'] = self::STATE_ACTIVE;
        }
        return $DB->get_records_select('ose_record', $select, $params, 'startdate DESC, id DESC');
    }

    /**
     * L'entrée recoupe-t-elle la période de la campagne ?
     *
     * @param \stdClass $record Entrée.
     * @param \stdClass $campaign Campagne.
     * @return bool
     */
    public static function overlaps(\stdClass $record, \stdClass $campaign): bool {
        return (int) $record->startdate <= (int) $campaign->enddate
            && (!(int) $record->enddate || (int) $record->enddate >= (int) $campaign->startdate);
    }

    /**
     * Campagne, lue une fois.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass|null
     */
    public static function campaign(int $campaignid): ?\stdClass {
        global $DB;

        // Cache de la requête, et non propriété statique : une tâche longue relit les dates changées.
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_ose', 'recordcampaigns');
        $campaign = $cache->get($campaignid);
        if ($campaign === false) {
            $campaign = $DB->get_record('ose_campaign', ['id' => $campaignid]) ?: 0;
            $cache->set($campaignid, $campaign);
        }
        return $campaign ?: null;
    }

    /**
     * Oublie les campagnes lues (tests, changement de dates).
     */
    public static function reset_cache(): void {
        \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_ose', 'recordcampaigns')->purge();
    }

    /**
     * Valeurs des entrées d'un agent pour une rubrique, telles que les sorties de la campagne
     * les lisent : celles de l'année, ou (history) toutes celles commencées avant la fin de la
     * campagne, pour une formation obligatoire suivie une année précédente.
     *
     * @param \stdClass $agent Agent.
     * @param string $rubricid Rubrique.
     * @param bool $history Toutes les entrées passées, pas seulement celles de l'année.
     * @param \stdClass[]|null $records Entrées déjà lues de la personne, nul pour les lire.
     * @return array[] Valeurs de chaque entrée.
     */
    public static function values(\stdClass $agent, string $rubricid, bool $history = false, ?array $records = null): array {
        $campaign = self::campaign((int) $agent->campaignid);
        if (!$campaign) {
            return [];
        }
        $records = $records ?? self::for_person((int) $campaign->oseid, $agent);
        $values = [];
        foreach ($records as $record) {
            if ($record->rubric !== $rubricid || $record->state !== self::STATE_ACTIVE) {
                continue;
            }
            $keep = $history ? (int) $record->startdate <= (int) $campaign->enddate : self::overlaps($record, $campaign);
            if ($keep) {
                $values[] = (array) json_decode((string) $record->data, true);
            }
        }
        return $values;
    }

    /**
     * Entrées actives des agents d'une campagne, en peu de requêtes (tableaux de bord).
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $agents Agents, par identifiant.
     * @return array Agent => entrées.
     */
    public static function for_agents(\stdClass $campaign, array $agents): array {
        global $DB;

        $owners = [];
        $result = [];
        foreach ($agents as $agent) {
            $result[(int) $agent->id] = [];
            foreach (self::keys($agent) as $key) {
                $owners[$key][] = (int) $agent->id;
            }
        }
        if (!$agents) {
            return $result;
        }
        $conditions = ['oseid' => $campaign->oseid, 'state' => self::STATE_ACTIVE];
        $rs = $DB->get_recordset('ose_record', $conditions, 'startdate DESC, id DESC');
        foreach ($rs as $record) {
            $seen = [];
            foreach (self::keys($record) as $key) {
                foreach ($owners[$key] ?? [] as $agentid) {
                    if (!isset($seen[$agentid])) {
                        $seen[$agentid] = true;
                        $result[$agentid][(int) $record->id] = $record;
                    }
                }
            }
        }
        $rs->close();
        return $result;
    }

    /**
     * Contrôle et mise en forme d'une entrée.
     *
     * @param settings $settings Paramétrage.
     * @param string $rubricid Rubrique.
     * @param array $values Champ => valeur saisie.
     * @param int $startdate Début (ignoré pour une rubrique à champ date).
     * @param int $enddate Fin, zéro pour une entrée en cours.
     * @return array [données, début, fin, erreurs : champ (ou « _period ») => clé de chaîne].
     */
    public static function check(settings $settings, string $rubricid, array $values, int $startdate, int $enddate): array {
        $rubric = $settings->rubric($rubricid);
        if (!$rubric || !self::is_permanent($settings, $rubricid)) {
            return [[], 0, 0, ['_line' => 'error:recordrubric']];
        }
        $rules = new line_rules($settings);
        $data = [];
        $errors = [];
        foreach ($rubric['fields'] as $field) {
            [$value, $error] = $rules->normalise($field, $values[$field['id']] ?? '');
            if (!$error && $value !== '' && $field['type'] === 'list') {
                $error = in_array($value, $settings->list((string) $field['list']), true) ? '' : 'error:recordlist';
            }
            if ($error) {
                $errors[$field['id']] = $error;
            }
            $data[$field['id']] = $value;
        }
        $datefield = self::date_field($settings, $rubricid);
        if ($datefield !== '') {
            // Entrée ponctuelle : la date de la rubrique fait la période.
            if (($data[$datefield] ?? '') === '') {
                $errors[$datefield] = $errors[$datefield] ?? 'error:recorddate';
            } else if (!isset($errors[$datefield])) {
                $startdate = $enddate = (int) make_timestamp(...array_map('intval', explode('-', $data[$datefield])));
            }
        } else if ($startdate <= 0) {
            $errors['_period'] = 'error:recorddate';
        } else if ($enddate && $enddate < $startdate) {
            $errors['_period'] = 'error:recordperiod';
        }
        if (!array_filter($data, 'strlen') && !$errors) {
            $errors['_line'] = 'error:recordempty';
        }
        return [$data, $startdate, $enddate, $errors];
    }

    /**
     * Enregistre une entrée nouvelle ou modifiée, et sa trace.
     *
     * @param \stdClass $campaign Campagne où le geste est fait (journal).
     * @param \stdClass $agent Agent à qui l'entrée appartient.
     * @param string $rubricid Rubrique.
     * @param array $data Données contrôlées par check().
     * @param int $startdate Début.
     * @param int $enddate Fin, zéro : en cours.
     * @param int $userid Auteur.
     * @param bool $direction Saisie par la direction.
     * @param \stdClass|null $record Entrée modifiée, nulle pour un ajout.
     * @param int|null $stamp Date de dernière modification lue à l'affichage (nul : non contrôlée).
     * @return \stdClass Entrée enregistrée.
     */
    public static function save(
        \stdClass $campaign,
        \stdClass $agent,
        string $rubricid,
        array $data,
        int $startdate,
        int $enddate,
        int $userid,
        bool $direction,
        ?\stdClass $record = null,
        ?int $stamp = null
    ): \stdClass {
        if ($record) {
            return self::locked((int) $record->id, function () use (
                $campaign,
                $agent,
                $rubricid,
                $data,
                $startdate,
                $enddate,
                $userid,
                $direction,
                $record,
                $stamp
): \stdClass {
                return self::write(
                    $campaign,
                    $agent,
                    $rubricid,
                    $data,
                    $startdate,
                    $enddate,
                    $userid,
                    $direction,
                    self::fresh($record, $stamp)
                );
            });
        }
        return self::write($campaign, $agent, $rubricid, $data, $startdate, $enddate, $userid, $direction, null);
    }

    /**
     * Exécute une action sous le verrou d'une entrée : deux mises à jour simultanées ne s'écrasent pas.
     *
     * @param int $recordid Entrée.
     * @param callable $action Action.
     * @return mixed Ce que rend l'action.
     */
    private static function locked(int $recordid, callable $action) {
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_record')->get_lock('ose_record_' . $recordid, 10);
        if (!$lock) {
            throw new \moodle_exception('error:recordstale', 'mod_ose');
        }
        try {
            return $action();
        } finally {
            $lock->release();
        }
    }

    /**
     * Entrée relue sous le verrou ; refusée si elle a changé depuis l'affichage.
     *
     * @param \stdClass $record Entrée lue à l'affichage ou à la requête.
     * @param int|null $stamp Date de dernière modification lue à l'affichage (nul : celle de $record).
     * @return \stdClass
     */
    private static function fresh(\stdClass $record, ?int $stamp = null): \stdClass {
        global $DB;

        $current = $DB->get_record('ose_record', ['id' => $record->id], '*', MUST_EXIST);
        if ((int) $current->timemodified !== ($stamp ?? (int) $record->timemodified)) {
            throw new \moodle_exception('error:recordstale', 'mod_ose');
        }
        return $current;
    }

    /**
     * Écrit une entrée (voir save()).
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Personne.
     * @param string $rubricid Rubrique.
     * @param array $data Données.
     * @param int $startdate Début.
     * @param int $enddate Fin.
     * @param int $userid Auteur.
     * @param bool $direction Saisie par la direction.
     * @param \stdClass|null $record Entrée relue, nulle pour un ajout.
     * @return \stdClass
     */
    private static function write(
        \stdClass $campaign,
        \stdClass $agent,
        string $rubricid,
        array $data,
        int $startdate,
        int $enddate,
        int $userid,
        bool $direction,
        ?\stdClass $record
    ): \stdClass {
        global $DB;

        $now = time();
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $transaction = $DB->start_delegated_transaction();
        if ($record) {
            if (!self::can_edit($record, $direction)) {
                throw new \moodle_exception('error:recordlocked', 'mod_ose');
            }
            $before = self::snapshot($record);
            $record->data = $json;
            $record->startdate = $startdate;
            $record->enddate = $enddate;
            $record->timemodified = $now;
            $record->usermodified = $userid;
            if ($direction) {
                // Mise à jour par la direction : l'entrée est validée, l'agent ne la modifie plus.
                $record->validated = $now;
                $record->validatedby = $userid;
            }
            $DB->update_record('ose_record', $record);
            $action = 'update';
        } else {
            $before = null;
            $record = (object) (self::person($agent) + ['oseid' => $campaign->oseid, 'rubric' => $rubricid, 'data' => $json,
                'startdate' => $startdate, 'enddate' => $enddate,
                'origin' => $direction ? self::ORIGIN_DIRECTION : self::ORIGIN_AGENT, 'state' => self::STATE_ACTIVE,
                'createdby' => $userid, 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => $userid,
                'validated' => $direction ? $now : 0, 'validatedby' => $direction ? $userid : 0]);
            $record->id = $DB->insert_record('ose_record', $record);
            $action = 'add';
        }
        self::trace($campaign, $record, $action, $before, $userid, $now);
        $transaction->allow_commit();
        return $record;
    }

    /**
     * Supprime une entrée (elle reste, à l'état supprimé, avec sa trace).
     *
     * @param \stdClass $campaign Campagne où le geste est fait.
     * @param \stdClass $record Entrée.
     * @param int $userid Auteur.
     * @param bool $direction Geste de la direction.
     */
    public static function delete(\stdClass $campaign, \stdClass $record, int $userid, bool $direction): void {
        self::set_state($campaign, $record, self::STATE_DELETED, 'delete', $userid, $direction);
    }

    /**
     * Rétablit une entrée supprimée (direction).
     *
     * @param \stdClass $campaign Campagne où le geste est fait.
     * @param \stdClass $record Entrée.
     * @param int $userid Auteur.
     */
    public static function restore(\stdClass $campaign, \stdClass $record, int $userid): void {
        self::set_state($campaign, $record, self::STATE_ACTIVE, 'restore', $userid, true);
    }

    /**
     * Valide une entrée saisie par l'agent (direction) : l'agent ne peut plus la modifier ni la
     * supprimer.
     *
     * @param \stdClass $campaign Campagne où le geste est fait.
     * @param \stdClass $record Entrée.
     * @param int $userid Auteur.
     */
    public static function validate(\stdClass $campaign, \stdClass $record, int $userid): void {
        self::locked((int) $record->id, function () use ($campaign, $record, $userid): void {
            global $DB;

            $record = self::fresh($record);
            if ($record->state !== self::STATE_ACTIVE || !empty($record->validated)) {
                throw new \moodle_exception('error:recordlocked', 'mod_ose');
            }
            $now = time();
            $before = self::snapshot($record);
            $transaction = $DB->start_delegated_transaction();
            $record->validated = $now;
            $record->validatedby = $userid;
            $record->timemodified = $now;
            $record->usermodified = $userid;
            $DB->update_record('ose_record', $record);
            self::trace($campaign, $record, 'validate', $before, $userid, $now);
            $transaction->allow_commit();
        });
    }

    /**
     * Valide toutes les entrées en attente d'une personne (direction).
     *
     * @param \stdClass $campaign Campagne où le geste est fait.
     * @param \stdClass $agent Personne.
     * @param int $userid Auteur.
     * @return int Entrées validées.
     */
    public static function validate_all(\stdClass $campaign, \stdClass $agent, int $userid): int {
        $count = 0;
        foreach (self::for_person((int) $campaign->oseid, $agent) as $record) {
            if (self::is_pending($record)) {
                self::validate($campaign, $record, $userid);
                $count++;
            }
        }
        return $count;
    }

    /**
     * L'entrée attend-elle la validation de la direction ?
     *
     * @param \stdClass $record Entrée.
     * @return bool
     */
    public static function is_pending(\stdClass $record): bool {
        return $record->state === self::STATE_ACTIVE && empty($record->validated);
    }

    /**
     * Change l'état d'une entrée.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $record Entrée.
     * @param string $state État.
     * @param string $action Action de l'historique.
     * @param int $userid Auteur.
     * @param bool $direction Geste de la direction.
     */
    private static function set_state(
        \stdClass $campaign,
        \stdClass $record,
        string $state,
        string $action,
        int $userid,
        bool $direction
    ): void {
        self::locked((int) $record->id, function () use ($campaign, $record, $state, $action, $userid, $direction): void {
            global $DB;

            // Relue sous le verrou : l'état a pu changer depuis la page de confirmation.
            $record = self::fresh($record);
            if (!self::can_edit($record, $direction) || $record->state === $state) {
                throw new \moodle_exception('error:recordlocked', 'mod_ose');
            }
            $now = time();
            $before = self::snapshot($record);
            $transaction = $DB->start_delegated_transaction();
            $record->state = $state;
            $record->timemodified = $now;
            $record->usermodified = $userid;
            $DB->update_record('ose_record', $record);
            self::trace($campaign, $record, $action, $before, $userid, $now);
            $transaction->allow_commit();
        });
    }

    /**
     * Qui peut modifier l'entrée : la direction toujours, l'agent seulement les siennes tant
     * qu'elles ne sont pas validées.
     *
     * @param \stdClass $record Entrée.
     * @param bool $direction La personne agit-elle pour la direction ?
     * @return bool
     */
    public static function can_edit(\stdClass $record, bool $direction): bool {
        return $direction || ($record->origin === self::ORIGIN_AGENT && $record->state === self::STATE_ACTIVE
            && empty($record->validated));
    }

    /**
     * Valeurs d'une entrée gardées par l'historique.
     *
     * @param \stdClass $record Entrée.
     * @return array
     */
    private static function snapshot(\stdClass $record): array {
        return ['data' => (array) json_decode((string) $record->data, true), 'startdate' => (int) $record->startdate,
            'enddate' => (int) $record->enddate, 'state' => (string) $record->state,
            'validated' => (int) ($record->validated ?? 0)];
    }

    /**
     * Écrit l'historique de l'entrée et le journal.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $record Entrée.
     * @param string $action add, update, delete, restore ou validate.
     * @param array|null $before Valeurs avant.
     * @param int $userid Auteur.
     * @param int $now Instant.
     */
    private static function trace(
        \stdClass $campaign,
        \stdClass $record,
        string $action,
        ?array $before,
        int $userid,
        int $now
    ): void {
        global $DB;

        $after = self::snapshot($record);
        $DB->insert_record('ose_record_history', (object) ['recordid' => $record->id, 'action' => $action,
            'olddata' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'newdata' => json_encode($after, JSON_UNESCAPED_UNICODE), 'userid' => $userid, 'timecreated' => $now]);
        journal::add((int) $campaign->oseid, (int) $campaign->id, 'record_' . $action, 'record', (int) $record->id, [
            'rubric' => $record->rubric, 'person' => trim($record->lastname . ' ' . $record->firstname),
            'origin' => $record->origin, 'before' => $before, 'after' => $after], $userid);
        \mod_ose\event\referential_changed::fire(
            (int) $campaign->oseid,
            $campaign,
            'records',
            $action,
            1,
            (string) $record->rubric
        );
    }

    /**
     * Historique d'entrées, du plus récent au plus ancien.
     *
     * @param int[] $recordids Entrées.
     * @return \stdClass[]
     */
    public static function history(array $recordids): array {
        global $DB;

        if (!$recordids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($recordids), SQL_PARAMS_NAMED);
        return $DB->get_records_select('ose_record_history', "recordid $insql", $params, 'timecreated DESC, id DESC');
    }

    /**
     * Qui ouvre quel dossier : l'agent le sien (capacité de déclarer), la direction
     * (mod/ose:managerecords) celui de chacun.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $campaign Campagne en cours.
     * @param int $agentid Agent demandé, zéro pour soi.
     * @param int $userid Utilisateur.
     * @return \stdClass agent (nul pour la vue d'ensemble de la direction), own, direction.
     */
    public static function access(\context_module $context, \stdClass $campaign, int $agentid, int $userid): \stdClass {
        global $DB;

        $direction = has_capability('mod/ose:managerecords', $context, $userid);
        if ($agentid) {
            $agent = $DB->get_record('ose_agent', ['id' => $agentid], '*', MUST_EXIST);
            $owner = self::campaign((int) $agent->campaignid);
            $own = $userid > 0 && (int) $agent->userid === $userid;
            if (!$owner || (int) $owner->oseid !== (int) $campaign->oseid || (!$direction && !$own)) {
                throw new \required_capability_exception($context, 'mod/ose:managerecords', 'nopermissions', '');
            }
            if ($own && !$direction) {
                require_capability('mod/ose:declare', $context, $userid);
            }
            return (object) ['agent' => $agent, 'own' => $own, 'direction' => $direction];
        }
        if ($direction) {
            return (object) ['agent' => null, 'own' => false, 'direction' => true];
        }
        require_capability('mod/ose:declare', $context, $userid);
        $agent = self::agent_for_user((int) $campaign->oseid, (int) $campaign->id, $userid);
        if (!$agent) {
            throw new \moodle_exception('error:noagent', 'mod_ose');
        }
        return (object) ['agent' => $agent, 'own' => true, 'direction' => false];
    }

    /**
     * Période d'une entrée, en clair.
     *
     * @param \stdClass $record Entrée.
     * @return string
     */
    public static function period(\stdClass $record): string {
        $format = get_string('strftimedatefullshort', 'langconfig');
        $start = userdate((int) $record->startdate, $format);
        if (!(int) $record->enddate) {
            return get_string('recordsince', 'mod_ose', $start);
        }
        if ((int) $record->enddate === (int) $record->startdate) {
            return $start;
        }
        return get_string('periodfromto', 'mod_ose', ['from' => $start, 'to' => userdate((int) $record->enddate, $format)]);
    }

    /**
     * Verse au dossier permanent les lignes des rubriques permanentes déclarées dans une
     * campagne (reprise de l'existant) : chaque ligne devient une entrée de la direction,
     * datée par son champ date ou par la période de la campagne ; une entrée identique déjà
     * au dossier n'est pas recréée, si bien qu'une reprise relancée n'ajoute rien.
     *
     * @param \stdClass $campaign Campagne lue.
     * @param \stdClass $current Campagne où le geste est fait (journal).
     * @param int $userid Auteur.
     * @return int Entrées créées.
     */
    public static function import_campaign(\stdClass $campaign, \stdClass $current, int $userid): int {
        global $DB;

        $settings = new settings((int) $campaign->id);
        $rubrics = self::rubrics($settings);
        if (!$rubrics) {
            return 0;
        }
        $agents = $DB->get_records('ose_agent', ['campaignid' => $campaign->id]);
        $existing = self::for_agents($campaign, $agents);
        $known = [];
        foreach ($existing as $agentid => $records) {
            foreach ($records as $record) {
                $print = self::fingerprint((array) json_decode((string) $record->data, true));
                $known[$agentid][$record->rubric . '|' . $print] = true;
            }
        }
        [$insql, $params] = $DB->get_in_or_equal($rubrics, SQL_PARAMS_NAMED);
        $lines = $DB->get_records_select(
            'ose_line',
            "campaignid = :campaignid AND rubric $insql",
            $params + ['campaignid' => $campaign->id],
            'id'
        );
        $created = 0;
        foreach ($lines as $line) {
            $agent = $agents[$line->agentid] ?? null;
            $data = $settings->fields((string) $line->rubric, (array) json_decode((string) $line->data, true));
            if (!$agent || !$data || !array_filter($data, 'strlen')) {
                continue;
            }
            $key = $line->rubric . '|' . self::fingerprint($data);
            if (isset($known[$agent->id][$key])) {
                continue;
            }
            $known[$agent->id][$key] = true;
            [$data, $start, $end, $errors] = self::check(
                $settings,
                (string) $line->rubric,
                $data,
                (int) $campaign->startdate,
                (int) $campaign->enddate
            );
            if (isset($errors[self::date_field($settings, (string) $line->rubric)])) {
                // Ligne sans date lisible : elle prend la période de la campagne.
                [$start, $end] = [(int) $campaign->startdate, (int) $campaign->enddate];
            }
            self::save($current, $agent, (string) $line->rubric, $data, $start, $end, $userid, true);
            $created++;
        }
        journal::add(
            (int) $current->oseid,
            (int) $current->id,
            'record_imported',
            'campaign',
            (int) $campaign->id,
            ['created' => $created],
            $userid
        );
        return $created;
    }

    /**
     * Empreinte des valeurs d'une entrée, pour reconnaître deux fois la même.
     *
     * @param array $data Champ => valeur.
     * @return string
     */
    public static function fingerprint(array $data): string {
        $data = array_map(static function ($value): string {
            return \core_text::strtolower(trim((string) $value));
        }, $data);
        ksort($data);
        return sha1(json_encode($data));
    }

    /**
     * Agent de l'utilisateur pour le dossier : celui de la campagne donnée, sinon celui de la
     * campagne la plus récente de l'activité où il figure.
     *
     * @param int $oseid Activité.
     * @param int $campaignid Campagne en cours.
     * @param int $userid Utilisateur.
     * @return \stdClass|null
     */
    public static function agent_for_user(int $oseid, int $campaignid, int $userid): ?\stdClass {
        global $DB;

        if (!$userid) {
            return null;
        }
        $agent = \mod_ose\local\agent_manager::get_for_user($campaignid, $userid);
        if ($agent) {
            return $agent;
        }
        $sql = "SELECT a.*
                  FROM {ose_agent} a
                  JOIN {ose_campaign} c ON c.id = a.campaignid
                 WHERE c.oseid = :oseid AND a.userid = :userid
              ORDER BY c.startdate DESC, a.id DESC";
        $agents = $DB->get_records_sql($sql, ['oseid' => $oseid, 'userid' => $userid], 0, 1);
        return $agents ? reset($agents) : null;
    }
}
