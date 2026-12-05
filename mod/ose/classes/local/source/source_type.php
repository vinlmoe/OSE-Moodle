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

use mod_ose\local\config\config_manager;
use mod_ose\local\import\table_reader;

/**
 * Type de source : ses champs, les intitulés reconnus, ses contrôles propres et la façon dont
 * une ligne déposée devient une ou plusieurs lignes de la campagne. Le gabarit, la grille de
 * saisie et la correspondance des colonnes sont tirés de cette description.
 *
 * Les listes de valeurs et les valeurs par défaut viennent du paramétrage de la campagne : une
 * liste absente du paramétrage n'est simplement pas contrôlée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class source_type {
    /** Texte libre. */
    const TEXT = 'text';
    /** Nombre, écrit avec une virgule ou un point. */
    const NUMBER = 'number';
    /** Date. */
    const DATE = 'date';
    /** Valeur d'une liste du paramétrage. */
    const CHOICE = 'choice';
    /** Un ou plusieurs noms de personnes. */
    const NAMES = 'names';
    /** Oui ou non. */
    const BOOL = 'bool';

    /** @var array Paramétrage de la campagne. */
    protected $config;

    /** @var int Campagne, pour les types qui lisent autre chose que le paramétrage. */
    protected $campaignid;

    /** @var array|null Champs, calculés une fois. */
    private $fields = null;

    /**
     * Constructeur.
     *
     * @param array $config Paramétrage de la campagne (config_manager::content).
     * @param int $campaignid Campagne.
     */
    public function __construct(array $config, int $campaignid = 0) {
        $this->config = $config;
        $this->campaignid = $campaignid;
    }

    /**
     * Type de source d'un code donné.
     *
     * @param string $code Code du type, par exemple « S8 ».
     * @param array $config Paramétrage de la campagne.
     * @param int $campaignid Campagne.
     * @return source_type
     */
    public static function create(string $code, array $config, int $campaignid = 0): source_type {
        if (!in_array($code, array_merge(self::codes(), self::connector_codes()), true)) {
            throw new \moodle_exception('error:sourcetype', 'mod_ose', '', $code);
        }
        $class = __NAMESPACE__ . '\\' . strtolower($code);
        return new $class($config, $campaignid);
    }

    /**
     * Codes des types alimentés par un connecteur : ils ne sont pas proposés aux déposants.
     *
     * @return string[]
     */
    public static function connector_codes(): array {
        $codes = [];
        foreach (glob(__DIR__ . '/c*.php') as $file) {
            if (preg_match('/^c(\d+)\.php$/', basename($file), $match)) {
                $codes[(int) $match[1]] = 'C' . $match[1];
            }
        }
        ksort($codes);
        return array_values($codes);
    }

    /**
     * Codes des types de source, dans l'ordre : un type est une classe de cet espace de noms.
     *
     * @return string[]
     */
    public static function codes(): array {
        $codes = [];
        foreach (glob(__DIR__ . '/s*.php') as $file) {
            if (preg_match('/^s(\d+)\.php$/', basename($file), $match)) {
                $codes[(int) $match[1]] = 'S' . $match[1];
            }
        }
        ksort($codes);
        return array_values($codes);
    }

    /**
     * Menu des types de source.
     *
     * @return string[] Code => intitulé.
     */
    public static function menu(): array {
        $menu = [];
        foreach (self::codes() as $code) {
            $menu[$code] = $code . ' - ' . get_string('sourcetype:' . strtolower($code), 'mod_ose');
        }
        return $menu;
    }

    /**
     * Code du type.
     *
     * @return string
     */
    public function code(): string {
        return strtoupper(substr(strrchr(static::class, '\\'), 1));
    }

    /**
     * Intitulé du type.
     *
     * @return string
     */
    public function title(): string {
        return get_string('sourcetype:' . strtolower($this->code()), 'mod_ose');
    }

    /**
     * Ce que le déposant doit savoir pour remplir le gabarit.
     *
     * @return string
     */
    public function help(): string {
        return get_string('sourcetype:' . strtolower($this->code()) . '_help', 'mod_ose');
    }

    /**
     * Champs du type.
     *
     * @return array Champ => ['type' => string, 'required' => bool, 'list' => string, 'label' => string].
     */
    abstract protected function definition(): array;

    /**
     * Champs du type, complétés.
     *
     * @return array Champ => ['type' => string, 'required' => bool, 'list' => string, 'suggest' => string] ;
     *               « suggest » nomme une liste du paramétrage proposée à la saisie, sans la rendre obligatoire.
     */
    public function fields(): array {
        if ($this->fields === null) {
            $this->fields = [];
            foreach ($this->definition() as $field => $spec) {
                $this->fields[$field] = $spec + ['type' => self::TEXT, 'required' => false, 'list' => '', 'suggest' => ''];
            }
        }
        return $this->fields;
    }

    /**
     * Intitulé d'une colonne, tel qu'il figure dans le gabarit.
     *
     * @param string $field Champ.
     * @return string
     */
    public function label(string $field): string {
        return $this->fields()[$field]['label'] ?? get_string('sourcefield:' . $field, 'mod_ose');
    }

    /**
     * Intitulés reconnus pour une colonne, normalisés : celui du gabarit dans les deux langues
     * et les variantes rencontrées dans les fichiers réels.
     *
     * @param string $field Champ.
     * @return string[]
     */
    public function aliases(string $field): array {
        $names = [$this->label($field), $field];
        if (!isset($this->fields()[$field]['label'])) {
            $manager = get_string_manager();
            foreach (['fr', 'en'] as $lang) {
                $names[] = $manager->get_string('sourcefield:' . $field, 'mod_ose', null, $lang);
            }
            if ($manager->string_exists('sourcefieldalias:' . $field, 'mod_ose')) {
                $names = array_merge($names, explode('|', get_string('sourcefieldalias:' . $field, 'mod_ose')));
            }
        } else {
            $names = array_merge($names, $this->fields()[$field]['aliases'] ?? []);
        }
        return array_values(array_unique(array_filter(array_map([table_reader::class, 'normalise_header'], $names), 'strlen')));
    }

    /**
     * Vrai si toutes les feuilles du classeur sont lues, et non la première seulement.
     *
     * @return bool
     */
    public function all_sheets(): bool {
        return false;
    }

    /**
     * Vrai si le type est alimenté par un connecteur.
     *
     * @return bool
     */
    public function from_connector(): bool {
        return false;
    }

    /**
     * Vrai si la source peut être déposée sous forme de fichier.
     *
     * @return bool
     */
    public function accepts_file(): bool {
        return true;
    }

    /**
     * Appelé une fois avant l'analyse, avec toutes les lignes : pour ce qui ne se décide qu'en
     * ayant tout vu.
     *
     * @param array $rows Lignes déposées : champ => texte.
     */
    public function prepare(array $rows): void {
    }

    /**
     * Vrai si une ligne peut ne pas porter de date : elle reçoit alors une date technique.
     *
     * @return bool
     */
    public function date_optional(): bool {
        return false;
    }

    /**
     * Transforme une ligne déposée, déjà contrôlée champ par champ, en lignes de la campagne.
     *
     * @param array $data Champ => valeur normalisée.
     * @return array Liste de ['data' => array, 'name' => string|null, 'nodate' => bool, 'messages' => string[]] ;
     *               « name » est nul quand la ligne ne désigne personne. Un type qui connaît déjà
     *               l'agent ajoute « agentid », et « status » pour imposer l'état de la ligne.
     */
    public function expand(array $data): array {
        return [$this->item($data, array_key_exists('agent', $this->fields()) ? $data['agent'] : null)];
    }

    /**
     * Construit une ligne issue d'une ligne déposée.
     *
     * @param array $data Champs.
     * @param string|null $name Nom de la personne, nul si la ligne ne désigne personne.
     * @param string[] $messages Anomalies.
     * @param bool $nodate Vrai si l'absence de date est admise pour cette ligne.
     * @return array
     */
    protected function item(array $data, ?string $name, array $messages = [], bool $nodate = false): array {
        return ['data' => $data, 'name' => $name, 'nodate' => $nodate, 'messages' => $messages];
    }

    /**
     * Champs techniques ajoutés à une ligne par l'analyse, qu'un résumé lisible ne reprend pas.
     *
     * @return string[]
     */
    public function technical_fields(): array {
        return [];
    }

    /**
     * Résumé lisible d'une ligne : « Intitulé : valeur » pour chaque champ rempli, dates au
     * format JJ/MM/AAAA. Les champs que le type ne connaît pas suivent, sous leur nom.
     *
     * @param array $data Champs de la ligne.
     * @param string[] $skip Champs à ne pas reprendre (déjà affichés ailleurs).
     * @return string Texte brut.
     */
    public function describe(array $data, array $skip = []): string {
        $fields = $this->fields();
        $parts = [];
        // Dans l'ordre des colonnes du type, puis ce que l'analyse a ajouté.
        $ordered = array_merge(array_intersect_key(array_flip(array_keys($fields)), $data), $data);
        foreach (array_keys($ordered) as $field) {
            $value = trim((string) $data[$field]);
            if ($value === '' || in_array($field, $skip, true) || in_array($field, $this->technical_fields(), true)) {
                continue;
            }
            $type = $fields[$field]['type'] ?? self::TEXT;
            if ($type === self::DATE && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match)) {
                $value = $match[3] . '/' . $match[2] . '/' . $match[1];
            }
            $known = isset($fields[$field]) || get_string_manager()->string_exists('sourcefield:' . $field, 'mod_ose');
            $label = $known ? $this->label($field) : $field;
            $parts[] = $label . ' : ' . $value;
        }
        return implode(' · ', $parts);
    }

    /**
     * Valeurs d'une liste du paramétrage.
     *
     * @param string $id Identifiant de la liste.
     * @return string[]|null Nul si la liste n'existe pas.
     */
    public function list_values(string $id): ?array {
        $list = $id !== '' ? config_manager::get_item($this->config, 'lists', $id) : null;
        return $list ? array_values($list['values']) : null;
    }

    /**
     * Valeur d'une variable du paramétrage.
     *
     * @param string $id Identifiant de la variable.
     * @return string Vide si la variable n'existe pas.
     */
    protected function variable(string $id): string {
        $variable = config_manager::get_item($this->config, 'variables', $id);
        return $variable ? (string) $variable['value'] : '';
    }
}
