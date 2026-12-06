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

use mod_ose\local\calc\formula_exception;
use mod_ose\local\calc\lexer;

/**
 * Ce qui emploie un élément du paramétrage : les formules et réglages qui le nomment, les lignes
 * de déclaration qui en dépendent. Avant de supprimer ou de renommer une rubrique, une liste, une
 * valeur de liste ou un identifiant, l'administrateur sait ce qu'il touche ; « Renommer partout »
 * reporte un nouvel identifiant dans tout le brouillon.
 *
 * Un identifiant est reconnu dans une formule comme nom (variable, table, indicateur…) ou comme
 * chaîne (TABLE("…"), LISTE("…")) ; ailleurs, comme valeur exacte d'un réglage (rubrique d'une
 * règle, liste d'un champ, mot d'une variable, valeur d'une liste, clé d'une table). Libellés,
 * descriptions et unités ne sont jamais lus : ils ne désignent rien.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_usage {
    /** Champs dont la valeur est une formule. */
    const FORMULA_FIELDS = ['formula', 'condition'];

    /** Champs qui ne désignent rien : jamais lus ni réécrits. */
    const TEXT_FIELDS = ['id', 'label', 'description', 'unit', 'text'];

    /** Sections dont les éléments ne se nomment, dans une formule, qu'entre guillemets. */
    const QUOTED_SECTIONS = ['lists', 'rubrics', 'trainings', 'circuits', 'rules'];

    /** Sections dont les éléments ne se nomment, dans une formule, que par un nom nu. */
    const BARE_SECTIONS = ['variables', 'synthesis', 'payment', 'cneca', 'hints'];

    /** Séparateur des mots d'une variable qui en énumère plusieurs. */
    const WORD_SEPARATOR = ',';

    /**
     * Endroits du paramétrage qui nomment un identifiant.
     *
     * @param array $content Paramétrage.
     * @param string $id Identifiant.
     * @param string $target Section de l'élément nommé, pour lire les formules à bon escient ; vide : toutes les façons.
     * @return array[] [section, item (identifiant de l'élément), field (chemin du champ), formula (bool)].
     */
    public static function references(array $content, string $id, string $target = ''): array {
        $places = [];
        foreach (config_manager::SECTIONS as $section) {
            foreach ($content[$section] ?? [] as $item) {
                self::walk($item, '', static function (
                    $value,
                    string $path,
                    string $key
                ) use (
                    $id,
                    $target,
                    $section,
                    $item,
                    &$places
                ) {
                    $formula = in_array($key, self::FORMULA_FIELDS, true);
                    if (!self::skipped($section, $path, $target) && self::transform($value, $key, $id, null, $target)) {
                        $places[] = ['section' => $section, 'item' => (string) $item['id'], 'field' => $path,
                            'formula' => $formula];
                    }
                    return $value;
                });
            }
        }
        return $places;
    }

    /**
     * Nombre de formules et de réglages qui nomment un identifiant.
     *
     * @param array $content Paramétrage.
     * @param string $id Identifiant.
     * @param string $target Section de l'élément nommé, pour lire les formules à bon escient ; vide : toutes les façons.
     * @return int[] formulas, settings.
     */
    public static function count_references(array $content, string $id, string $target = ''): array {
        $counts = ['formulas' => 0, 'settings' => 0];
        foreach (self::references($content, $id, $target) as $place) {
            $counts[$place['formula'] ? 'formulas' : 'settings']++;
        }
        return $counts;
    }

    /**
     * Reporte un nouvel identifiant partout où l'ancien est nommé : formules, réglages, valeurs
     * de liste et clés de table. L'élément renommé lui-même garde son identifiant : c'est au
     * formulaire de le changer.
     *
     * @param array $content Paramétrage.
     * @param string $old Ancien identifiant.
     * @param string $new Nouvel identifiant.
     * @param string $target Section de l'élément renommé.
     * @return array Paramétrage modifié.
     */
    public static function rename(array $content, string $old, string $new, string $target = ''): array {
        foreach (config_manager::SECTIONS as $section) {
            foreach ($content[$section] ?? [] as $index => $item) {
                $content[$section][$index] = self::walk($item, '', static function (
                    $value,
                    string $path,
                    string $key
                ) use (
                    $old,
                    $new,
                    $target,
                    $section
                ) {
                    if (self::skipped($section, $path, $target)) {
                        return $value;
                    }
                    $renamed = self::transform($value, $key, $old, $new, $target);
                    return $renamed === null ? $value : $renamed;
                });
            }
        }
        return $content;
    }

    /**
     * Les clés d'une table nomment des attributs de l'agent ou des champs de ligne, jamais une
     * liste, une rubrique ou un autre élément qui ne se nomme qu'entre guillemets.
     *
     * @param string $section Section lue.
     * @param string $path Chemin de la valeur dans son élément.
     * @param string $target Section de l'élément cherché.
     * @return bool Vrai si la valeur ne peut pas désigner l'élément.
     */
    private static function skipped(string $section, string $path, string $target): bool {
        return $section === 'tables' && strpos($path, 'keys.') === 0 && in_array($target, self::QUOTED_SECTIONS, true);
    }

    /**
     * Parcourt un élément et applique une fonction à chaque valeur simple qui peut désigner
     * quelque chose.
     *
     * @param mixed $value Valeur.
     * @param string $path Chemin de la valeur.
     * @param callable $visit fonction(mixed $value, string $path, string $key): mixed.
     * @param string $key Clé de la valeur dans son parent.
     * @return mixed Valeur, éventuellement modifiée.
     */
    private static function walk($value, string $path, callable $visit, string $key = '') {
        if (!is_array($value)) {
            return is_string($value) && !in_array($key, self::TEXT_FIELDS, true) ? $visit($value, $path, $key) : $value;
        }
        foreach ($value as $subkey => $subvalue) {
            $subpath = $path === '' ? (string) $subkey : $path . '.' . $subkey;
            // Une suite de valeurs garde la clé de son champ (values, keys…) ; un objet, la sienne.
            $childkey = is_int($subkey) ? $key : (string) $subkey;
            $value[$subkey] = self::walk($subvalue, $subpath, $visit, $childkey);
        }
        return $value;
    }

    /**
     * Cherche un identifiant dans une valeur et, au besoin, le remplace.
     *
     * @param string $value Valeur.
     * @param string $key Champ de la valeur.
     * @param string $old Identifiant cherché.
     * @param string|null $new Remplaçant ; nul pour seulement chercher.
     * @param string $target Section de l'élément nommé ; vide : toutes les façons.
     * @return string|null Valeur réécrite (ou inchangée si on ne fait que chercher) quand
     *      l'identifiant y figure ; nul sinon.
     */
    private static function transform(string $value, string $key, string $old, ?string $new, string $target): ?string {
        if (in_array($key, self::FORMULA_FIELDS, true)) {
            return self::formula($value, $old, $new, $target);
        }
        if ($value === $old) {
            return $new ?? $value;
        }
        // Une variable peut énumérer des identifiants : « realise,presence ».
        if (strpos($value, self::WORD_SEPARATOR) !== false) {
            $words = array_map('trim', explode(self::WORD_SEPARATOR, $value));
            if (in_array($old, $words, true)) {
                if ($new === null) {
                    return $value;
                }
                return implode(self::WORD_SEPARATOR, array_map(static function (string $word) use ($old, $new): string {
                    return $word === $old ? $new : $word;
                }, $words));
            }
        }
        return null;
    }

    /**
     * Cherche un identifiant dans une formule, comme nom ou comme chaîne, et au besoin le
     * remplace en gardant le reste de la formule tel quel.
     *
     * @param string $formula Formule.
     * @param string $old Identifiant cherché.
     * @param string|null $new Remplaçant ; nul pour seulement chercher.
     * @param string $target Section de l'élément nommé ; vide : toutes les façons.
     * @return string|null Formule (réécrite) si elle nomme l'identifiant, nul sinon.
     */
    private static function formula(string $formula, string $old, ?string $new, string $target): ?string {
        try {
            $tokens = (new lexer())->tokenize($formula);
        } catch (formula_exception $e) {
            return null;
        }
        // Une liste ou une rubrique se nomme entre guillemets (LISTE("…")) : un nom nu du même
        // texte est un attribut ou un champ (« campus »), pas elle. Une variable ou un indicateur
        // se nomme nu : une chaîne du même texte est une valeur. Une table se nomme des deux façons.
        $names = !in_array($target, self::QUOTED_SECTIONS, true);
        $strings = $target === '' || !in_array($target, self::BARE_SECTIONS, true);
        $hits = [];
        foreach ($tokens as $token) {
            $isname = $names && $token['type'] === lexer::NAME && $token['text'] === \core_text::strtolower($old);
            $isstring = $strings && $token['type'] === lexer::STRING && $token['text'] === $old;
            if ($isname || $isstring) {
                $hits[] = $token + ['length' => \core_text::strlen($token['text']) + ($isstring ? 2 : 0)];
            }
        }
        if (!$hits) {
            return null;
        }
        if ($new === null) {
            return $formula;
        }
        // De la fin vers le début : les positions des jetons précédents restent justes.
        foreach (array_reverse($hits) as $hit) {
            $replacement = $hit['type'] === lexer::STRING ? '"' . $new . '"' : $new;
            $formula = \core_text::substr($formula, 0, $hit['pos'] - 1) . $replacement
                . \core_text::substr($formula, $hit['pos'] - 1 + $hit['length']);
        }
        return $formula;
    }

    /**
     * Nombre de lignes de déclaration d'une campagne qui dépendent d'un élément : celles de la
     * rubrique, ou celles dont un champ prend ses valeurs dans la liste.
     *
     * @param int $campaignid Campagne.
     * @param array $content Paramétrage.
     * @param string $section Section de l'élément.
     * @param string $id Identifiant.
     * @return int
     */
    public static function count_lines(int $campaignid, array $content, string $section, string $id): int {
        global $DB;

        if ($section === 'rubrics') {
            return $DB->count_records('ose_line', ['campaignid' => $campaignid, 'rubric' => $id]);
        }
        if ($section === 'lists') {
            return array_sum(self::list_value_lines($campaignid, $content, $id));
        }
        return 0;
    }

    /**
     * Lignes de déclaration qui emploient chaque valeur d'une liste. Les lignes sont lues une à
     * une : la mémoire ne dépend pas de leur nombre.
     *
     * @param int $campaignid Campagne.
     * @param array $content Paramétrage.
     * @param string $listid Liste.
     * @return int[] Valeur => nombre de lignes.
     */
    public static function list_value_lines(int $campaignid, array $content, string $listid): array {
        global $DB;

        $fields = [];
        foreach ($content['rubrics'] ?? [] as $rubric) {
            foreach ($rubric['fields'] as $field) {
                if ($field['list'] === $listid) {
                    $fields[$rubric['id']][] = $field['id'];
                }
            }
        }
        $counts = [];
        if (!$fields) {
            return $counts;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($fields), SQL_PARAMS_NAMED);
        $rs = $DB->get_recordset_select(
            'ose_line',
            "campaignid = :campaignid AND rubric $insql",
            $params + ['campaignid' => $campaignid],
            'id',
            'id, rubric, data'
        );
        foreach ($rs as $line) {
            $data = (array) json_decode((string) $line->data, true);
            $seen = [];
            foreach ($fields[$line->rubric] as $fieldid) {
                $value = trim((string) ($data[$fieldid] ?? ''));
                if ($value !== '' && !isset($seen[$value])) {
                    $seen[$value] = true;
                    $counts[$value] = ($counts[$value] ?? 0) + 1;
                }
            }
        }
        $rs->close();
        return $counts;
    }
}
