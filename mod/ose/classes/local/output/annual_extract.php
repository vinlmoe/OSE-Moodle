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

namespace mod_ose\local\output;

use mod_ose\local\calc\decimal;
use mod_ose\local\campaign_manager;
use mod_ose\pdf\base_pdf;

/**
 * Extrait annuel HTML d'un agent : son OSE individuel de la campagne dans un seul fichier,
 * autonome et sauvegardable, à l'en-tête de l'établissement.
 *
 * Le fichier embarque tout ce qu'il affiche (logo en data URI, feuille de style, graphiques
 * SVG, petit script facultatif) : il s'ouvre sans connexion ni compte Moodle, s'archive tel
 * quel et s'imprime. Ses chiffres sont ceux de l'OSE individuel (individual_view), que la page
 * et le PDF lisent aussi. Sans JavaScript, tout reste lisible ; le script n'ajoute que les
 * boutons « Imprimer » et « Copier pour Word ».
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annual_extract {
    /** Zone de fichiers du logo propre à l'extrait (contexte système). */
    const LOGO_AREA = 'extractlogo';

    /**
     * Zone du logo de l'école seul, en filigrane du tableau CNECA : sans le bloc « République
     * française » que porte à gauche le logo officiel (contexte système).
     */
    const WATERMARK_AREA = 'watermarklogo';

    /** Taille maximale d'un logo intégré : au-delà, le fichier deviendrait lourd à archiver. */
    const LOGO_MAXBYTES = 1048576;

    /** Types d'image intégrables. */
    const LOGO_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml'];

    /** Segments de la barre « Du réalisé au paiement » et leur couleur. */
    const BAR_CLASSES = ['covered' => 'c1', 'hc' => 'c3', 'beyond' => 'neutral', 'derogpaid' => 'c2',
        'derogservice' => 'c4', 'nonverif' => 'hatch'];

    /**
     * Fichier HTML complet de l'extrait.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param \stdClass|null $view Contenu déjà construit, sinon construit ici.
     * @param int $userid Auteur de l'édition conforme du tableau CNECA si elle manque, 0 pour n'en éditer aucune.
     * @return string
     */
    public static function render(\stdClass $campaign, \stdClass $agent, ?\stdClass $view = null, int $userid = 0): string {
        global $OUTPUT;

        // L'archive d'un département ne contient les congés et les motifs d'arbitrage que si
        // celui qui la demande y a droit.
        if (!$view) {
            $context = campaign_manager::context((int) $campaign->oseid);
            $sensitive = !$userid || \mod_ose\local\agent_manager::can_view_sensitive($context, $agent, $userid);
            $view = individual_view::build($campaign, $agent, $sensitive);
        }
        return $OUTPUT->render_from_template('mod_ose/annual_extract', self::context($view, $userid));
    }

    /**
     * Nom du fichier : campagne et nom de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return string
     */
    public static function filename(\stdClass $campaign, \stdClass $agent): string {
        $name = clean_filename(get_string('extractfilename', 'mod_ose', (object) ['campaign' => $campaign->label,
            'name' => trim($agent->lastname . ' ' . $agent->firstname)]));
        return str_replace(' ', '_', $name) . '.html';
    }

    /**
     * Écrit l'archive des extraits annuels des enseignants-chercheurs (statuts du tableau
     * CNECA) dont la vérification est validée. Les agents sont traités un à un et chaque
     * extrait est écrit sur disque aussitôt : la mémoire ne dépend pas de leur nombre.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour tous.
     * @param string $path Fichier zip à écrire.
     * @param int $userid Auteur des éditions conformes qui manquent.
     * @return int Nombre d'extraits.
     */
    public static function archive(\stdClass $campaign, int $deptid, string $path, int $userid): int {
        $settings = new \mod_ose\local\prefill\settings((int) $campaign->id);
        $dir = make_request_directory();
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \moodle_exception('error:exportkind', 'mod_ose');
        }
        $count = 0;
        $names = [];
        foreach (individual::publishable((int) $campaign->id, $deptid) as $agent) {
            if (!cneca::applies($settings, $agent)) {
                continue;
            }
            $name = self::filename($campaign, $agent);
            if (isset($names[$name])) {
                $name = pathinfo($name, PATHINFO_FILENAME) . '-' . $agent->id . '.html';
            }
            $names[$name] = true;
            $file = $dir . '/' . $agent->id . '.html';
            file_put_contents($file, self::render($campaign, $agent, null, $userid));
            $zip->addFile($file, $name);
            $count++;
        }
        if (!$count) {
            // Une archive vide reste un fichier valide.
            $zip->addEmptyDir('.');
        }
        $zip->close();
        if (!file_exists($path)) {
            file_put_contents($path, "PK\x05\x06" . str_repeat("\0", 18));
        }
        return $count;
    }

    /**
     * Logo de l'établissement, prêt à intégrer : celui réglé pour l'extrait, sinon celui des PDF.
     *
     * @return string|null Data URI, nul sans logo utilisable.
     */
    public static function logo(): ?string {
        return self::image([self::LOGO_AREA, base_pdf::LOGO_AREA]);
    }

    /**
     * Logo du filigrane du tableau CNECA : celui de l'école seule, réglé à part. Sans lui, pas
     * de logo en filigrane : le logo d'en-tête porte le bloc « République française », qui n'a
     * pas sa place en filigrane.
     *
     * @return string|null Data URI, nul sans logo de filigrane.
     */
    public static function watermark(): ?string {
        return self::image([self::WATERMARK_AREA]);
    }

    /**
     * Première image utilisable des zones données, en data URI.
     *
     * @param string[] $areas Zones de fichiers du contexte système, par ordre de préférence.
     * @return string|null
     */
    private static function image(array $areas): ?string {
        $storage = get_file_storage();
        $contextid = \context_system::instance()->id;
        foreach ($areas as $area) {
            $files = $storage->get_area_files($contextid, 'mod_ose', $area, 0, 'itemid, filepath, filename', false);
            $file = reset($files);
            if (!$file || $file->get_filesize() > self::LOGO_MAXBYTES) {
                continue;
            }
            $mimetype = (string) $file->get_mimetype();
            if (!in_array($mimetype, self::LOGO_TYPES, true)) {
                continue;
            }
            return 'data:' . $mimetype . ';base64,' . base64_encode($file->get_content());
        }
        return null;
    }

    /**
     * Contexte du gabarit mod_ose/annual_extract.
     *
     * @param \stdClass $view Contenu de l'OSE individuel.
     * @param int $userid Auteur de l'édition conforme du tableau CNECA si elle manque, 0 pour n'en éditer aucune.
     * @return array
     */
    public static function context(\stdClass $view, int $userid = 0): array {
        global $CFG;

        $campaign = $view->campaign;
        $institution = trim((string) get_config('mod_ose', 'institution'));
        $identity = array_values(array_filter([
            $view->department !== '' ? get_string('extractdepartment', 'mod_ose', $view->department) : '',
            $view->status,
            $view->januaryentry ? get_string('individualjanuaryentry', 'mod_ose') : '',
        ], 'strlen'));
        $published = $view->published;
        $generated = userdate(time(), get_string('strftimedatetime', 'langconfig'));
        $fingerprint = $published ? substr((string) $published->hash, 0, 16) : '';
        $context = [
            'lang' => current_language(),
            'title' => get_string('extracttitle', 'mod_ose', (object) ['campaign' => $campaign->label, 'name' => $view->name]),
            'eyebrow' => get_string('extracteyebrow', 'mod_ose', $campaign->label),
            'name' => $view->name,
            'identity' => implode(' · ', $identity),
            'institution' => $institution,
            'logo' => self::logo(),
            'logoalt' => $institution !== '' ? $institution : get_string('extractlogoalt', 'mod_ose'),
            'published' => $published ? get_string('individualpublishedon', 'mod_ose', userdate(
                (int) $published->timepublished,
                get_string('strftimedate', 'langconfig')
            )) : '',
            'notpublished' => !$published,
            'generated' => get_string('extractgenerated', 'mod_ose', $generated),
            'fingerprint' => $published ? get_string('extractfingerprint', 'mod_ose', $fingerprint) : '',
            'mentions' => trim((string) get_config('mod_ose', 'pdfmentions')),
            'stylesheet' => file_get_contents($CFG->dirroot . '/mod/ose/extract/extract.css'),
            'script' => file_get_contents($CFG->dirroot . '/mod/ose/extract/extract.js'),
            'str' => self::strings(),
        ];
        $context['cards'] = [];
        foreach ($view->cards as $key => [$label, $value, $detail]) {
            $context['cards'][] = ['key' => $key, 'label' => $label, 'value' => $value, 'detail' => $detail];
        }
        $context += self::payment($view);
        $logo = $context['logo'];
        $watermark = self::watermark();
        $context['cneca'] = null;
        $context['cnecaprevious'] = null;
        if ($view->cneca) {
            // Une fois l'OSE mis à disposition, le tableau de l'extrait est une édition conforme,
            // avec son code de vérification : la même que le PDF si elle existe déjà.
            // Seuls l'agent et le validateur créent une édition ; les autres lecteurs reçoivent
            // l'édition existante, ou un tableau sans code.
            $author = $published && cneca::can_issue(campaign_manager::context((int) $campaign->oseid), $view->agent, $userid)
                ? $userid : 0;
            $edition = self::edition($campaign, $view->agent, $view->cneca, $author);
            $context['cneca'] = self::cneca(
                $campaign,
                $view->agent,
                $view->name,
                $view->department,
                $view->cneca,
                $edition,
                $logo,
                $watermark,
                $institution
            );
            $previous = cneca::previous($campaign, $view->agent);
            if ($previous) {
                $old = $previous['output']->agent;
                $context['cnecaprevious'] = self::cneca(
                    $previous['campaign'],
                    $old,
                    $view->name,
                    $view->department,
                    $previous,
                    self::edition($previous['campaign'], $old, $previous, 0),
                    $logo,
                    $watermark,
                    $institution
                ) + [
                    'title' => get_string('cnecaprevious', 'mod_ose', format_string($previous['campaign']->label))];
            }
        }
        $context += self::research($view);
        $context += self::breakdowns($view);
        $context += self::lines($view);
        return $context;
    }

    /**
     * Libellés fixes du gabarit.
     *
     * @return string[]
     */
    private static function strings(): array {
        $keys = ['extractprint', 'extractcopy', 'extractcopied', 'extractcopyfailed', 'extractoffline', 'extractsummary',
            'extractchartnote', 'extractnotpublished', 'extractpaid', 'extractcnecacopy', 'extractcnecajpeg',
            'extractcnecasvg', 'extractcnecashow', 'extractcnecacopied', 'extractcnecacopyfailed', 'extractcnecapreview',
            'individualtopayment',
            'individualcalculation', 'individualbreakdowns', 'individualby_nature', 'individualby_type', 'individualby_month',
            'individualby_module', 'individuallines', 'individualnotcounted', 'individualarbitrations', 'individualtheses',
            'individualtrainings', 'individualmandatory', 'individualexpertises', 'individualpublications',
            'individualhalnotdeclared', 'individualreference', 'individualyear', 'individualinhal', 'individualdoctype',
            'individualposition', 'individualrole', 'individualstudent', 'individualline', 'individualpaid',
            'individualreason', 'individualvalidatorcomment', 'individualdone', 'cneca', 'cnecaactivity', 'campaign',
            'bilaneqtd', 'bilanmodule', 'bilanhours', 'bilantitle', 'verifref', 'arbitrationtype', 'verifreason'];
        $strings = [];
        foreach ($keys as $key) {
            $strings[$key] = get_string($key, 'mod_ose');
        }
        foreach (['status', 'date', 'none', 'yes', 'no'] as $key) {
            $strings[$key] = get_string($key);
        }
        return $strings;
    }

    /**
     * Du réalisé au paiement : barre, légende et détail du calcul.
     *
     * @param \stdClass $view Contenu.
     * @return array
     */
    private static function payment(\stdClass $view): array {
        $segments = [];
        $legend = [];
        foreach ($view->bar as $key => [$label, $decimal, $value]) {
            $class = self::BAR_CLASSES[$key] ?? 'neutral';
            $segments[] = [$label, $decimal->to_float(), $class, $value];
            $legend[] = ['key' => $key, 'label' => $label, 'value' => $value, 'class' => $class,
                'paid' => in_array($key, ['hc', 'derogpaid'], true)];
        }
        $calculation = [];
        foreach ($view->calculation as $key => [$label, $value]) {
            $calculation[] = ['key' => $key, 'label' => $label, 'value' => $value];
        }
        return ['paymentchart' => svg_chart::stacked($segments, get_string('individualtopayment', 'mod_ose')),
            'paymentlegend' => $legend, 'calculation' => $calculation];
    }

    /**
     * Édition conforme du tableau CNECA dont les chiffres sont ceux du tableau : la plus récente,
     * ou une nouvelle si un auteur est donné ; une seule édition par version des chiffres.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param array $table Tableau.
     * @param int $userid Auteur d'une nouvelle édition, 0 pour n'en éditer aucune.
     * @return \stdClass|null
     */
    public static function edition(\stdClass $campaign, \stdClass $agent, array $table, int $userid): ?\stdClass {
        global $DB;

        $editions = $DB->get_records(
            'ose_cneca_edition',
            ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'hash' => cneca::hash($table)],
            'timecreated DESC, id DESC',
            '*',
            0,
            1
        );
        if ($editions) {
            return reset($editions);
        }
        return $userid ? cneca::issue($campaign, $agent, $userid) : null;
    }

    /**
     * Tableau CNECA : lignes, colonnes, sous-totaux (la ligne « Non classé » seulement si elle
     * porte des heures) et son image conforme, filigranée, au logo de l'établissement.
     *
     * @param \stdClass $campaign Campagne du tableau.
     * @param \stdClass $agent Agent de cette campagne.
     * @param string $name Nom affiché.
     * @param string $department Département.
     * @param array $table Tableau (cneca::table).
     * @param \stdClass|null $edition Édition conforme, nulle pour un aperçu.
     * @param string|null $logo Logo d'en-tête (data URI).
     * @param string|null $watermark Logo de l'école en filigrane (data URI), nul pour aucun.
     * @param string $institution Établissement.
     * @return array
     */
    private static function cneca(
        \stdClass $campaign,
        \stdClass $agent,
        string $name,
        string $department,
        array $table,
        ?\stdClass $edition,
        ?string $logo,
        ?string $watermark,
        string $institution
    ): array {
        $columns = [];
        foreach ($table['columns'] as $label) {
            $columns[] = ['label' => $label];
        }
        $rows = [];
        foreach ($table['rows'] as $row => [$label, $axis]) {
            if ($row === vocabulary::CNECA_UNCLASSIFIED && $table['cells'][$row][vocabulary::CNECA_TOTAL]->is_zero()) {
                continue;
            }
            $cells = [];
            foreach (array_keys($table['columns']) as $column) {
                $value = $table['cells'][$row][$column];
                $cells[] = ['value' => cneca::format($value), 'zero' => $value->round(1)->is_zero(),
                    'key' => $row . '|' . $column];
            }
            $rows[] = ['label' => $label, 'subtotal' => $axis === vocabulary::AXIS_SUBTOTAL, 'cells' => $cells];
        }
        $svg = cneca_svg::render($campaign, $name, $department, $table, $edition, $logo, $institution, $watermark);
        $file = pathinfo(cneca::filename($campaign, $agent), PATHINFO_FILENAME);
        return [
            'id' => 'cneca-' . (int) $campaign->id,
            'columns' => $columns,
            'rows' => $rows,
            'image' => cneca_svg::data_uri($svg),
            'imagefile' => $file,
            'imagealt' => get_string('extractcnecaalt', 'mod_ose', format_string($campaign->label)),
            'conform' => $edition !== null,
            'code' => $edition ? get_string('cnecacheckcode', 'mod_ose', (object) ['code' => $edition->token,
                'url' => cneca::check_url($edition)->out(false)]) : '',
        ];
    }

    /**
     * Recherche, formation et expertise : tuiles de synthèse, thèses et jurys, publications,
     * formations, expertises.
     *
     * @param \stdClass $view Contenu.
     * @return array
     */
    private static function research(\stdClass $view): array {
        $publications = $view->publications;
        $inhal = count(array_filter($publications['declared'], static function ($publication): bool {
            return $publication->hal !== '';
        }));
        $declared = count($publications['declared']);
        $donemandatory = count(array_filter($view->mandatory));
        $summary = [
            [get_string('individualpublications', 'mod_ose'), $declared, $declared ? get_string(
                'extracthalcount',
                'mod_ose',
                (object) ['in' => $inhal, 'out' => $declared - $inhal]
            ) : get_string('none')],
            [get_string('individualhalnotdeclared', 'mod_ose'), count($publications['hal']), ''],
            [get_string('individualtheses', 'mod_ose'), count($view->theses), ''],
            [get_string('individualtrainings', 'mod_ose'), count($view->trainings['rows']), ''],
            [get_string('individualmandatory', 'mod_ose'), $view->mandatory ? $donemandatory . '/' . count($view->mandatory)
                : '–', ''],
            [get_string('individualexpertises', 'mod_ose'), count($view->expertises['rows']), ''],
        ];
        $tiles = [];
        foreach ($summary as [$label, $value, $detail]) {
            $tiles[] = ['label' => $label, 'value' => (string) $value, 'detail' => $detail];
        }
        $theses = [];
        foreach ($view->theses as [$campaign, $role, $student, $title, $eqtd]) {
            $theses[] = ['campaign' => $campaign, 'role' => $role, 'student' => $student, 'title' => $title, 'eqtd' => $eqtd];
        }
        $declaredrows = [];
        foreach ($publications['declared'] as $publication) {
            $declaredrows[] = ['reference' => $publication->reference, 'year' => $publication->year,
                'hal' => $publication->hal, 'inhal' => $publication->hal !== ''];
        }
        $halrows = [];
        foreach ($publications['hal'] as $doc) {
            $halrows[] = ['title' => $doc->title, 'year' => $doc->year, 'doctype' => $doc->doctype,
                'position' => $doc->position, 'authors' => $doc->authors];
        }
        $mandatory = [];
        foreach ($view->mandatory as $label => $done) {
            $mandatory[] = ['label' => $label, 'done' => $done];
        }
        return [
            'researchtiles' => $tiles,
            'theses' => $theses,
            'hastheses' => (bool) $theses,
            'declaredpubs' => $declaredrows,
            'haldocs' => $halrows,
            'mandatory' => $mandatory,
            'trainings' => self::table($view->trainings),
            'expertises' => self::table($view->expertises),
        ];
    }

    /**
     * Tableau libre (en-têtes et lignes de textes) pour le gabarit.
     *
     * @param array $table head, rows.
     * @return array head, rows (cells), empty.
     */
    private static function table(array $table): array {
        $rows = [];
        foreach ($table['rows'] as $row) {
            $rows[] = ['cells' => array_map(static function ($cell): array {
                return ['value' => (string) $cell];
            }, array_values($row))];
        }
        return ['head' => array_map(static function ($label): array {
            return ['label' => (string) $label];
        }, array_values($table['head'])), 'rows' => $rows, 'empty' => !$rows];
    }

    /**
     * Répartitions par nature, type d'heure et mois : graphique et tableau de ses valeurs.
     *
     * @param \stdClass $view Contenu.
     * @return array
     */
    private static function breakdowns(\stdClass $view): array {
        $total = decimal::zero();
        foreach ($view->breakdowns['nature'] as $value) {
            $total = $total->add($value);
        }
        $blocks = [];
        foreach (['nature' => 'bars', 'type' => 'bars', 'month' => 'columns'] as $key => $kind) {
            $items = [];
            $rows = [];
            $index = 0;
            $values = $view->breakdowns[$key];
            if ($key !== 'month') {
                // Les plus grosses parts d'abord : la lecture commence par l'essentiel.
                uasort($values, static function (decimal $a, decimal $b): int {
                    return $b->cmp($a);
                });
            }
            foreach ($values as $label => $value) {
                $shown = bilan::format($value, 1);
                $items[] = [(string) $label, $value->to_float(), $key === 'month' ? 'c1' : svg_chart::colour($index), $shown];
                if (!$value->is_zero() || $key === 'month') {
                    $rows[] = ['label' => (string) $label, 'value' => bilan::format($value, 2),
                        'share' => $key === 'nature' && !$total->is_zero()
                            ? format_float($value->to_float() / $total->to_float() * 100, 0) . ' %' : ''];
                }
                $index++;
            }
            $title = get_string('individualby_' . $key, 'mod_ose');
            $blocks[] = ['key' => $key, 'title' => $title, 'chart' => svg_chart::$kind($items, $title), 'rows' => $rows,
                'share' => $key === 'nature', 'empty' => !$rows];
        }
        $modules = [];
        foreach ($view->breakdowns['module'] as $module => [$hours, $eqtd]) {
            $modules[] = ['module' => (string) $module, 'hours' => bilan::format($hours), 'eqtd' => bilan::format($eqtd)];
        }
        return ['breakdowns' => $blocks, 'modules' => $modules];
    }

    /**
     * Lignes retenues par activité (avec leur total), déclarations non comptées et arbitrages.
     *
     * @param \stdClass $view Contenu.
     * @return array
     */
    private static function lines(\stdClass $view): array {
        $totals = [];
        foreach ($view->output->retained() as $line) {
            $nature = individual::nature($view->output->settings, $line);
            $totals[$nature] = ($totals[$nature] ?? decimal::zero())->add($line->eqtd);
        }
        $activities = [];
        foreach ($view->activities as $activity => $lines) {
            $rows = [];
            foreach ($lines as [$ref, $description, $status, , $eqtd, $paid]) {
                $rows[] = ['ref' => $ref, 'description' => $description, 'status' => $status, 'eqtd' => $eqtd,
                    'paid' => (bool) $paid];
            }
            $activities[] = ['activity' => (string) $activity, 'count' => get_string('extractlinecount', 'mod_ose', count($rows)),
                'rows' => $rows, 'total' => bilan::format($totals[$activity] ?? null, 2)];
        }
        $notcounted = [];
        foreach ($view->notcounted as [$ref, $description, $reason, $comment]) {
            $notcounted[] = ['ref' => $ref, 'description' => $description, 'reason' => $reason, 'comment' => $comment];
        }
        $arbitrations = [];
        foreach ($view->arbitrations as [$ref, $type, $eqtd, $reason, $date]) {
            $arbitrations[] = ['ref' => $ref, 'type' => $type, 'eqtd' => $eqtd, 'reason' => $reason, 'date' => $date];
        }
        return ['activities' => $activities, 'notcounted' => $notcounted, 'arbitrations' => $arbitrations];
    }
}
