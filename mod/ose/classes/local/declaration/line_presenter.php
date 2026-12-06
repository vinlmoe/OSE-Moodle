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

/**
 * Données des gabarits d'une déclaration : grille d'une rubrique (mod_ose/declaration_grid) et
 * état d'une ligne (mod_ose/declaration_line_state). La page et la fonction externe s'en
 * servent toutes deux : l'état réaffiché sans recharger la page est le même que celui de la page.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_presenter {
    /** @var line_rules Règles de la campagne. */
    private $rules;

    /** @var bool[]|null Lignes qui portent une preuve ; nul tant que les preuves ne sont pas montrées. */
    private $withfiles = null;

    /**
     * Présentateur d'une campagne.
     *
     * @param line_rules $rules Règles.
     */
    public function __construct(line_rules $rules) {
        $this->rules = $rules;
    }

    /**
     * Fait paraître l'état des preuves de formation : lignes du module qui portent un fichier.
     *
     * @param int $contextid Contexte du module.
     * @return self
     */
    public function with_proofs(int $contextid): self {
        $this->withfiles = \mod_ose\local\activity\proof::lines_with_files($contextid);
        return $this;
    }

    /**
     * Badge de preuve d'une ligne de formation ou de justificatif d'une mission, s'il y a lieu.
     *
     * @param \stdClass $line Ligne.
     * @return array|null {label, class}
     */
    public function proof_badge(\stdClass $line): ?array {
        if ($this->withfiles === null) {
            return null;
        }
        $settings = $this->rules->settings;
        if (\mod_ose\local\activity\proof::deposited($line)) {
            return ['label' => get_string('proofdeposited', 'mod_ose'), 'class' => 'badge-success'];
        }
        if (!\mod_ose\local\activity\proof::expected($settings, $line)) {
            return null;
        }
        return \mod_ose\local\activity\proof::missing($settings, $line, $this->withfiles)
            ? ['label' => get_string('proofmissing', 'mod_ose'), 'class' => 'badge-warning']
            : ['label' => get_string('proofgiven', 'mod_ose'), 'class' => 'badge-success'];
    }

    /**
     * Badges et manques d'une ligne.
     *
     * @param \stdClass $line Ligne.
     * @param \stdClass|array $agent Agent.
     * @return array badges [{label, class}], hasbadges, messages, hasmessages.
     */
    public function state(\stdClass $line, $agent): array {
        $badges = [];
        if ($line->status === line_rules::STATUS_INCOMPLETE) {
            $badges[] = ['label' => get_string('linestatus_incomplete', 'mod_ose'), 'class' => 'badge-danger'];
        } else if ($line->status === line_rules::STATUS_TOCONFIRM) {
            $badges[] = ['label' => get_string('linestatus_toconfirm', 'mod_ose'), 'class' => 'badge-warning'];
        }
        if (!line_rules::is_prefilled($line)) {
            $badges[] = ['label' => get_string('lineorigin_agent', 'mod_ose'), 'class' => 'badge-info'];
        } else if ($line->origin === \mod_ose\local\prefill\publisher::ORIGIN_ESTABLISHMENT) {
            $badges[] = ['label' => get_string('lineorigin_establishment', 'mod_ose'), 'class' => 'badge-secondary'];
        }
        if (!empty($line->changed)) {
            $badges[] = ['label' => get_string('linechanged', 'mod_ose'), 'class' => 'badge-info'];
        }
        if (in_array(line_rules::FLAG_EQTD_ENTERED, explode(',', (string) $line->flags), true)) {
            $badges[] = ['label' => get_string('lineeqtdentered', 'mod_ose'), 'class' => 'badge-secondary'];
        }
        if ($proof = $this->proof_badge($line)) {
            $badges[] = $proof;
        }
        $messages = [];
        if ($line->status === line_rules::STATUS_INCOMPLETE) {
            $data = $this->rules->settings->fields((string) $line->rubric, (array) json_decode((string) $line->data, true)) ?? [];
            $messages = $this->rules->missing((string) $line->rubric, $data, $agent);
        }
        return ['badges' => $badges, 'hasbadges' => (bool) $badges, 'messages' => $messages, 'hasmessages' => (bool) $messages];
    }

    /**
     * eqTD affiché : arrondi à l'affichage seulement.
     *
     * @param mixed $eqtd Valeur enregistrée.
     * @return string
     */
    public static function eqtd($eqtd): string {
        return $eqtd === null || $eqtd === '' ? '–' : \mod_ose\local\calc\decimal::format($eqtd, 2);
    }

    /**
     * Colonnes de la grille d'une rubrique.
     *
     * @param string $rubricid Rubrique.
     * @return array [{id, label, required}].
     */
    public function columns(string $rubricid): array {
        $columns = [];
        foreach ($this->rules->settings->rubric($rubricid)['fields'] ?? [] as $field) {
            $columns[] = ['id' => $field['id'], 'label' => format_string($field['label']),
                'required' => !empty($field['required'])];
        }
        return $columns;
    }

    /**
     * Ligne de la grille.
     *
     * @param \stdClass $line Ligne enregistrée.
     * @param \stdClass $agent Agent.
     * @param string $mode Un des declaration_manager::MODE_*.
     * @param array $submitted Valeurs envoyées et refusées, à remontrer telles quelles.
     * @param array $errors Erreurs de l'envoi : champ (ou « _line ») => message.
     * @param array $actions Boutons de la ligne : [{label, url, class}].
     * @return array
     */
    public function row(
        \stdClass $line,
        \stdClass $agent,
        string $mode,
        array $submitted = [],
        array $errors = [],
        array $actions = []
    ): array {
        $rubricid = (string) $line->rubric;
        $data = $this->rules->settings->fields($rubricid, (array) json_decode((string) $line->data, true)) ?? [];
        $editable = $this->rules->editable_fields($rubricid, (string) $line->origin, $mode);
        $comment = $this->rules->comment_field($rubricid);
        $cells = [];
        foreach ($this->rules->settings->rubric($rubricid)['fields'] ?? [] as $field) {
            $value = array_key_exists($field['id'], $submitted) ? (string) $submitted[$field['id']] : (string) $data[$field['id']];
            $cells[] = $this->cell(
                $field,
                $value,
                in_array($field['id'], $editable, true),
                (int) $line->id,
                (string) $line->ref,
                $errors[$field['id']] ?? '',
                $field['id'] === $comment
            );
        }
        $rowerrors = isset($errors['_line']) ? [$errors['_line']] : [];
        return [
            'lineid' => (int) $line->id,
            'ref' => s($line->ref),
            'version' => (int) $line->version,
            'rowclass' => $errors ? 'table-danger' : ($line->status === line_rules::STATUS_INCOMPLETE ? 'table-warning' : ''),
            'cells' => $cells,
            'eqtd' => self::eqtd($line->eqtd),
            'state' => $this->state($line, $agent),
            'actions' => $actions,
            'rowerrors' => $rowerrors,
            'hasrowerrors' => (bool) $rowerrors,
        ];
    }

    /**
     * Cellule de la grille : champ de formulaire si l'agent peut la modifier, texte sinon.
     *
     * @param array $field Champ du paramétrage.
     * @param string $value Valeur.
     * @param bool $editable Modifiable.
     * @param int $lineid Ligne.
     * @param string $ref Identifiant lisible de la ligne.
     * @param string $error Erreur de l'envoi.
     * @param bool $iscomment Champ du commentaire.
     * @return array
     */
    private function cell(
        array $field,
        string $value,
        bool $editable,
        int $lineid,
        string $ref,
        string $error,
        bool $iscomment
    ): array {
        $label = format_string($field['label']);
        $cell = [
            'field' => $field['id'],
            'name' => 'line[' . $lineid . '][' . $field['id'] . ']',
            'inputid' => 'ose-line-' . $lineid . '-' . $field['id'],
            'value' => $value,
            'display' => $value === '' ? '' : ($field['type'] === 'number' ? self::number($value) : $value),
            'editable' => $editable,
            'isselect' => false,
            'options' => [],
            'inputtype' => 'text',
            'inputmode' => 'text',
            'label' => get_string('declcelllabel', 'mod_ose', (object) ['field' => $label, 'ref' => $ref]),
            'error' => $error,
            'haserror' => $error !== '',
            'iscomment' => $iscomment,
        ];
        if (!$editable) {
            return $cell;
        }
        if ($field['type'] === 'list') {
            $values = $this->rules->settings->list((string) $field['list']);
            $cell['isselect'] = true;
            $cell['options'][] = ['value' => '', 'label' => get_string('choosedots'), 'selected' => $value === ''];
            // Une valeur hors de la liste reste visible pour que l'agent la remplace.
            if ($value !== '' && !in_array($value, $values, true)) {
                $cell['options'][] = ['value' => $value, 'label' => get_string('gridnotinlist', 'mod_ose', $value),
                    'selected' => true];
            }
            foreach ($values as $option) {
                $cell['options'][] = ['value' => $option, 'label' => $option, 'selected' => $option === $value];
            }
        } else if ($field['type'] === 'number') {
            $cell['inputmode'] = 'decimal';
        } else if ($field['type'] === 'date') {
            $cell['inputtype'] = 'date';
        }
        return $cell;
    }

    /**
     * Nombre enregistré, affiché à la française.
     *
     * @param string $value Valeur.
     * @return string
     */
    public static function number(string $value): string {
        return is_numeric($value) ? format_float((float) $value, -1, true, true) : $value;
    }
}
