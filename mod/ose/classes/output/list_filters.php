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
use stdClass;
use templatable;

/**
 * Formulaire de filtres d'une liste (gabarit mod_ose/list_filters) : recherche et listes
 * déroulantes facultatives, soumis en GET sur l'URL de la liste.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_filters implements renderable, templatable {
    /** @var moodle_url URL de soumission : la liste, débarrassée de ses paramètres de filtre et de tri. */
    private $formurl;

    /** @var string Recherche courante. */
    private $search;

    /** @var string Texte d'aide du champ de recherche. */
    private $placeholder;

    /** @var array nom => ['label' => libellé, 'options' => [valeur => libellé], 'selected' => valeur courante]. */
    private $selects;

    /** @var string Préfixe des paramètres, pour deux listes sur une même page. */
    private $prefix;

    /**
     * Prépare le formulaire à partir de l'URL de la liste et de ses filtres courants.
     *
     * @param moodle_url $listurl URL de la liste, avec ses filtres courants.
     * @param string[] $filterparams Paramètres de filtre, de tri et de page à retirer de l'URL de
     *                               soumission : ils sont portés par les champs, pas par l'URL.
     * @param string $search Recherche courante.
     * @param string $placeholder Texte d'aide du champ de recherche.
     * @param array $selects Listes déroulantes : nom => ['label', 'options', 'selected'].
     * @param string $prefix Préfixe des paramètres de recherche et de page.
     */
    public function __construct(
        moodle_url $listurl,
        array $filterparams,
        string $search,
        string $placeholder,
        array $selects = [],
        string $prefix = ''
    ) {
        $this->formurl = new moodle_url($listurl);
        $this->formurl->remove_params(array_merge($filterparams, [$prefix . 'search', $prefix . 'page']));
        $this->search = $search;
        $this->placeholder = $placeholder;
        $this->selects = $selects;
        $this->prefix = $prefix;
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $data = new stdClass();
        $data->formurl = $this->formurl->out_omit_querystring();
        $data->hidden = [];
        foreach ($this->formurl->params() as $name => $value) {
            $data->hidden[] = ['name' => $name, 'value' => $value];
        }
        $data->searchname = $this->prefix . 'search';
        $data->search = $this->search;
        $data->searchplaceholder = $this->placeholder;
        $data->selects = [];
        foreach ($this->selects as $name => $select) {
            $options = [];
            foreach ($select['options'] as $value => $label) {
                $options[] = [
                    'value' => (string) $value,
                    'label' => $label,
                    'selected' => (string) $value === (string) $select['selected'],
                ];
            }
            $data->selects[] = ['name' => $name, 'label' => $select['label'], 'options' => $options];
        }
        $data->submitlabel = get_string('search');
        $data->resetlabel = get_string('resetfilters', 'mod_ose');
        $data->reseturl = $this->formurl->out(false);
        return $data;
    }
}
