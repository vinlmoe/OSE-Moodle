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

use mod_ose\local\agent_manager;
use mod_ose\local\import\importer;
use mod_ose\local\import\preview;
use mod_ose\local\import\sle_importer;
use mod_ose\local\import\table_reader;
use mod_ose\output\import_changes;

/**
 * Tests du parcours d'import commun, de la liste des enseignants et du SLE.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\import\preview
 * @covers    \mod_ose\local\import\importer
 * @covers    \mod_ose\local\import\teacher_importer
 * @covers    \mod_ose\local\import\sle_importer
 * @covers    \mod_ose\local\import\table_reader
 * @covers    \mod_ose\output\import_changes
 * @covers    \mod_ose\form\import_upload_form
 * @covers    \mod_ose\form\config_import_form
 */
final class import_test extends \advanced_testcase {
    /** @var string SLE de test, colonnes dans l'ordre attendu. */
    private const SLE = "Identifiant;Nom;Prénom;Campus;Corps;ETPT;Nature du temps de travail;"
        . "Date de début de temps partiel;Date de fin de temps partiel;Date de début des maladies;"
        . "Date de fin des maladies;Équivalent effectif\n"
        . "A001;HEBRARD;Elodie;Nord;MC;0,8;Temps partiel;01/09/2025;31/08/2026;;;0,8\n"
        . "A002;VASSEUR;Joséphine;Sud;PR;1;Temps plein;;;02/03/2026;20/03/2026;1\n"
        . "A003;MARCHANT;Paul;Nord;MC;1;Temps plein;;;;;1\n"
        . "A009;Lenoir;Agathe;Sud;MC;1;Temps plein;;;;;1\n";

    /** @var string Le même SLE : colonnes dans le désordre, intitulés sans accents ni casse, lignes vides. */
    private const SLE_SHUFFLED = "PRENOM;date de fin des maladies;NOM;etpt;Identifiant;Colonne en trop;"
        . "NATURE DU TEMPS DE TRAVAIL;Date de debut des maladies;campus;Date de début de temps partiel;"
        . "Equivalent effectif;Corps;Date de fin de temps partiel\n"
        . "\n"
        . "Elodie;;HEBRARD;0,8;A001;x;Temps partiel;;Nord;01/09/2025;0,8;MC;31/08/2026\n"
        . ";;;;;;;;;;;;\n"
        . "Joséphine;20/03/2026;VASSEUR;1;A002;;Temps plein;02/03/2026;Sud;;1;PR;\n"
        . "\n"
        . "Paul;;MARCHANT;1;A003;;Temps plein;;Nord;;1;MC;\n"
        . "Agathe;;Lenoir;1;A009;y;Temps plein;;Sud;;1;MC;\n";

    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /** @var \stdClass[] Agents, par repère. */
    private $agents = [];

    /**
     * Prépare une campagne et quatre agents (personnes fictives).
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->campaign = $this->generator->create_campaign($ose);
        $people = [
            'hebrard' => ['Hébrard', 'Élodie', 'A001'],
            'vasseur' => ['Vasseur', 'Joséphine', ''],
            'marchand' => ['Marchand', 'Paul', ''],
            'absent' => ['Tessier', 'Bruno', 'A777'],
        ];
        foreach ($people as $key => [$lastname, $firstname, $hrid]) {
            $this->agents[$key] = $this->generator->create_agent($this->campaign, ['lastname' => $lastname,
                'firstname' => $firstname, 'hrid' => $hrid]);
        }
    }

    /**
     * Dépose un contenu et rend l'import et ses lignes analysées.
     *
     * @param string $type Type d'import.
     * @param string $text Contenu du fichier.
     * @return array [import, importeur, lignes]
     */
    private function upload(string $type, string $text): array {
        $importer = importer::create($type);
        $record = preview::start($this->campaign, $importer, $type . '.csv', table_reader::read_text($text));
        return [$record, $importer, preview::lines($record, $importer, $this->campaign)];
    }

