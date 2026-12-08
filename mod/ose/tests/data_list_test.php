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

namespace mod_ose;

use mod_ose\output\data_list;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/ose/locallib.php');

/**
 * Listes des écrans : recherche sans casse ni accents, listes déroulantes, tri des nombres et
 * des textes, pagination, préfixe de deux listes sur une page, URL de retour, rendu.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\output\data_list
 * @covers    \mod_ose\output\list_filters
 */
final class data_list_test extends \advanced_testcase {
    /**
     * Remet les paramètres de la requête à zéro.
     */
    protected function tearDown(): void {
        $_GET = [];
        parent::tearDown();
    }

    /**
     * Liste de cinq agents fictifs.
     *
     * @param array $params Paramètres de la requête.
     * @param array $options Options de la liste.
     * @return data_list
     */
    private function list(array $params = [], array $options = []): data_list {
        $_GET = $params;
        $list = new data_list(new \moodle_url('/mod/ose/claims.php', ['id' => 3]), [
            'name' => 'Nom',
            'hours' => 'Heures',
            'actions' => ['label' => 'Actions', 'sortable' => false],
        ], $options + [
            'sort' => 'name',
            'selects' => ['state' => ['label' => 'État', 'options' => ['' => 'Tous', 'open' => 'Ouvert', 'closed' => 'Clos']]],
        ]);
        foreach (
            [['Émile Durand', 10, 'open'], ['eloise martin', 2.5, 'closed'], ['Zoé Petit', 100, 'open'],
                ['ligne 10', 7, 'open'], ['ligne 2', 7, 'closed']] as [$name, $hours, $state]
        ) {
            $list->add(
                (object) ['name' => $name, 'hours' => $hours],
                ['name' => $name, 'hours' => $hours],
                $name,
                ['state' => $state]
            );
        }
        return $list->cells(static function ($item): array {
            return ['name' => s($item->name), 'hours' => (string) $item->hours, 'actions' => '–'];
        });
    }

    /**
     * Noms retenus, dans l'ordre.
     *
     * @param data_list $list Liste.
     * @return string[]
     */
    private function names(data_list $list): array {
        return array_column($list->matching(), 'name');
    }

    /**
     * Tri par défaut, tri inversé, tri numérique et ordre naturel des textes ; colonne inconnue
     * ou non triable ramenée au tri par défaut.
     */
    public function test_sort(): void {
        $this->resetAfterTest();
        $this->assertSame(['eloise martin', 'Émile Durand', 'ligne 2', 'ligne 10', 'Zoé Petit'], $this->names($this->list()));
        $this->assertSame(
            ['Zoé Petit', 'ligne 10', 'ligne 2', 'Émile Durand', 'eloise martin'],
            $this->names($this->list(['tsort' => 'name', 'tdir' => 'DESC']))
        );
        // Les ex æquo gardent leur ordre d'arrivée.
        $this->assertSame(
            ['eloise martin', 'ligne 10', 'ligne 2', 'Émile Durand', 'Zoé Petit'],
            $this->names($this->list(['tsort' => 'hours']))
        );
        $this->assertSame($this->names($this->list()), $this->names($this->list(['tsort' => 'actions'])));
        $this->assertSame($this->names($this->list()), $this->names($this->list(['tsort' => 'nope'])));
    }

    /**
     * Recherche sans casse ni accents, liste déroulante, valeur inconnue ignorée.
     */
    public function test_filters(): void {
        $this->resetAfterTest();
        $this->assertSame(['Émile Durand'], $this->names($this->list(['search' => 'EMI'])));
        $this->assertSame(['eloise martin'], $this->names($this->list(['search' => 'ÉLOÏSE'])));
        $this->assertSame(['eloise martin', 'ligne 2'], $this->names($this->list(['state' => 'closed'])));
        $this->assertSame(['ligne 2'], $this->names($this->list(['state' => 'closed', 'search' => 'ligne'])));
        $list = $this->list(['state' => '<script>']);
        $this->assertSame('', $list->filter('state'));
        $this->assertCount(5, $list->matching());
    }

    /**
     * Pagination : page demandée, page au-delà de la dernière ramenée à la dernière, barre
     * affichée seulement s'il y a plus d'une page.
     */
    public function test_paging(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/mod/ose/claims.php', ['id' => 3]);
        $output = $PAGE->get_renderer('core');
        $data = $this->list(['page' => 1], ['perpage' => 2])->export_for_template($output);
        $this->assertSame(['ligne 2', 'ligne 10'], array_map(static function ($row) {
            return $row['cells'][0]['html'];
        }, $data->rows));
        $this->assertStringContainsString('page=2', $data->pagingbar);
        $data = $this->list(['page' => 9], ['perpage' => 2])->export_for_template($output);
        $this->assertSame('Zoé Petit', $data->rows[0]['cells'][0]['html']);
        $data = $this->list()->export_for_template($output);
        $this->assertSame('', $data->pagingbar);
        $this->assertSame(get_string('listcount', 'mod_ose', 5), $data->count);
    }

    /**
     * L'URL de retour garde filtres, tri et page ; le préfixe sépare deux listes d'une page.
     */
    public function test_returnurl_and_prefix(): void {
        $this->resetAfterTest();
        $url = new \moodle_url($this->list(['search' => 'li', 'state' => 'open', 'tsort' => 'hours', 'tdir' => 'DESC',
            'page' => 1], ['perpage' => 1])->returnurl());
        $this->assertSame(['id' => '3', 'search' => 'li', 'state' => 'open', 'tsort' => 'hours', 'tdir' => 'DESC',
            'page' => '1'], $url->params());

        $list = $this->list(
            ['search' => 'zoé', 'tsort' => 'hours', 'hsearch' => 'ligne', 'hstate' => 'closed'],
            ['prefix' => 'h']
        );
        $this->assertSame(['ligne 2'], $this->names($list));
        $this->assertSame('closed', $list->filter('state'));
        // La recherche et le tri de l'autre liste de la page sont conservés.
        $params = (new \moodle_url($list->returnurl()))->params();
        $this->assertSame('zoé', $params['search']);
        $this->assertSame('hours', $params['tsort']);
        $this->assertSame('ligne', $params['hsearch']);
    }

    /**
     * Rendu : en-têtes triables avec le sens dit en clair, colonne non triable sans lien, message
     * d'une liste vide et d'une liste que les filtres vident, champs cachés du formulaire.
     */
    public function test_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/mod/ose/claims.php', ['id' => 3]);
        $output = $PAGE->get_renderer('core');
        $html = $this->list(['tsort' => 'name', 'tdir' => 'DESC'])->out($output);
        $this->assertStringContainsString('aria-sort="descending"', $html);
        $this->assertStringContainsString(get_string('sortdesc', 'mod_ose'), $html);
        $this->assertStringContainsString('tsort=name&amp;tdir=ASC', $html);
        $this->assertStringNotContainsString('tsort=actions', $html);
        $this->assertStringContainsString('<input type="hidden" name="id" value="3">', $html);
        $this->assertStringContainsString('name="search"', $html);

        $html = $this->list(['search' => 'personne'])->out($output);
        $this->assertStringContainsString(get_string('listnomatch', 'mod_ose'), $html);

        $_GET = [];
        $empty = new data_list(
            new \moodle_url('/mod/ose/claims.php', ['id' => 3]),
            ['name' => 'Nom'],
            ['search' => null, 'empty' => 'Rien']
        );
        $html = $empty->out($output);
        $this->assertStringContainsString('Rien', $html);
        $this->assertStringNotContainsString('<form', $html);
    }
}
