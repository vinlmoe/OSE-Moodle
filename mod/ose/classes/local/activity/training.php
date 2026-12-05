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

namespace mod_ose\local\activity;

/**
 * Types de formation du paramétrage : décompte (pour information ou formation obligatoire)
 * et origine de la preuve (agent, déposant désigné ou aucune).
 *
 * Aucune formation ne donne d'eqTD : le décompte dit seulement si la formation est suivie
 * pour information ou si elle est attendue de chaque agent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class training {
    /** Formation décomptée pour information. */
    const COUNT_INFO = 'info';
    /** Formation obligatoire, attendue de chaque agent. */
    const COUNT_MANDATORY = 'mandatory';
    /** Décomptes admis. */
    const COUNTS = [self::COUNT_INFO, self::COUNT_MANDATORY];

    /** Preuve versée par l'agent, en pièce jointe de sa ligne. */
    const PROOF_AGENT = 'agent';
    /** Preuve versée par le déposant désigné (source S13). */
    const PROOF_DEPOSITOR = 'depositor';
    /** Aucune preuve demandée. */
    const PROOF_NONE = 'none';
    /** Origines de preuve admises. */
    const PROOFS = [self::PROOF_AGENT, self::PROOF_DEPOSITOR, self::PROOF_NONE];

    /**
     * Types de formation d'un paramétrage.
     *
     * @param array $content Paramétrage normalisé.
     * @return array[] Types, dans l'ordre du paramétrage.
     */
    public static function types(array $content): array {
        return array_values((array) ($content['trainings'] ?? []));
    }

    /**
     * Libellés des types (l'identifiant quand le libellé est vide).
     *
     * @param array $content Paramétrage.
     * @return string[]
     */
    public static function labels(array $content): array {
        return array_map([self::class, 'label'], self::types($content));
    }

    /**
     * Libellé d'un type.
     *
     * @param array $type Type.
     * @return string
     */
    public static function label(array $type): string {
        return $type['label'] !== '' ? $type['label'] : $type['id'];
    }

    /**
     * Libellés des formations obligatoires.
     *
     * @param array $content Paramétrage.
     * @return string[]
     */
    public static function mandatory_labels(array $content): array {
        $labels = [];
        foreach (self::types($content) as $type) {
            if ($type['count'] === self::COUNT_MANDATORY) {
                $labels[] = self::label($type);
            }
        }
        return $labels;
    }

    /**
     * Type dont le libellé (ou l'identifiant) est contenu dans un intitulé de formation, sans
     * égard à la casse ; le plus long libellé l'emporte.
     *
     * @param array $content Paramétrage.
     * @param string $title Intitulé déclaré.
     * @return array|null
     */
    public static function match(array $content, string $title): ?array {
        $title = \core_text::strtolower(trim($title));
        if ($title === '') {
            return null;
        }
        $best = null;
        $bestlength = 0;
        foreach (self::types($content) as $type) {
            foreach ([self::label($type), $type['id']] as $name) {
                $name = \core_text::strtolower($name);
                $length = \core_text::strlen($name);
                if ($length > $bestlength && strpos($title, $name) !== false) {
                    $best = $type;
                    $bestlength = $length;
                }
            }
        }
        return $best;
    }
}