    /**
     * Ce que l'aperçu annonce, sans les numéros de ligne du fichier.
     *
     * @param array $lines Lignes analysées.
     * @return array
     */
    private function digest(array $lines): array {
        return array_map(static function (array $line): array {
            return [$line['label'], $line['action'], $line['targetid'], $line['data'], array_keys($line['proposals'] ?? [])];
        }, $lines);
    }

    /**
     * Lecture d'un tableau : séparateur, BOM, lignes vides, dates et nombres.
     */
    public function test_table_reader(): void {
        $table = table_reader::read_text("\xEF\xBB\xBFNom,Prénom\r\n\r\nHébrard,Élodie\r\n,\r\n\"Le Goff, Moreau\",Anne\r\n");
        $this->assertSame(['Nom', 'Prénom'], $table['headers']);
        $this->assertSame([['Hébrard', 'Élodie'], ['Le Goff, Moreau', 'Anne']], array_column($table['rows'], 'cells'));
        $this->assertSame([3, 5], array_column($table['rows'], 'line'));
        $this->assertSame(['Nom', 'Prénom'], table_reader::read_text("Nom\tPrénom\nA\tB")['headers']);

        $this->assertSame('date de debut des maladies', table_reader::normalise_header('  Date de début des maladies : '));
        $this->assertSame(make_timestamp(2026, 3, 2), table_reader::parse_date('02/03/2026'));
        $this->assertSame(make_timestamp(2026, 3, 2), table_reader::parse_date('2026-03-02'));
        $this->assertSame(0, table_reader::parse_date(' '));
        $this->assertNull(table_reader::parse_date('31/02/2026'));
        $this->assertSame(0.8, table_reader::parse_number('0,8'));
        $this->assertNull(table_reader::parse_number('beaucoup'));

        $this->expectException(\moodle_exception::class);
        table_reader::read_text("\n\n");
    }

    /**
     * Fichier xlsx : lu comme le csv.
     */
    public function test_table_reader_xlsx(): void {
        global $CFG;
        require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([['Nom', 'Prénom', 'ETPT'], [null, null, null], ['Hébrard', 'Élodie', 0.8]]);
        $path = make_request_directory() . '/sle.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($path);

        $table = table_reader::read_file($path, 'sle.xlsx');
        $this->assertSame(['Nom', 'Prénom', 'ETPT'], $table['headers']);
        $this->assertCount(1, $table['rows']);
        $this->assertSame(['Hébrard', 'Élodie'], array_slice($table['rows'][0]['cells'], 0, 2));
        $this->assertEquals(0.8, table_reader::parse_number($table['rows'][0]['cells'][2]));
    }

