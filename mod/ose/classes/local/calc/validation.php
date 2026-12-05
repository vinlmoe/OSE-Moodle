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
 * Résultat de l'analyse d'une formule : ses erreurs et ce à quoi elle se réfère.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class validation {
    /** @var formula_exception[] Erreurs relevées. */
    public $errors = [];

    /** @var string[] Identifiants lus par la formule. */
    public $references = [];

    /** @var string[] Tables consultées par la formule. */
    public $tables = [];

    /** @var string Type du résultat (analyser::NUMBER, STRING, BOOL ou ANY). */
    public $type = analyser::ANY;

    /** @var bool La formule lit-elle les lignes de l'agent (SOMME, NOMBRE, SOMME_SI) ? */
    public $aggregates = false;

    /**
     * Dit si la formule est acceptable.
     *
     * @return bool
     */
    public function is_valid(): bool {
        return !$this->errors;
    }

    /**
     * Messages d'erreur, dans la langue de l'utilisateur.
     *
     * @return string[]
     */
    public function messages(): array {
        return array_map(static function (formula_exception $error): string {
            return $error->get_message();
        }, $this->errors);
    }
}
