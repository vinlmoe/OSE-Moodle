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

namespace mod_ose\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use mod_ose\local\calc\formula_evaluator;
use mod_ose\local\config\config_manager;
use mod_ose\local\config\config_usage;
use mod_ose\local\config\config_validator;
use mod_ose\local\config\item_codec;
use mod_ose\local\verification\vocabulary;

/**
 * Saisie d'un élément du paramétrage : une liste, une variable, une table, une rubrique ou une
 * formule nommée, selon la section.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class parameter_item_form extends \moodleform {
    /**
     * Champs du formulaire.
     */
    protected function definition() {
        $mform = $this->_form;
        $section = $this->_customdata['section'];

        foreach (['id', 'campaignid'] as $hidden) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, PARAM_INT);
        }
        foreach (['section' => PARAM_ALPHA, 'item' => PARAM_ALPHANUMEXT] as $hidden => $type) {
            $mform->addElement('hidden', $hidden);
            $mform->setType($hidden, $type);
        }

        $mform->addElement('text', 'itemid', get_string('configid', 'mod_ose'), ['size' => 30, 'maxlength' => 60]);
        $mform->setType('itemid', PARAM_RAW_TRIMMED);
        $mform->addRule('itemid', null, 'required', null, 'client');
        $mform->addHelpButton('itemid', 'configid', 'mod_ose');
        if (($this->_customdata['item'] ?? '') !== '') {
            // Renommer un élément sans reporter le nouveau nom laisserait des formules et des
            // réglages nommer un élément disparu : la case reporte le nom dans tout le brouillon.
            $mform->addElement('advcheckbox', 'renameeverywhere', get_string('configrenameeverywhere', 'mod_ose'));
            $mform->addHelpButton('renameeverywhere', 'configrenameeverywhere', 'mod_ose');
            $mform->setDefault('renameeverywhere', 1);
        }
        $mform->addElement('text', 'label', get_string('configlabel', 'mod_ose'), ['size' => 60]);
        $mform->setType('label', PARAM_TEXT);

        $textarea = function (string $name, int $rows = 6) use ($mform): void {
            $mform->addElement('textarea', $name, get_string('config' . $name, 'mod_ose'), ['rows' => $rows, 'cols' => 80]);
            $mform->setType($name, PARAM_RAW);
            $mform->addHelpButton($name, 'config' . $name, 'mod_ose');
        };
        $text = function (string $name) use ($mform): void {
            $mform->addElement('text', $name, get_string('config' . $name, 'mod_ose'), ['size' => 40]);
            $mform->setType($name, PARAM_RAW_TRIMMED);
        };

        switch ($section) {
            case 'lists':
                $textarea('listvalues', 8);
                $textarea('realised', 3);
                break;
            case 'trainings':
                $counts = self::menu('configtrainingcount_', \mod_ose\local\activity\training::COUNTS);
                $mform->addElement('select', 'count', get_string('configtrainingcount', 'mod_ose'), $counts);
                $mform->addHelpButton('count', 'configtrainingcount', 'mod_ose');
                $proofs = self::menu('configtrainingproof_', \mod_ose\local\activity\training::PROOFS);
                $mform->addElement('select', 'proof', get_string('configtrainingproof', 'mod_ose'), $proofs);
                $mform->addHelpButton('proof', 'configtrainingproof', 'mod_ose');
                $textarea('description', 2);
                break;
            case 'variables':
                $text('value');
                $text('unit');
                $textarea('description', 2);
                break;
            case 'tables':
                $text('keys');
                $mform->addHelpButton('keys', 'configkeys', 'mod_ose');
                $textarea('rows', 12);
                break;
            case 'referential':
                $content = $this->_customdata['content'];
                $rubrics = ['' => get_string('referentialgeneral', 'mod_ose')];
                foreach ($content['rubrics'] as $rubric) {
                    $rubrics[$rubric['id']] = $rubric['label'] !== '' ? $rubric['label'] : $rubric['id'];
                }
                $mform->addElement('select', 'rubric', get_string('configrulerubric', 'mod_ose'), $rubrics);
                $lists = ['' => get_string('none')];
                foreach ($content['lists'] as $list) {
                    $lists[$list['id']] = $list['label'] !== '' ? $list['label'] : $list['id'];
                }
                $mform->addElement('select', 'list', get_string('configreferentiallist', 'mod_ose'), $lists);
                $mform->addHelpButton('list', 'configreferentiallist', 'mod_ose');
                $textarea('text', 4);
                $text('ref');
                $mform->addHelpButton('ref', 'configref', 'mod_ose');
                $text('unit');
                $mform->addElement('advcheckbox', 'counted', get_string('configcounted', 'mod_ose'));
                $mform->setDefault('counted', 1);
                $mform->addHelpButton('counted', 'configcounted', 'mod_ose');
                $textarea('description', 2);
                $mform->addElement('text', 'position', get_string('configposition', 'mod_ose'), ['size' => 4]);
                $mform->setType('position', PARAM_INT);
                break;
            case 'rubrics':
                $mform->addElement('advcheckbox', 'enabled', get_string('configenabled', 'mod_ose'));
                $mform->setDefault('enabled', 1);
                $textarea('fields', 8);
                $text('base');
                $text('unit');
                $mform->addElement('advcheckbox', 'direct', get_string('configdirect', 'mod_ose'));
                $textarea('formula', 3);
                $textarea('caps', 3);
                break;
            case 'circuits':
                $textarea('formula', 3);
                $textarea('description', 2);
                $text('column');
                $roles = self::menu('configrole_', vocabulary::ROLES);
                $mform->addElement('select', 'role', get_string('configrole', 'mod_ose'), $roles);
                $mform->addHelpButton('role', 'configrole', 'mod_ose');
                $mform->addElement('text', 'position', get_string('configposition', 'mod_ose'), ['size' => 4]);
                $mform->setType('position', PARAM_INT);
                break;
            case 'payment':
                $textarea('formula', 3);
                $textarea('description', 2);
                $roles = self::menu('configpayrole_', \mod_ose\local\output\vocabulary::PAY_ROLES);
                $mform->addElement('select', 'role', get_string('configpayrole', 'mod_ose'), $roles);
                $mform->addHelpButton('role', 'configpayrole', 'mod_ose');
                $mform->addElement('text', 'position', get_string('configposition', 'mod_ose'), ['size' => 4]);
                $mform->setType('position', PARAM_INT);
                break;
            case 'cneca':
                $axes = self::menu('configaxis_', \mod_ose\local\output\vocabulary::AXES);
                $mform->addElement('select', 'axis', get_string('configaxis', 'mod_ose'), $axes);
                $mform->addHelpButton('axis', 'configaxis', 'mod_ose');
                $textarea('formula', 3);
                $textarea('description', 2);
                $mform->addElement('text', 'position', get_string('configposition', 'mod_ose'), ['size' => 4]);
                $mform->setType('position', PARAM_INT);
                break;
            case 'rules':
                $content = $this->_customdata['content'];
                $rubrics = [];
                foreach ($content['rubrics'] as $rubric) {
                    $rubrics[$rubric['id']] = $rubric['label'] !== '' ? $rubric['label'] : $rubric['id'];
                }
                $mform->addElement('select', 'rubric', get_string('configrulerubric', 'mod_ose'), $rubrics);
                $mform->addElement('advcheckbox', 'enabled', get_string('configruleenabled', 'mod_ose'));
                $mform->setDefault('enabled', 1);
                $mform->addHelpButton('enabled', 'configruleenabled', 'mod_ose');
                $categories = ['' => get_string('configcategory_any', 'mod_ose')]
                    + self::menu('verifcategory_', vocabulary::CATEGORIES);
                $mform->addElement('select', 'category', get_string('configrulecategory', 'mod_ose'), $categories);
                $mform->addHelpButton('category', 'configrulecategory', 'mod_ose');
                $scopes = self::menu('configscope_', vocabulary::SCOPES);
                $mform->addElement('select', 'scope', get_string('configrulescope', 'mod_ose'), $scopes);
                $mform->addHelpButton('scope', 'configrulescope', 'mod_ose');
                $text('groupby');
                $mform->addHelpButton('groupby', 'configgroupby', 'mod_ose');
                $mform->addElement(
                    'select',
                    'compare',
                    get_string('configrulecompare', 'mod_ose'),
                    self::menu('configcompare_', vocabulary::COMPARES)
                );
                $text('initialcategories');
                $mform->addHelpButton('initialcategories', 'configinitialcategories', 'mod_ose');
                $text('tolerance');
                $mform->addHelpButton('tolerance', 'configtolerance', 'mod_ose');
                $circuits = ['' => get_string('configcircuit_none', 'mod_ose'),
                    vocabulary::CIRCUIT_OF_LINE => get_string('configcircuit_line', 'mod_ose')];
                foreach ($content['circuits'] as $circuit) {
                    $circuits[$circuit['id']] = $circuit['label'] !== '' ? $circuit['label'] : $circuit['id'];
                }
                $mform->addElement('select', 'circuit', get_string('configrulecircuit', 'mod_ose'), $circuits);
                $mform->addElement(
                    'select',
                    'fallback',
                    get_string('configrulefallback', 'mod_ose'),
                    self::menu('configfallback_', vocabulary::FALLBACKS)
                );
                $mform->addHelpButton('fallback', 'configrulefallback', 'mod_ose');
                $textarea('description', 2);
                $mform->addElement('text', 'position', get_string('configposition', 'mod_ose'), ['size' => 4]);
                $mform->setType('position', PARAM_INT);
                break;
            default:
                $textarea('formula', 3);
                $textarea('description', 2);
                $mform->addElement('text', 'position', get_string('configposition', 'mod_ose'), ['size' => 4]);
                $mform->setType('position', PARAM_INT);
        }

        $this->add_action_buttons(true, get_string('configitemsave', 'mod_ose'));
    }

    /**
     * Liste déroulante de valeurs, chacune avec son libellé.
     *
     * @param string $prefix Préfixe des chaînes.
     * @param string[] $values Valeurs.
     * @return string[]
     */
    private static function menu(string $prefix, array $values): array {
        $menu = [];
        foreach ($values as $value) {
            $menu[$value] = get_string($prefix . $value, 'mod_ose');
        }
        return $menu;
    }

    /**
     * Paramétrage tel qu'il serait avec l'élément saisi.
     *
     * @param array $data Données envoyées.
     * @return array
     */
    public function content_with(array $data): array {
        $section = $this->_customdata['section'];
        $content = $this->_customdata['content'];
        $original = (string) ($data['item'] ?? '');
        $id = trim((string) ($data['itemid'] ?? ''));
        if ($original !== '' && $id !== '' && $id !== $original && !empty($data['renameeverywhere'])) {
            $content = config_usage::rename($content, $original, $id, $section);
        }
        $content = config_manager::set_item($content, $section, item_codec::from_form($section, $data), $original);
        $position = (int) ($data['position'] ?? 0);
        $ordered = in_array($section, config_manager::FORMULA_SECTIONS, true) || in_array($section, ['rules', 'referential'], true);
        if ($position > 0 && $ordered) {
            // L'ordre des indicateurs est celui du calcul, celui des règles celui de leur essai,
            // celui du référentiel celui de sa lecture : on replace l'élément au rang demandé.
            $id = trim((string) $data['itemid']);
            $item = config_manager::get_item($content, $section, $id);
            $content = config_manager::delete_item($content, $section, $id);
            array_splice($content[$section], min($position - 1, count($content[$section])), 0, [$item]);
        }
        return $content;
    }

    /**
     * Le paramétrage entier est contrôlé avec l'élément saisi : une formule fautive, un
     * identifiant inconnu ou une référence circulaire empêchent de le garder.
     *
     * @param array $data Données envoyées.
     * @param array $files Fichiers envoyés.
     * @return array Erreurs par champ.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $section = $this->_customdata['section'];
        $id = trim((string) ($data['itemid'] ?? ''));
        if ($id !== ($data['item'] ?? '') && config_manager::get_item($this->_customdata['content'], $section, $id)) {
            $errors['itemid'] = get_string('config:duplicateid', 'mod_ose', $id);
            return $errors;
        }
        // Les lignes de déclaration portent l'identifiant de leur rubrique : renommer une rubrique
        // qui a des lignes les détacherait de leur barème.
        $original = (string) ($data['item'] ?? '');
        if ($section === 'rubrics' && $original !== '' && $id !== $original) {
            $lines = config_usage::count_lines(
                (int) $this->_customdata['campaignid'],
                $this->_customdata['content'],
                $section,
                $original
            );
            if ($lines) {
                $errors['itemid'] = get_string('error:configrubricrename', 'mod_ose', $lines);
                return $errors;
            }
        }
        $messages = (new config_validator(new formula_evaluator()))->validate($this->content_with($data));
        if ($messages) {
            $field = isset($this->_form->_elementIndex['formula']) ? 'formula' : 'itemid';
            $errors[$field] = implode(' ', $messages);
        }
        return $errors;
    }
}
