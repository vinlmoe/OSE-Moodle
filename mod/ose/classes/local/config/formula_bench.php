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

namespace mod_ose\local\config;

use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\array_line_source;
use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\scope;
use mod_ose\local\prefill\settings;

/**
 * Banc d'essai des formules : valeurs d'exemple, et essai sur une ligne réelle.
 *
 * Sur une ligne réelle, les données de l'agent et les champs de la ligne sont recopiés dans les
 * valeurs d'exemple, que l'utilisateur peut ensuite modifier ; les agrégats (SOMME, NOMBRE,
 * SOMME_SI) lisent les lignes de l'agent telles que le calcul du réalisé les voit. Le tout avec le
 * brouillon du paramétrage, pour essayer une règle avant de l'enregistrer.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_bench {
    /** Séparateur d'une valeur d'exemple : « identifiant = valeur ». */
    const SEPARATOR = '=';

    /** Mot du langage des formules pour « vrai » (parser::KEYWORDS). */
    const TRUE_WORD = 'vrai';

    /** Mot du langage des formules pour « faux » (parser::KEYWORDS). */
    const FALSE_WORD = 'faux';

    /**
     * Lit les valeurs d'exemple, une par ligne.
     *
     * @param string $text Texte saisi.
     * @return array Identifiant => valeur.
     */
    public static function parse_examples(string $text): array {
        $values = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            if (strpos($line, self::SEPARATOR) !== false) {
                [$name, $value] = array_map('trim', explode(self::SEPARATOR, $line, 2));
                if ($name === '') {
                    continue;
                }
                // VRAI et FAUX s'écrivent comme dans une formule.
                $word = \core_text::strtolower($value);
                $values[$name] = in_array($word, [self::TRUE_WORD, self::FALSE_WORD], true) ? $word === self::TRUE_WORD
                    : config_manager::scalar($value);
            }
        }
        return $values;
    }

    /**
     * Valeurs d'exemple d'un agent et, au besoin, d'une de ses lignes, écrites pour le champ de
     * saisie.
     *
     * @param array $content Paramétrage essayé.
     * @param \stdClass $agent Agent.
     * @param \stdClass|null $line Ligne de l'agent.
     * @return string
     */
    public static function examples(array $content, \stdClass $agent, ?\stdClass $line = null): string {
        $values = agent_calculator::attributes($agent);
        if ($line) {
            $calculator = new campaign_calculator(new settings((int) $agent->campaignid, $content));
            $prepared = $calculator->prepare([$line], $agent);
            if ($prepared) {
                $row = $calculator->rows($agent, $prepared, campaign_calculator::MODE_REALISED)[0];
                $values += $row;
            }
        }
        $text = [];
        foreach ($values as $name => $value) {
            $text[] = $name . ' ' . self::SEPARATOR . ' ' . self::write($value);
        }
        return implode("\n", $text);
    }

    /**
     * Valeurs disponibles pour l'essai : variables du paramétrage, tables, listes et, pour un
     * agent, ses lignes.
     *
     * @param array $content Paramétrage essayé.
     * @param array $examples Valeurs d'exemple ; elles l'emportent sur une variable du même nom.
     * @param \stdClass|null $agent Agent dont les agrégats lisent les lignes.
     * @return scope
     */
    public static function scope(array $content, array $examples, ?\stdClass $agent = null): scope {
        global $DB;

        $lines = null;
        if ($agent) {
            $calculator = new campaign_calculator(new settings((int) $agent->campaignid, $content));
            $records = $DB->get_records(
                'ose_line',
                ['campaignid' => $agent->campaignid, 'agentid' => $agent->id],
                'id',
                'id, ref, rubric, data'
            );
            $prepared = $calculator->prepare($records, $agent);
            $lines = new array_line_source($calculator->rows($agent, $prepared, campaign_calculator::MODE_REALISED));
        }
        return new scope(
            $examples + agent_calculator::variables($content),
            agent_calculator::tables($content),
            agent_calculator::lists($content),
            $lines
        );
    }

    /**
     * Valeur écrite comme elle se relit : nombres au point, VRAI / FAUX, vide pour nul.
     *
     * @param mixed $value Valeur.
     * @return string
     */
    private static function write($value): string {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return \core_text::strtoupper($value ? self::TRUE_WORD : self::FALSE_WORD);
        }
        if ($value instanceof decimal) {
            return $value->stored();
        }
        return (string) $value;
    }

    /**
     * Libellé d'une ligne dans la liste de choix : référence, rubrique et eqTD enregistré.
     *
     * @param \stdClass $line Ligne : ref, rubric, eqtd.
     * @return string
     */
    public static function line_label(\stdClass $line): string {
        return get_string('formulatestlinelabel', 'mod_ose', (object) ['ref' => $line->ref, 'rubric' => $line->rubric,
            'eqtd' => $line->eqtd === null ? '–' : decimal::format($line->eqtd, 2)]);
    }
}