    /**
     * Import du SLE : quotité, temps partiel, maladie ; l'écran de rapprochement liste les écarts.
     */
    public function test_sle_import_and_reconciliation(): void {
        global $DB;

        [$record, $importer, $lines] = $this->upload('sle', self::SLE);
        $this->assertSame([], preview::missing_required($importer, $record));
        $this->assertEquals(
            ['create' => 0, 'update' => 2, 'unchanged' => 0, 'error' => 0, 'unmatched' => 2],
            preview::summary($lines)
        );
        // Rien n'est écrit avant la confirmation.
        $this->assertEquals(100, $DB->get_field('ose_agent', 'quota', ['id' => $this->agents['hebrard']->id]));

        $report = preview::confirm($record, $importer, $this->campaign);

        $hebrard = $DB->get_record('ose_agent', ['id' => $this->agents['hebrard']->id]);
        $this->assertEquals(80, $hebrard->quota);
        $this->assertEquals(1, $hebrard->parttime);
        $this->assertEquals(0, $hebrard->onleave);
        $this->assertSame('MC', $hebrard->corps);
        // Reconnue par ses nom et prénom : elle reçoit son identifiant RH.
        $vasseur = $DB->get_record('ose_agent', ['id' => $this->agents['vasseur']->id]);
        $this->assertSame('A002', $vasseur->hrid);
        $this->assertEquals(0, $vasseur->parttime);
        $this->assertEquals(1, $vasseur->onleave);
        $this->assertEquals(make_timestamp(2026, 3, 2), $vasseur->leavestart);
        $this->assertEquals(make_timestamp(2026, 3, 20), $vasseur->leaveend);

        // Écarts : deux lignes du SLE sans agent, deux agents absents du SLE.
        $this->assertSame(['MARCHANT Paul', 'Lenoir Agathe'], array_column($report['unmatched'], 'label'));
        $this->assertEqualsCanonicalizing(
            [(int) $this->agents['marchand']->id, (int) $this->agents['absent']->id],
            $report['missing']
        );
        // Proposition par distance d'édition pour la faute de frappe, aucune pour l'inconnue.
        $this->assertSame([(int) $this->agents['marchand']->id], array_map('intval', array_keys($lines[2]['proposals'])));
        $this->assertSame([], $lines[3]['proposals']);

        // Le gestionnaire rattache la ligne : l'agent est mis à jour et l'écart disparaît.
        $done = preview::last_done($this->campaign->id, 'sle');
        sle_importer::attach($this->campaign, $done, $report['unmatched'][0]['line'], $this->agents['marchand']->id);
        $this->assertSame('A003', $DB->get_field('ose_agent', 'hrid', ['id' => $this->agents['marchand']->id]));
        $after = json_decode(preview::last_done($this->campaign->id, 'sle')->report, true);
        $this->assertSame(['Lenoir Agathe'], array_column($after['unmatched'], 'label'));
        $this->assertEquals([(int) $this->agents['absent']->id], array_values($after['missing']));
    }

    /**
     * Un congé saisi à la main n'est pas effacé par un SLE qui ne mentionne aucun arrêt.
     */
    public function test_sle_keeps_manual_leave(): void {
        global $DB;

        $start = make_timestamp(2026, 1, 5);
        $DB->update_record('ose_agent', (object) ['id' => $this->agents['hebrard']->id, 'onleave' => 1, 'leavestart' => $start,
            'leaveend' => $start + WEEKSECS]);

        [$record, $importer] = $this->upload('sle', self::SLE);
        preview::confirm($record, $importer, $this->campaign);

        $hebrard = $DB->get_record('ose_agent', ['id' => $this->agents['hebrard']->id]);
        $this->assertEquals(80, $hebrard->quota);
        $this->assertEquals(1, $hebrard->onleave);
        $this->assertEquals($start, $hebrard->leavestart);
    }

    /**
     * Colonnes dans le désordre, intitulés sans accents, lignes vides : le SLE est lu de la même façon.
     */
    public function test_sle_shuffled_columns(): void {
        [, , $expected] = $this->upload('sle', self::SLE);
        [$record, $importer, $lines] = $this->upload('sle', self::SLE_SHUFFLED);

        $this->assertSame([], preview::missing_required($importer, $record));
        $this->assertSame($this->digest($expected), $this->digest($lines));
        $this->assertSame([3, 5, 7, 8], array_column($lines, 'line'));
    }

    /**
     * Lignes fautives : signalées une à une, jamais importées.
     */
    public function test_sle_line_errors(): void {
        global $DB;

        $text = "Identifiant;Nom;Prénom;ETPT;Date de début des maladies\n"
            . ";HEBRARD;Elodie;1;\n"
            . "A001;HEBRARD;Elodie;1,8;\n"
            . "A002;VASSEUR;Joséphine;1;32/13/2026\n"
            . "A003;MARCHAND;Paul;1;\n"
            . "A003;MARCHAND;Paul;0,5;\n";
        [$record, $importer, $lines] = $this->upload('sle', $text);

        $this->assertSame(['error', 'error', 'error', 'update', 'error'], array_column($lines, 'action'));
        $this->assertStringContainsString('1,8', implode(' ', $lines[1]['messages']));
        $this->assertStringContainsString('32/13/2026', implode(' ', $lines[2]['messages']));
        $this->assertSame(get_string('import:error:duplicateline', 'mod_ose', 5), $lines[4]['messages'][0]);

        preview::confirm($record, $importer, $this->campaign);
        $this->assertEquals(100, $DB->get_field('ose_agent', 'quota', ['id' => $this->agents['hebrard']->id]));
        $this->assertSame('A003', $DB->get_field('ose_agent', 'hrid', ['id' => $this->agents['marchand']->id]));
    }

