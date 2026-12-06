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

namespace mod_ose\local\calc;

use mod_ose\local\declaration\line_rules;
use mod_ose\local\prefill\settings;

/**
 * Exécution du paramétrage d'une campagne : eqTD de chaque ligne (formule de sa rubrique), puis,
 * pour un agent, plafonds de rubrique et indicateurs de synthèse, pour le réalisé et pour le
 * prévisionnel.
 *
 * Le moteur ne calcule qu'à partir des valeurs saisies ou confirmées : aucune règle
 * particulière (P1 à P5) n'y est exécutée. Les repères du paramétrage se calculent à la demande,
 * pour affichage seulement.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_calculator {
    /** Jeu calculé sur l'initiale publiée. */
    const KIND_INITIAL = 'initial';

    /** Jeu calculé sur la déclaration de l'agent. */
    const KIND_DECLARED = 'declared';

    /** Jeu calculé sur la déclaration validée. */
    const KIND_VALIDATED = 'validated';

    /** Les trois jeux, jamais confondus. */
    const KINDS = [self::KIND_INITIAL, self::KIND_DECLARED, self::KIND_VALIDATED];

    /** Jeux figés à la validation de la campagne, sur la version de paramétrage de ce moment. */
    const FROZEN_KINDS = [self::KIND_INITIAL, self::KIND_VALIDATED];

    /** Réalisé de l'année. */
    const MODE_REALISED = 'realised';

    /** Prévisionnel de l'année suivante. */
    const MODE_FORECAST = 'forecast';

    /** Les deux périodes. */
    const MODES = [self::MODE_REALISED, self::MODE_FORECAST];

    /** Préfixe de l'identifiant d'un résultat de plafond. */
    const CAP_PREFIX = 'cap:';

    /** @var settings Paramétrage. */
    public $settings;

    /** @var line_rules Règles des lignes. */
    public $rules;

    /** @var formula_evaluator Interpréteur. */
    private $evaluator;

    /**
     * Constructeur.
     *
     * @param settings $settings Paramétrage de la campagne.
     */
    public function __construct(settings $settings) {
        $this->settings = $settings;
        $this->rules = new line_rules($settings);
        $this->evaluator = $settings->evaluator();
    }

    /**
     * Prépare les lignes d'un agent : valeurs normalisées et eqTD de la ligne, arrondi au
     * dix-millième comme il est enregistré.
     *
     * @param iterable $records Lignes : rubric, data (texte JSON ou tableau), et éventuellement id, ref ;
     *      le jeu validé ajoute circuit (circuit décidé), counted (faux pour une ligne qui ne compte pas)
     *      et retained (vrai pour une ligne validée et non exclue, qui entre dans le bilan).
     * @param \stdClass|array $agent Agent.
     * @return array[] [id, ref, rubric, data, eqtd (decimal|null), circuit, counted, retained].
     */
    public function prepare(iterable $records, $agent): array {
        $lines = [];
        foreach ($records as $record) {
            $record = (object) $record;
            $rubric = (string) $record->rubric;
            if (!$this->settings->rubric($rubric)) {
                continue;
            }
            $data = is_array($record->data) ? $record->data : (array) json_decode((string) $record->data, true);
            $data = $this->settings->fields($rubric, $data) ?? $data;
            $trace = $this->settings->trace($rubric, $data, $agent);
            $eqtd = $trace && !$trace->error && $trace->exact instanceof decimal ? $trace->exact->round() : null;
            $lines[] = ['id' => (int) ($record->id ?? 0), 'ref' => (string) ($record->ref ?? ''), 'rubric' => $rubric,
                'data' => $data, 'eqtd' => $eqtd, 'circuit' => $record->circuit ?? null,
                'counted' => $record->counted ?? null, 'retained' => $record->retained ?? null];
        }
        return $lines;
    }

    /**
     * Calcule un agent sur ses lignes préparées.
     *
     * @param \stdClass|array $agent Agent.
     * @param array[] $lines Lignes préparées (prepare()).
     * @return array Période => ['caps' => [identifiant => trace], 'indicators' => [identifiant => trace],
     *      'lines' => lignes vues par les agrégats].
     */
    public function agent($agent, array $lines): array {
        $result = [];
        foreach (self::MODES as $mode) {
            $result[$mode] = $this->period($agent, $lines, $mode);
        }
        return $result;
    }

    /**
     * Calcule une période : plafonds, puis indicateurs.
     *
     * @param \stdClass|array $agent Agent.
     * @param array[] $lines Lignes préparées.
     * @param string $mode Période.
     * @return array
     */
    private function period($agent, array $lines, string $mode): array {
        $rows = $this->rows($agent, $lines, $mode);
        $caps = $this->caps($agent, $lines, $rows);
        $indicators = agent_calculator::synthesis_traces(
            $this->evaluator,
            $this->settings->content,
            $agent,
            new array_line_source($rows)
        );
        return ['caps' => $caps, 'indicators' => $indicators, 'lines' => $rows];
    }

    /**
     * Lignes telles que les agrégats les lisent pour une période : champs de la ligne et attributs
     * (rubrique, eqTD, compte, à confirmer, circuit). Le banc d'essai des formules les lit aussi,
     * pour qu'un essai sur une ligne réelle voie ce que voit le calcul.
     *
     * @param \stdClass|array $agent Agent.
     * @param array[] $lines Lignes préparées (prepare()).
     * @param string $mode Période.
     * @return array[]
     */
    public function rows($agent, array $lines, string $mode): array {
        $rows = [];
        foreach ($lines as $line) {
            $realised = $mode === self::MODE_REALISED;
            $toconfirm = $realised && $this->rules->to_confirm($line['rubric'], $line['data']);
            $counted = $realised ? !$toconfirm && $this->rules->realised($line['rubric'], $line['data'])
                : $this->rules->forecast($line['rubric'], $line['data']);
            // Le jeu validé dit lui-même qu'une ligne refusée, exclue ou pour information ne compte pas.
            if ($realised && ($line['counted'] ?? null) === false) {
                $counted = false;
            }
            $row = array_change_key_case($line['data'], CASE_LOWER);
            $row[line_attributes::RUBRIC] = $line['rubric'];
            $row[line_attributes::RAW_EQTD] = $line['eqtd'];
            $row[line_attributes::EQTD] = $line['eqtd'];
            $row[line_attributes::COUNTED] = $counted;
            $row[line_attributes::TO_CONFIRM] = $toconfirm;
            $row[line_attributes::CIRCUIT] = ($line['circuit'] ?? null) !== null ? (string) $line['circuit']
                : $this->circuit($line, $agent);
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Valeurs qu'une formule lit sur une ligne : ses champs, les variables, l'agent.
     *
     * @param array $line Ligne préparée.
     * @param \stdClass|array $agent Agent.
     * @param array $extra Valeurs ajoutées.
     * @return scope
     */
    private function line_scope(array $line, $agent, array $extra = []): scope {
        $values = $extra + $line['data'] + $this->settings->variables() + agent_calculator::attributes($agent);
        return new scope($values, $this->settings->tables(), agent_calculator::lists($this->settings->content));
    }

    /**
     * Circuit d'une ligne : le premier circuit du paramétrage dont la condition est vraie.
     *
     * @param array $line Ligne préparée.
     * @param \stdClass|array $agent Agent.
     * @return string Vide si aucun ne convient.
     */
    private function circuit(array $line, $agent): string {
        foreach ($this->settings->content['circuits'] ?? [] as $circuit) {
            $trace = $this->evaluator->trace((string) $circuit['formula'], $this->line_scope($line, $agent));
            if (!$trace->error && $trace->value) {
                return (string) $circuit['id'];
            }
        }
        return '';
    }

    /**
     * Plafonds de rubrique de l'agent. Les lignes d'un plafond dépassé gardent leur eqTD de
     * ligne ; leur eqTD retenu (celui que lisent les agrégats) est réduit en proportion, de sorte
     * que leur somme soit le total plafonné.
     *
     * @param \stdClass|array $agent Agent.
     * @param array[] $lines Lignes préparées.
     * @param array[] $rows Lignes vues par les agrégats, modifiées.
     * @return trace[] cap:rubrique:plafond => trace du plafond.
     */
    private function caps($agent, array $lines, array &$rows): array {
        $traces = [];
        foreach ($this->settings->rubrics() as $rubric) {
            $caps = $rubric['caps'] ?? [];
            if (!$caps) {
                continue;
            }
            $groups = [];
            foreach ($lines as $index => $line) {
                if ($line['rubric'] !== $rubric['id'] || !$rows[$index][line_attributes::COUNTED] || $line['eqtd'] === null) {
                    continue;
                }
                foreach ($caps as $cap) {
                    $condition = trim((string) ($cap['condition'] ?? ''));
                    $trace = $condition === '' ? null : $this->evaluator->trace($condition, $this->line_scope($line, $agent));
                    if ($condition === '' || (!$trace->error && $trace->value)) {
                        $groups[$cap['id']][] = $index;
                        break;
                    }
                }
            }
            foreach ($caps as $cap) {
                $members = $groups[$cap['id']] ?? [];
                $total = decimal::zero();
                foreach ($members as $index) {
                    $total = $total->add($lines[$index]['eqtd']);
                }
                $scope = new scope(
                    [\mod_ose\local\config\config_validator::CAP_TOTAL => $total] + $this->settings->variables()
                    + agent_calculator::attributes($agent),
                    $this->settings->tables(),
                    agent_calculator::lists($this->settings->content)
                );
                $trace = $this->evaluator->trace((string) $cap['formula'], $scope);
                $trace->label = (string) ($cap['label'] ?? $cap['id']);
                $traces[self::CAP_PREFIX . $rubric['id'] . ':' . $cap['id']] = $trace;
                if ($trace->error || !$trace->exact instanceof decimal || $total->is_zero()) {
                    continue;
                }
                if ($trace->exact->cmp($total) < 0) {
                    $ratio = $trace->exact->div($total);
                    foreach ($members as $index) {
                        $rows[$index][line_attributes::EQTD] = $lines[$index]['eqtd']->mul($ratio);
                    }
                }
            }
        }
        return $traces;
    }

    /**
     * Repères du paramétrage pour un agent (congé, surcharge…), sur son réalisé : affichés à
     * titre d'aide, jamais appliqués.
     *
     * @param \stdClass|array $agent Agent.
     * @param array[] $lines Lignes préparées.
     * @return trace[] Identifiant => trace.
     */
    public function hints($agent, array $lines): array {
        $rows = $this->period($agent, $lines, self::MODE_REALISED)['lines'];
        $values = $this->settings->variables() + agent_calculator::attributes($agent);
        $scope = new scope(
            $values,
            $this->settings->tables(),
            agent_calculator::lists($this->settings->content),
            new array_line_source($rows)
        );
        $traces = [];
        foreach ($this->settings->content['hints'] ?? [] as $hint) {
            $trace = $this->evaluator->trace((string) $hint['formula'], $scope);
            $trace->label = (string) ($hint['label'] ?? $hint['id']);
            $traces[$hint['id']] = $trace;
        }
        return $traces;
    }

    /**
     * Résultats à enregistrer : valeur arrondie au dix-millième ou raison de l'absence.
     *
     * @param array $computed Résultat de agent().
     * @return array Période => [identifiant => ['value' => string|null, 'error' => string|null]].
     */
    public static function results(array $computed): array {
        $results = [];
        foreach ($computed as $mode => $period) {
            foreach ($period['caps'] + $period['indicators'] as $id => $trace) {
                $results[$mode][$id] = self::result($trace);
            }
        }
        return $results;
    }

    /**
     * Résultat d'une trace.
     *
     * @param trace $trace Trace.
     * @return array ['value' => string|null, 'error' => string|null].
     */
    public static function result(trace $trace): array {
        if ($trace->error) {
            return ['value' => null, 'error' => json_encode(['key' => $trace->error->errorkey,
                'subject' => $trace->error->subject, 'pos' => $trace->error->position])];
        }
        if ($trace->decimal !== null) {
            return ['value' => $trace->decimal, 'error' => null];
        }
        // Un indicateur qui n'est pas un nombre (oui/non, texte) s'enregistre comme 1 ou 0, ou vide.
        if (is_bool($trace->value)) {
            return ['value' => $trace->value ? '1.0000' : '0.0000', 'error' => null];
        }
        return ['value' => null, 'error' => null];
    }

    /**
     * Message d'un résultat non calculable, dans la langue du lecteur.
     *
     * @param string|null $error Erreur enregistrée.
     * @return string
     */
    public static function error_message(?string $error): string {
        $decoded = $error ? json_decode($error, true) : null;
        if (!is_array($decoded) || empty($decoded['key'])) {
            return '';
        }
        return (new formula_exception(
            (string) $decoded['key'],
            (string) ($decoded['subject'] ?? ''),
            (int) ($decoded['pos'] ?? 0)
        ))->get_message();
    }
}
