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

namespace mod_ose\local\connector;

use mod_ose\local\campaign_manager;
use mod_ose\local\journal;
use mod_ose\local\source\batch_manager;

/**
 * Exécution des connecteurs. Une synchronisation interroge le service, garde la réponse brute,
 * et crée un lot de source soumis au même contrôle que les dépôts. Si le service ne répond pas,
 * la dernière réponse valide est reprise et l'utilisateur en est averti. Rien n'est jamais écrit
 * ailleurs que dans les lots : aucune déclaration n'est touchée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_manager {
    /** Un lot a été créé. */
    const RESULT_CREATED = 'created';
    /** Le service a rendu ce que le lot en cours contient déjà : rien n'a été écrit. */
    const RESULT_UNCHANGED = 'unchanged';
    /** Le service n'a pas répondu et aucune réponse antérieure n'est disponible. */
    const RESULT_FAILED = 'failed';

    /** @var string[] Connecteur => classe. */
    const CONNECTORS = [
        'hyperplanning' => hyperplanning_connector::class,
        'hal' => hal_connector::class,
        'directory' => directory_connector::class,
        'stage' => stage_connector::class,
        'these' => these_connector::class,
        'missions' => missions_connector::class,
    ];

    /** Attente maximale du verrou des réglages d'un connecteur, en secondes. */
    const LOCK_TIMEOUT = 10;

    /** @var connector[] Connecteurs de remplacement, pour les tests. */
    private static $overrides = [];

    /**
     * Connecteur d'un nom donné.
     *
     * @param string $name Nom du connecteur.
     * @return connector
     */
    public static function get(string $name): connector {
        if (isset(self::$overrides[$name])) {
            return self::$overrides[$name];
        }
        if (!isset(self::CONNECTORS[$name])) {
            throw new \moodle_exception('error:connectorunknown', 'mod_ose');
        }
        $class = self::CONNECTORS[$name];
        return new $class();
    }

    /**
     * Remplace un connecteur : les tests y branchent un faux client, sans aucun appel réseau.
     *
     * @param string $name Nom du connecteur.
     * @param connector|null $connector Connecteur de remplacement, nul pour revenir au vrai.
     */
    public static function override(string $name, ?connector $connector): void {
        if ($connector === null) {
            unset(self::$overrides[$name]);
        } else {
            self::$overrides[$name] = $connector;
        }
    }

    /**
     * État d'un connecteur pour une campagne, sans la réponse gardée en cache.
     *
     * @param int $campaignid Campagne.
     * @param string $name Nom du connecteur.
     * @return \stdClass
     */
    public static function state(int $campaignid, string $name): \stdClass {
        global $DB;

        $state = $DB->get_record('ose_connector_state', ['campaignid' => $campaignid, 'connector' => $name], 'id, campaignid,
            connector, timecached, timesuccess, timefailure, failuremessage, usedcache, batchid, batchhash, options');
        return $state ?: (object) ['id' => 0, 'campaignid' => $campaignid, 'connector' => $name, 'timecached' => 0,
            'timesuccess' => 0, 'timefailure' => 0, 'failuremessage' => '', 'usedcache' => 0, 'batchid' => null,
            'batchhash' => '', 'options' => null];
    }

    /**
     * Enregistre l'état d'un connecteur.
     *
     * @param \stdClass $state État, tel que state() le rend, complété.
     * @return \stdClass
     */
    private static function save_state(\stdClass $state): \stdClass {
        global $DB;

        $state->timemodified = time();
        $state->failuremessage = \core_text::substr((string) $state->failuremessage, 0, 255);
        if ($state->id) {
            $DB->update_record('ose_connector_state', $state);
        } else {
            unset($state->id);
            $state->id = $DB->insert_record('ose_connector_state', $state);
        }
        return $state;
    }

    /**
     * Réglages d'un connecteur propres à la campagne.
     *
     * @param int $campaignid Campagne.
     * @param string $name Nom du connecteur.
     * @return array
     */
    public static function options(int $campaignid, string $name): array {
        return (array) json_decode((string) self::state($campaignid, $name)->options, true);
    }

    /**
     * Enregistre les réglages d'un connecteur propres à la campagne.
     *
     * @param int $campaignid Campagne.
     * @param string $name Nom du connecteur.
     * @param array $options Réglages.
     */
    public static function set_options(int $campaignid, string $name, array $options): void {
        $state = self::state($campaignid, $name);
        $state->options = json_encode($options, JSON_UNESCAPED_UNICODE);
        self::save_state($state);
    }

    /**
     * Modifie les réglages d'un connecteur sous verrou : ils sont relus une fois le verrou pris,
     * si bien que deux modifications simultanées (deux décisions HAL, par exemple) s'ajoutent au
     * lieu que la seconde efface la première. Le verrou est tenu jusqu'à la validation de la
     * transaction où la modification s'écrit.
     *
     * @param int $campaignid Campagne.
     * @param string $name Nom du connecteur.
     * @param callable $change fonction(array $options): ?array, qui rend les réglages modifiés, ou nul
     *      pour ne rien écrire ; elle peut écrire autre chose en base, dans la même transaction.
     * @return array|null Réglages enregistrés, nul si la fonction n'a rien voulu écrire.
     */
    public static function update_options(int $campaignid, string $name, callable $change): ?array {
        global $DB;

        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_connector')
            ->get_lock('options_' . $campaignid . '_' . $name, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                $options = $change(self::options($campaignid, $name));
                if ($options !== null) {
                    self::set_options($campaignid, $name, $options);
                }
                $transaction->allow_commit();
            } catch (\Throwable $error) {
                $transaction->rollback($error);
            }
        } finally {
            $lock->release();
        }
        return $options;
    }

    /**
     * Copie dans une nouvelle campagne les réglages des connecteurs d'une autre. Seuls les
     * réglages passent d'une année à l'autre, jamais l'état des synchronisations (cache, lot,
     * dates) : la nouvelle campagne commence sans lot. Un connecteur dont les réglages désignent
     * des agents ou des dates les transpose lui-même (carries_options). À appeler dans la
     * transaction qui crée la campagne.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @param int[] $agentmap Ancien identifiant d'agent => nouvel identifiant.
     * @return int Nombre de connecteurs dont les réglages ont été copiés.
     */
    public static function copy_options(\stdClass $campaign, \stdClass $previous, array $agentmap = []): int {
        global $DB;

        $count = 0;
        $states = $DB->get_records_select(
            'ose_connector_state',
            'campaignid = :campaignid AND options IS NOT NULL',
            ['campaignid' => $previous->id],
            'id',
            'id, connector, options'
        );
        foreach ($states as $state) {
            $name = (string) $state->connector;
            $options = (array) json_decode((string) $state->options, true);
            if (isset(self::CONNECTORS[$name]) || isset(self::$overrides[$name])) {
                $connector = self::get($name);
                if ($connector instanceof carries_options) {
                    $options = $connector->carry_options($options, $campaign, $previous, $agentmap);
                }
            }
            if (!$options) {
                continue;
            }
            self::set_options((int) $campaign->id, $name, $options);
            $count++;
        }
        return $count;
    }

    /**
     * État à afficher.
     *
     * @param connector $connector Connecteur.
     * @param \stdClass $state État enregistré.
     * @return string « notconfigured », « never », « ok », « cache » ou « failed ».
     */
    public static function status(connector $connector, \stdClass $state): string {
        if (!$connector->is_configured()) {
            return 'notconfigured';
        }
        if ($state->usedcache) {
            return 'cache';
        }
        if ($state->timefailure > $state->timesuccess) {
            return 'failed';
        }
        return $state->timesuccess ? 'ok' : 'never';
    }

    /**
     * Source attendue qui reçoit les lots d'un connecteur, créée au besoin.
     *
     * @param \stdClass $campaign Campagne.
     * @param connector $connector Connecteur.
     * @return \stdClass
     */
    public static function sourcedef(\stdClass $campaign, connector $connector): \stdClass {
        global $DB;

        $code = $connector->source_type();
        $defs = $DB->get_records('ose_source_def', ['campaignid' => $campaign->id, 'sourcetype' => $code], 'id ASC', '*', 0, 1);
        if ($defs) {
            return reset($defs);
        }
        $now = time();
        $id = $DB->insert_record('ose_source_def', (object) ['campaignid' => $campaign->id, 'sourcetype' => $code,
            'title' => get_string('connector:' . $connector->name(), 'mod_ose'), 'depositorid' => null, 'deptid' => null,
            'duedate' => 0, 'mandatory' => 0, 'sortorder' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        return $DB->get_record('ose_source_def', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Synchronise un connecteur pour une campagne.
     *
     * @param string $name Nom du connecteur.
     * @param \stdClass $campaign Campagne.
     * @param int $userid Personne au nom de qui le lot est créé.
     * @return \stdClass result (RESULT_*), usedcache (bool), batchid, message (échec du service, vide sinon),
     *                   snapshot (count, unmatched, ignored) pour un connecteur qui lit un autre module.
     */
    public static function run(string $name, \stdClass $campaign, int $userid): \stdClass {
        global $DB;

        $connector = self::get($name);
        campaign_manager::require_not_closed($campaign);
        if (!$connector->is_configured() || $connector->source_type() === null) {
            throw new connector_exception('notconfigured');
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_connector')->get_lock($name . '_' . $campaign->id, 10);
        if (!$lock) {
            throw new \moodle_exception('error:locktimeout', 'mod_ose');
        }
        try {
            $state = self::state((int) $campaign->id, $name);
            $result = (object) ['result' => self::RESULT_CREATED, 'usedcache' => false, 'batchid' => null, 'message' => '',
                'snapshot' => null];
            $now = time();
            try {
                $raw = $connector->fetch($campaign);
                // Une réponse n'est gardée que si elle se lit : le cache ne contient jamais que du valide.
                $rows = $connector->map($raw, $campaign);
                $state->cache = $raw;
                $state->timecached = $now;
                $state->timesuccess = $now;
                $state->usedcache = 0;
                if ($connector instanceof activity_connector) {
                    // Instantané daté, relu par les autres modules : seulement d'une lecture fraîche.
                    $transaction = $DB->start_delegated_transaction();
                    $result->snapshot = $connector->snapshot($campaign, $raw, $now);
                    $transaction->allow_commit();
                }
            } catch (connector_exception $failure) {
                $result->message = $failure->getMessage();
                $state->timefailure = $now;
                $state->failuremessage = $result->message;
                $cache = $state->id ? $DB->get_field('ose_connector_state', 'cache', ['id' => $state->id]) : null;
                if ($cache === null || $cache === false || $cache === '') {
                    $state->usedcache = 0;
                    self::save_state($state);
                    self::record($campaign, $name, self::RESULT_FAILED, $result);
                    $result->result = self::RESULT_FAILED;
                    return $result;
                }
                $rows = $connector->map($cache, $campaign);
                $state->usedcache = 1;
                $result->usedcache = true;
            }

            $sourcedef = self::sourcedef($campaign, $connector);
            $hash = sha1(json_encode($rows));
            $current = batch_manager::current((int) $sourcedef->id);
            if ($current && (int) $state->batchid === (int) $current->id && $state->batchhash === $hash) {
                // Reprise après une panne, ou service inchangé : le lot en cours dit déjà la même chose.
                $result->result = self::RESULT_UNCHANGED;
                $result->batchid = (int) $current->id;
                self::save_state($state);
            } else {
                // Le lot et l'état du connecteur s'écrivent ensemble : une panne ne laisse ni l'un sans l'autre.
                $transaction = $DB->start_delegated_transaction();
                $draft = batch_manager::create_draft($sourcedef, $userid, batch_manager::ORIGIN_CONNECTOR, $name);
                $batch = batch_manager::submit((int) $draft->id, $rows);
                $state->batchid = (int) $batch->id;
                $state->batchhash = $hash;
                self::save_state($state);
                $transaction->allow_commit();
                $result->batchid = (int) $batch->id;
            }
            self::record($campaign, $name, $result->result, $result);
            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Journal et événement d'une synchronisation.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $name Nom du connecteur.
     * @param string $outcome RESULT_*.
     * @param \stdClass $result Résultat.
     */
    private static function record(\stdClass $campaign, string $name, string $outcome, \stdClass $result): void {
        $details = ['connector' => $name, 'result' => $outcome, 'usedcache' => (int) $result->usedcache,
            'batchid' => $result->batchid, 'message' => $result->message];
        if (!empty($result->snapshot)) {
            $details['snapshot'] = $result->snapshot;
        }
        journal::add($campaign->oseid, $campaign->id, 'connector_synchronised', 'campaign', $campaign->id, $details);
        \mod_ose\event\connector_synchronised::create([
            'objectid' => $campaign->id,
            'context' => campaign_manager::context($campaign->oseid),
            'other' => ['label' => $campaign->label, 'connector' => $name, 'result' => $outcome,
                'usedcache' => (int) $result->usedcache],
        ])->trigger();
    }

    /**
     * Synchronisation planifiée : toutes les campagnes en cours de collecte ou de contrôle.
     *
     * @param string $name Nom du connecteur.
     * @return string[] Compte rendu, une ligne par campagne.
     */
    public static function run_scheduled(string $name): array {
        global $DB;

        $report = [];
        if (!self::get($name)->is_configured()) {
            return $report;
        }
        $campaigns = $DB->get_records_list('ose_campaign', 'state', [campaign_manager::STATE_COLLECTE,
            campaign_manager::STATE_CONTROLE], 'id ASC');
        foreach ($campaigns as $campaign) {
            try {
                $result = self::run($name, $campaign, (int) get_admin()->id);
                $report[] = $campaign->label . ' : ' . $result->result . ($result->usedcache ? ' (cache)' : '');
            } catch (\moodle_exception $error) {
                // Une campagne en échec n'empêche pas les suivantes.
                $report[] = $campaign->label . ' : ' . $error->getMessage();
            }
        }
        return $report;
    }

    /**
     * Supprime l'état des connecteurs d'une campagne.
     *
     * @param int $campaignid Campagne.
     */
    public static function delete_campaign(int $campaignid): void {
        global $DB;

        $DB->delete_records('ose_connector_state', ['campaignid' => $campaignid]);
        $DB->delete_records('ose_hp_rule', ['campaignid' => $campaignid]);
    }
}
