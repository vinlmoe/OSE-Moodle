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

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\calc\decimal;
use mod_ose\local\calc\excel_formula;
use mod_ose\local\declaration\declaration_xlsx;
use mod_ose\local\prefill\settings;
use mod_ose\local\verification\vocabulary as verif;

/**
 * Export xlsx « bilan de paiement » d'une campagne, écrit en flux : Bilan, Bilan heures par
 * agent, Détail heures, Heures par catégorie, Arbitrages manuels, Lignes en attente, Comparatif
 * avec l'année précédente, Hors établissement.
 *
 * Les colonnes du bilan se déduisent du paramétrage ; les feuilles de détail recalculent le
 * jeu validé d'un agent à la fois.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bilan_xlsx {
    /** @var \stdClass Campagne. */
    private $campaign;

    /** @var settings Paramétrage. */
    private $settings;

    /** @var campaign_calculator Calculateur. */
    private $calculator;

    /** @var \stdClass[] Lignes du bilan. */
    private $rows;

    /** @var array Colonnes du bilan. */
    private $columns;

    /** @var bool Le demandeur a droit aux congés et aux motifs d'arbitrage. */
    private $sensitive;

    /** @var excel_formula Formules d'eqTD des feuilles de détail. */
    private $formulas;

    /** @var int[] Dernière ligne écrite de chaque feuille de détail (en-tête en ligne 1). */
    private $sheetrows = [];

    /**
     * Constructeur.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour l'établissement.
     * @param bool $sensitive Le demandeur a droit aux congés et aux motifs d'arbitrage.
     */
    public function __construct(\stdClass $campaign, int $deptid = 0, bool $sensitive = true) {
        $this->campaign = $campaign;
        $this->sensitive = $sensitive;
        $this->settings = new settings((int) $campaign->id);
        $this->calculator = new campaign_calculator($this->settings);
        $this->columns = bilan::columns($this->settings);
        $this->rows = bilan::rows($campaign, $this->settings, ['deptid' => $deptid]);
    }

    /**
     * Nombre d'agents exportés.
     *
     * @return int
     */
    public function count(): int {
        return count($this->rows);
    }

    /**
     * Écrit le classeur.
     *
     * @param string $path Chemin du fichier.
     */
    public function write(string $path): void {
        $xlsx = new xlsx_stream($path);
        $identity = [get_string('lastname'), get_string('firstname'), get_string('department', 'mod_ose'),
            get_string('agentstatus', 'mod_ose')];

        // Bilan.
        $xlsx->sheet(get_string('bilansheet_bilan', 'mod_ose'), array_merge($identity, array_values($this->columns)));
        foreach ($this->rows as $row) {
            $values = $this->identity($row->agent);
            foreach (array_keys($this->columns) as $column) {
                $values[] = self::number($row->values[$column] ?? null);
            }
            $xlsx->row($values);
        }

        // Comparatif avec l'année précédente.
        $xlsx->sheet(get_string('bilansheet_compare', 'mod_ose'), array_merge($identity, [get_string('bilancolumn', 'mod_ose'),
            get_string('bilanprevious', 'mod_ose'), get_string('bilancurrent', 'mod_ose'), get_string('bilandiff', 'mod_ose'),
            get_string('bilanflagged', 'mod_ose')]));
        $threshold = (float) ($this->settings->number('seuil_ecart_bilan') ?? 0);
        foreach ($this->rows as $row) {
            if ($row->previous === null) {
                continue;
            }
            foreach ($this->columns as $column => $label) {
                $diff = $row->diffs[$column] ?? null;
                if ($diff === null) {
                    continue;
                }
                $flag = $threshold > 0 && abs($diff->to_float()) > $threshold;
                $xlsx->row(array_merge($this->identity($row->agent), [$label, self::number($row->previous[$column] ?? null),
                    self::number($row->values[$column] ?? null), $diff, $flag ? get_string('yes') : '']));
            }
        }

        // Arbitrages manuels.
        $this->arbitrations($xlsx, $identity);

        // Feuilles de détail : un agent à la fois, chacune dans un fichier temporaire puis
        // recopiée, pour garder l'ordre des feuilles sans tout garder en mémoire.
        $sheets = [
            'hours' => [get_string('bilansheet_hours', 'mod_ose'), array_merge($identity, [get_string('hourtype', 'mod_ose'),
                get_string('bilanhours', 'mod_ose'), get_string('bilaneqtd', 'mod_ose')])],
            'detail' => [get_string('bilansheet_detail', 'mod_ose'), $this->detail_header($identity)],
            'category' => [get_string('bilansheet_category', 'mod_ose'), array_merge($identity, [
                get_string('verifcategory', 'mod_ose'), get_string('bilaneqtd', 'mod_ose')])],
            'pending' => [get_string('bilansheet_pending', 'mod_ose'), $this->detail_header($identity)],
            'outside' => [get_string('bilansheet_outside', 'mod_ose'), $this->detail_header($identity)],
        ];
        $files = [];
        $this->formulas = new excel_formula($this->settings, declaration_xlsx::parameters_title());
        foreach (array_keys($sheets) as $key) {
            $files[$key] = fopen('php://temp/maxmemory:1048576', 'w+');
            $this->sheetrows[$key] = 1;
        }
        foreach ($this->rows as $row) {
            $output = agent_output::compute($this->calculator, $row->agent);
            $this->agent_sheets($output, $files);
            unset($output);
        }
        foreach ($sheets as $key => [$name, $header]) {
            $xlsx->sheet($name, $header);
            rewind($files[$key]);
            while (($line = fgets($files[$key])) !== false) {
                $xlsx->row((array) json_decode($line, true));
            }
            fclose($files[$key]);
        }

        // Paramètres lus par les formules d'eqTD du détail.
        $parameters = $this->formulas->parameter_rows();
        $xlsx->sheet($this->formulas->sheet(), array_shift($parameters));
        foreach ($parameters as $values) {
            $xlsx->row($values);
        }
        $xlsx->close();
    }

    /**
     * Colonnes d'identité d'un agent.
     *
     * @param \stdClass $agent Agent.
     * @return array
     */
    private function identity(\stdClass $agent): array {
        return [(string) $agent->lastname, (string) $agent->firstname, (string) ($agent->deptname ?? ''), (string) $agent->status];
    }

    /**
     * En-têtes du détail des lignes.
     *
     * @param array $identity En-têtes d'identité.
     * @return array
     */
    private function detail_header(array $identity): array {
        return array_merge($identity, [get_string('verifref', 'mod_ose'), get_string('rubric', 'mod_ose'),
            get_string('bilancursus', 'mod_ose'), get_string('bilanmodule', 'mod_ose'), get_string('bilantitle', 'mod_ose'),
            get_string('hourtype', 'mod_ose'), get_string('bilandeclaredhours', 'mod_ose'), get_string('bilaneqtd', 'mod_ose'),
            get_string('bilanvalidation', 'mod_ose'), get_string('bilancomment', 'mod_ose')]);
    }

    /**
     * Ligne du détail d'une ligne de déclaration.
     *
     * @param agent_output $output Jeu validé de l'agent.
     * @param \stdClass $line Ligne.
     * @param decimal|null $eqtd eqTD montré.
     * @param string $validation Validation.
     * @param int $row Ligne de la feuille où elle sera écrite.
     * @return array
     */
    private function detail_row(agent_output $output, \stdClass $line, ?decimal $eqtd, string $validation, int $row): array {
        $settings = $this->settings;
        $field = static function (string $variable) use ($settings, $line): string {
            $id = $settings->text($variable);
            return $id !== '' ? (string) ($line->data[$id] ?? '') : '';
        };
        $base = (string) ($settings->rubric($line->rubric)['base'] ?? '');
        $comment = $field('champ_commentaire');
        if ($line->reason !== '') {
            $comment = trim($comment . ($comment !== '' ? ' — ' : '') . $line->reason);
        }
        // L'eqTD est la formule de la rubrique quand elle redonne la valeur montrée : elle lit les
        // colonnes du cursus au nombre d'heures déclarées, les autres champs y sont des valeurs.
        $columns = [];
        $letters = ['champ_cursus' => 'G', 'champ_module' => 'H', 'champ_intitule' => 'I', 'champ_type_heure' => 'J'];
        foreach ($letters as $variable => $letter) {
            if ($settings->text($variable) !== '') {
                $columns[$settings->text($variable)] = $letter;
            }
        }
        if ($base !== '') {
            $columns[$base] = 'K';
        }
        $formula = $eqtd !== null ? $this->formulas->line(
            (string) $line->rubric,
            (array) $line->data,
            $output->agent,
            $columns,
            $base !== '' ? [$base] : [],
            $row,
            $eqtd
        ) : null;
        return array_merge($this->identity($output->agent), [$line->ref, $line->rubric, $field('champ_cursus'),
            $field('champ_module'), $field('champ_intitule'), $field('champ_type_heure'),
            $base !== '' ? self::number($line->data[$base] ?? null) : null, $formula !== null ? ['formula' => $formula] : $eqtd,
            $validation, $comment]);
    }

    /**
     * Lignes des feuilles de détail d'un agent.
     *
     * @param agent_output $output Jeu validé de l'agent.
     * @param resource[] $files Feuille => fichier temporaire (une ligne JSON par ligne).
     */
    private function agent_sheets(agent_output $output, array $files): void {
        $put = function (string $key, array $values) use ($files): void {
            $values = array_map(static function ($value) {
                return $value instanceof decimal ? round($value->to_float(), 4) : $value;
            }, $values);
            fwrite($files[$key], json_encode($values, JSON_UNESCAPED_UNICODE) . "\n");
            $this->sheetrows[$key]++;
        };
        $typefield = $this->settings->text('champ_type_heure');
        $hours = [];
        $categories = [];
        foreach ($output->retained() as $line) {
            [$label] = $output->status_label($line);
            $put('detail', $this->detail_row($output, $line, $line->eqtd, $label, $this->sheetrows['detail'] + 1));
            $type = $typefield !== '' ? (string) ($line->data[$typefield] ?? '') : '';
            $base = (string) ($this->settings->rubric($line->rubric)['base'] ?? '');
            if ($type !== '') {
                $hours[$type] = $hours[$type] ?? [decimal::zero(), decimal::zero()];
                $value = $base !== '' ? decimal::of((string) ($line->data[$base] ?? '')) : null;
                $hours[$type] = [$hours[$type][0]->add($value ?? decimal::zero()), $hours[$type][1]->add($line->eqtd)];
            }
            $category = $line->category !== '' ? $line->category : verif::CATEGORY_SSP;
            $categories[$category] = ($categories[$category] ?? decimal::zero())->add($line->eqtd);
            if ($line->category === verif::CATEGORY_OUTSIDE) {
                $put('outside', $this->detail_row($output, $line, $line->eqtd, $label, $this->sheetrows['outside'] + 1));
            }
        }
        foreach ($output->not_counted() as $line) {
            if (in_array($line->status, verif::PENDING, true) || $line->excluded) {
                $put('pending', $this->detail_row(
                    $output,
                    $line,
                    $line->lineeqtd ?? $line->declaredeqtd,
                    $output->not_counted_reason($line),
                    $this->sheetrows['pending'] + 1
                ));
            }
            if ($line->category === verif::CATEGORY_OUTSIDE) {
                $put('outside', $this->detail_row(
                    $output,
                    $line,
                    $line->lineeqtd ?? $line->declaredeqtd,
                    $output->not_counted_reason($line),
                    $this->sheetrows['outside'] + 1
                ));
            }
        }
        ksort($hours);
        foreach ($hours as $type => [$sum, $eqtd]) {
            $put('hours', array_merge($this->identity($output->agent), [$type, $sum, $eqtd]));
        }
        foreach ($categories as $category => $eqtd) {
            $put('category', array_merge(
                $this->identity($output->agent),
                [get_string('verifcategory_' . $category, 'mod_ose'), $eqtd]
            ));
        }
    }

    /**
     * Feuille des arbitrages manuels de la campagne (agents exportés).
     *
     * @param xlsx_stream $xlsx Classeur.
     * @param array $identity En-têtes d'identité.
     */
    private function arbitrations(xlsx_stream $xlsx, array $identity): void {
        global $DB;

        $xlsx->sheet(get_string('bilansheet_arbitrations', 'mod_ose'), array_merge($identity, [get_string('verifref', 'mod_ose'),
            get_string('arbitrationtype', 'mod_ose'), get_string('rubric', 'mod_ose'), get_string('bilaneqtd', 'mod_ose'),
            get_string('verifcircuit', 'mod_ose'), get_string('verifreason', 'mod_ose'), get_string('bilanauthor', 'mod_ose'),
            get_string('date')]));
        $agents = [];
        foreach ($this->rows as $row) {
            $agents[(int) $row->agent->id] = $row->agent;
        }
        if (!$agents) {
            return;
        }
        $rs = $DB->get_recordset('ose_arbitration', ['campaignid' => $this->campaign->id, 'revoked' => 0], 'agentid, id');
        $names = [];
        foreach ($rs as $arbitration) {
            $agent = $agents[(int) $arbitration->agentid] ?? null;
            // Un arbitrage de congé, et le motif d'un arbitrage, peuvent dire une absence ou une
            // situation personnelle : ils ne sortent que pour le validateur et la RH.
            $leave = $arbitration->type === \mod_ose\local\verification\vocabulary::ARBITRATION_LEAVE;
            if (!$agent || (!$this->sensitive && $leave)) {
                continue;
            }
            if (!isset($names[$arbitration->userid])) {
                $user = \core_user::get_user($arbitration->userid);
                $names[$arbitration->userid] = $user ? fullname($user) : '';
            }
            $xlsx->row(array_merge($this->identity($agent), [$arbitration->ref,
                get_string('arbitrationtype_' . $arbitration->type, 'mod_ose'), $arbitration->rubric,
                self::number($arbitration->eqtd), $arbitration->circuit,
                $this->sensitive ? (string) $arbitration->reason : '',
                $names[$arbitration->userid], userdate($arbitration->timecreated, get_string('strftimedatetimeshort'))]));
        }
        $rs->close();
    }

    /**
     * Nombre lu dans une valeur enregistrée.
     *
     * @param mixed $value Valeur.
     * @return float|null
     */
    public static function number($value): ?float {
        if ($value === null || $value === '') {
            return null;
        }
        $decimal = decimal::of(str_replace(',', '.', (string) $value));
        return $decimal ? round($decimal->to_float(), 4) : null;
    }
}
