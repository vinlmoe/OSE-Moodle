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

use mod_ose\local\prefill\settings;

/**
 * Traduction de la formule d'eqTD d'une rubrique en formule de tableur, pour que les exports
 * gardent le mode de calcul : changer les heures ou le type d'heure dans le classeur recalcule
 * l'eqTD comme le module.
 *
 * La formule est celle du paramétrage de la campagne, traduite nœud par nœud ; rien n'est écrit
 * en dur. Variables et tables sont recopiées dans une feuille « Paramètres » que les formules
 * désignent. Les champs de la ligne présents dans la feuille sont lus dans leur cellule ; les
 * autres, et les attributs de l'agent, sont écrits comme valeurs.
 *
 * Une formule n'est écrite que si sa traduction est fidèle pour la ligne : sinon la cellule garde
 * la valeur, comme avant. C'est le cas d'une ligne arbitrée ou plafonnée (eqTD retenu différent
 * de la formule), d'une fonction sans équivalent (LISTE, agrégats), d'une comparaison de textes
 * autre que l'égalité, ou d'une clé de table que le tableur, qui ne sait pas ignorer les
 * accents, ne trouverait pas sur la même ligne que le module.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class excel_formula {
    /** Type d'une sous-expression : nombre. */
    const NUMBER = 'number';

    /** Type d'une sous-expression : texte. */
    const TEXT = 'text';

    /** Type d'une sous-expression : booléen. */
    const BOOL = 'bool';

    /** Type d'une sous-expression : inconnu (valeur vide, branches de types différents). */
    const UNKNOWN = 'unknown';

    /** @var settings Paramétrage de la campagne. */
    private $settings;

    /** @var string Nom de la feuille des paramètres. */
    private $sheet;

    /** @var array Variable (minuscules) => [adresse absolue de sa cellule, type]. */
    private $variables = [];

    /** @var array Table (minuscules) => ['value' => plage, 'keys' => plages[], 'rows' => [[clés écrites], valeur]]. */
    private $tables = [];

    /** @var array Lignes de la feuille des paramètres. */
    private $rows = [];

    /** @var array Arbre de la formule de chaque rubrique (faux si illisible). */
    private $trees = [];

    /** @var array Champs de la ligne en cours (minuscules) => valeur. */
    private $data = [];

    /** @var array Champ (minuscules) => colonne de la feuille. */
    private $columns = [];

    /** @var array Champs (minuscules) dont la cellule est un nombre quand la valeur en est un. */
    private $numeric = [];

    /** @var array Attributs de l'agent en cours. */
    private $attributes = [];

    /** @var int Ligne de la feuille. */
    private $row = 0;

    /**
     * Prépare la feuille des paramètres.
     *
     * @param settings $settings Paramétrage de la campagne.
     * @param string $sheet Nom de la feuille des paramètres dans le classeur.
     */
    public function __construct(settings $settings, string $sheet) {
        $this->settings = $settings;
        $this->sheet = $sheet;
        $quoted = "'" . str_replace("'", "''", $sheet) . "'!";

        $this->rows[] = [get_string('xlsxparamid', 'mod_ose'), get_string('xlsxparamvalue', 'mod_ose'),
            get_string('xlsxparamlabel', 'mod_ose')];
        foreach ($settings->content['variables'] ?? [] as $variable) {
            $value = self::cell($variable['value'] ?? null);
            if ($value === null || $value === '') {
                continue;
            }
            $this->rows[] = [(string) $variable['id'], $value, (string) ($variable['label'] ?? '')];
            $this->variables[mb_strtolower((string) $variable['id'])] = [$quoted . '$B$' . count($this->rows),
                self::type_of($value)];
        }
        foreach ($settings->tables() as $id => $table) {
            $keys = array_values((array) ($table['keys'] ?? []));
            $tablerows = array_values((array) ($table['rows'] ?? []));
            if (!$keys || !$tablerows) {
                continue;
            }
            $this->rows[] = [];
            $this->rows[] = array_merge([(string) $id, get_string('xlsxparamvalue', 'mod_ose')], array_map('strval', $keys));
            $first = count($this->rows) + 1;
            $written = [];
            foreach ($tablerows as $tablerow) {
                // Clés écrites comme le module les lit : espaces des bords ôtés, et réduits à un
                // seul à l'intérieur, comme TRIM() le fait de la clé cherchée.
                $cells = [];
                foreach (
                    array_slice(
                        array_pad(array_values((array) ($tablerow['keys'] ?? [])), count($keys), ''),
                        0,
                        count($keys)
                    ) as $key
                ) {
                    $cells[] = preg_replace('/ +/', ' ', trim((string) $key));
                }
                $value = self::cell($tablerow['value'] ?? null);
                $written[] = [$cells, $value];
                $this->rows[] = array_merge(['', $value], $cells);
            }
            $last = count($this->rows);
            $ranges = [];
            foreach (array_keys($keys) as $index) {
                $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 3);
                $ranges[] = $quoted . '$' . $letter . '$' . $first . ':$' . $letter . '$' . $last;
            }
            $this->tables[mb_strtolower((string) $id)] = ['value' => $quoted . '$B$' . $first . ':$B$' . $last,
                'keys' => $ranges, 'rows' => $written, 'source' => $tablerows];
        }
    }

    /**
     * Valeur d'un paramètre telle qu'écrite dans sa cellule : un nombre (même écrit en texte,
     * comme le module le lit), un texte ou nul.
     *
     * @param mixed $value Valeur du paramétrage.
     * @return float|string|null
     */
    private static function cell($value) {
        if (!is_scalar($value)) {
            return null;
        }
        $number = interpreter::normalise(is_bool($value) ? (int) $value : $value);
        if ($number instanceof decimal) {
            return (float) $number->to_string();
        }
        return $number === null ? null : (string) $number;
    }

    /**
     * Nom de la feuille des paramètres.
     *
     * @return string
     */
    public function sheet(): string {
        return $this->sheet;
    }

    /**
     * Lignes de la feuille des paramètres, à écrire à partir de A1. Les textes sont à écrire
     * comme textes.
     *
     * @return array
     */
    public function parameter_rows(): array {
        return $this->rows;
    }

    /**
     * Formule de tableur de l'eqTD d'une ligne, ou nul quand la cellule doit garder sa valeur.
     *
     * @param string $rubricid Rubrique.
     * @param array $data Champs de la ligne.
     * @param \stdClass|array $agent Agent.
     * @param array $columns Champ => lettre de sa colonne dans la feuille ; les autres champs sont
     *      écrits comme valeurs.
     * @param array $numeric Champs dont la cellule est écrite comme un nombre quand la valeur en
     *      est un ; un nombre écrit en texte serait comparé comme un texte par le tableur, il est
     *      alors repris comme valeur.
     * @param int $row Numéro de la ligne de la feuille.
     * @param mixed $expected eqTD montré dans la cellule (decimal, nombre ou nul).
     * @return string|null La formule, « = » compris.
     */
    public function line(
        string $rubricid,
        array $data,
        $agent,
        array $columns,
        array $numeric,
        int $row,
        $expected
    ): ?string {
        $rubric = $this->settings->rubric($rubricid);
        if (!$rubric || !empty($rubric['direct']) || trim((string) $rubric['formula']) === '') {
            // Saisie directe : l'eqTD est la valeur saisie, il n'y a pas de calcul à garder.
            return null;
        }
        $expected = decimal::of($expected === '' ? null : $expected);
        if ($expected === null) {
            return null;
        }
        // La formule ne vaut que si elle donne l'eqTD montré : une ligne arbitrée, plafonnée ou
        // remplacée garde sa valeur.
        $trace = $this->settings->trace($rubricid, $data, $agent);
        if (
            !$trace || $trace->error || !($computed = decimal::of($trace->value))
                || $computed->sub($expected)->round(decimal::STORED)->cmp(decimal::zero()) !== 0
        ) {
            return null;
        }
        foreach ($trace->lookups as $lookup) {
            if (!$this->same_row((string) $lookup['table'], (array) $lookup['keys'])) {
                return null;
            }
        }
        if (!array_key_exists($rubricid, $this->trees)) {
            try {
                $this->trees[$rubricid] = (new parser())->parse((string) $rubric['formula']);
            } catch (formula_exception $e) {
                $this->trees[$rubricid] = false;
            }
        }
        if ($this->trees[$rubricid] === false) {
            return null;
        }
        $this->data = [];
        foreach ($data as $name => $value) {
            $this->data[mb_strtolower((string) $name)] = $value;
        }
        $this->columns = [];
        foreach ($columns as $name => $letter) {
            $this->columns[mb_strtolower((string) $name)] = $letter;
        }
        $this->numeric = array_flip(array_map('mb_strtolower', array_map('strval', $numeric)));
        $this->attributes = agent_calculator::attributes($agent);
        $this->row = $row;
        try {
            [$text, $type] = $this->translate($this->trees[$rubricid]);
        } catch (\coding_exception $e) {
            return null;
        }
        // Arrondi au dix-millième, comme l'eqTD enregistré par le module.
        return $type === self::NUMBER ? '=ROUND(' . $text . ',4)' : null;
    }

    /**
     * Le tableur trouve-t-il la même ligne de table que le module ? Il compare sans casse, la clé
     * cherchée passée par TRIM(), mais ne sait pas ignorer les accents ; une clé numérique y
     * serait un nombre.
     *
     * @param string $table Table.
     * @param array $keys Clés cherchées.
     * @return bool
     */
    private function same_row(string $table, array $keys): bool {
        $definition = $this->tables[mb_strtolower($table)] ?? null;
        if (!$definition) {
            return false;
        }
        $module = null;
        $sheet = null;
        foreach ($definition['rows'] as $index => [$cells]) {
            $modulematch = true;
            $sheetmatch = true;
            foreach (array_values($keys) as $position => $key) {
                $source = trim((string) ($definition['source'][$index]['keys'][$position] ?? ''));
                $cell = $cells[$position] ?? '';
                if (is_numeric($key) || is_numeric($cell)) {
                    return false;
                }
                if ($source !== '*') {
                    $modulematch = $modulematch && self::module_key($source) === self::module_key((string) $key);
                }
                if ($cell !== '*') {
                    $sheetmatch = $sheetmatch && \core_text::strtolower($cell)
                        === \core_text::strtolower(preg_replace('/ +/', ' ', trim((string) $key, ' ')));
                }
            }
            $module = $module ?? ($modulematch ? $index : null);
            $sheet = $sheet ?? ($sheetmatch ? $index : null);
        }
        return $module !== null && $module === $sheet;
    }

    /**
     * Clé de table comparée par le module (voir scope::lookup()).
     *
     * @param string $key Clé.
     * @return string
     */
    private static function module_key(string $key): string {
        return \core_text::strtolower(\core_text::specialtoascii(trim(preg_replace('/\s+/u', ' ', $key))));
    }

    /**
     * Traduit un nœud.
     *
     * @param node $node Nœud.
     * @return array [texte, type].
     */
    private function translate(node $node): array {
        switch ($node->type) {
            case 'number':
                return [$node->value->to_string(), self::NUMBER];
            case 'string':
                return [self::text_literal((string) $node->value), self::TEXT];
            case 'bool':
                return [$node->value ? 'TRUE' : 'FALSE', self::BOOL];
            case 'name':
                return $this->name($node->name);
            case 'negate':
                [$text, $type] = $this->translate($node->operand);
                $this->expect($type, [self::NUMBER]);
                return ['-(' . $text . ')', self::NUMBER];
            case 'not':
                [$text, $type] = $this->translate($node->operand);
                $this->expect($type, [self::BOOL, self::NUMBER], false);
                return ['NOT(' . $text . ')', self::BOOL];
            case 'logic':
                [$left, $lefttype] = $this->translate($node->left);
                [$right, $righttype] = $this->translate($node->right);
                $this->expect($lefttype, [self::BOOL, self::NUMBER], false);
                $this->expect($righttype, [self::BOOL, self::NUMBER], false);
                // SI plutôt que ET / OU : comme le module, la seconde condition n'est lue que si
                // la première ne suffit pas.
                return [$node->op === 'et' ? 'IF(' . $left . ',' . $right . ',FALSE)' : 'IF(' . $left . ',TRUE,' . $right . ')',
                    self::BOOL];
            case 'compare':
                return $this->compare($node);
            case 'binary':
                [$left, $lefttype] = $this->translate($node->left);
                [$right, $righttype] = $this->translate($node->right);
                $this->expect($lefttype, [self::NUMBER]);
                $this->expect($righttype, [self::NUMBER]);
                return ['(' . $left . $node->op . $right . ')', self::NUMBER];
            case 'call':
                return $this->call($node);
        }
        throw new \coding_exception('Nœud non traduit : ' . $node->type);
    }

    /**
     * Refuse la traduction si un type ne convient pas.
     *
     * Une valeur vide est admise dans un calcul : le module rend alors un résultat vide, et la
     * ligne a été écartée plus haut, sauf dans la branche d'un SI qui n'est pas retenue.
     *
     * @param string $type Type trouvé.
     * @param string[] $wanted Types admis.
     * @param bool $empty Admettre une valeur vide.
     */
    private function expect(string $type, array $wanted, bool $empty = true): void {
        if (!in_array($type, $wanted, true) && !($empty && $type === self::UNKNOWN)) {
            throw new \coding_exception('Type ' . $type);
        }
    }

    /**
     * Identifiant : champ de la ligne, variable du paramétrage ou attribut de l'agent, dans cet
     * ordre, comme pour le module (settings::trace()).
     *
     * @param string $name Identifiant.
     * @return array [texte, type].
     */
    private function name(string $name): array {
        $name = mb_strtolower($name);
        if (array_key_exists($name, $this->data)) {
            $value = \mod_ose\local\config\config_manager::scalar($this->data[$name]);
            $type = self::type_of($value);
            if (isset($this->columns[$name]) && ($type !== self::NUMBER || isset($this->numeric[$name]))) {
                return [$this->columns[$name] . $this->row, $type];
            }
            return self::literal($value);
        }
        if (isset($this->variables[$name])) {
            return $this->variables[$name];
        }
        if (array_key_exists($name, $this->attributes)) {
            return self::literal($this->attributes[$name]);
        }
        if (isset($this->columns[$name])) {
            // Champ de la feuille resté vide sur cette ligne.
            return [$this->columns[$name] . $this->row, self::UNKNOWN];
        }
        throw new \coding_exception('Identifiant inconnu : ' . $name);
    }

    /**
     * Type d'une valeur lue, selon les règles du module (un texte qui s'écrit comme un nombre est
     * un nombre).
     *
     * @param mixed $value Valeur.
     * @return string
     */
    private static function type_of($value): string {
        if (is_bool($value)) {
            // Le module lit un booléen comme 1 ou 0.
            return self::NUMBER;
        }
        $value = is_scalar($value) || $value === null ? interpreter::normalise($value) : null;
        if ($value instanceof decimal) {
            return self::NUMBER;
        }
        return is_string($value) ? self::TEXT : self::UNKNOWN;
    }

    /**
     * Valeur écrite dans la formule.
     *
     * @param mixed $value Valeur.
     * @return array [texte, type].
     */
    private static function literal($value): array {
        $type = self::type_of($value);
        if ($type === self::NUMBER) {
            return [decimal::of(is_bool($value) ? (int) $value : interpreter::normalise($value))->to_string(), $type];
        }
        return [self::text_literal(is_scalar($value) ? (string) $value : ''), $type];
    }

    /**
     * Texte entre guillemets, guillemets doublés.
     *
     * @param string $text Texte.
     * @return string
     */
    private static function text_literal(string $text): string {
        return '"' . str_replace('"', '""', $text) . '"';
    }

    /**
     * Comparaison. Entre nombres, celle du tableur ; entre textes, seule l'égalité se traduit,
     * par EXACT(TRIM()) : le module compare les textes à la casse près, espaces des bords ôtés.
     * Un nombre comparé à un texte ou à une valeur vide n'a pas le même sens des deux côtés.
     *
     * @param node $node Nœud.
     * @return array [texte, type].
     */
    private function compare(node $node): array {
        [$left, $lefttype] = $this->translate($node->left);
        [$right, $righttype] = $this->translate($node->right);
        if ($lefttype === self::NUMBER && $righttype === self::NUMBER) {
            return ['(' . $left . $node->op . $right . ')', self::BOOL];
        }
        $texts = [self::TEXT, self::UNKNOWN];
        if (in_array($lefttype, $texts, true) && in_array($righttype, $texts, true) && in_array($node->op, ['=', '<>'], true)) {
            $exact = 'EXACT(TRIM(' . $left . '),TRIM(' . $right . '))';
            return [$node->op === '=' ? $exact : 'NOT(' . $exact . ')', self::BOOL];
        }
        throw new \coding_exception('Comparaison non traduite');
    }

    /**
     * Appel de fonction.
     *
     * @param node $node Nœud.
     * @return array [texte, type].
     */
    private function call(node $node): array {
        $name = mb_strtolower($node->name);
        if ($name === 'table') {
            return $this->table($node);
        }
        if ($name === 'vide' && count($node->args) === 1 && $node->args[0]->type === 'name') {
            try {
                $this->name($node->args[0]->name);
            } catch (\coding_exception $e) {
                // Un champ absent de la ligne et de la feuille est vide pour le module aussi.
                return ['TRUE', self::BOOL];
            }
        }
        $args = array_map([$this, 'translate'], $node->args);
        switch ($name) {
            case 'vide':
                if (count($args) !== 1) {
                    throw new \coding_exception('VIDE');
                }
                // Le module lit les champs espaces ôtés : un champ fait d'espaces est vide.
                return ['(LEN(TRIM(' . $args[0][0] . '))=0)', self::BOOL];
            case 'si':
                if (count($args) !== 3) {
                    throw new \coding_exception('SI');
                }
                $this->expect($args[0][1], [self::BOOL, self::NUMBER], false);
                // Le type du résultat est celui des branches ; une branche vide prend celui de
                // l'autre.
                $types = array_diff([$args[1][1], $args[2][1]], [self::UNKNOWN]);
                $type = count(array_unique($types)) === 1 ? reset($types) : (empty($types) ? self::UNKNOWN : null);
                if ($type === null) {
                    throw new \coding_exception('SI');
                }
                return ['IF(' . $args[0][0] . ',' . $args[1][0] . ',' . $args[2][0] . ')', $type];
            case 'min':
            case 'plafond':
            case 'max':
            case 'abs':
            case 'arrondi':
                foreach ($args as [, $type]) {
                    $this->expect($type, [self::NUMBER]);
                }
                $texts = array_column($args, 0);
                if ($name === 'arrondi') {
                    return ['ROUND(' . $texts[0] . ',' . ($texts[1] ?? '0') . ')', self::NUMBER];
                }
                $function = ['min' => 'MIN', 'plafond' => 'MIN', 'max' => 'MAX', 'abs' => 'ABS'][$name];
                return [$function . '(' . implode(',', $texts) . ')', self::NUMBER];
        }
        // LISTE, DANS, agrégats : sans équivalent fidèle.
        throw new \coding_exception('Fonction non traduite : ' . $name);
    }

    /**
     * TABLE(table ; clés… [; défaut]) : première ligne dont chaque clé est égale à celle cherchée
     * ou vaut « * », comme le module. INDEX(…;0) évalue la condition sur toute la plage sans
     * formule matricielle.
     *
     * @param node $node Nœud.
     * @return array [texte, type].
     */
    private function table(node $node): array {
        $args = $node->args;
        $id = $args ? interpreter::table_name(array_shift($args)) : null;
        $definition = $id !== null ? ($this->tables[mb_strtolower($id)] ?? null) : null;
        if (!$definition) {
            throw new \coding_exception('Table inconnue');
        }
        foreach ($definition['rows'] as [, $value]) {
            // Une valeur vide laisse la ligne sans eqTD pour le module ; une telle ligne garde sa
            // valeur (voir line()). Une valeur en texte n'est pas un coefficient.
            if (is_string($value)) {
                throw new \coding_exception('Table non numérique');
            }
        }
        $keycount = count($definition['keys']);
        if (count($args) !== $keycount && count($args) !== $keycount + 1) {
            throw new \coding_exception('Clés de table');
        }
        $default = count($args) > $keycount ? $this->translate(array_pop($args)) : null;
        $conditions = [];
        foreach ($args as $index => $arg) {
            [$text, $type] = $this->translate($arg);
            $this->expect($type, [self::TEXT]);
            $range = $definition['keys'][$index];
            $conditions[] = '((' . $range . '=TRIM(' . $text . '))+(' . $range . '="*"))';
        }
        $lookup = 'INDEX(' . $definition['value'] . ',MATCH(TRUE,INDEX(' . implode('*', $conditions) . '>0,0),0))';
        if ($default !== null) {
            $this->expect($default[1], [self::NUMBER]);
            $lookup = 'IFERROR(' . $lookup . ',' . $default[0] . ')';
        }
        return [$lookup, self::NUMBER];
    }
}
