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

/**
 * Encadré du dossier permanent dans l'onglet d'une rubrique de la déclaration : les entrées de
 * l'année et les liens pour en déclarer à tout moment ou ouvrir le dossier.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_summary {
    /**
     * HTML de l'encadré.
     *
     * @param \stdClass $cm Module de cours.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $access Résultat de declaration_view::access().
     * @param string $rubricid Rubrique.
     * @return string HTML
     */
    public static function html(\stdClass $cm, \stdClass $campaign, \stdClass $access, string $rubricid): string {
        global $OUTPUT;

        $manager = \mod_ose\local\record\record_manager::class;
        $settings = $access->settings;
        $rubric = $settings->rubric($rubricid);
        $datefield = $manager::date_field($settings, $rubricid);
        $items = [];
        foreach ($manager::for_person((int) $campaign->oseid, $access->agent) as $record) {
            if ($record->rubric !== $rubricid || !$manager::overlaps($record, $campaign)) {
                continue;
            }
            $data = (array) json_decode((string) $record->data, true);
            unset($data[$datefield]);
            $values = array_filter(array_map('strval', $data), 'strlen');
            $badge = $manager::is_pending($record)
                ? ' ' . $OUTPUT->render_from_template('mod_ose/status_badge', ['label' => get_string('recordpending', 'mod_ose'),
                    'class' => 'badge-warning']) : '';
            $items[] = s($manager::period($record)) . ' · ' . s(implode(' · ', $values)) . $badge;
        }
        $html = \html_writer::tag('p', get_string('recordinyear', 'mod_ose', format_string($rubric['label'])));
        $html .= $items ? \html_writer::alist($items) : \html_writer::tag(
            'p',
            get_string('recordnone', 'mod_ose'),
            ['class' => 'text-muted']
        );
        $params = ['id' => $cm->id, 'campaignid' => $campaign->id] + ($access->own ? [] : ['agentid' => $access->agent->id]);
        $links = [];
        if ($access->own) {
            $links[get_string('recordadd', 'mod_ose')] = new \moodle_url(
                '/mod/ose/record_edit.php',
                $params + ['rubric' => $rubricid]
            );
        }
        $context = \context_module::instance($cm->id);
        if ($access->own || has_capability('mod/ose:managerecords', $context)) {
            $links[get_string('recordsopen', 'mod_ose')] = new \moodle_url('/mod/ose/record.php', $params);
        }
        $actions = [];
        foreach ($links as $label => $url) {
            $actions[] = ['label' => $label, 'url' => $url->out(false), 'class' => 'btn btn-sm btn-secondary mr-1 mb-1'];
        }
        $html .= $OUTPUT->render_from_template('mod_ose/actions', ['actions' => $actions, 'empty' => '']);
        return $OUTPUT->box($html, 'generalbox ose-record-summary');
    }
}
