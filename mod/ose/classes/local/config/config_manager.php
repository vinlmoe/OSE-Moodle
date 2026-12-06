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

namespace mod_ose\local\config;

use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\campaign_manager;
use mod_ose\local\journal;

/**
 * Paramétrage des calculs d'une campagne : contenu, brouillon, versions, export et import.
 *
 * Le paramétrage est un document (listes de valeurs, variables, tables, rubriques, indicateurs
 * et formules) dont chaque enregistrement crée une version. Le code ne connaît que sa forme :
 * aucune valeur ni aucune formule métier n'y figure.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_manager {
    /** Sections du paramétrage, dans l'ordre des pages. */
    const SECTIONS = ['lists', 'trainings', 'variables', 'tables', 'referential', 'rubrics', 'synthesis', 'circuits', 'rules',
        'payment', 'cneca', 'hints'];

    /** Sections faites d'une suite ordonnée de formules nommées. */
    const FORMULA_SECTIONS = ['synthesis', 'circuits', 'payment', 'cneca', 'hints'];

    /** Séparateur des colonnes dans les zones de texte à plusieurs colonnes. */
    const COLUMN_SEPARATOR = '|';

    /**
     * Paramétrage vide.
     *
     * @return array
     */
    public static function empty_content(): array {
        return ['label' => '', 'departments' => []] + array_fill_keys(self::SECTIONS, []);
    }

    /**
     * Met un paramétrage en forme : toutes les sections présentes, tous les champs présents,
     * types constants. Deux paramétrages égaux ont ainsi la même écriture.
     *
     * @param array $content Paramétrage, éventuellement incomplet.
     * @return array
     */
    public static function normalise(array $content): array {
        $clean = self::empty_content();
        $clean['label'] = trim((string) ($content['label'] ?? ''));
        foreach ((array) ($content['departments'] ?? []) as $dept) {
            $clean['departments'][] = ['name' => trim((string) ($dept['name'] ?? '')),
                'campus' => trim((string) ($dept['campus'] ?? ''))];
        }
        foreach (self::SECTIONS as $section) {
            foreach ((array) ($content[$section] ?? []) as $item) {
                $clean[$section][] = self::normalise_item($section, (array) $item);
            }
        }
        return $clean;
    }

    /**
     * Met en forme un élément d'une section.
     *
     * @param string $section Section.
     * @param array $item Élément.
     * @return array
     */
    public static function normalise_item(string $section, array $item): array {
        $text = static function ($value): string {
            return trim((string) ($value ?? ''));
        };
        $base = ['id' => $text($item['id'] ?? ''), 'label' => $text($item['label'] ?? '')];
        switch ($section) {
            case 'lists':
                return $base + [
                    'values' => array_values(array_filter(array_map($text, (array) ($item['values'] ?? [])), 'strlen')),
                    'realised' => array_values(array_filter(array_map($text, (array) ($item['realised'] ?? [])), 'strlen')),
                ];
            case 'trainings':
                return $base + [
                    'count' => $text($item['count'] ?? \mod_ose\local\activity\training::COUNT_INFO),
                    'proof' => $text($item['proof'] ?? \mod_ose\local\activity\training::PROOF_NONE),
                    'description' => $text($item['description'] ?? ''),
                ];
            case 'variables':
                return $base + [
                    'value' => self::scalar($item['value'] ?? ''),
                    'unit' => $text($item['unit'] ?? ''),
                    'description' => $text($item['description'] ?? ''),
                ];
            case 'tables':
                $rows = [];
                foreach ((array) ($item['rows'] ?? []) as $row) {
                    $rows[] = ['keys' => array_values(array_map($text, (array) ($row['keys'] ?? []))),
                        'value' => self::scalar($row['value'] ?? '')];
                }
                return $base + ['keys' => array_values(array_filter(array_map($text, (array) ($item['keys'] ?? [])), 'strlen')),
                    'rows' => $rows];
            case 'referential':
                // Phrases du référentiel, données pour information : aucune n'entre dans un calcul.
                return $base + [
                    'rubric' => $text($item['rubric'] ?? ''),
                    'list' => $text($item['list'] ?? ''),
                    'text' => $text($item['text'] ?? ''),
                    'ref' => $text($item['ref'] ?? ''),
                    'unit' => $text($item['unit'] ?? ''),
                    'counted' => !isset($item['counted']) || !empty($item['counted']),
                    'description' => $text($item['description'] ?? ''),
                ];
            case 'rubrics':
                $fields = [];
                foreach ((array) ($item['fields'] ?? []) as $field) {
                    $fields[] = [
                        'id' => $text($field['id'] ?? ''),
                        'label' => $text($field['label'] ?? ''),
                        'type' => $text($field['type'] ?? 'text'),
                        'list' => $text($field['list'] ?? ''),
                        'required' => !empty($field['required']),
                        'editable' => !empty($field['editable']),
                    ];
                }
                $caps = [];
                foreach ((array) ($item['caps'] ?? []) as $cap) {
                    $caps[] = ['id' => $text($cap['id'] ?? ''), 'label' => $text($cap['label'] ?? ''),
                        'condition' => $text($cap['condition'] ?? ''), 'formula' => $text($cap['formula'] ?? '')];
                }
                return $base + [
                    'enabled' => !isset($item['enabled']) || !empty($item['enabled']),
                    'fields' => $fields,
                    'base' => $text($item['base'] ?? ''),
                    'unit' => $text($item['unit'] ?? ''),
                    'direct' => !empty($item['direct']),
                    'formula' => $text($item['formula'] ?? ''),
                    'caps' => $caps,
                ];
            case 'circuits':
                return $base + [
                    'formula' => $text($item['formula'] ?? ''),
                    'description' => $text($item['description'] ?? ''),
                    'column' => $text($item['column'] ?? ''),
                    'role' => $text($item['role'] ?? \mod_ose\local\verification\vocabulary::ROLE_SERVICE),
                ];
            case 'payment':
                return $base + [
                    'formula' => $text($item['formula'] ?? ''),
                    'description' => $text($item['description'] ?? ''),
                    'role' => $text($item['role'] ?? ''),
                ];
            case 'cneca':
                return $base + [
                    'formula' => $text($item['formula'] ?? ''),
                    'description' => $text($item['description'] ?? ''),
                    'axis' => $text($item['axis'] ?? \mod_ose\local\output\vocabulary::AXIS_ROW),
                ];
            case 'rules':
                $words = static function ($value) use ($text): array {
                    $list = is_array($value) ? $value : explode(',', (string) $value);
                    return array_values(array_filter(array_map($text, $list), 'strlen'));
                };
                return $base + [
                    'rubric' => $text($item['rubric'] ?? ''),
                    'category' => $text($item['category'] ?? ''),
                    'enabled' => !isset($item['enabled']) || !empty($item['enabled']),
                    'scope' => $text($item['scope'] ?? \mod_ose\local\verification\vocabulary::SCOPE_NEVER),
                    'groupby' => $words($item['groupby'] ?? []),
                    'compare' => $text($item['compare'] ?? \mod_ose\local\verification\vocabulary::COMPARE_LINE_EQTD),
                    'initialcategories' => $words($item['initialcategories'] ?? []),
                    'tolerance' => self::scalar($item['tolerance'] ?? 0),
                    'circuit' => $text($item['circuit'] ?? ''),
                    'fallback' => $text($item['fallback'] ?? \mod_ose\local\verification\vocabulary::FALLBACK_NONE),
                    'description' => $text($item['description'] ?? ''),
                ];
        }
        return $base + ['formula' => $text($item['formula'] ?? ''), 'description' => $text($item['description'] ?? '')];
    }

    /**
     * Lit une valeur saisie : un nombre (virgule ou point) reste un nombre, le reste un texte.
     *
     * @param mixed $value Valeur.
     * @return float|int|string
     */
    public static function scalar($value) {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        $text = trim((string) $value);
        $number = str_replace(',', '.', $text);
        if ($number !== '' && is_numeric($number)) {
            return $number == (int) $number && strpos($number, '.') === false ? (int) $number : (float) $number;
        }
        return $text;
    }

    /**
     * Version en vigueur d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass|null Nul si la campagne n'a encore aucun paramétrage.
     */
    public static function current(int $campaignid): ?\stdClass {
        global $DB;

        $records = $DB->get_records('ose_config', ['campaignid' => $campaignid], 'version DESC', '*', 0, 1);
        return $records ? reset($records) : null;
    }

    /**
     * Numéro de la version en vigueur, 0 s'il n'y en a aucune.
     *
     * @param int $campaignid Campagne.
     * @return int
     */
    public static function current_version(int $campaignid): int {
        $current = self::current($campaignid);
        return $current ? (int) $current->version : 0;
    }

    /**
     * Contenu d'une version (la version en vigueur par défaut).
     *
     * @param int $campaignid Campagne.
     * @param int $version Numéro de version, 0 pour la version en vigueur.
     * @return array
     */
    public static function content(int $campaignid, int $version = 0): array {
        global $DB;

        $record = $version ? $DB->get_record('ose_config', ['campaignid' => $campaignid, 'version' => $version], '*', MUST_EXIST)
            : self::current($campaignid);
        return $record ? self::normalise((array) json_decode($record->content, true)) : self::empty_content();
    }

    /**
     * Versions d'une campagne, la plus récente en tête, sans leur contenu.
     *
     * @param int $campaignid Campagne.
     * @param int $limitfrom Première ligne.
     * @param int $limitnum Nombre de lignes.
     * @return \stdClass[]
     */
    public static function versions(int $campaignid, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB;

        return $DB->get_records(
            'ose_config',
            ['campaignid' => $campaignid],
            'version DESC',
            'id, campaignid, version, reason, changes, usermodified, timecreated',
            $limitfrom,
            $limitnum
        );
    }

    /**
     * Brouillon d'un gestionnaire.
     *
     * @param int $campaignid Campagne.
     * @param int $userid Gestionnaire.
     * @return \stdClass|null
     */
    public static function draft(int $campaignid, int $userid): ?\stdClass {
        global $DB;

        return $DB->get_record('ose_config_draft', ['campaignid' => $campaignid, 'userid' => $userid]) ?: null;
    }

    /**
     * Contenu sur lequel un gestionnaire travaille : son brouillon s'il en a un, sinon la version
     * en vigueur.
     *
     * @param int $campaignid Campagne.
     * @param int $userid Gestionnaire.
     * @return array [contenu, version de départ, vrai si c'est un brouillon].
     */
    public static function working(int $campaignid, int $userid): array {
        $draft = self::draft($campaignid, $userid);
        if ($draft) {
            return [self::normalise((array) json_decode($draft->content, true)), (int) $draft->baseversion, true];
        }
        return [self::content($campaignid), self::current_version($campaignid), false];
    }

    /**
     * Enregistre le brouillon d'un gestionnaire. Rien n'est appliqué à la campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Gestionnaire.
     * @param array $content Contenu.
     */
    public static function save_draft(\stdClass $campaign, int $userid, array $content): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $draft = self::draft($campaign->id, $userid);
        $record = (object) [
            'campaignid' => $campaign->id,
            'userid' => $userid,
            'content' => json_encode(self::normalise($content), JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ];
        if ($draft) {
            $record->id = $draft->id;
            $DB->update_record('ose_config_draft', $record);
        } else {
            // Le brouillon retient la version dont il part : s'il en paraît une autre entre-temps,
            // l'enregistrement sera refusé plutôt que de la recouvrir.
            $record->baseversion = self::current_version($campaign->id);
            $DB->insert_record('ose_config_draft', $record);
        }
    }

    /**
     * Abandonne le brouillon d'un gestionnaire.
     *
     * @param int $campaignid Campagne.
     * @param int $userid Gestionnaire.
     */
    public static function discard_draft(int $campaignid, int $userid): void {
        global $DB;

        $DB->delete_records('ose_config_draft', ['campaignid' => $campaignid, 'userid' => $userid]);
    }

    /**
     * Pose ou remplace un élément d'une section.
     *
     * @param array $content Paramétrage.
     * @param string $section Section.
     * @param array $item Élément.
     * @param string $originalid Identifiant de l'élément remplacé, vide pour un ajout.
     * @return array Paramétrage modifié.
     */
    public static function set_item(array $content, string $section, array $item, string $originalid = ''): array {
        $item = self::normalise_item($section, $item);
        foreach ($content[$section] as $index => $existing) {
            if ($originalid !== '' && $existing['id'] === $originalid) {
                $content[$section][$index] = $item;
                return $content;
            }
        }
        $content[$section][] = $item;
        return $content;
    }

    /**
     * Retire un élément d'une section.
     *
     * @param array $content Paramétrage.
     * @param string $section Section.
     * @param string $id Identifiant de l'élément.
     * @return array Paramétrage modifié.
     */
    public static function delete_item(array $content, string $section, string $id): array {
        $content[$section] = array_values(array_filter($content[$section], static function (array $item) use ($id): bool {
            return $item['id'] !== $id;
        }));
        return $content;
    }

    /**
     * Cherche un élément.
     *
     * @param array $content Paramétrage.
     * @param string $section Section.
     * @param string $id Identifiant.
     * @return array|null
     */
    public static function get_item(array $content, string $section, string $id): ?array {
        foreach ($content[$section] ?? [] as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Différences entre deux paramétrages.
     *
     * @param array $old Ancien.
     * @param array $new Nouveau.
     * @return array [['section' => string, 'id' => string, 'change' => added|removed|modified]].
     */
    public static function diff(array $old, array $new): array {
        $changes = [];
        foreach (self::SECTIONS as $section) {
            $before = array_column($old[$section] ?? [], null, 'id');
            $after = array_column($new[$section] ?? [], null, 'id');
            foreach ($after as $id => $item) {
                if (!isset($before[$id])) {
                    $changes[] = ['section' => $section, 'id' => (string) $id, 'change' => 'added'];
                } else if (json_encode($before[$id]) !== json_encode($item)) {
                    $changes[] = ['section' => $section, 'id' => (string) $id, 'change' => 'modified'];
                }
            }
            foreach (array_diff_key($before, $after) as $id => $item) {
                $changes[] = ['section' => $section, 'id' => (string) $id, 'change' => 'removed'];
            }
            $sameitems = !array_diff_key($before, $after) && !array_diff_key($after, $before);
            if ($sameitems && array_keys($before) !== array_keys($after)) {
                $changes[] = ['section' => $section, 'id' => '*', 'change' => 'reordered'];
            }
        }
        foreach (['label', 'departments'] as $key) {
            if (json_encode($old[$key] ?? null) !== json_encode($new[$key] ?? null)) {
                $changes[] = ['section' => $key, 'id' => '*', 'change' => 'modified'];
            }
        }
        return $changes;
    }

    /**
     * Différences entre deux paramétrages, avec pour chaque élément modifié les valeurs qui
     * changent : formule, valeur, ligne de table, valeur de liste… L'administrateur voit ainsi
     * « 1,5 → 1,6 » et non seulement « modifié ».
     *
     * @param array $old Ancien.
     * @param array $new Nouveau.
     * @return array diff(), chaque entrée complétée de details : [['field', 'old', 'new']] (texte, vide
     *      quand la valeur n'existe pas de ce côté).
     */
    public static function describe_changes(array $old, array $new): array {
        $changes = self::diff($old, $new);
        foreach ($changes as &$change) {
            $section = $change['section'];
            if (in_array($section, ['label', 'departments'], true)) {
                $before = self::flatten_value($section, $old[$section] ?? '');
                $after = self::flatten_value($section, $new[$section] ?? '');
            } else if ($change['id'] === '*') {
                $before = ['order' => implode(', ', array_column($old[$section] ?? [], 'id'))];
                $after = ['order' => implode(', ', array_column($new[$section] ?? [], 'id'))];
            } else {
                $itembefore = self::get_item($old, $section, $change['id']);
                $itemafter = self::get_item($new, $section, $change['id']);
                $before = $itembefore ? self::flatten_item($itembefore) : [];
                $after = $itemafter ? self::flatten_item($itemafter) : [];
            }
            $change['details'] = [];
            foreach (array_keys($before + $after) as $field) {
                $from = $before[$field] ?? '';
                $to = $after[$field] ?? '';
                if ($from !== $to) {
                    $change['details'][] = ['field' => (string) $field, 'old' => $from, 'new' => $to];
                }
            }
        }
        unset($change);
        return $changes;
    }

    /**
     * Élément du paramétrage mis à plat : un champ par valeur comparable.
     *
     * @param array $item Élément normalisé.
     * @return string[] Champ (« rows[EC].value », « caps[plafond].formula »…) => valeur écrite.
     */
    public static function flatten_item(array $item): array {
        $flat = [];
        foreach ($item as $field => $value) {
            if ($field === 'id') {
                continue;
            }
            $flat += self::flatten_value((string) $field, $value);
        }
        return $flat;
    }

    /**
     * Une valeur mise à plat : les listes de valeurs simples restent une ligne, les suites
     * d'objets (lignes de table, champs, plafonds) se détaillent par identifiant ou par clé.
     *
     * @param string $field Nom du champ.
     * @param mixed $value Valeur.
     * @return string[]
     */
    private static function flatten_value(string $field, $value): array {
        if (!is_array($value)) {
            return [$field => is_bool($value) ? get_string($value ? 'yes' : 'no') : self::format_scalar($value)];
        }
        $scalars = array_filter($value, static function ($element): bool {
            return !is_array($element);
        });
        if (count($scalars) === count($value)) {
            return [$field => implode(' · ', array_map([self::class, 'format_scalar'], $value))];
        }
        $flat = [];
        foreach (array_values($value) as $index => $element) {
            $element = (array) $element;
            if (isset($element['id']) && $element['id'] !== '') {
                $key = $element['id'];
            } else if (isset($element['keys'])) {
                $key = implode(' ' . self::COLUMN_SEPARATOR . ' ', (array) $element['keys']);
            } else if (isset($element['name'])) {
                $key = $element['name'];
            } else {
                $key = (string) ($index + 1);
            }
            foreach ($element as $subfield => $subvalue) {
                if (in_array($subfield, ['id', 'keys'], true)) {
                    continue;
                }
                foreach (self::flatten_value((string) $subfield, $subvalue) as $name => $text) {
                    $flat[$field . '[' . $key . '].' . $name] = $text;
                }
            }
        }
        return $flat;
    }

    /**
     * Recopie une version dans le brouillon d'un gestionnaire, pour la restaurer : rien n'est
     * appliqué, la restauration repasse par la simulation et le motif comme toute version. Un
     * brouillon en cours est remplacé ; il part de la version en vigueur.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $userid Gestionnaire.
     * @param int $version Version à restaurer.
     * @return array Contenu recopié.
     */
    public static function restore_to_draft(\stdClass $campaign, int $userid, int $version): array {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $content = self::content((int) $campaign->id, $version);
        $transaction = $DB->start_delegated_transaction();
        self::discard_draft((int) $campaign->id, $userid);
        self::save_draft($campaign, $userid, $content);
        $transaction->allow_commit();
        return $content;
    }

    /**
     * Enregistre une nouvelle version du paramétrage.
     *
     * Refusée si le contenu est fautif, s'il ne change rien, si une autre version a paru depuis
     * celle dont on est parti, ou si le motif manque alors que les agents déclarent déjà.
     *
     * @param \stdClass $campaign Campagne.
     * @param array $content Nouveau contenu.
     * @param int $baseversion Version dont on est parti.
     * @param string $reason Motif.
     * @return \stdClass La version créée.
     */
    public static function save_version(\stdClass $campaign, array $content, int $baseversion, string $reason = ''): \stdClass {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        $content = self::normalise($content);
        $errors = (new config_validator(new formula_evaluator()))->validate($content);
        if ($errors) {
            throw new \moodle_exception('error:configinvalid', 'mod_ose', '', implode(' ', $errors));
        }
        $reason = trim($reason);
        $states = campaign_manager::STATES;
        $declaring = array_search($campaign->state, $states, true)
            >= array_search(campaign_manager::STATE_DECLARATION, $states, true);
        if ($declaring && $reason === '') {
            throw new \moodle_exception('error:configreasonrequired', 'mod_ose');
        }

        $factory = \core\lock\lock_config::get_lock_factory('mod_ose_config');
        $lock = $factory->get_lock('ose_config_' . $campaign->id, 10);
        if (!$lock) {
            throw new \moodle_exception('error:configstale', 'mod_ose');
        }
        try {
            // Deux gestionnaires partis de la même version : le second ne recouvre pas le premier.
            if (self::current_version($campaign->id) !== $baseversion) {
                throw new \moodle_exception('error:configstale', 'mod_ose');
            }
            $changes = self::diff(self::content($campaign->id), $content);
            if (!$changes) {
                throw new \moodle_exception('error:confignochange', 'mod_ose');
            }
            $record = (object) [
                'campaignid' => $campaign->id,
                'version' => $baseversion + 1,
                'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
                'reason' => $reason,
                'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE),
                'usermodified' => $USER->id,
                'timecreated' => time(),
            ];
            $transaction = $DB->start_delegated_transaction();
            $record->id = $DB->insert_record('ose_config', $record);
            self::discard_draft($campaign->id, $USER->id);
            journal::add($campaign->oseid, $campaign->id, 'config_saved', 'config', $record->id, [
                'version' => $record->version,
                'reason' => $reason,
                'changes' => count($changes),
                // Dès que les agents déclarent, une nouvelle version appelle le recalcul de la campagne.
                'recalculation' => $declaring,
            ]);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        \mod_ose\event\config_saved::create([
            'objectid' => $record->id,
            'context' => campaign_manager::context($campaign->oseid),
            'other' => ['label' => $campaign->label, 'version' => $record->version],
        ])->trigger();

        return $record;
    }

    /**
     * Écrit un paramétrage en JSON, lisible et stable.
     *
     * @param array $content Paramétrage.
     * @return string
     */
    public static function export_json(array $content): string {
        return json_encode(self::normalise($content), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Écrit en JSON le seul référentiel d'un paramétrage, avec les valeurs que le barème donne à
     * ses phrases. Les valeurs sont là pour le lecteur du fichier : à l'import, elles sont
     * ignorées et se relisent dans le barème de la campagne qui l'importe.
     *
     * @param array $content Paramétrage.
     * @return string
     */
    public static function export_referential_json(array $content): string {
        $content = self::normalise($content);
        $items = [];
        foreach ($content['referential'] as $item) {
            $items[] = $item + ['value' => referential::value($content, $item)];
        }
        return json_encode(['referential' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Lit un paramétrage écrit en JSON.
     *
     * @param string $json Texte.
     * @return array Paramétrage normalisé.
     */
    public static function import_json(string $json): array {
        $data = json_decode($json, true);
        if (!is_array($data) || !array_intersect(self::SECTIONS, array_keys($data))) {
            throw new \moodle_exception('error:configjson', 'mod_ose');
        }
        // Un fichier lisible mais mal formé (une section qui n'est pas une suite d'éléments, un
        // élément qui n'est pas un objet) est refusé avec le même message, pas avec une erreur PHP.
        try {
            return self::normalise($data);
        } catch (\TypeError | \ValueError $error) {
            throw new \moodle_exception('error:configjson', 'mod_ose');
        }
    }

    /**
     * Lit un paramétrage écrit en JSON et le reporte sur un paramétrage existant : seules les
     * sections que le fichier contient sont remplacées. Un fichier qui ne porte que le
     * référentiel, par exemple, met à jour le référentiel sans toucher au barème.
     *
     * @param array $content Paramétrage de départ (le brouillon).
     * @param string $json Texte.
     * @return array Paramétrage normalisé.
     */
    public static function import_json_into(array $content, string $json): array {
        $imported = self::import_json($json);
        $present = array_keys((array) json_decode($json, true));
        $merged = self::normalise($content);
        foreach (array_merge(['label', 'departments'], self::SECTIONS) as $key) {
            if (in_array($key, $present, true)) {
                $merged[$key] = $imported[$key];
            }
        }
        return $merged;
    }

    /**
     * Jeux de paramètres livrés avec le module.
     *
     * @return string[] Nom du jeu => chemin du fichier.
     */
    public static function presets(): array {
        global $CFG;

        $presets = [];
        foreach (glob($CFG->dirroot . '/mod/ose/db/presets/*.json') as $path) {
            $presets[basename($path, '.json')] = $path;
        }
        return $presets;
    }

    /**
     * Charge un jeu livré dans une campagne qui n'a pas encore de paramétrage, et crée ses
     * départements si la campagne n'en a aucun.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $name Nom du jeu.
     * @return \stdClass La version créée.
     */
    public static function apply_preset(\stdClass $campaign, string $name): \stdClass {
        global $DB;

        $presets = self::presets();
        if (!isset($presets[$name])) {
            throw new \moodle_exception('error:configpreset', 'mod_ose');
        }
        $content = self::import_json(file_get_contents($presets[$name]));
        // Version et départements ensemble ou pas du tout : un échec ne laisse pas de départements
        // sans paramétrage.
        $transaction = $DB->start_delegated_transaction();
        try {
            $version = self::save_version($campaign, $content, 0, get_string('configpresetreason', 'mod_ose', $name));
            if (!$DB->record_exists('ose_dept', ['campaignid' => $campaign->id])) {
                $now = time();
                foreach ($content['departments'] as $index => $dept) {
                    $DB->insert_record('ose_dept', (object) ['campaignid' => $campaign->id, 'name' => $dept['name'],
                        'campus' => $dept['campus'], 'sortorder' => $index, 'timecreated' => $now, 'timemodified' => $now]);
                }
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        return $version;
    }

    /**
     * Ce que le chargement d'un jeu livré va créer, pour la page de confirmation.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $name Nom du jeu.
     * @return array name, rubrics, variables, departments (créés, 0 si la campagne en a déjà).
     */
    public static function preset_summary(\stdClass $campaign, string $name): array {
        global $DB;

        $presets = self::presets();
        if (!isset($presets[$name])) {
            throw new \moodle_exception('error:configpreset', 'mod_ose');
        }
        $content = self::import_json(file_get_contents($presets[$name]));
        return ['name' => $name, 'rubrics' => count($content['rubrics']), 'variables' => count($content['variables']),
            'departments' => $DB->record_exists('ose_dept', ['campaignid' => $campaign->id]) ? 0 : count($content['departments'])];
    }

    /**
     * Copie dans une nouvelle campagne le paramétrage en vigueur d'une autre. À appeler dans la
     * transaction qui crée la campagne.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @return int 1 si un paramétrage a été copié, 0 sinon (aucun, ou refusé par les contrôles et
     *     laissé en brouillon).
     */
    public static function copy(\stdClass $campaign, \stdClass $previous): int {
        global $DB, $USER;

        $source = self::current($previous->id);
        if (!$source) {
            return 0;
        }
        // Les contrôles ont pu se renforcer depuis l'an passé : un paramétrage qui ne passe plus
        // n'est pas mis en vigueur ; il devient le brouillon de la personne qui crée la campagne,
        // à corriger avant d'enregistrer la première version.
        $content = self::normalise((array) json_decode((string) $source->content, true));
        $errors = (new config_validator(new formula_evaluator()))->validate($content);
        if ($errors) {
            self::save_draft($campaign, (int) $USER->id, $content);
            journal::add($campaign->oseid, $campaign->id, 'config_copy_invalid', 'campaign', (int) $campaign->id, [
                'from' => (int) $previous->id, 'errors' => $errors]);
            return 0;
        }
        $DB->insert_record('ose_config', (object) [
            'campaignid' => $campaign->id,
            'version' => 1,
            'content' => $source->content,
            'reason' => get_string('configcopyreason', 'mod_ose', $previous->label),
            'changes' => json_encode([]),
            'usermodified' => $USER->id,
            'timecreated' => time(),
        ]);
        return 1;
    }

    /**
     * Découpe une zone de texte à colonnes : une ligne par élément, colonnes séparées par « | ».
     *
     * @param string $text Texte saisi.
     * @return array[] Colonnes de chaque ligne non vide.
     */
    public static function parse_columns(string $text): array {
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            if (trim($line) !== '') {
                $lines[] = array_map('trim', explode(self::COLUMN_SEPARATOR, $line));
            }
        }
        return $lines;
    }

    /**
     * Lignes d'une table écrites en texte : « clé | clé = valeur ».
     *
     * @param array $rows Lignes de la table.
     * @return string
     */
    public static function format_rows(array $rows): string {
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = implode(' ' . self::COLUMN_SEPARATOR . ' ', $row['keys']) . ' = ' . self::format_scalar($row['value']);
        }
        return implode("\n", $lines);
    }

    /**
     * Lit les lignes d'une table écrites en texte.
     *
     * @param string $text Texte saisi.
     * @return array Lignes de la table.
     */
    public static function parse_rows(string $text): array {
        $rows = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cut = strrpos($line, '=');
            $keys = $cut === false ? $line : substr($line, 0, $cut);
            $rows[] = ['keys' => array_map('trim', explode(self::COLUMN_SEPARATOR, $keys)),
                'value' => $cut === false ? '' : trim(substr($line, $cut + 1))];
        }
        return $rows;
    }

    /**
     * Écrit une valeur pour l'affichage ou la saisie.
     *
     * @param mixed $value Valeur.
     * @return string
     */
    public static function format_scalar($value): string {
        if (is_float($value)) {
            return str_replace('.', get_string('decsep', 'langconfig'), rtrim(rtrim(sprintf('%.4F', $value), '0'), '.'));
        }
        return (string) $value;
    }
}