    /**
     * Intitulés non reconnus : la correspondance est demandée, puis mémorisée pour l'import suivant.
     */
    public function test_mapping_is_memorised(): void {
        $text = "Code agent;Patronyme;Petit nom;Taux\nA001;HEBRARD;Elodie;0,5\n";
        [$record, $importer] = $this->upload('sle', $text);
        $this->assertEqualsCanonicalizing(['hrid', 'lastname', 'firstname'], preview::missing_required($importer, $record));

        // Une colonne ne sert qu'une fois, et un rang hors du fichier est écarté.
        $record = preview::set_mapping($record, $importer, ['hrid' => 0, 'lastname' => 1, 'firstname' => 2, 'etpt' => 3,
            'effective' => 3, 'corps' => 12]);
        $this->assertSame(['hrid' => 0, 'lastname' => 1, 'firstname' => 2, 'etpt' => 3], json_decode($record->mapping, true));
        $this->assertSame([], preview::missing_required($importer, $record));
        preview::confirm($record, $importer, $this->campaign);

        [$again, , $lines] = $this->upload('sle', "Taux;Petit nom;Code agent;Patronyme\n1;Elodie;A001;HEBRARD\n");
        $this->assertSame([], preview::missing_required($importer, $again));
        $this->assertSame('update', $lines[0]['action']);
        $this->assertEquals(100, $lines[0]['data']['quota']);
    }

    /**
     * Un import ne s'applique qu'une fois, même si le formulaire est envoyé deux fois.
     */
    public function test_double_confirm_is_refused(): void {
        [$record, $importer] = $this->upload('sle', self::SLE);
        preview::confirm($record, $importer, $this->campaign);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:importalreadydone', 'mod_ose'));
        preview::confirm($record, $importer, $this->campaign);
    }

    /**
     * Liste des enseignants : créations, modifications, lignes inchangées, compte relié par le courriel.
     */
    public function test_teacher_list_import(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user(['email' => 'agathe.lenoir@example.com']);
        $dept = $this->generator->create_dept($this->campaign, ['name' => 'Alpha']);
        $text = "Nom;Prénom;Courriel;Statut;Département;Identifiant RH\n"
            . "Lenoir;Agathe;agathe.lenoir@example.com;PRAG;alpha;A009\n"
            . "HEBRARD;Elodie;;EC;Inconnu;A001\n"
            . "Tessier;Bruno;;EC;;A777\n"
            . ";Sans nom;;;;\n";
        [$record, $importer, $lines] = $this->upload('teachers', $text);

        $this->assertSame(['create', 'update', 'unchanged', 'error'], array_column($lines, 'action'));
        $this->assertStringContainsString('Inconnu', implode(' ', $lines[1]['messages']));

        $report = preview::confirm($record, $importer, $this->campaign);
        $this->assertSame(1, $report['summary']['create']);

        $created = $DB->get_record('ose_agent', ['campaignid' => $this->campaign->id, 'hrid' => 'A009'], '*', MUST_EXIST);
        $this->assertEquals($user->id, $created->userid);
        $this->assertEquals($dept->id, $created->deptid);
        $this->assertSame('PRAG', $created->status);
        // L'agent existant garde son nom tel qu'il a été saisi et reste sans département.
        $hebrard = $DB->get_record('ose_agent', ['id' => $this->agents['hebrard']->id]);
        $this->assertNull($hebrard->deptid);
        $this->assertSame(5, $DB->count_records('ose_agent', ['campaignid' => $this->campaign->id]));
        $this->assertTrue($DB->record_exists('ose_log', ['campaignid' => $this->campaign->id, 'action' => 'import_completed']));
    }

