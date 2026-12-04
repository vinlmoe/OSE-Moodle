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
use mod_ose\local\config\config_validator;
use mod_ose\local\config\item_codec;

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
            default:
                $textarea('formula', 3);
                $textarea('description', 2);
                $mform->addElement('text', 'position', get_string('configposition', 'mod_ose'), ['size' => 4]);
                $mform->setType('position', PARAM_INT);
        }

        $this->add_action_buttons(true, get_string('configitemsave', 'mod_ose'));
    }

    /**
     * Paramétrage tel qu'il serait avec l'élément saisi.
     *
     * @param array $data Données envoyées.
     * @return array
     */
    public function content_with(array $data): array {
        $section = $this->_customdata['section'];
        $content = config_manager::set_item(
            $this->_customdata['content'],
            $section,
            item_codec::from_form($section, $data),
            (string) ($data['item'] ?? '')
        );
        $position = (int) ($data['position'] ?? 0);
        if ($position > 0 && in_array($section, config_manager::FORMULA_SECTIONS, true)) {
            // L'ordre des indicateurs est celui du calcul : on replace l'élément au rang demandé.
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
        $messages = (new config_validator(new formula_evaluator()))->validate($this->content_with($data));
        if ($messages) {
            $field = isset($this->_form->_elementIndex['formula']) ? 'formula' : 'itemid';
            $errors[$field] = implode(' ', $messages);
        }
        return $errors;
    }
}
