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

/**
 * Gestionnaire de chaînes de test : échoue pour une langue donnée, comme un gabarit de courriel
 * illisible ou une messagerie en panne, pour éprouver la file d'envoi.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_ose_failing_string_manager extends core_string_manager_standard {
    /** Langue dont les courriels échouent. */
    const FAILING_LANG = 'xx_fail';

    /**
     * Chaîne demandée ; exception pour les courriels de la langue en échec.
     *
     * @param string $identifier Identifiant.
     * @param string $component Composant.
     * @param string|object|array|int $a Paramètres.
     * @param string|null $lang Langue.
     * @return string
     */
    public function get_string($identifier, $component = '', $a = null, $lang = null) {
        if ($lang === self::FAILING_LANG && strpos((string) $identifier, 'mail:') === 0) {
            throw new \coding_exception('Gabarit illisible');
        }
        return parent::get_string($identifier, $component, $a, $lang);
    }
}
