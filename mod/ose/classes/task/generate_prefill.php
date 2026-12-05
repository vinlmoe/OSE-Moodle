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

namespace mod_ose\task;

use mod_ose\local\prefill\generator;

/**
 * Génération du préremplissage d'une campagne : relancée après une panne, elle reprend où elle
 * s'était arrêtée, sans doublon.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_prefill extends \core\task\adhoc_task {
    /**
     * Nom de la tâche.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:generateprefill', 'mod_ose');
    }

    /**
     * Exécution : un échec est noté sur la génération, puis la tâche est rejouée par Moodle.
     */
    public function execute() {
        $runid = (int) $this->get_custom_data()->runid;
        try {
            $done = generator::process($runid);
        } catch (\Throwable $e) {
            generator::failed($runid, $e->getMessage());
            throw $e;
        }
        if (!$done) {
            // Une autre exécution tient la génération : celle-ci repassera.
            throw new \moodle_exception('error:prefillbusy', 'mod_ose');
        }
        mtrace('mod_ose: pre-filling ' . $runid . ' generated.');
    }
}
