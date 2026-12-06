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

namespace mod_ose\local\import;

/**
 * Ce qu'un import sait faire : décrire ses colonnes, dire ce que chaque ligne changerait, puis
 * l'appliquer. Le parcours (dépôt, correspondance, aperçu, confirmation) est commun : voir preview.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class importer {
    /** La ligne crée un élément. */
    const ACTION_CREATE = 'create';
    /** La ligne modifie un élément. */
    const ACTION_UPDATE = 'update';
    /** La ligne ne change rien. */
    const ACTION_UNCHANGED = 'unchanged';
    /** La ligne est fautive : elle ne sera pas appliquée. */
    const ACTION_ERROR = 'error';
    /** La ligne ne correspond à rien de connu : elle attend un rapprochement. */
    const ACTION_UNMATCHED = 'unmatched';

    /**
     * Type de l'import, qui nomme ses chaînes de langue et sa correspondance mémorisée.
     *
     * @return string
     */
    abstract public function type(): string;

    /**
     * Colonnes de l'import.
     *
     * @return array Identifiant de champ => vrai si la colonne est obligatoire.
     */
    abstract public function fields(): array;

    /**
     * Capacité exigée pour mener cet import.
     *
     * @return string
     */
    abstract public function capability(): string;

    /**
     * Dit ce que chaque ligne ferait, sans rien écrire.
     *
     * @param \stdClass $campaign Campagne.
     * @param array $rows Lignes : ['line' => int, 'data' => [champ => texte]].
     * @return array Lignes d'aperçu : line, action, label, messages (string[]), data, targetid.
     */
    abstract public function analyse(\stdClass $campaign, array $rows): array;

    /**
     * Applique les lignes d'un aperçu.
     *
     * @param \stdClass $campaign Campagne.
     * @param array $lines Lignes d'aperçu.
     * @return array Compte rendu, conservé avec l'import.
     */
    abstract public function apply(\stdClass $campaign, array $lines): array;

    /**
     * Intitulé d'une colonne, tel qu'il figure dans le gabarit.
     *
     * @param string $field Champ.
     * @return string
     */
    public function label(string $field): string {
        return get_string('import:' . $this->type() . ':' . $field, 'mod_ose');
    }

    /**
     * Intitulés reconnus pour une colonne : celui du gabarit et ses variantes, normalisés.
     *
     * @param string $field Champ.
     * @return string[]
     */
    public function aliases(string $field): array {
        $names = [$this->label($field), $field];
        // Les variantes sont celles des fichiers réels : elles ne suivent pas la langue de l'interface.
        foreach (['fr', 'en'] as $lang) {
            $names[] = get_string_manager()->get_string('import:' . $this->type() . ':' . $field, 'mod_ose', null, $lang);
        }
        $names = array_merge($names, explode('|', get_string('importalias:' . $this->type() . ':' . $field, 'mod_ose')));
        return array_values(array_unique(array_filter(array_map([table_reader::class, 'normalise_header'], $names), 'strlen')));
    }

    /**
     * Importeur d'un type donné.
     *
     * @param string $type Type d'import.
     * @return importer
     */
    public static function create(string $type): importer {
        $types = ['teachers' => teacher_importer::class, 'sle' => sle_importer::class];
        if (!isset($types[$type])) {
            throw new \moodle_exception('error:importtype', 'mod_ose');
        }
        return new $types[$type]();
    }

    /**
     * Listes de valeurs auxquelles une fiche d'agent est ramenée : campus et statut.
     *
     * @param int $campaignid Campagne.
     * @return array Champ de ose_agent => valeurs de la liste (vide si la liste n'existe pas).
     */
    protected static function agent_lists(int $campaignid): array {
        $content = \mod_ose\local\config\config_manager::content($campaignid);
        $lists = [];
        foreach (['campus' => 'campus', 'status' => 'statuts_agent'] as $field => $listid) {
            $list = \mod_ose\local\config\config_manager::get_item($content, 'lists', $listid);
            $lists[$field] = $list ? array_values($list['values']) : [];
        }
        return $lists;
    }

    /**
     * Ramène le campus et le statut d'une fiche à la valeur de leur liste dans le paramétrage :
     * le SLE écrit « Véto » quand la liste dit « Veto », et les formules, les filtres et les
     * comparaisons de campus (déplacement d'une réunion) ne reconnaîtraient pas l'agent.
     * Une valeur absente de la liste est gardée telle quelle.
     *
     * @param array $lists Listes, comme les rend agent_lists().
     * @param array $values Champ de ose_agent => valeur.
     * @return array Les valeurs, campus et statut ramenés à leur liste.
     */
    protected static function canonical_values(array $lists, array $values): array {
        foreach ($lists as $field => $allowed) {
            if (isset($values[$field]) && $allowed) {
                $values[$field] = \mod_ose\local\source\analyser::find_in_list($values[$field], $allowed) ?? $values[$field];
            }
        }
        return $values;
    }
}
