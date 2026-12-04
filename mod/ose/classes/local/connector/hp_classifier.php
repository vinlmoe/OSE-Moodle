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

namespace mod_ose\local\connector;

/**
 * Moteur de règles de classement des séances. Il ne connaît aucune règle : il applique, dans
 * l'ordre, celles de la campagne. Pour le type d'heure, le cursus et le contexte, la première
 * règle qui reconnaît la séance décide ; les exclusions et les signalements se cumulent ; les
 * règles de promotion passent en dernier, sur le type et le cursus déjà trouvés.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hp_classifier {
    /** Effet : type d'heure. */
    const EFFECT_TYPE = 'type';
    /** Effet : cursus. */
    const EFFECT_CURSUS = 'cursus';
    /** Effet : contexte de décompte. */
    const EFFECT_CONTEXT = 'context';
    /** Effet : exclusion de la séance. */
    const EFFECT_EXCLUDE = 'exclude';
    /** Effet : signalement au validateur, sans conséquence sur le décompte. */
    const EFFECT_SIGNAL = 'signal';
    /** Effet : type selon que la promotion est entière ou non. */
    const EFFECT_PROMOTION = 'promotion';

    /** @var string[] Effets. */
    const EFFECTS = [self::EFFECT_TYPE, self::EFFECT_CURSUS, self::EFFECT_CONTEXT, self::EFFECT_EXCLUDE,
        self::EFFECT_SIGNAL, self::EFFECT_PROMOTION];

    /** @var string[] Champs d'une séance qu'une règle peut tester. */
    const FIELDS = ['subject', 'memo', 'public', 'room'];

    /** @var \stdClass[] Règles actives, dans l'ordre. */
    private $rules;

    /** @var string[]|null Types d'heure décomptés ; nul si le paramétrage n'en dit rien. */
    private $counted;

    /** @var array Règle de promotion => promotion => groupes rencontrés. */
    private $groups = [];

    /**
     * Constructeur.
     *
     * @param \stdClass[] $rules Règles, dans l'ordre ; les règles désactivées sont ignorées.
     * @param string[]|null $counted Types d'heure qui entrent dans le préremplissage.
     */
    public function __construct(array $rules, ?array $counted = null) {
        $this->rules = array_values(array_filter($rules, static function (\stdClass $rule): bool {
            return !empty($rule->enabled);
        }));
        $this->counted = $counted === null ? null : array_map([self::class, 'key'], $counted);
    }

    /**
     * Vérifie une expression régulière.
     *
     * @param string $pattern Expression, sans délimiteurs.
     * @return bool
     */
    public static function valid_pattern(string $pattern): bool {
        return @preg_match(self::regex($pattern), '') !== false;
    }

    /**
     * Relève les groupes de chaque promotion : une séance s'adresse à la promotion entière quand
     * elle les réunit tous, et cela ne se sait qu'après avoir vu toutes les séances.
     *
     * @param string[] $publics Publics de toutes les séances.
     */
    public function prepare(array $publics): void {
        $this->groups = [];
        foreach ($this->rules as $rule) {
            if ($rule->effect !== self::EFFECT_PROMOTION) {
                continue;
            }
            foreach ($publics as $public) {
                foreach ($this->audience($rule, (string) $public) as $promotion => $groups) {
                    foreach (array_filter(array_keys($groups), 'strlen') as $group) {
                        $this->groups[$rule->id][$promotion][$group] = true;
                    }
                }
            }
        }
    }

    /**
     * Classe une séance.
     *
     * @param array $session Champs de la séance : subject, memo, public, room.
     * @return array hourtype, cursus, context, excluded (motif ou vide), signal, counted (bool), rules (int[]).
     */
    public function classify(array $session): array {
        $result = ['hourtype' => '', 'cursus' => '', 'context' => '', 'excluded' => '', 'signal' => '', 'rules' => []];
        $single = [self::EFFECT_TYPE => 'hourtype', self::EFFECT_CURSUS => 'cursus', self::EFFECT_CONTEXT => 'context'];
        $multiple = [self::EFFECT_EXCLUDE => 'excluded', self::EFFECT_SIGNAL => 'signal'];
        $decided = [];
        foreach ($this->rules as $rule) {
            if ($rule->effect === self::EFFECT_PROMOTION || isset($decided[$rule->effect]) || !$this->matches($rule, $session)) {
                continue;
            }
            if (isset($single[$rule->effect])) {
                $result[$single[$rule->effect]] = (string) $rule->value;
                $decided[$rule->effect] = true;
            } else {
                $key = $multiple[$rule->effect];
                $result[$key] = trim($result[$key] . ', ' . $rule->value, ', ');
            }
            $result['rules'][] = (int) $rule->id;
        }
        foreach ($this->rules as $rule) {
            if ($rule->effect !== self::EFFECT_PROMOTION || !$this->in_scope($rule, $result)) {
                continue;
            }
            $whole = $this->whole_promotion($rule, (string) ($session['public'] ?? ''))
                && count(self::entries((string) ($session['room'] ?? ''))) === 1;
            $result['hourtype'] = (string) ($whole ? $rule->value : $rule->altvalue);
            $result['rules'][] = (int) $rule->id;
            break;
        }
        $known = $this->counted === null ? $result['hourtype'] !== ''
            : in_array(self::key($result['hourtype']), $this->counted, true);
        $result['counted'] = $known && $result['excluded'] === '';
        return $result;
    }

    /**
     * Vrai si la règle reconnaît la séance : son expression est trouvée dans l'un de ses champs.
     * Une règle sans expression reconnaît toute séance : c'est la règle « sinon ».
     *
     * @param \stdClass $rule Règle.
     * @param array $session Séance.
     * @return bool
     */
    private function matches(\stdClass $rule, array $session): bool {
        if (trim((string) $rule->pattern) === '') {
            return true;
        }
        $regex = self::regex((string) $rule->pattern);
        foreach (array_intersect(self::FIELDS, array_map('trim', explode(',', (string) $rule->fields))) as $field) {
            if (@preg_match($regex, (string) ($session[$field] ?? '')) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Vrai si la règle de promotion concerne une séance de ce type et de ce cursus.
     *
     * @param \stdClass $rule Règle.
     * @param array $result Classement en cours.
     * @return bool
     */
    private function in_scope(\stdClass $rule, array $result): bool {
        foreach (['scopetypes' => 'hourtype', 'scopecursus' => 'cursus'] as $scope => $field) {
            $allowed = array_map([self::class, 'key'], self::entries((string) $rule->$scope));
            if ($allowed && !in_array(self::key($result[$field]), $allowed, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Vrai si le public est la promotion entière : aucun groupe mentionné, ou tous les groupes
     * de la promotion présents.
     *
     * @param \stdClass $rule Règle de promotion.
     * @param string $public Public de la séance.
     * @return bool
     */
    private function whole_promotion(\stdClass $rule, string $public): bool {
        foreach ($this->audience($rule, $public) as $promotion => $groups) {
            if (isset($groups[''])) {
                continue;
            }
            if (array_diff_key($this->groups[$rule->id][$promotion] ?? [], $groups)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Promotions et groupes d'un public. L'expression de la règle dit comment un groupe s'écrit.
     *
     * @param \stdClass $rule Règle de promotion.
     * @param string $public Public de la séance.
     * @return array Promotion => [groupe => true] ; le groupe vide désigne la promotion sans groupe.
     */
    private function audience(\stdClass $rule, string $public): array {
        $regex = trim((string) $rule->pattern) === '' ? null : self::regex((string) $rule->pattern);
        $audience = [];
        foreach (self::entries($public) as $entry) {
            $group = '';
            if ($regex !== null && @preg_match($regex, $entry, $match) === 1 && $match[0] !== '') {
                $group = self::key($match[0]);
                $entry = str_replace($match[0], ' ', $entry);
            }
            $audience[self::key($entry)][$group] = true;
        }
        return $audience;
    }

    /**
     * Éléments d'une cellule à plusieurs valeurs.
     *
     * @param string $text Texte de la cellule.
     * @return string[]
     */
    private static function entries(string $text): array {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\n]/', $text)), 'strlen'));
    }

    /**
     * Forme de comparaison d'une valeur : sans casse ni espaces superflus.
     *
     * @param string $text Valeur.
     * @return string
     */
    private static function key(string $text): string {
        return \core_text::strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    /**
     * Expression régulière complète, insensible à la casse.
     *
     * @param string $pattern Expression, sans délimiteurs.
     * @return string
     */
    private static function regex(string $pattern): string {
        return '~' . str_replace('~', '\~', $pattern) . '~iu';
    }
}
