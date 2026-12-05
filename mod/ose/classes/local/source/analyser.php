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

namespace mod_ose\local\source;

use mod_ose\local\import\table_reader;
use mod_ose\local\matching\name_matcher;

/**
 * Analyse commune à tous les types de source : champs obligatoires, types, listes de valeurs,
 * dates dans l'année universitaire, doublons, rapprochement des noms. Une ligne hors période
 * n'est pas rejetée : elle est isolée et signalée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analyser {
    /** Ligne sans anomalie, rattachée à un agent ou ne désignant personne. */
    const STATUS_OK = 'ok';
    /** Ligne fautive. */
    const STATUS_ANOMALY = 'anomaly';
    /** Ligne dont le nom n'est pas reconnu : elle attend un rapprochement. */
    const STATUS_UNMATCHED = 'unmatched';
    /** Ligne d'un intervenant extérieur. */
    const STATUS_EXTERNAL = 'external';
    /** Ligne d'un nom à ignorer. */
    const STATUS_IGNORED = 'ignored';
    /** Ligne proposée, à vérifier par le gestionnaire : elle n'est jamais retenue d'office. */
    const STATUS_TOCHECK = 'tocheck';

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var source_type Type de source. */
    private $type;

    /** @var name_matcher Rapprochement des noms. */
    private $matcher;

    /** @var \stdClass[] Réattributions de la source, par empreinte de ligne. */
    private $reassigns;

    /**
     * Constructeur.
     *
     * @param \stdClass $campaign Campagne.
     * @param source_type $type Type de source.
     * @param \stdClass[] $reassigns Réattributions à appliquer (ose_line_reassign), par empreinte de ligne.
     */
    public function __construct(\stdClass $campaign, source_type $type, array $reassigns = []) {
        $this->campaign = $campaign;
        $this->type = $type;
        $this->matcher = new name_matcher((int) $campaign->id);
        $this->reassigns = $reassigns;
    }

    /**
     * Empreinte d'une ligne analysée : ses champs et le nom lu, l'ordre des mots du nom n'y
     * comptant pas. Deux lignes de même empreinte sont des doublons ; une réattribution vise
     * une empreinte, et vaut tant que la ligne ne change pas.
     *
     * @param array $data Champs de la ligne.
     * @param string $rawname Nom lu.
     * @return string
     */
    public static function line_key(array $data, string $rawname): string {
        return sha1(json_encode([$data, name_matcher::sorted_key($rawname)]));
    }

    /**
     * Analyse des lignes déposées.
     *
     * @param array $rows Lignes : ['line' => int, 'sheet' => string, 'data' => [champ => texte]].
     * @param string $lineprefix Préfixe des références de ligne ; s'il est donné, les noms non
     *                           reconnus sont inscrits dans la file des noms à rapprocher.
     * @return array Lignes de la campagne : line, sheet, status, agentid, rawname, outofperiod, nodate,
     *               cointervention, linedate, data, messages (string[]), reassignid.
     */
    public function analyse(array $rows, string $lineprefix = ''): array {
        $lines = [];
        $seen = [];
        $this->type->prepare(array_column($rows, 'data'));
        foreach ($rows as $row) {
            [$data, $messages] = $this->check_fields($row['data']);
            foreach ($this->type->expand($data) as $item) {
                $base = $this->dated($item) + ['line' => (int) $row['line'], 'sheet' => (string) ($row['sheet'] ?? '')];
                $base['messages'] = array_merge($messages, $item['messages'], $base['messages']);
                foreach ($this->people($item, $base, $lineprefix) as $line) {
                    // Deux lignes identiques pour la même personne : la seconde est un doublon.
                    $key = self::line_key($line['data'], $line['rawname']);
                    if (isset($seen[$key])) {
                        $line['messages'][] = get_string('sourceanomaly:duplicate', 'mod_ose', $seen[$key]);
                    } else {
                        $seen[$key] = $line['line'];
                    }
                    if ($line['messages'] && $line['status'] === self::STATUS_UNMATCHED) {
                        // Le nom inconnu reste dit, même quand une autre anomalie l'emporte sur l'état.
                        $line['messages'][] = get_string('sourceunmatched', 'mod_ose');
                    }
                    if ($line['messages']) {
                        $line['status'] = self::STATUS_ANOMALY;
                    }
                    foreach ($this->reassigned($line, $key) as $result) {
                        $lines[] = $result;
                    }
                }
            }
        }
        return $lines;
    }

    /**
     * Contrôle chaque champ d'une ligne déposée et le normalise.
     *
     * @param array $raw Champ => texte.
     * @return array [champ => valeur normalisée, anomalies].
     */
    private function check_fields(array $raw): array {
        $data = [];
        $messages = [];
        foreach ($this->type->fields() as $field => $spec) {
            $value = trim((string) ($raw[$field] ?? ''));
            $label = $this->type->label($field);
            $error = (object) ['field' => $label, 'value' => $value];
            if ($value === '') {
                if ($spec['required']) {
                    $messages[] = get_string('sourceanomaly:required', 'mod_ose', $label);
                }
            } else if ($spec['type'] === source_type::NUMBER) {
                $number = table_reader::parse_number($value);
                if ($number === null) {
                    $messages[] = get_string('sourceanomaly:number', 'mod_ose', $error);
                } else {
                    $value = (string) $number;
                }
            } else if ($spec['type'] === source_type::DATE) {
                $time = table_reader::parse_date($value);
                if ($time === null) {
                    $messages[] = get_string('sourceanomaly:date', 'mod_ose', $error);
                } else {
                    $value = userdate($time, '%Y-%m-%d', 99, false);
                }
            } else if ($spec['type'] === source_type::CHOICE) {
                $allowed = $this->type->list_values($spec['list']);
                $found = $allowed === null ? $value : self::find_in_list($value, $allowed);
                if ($found === null) {
                    $messages[] = get_string('sourceanomaly:choice', 'mod_ose', $error);
                } else {
                    $value = $found;
                }
            } else if ($spec['type'] === source_type::BOOL) {
                $bool = self::parse_bool($value);
                if ($bool === null) {
                    $messages[] = get_string('sourceanomaly:bool', 'mod_ose', $error);
                } else {
                    $value = $bool ? '1' : '0';
                }
            }
            $data[$field] = $value;
        }
        return [$data, $messages];
    }

    /**
     * Date d'une ligne : hors période, sans date ou dans l'année universitaire.
     *
     * @param array $item Ligne produite par le type de source.
     * @return array linedate, nodate, outofperiod, messages.
     */
    private function dated(array $item): array {
        $result = ['linedate' => 0, 'nodate' => 0, 'outofperiod' => 0, 'messages' => []];
        $date = (int) table_reader::parse_date((string) ($item['data']['date'] ?? ''));
        if (!$date) {
            if ($item['nodate'] && $this->type->date_optional()) {
                // Date technique : la ligne compte dans l'année, sans jour connu.
                $result['nodate'] = 1;
                $result['linedate'] = (int) $this->campaign->startdate;
            }
            return $result;
        }
        $result['linedate'] = $date;
        $end = (int) table_reader::parse_date((string) ($item['data']['dateend'] ?? ''));
        if ($end && $end < $date) {
            $result['messages'][] = get_string('sourceanomaly:dateorder', 'mod_ose');
        }
        if ($date < $this->campaign->startdate || max($date, $end) > $this->campaign->enddate) {
            $result['outofperiod'] = 1;
        }
        return $result;
    }

    /**
     * Rapproche les noms d'une ligne : une ligne par personne.
     *
     * @param array $item Ligne produite par le type de source.
     * @param array $base Ce que toutes les lignes issues de celle-ci partagent.
     * @param string $lineprefix Préfixe des références de ligne, vide pour une analyse à blanc.
     * @return array Lignes.
     */
    private function people(array $item, array $base, string $lineprefix): array {
        $base += ['status' => self::STATUS_OK, 'agentid' => null, 'rawname' => '', 'cointervention' => 0, 'data' => $item['data']];
        if (!empty($item['agentid'])) {
            // Le type a déjà attribué la ligne : pas de rapprochement par le nom.
            return [['agentid' => (int) $item['agentid'], 'rawname' => (string) $item['name'],
                'status' => $item['status'] ?? self::STATUS_OK] + $base];
        }
        if ($item['name'] === null || trim($item['name']) === '') {
            return [$base];
        }
        $names = name_matcher::split($item['name']);
        $statuses = [name_matcher::OUTCOME_AGENT => self::STATUS_OK, name_matcher::OUTCOME_EXTERNAL => self::STATUS_EXTERNAL,
            name_matcher::OUTCOME_IGNORE => self::STATUS_IGNORED, name_matcher::OUTCOME_UNMATCHED => self::STATUS_UNMATCHED];
        $lines = [];
        foreach ($names as $name) {
            $match = $this->matcher->match($name);
            if ($match->outcome === name_matcher::OUTCOME_UNMATCHED && $lineprefix !== '') {
                $this->matcher->queue($name, $this->type->code(), $lineprefix . $base['line']);
            }
            $lines[] = ['status' => $statuses[$match->outcome], 'agentid' => $match->agentid ?: null, 'rawname' => $name,
                'cointervention' => (int) (count($names) > 1)] + $base;
        }
        return $lines;
    }

    /**
     * Applique la réattribution décidée pour une ligne, s'il y en a une : la ligne passe aux
     * enseignants désignés, ou leur est ajoutée si elle reste aussi à la personne d'origine. À
     * plusieurs, chacun la compte en co-intervention. Une ligne fautive le reste.
     *
     * @param array $line Ligne analysée.
     * @param string $key Son empreinte.
     * @return array Une ligne ou plus.
     */
    private function reassigned(array $line, string $key): array {
        $line['reassignid'] = null;
        $reassign = $this->reassigns[$key] ?? null;
        if (!$reassign) {
            return [$line];
        }
        $targets = line_reassigner::targets($reassign);
        $from = (int) ($line['agentid'] ?? 0);
        $result = [];
        if ($reassign->keepboth) {
            $result[] = $line;
            $targets = array_values(array_diff($targets, [$from]));
        }
        foreach ($targets as $agentid) {
            $moved = ['agentid' => $agentid, 'reassignid' => (int) $reassign->id] + $line;
            if ($moved['status'] !== self::STATUS_ANOMALY) {
                $moved['status'] = self::STATUS_OK;
            }
            $result[] = $moved;
        }
        if (count($result) > 1) {
            // Plusieurs enseignants pour la même ligne : co-intervention pour chacun.
            foreach ($result as &$item) {
                $item['cointervention'] = 1;
            }
            unset($item);
        }
        return $result;
    }

    /**
     * Cherche une valeur dans une liste, sans tenir compte des accents ni de la casse.
     *
     * @param string $value Valeur déposée.
     * @param string[] $allowed Valeurs de la liste.
     * @return string|null La valeur telle que la liste l'écrit, ou nul.
     */
    public static function find_in_list(string $value, array $allowed): ?string {
        $key = table_reader::normalise_header($value);
        foreach ($allowed as $candidate) {
            if (table_reader::normalise_header((string) $candidate) === $key) {
                return (string) $candidate;
            }
        }
        return null;
    }

    /**
     * Lit un oui ou un non.
     *
     * @param string $value Texte de la cellule.
     * @return bool|null Nul si le texte n'est ni l'un ni l'autre.
     */
    public static function parse_bool(string $value): ?bool {
        $key = table_reader::normalise_header($value);
        foreach (['yes' => true, 'no' => false] as $word => $result) {
            if (in_array($key, explode('|', get_string('sourcebool:' . $word, 'mod_ose')), true)) {
                return $result;
            }
        }
        return null;
    }

    /**
     * Compteurs du rapport d'analyse.
     *
     * @param array $rows Lignes déposées.
     * @param array $lines Lignes analysées.
     * @return int[]
     */
    public static function summary(array $rows, array $lines): array {
        $summary = ['rows' => count($rows), 'lines' => count($lines), self::STATUS_OK => 0, self::STATUS_ANOMALY => 0,
            self::STATUS_UNMATCHED => 0, self::STATUS_EXTERNAL => 0, self::STATUS_IGNORED => 0, self::STATUS_TOCHECK => 0,
            'outofperiod' => 0, 'nodate' => 0];
        foreach ($lines as $line) {
            $summary[$line['status']]++;
            $summary['outofperiod'] += (int) $line['outofperiod'];
            $summary['nodate'] += (int) $line['nodate'];
        }
        return $summary;
    }
}
