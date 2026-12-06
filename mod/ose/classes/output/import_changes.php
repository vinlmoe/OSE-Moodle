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

namespace mod_ose\output;

use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Ce qu'une ligne d'import changera dans la fiche d'un agent (gabarit mod_ose/import_changes) :
 * chaque champ, valeur actuelle puis valeur importée. L'aperçu dit ainsi ce qui sera écrasé, pas
 * seulement quels champs le seront.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_changes implements renderable, templatable {
    /** Champs de date de la fiche. */
    const DATE_FIELDS = ['leavestart', 'leaveend'];

    /** Champs oui / non de la fiche. */
    const FLAG_FIELDS = ['parttime', 'januaryentry', 'onleave', 'included'];

    /** @var array Champ => nouvelle valeur. */
    private $data;

    /** @var stdClass|null Fiche actuelle, telle que la personne qui importe peut la lire ; nulle pour une création. */
    private $agent;

    /** @var string[] Département => nom. */
    private $departments;

    /**
     * Constructeur.
     *
     * @param array $data Champ => nouvelle valeur (ligne d'aperçu).
     * @param stdClass|null $agent Fiche actuelle lisible par la personne ; nulle pour une création.
     * @param string[] $departments Identifiant de département => nom.
     */
    public function __construct(array $data, ?stdClass $agent, array $departments) {
        $this->data = $data;
        $this->agent = $agent;
        $this->departments = $departments;
    }

    /**
     * Libellé d'un champ de la fiche.
     *
     * @param string $field Champ.
     * @return string
     */
    private static function label(string $field): string {
        $keys = ['campus' => 'campus', 'deptid' => 'department', 'userid' => 'agentaccount'];
        return get_string($keys[$field] ?? 'agent' . $field, 'mod_ose');
    }

    /**
     * Valeur lisible d'un champ.
     *
     * @param string $field Champ.
     * @param mixed $value Valeur.
     * @return string
     */
    private function format(string $field, $value): string {
        if ($value === null || $value === '') {
            return get_string('configvalueabsent', 'mod_ose');
        }
        if (in_array($field, self::DATE_FIELDS, true)) {
            return $value ? userdate((int) $value, get_string('strftimedate', 'langconfig')) : get_string(
                'configvalueabsent',
                'mod_ose'
            );
        }
        if (in_array($field, self::FLAG_FIELDS, true)) {
            return get_string($value ? 'yes' : 'no');
        }
        if ($field === 'deptid') {
            return $this->departments[(int) $value] ?? get_string('configvalueabsent', 'mod_ose');
        }
        if ($field === 'userid') {
            $user = \core_user::get_user((int) $value);
            return $user ? fullname($user) : get_string('configvalueabsent', 'mod_ose');
        }
        if ($field === 'quota') {
            return format_float((float) $value, -1);
        }
        return (string) $value;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $items = [];
        foreach ($this->data as $field => $value) {
            // Une donnée d'absence que la personne ne peut pas lire n'est pas montrée.
            $hidden = $this->agent && !property_exists($this->agent, $field);
            $a = (object) ['field' => self::label((string) $field), 'new' => $this->format((string) $field, $value)];
            if ($this->agent && !$hidden) {
                $a->old = $this->format((string) $field, $this->agent->$field);
                $items[] = ['text' => get_string('importchangeupdate', 'mod_ose', $a)];
            } else {
                $items[] = ['text' => get_string('importchangeset', 'mod_ose', $a)];
            }
        }
        return (object) ['items' => $items, 'hasitems' => (bool) $items];
    }
}
