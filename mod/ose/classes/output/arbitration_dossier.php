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

use mod_ose\local\verification\arbitration_evidence;
use mod_ose\local\verification\verification_view;
use renderable;
use renderer_base;
use templatable;

/**
 * Dossier d'un arbitrage (gabarit mod_ose/arbitration_dossier) : intégrité du sceau, contenu de
 * l'arbitrage, pièces justificatives avec leur empreinte et leur intégrité.
 *
 * Le même rendu sert à la page du dossier, où les pièces se téléchargent par Moodle, et au
 * récapitulatif de l'archive, où elles sont désignées par leur chemin dans l'archive.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class arbitration_dossier implements renderable, templatable {
    /** Badge de chaque état d'intégrité. */
    const BADGES = [
        arbitration_evidence::INTACT => 'badge-success',
        arbitration_evidence::ALTERED => 'badge-danger',
        arbitration_evidence::MISSING => 'badge-danger',
        arbitration_evidence::UNSEALED => 'badge-secondary',
    ];

    /** @var \context Contexte du module. */
    private $context;

    /** @var \stdClass Arbitrage. */
    private $arbitration;

    /** @var \stdClass Agent. */
    private $agent;

    /** @var \stdClass Outils de la vérification. */
    private $tools;

    /** @var bool Pièces désignées par leur chemin dans l'archive. */
    private $archive;

    /**
     * Constructeur.
     *
     * @param \context $context Contexte du module.
     * @param \stdClass $arbitration Arbitrage.
     * @param \stdClass $agent Agent.
     * @param \stdClass $tools Outils de la vérification.
     * @param bool $archive Rendu pour l'archive du dossier.
     */
    public function __construct(
        \context $context,
        \stdClass $arbitration,
        \stdClass $agent,
        \stdClass $tools,
        bool $archive = false
    ) {
        $this->context = $context;
        $this->arbitration = $arbitration;
        $this->agent = $agent;
        $this->tools = $tools;
        $this->archive = $archive;
    }

    /**
     * Nom d'un utilisateur, ou « inconnu » s'il a été dissocié.
     *
     * @param int $userid Utilisateur.
     * @return string
     */
    private static function user(int $userid): string {
        global $DB;

        $user = $userid ? $DB->get_record('user', ['id' => $userid]) : null;
        return $user ? fullname($user) : get_string('unknownuser');
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $arbitration = $this->arbitration;
        $state = arbitration_evidence::check($arbitration);
        $date = get_string('strftimedatetime', 'langconfig');
        $fields = [
            [get_string('verifagent', 'mod_ose'), trim($this->agent->lastname . ' ' . $this->agent->firstname)],
            [get_string('arbitrationtype', 'mod_ose'), get_string('arbitrationtype_' . $arbitration->type, 'mod_ose')],
            [get_string('verifref', 'mod_ose'), (string) $arbitration->ref],
            [get_string('verifrubric', 'mod_ose'), $arbitration->rubric !== ''
                ? verification_view::rubric_label($this->tools, (string) $arbitration->rubric) : ''],
            [get_string('verifeqtd', 'mod_ose'), $arbitration->eqtd !== null ? verification_view::number($arbitration->eqtd) : ''],
            [get_string('verifcircuit', 'mod_ose'), $arbitration->circuit !== ''
                ? strip_tags(verification_view::circuit_label($this->tools, (string) $arbitration->circuit)) : ''],
            [get_string('verifreason', 'mod_ose'), (string) $arbitration->reason],
            [get_string('verifauthor', 'mod_ose'), self::user((int) $arbitration->userid)],
            [get_string('date'), userdate((int) $arbitration->timecreated, $date)],
        ];
        if ($arbitration->revoked) {
            $fields[] = [get_string('verifrevoked', 'mod_ose'), get_string('arbitrationrevokedby', 'mod_ose', [
                'user' => self::user((int) $arbitration->revokedby),
                'date' => userdate((int) $arbitration->timerevoked, $date),
                'reason' => (string) $arbitration->revokereason,
            ])];
        }
        $pieces = [];
        $list = arbitration_evidence::pieces((int) $arbitration->id);
        $states = arbitration_evidence::check_pieces($this->context, $arbitration, $list);
        foreach ($list as $piece) {
            $url = $this->archive ? 'pieces/' . rawurlencode((string) $piece->filename) : \moodle_url::make_pluginfile_url(
                $this->context->id,
                'mod_ose',
                arbitration_evidence::AREA,
                (int) $arbitration->id,
                '/',
                (string) $piece->filename,
                true
            )->out(false);
            $piecestate = $states[(int) $piece->id];
            $pieces[] = [
                'filename' => (string) $piece->filename,
                'url' => $url,
                'description' => (string) $piece->description,
                'size' => display_size((int) $piece->filesize),
                'sha256' => (string) $piece->sha256,
                'author' => self::user((int) $piece->userid),
                'date' => userdate((int) $piece->timecreated, $date),
                'statelabel' => get_string('evidencestate_' . $piecestate, 'mod_ose'),
                'stateclass' => self::BADGES[$piecestate],
            ];
        }
        return [
            'statelabel' => get_string('evidencestate_' . $state, 'mod_ose'),
            'stateclass' => self::BADGES[$state],
            'stateexplain' => get_string('evidencestate_' . $state . '_desc', 'mod_ose'),
            'seal' => (string) $arbitration->seal,
            'hasseal' => (string) $arbitration->seal !== '',
            'fields' => array_map(static function (array $field): array {
                return ['label' => $field[0], 'value' => $field[1]];
            }, array_values(array_filter($fields, static function (array $field): bool {
                return $field[1] !== '';
            }))),
            'haspieces' => (bool) $pieces,
            'pieces' => $pieces,
        ];
    }
}
