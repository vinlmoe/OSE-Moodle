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

use mod_ose\local\campaign_manager;
use mod_ose\local\config\config_manager;
use mod_ose\local\journal;
use mod_ose\local\source\batch_manager;
use mod_ose\local\source\c1;

/**
 * Règles de classement des séances d'une campagne : lecture, enregistrement, ordre, jeu livré,
 * reprise d'une campagne à l'autre, compteurs et simulation d'une modification.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hp_rules {
    /** @var string Liste du paramétrage : types d'heure qui entrent dans le préremplissage. */
    const COUNTED_LIST = 'hp_types_decomptes';

    /** @var int Nombre de séances montrées en exemple par une simulation. */
    const SAMPLE_SIZE = 10;

    /**
     * Règles d'une campagne, dans l'ordre.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass[]
     */
    public static function get_all(int $campaignid): array {
        global $DB;

        return $DB->get_records('ose_hp_rule', ['campaignid' => $campaignid], 'sortorder ASC, id ASC');
    }

    /**
     * Moteur de règles d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @param \stdClass[]|null $rules Règles à appliquer à la place de celles de la campagne.
     * @return hp_classifier
     */
    public static function classifier(int $campaignid, ?array $rules = null): hp_classifier {
        $list = config_manager::get_item(config_manager::content($campaignid), 'lists', self::COUNTED_LIST);
        return new hp_classifier($rules ?? self::get_all($campaignid), $list ? array_values($list['values']) : null);
    }

    /**
     * Contrôle une règle avant de l'enregistrer.
     *
     * @param array $data Champs de la règle.
     * @return string[] Champ => message.
     */
    public static function validate(array $data): array {
        $errors = [];
        if (trim((string) ($data['name'] ?? '')) === '') {
            $errors['name'] = get_string('required');
        }
        $effect = (string) ($data['effect'] ?? '');
        if (!in_array($effect, hp_classifier::EFFECTS, true)) {
            $errors['effect'] = get_string('required');
        }
        if (!hp_classifier::valid_pattern((string) ($data['pattern'] ?? ''))) {
            $errors['pattern'] = get_string('error:hprulepattern', 'mod_ose');
        }
        if (trim((string) ($data['value'] ?? '')) === '') {
            $errors['value'] = get_string('required');
        }
        if ($effect === hp_classifier::EFFECT_PROMOTION && trim((string) ($data['altvalue'] ?? '')) === '') {
            $errors['altvalue'] = get_string('required');
        }
        if ($effect !== hp_classifier::EFFECT_PROMOTION && trim((string) ($data['pattern'] ?? '')) !== '' && !self::fields($data)) {
            $errors['fields'] = get_string('error:hprulefields', 'mod_ose');
        }
        return $errors;
    }

    /**
     * Champs testés par une règle, tels que le formulaire ou un fichier les donne.
     *
     * @param array $data Champs de la règle.
     * @return string[]
     */
    private static function fields(array $data): array {
        $fields = $data['fields'] ?? [];
        if (!is_array($fields)) {
            $fields = explode(',', (string) $fields);
        } else if ($fields && !array_is_list($fields)) {
            $fields = array_keys(array_filter($fields));
        }
        return array_values(array_intersect(hp_classifier::FIELDS, array_map('trim', $fields)));
    }

    /**
     * Règle telle qu'elle est enregistrée.
     *
     * @param array $data Champs de la règle.
     * @return \stdClass
     */
    public static function record(array $data): \stdClass {
        $text = static function (string $key, int $length) use ($data): string {
            return \core_text::substr(trim((string) ($data[$key] ?? '')), 0, $length);
        };
        return (object) [
            'name' => $text('name', 255),
            'fields' => implode(',', self::fields($data)),
            'pattern' => trim((string) ($data['pattern'] ?? '')),
            'effect' => (string) ($data['effect'] ?? ''),
            'value' => $text('value', 100),
            'altvalue' => $text('altvalue', 100),
            'scopetypes' => $text('scopetypes', 255),
            'scopecursus' => $text('scopecursus', 255),
            'enabled' => (int) !empty($data['enabled']),
        ];
    }

    /**
     * Enregistre une règle. Une règle nouvelle prend la dernière place.
     *
     * @param \stdClass $campaign Campagne.
     * @param array $data Champs de la règle ; « id » pour une modification.
     * @return \stdClass La règle enregistrée.
     */
    public static function save(\stdClass $campaign, array $data): \stdClass {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        if ($errors = self::validate($data)) {
            throw new \moodle_exception('error:hpruleinvalid', 'mod_ose', '', implode(' ', $errors));
        }
        $record = self::record($data);
        $record->usermodified = (int) $USER->id;
        $record->timemodified = time();
        if (!empty($data['id'])) {
            $record->id = $DB->get_field('ose_hp_rule', 'id', ['id' => $data['id'], 'campaignid' => $campaign->id], MUST_EXIST);
            $DB->update_record('ose_hp_rule', $record);
            $action = 'hprule_updated';
        } else {
            $record->campaignid = $campaign->id;
            $record->sortorder = 1 + (int) $DB->get_field('ose_hp_rule', 'MAX(sortorder)', ['campaignid' => $campaign->id]);
            $record->id = $DB->insert_record('ose_hp_rule', $record);
            $action = 'hprule_created';
        }
        journal::add($campaign->oseid, $campaign->id, $action, 'hp_rule', $record->id, ['name' => $record->name]);
        return $DB->get_record('ose_hp_rule', ['id' => $record->id], '*', MUST_EXIST);
    }

    /**
     * Supprime une règle.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $ruleid Règle.
     */
    public static function delete(\stdClass $campaign, int $ruleid): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $rule = $DB->get_record('ose_hp_rule', ['id' => $ruleid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        $DB->delete_records('ose_hp_rule', ['id' => $rule->id]);
        journal::add($campaign->oseid, $campaign->id, 'hprule_deleted', 'hp_rule', $rule->id, ['name' => $rule->name]);
    }

    /**
     * Active ou désactive une règle.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $ruleid Règle.
     * @param bool $enabled Vrai pour l'activer.
     */
    public static function set_enabled(\stdClass $campaign, int $ruleid, bool $enabled): void {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        $rule = $DB->get_record('ose_hp_rule', ['id' => $ruleid, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        $DB->update_record('ose_hp_rule', (object) ['id' => $rule->id, 'enabled' => (int) $enabled,
            'usermodified' => $USER->id, 'timemodified' => time()]);
        journal::add($campaign->oseid, $campaign->id, $enabled ? 'hprule_enabled' : 'hprule_disabled', 'hp_rule', $rule->id, [
            'name' => $rule->name]);
    }

    /**
     * Monte ou descend une règle d'un rang.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $ruleid Règle.
     * @param int $direction -1 pour monter, 1 pour descendre.
     */
    public static function move(\stdClass $campaign, int $ruleid, int $direction): void {
        global $DB;

        campaign_manager::require_not_closed($campaign);
        $ids = array_keys(self::get_all((int) $campaign->id));
        $from = array_search($ruleid, $ids);
        $to = $from === false ? -1 : $from + ($direction < 0 ? -1 : 1);
        if ($from === false || !isset($ids[$to])) {
            return;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        $transaction = $DB->start_delegated_transaction();
        foreach ($ids as $index => $id) {
            $DB->set_field('ose_hp_rule', 'sortorder', $index + 1, ['id' => $id]);
        }
        $transaction->allow_commit();
        journal::add($campaign->oseid, $campaign->id, 'hprule_moved', 'hp_rule', $ruleid, ['position' => $to + 1]);
    }

    /**
     * Jeux de règles livrés avec le module.
     *
     * @return string[] Nom du jeu => chemin du fichier.
     */
    public static function presets(): array {
        global $CFG;

        $presets = [];
        foreach (glob($CFG->dirroot . '/mod/ose/db/presets/hp/*.json') as $file) {
            $presets[basename($file, '.json')] = $file;
        }
        return $presets;
    }

    /**
     * Remplace les règles de la campagne par celles d'un fichier.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $json Règles, en JSON.
     * @return int Nombre de règles chargées.
     */
    public static function import_json(\stdClass $campaign, string $json): int {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        $content = json_decode($json, true);
        if (!is_array($content) || !isset($content['rules']) || !is_array($content['rules'])) {
            throw new \moodle_exception('error:hprulefile', 'mod_ose');
        }
        $records = [];
        foreach (array_values($content['rules']) as $index => $data) {
            $data = (array) $data + ['enabled' => 1];
            if ($errors = self::validate($data)) {
                throw new \moodle_exception('error:hpruleinvalid', 'mod_ose', '', ($index + 1) . ' : ' . implode(' ', $errors));
            }
            $record = self::record($data);
            $record->campaignid = $campaign->id;
            $record->sortorder = $index + 1;
            $record->usermodified = (int) $USER->id;
            $record->timemodified = time();
            $records[] = $record;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('ose_hp_rule', ['campaignid' => $campaign->id]);
        $DB->insert_records('ose_hp_rule', $records);
        journal::add($campaign->oseid, $campaign->id, 'hprules_loaded', 'campaign', $campaign->id, ['count' => count($records)]);
        $transaction->allow_commit();
        return count($records);
    }

    /**
     * Charge un jeu de règles livré.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $name Nom du jeu.
     * @return int Nombre de règles chargées.
     */
    public static function load_preset(\stdClass $campaign, string $name): int {
        $presets = self::presets();
        if (!isset($presets[$name])) {
            throw new \moodle_exception('error:hprulefile', 'mod_ose');
        }
        return self::import_json($campaign, file_get_contents($presets[$name]));
    }

    /**
     * Règles de la campagne, en JSON : ce que import_json relit.
     *
     * @param int $campaignid Campagne.
     * @return string
     */
    public static function export_json(int $campaignid): string {
        $rules = [];
        foreach (self::get_all($campaignid) as $rule) {
            $rules[] = ['name' => $rule->name, 'fields' => $rule->fields, 'pattern' => (string) $rule->pattern,
                'effect' => $rule->effect, 'value' => $rule->value, 'altvalue' => $rule->altvalue,
                'scopetypes' => $rule->scopetypes, 'scopecursus' => $rule->scopecursus, 'enabled' => (int) $rule->enabled];
        }
        return json_encode(['rules' => $rules], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Reprend les règles de la campagne précédente.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne précédente.
     * @return int Nombre de règles reprises.
     */
    public static function copy(\stdClass $campaign, \stdClass $previous): int {
        $rules = self::get_all((int) $previous->id);
        return $rules ? self::import_json($campaign, self::export_json((int) $previous->id)) : 0;
    }

    /**
     * Lot d'emploi du temps en cours de la campagne.
     *
     * @param int $campaignid Campagne.
     * @return \stdClass|null
     */
    public static function current_batch(int $campaignid): ?\stdClass {
        global $DB;

        $current = null;
        foreach ($DB->get_records('ose_source_def', ['campaignid' => $campaignid, 'sourcetype' => c1::CODE], 'id ASC') as $def) {
            $current = batch_manager::current((int) $def->id) ?? $current;
        }
        return $current;
    }

    /**
     * Nombre de séances classées par chaque règle dans le lot en cours.
     *
     * @param int $campaignid Campagne.
     * @return int[] Règle => nombre de séances.
     */
    public static function hits(int $campaignid): array {
        global $DB;

        $hits = [];
        $batch = self::current_batch($campaignid);
        if (!$batch) {
            return $hits;
        }
        $lines = $DB->get_recordset('ose_source_line', ['batchid' => $batch->id], '', 'id, data');
        $seen = [];
        foreach ($lines as $line) {
            $data = (array) json_decode((string) $line->data, true);
            // Une séance à plusieurs enseignants donne plusieurs lignes : elle ne compte qu'une fois.
            if (empty($data['sessionid']) || isset($seen[$data['sessionid']])) {
                continue;
            }
            $seen[$data['sessionid']] = true;
            foreach (array_filter(explode(',', (string) ($data['rules'] ?? ''))) as $ruleid) {
                $hits[(int) $ruleid] = ($hits[(int) $ruleid] ?? 0) + 1;
            }
        }
        $lines->close();
        return $hits;
    }

    /**
     * Dit ce qu'un autre jeu de règles changerait sur les séances du lot en cours, sans rien écrire.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $rules Règles envisagées, dans l'ordre.
     * @return array total, typechanged, cursuschanged, countedchanged, sample (liste de [date, subject, before, after]).
     */
    public static function simulate(\stdClass $campaign, array $rules): array {
        global $DB;

        $result = ['total' => 0, 'typechanged' => 0, 'cursuschanged' => 0, 'countedchanged' => 0, 'sample' => []];
        $batch = self::current_batch((int) $campaign->id);
        if (!$batch) {
            return $result;
        }
        $rows = (array) json_decode((string) $DB->get_field('ose_source_batch', 'content', ['id' => $batch->id]), true);
        $rows = array_column($rows, 'data');
        $config = config_manager::content((int) $campaign->id);
        $before = (new c1($config, (int) $campaign->id))->sessions($rows, self::classifier((int) $campaign->id));
        $after = (new c1($config, (int) $campaign->id))->sessions($rows, self::classifier((int) $campaign->id, $rules));
        foreach ($before as $index => $old) {
            $new = $after[$index];
            $result['total']++;
            $changed = false;
            $counters = ['hourtype' => 'typechanged', 'cursus' => 'cursuschanged', 'counted' => 'countedchanged'];
            foreach ($counters as $field => $counter) {
                if ($old[$field] !== $new[$field]) {
                    $result[$counter]++;
                    $changed = true;
                }
            }
            if ($changed && count($result['sample']) < self::SAMPLE_SIZE) {
                $result['sample'][] = ['date' => $old['date'], 'subject' => $old['subject'], 'memo' => $old['memo'],
                    'before' => trim($old['hourtype'] . ' / ' . $old['cursus'], ' /'),
                    'after' => trim($new['hourtype'] . ' / ' . $new['cursus'], ' /')];
            }
        }
        return $result;
    }

    /**
     * Applique les règles au lot en cours s'il attend encore la décision du gestionnaire.
     *
     * @param \stdClass $campaign Campagne.
     * @return bool Vrai si le lot a été reclassé ; faux s'il faudra une nouvelle synchronisation.
     */
    public static function reclassify(\stdClass $campaign): bool {
        $batch = self::current_batch((int) $campaign->id);
        if (!$batch || $batch->state !== batch_manager::STATE_CHECKED) {
            return false;
        }
        batch_manager::reanalyse((int) $batch->id);
        return true;
    }
}
