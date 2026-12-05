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
 * Base des événements de la vérification : agent dans other['agentid'], compte de l'agent en
 * relateduserid, page de la vérification de l'agent.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class verification_event_base extends \core\event\base {
    /** @var string Table de l'objet. */
    protected const TABLE = 'ose_verif_decision';

    /**
     * Nature de l'événement.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = static::TABLE;
    }

    /**
     * Page de la vérification de l'agent.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/ose/verify_agent.php', ['id' => $this->contextinstanceid,
            'agentid' => (int) ($this->other['agentid'] ?? 0)]);
    }

    /**
     * Contrôle des données de l'événement.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['label']) || !isset($this->other['agentid'])) {
            throw new \coding_exception('The \'label\' and \'agentid\' values must be set in other.');
        }
    }

    /**
     * Fin commune des descriptions.
     *
     * @return string
     */
    protected function agent_text(): string {
        return "the agent with id '" . (int) $this->other['agentid'] . "' in the campaign '{$this->other['label']}'";
    }

    /**
     * Correspondance de l'objet à la restauration.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => static::TABLE, 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Correspondance des autres données à la restauration.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['agentid' => ['db' => 'ose_agent', 'restore' => 'ose_agent']];
    }
}
