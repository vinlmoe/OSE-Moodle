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

/**
 * Voie de repli de l'emploi du temps : crée au besoin la source qui reçoit le fichier
 * d'extraction, puis mène au parcours d'import commun (dépôt, correspondance, aperçu avec les
 * lignes non retenues et leur motif, confirmation).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\connector\sync_manager;

$id = required_param('id', PARAM_INT);
$campaignid = required_param('campaignid', PARAM_INT);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);
require_capability('mod/ose:managesources', $context);
require_sesskey();

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$PAGE->set_url('/mod/ose/hp_file.php', ['id' => $cm->id, 'campaignid' => $campaign->id]);
$PAGE->set_context($context);
campaign_manager::require_not_closed($campaign);

$sourcedef = sync_manager::sourcedef($campaign, sync_manager::get('hyperplanning'));
// Le dépôt reviendra, s'il est abandonné, à la page d'où le fichier a été demandé.
$returnurl = ose_get_returnurl(new moodle_url('/mod/ose/connectors.php', ['id' => $cm->id, 'campaignid' => $campaign->id]));
redirect(new moodle_url('/mod/ose/deposit.php', ['id' => $cm->id, 'campaignid' => $campaign->id,
    'sourcedefid' => $sourcedef->id, 'returnurl' => $returnurl->out_as_local_url(false)]));
