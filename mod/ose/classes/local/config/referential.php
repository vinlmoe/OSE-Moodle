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

/**
 * Référentiel d'équivalences horaires : les phrases officielles du référentiel, rattachées aux
 * rubriques et aux listes de valeurs du paramétrage, données pour information.
 *
 * Une phrase ne porte aucune valeur de calcul : sa valeur se lit, au moment de l'affichage,
 * dans la variable ou la table du paramétrage qu'elle désigne (champ « ref »). Le référentiel ne
 * peut ainsi jamais contredire le barème réellement appliqué.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class referential {
    /** Clé de table qui convient à toute valeur. */
    const ANY = '*';

    /**
     * Valeur de référence d'une phrase, lue dans le paramétrage.
     *
     * Une variable donne sa valeur. Une table donne la ligne dont la première clé est le
     * libellé de la phrase et les autres « * », à défaut la ligne dont toutes les clés sont « * » :
     * c'est la valeur que le barème applique à ce libellé dans le cas général.
     *
     * @param array $content Paramétrage normalisé.
     * @param array $item Phrase du référentiel.
     * @return float|int|string|null Valeur, ou null si la phrase n'en désigne pas ou si elle est introuvable.
     */
    public static function value(array $content, array $item) {
        $ref = (string) ($item['ref'] ?? '');
        if ($ref === '') {
            return null;
        }
        foreach ($content['variables'] as $variable) {
            if ($variable['id'] === $ref) {
                return $variable['value'];
            }
        }
        foreach ($content['tables'] as $table) {
            if ($table['id'] === $ref) {
                $row = self::row($table, (string) $item['label']);
                return $row ? $row['value'] : null;
            }
        }
        return null;
    }

    /**
     * Ligne d'une table qui s'applique à un libellé.
     *
     * @param array $table Table du paramétrage.
     * @param string $label Libellé cherché en première clé.
     * @return array|null Ligne, ou null.
     */
    public static function row(array $table, string $label): ?array {
        $count = count($table['keys']);
        $exact = array_merge([$label], array_fill(0, max(0, $count - 1), self::ANY));
        $fallback = array_fill(0, $count, self::ANY);
        $found = null;
        foreach ($table['rows'] as $row) {
            if ($row['keys'] === $exact) {
                return $row;
            }
            if ($found === null && $row['keys'] === $fallback) {
                $found = $row;
            }
        }
        return $found;
    }

    /**
     * Phrases regroupées par rubrique, dans l'ordre des rubriques ; les phrases générales
     * (sans rubrique) viennent en tête.
     *
     * @param array $content Paramétrage normalisé.
     * @return array Liste de ['rubric' => identifiant ou '', 'label' => libellé de la rubrique, 'items' => phrases].
     */
    public static function groups(array $content): array {
        $groups = ['' => ['rubric' => '', 'label' => '', 'items' => []]];
        foreach ($content['rubrics'] as $rubric) {
            $groups[$rubric['id']] = ['rubric' => $rubric['id'],
                'label' => $rubric['label'] !== '' ? $rubric['label'] : $rubric['id'], 'items' => []];
        }
        foreach ($content['referential'] as $item) {
            $key = isset($groups[$item['rubric']]) ? $item['rubric'] : '';
            $groups[$key]['items'][] = $item + ['value' => self::value($content, $item)];
        }
        return array_values(array_filter($groups, static function (array $group): bool {
            return (bool) $group['items'];
        }));
    }

    /**
     * Incohérences des phrases avec le reste du paramétrage.
     *
     * @param array $content Paramétrage normalisé.
     * @return array Liste de [clé de chaîne, paramètre de la chaîne].
     */
    public static function problems(array $content): array {
        $rubrics = array_column($content['rubrics'], 'id');
        $lists = array_column($content['lists'], 'values', 'id');
        $variables = array_column($content['variables'], 'id');
        $tables = array_column($content['tables'], null, 'id');
        $problems = [];
        foreach ($content['referential'] as $item) {
            $id = $item['id'];
            if ($item['rubric'] !== '' && !in_array($item['rubric'], $rubrics, true)) {
                $problems[] = ['config:referentialrubric', ['item' => $id, 'rubric' => $item['rubric']]];
            }
            if ($item['list'] !== '') {
                if (!isset($lists[$item['list']])) {
                    $problems[] = ['config:referentiallist', ['item' => $id, 'list' => $item['list']]];
                } else if (!in_array($item['label'], $lists[$item['list']], true)) {
                    // La phrase explique une valeur proposée à l'agent : elle doit en porter le libellé exact.
                    $problems[] = ['config:referentiallabel', ['item' => $id, 'list' => $item['list']]];
                }
            }
            if ($item['ref'] !== '') {
                if (isset($tables[$item['ref']])) {
                    if (!self::row($tables[$item['ref']], $item['label'])) {
                        $problems[] = ['config:referentialrow', ['item' => $id, 'ref' => $item['ref']]];
                    }
                } else if (!in_array($item['ref'], $variables, true)) {
                    $problems[] = ['config:referentialref', ['item' => $id, 'ref' => $item['ref']]];
                }
            }
        }
        return $problems;
    }
}
