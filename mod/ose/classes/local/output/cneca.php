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

use mod_ose\local\calc\agent_calculator;
use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\line_attributes;
use mod_ose\local\calc\scope;
use mod_ose\local\campaign_manager;
use mod_ose\local\prefill\settings;
use mod_ose\local\verification\verification_manager;

/**
 * Tableau CNECA d'un enseignant-chercheur : ventilation des eqTD validés (non vérifiées
 * comprises, congés exclus) en lignes et colonnes, entièrement décidée par la section « Tableau
 * CNECA » du paramétrage ; corrections du validateur ; édition conforme avec code de
 * vérification.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cneca {
    /** Zone de fichiers des tableaux édités (PDF conformes). */
    const AREA = 'cneca';

    /**
     * Le tableau concerne-t-il l'agent (statut parmi « statuts_cneca ») ?
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $agent Agent.
     * @return bool
     */
    public static function applies(settings $settings, \stdClass $agent): bool {
        return in_array((string) $agent->status, $settings->words('statuts_cneca'), true);
    }

    /**
     * Lignes et colonnes du tableau, dans l'ordre du paramétrage, avec « Non classé » et les totaux.
     *
     * @param settings $settings Paramétrage.
     * @return array rows (identifiant => [label, axis]), columns (identifiant => libellé).
     */
    public static function structure(settings $settings): array {
        $rows = [];
        $columns = [];
        foreach ($settings->content['cneca'] ?? [] as $item) {
            $label = $item['label'] !== '' ? (string) $item['label'] : (string) $item['id'];
            if ($item['axis'] === vocabulary::AXIS_COLUMN) {
                $columns[$item['id']] = $label;
            } else {
                $rows[$item['id']] = [$label, $item['axis']];
            }
        }
        $rows[vocabulary::CNECA_UNCLASSIFIED] = [get_string('cnecaunclassified', 'mod_ose'), vocabulary::AXIS_ROW];
        $rows[vocabulary::CNECA_TOTAL] = [get_string('cnecatotal', 'mod_ose'), vocabulary::AXIS_SUBTOTAL];
        $columns[vocabulary::CNECA_TOTAL] = get_string('cnecatotal', 'mod_ose');
        return ['rows' => $rows, 'columns' => $columns];
    }

    /**
     * Ventile les lignes retenues d'un agent.
     *
     * @param agent_output $output Jeu validé de l'agent.
     * @return array cells (ligne => colonne => decimal), lines (ligne en vérification => [ligne, colonne, fixed]),
     *      rows, columns (structure()).
     */
    public static function table(agent_output $output): array {
        global $DB;

        $settings = $output->settings;
        $structure = self::structure($settings);
        $cells = [];
        foreach (array_keys($structure['rows']) as $row) {
            foreach (array_keys($structure['columns']) as $column) {
                $cells[$row][$column] = decimal::zero();
            }
        }
        $fixes = [];
        foreach (
            $DB->get_records('ose_cneca_fix', ['campaignid' => $output->agent->campaignid,
                'agentid' => $output->agent->id, 'revoked' => 0], 'id') as $fix
        ) {
            $fixes[(int) $fix->verifid] = $fix;
        }
        $placed = [];
        foreach ($output->retained() as $line) {
            if ($line->column === vocabulary::BILAN_LEAVE) {
                continue;
            }
            [$row, $column] = self::place($output, $line);
            $fixed = false;
            if (isset($fixes[$line->id])) {
                $fix = $fixes[$line->id];
                if (isset($structure['rows'][$fix->rowid]) && $structure['rows'][$fix->rowid][1] === vocabulary::AXIS_ROW) {
                    $row = (string) $fix->rowid;
                }
                if (isset($structure['columns'][$fix->colid]) && $fix->colid !== vocabulary::CNECA_TOTAL) {
                    $column = (string) $fix->colid;
                }
                $fixed = true;
            }
            $cells[$row][$column] = $cells[$row][$column]->add($line->eqtd);
            $placed[$line->id] = [$row, $column, $fixed];
        }
        // Sous-totaux, total de chaque ligne, total général.
        $since = [];
        foreach ($structure['rows'] as $row => [$label, $axis]) {
            if ($axis === vocabulary::AXIS_SUBTOTAL) {
                $members = $row === vocabulary::CNECA_TOTAL ? self::plain_rows($structure) : $since;
                foreach (array_keys($structure['columns']) as $column) {
                    $sum = decimal::zero();
                    foreach ($members as $member) {
                        $sum = $sum->add($cells[$member][$column]);
                    }
                    $cells[$row][$column] = $sum;
                }
                $since = [];
            } else {
                $since[] = $row;
            }
        }
        foreach (array_keys($structure['rows']) as $row) {
            $sum = decimal::zero();
            foreach (array_keys($structure['columns']) as $column) {
                if ($column !== vocabulary::CNECA_TOTAL) {
                    $sum = $sum->add($cells[$row][$column]);
                }
            }
            $cells[$row][vocabulary::CNECA_TOTAL] = $sum;
        }
        return ['cells' => $cells, 'lines' => $placed] + $structure;
    }

    /**
     * Lignes simples (ni sous-total ni total).
     *
     * @param array $structure Structure.
     * @return string[]
     */
    private static function plain_rows(array $structure): array {
        return array_keys(array_filter($structure['rows'], static function (array $row): bool {
            return $row[1] === vocabulary::AXIS_ROW;
        }));
    }

    /**
     * Ligne et colonne d'une ligne retenue, selon les conditions du paramétrage.
     *
     * @param agent_output $output Jeu validé.
     * @param \stdClass $line Ligne retenue.
     * @return string[] [ligne, colonne].
     */
    public static function place(agent_output $output, \stdClass $line): array {
        $settings = $output->settings;
        $evaluator = $settings->evaluator();
        $values = array_change_key_case($line->data, CASE_LOWER) + [
            line_attributes::RUBRIC => $line->rubric,
            line_attributes::CIRCUIT => $line->circuit,
            line_attributes::EQTD => $line->eqtd,
            line_attributes::RAW_EQTD => $line->lineeqtd,
            line_attributes::COUNTED => $line->paid,
            line_attributes::TO_CONFIRM => false,
        ];
        $scope = new scope(
            $values + $settings->variables() + agent_calculator::attributes($output->seen),
            $settings->tables(),
            agent_calculator::lists($settings->content)
        );
        $row = '';
        $column = '';
        foreach ($settings->content['cneca'] ?? [] as $item) {
            $axis = $item['axis'];
            if (
                $axis === vocabulary::AXIS_SUBTOTAL || ($axis === vocabulary::AXIS_ROW && $row !== '')
                    || ($axis === vocabulary::AXIS_COLUMN && $column !== '')
            ) {
                continue;
            }
            $formula = trim((string) $item['formula']);
            $match = $formula === '';
            if (!$match) {
                $trace = $evaluator->trace($formula, $scope);
                $match = !$trace->error && $trace->value === true;
            }
            if ($match && $axis === vocabulary::AXIS_ROW) {
                $row = (string) $item['id'];
            } else if ($match) {
                $column = (string) $item['id'];
            }
        }
        if ($column === '') {
            $structure = self::structure($settings);
            $default = $settings->text('cneca_colonne_defaut');
            $columns = array_keys($structure['columns']);
            $column = isset($structure['columns'][$default]) ? $default : (string) ($columns[count($columns) - 2] ?? '');
        }
        return [$row !== '' ? $row : vocabulary::CNECA_UNCLASSIFIED, $column];
    }

    /**
     * Empreinte des chiffres d'un tableau (une décimale, comme il est imprimé).
     *
     * @param array $table Tableau (table()).
     * @return string
     */
    public static function hash(array $table): string {
        $figures = [];
        foreach ($table['cells'] as $row => $columns) {
            foreach ($columns as $column => $value) {
                $figures[$row . '|' . $column] = $value->round(1)->to_string(1);
            }
        }
        ksort($figures);
        return hash('sha256', json_encode($figures));
    }

    /**
     * Données du gabarit mod_ose/cneca_table : en-têtes, lignes (sous-totaux en gras), valeurs à une
     * décimale, « – » pour zéro ; la ligne « Non classé » est masquée si elle est nulle.
     *
     * @param array $table Tableau (table()).
     * @param string $caption Légende.
     * @return array
     */
    public static function template(array $table, string $caption = ''): array {
        $vocabulary = vocabulary::class;
        $columns = [];
        foreach ($table['columns'] as $label) {
            $columns[] = ['label' => $label];
        }
        $rows = [];
        foreach ($table['rows'] as $row => [$label, $axis]) {
            if ($row === $vocabulary::CNECA_UNCLASSIFIED && $table['cells'][$row][$vocabulary::CNECA_TOTAL]->is_zero()) {
                continue;
            }
            $cells = [];
            foreach (array_keys($table['columns']) as $column) {
                $cells[] = ['value' => self::format($table['cells'][$row][$column]),
                    'key' => $row . '|' . $column];
            }
            $rows[] = ['label' => $label, 'subtotal' => $axis === $vocabulary::AXIS_SUBTOTAL, 'cells' => $cells];
        }
        return ['caption' => $caption, 'activity' => get_string('cnecaactivity', 'mod_ose'), 'columns' => $columns,
            'rows' => $rows];
    }

    /**
     * Valeur imprimée d'une cellule : une décimale, « – » pour zéro.
     *
     * @param decimal $value Valeur.
     * @return string
     */
    public static function format(decimal $value): string {
        $rounded = $value->round(1);
        return $rounded->is_zero() ? '–' : format_float($rounded->to_float(), 1, true, false);
    }

    /**
     * Calcule le tableau d'un agent.
     *
     * @param \stdClass $agent Agent.
     * @param campaign_calculator|null $calculator Calculateur.
     * @return array Tableau, avec output (agent_output).
     */
    public static function for_agent(\stdClass $agent, ?campaign_calculator $calculator = null): array {
        $calculator = $calculator ?? new campaign_calculator(settings::of_record((int) $agent->campaignid));
        $output = agent_output::compute($calculator, $agent);
        return self::table($output) + ['output' => $output];
    }

    /**
     * Tableau de l'année précédente du même agent, s'il existe.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return array|null Tableau, avec campaign (campagne précédente).
     */
    public static function previous(\stdClass $campaign, \stdClass $agent): ?array {
        global $DB;

        [$previousid, $map] = bilan::previous($campaign, [$agent]);
        if (!$previousid || empty($map[(int) $agent->id])) {
            return null;
        }
        $old = $DB->get_record('ose_agent', ['id' => $map[(int) $agent->id]]);
        if (!$old || !$DB->record_exists('ose_verif_line', ['campaignid' => $previousid, 'agentid' => $old->id])) {
            return null;
        }
        return self::for_agent($old) + ['campaign' => $DB->get_record('ose_campaign', ['id' => $previousid])];
    }

    /**
     * Édite le tableau conforme d'un agent : code de vérification, empreinte et PDF conservé.
     * Une édition de mêmes chiffres (même empreinte), dont le PDF est conservé, est reprise telle
     * quelle : rééditer un tableau inchangé ne multiplie ni les codes de vérification ni les
     * fichiers, et un export relancé après une panne ne crée pas de doublon.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param int $userid Auteur.
     * @return \stdClass Édition.
     */
    public static function issue(\stdClass $campaign, \stdClass $agent, int $userid): \stdClass {
        global $DB;

        // Une édition certifiée engage l'établissement : pas avant que les OSE ne puissent être édités.
        if (!in_array($campaign->state, individual::STATES, true)) {
            throw new \moodle_exception('error:cnecanotyet', 'mod_ose');
        }

        $table = self::for_agent($agent);
        $context = campaign_manager::context((int) $campaign->oseid);
        $editions = $DB->get_records(
            'ose_cneca_edition',
            ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'hash' => self::hash($table)],
            'timecreated DESC, id DESC'
        );
        $filename = self::filename($campaign, $agent);
        foreach ($editions as $edition) {
            if (get_file_storage()->file_exists($context->id, 'mod_ose', self::AREA, $edition->id, '/', $filename)) {
                return $edition;
            }
        }
        do {
            $token = bin2hex(random_bytes(16));
        } while ($DB->record_exists('ose_cneca_edition', ['token' => $token]));
        $edition = (object) ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'token' => $token,
            'hash' => self::hash($table), 'userid' => $userid, 'timecreated' => time()];
        $edition->id = $DB->insert_record('ose_cneca_edition', $edition);
        $pdf = new \mod_ose\pdf\cneca_pdf($campaign, $agent, $table, $edition);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_ose', 'filearea' => self::AREA, 'itemid' => $edition->id,
            'filepath' => '/', 'filename' => self::filename($campaign, $agent), 'userid' => $userid,
        ], $pdf->render_string());
        verification_manager::trigger(\mod_ose\event\cneca_issued::class, $campaign, (int) $agent->id, (int) $edition->id);
        return $edition;
    }

    /**
     * Nom du fichier PDF d'un tableau.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return string
     */
    public static function filename(\stdClass $campaign, \stdClass $agent): string {
        return str_replace(' ', '_', clean_filename(get_string('cnecafilename', 'mod_ose', (object) [
            'campaign' => $campaign->label, 'name' => trim($agent->lastname . ' ' . $agent->firstname)]))) . '.pdf';
    }

    /**
     * Adresse de vérification publique d'une édition.
     *
     * @param \stdClass $edition Édition.
     * @return \moodle_url
     */
    public static function check_url(\stdClass $edition): \moodle_url {
        return new \moodle_url('/mod/ose/cneca_check.php', ['code' => $edition->token]);
    }

    /**
     * Vérifie un code : rien pour un code inconnu ; sinon nom, campagne, date d'édition et
     * conformité des chiffres actuels avec ceux de l'édition.
     *
     * @param string $token Code.
     * @return \stdClass|null name, campaign, timecreated, conform.
     */
    public static function check(string $token): ?\stdClass {
        global $DB;

        $token = strtolower(trim($token));
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            return null;
        }
        $edition = $DB->get_record('ose_cneca_edition', ['token' => $token]);
        $agent = $edition ? $DB->get_record('ose_agent', ['id' => $edition->agentid]) : null;
        $campaign = $edition ? $DB->get_record('ose_campaign', ['id' => $edition->campaignid]) : null;
        if (!$agent || !$campaign) {
            return null;
        }
        return (object) ['name' => trim($agent->firstname . ' ' . $agent->lastname), 'campaign' => (string) $campaign->label,
            'timecreated' => (int) $edition->timecreated,
            'conform' => hash_equals((string) $edition->hash, self::hash(self::for_agent($agent)))];
    }

    /**
     * Corrige la ventilation d'une ligne (arbitrage tracé) : la correction précédente de la même
     * ligne est annulée.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param int $verifid Ligne en vérification.
     * @param string $rowid Ligne du tableau.
     * @param string $colid Colonne du tableau.
     * @param string $reason Motif (obligatoire).
     * @param int $userid Validateur.
     * @return \stdClass Correction.
     */
    public static function fix(
        \stdClass $campaign,
        \stdClass $agent,
        int $verifid,
        string $rowid,
        string $colid,
        string $reason,
        int $userid
    ): \stdClass {
        global $DB;

        if (trim($reason) === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $line = $DB->get_record(
            'ose_verif_line',
            ['id' => $verifid, 'campaignid' => $campaign->id, 'agentid' => $agent->id],
            '*',
            MUST_EXIST
        );
        $structure = self::structure(settings::of_record((int) $campaign->id));
        if (
            ($structure['rows'][$rowid][1] ?? '') !== vocabulary::AXIS_ROW || !isset($structure['columns'][$colid])
                || $colid === vocabulary::CNECA_TOTAL
        ) {
            throw new \moodle_exception('error:cnecaplace', 'mod_ose');
        }
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $current = $DB->get_records('ose_cneca_fix', ['campaignid' => $campaign->id, 'verifid' => $verifid, 'revoked' => 0]);
        foreach ($current as $old) {
            $DB->update_record('ose_cneca_fix', (object) ['id' => $old->id, 'revoked' => 1, 'revokedby' => $userid,
                'timerevoked' => $now]);
        }
        $fix = (object) ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'verifid' => $verifid, 'ref' => $line->ref,
            'rowid' => $rowid, 'colid' => $colid, 'reason' => trim($reason), 'userid' => $userid, 'timecreated' => $now,
            'revoked' => 0, 'revokedby' => 0, 'timerevoked' => 0];
        $fix->id = $DB->insert_record('ose_cneca_fix', $fix);
        $transaction->allow_commit();
        \mod_ose\local\journal::add((int) $campaign->oseid, (int) $campaign->id, 'cneca_fixed', 'agent', (int) $agent->id, [
            'ref' => $line->ref, 'row' => $rowid, 'column' => $colid, 'reason' => $fix->reason], $userid);
        return $fix;
    }
}
