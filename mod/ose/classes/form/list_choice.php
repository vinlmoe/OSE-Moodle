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

namespace mod_ose\form;

/**
 * Champ dont les valeurs viennent d'une liste du paramétrage de la campagne (statut, campus) :
 * une liste déroulante quand la liste existe, une zone de texte libre sinon.
 *
 * Une valeur déjà enregistrée qui n'est plus dans la liste reste proposée, marquée comme hors
 * liste : ouvrir puis enregistrer une fiche ne doit pas l'effacer à l'insu de l'utilisateur.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_choice {
    /**
     * Ajoute le champ au formulaire.
     *
     * @param \MoodleQuickForm $mform Formulaire.
     * @param string $name Nom du champ.
     * @param string $label Libellé.
     * @param string[] $values Valeurs de la liste ; vide : saisie libre.
     * @param string $current Valeur enregistrée.
     * @param int $maxlength Longueur maximale d'une saisie libre.
     */
    public static function add(
        \MoodleQuickForm $mform,
        string $name,
        string $label,
        array $values,
        string $current,
        int $maxlength
    ): void {
        if (!$values) {
            $mform->addElement('text', $name, $label, ['maxlength' => $maxlength, 'size' => 40]);
            $mform->setType($name, PARAM_TEXT);
            return;
        }
        $options = ['' => get_string('listchoicenone', 'mod_ose')];
        foreach ($values as $value) {
            $options[$value] = $value;
        }
        if ($current !== '' && !isset($options[$current])) {
            $options[$current] = get_string('listchoiceoutside', 'mod_ose', $current);
        }
        $mform->addElement('select', $name, $label, $options);
        $mform->setType($name, PARAM_TEXT);
    }
}
