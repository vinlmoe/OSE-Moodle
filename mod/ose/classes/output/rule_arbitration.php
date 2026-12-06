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

use mod_ose\local\prefill\proposals;
use mod_ose\local\verification\rule_arbitration as logic;
use mod_ose\local\verification\verification_view;
use moodle_url;
use renderable;
use renderer_base;
use templatable;

/**
 * Grille de l'arbitrage par règle (gabarit mod_ose/rule_arbitration) : un agent concerné par ligne,
 * avec son repère, ses arbitrages en vigueur, la valeur, les lignes et le motif à saisir.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_arbitration implements renderable, templatable {
    /** @var string Règle. */
    private $kind;

    /** @var \stdClass[] Lignes de la grille, par clé (logic::rows). */
    private $rows;

    /** @var array Saisie à reprendre (selected, value, reason, lines). */
    private $input;

    /** @var string[] Erreurs par proposition. */
    private $errors;

    /** @var string Motif commun saisi. */
    private $commonreason;

    /** @var moodle_url Page de l'arbitrage par règle. */
    private $pageurl;

    /** @var array Paramètres de base des liens (id, campaignid). */
    private $base;

    /** @var bool Saisie possible (campagne en vérification). */
    private $writable;

    /**
     * Constructeur.
     *
     * @param string $kind Règle.
     * @param \stdClass[] $rows Repères.
     * @param array $input Saisie à reprendre.
     * @param string[] $errors Erreurs par proposition.
     * @param string $commonreason Motif commun.
     * @param moodle_url $pageurl Page.
     * @param array $base Paramètres de base des liens.
     * @param bool $writable Saisie possible.
     */
    public function __construct(
        string $kind,
        array $rows,
        array $input,
        array $errors,
        string $commonreason,
        moodle_url $pageurl,
        array $base,
        bool $writable
    ) {
        $this->kind = $kind;
        $this->rows = $rows;
        $this->input = $input;
        $this->errors = $errors;
        $this->commonreason = $commonreason;
        $this->pageurl = $pageurl;
        $this->base = $base;
        $this->writable = $writable;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $batch = $this->writable && in_array($this->kind, logic::BATCH_KINDS, true);
        $hasvalue = in_array($this->kind, logic::WITH_VALUE, true);
        $haslines = in_array($this->kind, logic::WITH_LINES, true);
        $rows = [];
        foreach ($this->rows as $proposalid => $row) {
            $name = trim($row->agent->lastname . ' ' . $row->agent->firstname);
            $proposal = $row->proposal;
            $arbitrations = [];
            foreach ($row->arbitrations as $arbitration) {
                $arbitrations[] = [
                    'ref' => (string) $arbitration->ref,
                    'eqtd' => $arbitration->eqtd !== null ? verification_view::number($arbitration->eqtd) : '',
                    'url' => (new moodle_url('/mod/ose/arbitration.php', $this->base
                        + ['arbitrationid' => $arbitration->id]))->out(false),
                ];
            }
            $lines = [];
            foreach ($row->lines as $lineid => $label) {
                $lines[] = [
                    'name' => 'line[' . $proposalid . '_' . $lineid . ']',
                    'label' => $label,
                    // Les lignes désignées par un repère P3 sont cochées, le validateur décoche ce qu'il
                    // écarte ; les lignes de surcharge (P2) et les séances (P4) se cochent une à une.
                    'checked' => $this->input ? !empty($this->input['lines'][$proposalid][$lineid])
                        : $this->kind === proposals::P3,
                ];
            }
            $prefill = $proposal ? get_string('prefillproposalstate_' . $proposal->state, 'mod_ose') : '–';
            if ($proposal && $proposal->value !== null) {
                $prefill .= ' — ' . verification_view::number($proposal->value);
            }
            $editable = $batch && $row->blocked === '';
            $rows[] = [
                'proposalid' => $proposalid,
                'agent' => $name,
                // Le dossier de l'agent ramène à la grille de la règle, et non à la file de vérification.
                'agenturl' => (new moodle_url('/mod/ose/verify_agent.php', $this->base
                    + ['agentid' => $row->agent->id, 'returnurl' => (new moodle_url(
                        '/mod/ose/arbitrate_rule.php',
                        $this->base + ['kind' => $this->kind]
                    ))->out_as_local_url(false)]))->out(false),
                'status' => (string) $row->agent->status,
                'summary' => $row->summary,
                'prefill' => $prefill,
                'prefillreason' => $proposal ? (string) $proposal->reason : '',
                'arbitrations' => $arbitrations,
                'hasarbitrations' => (bool) $arbitrations,
                'editable' => $editable,
                'blocked' => $row->blocked !== '' ? get_string('rulebatchblocked_' . $row->blocked, 'mod_ose') : '',
                'selected' => !empty($this->input['selected'][$proposalid]),
                'value' => (string) ($this->input['value'][$proposalid] ?? ''),
                'reason' => (string) ($this->input['reason'][$proposalid] ?? ''),
                'seen' => $row->seen,
                'lines' => $lines,
                'haslines' => (bool) $lines,
                'target' => (string) ($this->input['target'][$proposalid] ?? $row->target),
                'replaces' => $editable && $row->arbitrations,
                'targetlabel' => get_string('rulebatchtargetfor', 'mod_ose', $name),
                'error' => $this->errors[$proposalid] ?? '',
                'selectlabel' => get_string('rulebatchselectfor', 'mod_ose', $name),
                'valuelabel' => get_string('rulebatchvaluefor', 'mod_ose', $name),
                'reasonlabel' => get_string('rulebatchreasonfor', 'mod_ose', $name),
            ];
        }
        return [
            'actionurl' => $this->pageurl->out_omit_querystring(),
            'hidden' => self::hidden($this->pageurl->params() + ['sesskey' => sesskey(), 'step' => 'preview']),
            'batch' => $batch,
            'hasvalue' => $hasvalue,
            'valueheader' => $hasvalue ? get_string('rulebatchvalue_' . $this->kind, 'mod_ose') : '',
            'haslines' => $haslines,
            'istarget' => $this->kind === proposals::P3,
            'rows' => $rows,
            'commonreason' => $this->commonreason,
        ];
    }

    /**
     * Champs cachés d'un formulaire.
     *
     * @param array $params Nom => valeur.
     * @return array[] Liste de {name, value}.
     */
    public static function hidden(array $params): array {
        $hidden = [];
        foreach ($params as $name => $value) {
            $hidden[] = ['name' => (string) $name, 'value' => (string) $value];
        }
        return $hidden;
    }
}
