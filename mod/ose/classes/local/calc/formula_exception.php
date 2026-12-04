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
 * Erreur d'une formule : syntaxe, identifiant inconnu, valeur manquante, division par zéro…
 *
 * Elle porte une clé de chaîne et non un message, pour être dite dans la langue du lecteur.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_exception extends \Exception {
    /** @var string Clé de la chaîne de langue, sans le préfixe « formula: ». */
    public $errorkey;

    /** @var string Ce que l'erreur met en cause : identifiant, fonction, caractère… */
    public $subject;

    /** @var int Position dans la formule, à partir de 1 ; 0 si elle n'a pas de sens. */
    public $position;

    /**
     * Constructeur.
     *
     * @param string $errorkey Clé de la chaîne, sans préfixe.
     * @param string $subject Élément en cause.
     * @param int $position Position dans la formule.
     */
    public function __construct(string $errorkey, string $subject = '', int $position = 0) {
        $this->errorkey = $errorkey;
        $this->subject = $subject;
        $this->position = $position;
        parent::__construct($errorkey . ($subject !== '' ? ' (' . $subject . ')' : ''));
    }

    /**
     * Message dans la langue de l'utilisateur.
     *
     * @return string
     */
    public function get_message(): string {
        $message = get_string('formula:' . $this->errorkey, 'mod_ose', $this->subject);
        if ($this->position > 0) {
            $message .= ' ' . get_string('formula:atposition', 'mod_ose', $this->position);
        }
        return $message;
    }
}
