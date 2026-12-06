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

use mod_ose\local\calc\interpreter;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Aide à l'écriture d'une formule (gabarit mod_ose/formula_help) : ce que la formule peut lire,
 * puis une fiche par fonction.
 *
 * Les fiches sont tirées de la définition de l'interpréteur (interpreter::FUNCTIONS) : une
 * fonction ajoutée à l'interpréteur apparaît ici d'office, avec son nombre d'arguments ; seuls
 * ses arguments, sa description et son exemple sont des chaînes de langue.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_help implements renderable, templatable {
    /** @var array Groupe => identifiants disponibles (item_codec::available()). */
    private $available;

    /**
     * Constructeur.
     *
     * @param array $available Groupe => identifiants disponibles.
     */
    public function __construct(array $available) {
        $this->available = $available;
    }

    /**
     * Nombre d'arguments d'une fonction, en clair.
     *
     * @param int $min Au moins.
     * @param int|null $max Au plus ; nul : sans limite.
     * @return string
     */
    public static function arity(int $min, ?int $max): string {
        if ($max === null) {
            return get_string('formulafnarity_atleast', 'mod_ose', $min);
        }
        if ($min === $max) {
            return get_string('formulafnarity_exact', 'mod_ose', $min);
        }
        return get_string('formulafnarity_range', 'mod_ose', (object) ['min' => $min, 'max' => $max]);
    }

    /**
     * Fiches des fonctions de l'interpréteur.
     *
     * @return array[] name, signature, arity, description, example.
     */
    public static function functions(): array {
        $cards = [];
        foreach (interpreter::FUNCTIONS as $name => [$min, $max]) {
            $upper = \core_text::strtoupper($name);
            $cards[] = [
                'name' => $upper,
                'signature' => $upper . '(' . get_string('formulafn_' . $name . '_args', 'mod_ose') . ')',
                'arity' => self::arity($min, $max),
                'description' => get_string('formulafn_' . $name . '_desc', 'mod_ose'),
                'example' => get_string('formulafn_' . $name . '_example', 'mod_ose'),
            ];
        }
        return $cards;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $groups = [];
        foreach ($this->available as $key => $names) {
            // Les fonctions ont leurs fiches : leur seule liste de noms n'apprendrait rien de plus.
            if ($names && $key !== 'functions') {
                $groups[] = ['title' => get_string('formulahelp_' . $key, 'mod_ose'), 'names' => implode(', ', $names)];
            }
        }
        $functions = self::functions();
        return (object) ['groups' => $groups, 'functions' => $functions, 'hasfunctions' => (bool) $functions];
    }
}
