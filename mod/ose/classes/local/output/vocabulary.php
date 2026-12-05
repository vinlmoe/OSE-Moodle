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

namespace mod_ose\local\output;

/**
 * Vocabulaire des sorties : rôles des indicateurs de paiement, axes du tableau CNECA,
 * identifiants que le bilan met à la disposition des formules de paiement.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vocabulary {
    /** Indicateur de paiement sans rôle particulier : affiché, sans plus. */
    const PAY_NONE = '';

    /** Service dû. */
    const PAY_SERVICE = 'service';

    /** Plafond d'heures complémentaires. */
    const PAY_CEILING = 'ceiling';

    /** TC d'été payé. */
    const PAY_SUMMER = 'summer';

    /** Solde sous plafond. */
    const PAY_BALANCE = 'balance';

    /** Heures complémentaires payées. */
    const PAY_HC = 'hc';

    /** Heures dérogatoires. */
    const PAY_DEROG = 'derog';

    /** Heures complémentaires dérogatoires payées. */
    const PAY_HCDEROG = 'hcderog';

    /** Heures à payer. */
    const PAY_TOTAL = 'total';

    /** Rôles d'un indicateur de paiement. */
    const PAY_ROLES = [self::PAY_NONE, self::PAY_SERVICE, self::PAY_CEILING, self::PAY_SUMMER, self::PAY_BALANCE,
        self::PAY_HC, self::PAY_DEROG, self::PAY_HCDEROG, self::PAY_TOTAL];

    /** Rôles qu'un seul indicateur peut tenir. */
    const PAY_UNIQUE_ROLES = [self::PAY_SERVICE, self::PAY_CEILING, self::PAY_SUMMER, self::PAY_BALANCE, self::PAY_HC,
        self::PAY_DEROG, self::PAY_HCDEROG, self::PAY_TOTAL];

    /** Ligne du tableau CNECA : la première dont la condition est vraie reçoit la ligne de déclaration. */
    const AXIS_ROW = 'row';

    /** Colonne du tableau CNECA. */
    const AXIS_COLUMN = 'column';

    /** Sous-total des lignes qui le précèdent (depuis le sous-total précédent). */
    const AXIS_SUBTOTAL = 'subtotal';

    /** Axes. */
    const AXES = [self::AXIS_ROW, self::AXIS_COLUMN, self::AXIS_SUBTOTAL];

    /** Identifiant de la ligne « Non classé » et de la colonne et de la ligne « Total ». */
    const CNECA_UNCLASSIFIED = 'non_classe';

    /** Identifiant des totaux. */
    const CNECA_TOTAL = 'total';

    /** Colonnes de base du bilan, lisibles par les formules de paiement. */
    const BILAN_SERVICE = 'sous_plafond';

    /** Congés spéciaux (circuit de congé et eqTD de congé fixé par le validateur). */
    const BILAN_LEAVE = 'congspe';

    /** TC d'été. */
    const BILAN_SUMMER = 'tcete';

    /** Circuits dérogatoires payés, TC d'été exclu. */
    const BILAN_DEROG = 'derogatoires';

    /** Circuits pour information, refus exclus. */
    const BILAN_INFO = 'nonverif';

    /** Total retenu. */
    const BILAN_RETAINED = 'retenu';

    /** Colonnes de base, dans l'ordre. */
    const BILAN_BASE = [self::BILAN_SERVICE, self::BILAN_LEAVE, self::BILAN_SUMMER, self::BILAN_DEROG, self::BILAN_INFO,
        self::BILAN_RETAINED];

    /** Préfixe de la colonne d'un circuit dans les formules. */
    const BILAN_CIRCUIT_PREFIX = 'eqtd_circuit_';

    /** Préfixe des résultats enregistrés du bilan. */
    const RESULT_BILAN = 'bilan:';

    /** Préfixe des résultats enregistrés du paiement. */
    const RESULT_PAY = 'pay:';

    /** Préfixe des charges par type enregistrées pour les tableaux de bord (une par type, même nulle). */
    const RESULT_DASH_CHARGE = 'dash:charge:';

    /** Préfixe des charges par nature d'activité enregistrées pour les tableaux de bord. */
    const RESULT_DASH_NATURE = 'dash:nature:';

    /**
     * Identifiants de base du bilan pour un paramétrage : colonnes de base et une par circuit.
     *
     * @param array $content Paramétrage.
     * @return string[]
     */
    public static function bilan_identifiers(array $content): array {
        $ids = self::BILAN_BASE;
        foreach ($content['circuits'] ?? [] as $circuit) {
            $ids[] = self::BILAN_CIRCUIT_PREFIX . $circuit['id'];
        }
        return $ids;
    }
}
