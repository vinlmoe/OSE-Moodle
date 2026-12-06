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
use mod_ose\local\campaign_manager;
use mod_ose\local\notification\mailer;
use mod_ose\local\prefill\settings;
use mod_ose\local\record\record_manager;
use mod_ose\local\responsibility;
use mod_ose\local\verification\verification_manager;
use mod_ose\local\verification\vocabulary as verif;

/**
 * OSE individuel validé : qui peut le lire, ses chiffres, sa mise à disposition (une par agent
 * et par version des chiffres, avec notification), et les blocs de la page et du PDF.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class individual {
    /** États de campagne où les OSE individuels se mettent à disposition. */
    const STATES = [campaign_manager::STATE_VALIDEE, campaign_manager::STATE_CLOTUREE];

    /** Segments de la barre « Du réalisé au paiement », dans l'ordre. */
    const BAR = ['covered', 'hc', 'beyond', 'derogpaid', 'derogservice', 'nonverif'];

    /** @var array|null Lignes lues d'avance pour un tableau de bord (preload()), nul sinon. */
    private static $preloaded = null;

    /**
     * Lit d'avance, en quelques requêtes, ce que theses(), mandatory(), publications() et
     * declared() lisent agent par agent : les tableaux de bord qui les appellent pour des centaines
     * d'agents ne font plus une requête par agent. À libérer par release().
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $agents Agents.
     * @param settings $settings Paramétrage.
     */
    public static function preload(\stdClass $campaign, array $agents, settings $settings): void {
        global $DB;

        $ids = array_map('intval', array_keys($agents));
        $store = ['campaignid' => (int) $campaign->id, 'agents' => array_flip($ids), 'declared' => [], 'verif' => [],
            'hal' => [], 'previous' => null];
        if (!$ids) {
            self::$preloaded = $store;
            return;
        }
        // Lignes déclarées des rubriques hors OSE.
        $rubrics = array_values(array_filter(array_unique([$settings->text('rubrique_formations'),
            $settings->text('rubrique_publications'), $settings->text('rubrique_expertises')]), 'strlen'));
        foreach ($rubrics as $rubric) {
            $store['declared'][$rubric] = array_fill_keys($ids, []);
        }
        if ($rubrics) {
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ag');
            [$rubsql, $rubparams] = $DB->get_in_or_equal($rubrics, SQL_PARAMS_NAMED, 'ru');
            $select = "campaignid = :campaignid AND agentid $insql AND rubric $rubsql";
            $params += $rubparams + ['campaignid' => $campaign->id];
            $rs = $DB->get_recordset_select('ose_line', $select, $params, 'id', 'id, agentid, rubric, data');
            foreach ($rs as $line) {
                $store['declared'][$line->rubric][(int) $line->agentid][] = (array) json_decode((string) $line->data, true);
            }
            $rs->close();
        }
        // Dossier permanent : entrées de chaque personne, hors campagne.
        $store['records'] = \mod_ose\local\record\record_manager::for_agents($campaign, $agents);
        $store['permanent'] = \mod_ose\local\record\record_manager::rubrics($settings);
        // Lignes validées (thèses), de cette campagne et de la précédente.
        [$previousid, $map] = bilan::previous($campaign, $agents);
        $store['previous'] = [$previousid, $map, $previousid ? $DB->get_record('ose_campaign', ['id' => $previousid]) : null];
        $owners = [(int) $campaign->id => $ids];
        if ($previousid && $map) {
            $owners[$previousid] = array_values(array_unique(array_map('intval', $map)));
        }
        foreach ($owners as $ownerid => $ownerids) {
            $store['verif'][$ownerid] = array_fill_keys($ownerids, []);
            [$insql, $params] = $DB->get_in_or_equal($ownerids, SQL_PARAMS_NAMED, 'ag');
            $select = "campaignid = :campaignid AND agentid $insql AND status = :status AND excluded = 0";
            $params += ['campaignid' => $ownerid, 'status' => verif::STATUS_VALIDATED];
            $rs = $DB->get_recordset_select('ose_verif_line', $select, $params, 'id', 'id, agentid, data, eqtd');
            foreach ($rs as $line) {
                $store['verif'][$ownerid][(int) $line->agentid][] = $line;
            }
            $rs->close();
        }
        // Publications HAL déposées par le connecteur.
        $store['hal'] = array_fill_keys($ids, []);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ag');
        $select = "campaignid = :campaignid AND agentid $insql AND sourcetype = :type";
        $params += ['campaignid' => $campaign->id, 'type' => \mod_ose\local\source\c2::CODE];
        $rs = $DB->get_recordset_select('ose_source_line', $select, $params, 'id', 'id, agentid, data');
        foreach ($rs as $line) {
            $store['hal'][(int) $line->agentid][] = $line;
        }
        $rs->close();
        self::$preloaded = $store;
    }

    /**
     * Oublie les lignes lues par preload().
     */
    public static function release(): void {
        self::$preloaded = null;
    }

    /**
     * Partie lue d'avance qui couvre un agent, nulle sinon.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return array|null
     */
    private static function preloaded(int $campaignid, int $agentid): ?array {
        $store = self::$preloaded;
        return $store && $store['campaignid'] === $campaignid && isset($store['agents'][$agentid]) ? $store : null;
    }

    /**
     * L'utilisateur est-il l'agent ?
     *
     * @param \stdClass $agent Agent.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function is_own(\stdClass $agent, int $userid): bool {
        return $userid > 0 && (int) $agent->userid === $userid;
    }

    /**
     * Un utilisateur peut-il lire l'OSE individuel (et le tableau CNECA) d'un agent ? L'agent
     * lui-même une fois l'OSE mis à disposition ; le validateur et la direction, qui lisent
     * tout, à tout moment ; le responsable du département de l'agent, lui aussi une fois l'OSE
     * mis à disposition seulement : il ne doit pas découvrir l'OSE d'un collègue avant que
     * celui-ci ne l'ait reçu.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $agent Agent.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_view(\context_module $context, \stdClass $agent, int $userid): bool {
        if (!has_capability('mod/ose:view', $context, $userid)) {
            return false;
        }
        $published = self::published((int) $agent->campaignid, (int) $agent->id) !== null;
        if (self::is_own($agent, $userid)) {
            return $published;
        }
        if (self::reads_all($context, $userid)) {
            return true;
        }
        return $published && $agent->deptid && responsibility::can_view_department($context, (int) $agent->deptid, $userid);
    }

    /**
     * La personne lit-elle tous les OSE individuels, mis à disposition ou non et sans rien de
     * masqué : le validateur et la direction (gestion, lecture de toutes les déclarations, RH).
     *
     * @param \context_module $context Contexte de l'activité.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function reads_all(\context_module $context, int $userid): bool {
        return has_any_capability(
            ['mod/ose:verify', 'mod/ose:viewall', 'mod/ose:managecampaign', 'mod/ose:managehr'],
            $context,
            $userid
        );
    }

    /**
     * Rubriques masquées au lecteur de l'OSE d'autrui : celles « sans OSE » (formations,
     * expertises, publications) quand le paramétrage les rend confidentielles pour les
     * responsables de département, comme la déclaration le fait (declaration_view::access()).
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $agent Agent lu.
     * @param int $userid Lecteur.
     * @return string[] Rubriques masquées.
     */
    public static function hidden(\context_module $context, \stdClass $agent, int $userid): array {
        if (self::is_own($agent, $userid) || self::reads_all($context, $userid)) {
            return [];
        }
        $settings = settings::of_record((int) $agent->campaignid);
        return $settings->text('confidentialite_responsables') === '1' ? $settings->words('rubriques_sans_ose') : [];
    }

    /**
     * Un utilisateur peut-il émettre une édition certifiée du tableau CNECA d'un agent ? L'agent
     * lui-même, le validateur et la direction ; jamais le responsable de département, qui ne fait
     * que lire : une édition certifiée engage l'établissement.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $agent Agent.
     * @param int $userid Utilisateur.
     * @return bool
     */
    public static function can_issue(\context_module $context, \stdClass $agent, int $userid): bool {
        if (self::is_own($agent, $userid)) {
            return has_capability('mod/ose:view', $context, $userid);
        }
        return has_any_capability(['mod/ose:verify', 'mod/ose:managecampaign', 'mod/ose:viewall'], $context, $userid);
    }

    /**
     * Dernière mise à disposition de l'OSE d'un agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return \stdClass|null
     */
    public static function published(int $campaignid, int $agentid): ?\stdClass {
        global $DB;

        $records = $DB->get_records(
            'ose_individual',
            ['campaignid' => $campaignid, 'agentid' => $agentid],
            'timepublished DESC, id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Chiffres résumés de l'OSE : ceux de la notification et de l'empreinte.
     *
     * @param agent_output $output Jeu validé de l'agent.
     * @return array Clé => valeur arrondie au centième (nombre), nul si elle manque.
     */
    public static function figures(agent_output $output): array {
        $value = static function (?decimal $decimal): ?float {
            return $decimal === null ? null : round($decimal->to_float(), 2);
        };
        return [
            'retained' => $value($output->base[vocabulary::BILAN_RETAINED] ?? null),
            'nonverif' => $value($output->base[vocabulary::BILAN_INFO] ?? null),
            'obligation' => $value($output->pay(vocabulary::PAY_SERVICE)),
            'ceiling' => $value($output->pay(vocabulary::PAY_CEILING)),
            'balance' => $value($output->pay(vocabulary::PAY_BALANCE)),
            'hc' => $value($output->pay(vocabulary::PAY_HC)),
            'hcderog' => $value($output->pay(vocabulary::PAY_HCDEROG)),
            'topay' => $value($output->pay(vocabulary::PAY_TOTAL)),
        ];
    }

    /**
     * Empreinte d'un ensemble de chiffres.
     *
     * @param array $figures Chiffres.
     * @return string
     */
    public static function hash(array $figures): string {
        ksort($figures);
        return hash('sha256', json_encode($figures));
    }

    /**
     * Agents dont l'OSE peut être mis à disposition : vérification validée.
     *
     * @param int $campaignid Campagne.
     * @param int $deptid Département, 0 pour tous.
     * @return \stdClass[]
     */
    public static function publishable(int $campaignid, int $deptid = 0): array {
        global $DB;

        $params = ['campaignid' => $campaignid, 'state' => verif::AGENT_VALIDATED];
        $where = '';
        if ($deptid) {
            $where = ' AND a.deptid = :deptid';
            $params['deptid'] = $deptid;
        }
        $sql = "SELECT a.*
                  FROM {ose_agent} a
                  JOIN {ose_verif_agent} v ON v.agentid = a.id AND v.campaignid = a.campaignid
                 WHERE a.campaignid = :campaignid AND a.included = 1 AND v.state = :state $where
              ORDER BY a.lastname, a.firstname, a.id";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Met à disposition les OSE individuels : une mise à disposition par agent et par version
     * des chiffres ; l'agent et les responsables de son département sont avertis une fois.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass[] $agents Agents.
     * @param int $userid Auteur.
     * @return int Nombre de nouvelles mises à disposition.
     */
    public static function publish(\stdClass $campaign, array $agents, int $userid): int {
        global $DB;

        if (!in_array($campaign->state, self::STATES, true)) {
            throw new \moodle_exception('error:individualstate', 'mod_ose');
        }
        $settings = settings::of_record((int) $campaign->id);
        $calculator = new campaign_calculator($settings);
        $count = 0;
        foreach ($agents as $agent) {
            if (claim_manager::is_final($agent)) {
                // OSE définitif : le délai d'appel est échu, plus rien ne se republie.
                continue;
            }
            $output = agent_output::compute($calculator, $agent);
            $figures = self::figures($output);
            $hash = self::hash($figures);
            if ($DB->record_exists('ose_individual', ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'hash' => $hash])) {
                continue;
            }
            $now = time();
            $record = (object) ['campaignid' => $campaign->id, 'agentid' => $agent->id, 'hash' => $hash,
                'figures' => json_encode($figures), 'userid' => $userid, 'timepublished' => $now,
                'claimdue' => claim_manager::due($settings, $now)];
            $record->id = $DB->insert_record('ose_individual', $record);
            if ($agent->userid) {
                mailer::queue($campaign, mailer::TYPE_INDIVIDUAL, 0, (int) $agent->userid, (int) $record->id);
            }
            if ($agent->deptid) {
                $heads = $DB->get_fieldset_select('ose_dept_head', 'userid', 'deptid = :deptid', ['deptid' => $agent->deptid]);
                foreach ($heads as $headid) {
                    mailer::queue($campaign, mailer::TYPE_INDIVIDUALCOPY, 0, (int) $headid, (int) $record->id);
                }
            }
            verification_manager::trigger(
                \mod_ose\event\individual_published::class,
                $campaign,
                (int) $agent->id,
                (int) $record->id
            );
            $count++;
        }
        return $count;
    }

    /**
     * Segments de la barre « Du réalisé au paiement » : obligation couverte, HC payées, au-delà
     * du plafond non payées, dérogatoires payées, dérogatoires imputées sur le service, non
     * vérifiées. Leur somme est le total retenu.
     *
     * @param agent_output $output Jeu validé.
     * @return decimal[] Segment => eqTD.
     */
    public static function bar(agent_output $output): array {
        $zero = decimal::zero();
        $max = static function (decimal $a, decimal $b): decimal {
            return $a->cmp($b) >= 0 ? $a : $b;
        };
        $min = static function (decimal $a, decimal $b): decimal {
            return $a->cmp($b) <= 0 ? $a : $b;
        };
        $service = $output->pay(vocabulary::PAY_SERVICE) ?? $zero;
        $balance = $output->pay(vocabulary::PAY_BALANCE) ?? $zero;
        $hc = $output->pay(vocabulary::PAY_HC) ?? $zero;
        $derog = $output->pay(vocabulary::PAY_DEROG) ?? $zero;
        $hcderog = $output->pay(vocabulary::PAY_HCDEROG) ?? $zero;
        return [
            'covered' => $max($zero, $service->add($min($balance, $zero))),
            'hc' => $hc,
            'beyond' => $max($zero, $max($balance, $zero)->sub($hc)),
            'derogpaid' => $hcderog,
            'derogservice' => $max($zero, $derog->sub($hcderog)),
            'nonverif' => $output->base[vocabulary::BILAN_INFO] ?? $zero,
        ];
    }

    /**
     * Répartitions des lignes retenues : par nature d'activité, par type d'heure, par mois de
     * l'année universitaire, et synthèse par module (heures et eqTD).
     *
     * @param agent_output $output Jeu validé.
     * @param \stdClass $campaign Campagne.
     * @return array nature, type, month (libellé => decimal), module (module => [heures, eqTD]).
     */
    public static function breakdowns(agent_output $output, \stdClass $campaign): array {
        $settings = $output->settings;
        $result = ['nature' => [], 'type' => [], 'month' => [], 'module' => []];
        $months = [];
        $start = (int) $campaign->startdate;
        for ($i = 0; $i < 12; $i++) {
            $time = strtotime('+' . $i . ' months', mktime(0, 0, 0, (int) date('n', $start), 1, (int) date('Y', $start)));
            $months[date('Y-m', $time)] = userdate($time, get_string('strftimemonthyear', 'langconfig'));
            $result['month'][$months[date('Y-m', $time)]] = decimal::zero();
        }
        $add = static function (array &$bucket, string $key, decimal $value): void {
            $bucket[$key] = ($bucket[$key] ?? decimal::zero())->add($value);
        };
        $typefield = $settings->text('champ_type_heure');
        $datefield = $settings->text('champ_date');
        $modulefield = $settings->text('champ_module');
        foreach ($output->retained() as $line) {
            $add($result['nature'], self::nature($settings, $line), $line->eqtd);
            $type = $typefield !== '' ? (string) ($line->data[$typefield] ?? '') : '';
            $add($result['type'], $type !== '' ? $type : get_string('individualnotype', 'mod_ose'), $line->eqtd);
            $date = $datefield !== '' ? (string) ($line->data[$datefield] ?? '') : '';
            $month = $date !== '' ? ($months[substr($date, 0, 7)] ?? get_string('individualoutofyear', 'mod_ose'))
                : get_string('individualnodate', 'mod_ose');
            $add($result['month'], $month, $line->eqtd);
            $module = $modulefield !== '' ? trim((string) ($line->data[$modulefield] ?? '')) : '';
            if ($module !== '') {
                $base = (string) ($settings->rubric($line->rubric)['base'] ?? '');
                $hours = $base !== '' ? decimal::of((string) ($line->data[$base] ?? '')) : null;
                $current = $result['module'][$module] ?? [decimal::zero(), decimal::zero()];
                $result['module'][$module] = [$current[0]->add($hours ?? decimal::zero()), $current[1]->add($line->eqtd)];
            }
        }
        $leave = decimal::of((string) ($output->seen->leaveeqtd ?? '')) ?? null;
        if ($leave !== null && !$leave->is_zero()) {
            $add($result['nature'], get_string('individualleave', 'mod_ose'), $leave);
        }
        ksort($result['module']);
        return $result;
    }

    /**
     * Nature d'activité d'une ligne : celle que le circuit impose, sinon celle de la rubrique.
     *
     * @param settings $settings Paramétrage.
     * @param \stdClass $line Ligne.
     * @return string
     */
    public static function nature(settings $settings, \stdClass $line): string {
        $label = agent_output::lookup($settings, 'nature_circuit', [$line->circuit]);
        if ($label === '') {
            $label = agent_output::lookup($settings, 'nature_activite', [$line->rubric]);
        }
        if ($label === '') {
            $rubric = $settings->rubric($line->rubric);
            $label = $rubric && $rubric['label'] !== '' ? (string) $rubric['label'] : $line->rubric;
        }
        return $label;
    }

    /**
     * Thèses et jurys de l'agent, cette année et l'année précédente : lignes validées de la
     * rubrique d'encadrement dont le type est un rôle de thèse ou de jury.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param settings $settings Paramétrage.
     * @return \stdClass[] campaign, role, student, title, eqtd.
     */
    public static function theses(\stdClass $campaign, \stdClass $agent, settings $settings): array {
        global $DB;

        $roles = array_filter([$settings->text('these_role_director'), $settings->text('these_role_president'),
            $settings->text('these_role_members')], 'strlen');
        $rubric = $settings->text('rubrique_encadrement');
        $typefield = $settings->text('champ_type_encadrement');
        if (!$roles || $rubric === '' || $typefield === '') {
            return [];
        }
        $store = self::preloaded((int) $campaign->id, (int) $agent->id);
        $campaigns = [[$campaign, (int) $agent->id]];
        if ($store) {
            [$previousid, $map, $previous] = $store['previous'];
        } else {
            [$previousid, $map] = bilan::previous($campaign, [$agent]);
            $mapped = $previousid && isset($map[(int) $agent->id]);
            $previous = $mapped ? $DB->get_record('ose_campaign', ['id' => $previousid]) : null;
        }
        if ($previousid && isset($map[(int) $agent->id]) && $previous) {
            $campaigns[] = [$previous, $map[(int) $agent->id]];
        }
        $rows = [];
        foreach ($campaigns as [$owner, $agentid]) {
            $lines = $store ? ($store['verif'][(int) $owner->id][$agentid] ?? []) : $DB->get_records('ose_verif_line', [
                'campaignid' => $owner->id, 'agentid' => $agentid, 'status' => verif::STATUS_VALIDATED, 'excluded' => 0], 'id');
            foreach ($lines as $line) {
                $data = (array) json_decode((string) $line->data, true);
                $values = (array) ($data['values'] ?? []);
                $type = (string) ($values[$typefield] ?? '');
                if (($data['rubric'] ?? '') !== $rubric || !in_array($type, $roles, true)) {
                    continue;
                }
                $rows[] = (object) ['campaign' => (string) $owner->label, 'role' => $type,
                    'student' => (string) ($values[$settings->text('champ_etudiant')] ?? ''),
                    'title' => (string) ($values[$settings->text('champ_titre')] ?? ''),
                    'eqtd' => $line->eqtd !== null ? decimal::of((string) $line->eqtd) : null];
            }
        }
        return $rows;
    }

    /**
     * Lignes déclarées d'une rubrique hors OSE (formations, expertises, publications) : celles
     * de la déclaration de la campagne, puis, pour une rubrique du dossier permanent, les entrées
     * du dossier de l'année (ou toutes les passées avec history).
     *
     * @param \stdClass $agent Agent.
     * @param string $rubric Rubrique.
     * @param bool $history Entrées du dossier des années passées comprises.
     * @return array[] Valeurs de chaque ligne.
     */
    public static function declared(\stdClass $agent, string $rubric, bool $history = false): array {
        global $DB;

        if ($rubric === '') {
            return [];
        }
        $store = self::preloaded((int) $agent->campaignid, (int) $agent->id);
        if ($store && isset($store['declared'][$rubric])) {
            $lines = $store['declared'][$rubric][(int) $agent->id] ?? [];
            if (in_array($rubric, $store['permanent'] ?? [], true)) {
                $lines = self::merge_records($lines, record_manager::values(
                    $agent,
                    $rubric,
                    $history,
                    $store['records'][(int) $agent->id] ?? []
                ));
            }
            return $lines;
        }
        $lines = [];
        $params = ['campaignid' => $agent->campaignid, 'agentid' => $agent->id, 'rubric' => $rubric];
        foreach ($DB->get_records('ose_line', $params, 'id') as $line) {
            $lines[] = (array) json_decode((string) $line->data, true);
        }
        if (record_manager::is_permanent(settings::of_record((int) $agent->campaignid), $rubric)) {
            $lines = self::merge_records($lines, record_manager::values($agent, $rubric, $history));
        }
        return $lines;
    }

    /**
     * Ajoute aux lignes de la déclaration les entrées du dossier permanent qu'elles ne portent
     * pas déjà (une ligne versée au dossier n'est pas comptée deux fois).
     *
     * @param array[] $lines Lignes de la déclaration.
     * @param array[] $records Entrées du dossier.
     * @return array[]
     */
    private static function merge_records(array $lines, array $records): array {
        $seen = [];
        foreach ($lines as $values) {
            $seen[record_manager::fingerprint($values)] = true;
        }
        foreach ($records as $values) {
            $key = record_manager::fingerprint($values);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $lines[] = $values;
            }
        }
        return $lines;
    }

    /**
     * Formations obligatoires et leur réalisation : une formation déclarée réalisée dont
     * l'intitulé contient celui de la formation obligatoire (types de formation au décompte
     * « formation obligatoire », sinon liste « formations_obligatoires »).
     *
     * @param \stdClass $agent Agent.
     * @param settings $settings Paramétrage.
     * @return bool[] Formation obligatoire => réalisée.
     */
    public static function mandatory(\stdClass $agent, settings $settings): array {
        $done = [];
        $titlefield = $settings->text('champ_formation');
        $donefield = $settings->text('champ_formation_realisee');
        $realised = $settings->text('realise_defaut');
        // Une formation suivie une année précédente et gardée au dossier permanent compte encore.
        $declared = self::declared($agent, $settings->text('rubrique_formations'), true);
        foreach ($settings->mandatory_trainings() as $mandatory) {
            $done[$mandatory] = false;
            foreach ($declared as $values) {
                $title = \core_text::strtolower((string) ($values[$titlefield] ?? ''));
                $isdone = $donefield === '' || (string) ($values[$donefield] ?? '') === $realised;
                if ($isdone && $title !== '' && strpos($title, \core_text::strtolower($mandatory)) !== false) {
                    $done[$mandatory] = true;
                }
            }
        }
        return $done;
    }

    /**
     * Publications : déclarées (présentes ou non dans HAL) et publications HAL non déclarées,
     * des années récentes. Une publication HAL est reconnue par son DOI, sinon par son titre
     * (part du titre retrouvée dans la référence déclarée au moins égale au seuil).
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param settings $settings Paramétrage.
     * @return array declared (reference, year, hal), hal (title, year, doctype, position, authors).
     */
    public static function publications(\stdClass $campaign, \stdClass $agent, settings $settings): array {
        global $DB;

        $years = (int) ($settings->number('annees_publications') ?? 0);
        $first = $years > 0 ? (int) date('Y', (int) $campaign->startdate) - $years + 1 : 0;
        // Sans seuil réglé, seul un titre retrouvé en entier rapproche une référence de HAL.
        $threshold = (float) ($settings->number('seuil_similarite_titre') ?? 1);
        $hal = [];
        $store = self::preloaded((int) $campaign->id, (int) $agent->id);
        $lines = $store ? ($store['hal'][(int) $agent->id] ?? []) : $DB->get_records('ose_source_line', [
            'campaignid' => $campaign->id, 'agentid' => $agent->id, 'sourcetype' => \mod_ose\local\source\c2::CODE], 'id');
        foreach ($lines as $line) {
            $data = (array) json_decode((string) $line->data, true);
            $halid = (string) ($data['halid'] ?? '');
            if ($halid === '' || isset($hal[$halid]) || ($first && (int) ($data['year'] ?? 0) && (int) $data['year'] < $first)) {
                continue;
            }
            $hal[$halid] = (object) ['halid' => $halid, 'doi' => \core_text::strtolower(trim((string) ($data['doi'] ?? ''))),
                'title' => (string) ($data['title'] ?? ''), 'year' => (string) ($data['year'] ?? ''),
                'doctype' => (string) ($data['doctype'] ?? ''), 'authors' => (string) ($data['authors'] ?? ''),
                'position' => self::position($agent, (string) ($data['authors'] ?? '')), 'declared' => false];
        }
        $declared = [];
        $reffield = $settings->text('champ_reference');
        $yearfield = $settings->text('champ_annee');
        foreach (self::declared($agent, $settings->text('rubrique_publications')) as $values) {
            $reference = (string) ($values[$reffield] ?? '');
            $year = (string) ($values[$yearfield] ?? '');
            if ($first && (int) $year && (int) $year < $first) {
                continue;
            }
            $match = self::match($reference, $hal, $threshold);
            if ($match) {
                $hal[$match]->declared = true;
            }
            $declared[] = (object) ['reference' => $reference, 'year' => $year, 'hal' => $match];
        }
        return ['declared' => $declared, 'hal' => array_values(array_filter($hal, static function ($doc): bool {
            return !$doc->declared;
        })), 'all' => array_values($hal)];
    }

    /**
     * Publication HAL que désigne une référence déclarée.
     *
     * @param string $reference Référence déclarée.
     * @param \stdClass[] $hal Publications HAL par identifiant.
     * @param float $threshold Seuil de similarité du titre.
     * @return string Identifiant HAL, vide si aucune.
     */
    public static function match(string $reference, array $hal, float $threshold): string {
        if (preg_match('~10\.\d{4,9}/[^\s,;]+~i', $reference, $m)) {
            $doi = \core_text::strtolower(rtrim($m[0], '.'));
            foreach ($hal as $id => $doc) {
                if ($doc->doi !== '' && $doc->doi === $doi) {
                    return (string) $id;
                }
            }
        }
        $text = \mod_ose\local\matching\name_matcher::normalise($reference);
        $best = '';
        $bestscore = 0.0;
        foreach ($hal as $id => $doc) {
            $title = \mod_ose\local\matching\name_matcher::normalise($doc->title);
            if ($title === '' || $text === '') {
                continue;
            }
            $score = self::similarity($title, $text);
            if ($score >= $threshold && $score > $bestscore) {
                [$best, $bestscore] = [(string) $id, $score];
            }
        }
        return $best;
    }

    /**
     * Similarité d'un titre et d'une référence : part du titre que la référence contient (1 si
     * elle le contient en entier).
     *
     * @param string $title Titre normalisé.
     * @param string $text Référence normalisée.
     * @return float Entre 0 et 1.
     */
    public static function similarity(string $title, string $text): float {
        if (strpos($text, $title) !== false) {
            return 1.0;
        }
        $words = array_filter(explode(' ', $title), 'strlen');
        if (!$words) {
            return 0.0;
        }
        $found = 0;
        $haystack = ' ' . $text . ' ';
        foreach ($words as $word) {
            $found += strpos($haystack, ' ' . $word . ' ') !== false ? 1 : 0;
        }
        return $found / count($words);
    }

    /**
     * Place de l'agent dans la liste des auteurs.
     *
     * @param \stdClass $agent Agent.
     * @param string $authors Auteurs, séparés par des virgules.
     * @return string Libellé (premier, dernier, n-ième), vide si l'agent n'y est pas reconnu.
     */
    public static function position(\stdClass $agent, string $authors): string {
        $list = array_values(array_filter(array_map('trim', explode(',', $authors)), 'strlen'));
        foreach ($list as $index => $author) {
            if (\mod_ose\local\connector\hal_connector::is_author((string) $agent->lastname, (string) $agent->firstname, $author)) {
                if ($index === 0) {
                    return get_string('authorfirst', 'mod_ose');
                }
                if ($index === count($list) - 1) {
                    return get_string('authorlast', 'mod_ose');
                }
                return get_string('authornth', 'mod_ose', $index + 1);
            }
        }
        return '';
    }
}
