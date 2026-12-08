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

namespace mod_ose\local\matching;

/**
 * Rapprochement des noms : toutes les sources désignent les personnes par du texte libre, ce
 * service retrouve l'agent de la campagne qu'un tel texte désigne.
 *
 * Ordre de recherche : alias de la campagne, puis « nom prénom » dans n'importe quel ordre, puis
 * nom d'usage court, puis nom de famille seul s'il est unique. Un nom non reconnu rejoint la
 * file des noms à rapprocher, où le gestionnaire tranche ; sa décision devient un alias.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class name_matcher {
    /** Le nom désigne un agent de la campagne. */
    const OUTCOME_AGENT = 'agent';
    /** Le nom désigne un intervenant extérieur : hors périmètre. */
    const OUTCOME_EXTERNAL = 'external';
    /** Le nom est à ignorer. */
    const OUTCOME_IGNORE = 'ignore';
    /** Le nom n'est pas reconnu. */
    const OUTCOME_UNMATCHED = 'unmatched';

    /** Nom en attente de décision. */
    const STATUS_PENDING = 'pending';
    /** Nom sur lequel le gestionnaire a tranché. */
    const STATUS_RESOLVED = 'resolved';

    /** Civilités et titres retirés du nom avant comparaison. */
    const TITLES = ['M', 'MME', 'MLLE', 'DR', 'PR', 'PROF'];

    /** Nombre maximal de propositions faites pour un nom non reconnu. */
    const MAX_PROPOSALS = 5;

    /** Distance d'édition maximale d'une proposition. */
    const MAX_DISTANCE = 3;

    /** @var int Campagne. */
    private $campaignid;

    /** @var \stdClass[]|null Agents de la campagne, chargés à la première recherche. */
    private $agents = null;

    /** @var array Clé « mots triés » de « nom prénom » => identifiants d'agent. */
    private $byfullname = [];

    /** @var array Nom d'usage court normalisé => identifiants d'agent. */
    private $byshortname = [];

    /** @var array Nom de famille normalisé => identifiants d'agent. */
    private $bylastname = [];

    /** @var \stdClass[] Alias de la campagne, par clé normalisée. */
    private $aliases = [];

    /**
     * Constructeur.
     *
     * @param int $campaignid Campagne.
     */
    public function __construct(int $campaignid) {
        $this->campaignid = $campaignid;
    }

    /**
     * Normalise un nom : sans accents, en majuscules, ponctuation changée en espaces, espaces
     * réduits, civilités retirées.
     *
     * @param string $name Nom tel qu'il est écrit.
     * @return string
     */
    public static function normalise(string $name): string {
        $name = strtr($name, ['œ' => 'oe', 'Œ' => 'OE', 'æ' => 'ae', 'Æ' => 'AE', 'ß' => 'ss', 'ø' => 'o', 'Ø' => 'O',
            'ł' => 'l', 'Ł' => 'L', 'đ' => 'd', 'Đ' => 'D']);
        $name = \Normalizer::normalize($name, \Normalizer::FORM_D);
        $name = preg_replace('/\p{Mn}+/u', '', $name);
        $name = mb_strtoupper($name);
        $name = preg_replace('/[^A-Z0-9]+/', ' ', $name);
        $words = array_filter(explode(' ', $name), static function (string $word): bool {
            return $word !== '' && !in_array($word, self::TITLES, true);
        });
        return implode(' ', $words);
    }

    /**
     * Clé « mots triés » d'un nom : la même que l'on écrive le nom avant ou après le prénom.
     *
     * @param string $name Nom tel qu'il est écrit.
     * @return string
     */
    public static function sorted_key(string $name): string {
        $words = explode(' ', self::normalise($name));
        sort($words, SORT_STRING);
        return implode(' ', $words);
    }

    /**
     * Sépare les personnes d'une cellule qui en nomme plusieurs (virgule, ou « et »).
     *
     * @param string $raw Contenu de la cellule.
     * @return string[] Un nom par personne.
     */
    public static function split(string $raw): array {
        $parts = preg_split('/\s*,\s*|\s+et\s+/iu', $raw);
        return array_values(array_filter(array_map('trim', $parts), static function (string $part): bool {
            return self::normalise($part) !== '';
        }));
    }

    /**
     * Cherche l'agent qu'un nom désigne.
     *
     * @param string $name Nom d'une seule personne.
     * @return \stdClass outcome (constante OUTCOME_*), agentid (ou nul), via (alias, fullname, shortname, lastname ou vide).
     */
    public function match(string $name): \stdClass {
        $this->load();
        $normalised = self::normalise($name);
        $key = self::sorted_key($name);

        // L'alias est interrogé en premier : c'est une décision du gestionnaire, elle l'emporte.
        foreach (array_unique([$normalised, $key]) as $aliaskey) {
            if (isset($this->aliases[$aliaskey])) {
                $alias = $this->aliases[$aliaskey];
                return (object) ['outcome' => $alias->outcome, 'agentid' => $alias->agentid ? (int) $alias->agentid : null,
                    'via' => 'alias'];
            }
        }
        foreach (
            ['fullname' => [$this->byfullname, $key], 'shortname' => [$this->byshortname, $normalised],
                'lastname' => [$this->bylastname, $normalised]] as $via => [$index, $lookup]
        ) {
            // Un nom porté par deux agents ne désigne personne : au gestionnaire de trancher.
            if ($lookup !== '' && isset($index[$lookup]) && count($index[$lookup]) === 1) {
                return (object) ['outcome' => self::OUTCOME_AGENT, 'agentid' => $index[$lookup][0], 'via' => $via];
            }
        }
        return (object) ['outcome' => self::OUTCOME_UNMATCHED, 'agentid' => null, 'via' => ''];
    }

    /**
     * Rapproche une cellule qui peut nommer plusieurs personnes. Chaque nom non reconnu rejoint
     * la file des noms à rapprocher, avec la source et la ligne qui le portent.
     *
     * @param string $raw Contenu de la cellule.
     * @param string $source Source d'où vient la ligne.
     * @param string $lineref Identifiant de la ligne dans la source.
     * @return \stdClass[] Un résultat par personne : name, outcome, agentid, via, cointervention.
     */
    public function match_line(string $raw, string $source = '', string $lineref = ''): array {
        $names = self::split($raw);
        $results = [];
        foreach ($names as $name) {
            $result = $this->match($name);
            $result->name = $name;
            $result->cointervention = count($names) > 1;
            if ($result->outcome === self::OUTCOME_UNMATCHED) {
                $this->queue($name, $source, $lineref);
            }
            $results[] = $result;
        }
        return $results;
    }

    /**
     * Inscrit un nom dans la file des noms à rapprocher, ou ajoute la ligne à son inscription.
     *
     * @param string $name Nom tel qu'il est écrit.
     * @param string $source Source.
     * @param string $lineref Identifiant de la ligne dans la source.
     * @return int Identifiant de l'inscription.
     */
    public function queue(string $name, string $source = '', string $lineref = ''): int {
        global $DB;

        $key = self::sorted_key($name);
        $now = time();
        $existing = $DB->get_record('ose_unmatched', ['campaignid' => $this->campaignid, 'normkey' => $key, 'source' => $source,
            'status' => self::STATUS_PENDING], '*', IGNORE_MULTIPLE);
        if ($existing) {
            $refs = json_decode((string) $existing->linerefs, true) ?: [];
            if ($lineref !== '' && !in_array($lineref, $refs, true)) {
                $refs[] = $lineref;
                $DB->update_record('ose_unmatched', (object) ['id' => $existing->id, 'linerefs' => json_encode($refs),
                    'timemodified' => $now]);
            }
            return (int) $existing->id;
        }
        return (int) $DB->insert_record('ose_unmatched', (object) [
            'campaignid' => $this->campaignid,
            'rawname' => \core_text::substr($name, 0, 255),
            'normkey' => $key,
            'source' => $source,
            'linerefs' => json_encode($lineref !== '' ? [$lineref] : []),
            'status' => self::STATUS_PENDING,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Propositions pour un nom non reconnu : d'abord l'agent dont le nom de famille figure seul
     * dans le nom et n'est porté par personne d'autre, puis les agents dont la clé est proche.
     *
     * @param string $name Nom tel qu'il est écrit.
     * @return array Identifiant d'agent => distance d'édition (0 pour un nom de famille exact).
     */
    public function proposals(string $name): array {
        $this->load();
        $words = explode(' ', self::normalise($name));
        $key = self::sorted_key($name);
        $proposals = [];
        foreach ($this->bylastname as $lastname => $ids) {
            if (count($ids) === 1 && $lastname !== '' && !array_diff(explode(' ', $lastname), $words)) {
                $proposals[$ids[0]] = 0;
            }
        }
        $near = [];
        foreach ($this->byfullname as $agentkey => $ids) {
            $distance = levenshtein($key, $agentkey);
            if ($distance <= self::MAX_DISTANCE) {
                foreach ($ids as $id) {
                    $near[$id] = $distance;
                }
            }
        }
        asort($near);
        foreach ($near as $id => $distance) {
            $proposals += [$id => $distance];
        }
        return array_slice($proposals, 0, self::MAX_PROPOSALS, true);
    }

    /**
     * Applique la décision du gestionnaire sur un nom de la file : elle devient un alias, que
     * toutes les sources réutiliseront, et l'inscription est close.
     *
     * @param int $unmatchedid Inscription dans la file.
     * @param string $outcome OUTCOME_AGENT, OUTCOME_EXTERNAL ou OUTCOME_IGNORE.
     * @param int|null $agentid Agent retenu, pour OUTCOME_AGENT.
     */
    public function resolve(int $unmatchedid, string $outcome, ?int $agentid = null): void {
        global $DB;

        $entry = $DB->get_record('ose_unmatched', ['id' => $unmatchedid, 'campaignid' => $this->campaignid], '*', MUST_EXIST);
        // Deux gestionnaires peuvent trancher le même nom en même temps : l'état est relu sous un
        // verrou propre au nom, et le second est refusé au lieu de remplacer l'alias en silence.
        $resource = 'ose_name_' . $this->campaignid . '_' . sha1($entry->normkey);
        \mod_ose\local\atomic::locked('mod_ose_names', $resource, function () use ($entry, $outcome, $agentid, $DB): void {
            if ($DB->get_field('ose_unmatched', 'status', ['id' => $entry->id]) !== self::STATUS_PENDING) {
                throw new \moodle_exception('error:namealreadyresolved', 'mod_ose');
            }
            $this->set_alias($entry->rawname, $outcome, $agentid);
            // Le même nom peut attendre dans plusieurs sources : la décision vaut pour toutes.
            $DB->set_field('ose_unmatched', 'status', self::STATUS_RESOLVED, ['campaignid' => $this->campaignid,
                'normkey' => $entry->normkey, 'status' => self::STATUS_PENDING]);
            $DB->set_field('ose_unmatched', 'timemodified', time(), ['campaignid' => $this->campaignid,
                'normkey' => $entry->normkey]);
        });
    }

    /**
     * Crée ou remplace un alias.
     *
     * @param string $name Nom tel qu'il est écrit.
     * @param string $outcome OUTCOME_AGENT, OUTCOME_EXTERNAL ou OUTCOME_IGNORE.
     * @param int|null $agentid Agent désigné, pour OUTCOME_AGENT.
     * @return int Identifiant de l'alias.
     */
    public function set_alias(string $name, string $outcome, ?int $agentid = null): int {
        global $DB, $USER;

        if (!in_array($outcome, [self::OUTCOME_AGENT, self::OUTCOME_EXTERNAL, self::OUTCOME_IGNORE], true)) {
            throw new \coding_exception('Unknown alias outcome: ' . $outcome);
        }
        if ($outcome === self::OUTCOME_AGENT) {
            if (!$agentid || !$DB->record_exists('ose_agent', ['id' => $agentid, 'campaignid' => $this->campaignid])) {
                throw new \moodle_exception('error:aliasagentrequired', 'mod_ose');
            }
        } else {
            $agentid = null;
        }
        $key = self::sorted_key($name);
        if ($key === '') {
            throw new \moodle_exception('error:aliasempty', 'mod_ose');
        }
        $record = (object) ['campaignid' => $this->campaignid, 'normkey' => $key, 'outcome' => $outcome, 'agentid' => $agentid,
            'timecreated' => time(), 'usermodified' => $USER->id];
        $existing = $DB->get_record('ose_alias', ['campaignid' => $this->campaignid, 'normkey' => $key]);
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('ose_alias', $record);
        } else {
            $record->id = $DB->insert_record('ose_alias', $record);
        }
        $this->agents = null;
        return (int) $record->id;
    }

    /**
     * Charge les agents et les alias de la campagne, et prépare les index de recherche.
     */
    private function load(): void {
        global $DB;

        if ($this->agents !== null) {
            return;
        }
        $this->agents = $DB->get_records(
            'ose_agent',
            ['campaignid' => $this->campaignid],
            'id',
            'id, lastname, firstname, shortname'
        );
        $this->byfullname = [];
        $this->byshortname = [];
        $this->bylastname = [];
        foreach ($this->agents as $agent) {
            $this->byfullname[self::sorted_key($agent->lastname . ' ' . $agent->firstname)][] = (int) $agent->id;
            $short = self::normalise($agent->shortname);
            if ($short !== '') {
                $this->byshortname[$short][] = (int) $agent->id;
            }
            $this->bylastname[self::normalise($agent->lastname)][] = (int) $agent->id;
        }
        $this->aliases = $DB->get_records('ose_alias', ['campaignid' => $this->campaignid], '', 'normkey, outcome, agentid');
    }
}
