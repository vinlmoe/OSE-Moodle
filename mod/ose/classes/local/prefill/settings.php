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

namespace mod_ose\local\prefill;

use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\calc\scope;
use mod_ose\local\calc\trace;
use mod_ose\local\config\config_manager;

/**
 * Paramétrage lu par le préremplissage : variables, listes, rubriques et calcul de l'eqTD d'une ligne.
 *
 * Toutes les valeurs métier (réalisé par défaut, contextes de la formation continue, type des TC
 * d'été…) viennent du paramétrage de la campagne : une variable absente rend la valeur vide.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings {
    /** Contrôles bloquants quand le paramétrage n'en désigne aucun. */
    const DEFAULT_BLOCKING = ['unmatched', 'nodept', 'noemail'];

    /** @var array Paramétrage de la campagne. */
    public $content;

    /** @var int Version du paramétrage ; 0 pour un paramétrage essayé sans être enregistré. */
    public $version = 0;

    /** @var array Variables : identifiant => valeur. */
    private $variables;

    /** @var array Tables, par identifiant. */
    private $tables;

    /** @var array Rubriques actives, par identifiant. */
    private $rubrics = [];

    /** @var formula_evaluator Interpréteur. */
    private $evaluator;

    /**
     * Lit le paramétrage en vigueur d'une campagne.
     *
     * @param int $campaignid Campagne.
     * @param array|null $content Paramétrage, pour l'essayer sans l'enregistrer.
     * @param int $version Version d'où vient le contenu donné (0 : essai non enregistré).
     */
    public function __construct(int $campaignid, ?array $content = null, int $version = 0) {
        $this->version = $content !== null ? $version : 0;
        if ($content === null) {
            $current = config_manager::current($campaignid);
            $this->version = $current ? (int) $current->version : 0;
            $content = $current ? config_manager::normalise((array) json_decode($current->content, true))
                : config_manager::empty_content();
        }
        $this->content = $content;
        $this->variables = agent_calculator::variables($this->content);
        $this->tables = agent_calculator::tables($this->content);
        foreach ($this->content['rubrics'] ?? [] as $rubric) {
            if (!empty($rubric['enabled'])) {
                $this->rubrics[$rubric['id']] = $rubric;
            }
        }
        $this->evaluator = new formula_evaluator($this->version ?: null);
    }

    /**
     * Version du paramétrage qui fixe les jeux validé et initial d'une campagne : celle en vigueur
     * quand la campagne est passée à « validée ». Zéro tant qu'elle n'y est pas passée.
     *
     * À partir de la validation, OSE individuels, tableaux CNECA, bilan et tableaux de bord sont
     * établis sur cette version : un changement de barème ne modifie plus que le jeu déclaré, et un
     * document mis à disposition ou certifié reste conforme (audit R5, option A).
     *
     * @param int $campaignid Campagne.
     * @return int
     */
    public static function frozen_version(int $campaignid): int {
        global $DB;
        return (int) $DB->get_field('ose_campaign', 'frozenversion', ['id' => $campaignid]);
    }

    /**
     * Paramétrage des jeux validé et initial : la version figée à la validation de la campagne, ou
     * la version en vigueur tant qu'elle n'est pas validée.
     *
     * @param int $campaignid Campagne.
     * @return self
     */
    public static function of_record(int $campaignid): self {
        $frozen = self::frozen_version($campaignid);
        if (!$frozen) {
            return new self($campaignid);
        }
        return new self($campaignid, config_manager::content($campaignid, $frozen), $frozen);
    }

    /**
     * Interpréteur des formules de ce paramétrage.
     *
     * @return formula_evaluator
     */
    public function evaluator(): formula_evaluator {
        return $this->evaluator;
    }

    /**
     * Tables du paramétrage, par identifiant.
     *
     * @return array
     */
    public function tables(): array {
        return $this->tables;
    }

    /**
     * Variables du paramétrage.
     *
     * @return array Identifiant => valeur.
     */
    public function variables(): array {
        return $this->variables;
    }

    /**
     * Valeur d'une variable, en texte.
     *
     * @param string $id Identifiant.
     * @return string Vide si la variable n'existe pas.
     */
    public function text(string $id): string {
        return trim((string) ($this->variables[$id] ?? ''));
    }

    /**
     * Valeur numérique d'une variable.
     *
     * @param string $id Identifiant.
     * @return float|null Nul si la variable n'existe pas ou n'est pas un nombre.
     */
    public function number(string $id): ?float {
        $value = config_manager::scalar($this->variables[$id] ?? '');
        return is_string($value) ? null : (float) $value;
    }

    /**
     * Liste de valeurs séparées par des virgules d'une variable.
     *
     * @param string $id Identifiant.
     * @return string[]
     */
    public function words(string $id): array {
        return array_values(array_filter(array_map('trim', explode(',', $this->text($id))), 'strlen'));
    }

    /**
     * Valeurs d'une liste.
     *
     * @param string $id Identifiant.
     * @return string[] Vide si la liste n'existe pas.
     */
    public function list(string $id): array {
        $list = config_manager::get_item($this->content, 'lists', $id);
        return $list ? array_map('strval', array_values($list['values'])) : [];
    }

    /**
     * Intitulés des formations obligatoires : les types de formation au décompte « formation
     * obligatoire », sinon (section vide) la liste « formations_obligatoires ».
     *
     * @return string[]
     */
    public function mandatory_trainings(): array {
        $labels = \mod_ose\local\activity\training::mandatory_labels($this->content);
        return $labels ?: $this->list('formations_obligatoires');
    }

    /**
     * Valeurs d'une liste qui comptent comme réalisées (« Oui »).
     *
     * @param string $id Liste.
     * @return string[]
     */
    public function realised(string $id): array {
        $list = config_manager::get_item($this->content, 'lists', $id);
        return $list ? array_map('strval', array_values($list['realised'] ?? [])) : [];
    }

    /**
     * Champ d'une rubrique active.
     *
     * @param string $rubricid Rubrique.
     * @param string $fieldid Champ.
     * @return array|null Nul si la rubrique ou le champ n'existe pas.
     */
    public function field(string $rubricid, string $fieldid): ?array {
        foreach ($this->rubric($rubricid)['fields'] ?? [] as $field) {
            if ($field['id'] === $fieldid) {
                return $field;
            }
        }
        return null;
    }

    /**
     * Valeur d'une table pour une clé, sans joker.
     *
     * @param string $id Table.
     * @param string $key Clé.
     * @return string Vide si la table ou la ligne n'existe pas.
     */
    public function table_value(string $id, string $key): string {
        foreach ($this->tables[$id]['rows'] ?? [] as $row) {
            if ((string) ($row['keys'][0] ?? '') === $key) {
                return trim((string) $row['value']);
            }
        }
        return '';
    }

    /**
     * Rubrique active.
     *
     * @param string $id Identifiant.
     * @return array|null Nul si la rubrique n'existe pas ou est désactivée.
     */
    public function rubric(string $id): ?array {
        return $this->rubrics[$id] ?? null;
    }

    /**
     * Rubriques actives.
     *
     * @return array Identifiant => rubrique.
     */
    public function rubrics(): array {
        return $this->rubrics;
    }

    /** Noms usuels des champs que le module écrit lui-même (préremplissage, arbitrage, plan). */
    const CANONICAL_FIELDS = ['cursus', 'module', 'intitule', 'date', 'heures', 'type_heure', 'contexte', 'realise',
        'commentaire', 'titre', 'etudiant', 'type_encadrement', 'formation', 'annee'];

    /**
     * Identifiant, dans le paramétrage, d'un champ que le module écrit sous son nom usuel : la variable
     * « champ_<nom> » quand elle existe, le nom usuel sinon.
     *
     * @param string $canonical Nom usuel (CANONICAL_FIELDS).
     * @return string
     */
    public function field_id(string $canonical): string {
        return $this->text('champ_' . $canonical) ?: $canonical;
    }

    /**
     * Ne garde que les champs de la rubrique, dans son ordre ; les champs absents sont vides.
     *
     * @param string $rubricid Rubrique.
     * @param array $values Valeurs proposées.
     * @return array|null Nul si la rubrique n'est pas active.
     */
    public function fields(string $rubricid, array $values): ?array {
        $rubric = $this->rubric($rubricid);
        if (!$rubric) {
            return null;
        }
        // Les sources et l'arbitrage écrivent les champs sous leur nom usuel (intitule, heures…) ; le
        // paramétrage peut les nommer autrement (variables champ_*) : la valeur suit.
        foreach (self::CANONICAL_FIELDS as $canonical) {
            $id = $this->field_id($canonical);
            if ($id !== $canonical && array_key_exists($canonical, $values) && !array_key_exists($id, $values)) {
                $values[$id] = $values[$canonical];
            }
        }
        $data = [];
        foreach ($rubric['fields'] as $field) {
            $data[$field['id']] = trim((string) ($values[$field['id']] ?? ''));
        }
        return $data;
    }

    /**
     * eqTD d'une ligne : formule de la rubrique, ou valeur de base pour une rubrique à saisie directe.
     *
     * @param string $rubricid Rubrique.
     * @param array $data Champs de la ligne.
     * @param \stdClass|array $agent Agent, dont la formule peut lire les attributs.
     * @return float|null Nul si la rubrique n'a pas de calcul ou si la formule échoue.
     */
    public function eqtd(string $rubricid, array $data, $agent): ?float {
        $trace = $this->trace($rubricid, $data, $agent);
        if (!$trace || $trace->error || !is_numeric($trace->value)) {
            return null;
        }
        return round((float) $trace->value, 4);
    }

    /**
     * Détail du calcul de l'eqTD d'une ligne.
     *
     * Une rubrique à saisie directe se calcule comme la formule réduite à son champ de base : le
     * détail montre alors la valeur saisie.
     *
     * @param string $rubricid Rubrique.
     * @param array $data Champs de la ligne.
     * @param \stdClass|array $agent Agent, dont la formule peut lire les attributs.
     * @return trace|null Nul si la rubrique n'a pas de calcul.
     */
    public function trace(string $rubricid, array $data, $agent): ?trace {
        $rubric = $this->rubric($rubricid);
        if (!$rubric) {
            return null;
        }
        $formula = !empty($rubric['direct']) ? (string) $rubric['base'] : trim((string) $rubric['formula']);
        if ($formula === '') {
            return null;
        }
        $fields = [];
        foreach ($data as $name => $value) {
            $fields[$name] = config_manager::scalar($value);
        }
        $values = $fields + $this->variables + agent_calculator::attributes($agent);
        $trace = $this->evaluator->trace($formula, new scope($values, $this->tables, agent_calculator::lists($this->content)));
        $trace->label = (string) $rubric['label'];
        return $trace;
    }

    /**
     * Contrôles bloquants retenus par le paramétrage.
     *
     * @return string[]
     */
    public function blocking(): array {
        $words = $this->words('controles_bloquants');
        return array_key_exists('controles_bloquants', $this->variables) ? $words : self::DEFAULT_BLOCKING;
    }
}
