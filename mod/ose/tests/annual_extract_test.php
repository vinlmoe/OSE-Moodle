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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/ose/lib.php');

use mod_ose\local\campaign_manager;
use mod_ose\local\output\annual_extract;
use mod_ose\local\output\cneca;
use mod_ose\local\output\cneca_svg;
use mod_ose\local\output\export_manager;
use mod_ose\local\output\individual;
use mod_ose\local\output\individual_view;
use mod_ose\local\output\svg_chart;

/**
 * Extrait annuel HTML : fichier autonome (aucune ressource extérieure), logo de
 * l'établissement intégré en en-tête, mêmes chiffres que l'OSE individuel, tableau CNECA conforme en image
 * filigranée avec une seule édition par version des chiffres, archive des enseignants-chercheurs.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\output\annual_extract
 * @covers    \mod_ose\local\output\cneca_svg
 * @covers    \mod_ose\local\output\svg_chart
 * @covers    \mod_ose\local\output\export_manager
 */
final class annual_extract_test extends \advanced_testcase {
    /** @var \mod_ose_generator Générateur. */
    private $generator;

    /** @var \stdClass Campagne. */
    private $campaign;

    /**
     * Campagne au préréglage 2025-2026, validée.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('preset:2025-2026'));
        $DB->set_field('ose_campaign', 'state', campaign_manager::STATE_VALIDEE, ['id' => $this->campaign->id]);
        $this->campaign = $DB->get_record('ose_campaign', ['id' => $this->campaign->id]);
    }

    /**
     * Agent validé : cours, encadrement et visite.
     *
     * @param array $record Champs de l'agent.
     * @return \stdClass
     */
    private function agent(array $record = []): \stdClass {
        $agent = $this->generator->create_agent($this->campaign, $record + ['lastname' => 'Martin', 'firstname' => 'Anne']);
        foreach (['CM' => 'Licence Pro', 'TD' => 'Master RAPC', 'TP' => 'Cursus vétérinaire'] as $type => $cursus) {
            $this->generator->create_validated_line($this->campaign, $agent, 'enseignement', ['cursus' => $cursus,
                'module' => 'M-' . $type, 'intitule' => 'Cours ' . $type, 'date' => '2025-10-01', 'heures' => '20',
                'type_heure' => $type, 'contexte' => "Heures de l'établissement ou d'une formation co-accréditée",
                'heures_deplacement' => '0', 'realise' => 'Oui', 'previsionnel' => '', 'commentaire' => ''], 'ssp');
        }
        $this->generator->create_validated_line($this->campaign, $agent, 'encadrement', [
            'type_encadrement' => "Directeur de thèse ou 1er assesseur de thèse d'exercice vétérinaire",
            'etudiant' => 'Étudiant fictif', 'titre' => 'Titre <script>alert(1)</script>', 'date' => '2025-11-01',
            'nombre' => '1', 'realise' => 'Oui', 'previsionnel' => '', 'commentaire' => ''], 'ssp');
        $this->generator->validate_agent($this->campaign, $agent);
        return $agent;
    }

