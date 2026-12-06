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
 * Référentiel d'équivalences horaires de la campagne, en lecture seule et pour tous : les
 * phrases du référentiel, rubrique par rubrique, avec la valeur que le barème de la campagne
 * leur applique. Chacun peut télécharger le référentiel seul en JSON ; le gestionnaire y trouve
 * aussi l'export JSON du barème complet.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/ose/lib.php');
require_once($CFG->dirroot . '/mod/ose/locallib.php');

use mod_ose\local\config\config_manager;

$id = required_param('id', PARAM_INT);
$campaignid = optional_param('campaignid', 0, PARAM_INT);
$download = optional_param('download', 0, PARAM_BOOL);

[$cm, $course, $ose] = ose_get_page($id);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ose:view', $context);

$campaign = ose_require_campaign($ose, $cm, $campaignid);
$params = ['id' => $cm->id, 'campaignid' => $campaign->id];
$PAGE->set_url(new moodle_url('/mod/ose/referential.php', $params));
$PAGE->set_title(format_string($ose->name) . ' - ' . get_string('referential', 'mod_ose'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$version = config_manager::current_version($campaign->id);
$content = config_manager::content($campaign->id);

if ($download) {
    // Le référentiel seul, donné pour information : réimporté, il ne remplace que le référentiel.
    $json = config_manager::export_referential_json($content);
    send_file($json, clean_filename('ose-' . $campaign->label . '-referentiel.json'), 0, 0, true, true, 'application/json');
}

echo ose_page_header($cm, $context, get_string('referentialof', 'mod_ose', format_string($campaign->label)));
echo html_writer::tag('p', get_string('referential_desc', 'mod_ose'));

if ($version && has_capability('mod/ose:managecampaign', $context)) {
    // Le barème complet (référentiel compris) s'exporte comme toute version du paramétrage.
    $exporturl = new moodle_url('/mod/ose/parameters_versions.php', $params + ['export' => $version]);
    $editurl = new moodle_url('/mod/ose/parameters.php', $params + ['section' => 'referential']);
    echo html_writer::div(ose_render_actions([
        get_string('referentialexport', 'mod_ose') => $exporturl,
        get_string('referentialedit', 'mod_ose') => $editurl,
    ], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
}

if (!$content['referential']) {
    echo $OUTPUT->notification(get_string('referentialnone', 'mod_ose'), 'info');
} else {
    echo html_writer::div(ose_render_actions([
        get_string('referentialdownload', 'mod_ose') => new moodle_url($PAGE->url, ['download' => 1]),
    ], 'btn btn-secondary mr-1 mb-1'), 'mb-3');
    echo $OUTPUT->render(new \mod_ose\output\referential_table($content));
}

echo $OUTPUT->footer();
