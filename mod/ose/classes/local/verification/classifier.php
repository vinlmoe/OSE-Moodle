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

use mod_ose\local\declaration\line_rules;
use mod_ose\local\prefill\settings;

/**
 * Classement d'une ligne de cours (non réalisée, surcharge RH, hors établissement, TC d'été, sous
 * plafond) et nature de l'écart entre une ligne déclarée et sa ligne initiale. Les valeurs qui
 * décident (contextes, type d'heure, rubriques concernées) viennent du paramétrage.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class classifier {
    /** Nature : identique à l'initiale. */
    const NATURE_IDENTICAL = 'identical';

    /** Nature : valeur de base (heures, nombre…) modifiée. */
    const NATURE_BASE = 'base';

    /** Nature : type modifié. */
    const NATURE_TYPE = 'type';

    /** Nature : type et valeur de base modifiés. */
    const NATURE_TYPEBASE = 'typebase';

    /** Nature : ligne ajoutée par l'agent. */
    const NATURE_ADDED = 'added';

    /** Nature : ligne passée à non réalisée. */
    const NATURE_NOTREALISED = 'notrealised';

    /** Nature : ligne initiale absente de la déclaration. */
    const NATURE_DELETED = 'deleted';

    /** Nature : ligne ajoutée par un arbitrage du validateur. */
    const NATURE_MANUAL = 'manual';

    /** Natures, dans l'ordre d'affichage. */
    const NATURES = [self::NATURE_IDENTICAL, self::NATURE_BASE, self::NATURE_TYPE, self::NATURE_TYPEBASE, self::NATURE_ADDED,
        self::NATURE_NOTREALISED, self::NATURE_DELETED, self::NATURE_MANUAL];

    /** @var settings Paramétrage. */
    private $settings;

    /** @var line_rules Règles des lignes. */
    private $rules;

    /**
     * Constructeur.
     *
     * @param settings $settings Paramétrage.
     * @param line_rules $rules Règles des lignes.
     */
    public function __construct(settings $settings, line_rules $rules) {
        $this->settings = $settings;
        $this->rules = $rules;
    }

    /**
     * Catégorie d'une ligne.
     *
     * @param string $rubric Rubrique.
     * @param array $data Valeurs.
     * @return string Une des vocabulary::CATEGORIES.
     */
    public function category(string $rubric, array $data): string {
        if (!$this->rules->realised($rubric, $data) || $this->rules->to_confirm($rubric, $data)) {
            return vocabulary::CATEGORY_NOTREALISED;
        }
        $context = (string) ($data[$this->settings->text('champ_contexte')] ?? '');
        $surcharge = $this->settings->text('contexte_surcharge');
        if ($surcharge !== '' && $context === $surcharge) {
            return vocabulary::CATEGORY_SURCHARGE;
        }
        $default = $this->settings->text('contexte_defaut');
        if (
            $context !== '' && $context !== $default
            && in_array($rubric, $this->settings->words('rubriques_hors_etablissement'), true)
        ) {
            return vocabulary::CATEGORY_OUTSIDE;
        }
        $summer = $this->settings->text('tc_ete_type');
        if ($summer !== '' && (string) ($data[$this->settings->text('champ_type_heure')] ?? '') === $summer) {
            return vocabulary::CATEGORY_SUMMER;
        }
        return vocabulary::CATEGORY_SSP;
    }

    /**
     * Champ qui donne le type d'une ligne de la rubrique : le type d'heure d'un cours, sinon le
     * premier champ de type d'activité que la rubrique porte.
     *
     * @param string $rubric Rubrique.
     * @return string Vide si la rubrique n'en a pas.
     */
    public function type_field(string $rubric): string {
        $candidates = array_merge([$this->settings->text('champ_type_heure')], $this->settings->words('champs_type_activite'));
        foreach ($candidates as $fieldid) {
            if ($fieldid !== '' && $this->settings->field($rubric, $fieldid)) {
                return $fieldid;
            }
        }
        return '';
    }

    /**
     * Champ de base d'une rubrique (heures, nombre, demi-journées…).
     *
     * @param string $rubric Rubrique.
     * @return string Vide si la rubrique n'en a pas.
     */
    public function base_field(string $rubric): string {
        return (string) ($this->settings->rubric($rubric)['base'] ?? '');
    }

    /**
     * Nature de l'écart entre une ligne déclarée et sa ligne initiale.
     *
     * @param array|null $declared [rubric, data, eqtd] ou nul si la ligne initiale a disparu.
     * @param array|null $initial [rubric, data, eqtd] ou nul si la ligne est ajoutée.
     * @return string Une des NATURES.
     */
    public function nature(?array $declared, ?array $initial): string {
        if ($declared === null) {
            return self::NATURE_DELETED;
        }
        if ($this->category($declared['rubric'], $declared['data']) === vocabulary::CATEGORY_NOTREALISED) {
            return self::NATURE_NOTREALISED;
        }
        if ($initial === null) {
            return self::NATURE_ADDED;
        }
        $rubric = $declared['rubric'];
        $value = static function (array $line, string $field): string {
            return $field === '' ? '' : trim((string) ($line['data'][$field] ?? ''));
        };
        $base = $this->base_field($rubric);
        $type = $this->type_field($rubric);
        $basechanged = $rubric !== $initial['rubric'] || !self::same($value($declared, $base), $value($initial, $base));
        $typechanged = $type !== '' && $value($declared, $type) !== $value($initial, $type);
        if ($basechanged && $typechanged) {
            return self::NATURE_TYPEBASE;
        }
        if ($typechanged) {
            return self::NATURE_TYPE;
        }
        // Une autre valeur qui change l'eqTD (heures de déplacement, statut…) compte comme une valeur modifiée.
        $eqtdchanged = !\mod_ose\local\calc\result_store::same($declared['eqtd'] ?? null, $initial['eqtd'] ?? null);
        if ($basechanged || $eqtdchanged) {
            return self::NATURE_BASE;
        }
        return self::NATURE_IDENTICAL;
    }

    /**
     * Deux valeurs saisies sont-elles égales, en nombre si elles en sont ?
     *
     * @param string $a Valeur.
     * @param string $b Valeur.
     * @return bool
     */
    private static function same(string $a, string $b): bool {
        $x = \mod_ose\local\calc\decimal::of($a);
        $y = \mod_ose\local\calc\decimal::of($b);
        if ($x && $y) {
            return $x->cmp($y) === 0;
        }
        return $a === $b;
    }
}