    /**
     * L'aperçu dit ce qui sera écrasé : valeur actuelle puis valeur importée, et la valeur seule
     * pour une création.
     */
    public function test_preview_shows_old_and_new_values(): void {
        global $PAGE;

        $text = "Nom;Prénom;Statut;Identifiant RH\n"
            . "HEBRARD;Elodie;PRAG;A001\n"
            . "Lenoir;Agathe;EC;A009\n";
        [, , $lines] = $this->upload('teachers', $text);
        $this->assertSame(['update', 'create'], array_column($lines, 'action'));
        $output = $PAGE->get_renderer('core');
        $cm = get_coursemodule_from_instance('ose', $this->campaign->oseid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $agent = agent_manager::for_reader($context, $this->agents['hebrard'], get_admin()->id);

        $update = (new import_changes($lines[0]['data'], $agent, []))->export_for_template($output);
        $old = $this->agents['hebrard']->status === '' ? get_string('configvalueabsent', 'mod_ose')
            : $this->agents['hebrard']->status;
        $this->assertContains(get_string('importchangeupdate', 'mod_ose', (object) ['field' => get_string('agentstatus', 'mod_ose'),
            'old' => $old, 'new' => 'PRAG']), array_column($update->items, 'text'));
        $create = (new import_changes($lines[1]['data'], null, []))->export_for_template($output);
        $this->assertContains(get_string('importchangeset', 'mod_ose', (object) ['field' => get_string('agentstatus', 'mod_ose'),
            'new' => 'EC']), array_column($create->items, 'text'));
    }

    /**
     * Un fichier illisible ou un JSON invalide est signalé sous son champ, le formulaire restant
     * à l'écran, au lieu d'une page d'erreur.
     */
    public function test_unreadable_file_is_reported_on_the_form(): void {
        global $USER;

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/',
            'filename' => 'agents.xlsx'], 'pas un classeur');
        $form = new \mod_ose\form\import_upload_form(new \moodle_url('/mod/ose/agents_import.php'));
        $errors = $form->validation(['importfile' => $draftid, 'pasted' => ''], []);
        $this->assertSame(get_string('error:importunreadable', 'mod_ose', 'agents.xlsx'), $errors['importfile']);

        $form = new \mod_ose\form\config_import_form(new \moodle_url('/mod/ose/parameters_versions.php'));
        $this->assertArrayHasKey('pasted', $form->validation(['importfile' => 0, 'pasted' => '{"autre": 1}'], []));
        $this->assertArrayHasKey('pasted', $form->validation(['importfile' => 0, 'pasted' => 'pas du JSON'], []));
    }

    /**
     * Quand la campagne a une liste des statuts, l'import la suit comme la fiche : une valeur
     * inconnue refuse la ligne, une variante de casse est ramenée à la valeur de la liste.
     */
    public function test_teacher_import_checks_status_list(): void {
        $content = $this->generator->config_fixture();
        $content['lists'][] = ['id' => 'statuts_agent', 'label' => 'Statuts', 'values' => ['EC', 'PRAG'], 'realised' => []];
        $this->generator->create_config($this->campaign, $content);
        $text = "Nom;Prénom;Statut\n"
            . "Lenoir;Agathe;prag\n"
            . "Morel;Basile;Maître\n";
        [, , $lines] = $this->upload('teachers', $text);

        $this->assertSame(['create', 'error'], array_column($lines, 'action'));
        $this->assertSame('PRAG', $lines[0]['data']['status']);
        $this->assertStringContainsString('Maître', implode(' ', $lines[1]['messages']));
    }
}
