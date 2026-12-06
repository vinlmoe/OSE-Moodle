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

namespace mod_ose\local\verification;

/**
 * Vocabulaire des règles de validation d'office et des circuits : les valeurs que le paramétrage
 * peut prendre. Les règles elles-mêmes (quelle rubrique, quel circuit, quelle tolérance) sont dans
 * le paramétrage de la campagne, jamais dans le code.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vocabulary {
    /** Catégorie : ligne non réalisée. */
    const CATEGORY_NOTREALISED = 'notrealised';

    /** Catégorie : heures réalisées en surcharge RH. */
    const CATEGORY_SURCHARGE = 'surcharge';

    /** Catégorie : heures hors établissement. */
    const CATEGORY_OUTSIDE = 'outside';

    /** Catégorie : TC d'été. */
    const CATEGORY_SUMMER = 'summer';

    /** Catégorie : sous plafond de l'établissement (SSP), le reste. */
    const CATEGORY_SSP = 'ssp';

    /** Catégories, dans l'ordre où elles sont reconnues. */
    const CATEGORIES = [self::CATEGORY_NOTREALISED, self::CATEGORY_SURCHARGE, self::CATEGORY_OUTSIDE, self::CATEGORY_SUMMER,
        self::CATEGORY_SSP];

    /** Règle : jamais validé d'office, toujours une décision du validateur. */
    const SCOPE_NEVER = 'never';

    /** Règle : toujours validé dans le circuit de la règle. */
    const SCOPE_FIXED = 'fixed';

    /** Règle : comparaison ligne à ligne avec l'initiale. */
    const SCOPE_LINE = 'line';

    /** Règle : comparaison des totaux de l'agent. */
    const SCOPE_AGENT = 'agent';

    /** Règle : comparaison des totaux de l'agent par groupe (agent + champs). */
    const SCOPE_GROUP = 'group';

    /** Périmètres de comparaison. */
    const SCOPES = [self::SCOPE_NEVER, self::SCOPE_FIXED, self::SCOPE_LINE, self::SCOPE_AGENT, self::SCOPE_GROUP];

    /** Valeur comparée : la valeur de base de la rubrique (heures, nombre…). */
    const COMPARE_BASE = 'base';

    /** Valeur comparée : l'eqTD de la ligne. */
    const COMPARE_LINE_EQTD = 'eqtd_ligne';

    /** Valeur comparée : l'eqTD retenu, après les plafonds de l'agent. */
    const COMPARE_CAPPED_EQTD = 'eqtd';

    /** Valeurs comparées. */
    const COMPARES = [self::COMPARE_BASE, self::COMPARE_LINE_EQTD, self::COMPARE_CAPPED_EQTD];

    /** Si la comparaison échoue : rien n'est validé d'office. */
    const FALLBACK_NONE = 'none';

    /** Si la comparaison échoue : seules les lignes identiques à l'initiale sont validées. */
    const FALLBACK_IDENTICAL = 'identical';

    /** Suites possibles d'une comparaison qui échoue. */
    const FALLBACKS = [self::FALLBACK_NONE, self::FALLBACK_IDENTICAL];

    /** Circuit d'une règle : celui que les circuits du paramétrage donnent à la ligne. */
    const CIRCUIT_OF_LINE = '@ligne';

    /** Circuit qui compte dans le service. */
    const ROLE_SERVICE = 'service';

    /** Circuit dérogatoire payé. */
    const ROLE_PAID = 'paid';

    /** Circuit affiché pour information, hors service et hors paiement. */
    const ROLE_INFO = 'info';

    /** Rôles d'un circuit. */
    const ROLES = [self::ROLE_SERVICE, self::ROLE_PAID, self::ROLE_INFO];

    /** Ligne validée dans un circuit. */
    const STATUS_VALIDATED = 'validated';

    /** Ligne « A vérifier » : en attente d'une décision. */
    const STATUS_TOCHECK = 'tocheck';

    /** Ligne « Incomplète » : eqTD non calculable, jamais validée tant qu'elle n'est pas corrigée. */
    const STATUS_INCOMPLETE = 'incomplete';

    /** Ligne « En attente de confirmation ». */
    const STATUS_WAITING = 'waiting';

    /** Ligne non comptée : non réalisée, ou absente de la déclaration. */
    const STATUS_NOTCOUNTED = 'notcounted';

    /** Ligne remplacée par une ligne arbitrée. */
    const STATUS_REPLACED = 'replaced';

    /** Refusée (« NonValid ») : conservée pour information, hors paiement. */
    const STATUS_REFUSED = 'refused';

    /** États d'une ligne. */
    const STATUSES = [self::STATUS_VALIDATED, self::STATUS_TOCHECK, self::STATUS_INCOMPLETE, self::STATUS_WAITING,
        self::STATUS_NOTCOUNTED, self::STATUS_REPLACED, self::STATUS_REFUSED];

    /** États d'attente, hors paiement : l'agent n'est pas validé tant qu'une ligne y reste. */
    const PENDING = [self::STATUS_TOCHECK, self::STATUS_INCOMPLETE, self::STATUS_WAITING];

    /** Valider dans un circuit. */
    const ACTION_VALIDATE = 'validate';

    /** « Initiale (modification non validée) ». */
    const ACTION_INITIAL = 'initial';

    /** « Déplacée vers une autre catégorie » : autre circuit ou rubrique d'activité. */
    const ACTION_MOVE = 'move';

    /** Corriger la valeur de base (ou le type) : l'eqTD est recalculé. */
    const ACTION_CORRECT = 'correct';

    /** « En attente de confirmation ». */
    const ACTION_CONFIRM = 'confirm';

    /** Refuser (« NonValid »). */
    const ACTION_REFUSE = 'refuse';

    /** Décisions possibles. */
    const ACTIONS = [self::ACTION_VALIDATE, self::ACTION_INITIAL, self::ACTION_MOVE, self::ACTION_CORRECT,
        self::ACTION_CONFIRM, self::ACTION_REFUSE];

    /** Décisions possibles sur un groupe (agent + rubrique). */
    const GROUP_ACTIONS = [self::ACTION_VALIDATE, self::ACTION_INITIAL, self::ACTION_CONFIRM, self::ACTION_REFUSE];

    /** Décision portant sur une ligne. */
    const DECISION_LINE = 'line';

    /** Décision portant sur un groupe : agent + rubrique. */
    const DECISION_GROUP = 'group';

    /** État venu de la validation d'office. */
    const SOURCE_AUTO = 'auto';

    /** État venu d'une décision de groupe. */
    const SOURCE_GROUP = 'group';

    /** État venu d'une décision de ligne. */
    const SOURCE_LINE = 'line';

    /** État venu d'un arbitrage manuel. */
    const SOURCE_ARBITRATION = 'arbitration';

    /** Vérification d'un agent en cours. */
    const AGENT_PENDING = 'pending';

    /** Agent validé. */
    const AGENT_VALIDATED = 'validated';

    /** Demande adressée à l'agent. */
    const RECIPIENT_AGENT = 'agent';

    /** Demande adressée à un responsable de formation. */
    const RECIPIENT_TRAINING = 'training';

    /** Demande adressée au responsable de département. */
    const RECIPIENT_DEPARTMENT = 'department';

    /** Destinataires d'une demande de confirmation. */
    const RECIPIENTS = [self::RECIPIENT_AGENT, self::RECIPIENT_TRAINING, self::RECIPIENT_DEPARTMENT];

    /** Réponse « Confirmé ». */
    const ANSWER_CONFIRMED = 'confirmed';

    /** Réponse « Refusé ». */
    const ANSWER_REFUSED = 'refused';

    /** Réponse « À modifier ». */
    const ANSWER_TOCHANGE = 'tochange';

    /** Réponses possibles. */
    const ANSWERS = [self::ANSWER_CONFIRMED, self::ANSWER_REFUSED, self::ANSWER_TOCHANGE];

    /** Demande en attente de réponse. */
    const REQUEST_OPEN = 'open';

    /** Demande répondue, en attente de la décision du validateur. */
    const REQUEST_ANSWERED = 'answered';

    /** Demande close : le validateur a décidé. */
    const REQUEST_CLOSED = 'closed';

    /** Arbitrage : ligne manuelle. */
    const ARBITRATION_MANUAL = 'manual';

    /** Arbitrage : eqTD de congé (P1). */
    const ARBITRATION_LEAVE = 'leave';

    /** Arbitrage : heures de surcharge RH (P2), en remplacement des lignes de surcharge. */
    const ARBITRATION_SURCHARGE = 'surcharge';

    /**
     * Arbitrages qui touchent à la santé ou à la situation RH de l'agent (congé, surcharge) : ils ne
     * sont lus que par ceux qui lisent les données d'absence (agent_manager::can_view_sensitive()).
     */
    const ARBITRATIONS_SENSITIVE = [self::ARBITRATION_LEAVE, self::ARBITRATION_SURCHARGE];

    /** Arbitrage : TC converties en TC été, ou l'inverse (P3). */
    const ARBITRATION_CONVERT = 'convert';

    /** Arbitrage : un ensemble de lignes remplacé par une ligne arbitrée. */
    const ARBITRATION_REPLACE = 'replace';

    /** Arbitrage : circuit de financement reclassé. */
    const ARBITRATION_RECLASS = 'reclass';

    /**
     * Arbitrage : ligne d'ajustement positive ou négative. Retiré : chaque ligne doit être prévue,
     * aucun total ne se corrige par une ligne globale. Le type ne sert plus qu'à lire et annuler les
     * arbitrages déjà enregistrés.
     */
    const ARBITRATION_ADJUST = 'adjust';

    /** Arbitrage : validation ou refus forcé d'une ligne. */
    const ARBITRATION_FORCE = 'force';

    /** Types d'arbitrage. */
    const ARBITRATIONS = [self::ARBITRATION_MANUAL, self::ARBITRATION_LEAVE, self::ARBITRATION_SURCHARGE,
        self::ARBITRATION_CONVERT, self::ARBITRATION_REPLACE, self::ARBITRATION_RECLASS, self::ARBITRATION_ADJUST,
        self::ARBITRATION_FORCE];

    /** Types d'arbitrage qui ne s'enregistrent plus. */
    const ARBITRATIONS_RETIRED = [self::ARBITRATION_ADJUST];

    /** Arbitrages qui créent une ligne. */
    const ARBITRATIONS_WITH_LINE = [self::ARBITRATION_MANUAL, self::ARBITRATION_SURCHARGE, self::ARBITRATION_REPLACE,
        self::ARBITRATION_ADJUST];

    /** Préfixe de l'identifiant d'une ligne manuelle. */
    const MANUAL_PREFIX = 'MANUEL-';
}