    /**
     * Dépose un logo dans une zone de réglage du site.
     *
     * @param string $area Zone.
     * @param string $filename Nom.
     * @param string $content Contenu.
     */
    private static function logo(string $area, string $filename, string $content): void {
        get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id, 'component' => 'mod_ose',
            'filearea' => $area, 'itemid' => 0, 'filepath' => '/', 'filename' => $filename], $content);
    }

    /**
     * L'extrait est un document complet et autonome : aucune ressource appelée hors du fichier,
     * chiffres identiques à ceux de l'OSE individuel, contenu déclaré échappé.
     */
    public function test_self_contained_and_faithful(): void {
        $agent = $this->agent();
        $view = individual_view::build($this->campaign, $agent);
        $html = annual_extract::render($this->campaign, $agent, $view);

        $this->assertStringStartsWith('<!DOCTYPE html>', ltrim($html));
        $this->assertStringContainsString('Anne Martin', $html);
        $this->assertStringContainsString('<svg class="chart"', $html);
        // Ni feuille de style, ni script, ni image chargés d'ailleurs.
        $this->assertDoesNotMatchRegularExpression('~<(link|script)[^>]+(href|src)=~i', $html);
        $this->assertDoesNotMatchRegularExpression('~<img[^>]+src="(?!data:)~i', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)', $html);

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        foreach (individual_view::figures($view) as $key => $value) {
            if (strpos($key, 'bar:') === 0) {
                continue;
            }
            $nodes = $xpath->query('//*[@data-figure="' . $key . '"]');
            $this->assertSame(1, $nodes->length, $key);
            $this->assertStringContainsString($value, $nodes->item(0)->textContent, $key);
        }
        $this->assertSame(
            'OSE-extract-' . $this->campaign->label . '-Martin_Anne.html',
            annual_extract::filename($this->campaign, $agent)
        );
    }

    /**
     * Logo : celui de l'extrait d'abord (SVG admis), sinon celui des PDF, intégré en data URI ;
     * un fichier qui n'est pas une image est ignoré.
     */
    public function test_logo(): void {
        $this->assertNull(annual_extract::logo());
        self::logo('pdflogo', 'logo.txt', 'pas une image');
        $this->assertNull(annual_extract::logo());

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        self::logo('pdflogo', 'logo.png', $png);
        $this->assertSame('data:image/png;base64,' . base64_encode($png), annual_extract::logo());

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>';
        self::logo(annual_extract::LOGO_AREA, 'logo.svg', $svg);
        $this->assertSame('data:image/svg+xml;base64,' . base64_encode($svg), annual_extract::logo());

        set_config('institution', 'École fictive', 'mod_ose');
        $agent = $this->agent();
        $html = annual_extract::render($this->campaign, $agent);
        $this->assertStringContainsString('<img class="logo" src="data:image/svg+xml;base64,', $html);
        $this->assertStringNotContainsString('class="filigrane"', $html, 'Le logo en filigrane est réservé au tableau CNECA.');
        $this->assertStringContainsString('alt="École fictive"', $html);
    }

    /**
     * Tableau CNECA : avant la mise à disposition, un aperçu sans édition ; après, une édition
     * conforme filigranée (texte, et logo de l'école seule s'il est réglé, jamais le logo
     * d'en-tête), créée une seule fois par version des chiffres et reprise par les extraits
     * suivants.
     */
    public function test_cneca_conform_image(): void {
        global $DB;

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        self::logo('pdflogo', 'logo.png', $png);
        $agent = $this->agent();
        $html = annual_extract::render($this->campaign, $agent, null, 2);
        $this->assertSame(0, $DB->count_records('ose_cneca_edition'), 'Aucune édition avant la mise à disposition.');
        $this->assertStringContainsString(get_string('extractcnecapreview', 'mod_ose'), $html);

        individual::publish($this->campaign, [$agent], 2);
        $context = annual_extract::context(individual_view::build($this->campaign, $agent), 2);
        $this->assertSame(1, $DB->count_records('ose_cneca_edition'));
        $this->assertTrue($context['cneca']['conform']);
        $edition = $DB->get_record('ose_cneca_edition', []);
        $this->assertStringContainsString($edition->token, $context['cneca']['code']);

        $svg = base64_decode(substr($context['cneca']['image'], strlen('data:image/svg+xml;base64,')));
        $this->assertStringContainsString(get_string('cnecawatermark', 'mod_ose'), $svg);
        // Le logo d'en-tête (qui porte le bloc « République française ») n'est jamais en filigrane.
        $this->assertSame(1, substr_count($svg, 'href="data:image/png;base64,'));
        $this->assertStringNotContainsString('opacity="' . cneca_svg::LOGO_OPACITY . '"', $svg);

        // Le logo de l'école seule, réglé à part, sert de filigrane.
        $school = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="10"/>';
        self::logo(annual_extract::WATERMARK_AREA, 'ecole.svg', $school);
        $context = annual_extract::context(individual_view::build($this->campaign, $agent), 2);
        $svg = base64_decode(substr($context['cneca']['image'], strlen('data:image/svg+xml;base64,')));
        $marked = 'opacity="' . cneca_svg::LOGO_OPACITY . '" href="data:image/svg+xml;base64,' . base64_encode($school) . '"';
        $this->assertStringContainsString($marked, $svg);
        $this->assertSame(1, substr_count($svg, 'href="data:image/png;base64,'), 'En-tête inchangé.');
        $this->assertStringContainsString($edition->token, $svg);
        $doc = new \DOMDocument();
        $this->assertTrue($doc->loadXML($svg), 'Image SVG bien formée.');

        // Un second extrait aux mêmes chiffres reprend la même édition.
        annual_extract::render($this->campaign, $agent, null, 2);
        $this->assertSame(1, $DB->count_records('ose_cneca_edition'));
        $this->assertSame((int) $edition->id, (int) annual_extract::edition(
            $this->campaign,
            $agent,
            cneca::for_agent($agent),
            0
        )->id);
    }

    /**
     * Archive : un extrait par enseignant-chercheur validé, aucun pour un autre statut ; la
     * sorte d'export « extraits » la produit et la conserve.
     */
    public function test_archive_and_export(): void {
        global $DB;

        $this->agent();
        $this->agent(['lastname' => 'Bernard', 'firstname' => 'Luc']);
        $this->agent(['lastname' => 'Petit', 'firstname' => 'Zoé', 'status' => 'PRAG']);
        $dir = make_request_directory();
        $this->assertSame(2, annual_extract::archive($this->campaign, 0, $dir . '/extraits.zip', 2));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($dir . '/extraits.zip'));
        $this->assertSame(2, $zip->numFiles);
        $this->assertStringContainsString('<!DOCTYPE html>', (string) $zip->getFromIndex(0));
        $zip->close();

        // Une archive part toujours en tâche de fond, même sous le seuil (audit D6).
        $export = export_manager::request($this->campaign, export_manager::KIND_EXTRACTS, 0, 2);
        $this->assertSame(export_manager::STATE_PENDING, $export->state);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\mod_ose\task\generate_export::class));
        $this->runAdhocTasks(\mod_ose\task\generate_export::class);
        $export = $DB->get_record('ose_export', ['id' => $export->id]);
        $this->assertSame(export_manager::STATE_DONE, $export->state);
        $this->assertSame(2, (int) $export->agents);
        $this->assertStringEndsWith('.zip', $export->filename);
        $this->assertTrue($DB->record_exists('ose_export', ['id' => $export->id, 'kind' => 'extracts']));
    }

    /**
     * Graphiques SVG : rien pour une série vide, graduations rondes, barres proportionnelles.
     */
    public function test_svg_chart(): void {
        $this->assertSame('', svg_chart::bars([['A', 0, 'c1', '0']], 'Vide'));
        $this->assertSame('', svg_chart::stacked([], 'Vide'));
        $this->assertSame([0.0, 25.0, 50.0, 75.0, 100.0], svg_chart::ticks(100, 4));
        $svg = svg_chart::bars([['Cours', 30, 'c1', '30'], ['TD', 15, 'c2', '15']], 'Barres');
        $doc = new \DOMDocument();
        $this->assertTrue($doc->loadXML($svg));
        $this->assertStringContainsString('<title>Cours : 30</title>', $svg);
        $this->assertSame('c3', svg_chart::colour(2));
        $this->assertSame('c1', svg_chart::colour(8));
    }
}
