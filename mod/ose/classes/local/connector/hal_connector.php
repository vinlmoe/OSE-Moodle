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

use mod_ose\local\config\config_manager;
use mod_ose\local\journal;
use mod_ose\local\matching\name_matcher;
use mod_ose\local\source\analyser;
use mod_ose\local\source\c2;

/**
 * Connecteur des publications. Une requête sur la collection de l'établissement donne les
 * articles ; chacun est attribué aux agents dont le nom figure parmi ses auteurs. Une requête
 * par auteur complète le tableau pour les agents restés sans publication : ses résultats sont
 * proposés « à vérifier », jamais ajoutés d'office.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hal_connector implements carries_options, connector {
    /** @var string Champs demandés au service. */
    const FIELDS = 'docid,halId_s,doiId_s,title_s,authFullName_s,journalTitle_s,producedDateY_i,docType_s';

    /** @var int Nombre de résultats demandés pour la collection. */
    const COLLECTION_ROWS = 10000;

    /** @var int Nombre de résultats demandés pour un auteur. */
    const AUTHOR_ROWS = 1000;

    /** @var string Variable du paramétrage : statuts des agents contrôlés par une requête par auteur. */
    const CONTROL_VARIABLE = 'hal_statuts_controle';

    /** Publication proposée puis retenue par le gestionnaire. */
    const DECISION_CONFIRMED = 'confirmed';
    /** Publication proposée puis écartée par le gestionnaire. */
    const DECISION_DISMISSED = 'dismissed';

    /** @var hal_client Client du service. */
    private $client;

    /**
     * Constructeur.
     *
     * @param hal_client|null $client Client du service ; un faux client en test.
     */
    public function __construct(?hal_client $client = null) {
        $this->client = $client ?? new hal_client();
    }

    /**
     * Nom technique du connecteur.
     *
     * @return string
     */
    public function name(): string {
        return 'hal';
    }

    /**
     * Type de source alimenté.
     *
     * @return string
     */
    public function source_type(): ?string {
        return c2::CODE;
    }

    /**
     * Vrai si le service est réglé.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return $this->client->is_configured();
    }

    /**
     * Vérifie que le service répond, en demandant le seul nombre de documents de la collection.
     *
     * @return string
     */
    public function test_connection(): string {
        $payload = json_decode($this->client->search('*:*', [], ['rows' => 0]), true);
        if (!isset($payload['response']['numFound'])) {
            throw new connector_exception('invalid');
        }
        return get_string('connectortest:hal', 'mod_ose', (int) $payload['response']['numFound']);
    }

    /**
     * Date de début des publications demandées pour une campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @return int Secondes UTC.
     */
    public static function start_date(\stdClass $campaign): int {
        $options = sync_manager::options((int) $campaign->id, 'hal');
        if (!empty($options['startdate'])) {
            return (int) $options['startdate'];
        }
        $year = (int) userdate($campaign->startdate, '%Y') - (int) get_config('mod_ose', 'halyearsback');
        return gmmktime(0, 0, 0, 1, 1, $year);
    }

    /**
     * Filtres communs à toutes les requêtes d'une campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @return string[]
     */
    private function filters(\stdClass $campaign): array {
        $filters = ['producedDate_tdate:[' . gmdate('Y-m-d\T00:00:00\Z', self::start_date($campaign)) . ' TO NOW]'];
        $doctype = trim((string) get_config('mod_ose', 'haldoctype'));
        if ($doctype !== '') {
            $filters[] = 'docType_s:' . $doctype;
        }
        return $filters;
    }

    /**
     * Interroge le service : la collection, puis les auteurs à contrôler.
     *
     * @param \stdClass $campaign Campagne.
     * @return string JSON : {"main": réponse brute, "authors": {agent: réponse brute}}.
     */
    public function fetch(\stdClass $campaign): string {
        $filters = $this->filters($campaign);
        $params = ['fl' => self::FIELDS, 'sort' => 'producedDate_tdate desc'];
        $main = $this->client->search('*:*', $filters, $params + ['rows' => self::COLLECTION_ROWS]);
        $docs = self::docs($main);

        $agents = self::agents((int) $campaign->id);
        $options = sync_manager::options((int) $campaign->id, 'hal');
        $always = array_map('intval', (array) ($options['alwaysagents'] ?? []));
        $variable = config_manager::get_item(config_manager::content((int) $campaign->id), 'variables', self::CONTROL_VARIABLE);
        $controlled = array_filter(array_map('trim', explode(',', $variable ? (string) $variable['value'] : '')), 'strlen');

        $authors = [];
        foreach ($agents as $agent) {
            $empty = in_array($agent->status, $controlled, true) && !self::attributed($docs, $agent);
            if (!$empty && !in_array((int) $agent->id, $always, true)) {
                continue;
            }
            $name = str_replace(['"', '\\'], ' ', trim($agent->firstname . ' ' . $agent->lastname));
            $authors[$agent->id] = $this->client->search(
                'authFullName_t:"' . $name . '"',
                $filters,
                $params + ['rows' => self::AUTHOR_ROWS]
            );
            self::docs($authors[$agent->id]);
        }
        return json_encode(['main' => $main, 'authors' => $authors]);
    }

    /**
     * Traduit les réponses en lignes du type C2 : une par publication et par agent.
     *
     * @param string $raw Réponse brute.
     * @param \stdClass $campaign Campagne.
     * @return array
     */
    public function map(string $raw, \stdClass $campaign): array {
        $payload = json_decode($raw, true);
        if (!is_array($payload) || !isset($payload['main']) || !is_string($payload['main'])) {
            throw new connector_exception('invalid');
        }
        $docs = self::docs($payload['main']);
        $agents = self::agents((int) $campaign->id);
        $decisions = (array) (sync_manager::options((int) $campaign->id, 'hal')['decisions'] ?? []);

        $rows = [];
        $seen = [];
        $add = static function (\stdClass $agent, array $doc, bool $tocheck) use (&$rows, &$seen): void {
            // Une même publication peut revenir sous plusieurs fiches : identifiant, DOI ou titre identiques.
            $keys = array_filter(['h:' . $doc['halid'], $doc['doi'] !== '' ? 'd:' . \core_text::strtolower($doc['doi']) : '',
                $doc['title'] !== '' ? 't:' . name_matcher::normalise($doc['title']) : '']);
            foreach ($keys as $key) {
                if (isset($seen[$agent->id][$key])) {
                    return;
                }
            }
            foreach ($keys as $key) {
                $seen[$agent->id][$key] = true;
            }
            $rows[] = ['line' => count($rows) + 1, 'sheet' => '', 'data' => $doc + ['agentid' => (string) $agent->id,
                'agentname' => trim($agent->lastname . ' ' . $agent->firstname), 'tocheck' => $tocheck ? '1' : '0']];
        };
        foreach ($agents as $agent) {
            foreach (self::attributed($docs, $agent) as $doc) {
                $add($agent, $doc, false);
            }
        }
        foreach ((array) ($payload['authors'] ?? []) as $agentid => $response) {
            if (!isset($agents[$agentid])) {
                continue;
            }
            foreach (self::docs((string) $response) as $doc) {
                $decision = $decisions[$agentid][$doc['halid']] ?? '';
                if ($decision !== self::DECISION_DISMISSED) {
                    $add($agents[$agentid], $doc, $decision !== self::DECISION_CONFIRMED);
                }
            }
        }
        return $rows;
    }

    /**
     * Documents d'une réponse, réduits aux champs conservés.
     *
     * @param string $response Réponse brute du service.
     * @return array Liste de [halid, doi, title, authors, journal, year, doctype].
     * @throws connector_exception Si la réponse n'a pas la forme attendue.
     */
    public static function docs(string $response): array {
        $payload = json_decode($response, true);
        if (!is_array($payload) || !isset($payload['response']['docs']) || !is_array($payload['response']['docs'])) {
            throw new connector_exception('invalid');
        }
        $docs = [];
        foreach ($payload['response']['docs'] as $doc) {
            $halid = trim((string) ($doc['halId_s'] ?? ''));
            if ($halid === '') {
                continue;
            }
            $title = $doc['title_s'] ?? '';
            $docs[] = [
                'halid' => $halid,
                'doi' => trim((string) ($doc['doiId_s'] ?? '')),
                'title' => trim((string) (is_array($title) ? reset($title) : $title)),
                'authors' => implode(', ', array_map('strval', (array) ($doc['authFullName_s'] ?? []))),
                'journal' => trim((string) ($doc['journalTitle_s'] ?? '')),
                'year' => (string) ($doc['producedDateY_i'] ?? ''),
                'doctype' => trim((string) ($doc['docType_s'] ?? '')),
            ];
        }
        return $docs;
    }

    /**
     * Agents de la campagne à qui des publications peuvent être attribuées.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[] Indexés par identifiant.
     */
    private static function agents(int $campaignid): array {
        global $DB;

        return $DB->get_records('ose_agent', ['campaignid' => $campaignid, 'included' => 1], 'id ASC', 'id, lastname, firstname,
            status');
    }

    /**
     * Documents dont un auteur est l'agent.
     *
     * @param array $docs Documents.
     * @param \stdClass $agent Agent.
     * @return array
     */
    private static function attributed(array $docs, \stdClass $agent): array {
        return array_values(array_filter($docs, static function (array $doc) use ($agent): bool {
            foreach (explode(', ', $doc['authors']) as $author) {
                if (self::is_author($agent->lastname, $agent->firstname, $author)) {
                    return true;
                }
            }
            return false;
        }));
    }

    /**
     * Vrai si un nom d'auteur désigne l'agent : tous les mots de son nom de famille y figurent,
     * ainsi que son prénom principal ou son initiale.
     *
     * @param string $lastname Nom de famille de l'agent.
     * @param string $firstname Prénom de l'agent.
     * @param string $author Nom d'auteur, tel que l'archive l'écrit.
     * @return bool
     */
    public static function is_author(string $lastname, string $firstname, string $author): bool {
        $words = array_filter(explode(' ', name_matcher::normalise($author)), 'strlen');
        $last = array_filter(explode(' ', name_matcher::normalise($lastname)), 'strlen');
        $first = array_values(array_filter(explode(' ', name_matcher::normalise($firstname)), 'strlen'));
        if (!$last || !$first || array_diff($last, $words)) {
            return false;
        }
        // Le prénom se cherche hors des mots du nom : « Martin Martin » ne suffit pas pour « Martin Paul ».
        $rest = $words;
        foreach ($last as $word) {
            unset($rest[array_search($word, $rest)]);
        }
        return in_array($first[0], $rest, true) || in_array(substr($first[0], 0, 1), $rest, true);
    }

    /**
     * Décision du gestionnaire sur une publication proposée « à vérifier ». Elle est mémorisée :
     * la synchronisation suivante ne la repose pas.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $lineid Ligne du lot.
     * @param string $decision DECISION_*.
     */
    public static function decide(\stdClass $campaign, int $lineid, string $decision): void {
        global $DB;

        \mod_ose\local\campaign_manager::require_not_closed($campaign);
        if (!in_array($decision, [self::DECISION_CONFIRMED, self::DECISION_DISMISSED], true)) {
            throw new \coding_exception('Unknown decision.');
        }
        $params = ['id' => $lineid, 'campaignid' => $campaign->id, 'sourcetype' => c2::CODE,
            'status' => analyser::STATUS_TOCHECK];
        $DB->get_record('ose_source_line', $params, 'id', MUST_EXIST);
        // Les décisions sont gardées dans les réglages du connecteur, un seul texte JSON : elles
        // sont relues et réécrites sous verrou, dans la transaction, pour que deux décisions
        // prises en même temps s'ajoutent. La ligne est relue sous le même verrou : tranchée
        // entre-temps par un autre gestionnaire, elle n'est plus « à vérifier » et rien n'est écrit.
        $written = sync_manager::update_options((int) $campaign->id, 'hal', static function (array $options) use (
            $campaign,
            $params,
            $decision
        ): ?array {
            global $DB;

            $line = $DB->get_record('ose_source_line', $params);
            if (!$line) {
                return null;
            }
            $data = (array) json_decode((string) $line->data, true);
            $options['decisions'][(int) $line->agentid][$data['halid']] = $decision;
            $data['tocheck'] = '0';
            $DB->update_record('ose_source_line', (object) ['id' => $line->id, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'status' => $decision === self::DECISION_CONFIRMED ? analyser::STATUS_OK : analyser::STATUS_IGNORED]);
            journal::add($campaign->oseid, $campaign->id, 'hal_publication_' . $decision, 'source_line', $line->id, [
                'halid' => $data['halid'], 'agentid' => (int) $line->agentid]);
            return $options;
        });
        if ($written === null) {
            throw new \moodle_exception('error:haldecided', 'mod_ose');
        }
    }

    /**
     * Réglages repris dans la campagne suivante : les agents toujours interrogés et les décisions
     * sur les publications suivent les agents repris (une publication jugée l'an passé ne se
     * rejuge pas) ; la date de début se décale de l'écart entre les deux campagnes.
     *
     * @param array $options Réglages de la campagne reprise.
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @param int[] $agentmap Ancien identifiant d'agent => nouvel identifiant.
     * @return array
     */
    public function carry_options(array $options, \stdClass $campaign, \stdClass $previous, array $agentmap): array {
        $carried = [];
        if (!empty($options['startdate'])) {
            $carried['startdate'] = (int) $options['startdate'] + (int) $campaign->startdate - (int) $previous->startdate;
        }
        $always = [];
        foreach ((array) ($options['alwaysagents'] ?? []) as $agentid) {
            if (isset($agentmap[(int) $agentid])) {
                $always[] = $agentmap[(int) $agentid];
            }
        }
        if ($always) {
            $carried['alwaysagents'] = $always;
        }
        foreach ((array) ($options['decisions'] ?? []) as $agentid => $decisions) {
            if (isset($agentmap[(int) $agentid])) {
                $carried['decisions'][$agentmap[(int) $agentid]] = $decisions;
            }
        }
        // Les autres réglages ne désignent ni agent ni date : ils passent tels quels.
        return $carried + array_diff_key($options, array_flip(['startdate', 'alwaysagents', 'decisions']));
    }
}
