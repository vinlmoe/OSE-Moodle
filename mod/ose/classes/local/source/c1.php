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

namespace mod_ose\local\source;

use mod_ose\local\connector\hp_classifier;
use mod_ose\local\connector\hp_parser;
use mod_ose\local\connector\hp_rules;

/**
 * Type C1 : séances de l'emploi du temps, venues du service web ou du fichier d'extraction.
 * Une ligne de l'extraction couvre souvent une période : elle est développée en une séance par
 * semaine, puis chaque séance est classée par les règles de la campagne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class c1 extends source_type {
    /** @var string Code du type. */
    const CODE = 'C1';

    /** @var hp_classifier|null Moteur de règles de la campagne. */
    private $classifier = null;

    /**
     * Champs du type : les colonnes de l'extraction.
     *
     * @return array
     */
    protected function definition(): array {
        return [
            'sessionid' => [],
            'hpduration' => ['required' => true],
            'hpperiod' => ['required' => true],
            'slot' => [],
            'public' => [],
            'subject' => [],
            'teacher' => ['type' => self::NAMES],
            'room' => [],
            'memo' => [],
        ];
    }

    /**
     * Le type n'est pas proposé aux déposants : il est alimenté par un connecteur.
     *
     * @return bool
     */
    public function from_connector(): bool {
        return true;
    }

    /**
     * Relève les groupes de chaque promotion avant de classer les séances.
     *
     * @param array $rows Lignes déposées : champ => texte.
     */
    public function prepare(array $rows): void {
        $this->classifier = hp_rules::classifier($this->campaignid);
        $this->classifier->prepare(array_column($rows, 'public'));
    }

    /**
     * Séances d'une ligne : une par semaine de la période, classées.
     *
     * @param array $data Champs.
     * @return array
     */
    public function expand(array $data): array {
        if ($this->classifier === null) {
            $this->prepare([$data]);
        }
        $reason = self::rejection($data);
        if ($reason !== null) {
            // Ligne non retenue : elle reste dans le lot avec son motif, sans désigner personne.
            return [$this->item($data + ['retained' => '0'], null, [get_string('hpreject:' . $reason, 'mod_ose')])];
        }
        $items = [];
        foreach ($this->line_sessions($data, $this->classifier) as $session) {
            $session['counted'] = $session['counted'] ? '1' : '0';
            $items[] = $this->item($session, $data['teacher'] !== '' ? $data['teacher'] : null);
        }
        return $items;
    }

    /**
     * Séances de plusieurs lignes, classées par un moteur donné : sert à simuler un autre jeu de règles.
     *
     * @param array $rows Lignes déposées : champ => texte.
     * @param hp_classifier $classifier Moteur de règles.
     * @return array Séances, dans l'ordre des lignes.
     */
    public function sessions(array $rows, hp_classifier $classifier): array {
        $classifier->prepare(array_column($rows, 'public'));
        $sessions = [];
        foreach ($rows as $row) {
            $data = [];
            foreach (array_keys($this->fields()) as $field) {
                $data[$field] = trim((string) ($row[$field] ?? ''));
            }
            if (self::rejection($data) === null) {
                $sessions = array_merge($sessions, $this->line_sessions($data, $classifier));
            }
        }
        return $sessions;
    }

    /**
     * Motif pour lequel une ligne n'est pas retenue.
     *
     * @param array $data Champs.
     * @return string|null « date », « duration », « slot », ou nul si la ligne est exploitable.
     */
    public static function rejection(array $data): ?string {
        if (!hp_parser::dates((string) $data['hpperiod'])) {
            return 'date';
        }
        $hours = hp_parser::duration((string) $data['hpduration']);
        if ($hours === null || $hours <= 0 || $hours >= DAYSECS / HOURSECS) {
            return 'duration';
        }
        return hp_parser::has_time((string) $data['slot']) ? null : 'slot';
    }

    /**
     * Séances d'une ligne exploitable.
     *
     * @param array $data Champs.
     * @param hp_classifier $classifier Moteur de règles.
     * @return array
     */
    private function line_sessions(array $data, hp_classifier $classifier): array {
        $dates = hp_parser::dates($data['hpperiod']);
        $class = $classifier->classify($data);
        $class['rules'] = implode(',', $class['rules']);
        // Sans identifiant fourni par le service, la séance est reconnue à son contenu : la même
        // ligne relue donne le même identifiant.
        $root = $data['sessionid'] !== '' ? $data['sessionid'] : substr(sha1(json_encode($data)), 0, 16);
        $sessions = [];
        foreach ($dates as $date) {
            $sessions[] = [
                'sessionid' => count($dates) > 1 ? $root . '@' . $date : $root,
                'date' => $date,
                'hours' => (string) hp_parser::duration($data['hpduration']),
                'expanded' => count($dates) > 1 ? '1' : '0',
                'retained' => '1',
            ] + $class + $data;
        }
        return $sessions;
    }

    /**
     * Champs techniques ajoutés par l'analyse.
     *
     * @return string[]
     */
    public function technical_fields(): array {
        return ['expanded', 'retained', 'counted', 'rules'];
    }
}
