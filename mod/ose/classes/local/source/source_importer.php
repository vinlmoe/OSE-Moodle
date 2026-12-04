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

namespace mod_ose\local\source;

use mod_ose\local\config\config_manager;
use mod_ose\local\import\importer;

/**
 * Dépôt d'un fichier pour une source attendue, mené par le parcours d'import commun : lecture,
 * correspondance des colonnes, aperçu, confirmation. La correspondance est mémorisée par
 * définition de source.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source_importer extends importer {
    /** @var \stdClass Source attendue. */
    private $sourcedef;

    /** @var source_type Type de la source. */
    private $sourcetype;

    /** @var \stdClass|null Brouillon que la confirmation dépose. */
    private $batch;

    /** @var array Lignes déposées, gardées entre l'aperçu et la confirmation. */
    private $rows = [];

    /**
     * Constructeur.
     *
     * @param \stdClass $sourcedef Source attendue.
     * @param \stdClass|null $batch Brouillon que la confirmation dépose.
     */
    public function __construct(\stdClass $sourcedef, ?\stdClass $batch = null) {
        $this->sourcedef = $sourcedef;
        $this->batch = $batch;
        $campaignid = (int) $sourcedef->campaignid;
        $this->sourcetype = source_type::create($sourcedef->sourcetype, config_manager::content($campaignid), $campaignid);
    }

    /**
     * Type de l'import mémorisé pour une définition de source.
     *
     * @param int $sourcedefid Source attendue.
     * @return string
     */
    public static function type_for(int $sourcedefid): string {
        return 'def' . $sourcedefid;
    }

    /**
     * Type de l'import : propre à la définition de source, pour que sa correspondance de
     * colonnes lui reste attachée.
     *
     * @return string
     */
    public function type(): string {
        return self::type_for((int) $this->sourcedef->id);
    }

    /**
     * Type de la source.
     *
     * @return source_type
     */
    public function source_type(): source_type {
        return $this->sourcetype;
    }

    /**
     * Colonnes de l'import.
     *
     * @return array Champ => vrai si la colonne est obligatoire.
     */
    public function fields(): array {
        return array_map(static function (array $spec): bool {
            return $spec['required'];
        }, $this->sourcetype->fields());
    }

    /**
     * Capacité exigée pour déposer.
     *
     * @return string
     */
    public function capability(): string {
        return 'mod/ose:deposit';
    }

    /**
     * Intitulé d'une colonne.
     *
     * @param string $field Champ.
     * @return string
     */
    public function label(string $field): string {
        return $this->sourcetype->label($field);
    }

    /**
     * Intitulés reconnus pour une colonne.
     *
     * @param string $field Champ.
     * @return string[]
     */
    public function aliases(string $field): array {
        return $this->sourcetype->aliases($field);
    }

    /**
     * Analyse à blanc : ce que chaque ligne du fichier donnerait.
     *
     * @param \stdClass $campaign Campagne.
     * @param array $rows Lignes du fichier.
     * @return array Lignes d'aperçu.
     */
    public function analyse(\stdClass $campaign, array $rows): array {
        $this->rows = $rows;
        $actions = [analyser::STATUS_OK => self::ACTION_CREATE, analyser::STATUS_ANOMALY => self::ACTION_ERROR,
            analyser::STATUS_UNMATCHED => self::ACTION_UNMATCHED, analyser::STATUS_EXTERNAL => self::ACTION_UNCHANGED,
            analyser::STATUS_IGNORED => self::ACTION_UNCHANGED, analyser::STATUS_TOCHECK => self::ACTION_UNCHANGED];
        $lines = [];
        foreach ((new analyser($campaign, $this->sourcetype))->analyse($rows) as $line) {
            if ($line['outofperiod']) {
                $line['messages'][] = get_string('sourceoutofperiod', 'mod_ose');
            }
            $lines[] = [
                'line' => $line['line'],
                'action' => $actions[$line['status']],
                'label' => $line['rawname'] !== '' ? $line['rawname'] : (string) reset($line['data']),
                'messages' => $line['messages'],
                'data' => array_filter($line['data'], 'strlen'),
                'targetid' => $line['agentid'],
            ];
        }
        return $lines;
    }

    /**
     * Dépose le brouillon avec les lignes du fichier : le lot est alors analysé pour de bon.
     *
     * @param \stdClass $campaign Campagne.
     * @param array $lines Lignes d'aperçu.
     * @return array Compte rendu.
     */
    public function apply(\stdClass $campaign, array $lines): array {
        if (!$this->batch) {
            throw new \coding_exception('A draft batch is required to confirm a deposit.');
        }
        $batch = batch_manager::submit((int) $this->batch->id, $this->rows);
        return ['batchid' => (int) $batch->id, 'sourcedefid' => (int) $this->sourcedef->id];
    }
}
