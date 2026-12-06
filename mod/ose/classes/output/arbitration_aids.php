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

use moodle_url;
use renderable;
use renderer_base;
use templatable;

/**
 * Aides à l'arbitrage (gabarit mod_ose/arbitration_aids) : situation de l'agent, repères P1 à P5
 * du préremplissage, repères du paramétrage, arbitrages précédents de la campagne.
 *
 * Le même rendu sert à la page d'arbitrage, sur les aides du moment, et au dossier d'un arbitrage,
 * sur les aides figées à sa décision (arbitration_aid::snapshot).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class arbitration_aids implements renderable, templatable {
    /** Champs de la situation, dans l'ordre d'affichage. */
    const SITUATION = ['name', 'hrid', 'status', 'department', 'quota', 'parttime', 'januaryentry', 'onleave', 'leavestart',
        'leaveend', 'leavedays', 'leaveeqtd'];

    /** Champs oui / non de la situation. */
    const FLAGS = ['parttime', 'januaryentry', 'onleave'];

    /** @var array Aides (arbitration_aid::snapshot). */
    private $aids;

    /** @var \stdClass[] Arbitrages précédents (arbitration_aid::precedents) ; vide dans un dossier. */
    private $precedents;

    /** @var moodle_url|null Page d'arbitrage, pour partir d'un repère ; nulle dans un dossier. */
    private $actionurl;

    /** @var int[] Règle => proposition, pour les liens d'action. */
    private $proposalids;

    /** @var bool Aides figées à la décision. */
    private $frozen;

    /**
     * Constructeur.
     *
     * @param array $aids Aides (arbitration_aid::snapshot).
     * @param bool $frozen Aides figées avec un arbitrage.
     * @param \stdClass[] $precedents Arbitrages précédents.
     * @param moodle_url|null $actionurl Page d'arbitrage.
     * @param int[] $proposalids Index de proposition => identifiant, pour les liens d'action.
     */
    public function __construct(
        array $aids,
        bool $frozen,
        array $precedents = [],
        ?moodle_url $actionurl = null,
        array $proposalids = []
    ) {
        $this->aids = $aids;
        $this->frozen = $frozen;
        $this->precedents = $precedents;
        $this->actionurl = $actionurl;
        $this->proposalids = $proposalids;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Rendu.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $situation = [];
        foreach (self::SITUATION as $key) {
            $value = (string) ($this->aids['situation'][$key] ?? '');
            if ($value === '') {
                continue;
            }
            if (in_array($key, self::FLAGS, true)) {
                $value = get_string($value === '1' ? 'yes' : 'no');
            }
            $situation[] = ['label' => get_string('aidsituation_' . $key, 'mod_ose'), 'value' => $value];
        }
        $proposals = [];
        foreach (array_values($this->aids['proposals'] ?? []) as $index => $proposal) {
            $kind = (string) $proposal['kind'];
            $row = [
                'rule' => get_string('prefillkind_' . $kind, 'mod_ose'),
                'summary' => (string) $proposal['summary'],
                'state' => get_string('prefillproposalstate_' . $proposal['state'], 'mod_ose'),
                'value' => (string) ($proposal['value'] ?? ''),
                'reason' => (string) ($proposal['reason'] ?? ''),
                'hasaction' => false,
            ];
            $type = \mod_ose\local\verification\arbitration_aid::TYPE_FOR[$kind] ?? '';
            if ($this->actionurl && isset($this->proposalids[$index])) {
                $row['hasaction'] = true;
                $row['actionurl'] = (new moodle_url($this->actionurl, ['proposalid' => $this->proposalids[$index]]))->out(false);
                $row['actionlabel'] = $type !== '' ? get_string('aidarbitratefrom', 'mod_ose', get_string(
                    'arbitrationtype_' . $type,
                    'mod_ose'
                )) : get_string('aidexclusion', 'mod_ose');
            }
            $proposals[] = $row;
        }
        $hints = [];
        foreach ($this->aids['hints'] ?? [] as $hint) {
            $hints[] = ['label' => format_string((string) $hint['label']), 'value' => $hint['value'] !== ''
                ? (string) $hint['value'] : get_string('verifnotcomputable', 'mod_ose')];
        }
        $precedents = [];
        foreach ($this->precedents as $precedent) {
            $precedents[] = [
                'agent' => trim($precedent->lastname . ' ' . $precedent->firstname),
                'status' => (string) $precedent->status,
                'type' => get_string('arbitrationtype_' . $precedent->type, 'mod_ose'),
                'ref' => (string) $precedent->ref,
                'eqtd' => $precedent->eqtd !== null ? \mod_ose\local\verification\verification_view::number($precedent->eqtd) : '',
                'reason' => (string) $precedent->reason,
                'date' => userdate((int) $precedent->timecreated, get_string('strftimedatefullshort', 'langconfig')),
            ];
        }
        $batch = '';
        if (!empty($this->aids['batch']['kind'])) {
            // Arbitrage décidé dans un lot par règle : la règle, la taille du lot et le motif commun.
            $batch = get_string('rulebatchfrozen', 'mod_ose', (object) [
                'rule' => get_string('prefillkind_' . $this->aids['batch']['kind'], 'mod_ose'),
                'count' => (int) ($this->aids['batch']['count'] ?? 0),
                'reason' => (string) ($this->aids['batch']['commonreason'] ?? '') !== ''
                    ? (string) $this->aids['batch']['commonreason'] : '–',
            ]);
        }
        return [
            'frozen' => $this->frozen,
            'batch' => $batch,
            'situation' => $situation,
            'hasproposals' => (bool) $proposals,
            'proposals' => $proposals,
            'hashints' => (bool) $hints,
            'hints' => $hints,
            'hasprecedents' => (bool) $precedents,
            'precedents' => $precedents,
            'configversion' => (string) ($this->aids['configversion'] ?? ''),
        ];
    }
}
