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

namespace mod_ose\local\declaration;

use mod_ose\event\line_added;
use mod_ose\event\line_deleted;
use mod_ose\event\line_updated;
use mod_ose\local\prefill\line_builder;
use mod_ose\local\prefill\line_keys;
use mod_ose\local\prefill\settings;

/**
 * Seule porte d'écriture de l'agent sur sa déclaration : la grille, la page de détail d'une
 * ligne, l'import xlsx et la fonction externe mod_ose_save_line passent toutes par ici, et les
 * mêmes règles s'appliquent partout.
 *
 * Refus : ligne d'autrui (exception), déclaration ou rubrique fermée, champ non modifiable,
 * valeur mal formée, commentaire manquant, ligne modifiée ailleurs depuis l'affichage (version
 * périmée : rien n'est écrit et la valeur actuelle est rendue).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_editor {
    /** @var \stdClass Campagne. */
    public $campaign;

    /** @var line_rules Règles de la campagne. */
    public $rules;

    /**
     * Éditeur d'une campagne.
     *
     * @param \stdClass $campaign Campagne.
     * @param line_rules|null $rules Règles, si elles sont déjà lues.
     */
    public function __construct(\stdClass $campaign, ?line_rules $rules = null) {
        $this->campaign = $campaign;
        $this->rules = $rules ?? new line_rules(new settings((int) $campaign->id));
    }

    /**
     * Fiche de l'agent du compte, dans la campagne.
     *
     * @param int $userid Compte.
     * @return \stdClass|null
     */
    public function agent_for_user(int $userid): ?\stdClass {
        return \mod_ose\local\agent_manager::get_for_user((int) $this->campaign->id, $userid);
    }

    /**
     * Ligne de la déclaration du compte. Toute autre ligne est refusée par une exception.
     *
     * @param int $lineid Ligne.
     * @param int $userid Compte.
     * @return array [ligne, agent].
     */
    public function own_line(int $lineid, int $userid): array {
        global $DB;

        $line = $DB->get_record('ose_line', ['id' => $lineid, 'campaignid' => $this->campaign->id]);
        $agent = $line ? $DB->get_record('ose_agent', ['id' => $line->agentid, 'campaignid' => $this->campaign->id]) : null;
        if (!$line || !$agent || !$agent->userid || (int) $agent->userid !== $userid) {
            throw new \moodle_exception('error:linenotyours', 'mod_ose');
        }
        return [$line, $agent];
    }

    /**
     * Enregistre les valeurs proposées pour une ligne.
     *
     * @param int $lineid Ligne.
     * @param int $version Version de la ligne lue à l'affichage.
     * @param array $values Champ => valeur, seulement les champs envoyés.
     * @param int $userid Auteur.
     * @return \stdClass saved (bool), stale (bool), errors (champ => message), line (la ligne
     *      enregistrée, ou telle qu'elle est en base si l'envoi est refusé).
     */
    public function save(int $lineid, int $version, array $values, int $userid): \stdClass {
        [, $agent] = $this->own_line($lineid, $userid);
        return declaration_manager::locked((int) $agent->id, function () use ($lineid, $version, $values, $userid, $agent) {
            global $DB;

            $line = $DB->get_record('ose_line', ['id' => $lineid], '*', MUST_EXIST);
            $result = (object) ['saved' => false, 'stale' => false, 'errors' => [], 'line' => $line];
            $declaration = declaration_manager::get((int) $this->campaign->id, (int) $agent->id);
            $mode = declaration_manager::mode($this->campaign, $declaration);
            if ((int) $line->version !== $version) {
                $result->stale = true;
                $result->errors['_line'] = get_string('error:linestale', 'mod_ose');
                return $result;
            }
            [$data, $errors] = $this->rules->check($line, $values, $mode);
            if ($errors) {
                $result->errors = $errors;
                return $result;
            }
            $json = json_encode($data, JSON_UNESCAPED_UNICODE);
            if ($json === $line->data) {
                $result->saved = true;
                return $result;
            }
            $now = time();
            $after = clone $line;
            $after->data = $json;
            [$after->eqtd, $after->status, $after->changed, $after->flags] = line_store::derive($this->rules, $after, $agent);
            $after->version = (int) $line->version + 1;
            $after->timemodified = $now;
            $after->usermodified = $userid;
            $transaction = $DB->start_delegated_transaction();
            $DB->update_record('ose_line', $after);
            line_store::history($line, $after, 'update', $userid, $now);
            \mod_ose\local\calc\result_store::refresh_agent(
                (int) $this->campaign->id,
                (int) $agent->id,
                [\mod_ose\local\calc\campaign_calculator::KIND_DECLARED]
            );
            $transaction->allow_commit();
            declaration_manager::trigger(line_updated::class, $this->campaign, $agent, $declaration, ['ref' => $line->ref]);
            $result->saved = true;
            $result->line = $after;
            return $result;
        });
    }

    /**
     * Ajoute une ligne à la déclaration du compte.
     *
     * @param int $userid Compte de l'agent.
     * @param string $rubricid Rubrique.
     * @param array $values Champ => valeur.
     * @param bool $forecastonly Ligne du seul prévisionnel : non réalisée cette année, prévue l'an prochain.
     * @return \stdClass saved, errors, line.
     */
    public function add(int $userid, string $rubricid, array $values, bool $forecastonly): \stdClass {
        $agent = $this->agent_for_user($userid);
        if (!$agent) {
            throw new \moodle_exception('error:linenotyours', 'mod_ose');
        }
        return declaration_manager::locked((int) $agent->id, function () use ($userid, $rubricid, $values, $forecastonly, $agent) {
            global $DB;

            $declaration = declaration_manager::get((int) $this->campaign->id, (int) $agent->id);
            $mode = declaration_manager::mode($this->campaign, $declaration);
            // Quand seul le prévisionnel est ouvert, on n'ajoute que des lignes du prévisionnel.
            if ($mode === declaration_manager::MODE_FORECAST && $forecastonly) {
                $mode = declaration_manager::MODE_FULL;
            }
            $stub = (object) ['rubric' => $rubricid, 'origin' => line_rules::ORIGIN_AGENT, 'data' => '', 'origdata' => ''];
            if ($forecastonly) {
                $values = $this->rules->forecast_only_values($rubricid) + $values;
            }
            [$data, $errors] = $this->rules->check($stub, $values, $mode);
            if ($errors) {
                return (object) ['saved' => false, 'errors' => $errors, 'line' => null];
            }
            $now = time();
            $prefix = line_builder::PREFIXES[$rubricid] ?? \core_text::strtoupper(substr($rubricid, 0, 3));
            $transaction = $DB->start_delegated_transaction();
            $ref = line_keys::ref((int) $this->campaign->id, 'ADD:' . $agent->id . ':' . random_string(12), $prefix);
            $line = line_store::insert($this->rules, $agent, ['rubric' => $rubricid, 'ref' => $ref,
                'origin' => line_rules::ORIGIN_AGENT, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE)], $userid, $now);
            line_store::history(null, $line, 'add', $userid, $now);
            \mod_ose\local\calc\result_store::refresh_agent(
                (int) $this->campaign->id,
                (int) $agent->id,
                [\mod_ose\local\calc\campaign_calculator::KIND_DECLARED]
            );
            $transaction->allow_commit();
            declaration_manager::trigger(line_added::class, $this->campaign, $agent, $declaration, ['ref' => $ref]);
            return (object) ['saved' => true, 'errors' => [], 'line' => $line];
        });
    }

    /**
     * Supprime une ligne que l'agent a ajoutée. Une ligne de l'établissement ne se supprime
     * pas : l'agent la passe à « Non ».
     *
     * @param int $lineid Ligne.
     * @param int $version Version lue à l'affichage.
     * @param int $userid Compte de l'agent.
     */
    public function delete(int $lineid, int $version, int $userid): void {
        [, $agent] = $this->own_line($lineid, $userid);
        declaration_manager::locked((int) $agent->id, function () use ($lineid, $version, $userid, $agent): void {
            global $DB;

            $line = $DB->get_record('ose_line', ['id' => $lineid], '*', MUST_EXIST);
            if (line_rules::is_prefilled($line)) {
                throw new \moodle_exception('error:lineprefilleddelete', 'mod_ose');
            }
            $declaration = declaration_manager::get((int) $this->campaign->id, (int) $agent->id);
            if (declaration_manager::mode($this->campaign, $declaration) !== declaration_manager::MODE_FULL) {
                throw new \moodle_exception('error:declarationnotopen', 'mod_ose');
            }
            if ((int) $line->version !== $version) {
                throw new \moodle_exception('error:linestale', 'mod_ose');
            }
            $now = time();
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records('ose_line', ['id' => $line->id]);
            // Les pièces versées sur la ligne disparaissent avec elle : rien ne les rattacherait plus.
            get_file_storage()->delete_area_files(
                (int) \mod_ose\local\campaign_manager::context((int) $this->campaign->oseid)->id,
                'mod_ose',
                \mod_ose\local\activity\proof::AREA,
                (int) $line->id
            );
            line_store::history($line, null, 'delete', $userid, $now);
            \mod_ose\local\calc\result_store::refresh_agent(
                (int) $this->campaign->id,
                (int) $agent->id,
                [\mod_ose\local\calc\campaign_calculator::KIND_DECLARED]
            );
            $transaction->allow_commit();
            declaration_manager::trigger(line_deleted::class, $this->campaign, $agent, $declaration, ['ref' => $line->ref]);
        });
    }
}
