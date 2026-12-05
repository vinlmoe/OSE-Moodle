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

use mod_ose\local\prefill\publisher;
use mod_ose\local\prefill\settings;

/**
 * Règles d'une ligne de déclaration : quels champs l'agent peut modifier, ce qu'une valeur doit
 * être, quand un commentaire est exigé, ce qui rend une ligne « à confirmer » ou « incomplète ».
 *
 * Les rôles des champs (commentaire, réalisé, prévisionnel) et les valeurs remarquables (« A
 * confirmer ») viennent du paramétrage de la campagne : la classe ne connaît aucun champ de rubrique.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_rules {
    /** Ligne complète et confirmée. */
    const STATUS_OK = 'ok';
    /** Ligne dont l'agent doit dire si elle est réalisée. */
    const STATUS_TOCONFIRM = 'toconfirm';
    /** Ligne à laquelle il manque de quoi la calculer. */
    const STATUS_INCOMPLETE = 'incomplete';

    /** Ligne ajoutée par l'agent. */
    const ORIGIN_AGENT = 'agent';

    /** Signalement : eqTD saisi par l'agent, soumis à validation. */
    const FLAG_EQTD_ENTERED = 'eqtdentered';

    /** Longueur maximale d'un texte saisi. */
    const MAX_TEXT = 1333;

    /** @var settings Paramétrage de la campagne. */
    public $settings;

    /**
     * Règles d'une campagne.
     *
     * @param settings $settings Paramétrage.
     */
    public function __construct(settings $settings) {
        $this->settings = $settings;
    }

    /**
     * Champ du commentaire, s'il existe dans la rubrique.
     *
     * @param string $rubricid Rubrique.
     * @return string Vide sinon.
     */
    public function comment_field(string $rubricid): string {
        $id = $this->settings->text('champ_commentaire');
        return $id !== '' && $this->settings->field($rubricid, $id) ? $id : '';
    }

    /**
     * Champs d'un rôle présents dans la rubrique.
     *
     * @param string $rubricid Rubrique.
     * @param string $variable Variable qui nomme les champs du rôle.
     * @return string[]
     */
    private function role_fields(string $rubricid, string $variable): array {
        return array_values(array_filter($this->settings->words($variable), function (string $id) use ($rubricid): bool {
            return $this->settings->field($rubricid, $id) !== null;
        }));
    }

    /**
     * Champs qui disent si l'activité a été réalisée.
     *
     * @param string $rubricid Rubrique.
     * @return string[]
     */
    public function realisation_fields(string $rubricid): array {
        return $this->role_fields($rubricid, 'champs_realisation');
    }

    /**
     * Champs du prévisionnel de l'année suivante.
     *
     * @param string $rubricid Rubrique.
     * @return string[]
     */
    public function forecast_fields(string $rubricid): array {
        return $this->role_fields($rubricid, 'champs_previsionnel');
    }

    /**
     * Valeurs d'un champ à liste qui le comptent comme réalisé, ou prévu.
     *
     * @param string $rubricid Rubrique.
     * @param string $fieldid Champ.
     * @return string[]
     */
    public function counted_values(string $rubricid, string $fieldid): array {
        $field = $this->settings->field($rubricid, $fieldid);
        return $field && $field['type'] === 'list' ? $this->settings->realised((string) $field['list']) : [];
    }

    /**
     * La ligne a-t-elle été apportée par l'établissement (préremplissage ou complément) ?
     *
     * @param \stdClass $line Ligne.
     * @return bool
     */
    public static function is_prefilled(\stdClass $line): bool {
        return $line->origin !== self::ORIGIN_AGENT;
    }

    /**
     * Champs que l'agent peut modifier sur une ligne.
     *
     * Sur une ligne qu'il a ajoutée, tous ; sur une ligne de l'établissement, ceux que le
     * paramétrage dit modifiables ; quand seul le prévisionnel est ouvert, ses colonnes et le
     * commentaire.
     *
     * @param string $rubricid Rubrique.
     * @param string $origin Origine de la ligne.
     * @param string $mode Un des declaration_manager::MODE_*.
     * @return string[]
     */
    public function editable_fields(string $rubricid, string $origin, string $mode): array {
        $rubric = $this->settings->rubric($rubricid);
        if (!$rubric || $mode === declaration_manager::MODE_READONLY) {
            return [];
        }
        if ($mode === declaration_manager::MODE_FORECAST) {
            return array_values(array_filter(array_merge($this->forecast_fields($rubricid), [$this->comment_field($rubricid)])));
        }
        $fields = [];
        foreach ($rubric['fields'] as $field) {
            if ($origin === self::ORIGIN_AGENT || !empty($field['editable'])) {
                $fields[] = $field['id'];
            }
        }
        return $fields;
    }

    /**
     * Met une valeur saisie dans la forme où elle est enregistrée.
     *
     * @param array $field Champ.
     * @param mixed $value Valeur saisie.
     * @return array [valeur, clé de l'erreur ou chaîne vide].
     */
    public function normalise(array $field, $value): array {
        $value = trim((string) $value);
        if ($value === '') {
            return ['', ''];
        }
        switch ($field['type']) {
            case 'number':
                $number = str_replace([' ', ','], ['', '.'], $value);
                if (!is_numeric($number)) {
                    return [$value, 'error:linenumber'];
                }
                $number = rtrim(rtrim(sprintf('%.4F', (float) $number), '0'), '.');
                return [$number === '-0' ? '0' : $number, ''];
            case 'date':
                if (preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})$~', $value, $m)) {
                    [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
                } else if (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~', $value, $m)) {
                    [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
                } else {
                    return [$value, 'error:linedate'];
                }
                if (!checkdate($month, $day, $year)) {
                    return [$value, 'error:linedate'];
                }
                return [sprintf('%04d-%02d-%02d', $year, $month, $day), ''];
            default:
                if (\core_text::strlen($value) > self::MAX_TEXT) {
                    return [$value, 'error:linetoolong'];
                }
                return [$value, ''];
        }
    }

    /**
     * Contrôle des valeurs proposées pour une ligne, avant tout enregistrement.
     *
     * @param \stdClass $line Ligne telle qu'enregistrée ; pour une ligne nouvelle, origin, rubric
     *      et data (vide).
     * @param array $values Champ => valeur proposée (seuls les champs envoyés).
     * @param string $mode Un des declaration_manager::MODE_*.
     * @return array [données fusionnées, erreurs : champ (ou « _line ») => message].
     */
    public function check(\stdClass $line, array $values, string $mode): array {
        $rubric = $this->settings->rubric((string) $line->rubric);
        if (!$rubric) {
            return [[], ['_line' => get_string('error:rubricclosed', 'mod_ose')]];
        }
        if ($mode === declaration_manager::MODE_READONLY) {
            return [[], ['_line' => get_string('error:declarationnotopen', 'mod_ose')]];
        }
        $raw = (array) json_decode((string) ($line->data ?? ''), true);
        $current = $this->settings->fields((string) $line->rubric, $raw);
        $editable = $this->editable_fields((string) $line->rubric, (string) $line->origin, $mode);
        $data = $current;
        $errors = [];
        foreach ($values as $fieldid => $value) {
            $field = $this->settings->field((string) $line->rubric, (string) $fieldid);
            if (!$field) {
                continue;
            }
            [$value, $error] = $this->normalise($field, $value);
            if ($value === $current[$fieldid]) {
                continue;
            }
            if (!in_array($fieldid, $editable, true)) {
                $errors[$fieldid] = get_string('error:linefieldlocked', 'mod_ose', format_string($field['label']));
            } else if ($error !== '') {
                $errors[$fieldid] = get_string($error, 'mod_ose', format_string($field['label']));
            }
            $data[$fieldid] = $value;
        }
        // Les informations que le préremplissage a gardées hors des champs de la rubrique restent.
        $data += $raw;
        if ($errors) {
            return [$data, $errors];
        }
        $comment = $this->comment_field((string) $line->rubric);
        if ($comment !== '') {
            $original = $this->settings->fields(
                (string) $line->rubric,
                (array) json_decode((string) ($line->origdata ?? ''), true)
            );
            $text = $data[$comment];
            if (!self::is_prefilled($line) && $text === '') {
                $errors[$comment] = get_string('error:linecommentadded', 'mod_ose');
            } else if (
                self::is_prefilled($line) && $this->changed((string) $line->rubric, $data, $original)
                    && ($text === '' || $text === $original[$comment])
            ) {
                $errors[$comment] = get_string('error:linecommentrequired', 'mod_ose');
            }
        }
        return [$data, $errors];
    }

    /**
     * Une valeur autre que le commentaire diffère-t-elle de la valeur d'origine ?
     *
     * @param string $rubricid Rubrique.
     * @param array $data Valeurs actuelles.
     * @param array $original Valeurs d'origine.
     * @return bool
     */
    public function changed(string $rubricid, array $data, array $original): bool {
        $comment = $this->comment_field($rubricid);
        foreach ($data as $fieldid => $value) {
            if ($fieldid !== $comment && (string) $value !== (string) ($original[$fieldid] ?? '')) {
                return true;
            }
        }
        return false;
    }

    /**
     * La ligne compte-t-elle pour l'année, à confirmer ou pour le prévisionnel ? Une ligne passée
     * à « Non » ne compte plus : ce qui lui manque n'empêche rien.
     *
     * @param string $rubricid Rubrique.
     * @param array $data Valeurs.
     * @return bool
     */
    public function counts(string $rubricid, array $data): bool {
        $realisation = $this->realisation_fields($rubricid);
        if (!$realisation) {
            return true;
        }
        $toconfirm = $this->settings->text('realise_a_confirmer');
        foreach ($realisation as $fieldid) {
            $value = (string) ($data[$fieldid] ?? '');
            $counted = in_array($value, $this->counted_values($rubricid, $fieldid), true);
            if (($toconfirm !== '' && $value === $toconfirm) || $counted) {
                return true;
            }
        }
        return $this->forecast($rubricid, $data);
    }

    /**
     * La ligne est-elle prévue l'an prochain ?
     *
     * @param string $rubricid Rubrique.
     * @param array $data Valeurs.
     * @return bool
     */
    public function forecast(string $rubricid, array $data): bool {
        foreach ($this->forecast_fields($rubricid) as $fieldid) {
            if (in_array((string) ($data[$fieldid] ?? ''), $this->counted_values($rubricid, $fieldid), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * La ligne est-elle réalisée cette année ?
     *
     * @param string $rubricid Rubrique.
     * @param array $data Valeurs.
     * @return bool
     */
    public function realised(string $rubricid, array $data): bool {
        $realisation = $this->realisation_fields($rubricid);
        if (!$realisation) {
            return true;
        }
        foreach ($realisation as $fieldid) {
            if (in_array((string) ($data[$fieldid] ?? ''), $this->counted_values($rubricid, $fieldid), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * La ligne attend-elle que l'agent confirme sa réalisation ?
     *
     * @param string $rubricid Rubrique.
     * @param array $data Valeurs.
     * @return bool
     */
    public function to_confirm(string $rubricid, array $data): bool {
        $toconfirm = $this->settings->text('realise_a_confirmer');
        if ($toconfirm === '') {
            return false;
        }
        foreach ($this->realisation_fields($rubricid) as $fieldid) {
            if ((string) ($data[$fieldid] ?? '') === $toconfirm) {
                return true;
            }
        }
        return false;
    }

    /**
     * Ce qui manque à une ligne pour être calculée : champs obligatoires vides, valeur hors de
     * sa liste, formule non calculable.
     *
     * @param string $rubricid Rubrique.
     * @param array $data Valeurs.
     * @param \stdClass|array $agent Agent.
     * @return string[] Messages, vide si rien ne manque.
     */
    public function missing(string $rubricid, array $data, $agent): array {
        $rubric = $this->settings->rubric($rubricid);
        if (!$rubric) {
            return [];
        }
        $messages = [];
        $counts = $this->counts($rubricid, $data);
        foreach ($rubric['fields'] as $field) {
            $value = (string) ($data[$field['id']] ?? '');
            $label = format_string($field['label']);
            if ($value === '') {
                if ($counts && !empty($field['required'])) {
                    $messages[] = get_string('linemissingfield', 'mod_ose', $label);
                }
            } else if ($field['type'] === 'list' && !in_array($value, $this->settings->list((string) $field['list']), true)) {
                $messages[] = get_string('linenotinlist', 'mod_ose', (object) ['field' => $label, 'value' => $value]);
            }
        }
        if (!$messages && $counts) {
            $trace = $this->settings->trace($rubricid, $data, $agent);
            if ($trace && $trace->error) {
                $messages[] = get_string('linenotcalculable', 'mod_ose', $trace->error->get_message());
            }
        }
        return $messages;
    }

    /**
     * État d'une ligne : incomplète, à confirmer ou complète.
     *
     * @param string $rubricid Rubrique.
     * @param array $data Valeurs.
     * @param \stdClass|array $agent Agent.
     * @return string Un des STATUS_*.
     */
    public function status(string $rubricid, array $data, $agent): string {
        if ($this->missing($rubricid, $data, $agent)) {
            return self::STATUS_INCOMPLETE;
        }
        return $this->to_confirm($rubricid, $data) ? self::STATUS_TOCONFIRM : self::STATUS_OK;
    }

    /**
     * Valeurs d'une ligne ajoutée pour le seul prévisionnel : non réalisée cette année, prévue l'an prochain.
     *
     * @param string $rubricid Rubrique.
     * @return array Champ => valeur.
     */
    public function forecast_only_values(string $rubricid): array {
        $values = [];
        $notthisyear = $this->settings->text('realise_previsionnel_seul');
        foreach ($this->realisation_fields($rubricid) as $fieldid) {
            $values[$fieldid] = $notthisyear;
        }
        foreach ($this->forecast_fields($rubricid) as $fieldid) {
            $yes = $this->counted_values($rubricid, $fieldid);
            $values[$fieldid] = $yes ? $yes[0] : '';
        }
        return $values;
    }

    /**
     * La rubrique ouvre-t-elle droit à des OSE ?
     *
     * @param string $rubricid Rubrique.
     * @return bool
     */
    public function counts_for_service(string $rubricid): bool {
        return !in_array($rubricid, $this->settings->words('rubriques_sans_ose'), true);
    }

    /**
     * Origine d'une ligne de l'établissement, pour son badge.
     *
     * @param \stdClass $line Ligne.
     * @return string Clé de chaîne.
     */
    public static function origin_label(\stdClass $line): string {
        if ($line->origin === self::ORIGIN_AGENT) {
            return 'lineorigin_agent';
        }
        return $line->origin === publisher::ORIGIN_ESTABLISHMENT ? 'lineorigin_establishment' : 'lineorigin_prefill';
    }
}
