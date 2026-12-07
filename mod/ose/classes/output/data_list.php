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
 * Liste d'un écran (gabarit mod_ose/data_list) : filtres en GET, tableau triable par
 * tsort/tdir, pagination, nombre d'éléments et message quand rien ne correspond.
 *
 * La liste reçoit tous ses éléments, puis filtre, trie et découpe en mémoire : elle sert aux
 * listes d'un écran, qui comptent au plus quelques milliers d'éléments. Les listes qui peuvent
 * en compter davantage (agents, journal, lignes) filtrent et paginent en SQL. Seules les lignes
 * de la page affichée sont mises en forme : le rendu d'une ligne (boutons, badges) est confié
 * à une fonction appelée pour elles seules.
 *
 * Deux listes sur une même page se distinguent par un préfixe de leurs paramètres.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class data_list implements renderable, templatable {
    /** @var moodle_url URL de la page, sans les paramètres de la liste. */
    private $baseurl;

    /** @var array clé => ['label' => libellé, 'sortable' => bool, 'class' => classe des cellules]. */
    private $columns = [];

    /** @var string Préfixe des paramètres. */
    private $prefix;

    /** @var string|null Texte d'aide de la recherche ; null : liste sans recherche. */
    private $placeholder;

    /** @var array nom => ['label' => libellé, 'options' => [valeur => libellé]] ; la valeur '' = tout. */
    private $selects;

    /** @var string Recherche courante. */
    private $search;

    /** @var array nom => valeur courante des listes déroulantes. */
    private $filters = [];

    /** @var string Colonne de tri. */
    private $sort;

    /** @var string ASC ou DESC. */
    private $dir;

    /** @var int Page demandée, à partir de 0. */
    private $page;

    /** @var int Éléments par page. */
    private $perpage;

    /** @var string Message quand la liste est vide. */
    private $empty;

    /** @var string Légende du tableau, lue par les lecteurs d'écran. */
    private $caption;

    /** @var string Classes du tableau. */
    private $class;

    /** @var array Éléments : ['item', 'sort', 'search', 'filters']. */
    private $items = [];

    /** @var callable|null Mise en forme d'un élément : élément => [colonne => HTML ou ['html', 'class']]. */
    private $cells;

    /** @var array Lignes de pied (totaux) : [colonne => HTML]. */
    private $footer = [];

    /**
     * Prépare la liste et lit ses paramètres dans la requête.
     *
     * @param moodle_url $baseurl URL de la page, sans les paramètres de la liste.
     * @param array $columns clé => libellé, ou clé => ['label', 'sortable' (vrai par défaut), 'class'].
     * @param array $options search (texte d'aide, null pour aucune recherche), selects, sort, dir,
     *                       perpage, prefix, empty, caption, class.
     */
    public function __construct(moodle_url $baseurl, array $columns, array $options = []) {
        $this->baseurl = new moodle_url($baseurl);
        foreach ($columns as $key => $column) {
            $column = is_array($column) ? $column : ['label' => $column];
            $this->columns[$key] = $column + ['sortable' => true, 'class' => ''];
        }
        $this->prefix = $options['prefix'] ?? '';
        $this->placeholder = array_key_exists('search', $options) ? $options['search']
            : get_string('listsearch', 'mod_ose');
        $this->selects = $options['selects'] ?? [];
        $this->perpage = $options['perpage'] ?? OSE_LIST_PERPAGE;
        $this->empty = $options['empty'] ?? get_string('listempty', 'mod_ose');
        $this->caption = $options['caption'] ?? '';
        $this->class = trim('generaltable ' . ($options['class'] ?? ''));

        $this->search = $this->placeholder === null ? ''
            : trim(optional_param($this->prefix . 'search', '', PARAM_TEXT));
        foreach (array_keys($this->selects) as $name) {
            $value = optional_param($this->prefix . $name, '', PARAM_TEXT);
            $this->filters[$name] = array_key_exists($value, $this->selects[$name]['options']) ? (string) $value : '';
        }
        $default = $options['sort'] ?? '';
        $sort = optional_param($this->prefix . 'tsort', $default, PARAM_ALPHANUMEXT);
        $this->sort = isset($this->columns[$sort]) && $this->columns[$sort]['sortable'] ? $sort : $default;
        $dir = strtoupper(optional_param($this->prefix . 'tdir', $options['dir'] ?? 'ASC', PARAM_ALPHA));
        $this->dir = $dir === 'DESC' ? 'DESC' : 'ASC';
        $this->page = max(0, optional_param($this->prefix . 'page', 0, PARAM_INT));
    }

    /**
     * Ajoute un élément.
     *
     * @param mixed $item Élément, passé tel quel à la mise en forme.
     * @param array $sort Valeurs de tri : colonne => nombre ou texte.
     * @param string $search Texte dans lequel la recherche porte.
     * @param array $filters Valeurs des listes déroulantes : nom => valeur, ou liste de valeurs.
     * @return self
     */
    public function add($item, array $sort = [], string $search = '', array $filters = []): self {
        $this->items[] = ['item' => $item, 'sort' => $sort, 'search' => self::normalise($search), 'filters' => $filters];
        return $this;
    }

    /**
     * Fonction de mise en forme d'un élément, appelée pour les seuls éléments de la page affichée.
     *
     * @param callable $cells Élément => [colonne => HTML, ou ['html' => HTML, 'class' => classe]].
     * @return self
     */
    public function cells(callable $cells): self {
        $this->cells = $cells;
        return $this;
    }

    /**
     * Ajoute une ligne de pied, toujours affichée sous la page (totaux).
     *
     * @param array $cells colonne => HTML.
     * @return self
     */
    public function footer(array $cells): self {
        $this->footer[] = $cells;
        return $this;
    }

    /**
     * Valeur courante d'une liste déroulante.
     *
     * @param string $name Nom.
     * @return string
     */
    public function filter(string $name): string {
        return $this->filters[$name] ?? '';
    }

    /**
     * URL de la liste telle qu'elle est affichée : filtres, tri et page compris.
     *
     * @return moodle_url
     */
    public function url(): moodle_url {
        $url = $this->filtered_url();
        if ($this->sort !== '') {
            $url->params([$this->prefix . 'tsort' => $this->sort, $this->prefix . 'tdir' => $this->dir]);
        }
        if ($this->page) {
            $url->param($this->prefix . 'page', $this->page);
        }
        return $url;
    }

    /**
     * Page appelante à transmettre en returnurl aux actions d'une ligne : on revient à la même
     * page de la liste, avec les mêmes filtres.
     *
     * @return string
     */
    public function returnurl(): string {
        return $this->url()->out_as_local_url(false);
    }

    /**
     * Éléments retenus par les filtres, triés.
     *
     * @return array
     */
    public function matching(): array {
        $needle = self::normalise($this->search);
        $items = array_values(array_filter($this->items, function (array $entry) use ($needle): bool {
            if ($needle !== '' && strpos($entry['search'], $needle) === false) {
                return false;
            }
            foreach ($this->filters as $name => $value) {
                if ($value === '') {
                    continue;
                }
                $values = array_map('strval', (array) ($entry['filters'][$name] ?? []));
                if (!in_array($value, $values, true)) {
                    return false;
                }
            }
            return true;
        }));
        if ($this->sort !== '') {
            $sign = $this->dir === 'DESC' ? -1 : 1;
            usort($items, function (array $a, array $b) use ($sign): int {
                return $sign * self::compare($a['sort'][$this->sort] ?? '', $b['sort'][$this->sort] ?? '');
            });
        }
        return array_column($items, 'item');
    }

    /**
     * HTML de la liste.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return string
     */
    public function out(renderer_base $output): string {
        return $output->render_from_template('mod_ose/data_list', $this->export_for_template($output));
    }

    /**
     * Données du gabarit.
     *
     * @param renderer_base $output Moteur de rendu.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $matching = $this->matching();
        $total = count($matching);
        $lastpage = $total ? intdiv($total - 1, $this->perpage) : 0;
        $page = min($this->page, $lastpage);
        $shown = array_slice($matching, $page * $this->perpage, $this->perpage);

        $data = new stdClass();
        $data->hasfilters = $this->placeholder !== null || $this->selects;
        if ($data->hasfilters) {
            $selects = [];
            foreach ($this->selects as $name => $select) {
                $selects[$this->prefix . $name] = $select + ['selected' => $this->filters[$name]];
            }
            $filters = new list_filters(
                $this->url(),
                array_keys($selects),
                $this->search,
                (string) $this->placeholder,
                $selects,
                $this->prefix
            );
            $data->filters = $filters->export_for_template($output);
            $data->filters->nosearch = $this->placeholder === null;
        }
        $data->caption = $this->caption;
        $data->class = $this->class;
        $data->headers = $this->headers();
        $data->rows = [];
        foreach ($shown as $item) {
            $data->rows[] = ['cells' => $this->row($this->cells ? ($this->cells)($item) : (array) $item)];
        }
        $data->footer = [];
        foreach ($this->footer as $cells) {
            $data->footer[] = ['cells' => $this->row($cells)];
        }
        $data->hasrows = (bool) $data->rows;
        $data->hasfooter = (bool) $data->footer;
        $data->empty = $this->items ? get_string('listnomatch', 'mod_ose') : $this->empty;
        $data->count = $total ? get_string('listcount', 'mod_ose', $total) : '';
        $data->pagingbar = $total > $this->perpage
            ? $output->paging_bar($total, $page, $this->perpage, $this->url(), $this->prefix . 'page') : '';
        return $data;
    }

    /**
     * En-têtes : lien de tri sur les colonnes triables, sens du tri dit en clair.
     *
     * @return array
     */
    private function headers(): array {
        $headers = [];
        $url = $this->filtered_url();
        foreach ($this->columns as $key => $column) {
            $header = ['label' => $column['label'], 'class' => $column['class'], 'sortable' => $column['sortable']];
            if ($column['sortable']) {
                $current = $this->sort === $key;
                $next = $current && $this->dir === 'ASC' ? 'DESC' : 'ASC';
                $header['url'] = (new moodle_url($url, [$this->prefix . 'tsort' => $key, $this->prefix . 'tdir' => $next]))
                    ->out(false);
                $header['current'] = $current;
                $header['ascending'] = $current && $this->dir === 'ASC';
                $header['ariasort'] = $current ? ($this->dir === 'ASC' ? 'ascending' : 'descending') : '';
                $header['sortlabel'] = $current ? get_string($this->dir === 'ASC' ? 'sortasc' : 'sortdesc', 'mod_ose') : '';
            }
            $headers[] = $header;
        }
        return $headers;
    }

    /**
     * Cellules d'une ligne, dans l'ordre des colonnes.
     *
     * @param array $cells colonne => HTML ou ['html', 'class'].
     * @return array
     */
    private function row(array $cells): array {
        $row = [];
        foreach ($this->columns as $key => $column) {
            $cell = $cells[$key] ?? '';
            $cell = is_array($cell) ? $cell + ['html' => '', 'class' => ''] : ['html' => (string) $cell, 'class' => ''];
            $cell['class'] = trim($column['class'] . ' ' . $cell['class']);
            $row[] = $cell;
        }
        return $row;
    }

    /**
     * URL de la page avec les filtres courants, sans tri ni page.
     *
     * @return moodle_url
     */
    private function filtered_url(): moodle_url {
        $url = new moodle_url($this->baseurl);
        // Une autre liste de la même page garde sa recherche, son tri et sa page quand on agit sur
        // celle-ci : ses paramètres, préfixés autrement, sont recopiés tels quels.
        foreach (array_keys($_GET) as $name) {
            if (
                is_string($name) && preg_match('/^([a-z0-9_]*)(search|tsort|tdir|page)$/', $name, $match)
                && $match[1] !== $this->prefix && $url->get_param($name) === null
            ) {
                $url->param($name, optional_param($name, '', PARAM_TEXT));
            }
        }
        if ($this->search !== '') {
            $url->param($this->prefix . 'search', $this->search);
        }
        foreach ($this->filters as $name => $value) {
            if ($value !== '') {
                $url->param($this->prefix . $name, $value);
            }
        }
        return $url;
    }

    /**
     * Texte ramené à une forme sans casse ni accents, pour la recherche et le tri.
     *
     * @param string $text Texte.
     * @return string
     */
    private static function normalise(string $text): string {
        return \core_text::strtolower(\core_text::specialtoascii(trim($text)));
    }

    /**
     * Comparaison de deux valeurs de tri : nombres entre eux, textes sans casse ni accents et
     * dans l'ordre naturel (« ligne 2 » avant « ligne 10 »).
     *
     * @param mixed $a Première valeur.
     * @param mixed $b Seconde valeur.
     * @return int
     */
    private static function compare($a, $b): int {
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return $a <=> $b;
        }
        return strnatcmp(self::normalise((string) $a), self::normalise((string) $b));
    }
}
