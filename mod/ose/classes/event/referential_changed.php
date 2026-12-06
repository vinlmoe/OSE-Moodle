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

namespace mod_ose\event;

/**
 * Référentiel d'une campagne modifié dans l'administration du module : catalogue ou affectations des
 * missions, départements et responsables, sources attendues, modifications de source, rattachements de
 * lignes, fiches. Données attendues dans other : label (campagne ou instance), what (référentiel touché,
 * par exemple « missions »), action (« saved », « deleted »…), count (lignes touchées) et, facultatif,
 * item (libellé de l'objet).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class referential_changed extends referential_event_base {
    /** Table de l'objet de l'événement. */
    const OBJECT_TABLE = 'ose_campaign';

    /**
     * Déclenche l'événement.
     *
     * @param int $oseid Instance du module.
     * @param \stdClass|null $campaign Campagne, nulle pour un référentiel de l'instance.
     * @param string $what Référentiel touché.
     * @param string $action Action.
     * @param int $count Lignes touchées.
     * @param string $item Libellé de l'objet.
     */
    public static function fire(
        int $oseid,
        ?\stdClass $campaign,
        string $what,
        string $action,
        int $count = 1,
        string $item = ''
    ): void {
        $params = [
            'context' => \mod_ose\local\campaign_manager::context($oseid),
            'other' => ['label' => $campaign ? (string) $campaign->label : '', 'what' => $what, 'action' => $action,
                'count' => $count, 'item' => $item],
        ];
        if ($campaign) {
            $params['objectid'] = (int) $campaign->id;
        }
        self::create($params)->trigger();
    }

    /**
     * Nom de l'événement.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventreferentialchanged', 'mod_ose');
    }

    /**
     * Description de l'événement pour les journaux.
     *
     * @return string
     */
    public function get_description() {
        $item = $this->other['item'] !== '' ? " ('" . s($this->other['item']) . "')" : '';
        $campaign = $this->other['label'] !== '' ? " in the campaign '" . s($this->other['label']) . "'" : '';
        return "The user with id '$this->userid' " . s($this->other['action']) . ' ' . (int) $this->other['count']
            . " item(s) of the referential '" . s($this->other['what']) . "'$item$campaign.";
    }
}
