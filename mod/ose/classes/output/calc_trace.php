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

namespace mod_ose\output;

use mod_ose\local\calc\decimal;
use mod_ose\local\calc\trace;
use renderable;
use renderer_base;
use templatable;

/**
 * Détail d'un calcul (gabarit mod_ose/calc_trace) : formule, valeurs substituées, recherches dans
 * les tables, agrégats et résultat, tels que l'interpréteur les a relevés.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calc_trace implements renderable, templatable {
    /** @var trace Trace rendue par l'interpréteur. */
    private $trace;

    /**
     * Constructeur.
     *
     * @param trace $trace Trace rendue par l'interpréteur.
     */
    public function __construct(trace $trace) {
        $this->trace = $trace;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output) {
        $format = static function ($value): string {
            if ($value === null) {
                return get_string('calcempty', 'mod_ose');
            }
            if (is_bool($value)) {
                return get_string($value ? 'yes' : 'no');
            }
            if ($value instanceof decimal || is_float($value) || is_int($value)) {
                return decimal::format($value, 4);
            }
            return (string) $value;
        };
        $substitutions = [];
        foreach ($this->trace->substitutions as $name => $value) {
            $substitutions[] = ['name' => $name, 'value' => $format($value)];
        }
        $lookups = [];
        foreach ($this->trace->lookups as $lookup) {
            $lookups[] = ['table' => $lookup['table'], 'keys' => implode(' ; ', $lookup['keys']), 'found' => $lookup['found'],
                'value' => $format($lookup['value'])];
        }
        $aggregates = [];
        foreach ($this->trace->aggregates as $aggregate) {
            $aggregates[] = ['function' => $aggregate['function'], 'field' => $aggregate['field'],
                'criteria' => $aggregate['criteria'], 'count' => $aggregate['count'],
                'value' => decimal::format($aggregate['value'], 4)];
        }
        return [
            'label' => $this->trace->label !== '' ? format_string($this->trace->label) : '',
            'formula' => $this->trace->formula,
            'hasresult' => !$this->trace->error,
            'result' => $format($this->trace->exact ?? $this->trace->value),
            'error' => $this->trace->error ? $this->trace->error->get_message() : '',
            'substitutions' => $substitutions,
            'lookups' => $lookups,
            'aggregates' => $aggregates,
            'version' => $this->trace->version,
        ];
    }
}
