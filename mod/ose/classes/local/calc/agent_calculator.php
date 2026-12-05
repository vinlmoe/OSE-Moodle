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

/**
 * Calculs à l'échelle d'un agent : ce que les formules peuvent lire de lui, et ses indicateurs
 * de synthèse dans l'ordre du paramétrage.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class agent_calculator {
    /** Attributs de l'agent lisibles par une formule : identifiant de formule => champ de ose_agent. */
    const ATTRIBUTES = [
        'statut' => 'status',
        'campus' => 'campus',
        'corps' => 'corps',
        'quotite' => 'quota',
        'temps_partiel' => 'parttime',
        'entree_janvier' => 'januaryentry',
        'en_conge' => 'onleave',
        'eqtd_conge' => 'leaveeqtd',
    ];

    /** Type de chaque attribut, pour l'analyse des formules. */
    const ATTRIBUTE_TYPES = [
        'statut' => analyser::STRING,
        'campus' => analyser::STRING,
        'corps' => analyser::STRING,
        'quotite' => analyser::NUMBER,
        'temps_partiel' => analyser::BOOL,
        'entree_janvier' => analyser::BOOL,
        'en_conge' => analyser::BOOL,
        'eqtd_conge' => analyser::NUMBER,
    ];

    /** @var array Ordre de calcul des indicateurs, par empreinte de la synthèse. */
    private static $orders = [];

    /**
     * Valeurs qu'une formule lit d'un agent.
     *
     * @param \stdClass|array $agent Ligne de ose_agent, ou valeurs d'exemple.
     * @return array Identifiant de formule => valeur.
     */
    public static function attributes($agent): array {
        $agent = (array) $agent;
        $values = [];
        foreach (self::ATTRIBUTES as $name => $field) {
            $values[$name] = $agent[$field] ?? null;
        }
        // Un agent sans congé n'a pas d'eqTD de congé : zéro, et non une valeur manquante.
        $values['eqtd_conge'] = $values['eqtd_conge'] ?? 0;
        return $values;
    }

    /**
     * Valeurs des variables d'un paramétrage.
     *
     * @param array $content Paramétrage.
     * @return array Identifiant => valeur.
     */
    public static function variables(array $content): array {
        $values = [];
        foreach ($content['variables'] ?? [] as $variable) {
            $values[$variable['id']] = $variable['value'];
        }
        return $values;
    }

    /**
     * Tables d'un paramétrage, par identifiant.
     *
     * @param array $content Paramétrage.
     * @return array
     */
    public static function tables(array $content): array {
        $tables = [];
        foreach ($content['tables'] ?? [] as $table) {
            $tables[$table['id']] = $table;
        }
        return $tables;
    }

    /**
     * Listes de valeurs d'un paramétrage, par identifiant.
     *
     * @param array $content Paramétrage.
     * @return array Identifiant => valeurs.
     */
    public static function lists(array $content): array {
        $lists = [];
        foreach ($content['lists'] ?? [] as $list) {
            $lists[$list['id']] = array_values((array) ($list['values'] ?? []));
        }
        return $lists;
    }

    /**
     * Ordre de calcul des indicateurs de synthèse : chacun après ceux qu'il lit.
     *
     * @param array $content Paramétrage.
     * @return array[] Indicateurs dans l'ordre de calcul ; dans l'ordre du paramétrage s'il y a
     *      une référence circulaire (l'enregistrement l'aurait refusée).
     */
    public static function ordered_synthesis(array $content): array {
        return self::ordered($content, 'synthesis');
    }

    /**
     * Ordre de calcul des formules d'une section : chacune après celles de la section qu'elle lit.
     *
     * @param array $content Paramétrage.
     * @param string $section Section de formules.
     * @return array[] Éléments dans l'ordre de calcul.
     */
    public static function ordered(array $content, string $section): array {
        $items = [];
        foreach ($content[$section] ?? [] as $indicator) {
            $items[(string) $indicator['id']] = $indicator;
        }
        $key = sha1($section . json_encode($items));
        if (!isset(self::$orders[$key])) {
            $parser = new parser();
            $reads = [];
            foreach ($items as $id => $indicator) {
                try {
                    $validation = new validation();
                    $context = analysis_context::untyped([], []);
                    $context->identifiers = array_fill_keys(array_map('mb_strtolower', array_keys($items)), analyser::ANY);
                    (new analyser())->analyse($parser->parse((string) $indicator['formula']), $context, $validation);
                    $reads[$id] = array_intersect($validation->references, array_keys($items));
                } catch (formula_exception $e) {
                    $reads[$id] = [];
                }
            }
            try {
                self::$orders[$key] = order::sort(array_keys($items), $reads);
            } catch (formula_exception $e) {
                self::$orders[$key] = array_keys($items);
            }
        }
        return array_map(static function (string $id) use ($items): array {
            return $items[$id];
        }, self::$orders[$key]);
    }

    /**
     * Calcule les indicateurs de synthèse d'un agent, chacun après ceux qu'il lit.
     *
     * @param evaluator $evaluator Interpréteur.
     * @param array $content Paramétrage.
     * @param \stdClass|array $agent Agent.
     * @param line_source|null $lines Lignes de l'agent pour les agrégats ; sans elles, aucune.
     * @return array Identifiant d'indicateur => valeur, ou nul s'il n'est pas calculable.
     */
    public static function synthesis(evaluator $evaluator, array $content, $agent, ?line_source $lines = null): array {
        $results = [];
        foreach (self::synthesis_traces($evaluator, $content, $agent, $lines) as $id => $trace) {
            $results[$id] = $trace->error ? null : $trace->value;
        }
        return $results;
    }

    /**
     * Calcule les indicateurs de synthèse d'un agent, avec le détail de chaque calcul.
     *
     * @param evaluator $evaluator Interpréteur.
     * @param array $content Paramétrage.
     * @param \stdClass|array $agent Agent.
     * @param line_source|null $lines Lignes de l'agent pour les agrégats.
     * @return trace[] Identifiant d'indicateur => trace, dans l'ordre du paramétrage.
     */
    public static function synthesis_traces(evaluator $evaluator, array $content, $agent, ?line_source $lines = null): array {
        $values = self::variables($content) + self::attributes($agent);
        $tables = self::tables($content);
        $lists = self::lists($content);
        $traces = [];
        foreach (self::ordered_synthesis($content) as $indicator) {
            $trace = $evaluator->trace((string) $indicator['formula'], new scope($values, $tables, $lists, $lines));
            $trace->label = (string) ($indicator['label'] ?? $indicator['id']);
            $traces[$indicator['id']] = $trace;
            $values[$indicator['id']] = $trace->error ? null : ($trace->exact ?? $trace->value);
        }
        $ordered = [];
        foreach ($content['synthesis'] ?? [] as $indicator) {
            $ordered[$indicator['id']] = $traces[$indicator['id']];
        }
        return $ordered;
    }

    /**
     * Simule un changement de paramétrage sur une campagne : combien de résultats il déplace.
     *
     * Seuls les indicateurs de synthèse calculables entrent dans le compte ; ceux qui dépendent
     * de lignes de déclaration les rejoindront quand elles existeront.
     *
     * @param evaluator $evaluator Interpréteur.
     * @param int $campaignid Campagne.
     * @param array $old Paramétrage en vigueur.
     * @param array $new Paramétrage envisagé.
     * @return \stdClass agents, agentschanged, lineschanged, valueschanged, totaldiff.
     */
    public static function simulate(evaluator $evaluator, int $campaignid, array $old, array $new): \stdClass {
        global $DB;

        $report = (object) ['agents' => 0, 'agentschanged' => 0, 'lineschanged' => 0, 'valueschanged' => 0, 'totaldiff' => 0.0];
        $agents = $DB->get_recordset('ose_agent', ['campaignid' => $campaignid, 'included' => 1]);
        foreach ($agents as $agent) {
            $report->agents++;
            $before = self::synthesis($evaluator, $old, $agent);
            $after = self::synthesis($evaluator, $new, $agent);
            $changed = false;
            foreach ($after + $before as $id => $unused) {
                $from = $before[$id] ?? null;
                $to = $after[$id] ?? null;
                if (is_numeric($from) || is_numeric($to)) {
                    $diff = round((float) $to - (float) $from, 4);
                    if ($diff != 0) {
                        $report->valueschanged++;
                        $report->totaldiff += $diff;
                        $changed = true;
                    }
                }
            }
            $report->agentschanged += $changed ? 1 : 0;
        }
        $agents->close();
        $report->totaldiff = round($report->totaldiff, 4);
        return $report;
    }
}
