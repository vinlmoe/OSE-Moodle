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

namespace mod_ose\local\plan;

use mod_ose\local\campaign_manager;
use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\declaration\line_rules;
use mod_ose\local\journal;
use mod_ose\local\notification\mailer;
use mod_ose\local\prefill\line_builder;
use mod_ose\local\prefill\run_context;
use mod_ose\local\prefill\settings;
use mod_ose\local\source\sourcedef_manager;

/**
 * Prévisionnel amont : l'administration propose, l'enseignant complète et soumet, la direction
 * valide ligne à ligne les seules lignes que l'enseignant a ajoutées, modifiées ou supprimées.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_manager {
    /** Prévisionnel de l'agent : en saisie. */
    const PLAN_DRAFT = 'draft';
    /** Prévisionnel de l'agent : soumis à la direction. */
    const PLAN_SUBMITTED = 'submitted';
    /** Prévisionnel de l'agent : toutes ses lignes sont décidées. */
    const PLAN_VALIDATED = 'validated';

    /** Ligne proposée par l'administration, laissée telle quelle : réputée validée. */
    const LINE_ADMIN = 'admin';
    /** Ligne à valider par la direction. */
    const LINE_PENDING = 'pending';
    /** Ligne validée par la direction. */
    const LINE_VALIDATED = 'validated';
    /** Ligne ajoutée par l'enseignant et refusée : elle ne sert pas. */
    const LINE_REJECTED = 'rejected';

    /** Origine : proposition de l'administration. */
    const ORIGIN_ADMIN = 'admin';
    /** Origine : saisie de l'enseignant. */
    const ORIGIN_AGENT = 'agent';

    /** Correspondance des champs de la rubrique enseignement vers une source S1. */
    const S1_FIELDS = ['cursus' => 'cursus', 'module' => 'module', 'intitule' => 'title', 'heures' => 'hours',
        'type_heure' => 'hourtype', 'contexte' => 'context', 'heures_deplacement' => 'travelhours', 'commentaire' => 'comment'];

    /**
     * Champs d'une rubrique saisis au prévisionnel : tous, sauf la réalisation et le prévisionnel
     * de l'année suivante, qui se disent en fin d'année.
     *
     * @param line_rules $rules Règles de la campagne.
     * @param string $rubricid Rubrique.
     * @return array[] Champs du paramétrage.
     */
    public static function fields(line_rules $rules, string $rubricid): array {
        $skip = array_merge($rules->realisation_fields($rubricid), $rules->forecast_fields($rubricid));
        return array_values(array_filter($rules->settings->rubric($rubricid)['fields'] ?? [], static function (array $field) use (
            $skip
        ): bool {
            return !in_array($field['id'], $skip, true);
        }));
    }

    /**
     * Prévisionnel d'un agent, créé au besoin.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param bool $create Le créer s'il n'existe pas.
     * @return \stdClass|null
     */
    public static function plan(int $campaignid, int $agentid, bool $create = true): ?\stdClass {
        global $DB;

        $plan = $DB->get_record('ose_plan', ['campaignid' => $campaignid, 'agentid' => $agentid]);
        if ($plan || !$create) {
            return $plan ?: null;
        }
        $now = time();
        $plan = (object) ['campaignid' => $campaignid, 'agentid' => $agentid, 'state' => self::PLAN_DRAFT,
            'timecreated' => $now, 'timemodified' => $now];
        $plan->id = $DB->insert_record('ose_plan', $plan);
        return $DB->get_record('ose_plan', ['id' => $plan->id], '*', MUST_EXIST);
    }

    /**
     * Lignes du prévisionnel d'un agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return \stdClass[]
     */
    public static function lines(int $campaignid, int $agentid): array {
        global $DB;

        return $DB->get_records('ose_plan_line', ['campaignid' => $campaignid, 'agentid' => $agentid], 'rubric, id');
    }

    /**
     * L'agent peut-il encore modifier son prévisionnel ?
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass|null $plan Prévisionnel de l'agent.
     * @return bool
     */
    public static function editable(\stdClass $campaign, ?\stdClass $plan): bool {
        return $campaign->state !== campaign_manager::STATE_CLOTUREE && $campaign->planstate === campaign_manager::PLAN_SAISIE
            && (!$plan || $plan->state === self::PLAN_DRAFT) && !plan_options::locked_by_deadline(plan_options::get($campaign));
    }

    /**
     * Ce que les paramètres permettent à l'enseignant sur une ligne : « add » (rubrique),
     * « edit » ou « delete » (ligne). Ses propres lignes, il peut toujours les reprendre.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $action add, edit ou delete.
     * @param string $rubricid Rubrique.
     * @param \stdClass|null $line Ligne, pour edit et delete.
     * @return bool
     */
    public static function allowed(\stdClass $campaign, string $action, string $rubricid, ?\stdClass $line = null): bool {
        $options = plan_options::get($campaign);
        if ($line && $line->origin === self::ORIGIN_AGENT) {
            return true;
        }
        if (!plan_options::rubric_open($options, $rubricid)) {
            return false;
        }
        $keys = ['add' => 'canadd', 'edit' => 'canedit', 'delete' => 'candelete'];
        return !empty($options[$keys[$action] ?? '']);
    }

    /**
     * La direction peut-elle décider des lignes ?
     *
     * @param \stdClass $campaign Campagne.
     * @return bool
     */
    public static function decidable(\stdClass $campaign): bool {
        return $campaign->state !== campaign_manager::STATE_CLOTUREE
            && in_array($campaign->planstate, [campaign_manager::PLAN_SAISIE, campaign_manager::PLAN_VALIDATION], true);
    }

    /**
     * Préremplissage administratif : les lignes de la campagne précédente annoncées au
     * prévisionnel, et celles des rubriques reprises d'une année sur l'autre. Relancé, il
     * n'ajoute que les lignes qui manquent et ne touche à aucune ligne existante.
     *
     * @param \stdClass $campaign Campagne.
     * @return int Lignes ajoutées.
     */
    public static function prefill(\stdClass $campaign): int {
        global $DB, $USER;

        if (!in_array($campaign->planstate, [campaign_manager::PLAN_FERME, campaign_manager::PLAN_SAISIE], true)) {
            throw new \moodle_exception('error:planstate', 'mod_ose');
        }
        campaign_manager::require_not_closed($campaign);
        $context = new run_context($campaign, (object) ['id' => 0]);
        $previous = $context->previous_campaign();
        if (!$previous) {
            return 0;
        }
        $rules = new line_rules($context->settings);
        $options = plan_options::get($campaign);
        $known = [];
        $rs = $DB->get_recordset_select('ose_plan_line', 'campaignid = :campaignid AND prevref IS NOT NULL', [
            'campaignid' => $campaign->id], '', 'id, agentid, prevref');
        foreach ($rs as $line) {
            $known[$line->agentid . '|' . $line->prevref] = true;
        }
        $rs->close();

        $now = time();
        $added = 0;
        $plans = [];
        $transaction = $DB->start_delegated_transaction();
        $permanent = \mod_ose\local\record\record_manager::rubrics($context->settings);
        $rs = $DB->get_recordset('ose_line', ['campaignid' => $previous->id], 'id');
        foreach ($rs as $old) {
            if (!$context->settings->rubric($old->rubric)) {
                continue;
            }
            $data = (array) json_decode((string) $old->data, true);
            $announced = $options['prefillforecast'] && $rules->forecast($old->rubric, $data);
            $recurring = $options['prefillrecurring'] && in_array($old->rubric, line_builder::FROM_PREVIOUS, true)
                && !in_array($old->rubric, $permanent, true);
            if ((!$announced && !$recurring) || !plan_options::rubric_open($options, (string) $old->rubric)) {
                continue;
            }
            $agent = $context->agent_from_previous((int) $old->agentid);
            if (!$agent || isset($known[$agent->id . '|' . $old->ref])) {
                continue;
            }
            $known[$agent->id . '|' . $old->ref] = true;
            $values = self::clean_data($rules, $old->rubric, $data);
            if (!isset($plans[$agent->id])) {
                $plans[$agent->id] = self::plan((int) $campaign->id, (int) $agent->id);
            }
            $json = json_encode($values, JSON_UNESCAPED_UNICODE);
            $DB->insert_record('ose_plan_line', (object) ['campaignid' => $campaign->id, 'planid' => $plans[$agent->id]->id,
                'agentid' => $agent->id, 'rubric' => $old->rubric, 'origin' => self::ORIGIN_ADMIN, 'prevref' => $old->ref,
                'data' => $json, 'origdata' => $json, 'deleted' => 0, 'state' => self::LINE_ADMIN, 'usermodified' => $USER->id,
                'timecreated' => $now, 'timemodified' => $now]);
            $added++;
        }
        $rs->close();
        journal::add($campaign->oseid, $campaign->id, 'plan_prefilled', 'campaign', $campaign->id, ['lines' => $added]);
        $transaction->allow_commit();
        return $added;
    }

    /**
     * Ne garde que les champs du prévisionnel ; la date de l'an passé ne vaut pas pour l'année.
     *
     * @param line_rules $rules Règles.
     * @param string $rubricid Rubrique.
     * @param array $data Champs.
     * @return array
     */
    private static function clean_data(line_rules $rules, string $rubricid, array $data): array {
        $values = [];
        foreach (self::fields($rules, $rubricid) as $field) {
            $values[$field['id']] = $field['type'] === 'date' ? '' : trim((string) ($data[$field['id']] ?? ''));
        }
        return $values;
    }

    /**
     * Vérifie et normalise les valeurs saisies.
     *
     * @param line_rules $rules Règles.
     * @param string $rubricid Rubrique.
     * @param array $values Champ => valeur.
     * @return array [données, erreurs (champ => message)]
     */
    public static function check(line_rules $rules, string $rubricid, array $values): array {
        if (!$rules->settings->rubric($rubricid)) {
            return [[], ['_line' => get_string('error:rubricclosed', 'mod_ose')]];
        }
        $data = [];
        $errors = [];
        foreach (self::fields($rules, $rubricid) as $field) {
            [$value, $error] = $rules->normalise($field, $values[$field['id']] ?? '');
            if ($error !== '') {
                $errors[$field['id']] = get_string($error, 'mod_ose', format_string($field['label']));
            } else if ($value !== '' && $field['type'] === 'list' && !in_array($value, self::choices($rules, $field), true)) {
                $errors[$field['id']] = get_string('linenotinlist', 'mod_ose', (object) ['field' => format_string($field['label']),
                    'value' => $value]);
            }
            $data[$field['id']] = $value;
        }
        if (!$errors && implode('', $data) === '') {
            $errors['_line'] = get_string('error:planempty', 'mod_ose');
        }
        return [$data, $errors];
    }

    /**
     * eqTD prévu d'une ligne : la formule de la rubrique, l'activité comptée comme réalisée.
     *
     * @param line_rules $rules Règles.
     * @param string $rubricid Rubrique.
     * @param array $data Champs.
     * @param \stdClass $agent Agent.
     * @return float|null
     */
    public static function eqtd(line_rules $rules, string $rubricid, array $data, \stdClass $agent): ?float {
        if (!$rules->counts_for_service($rubricid)) {
            return null;
        }
        foreach ($rules->realisation_fields($rubricid) as $fieldid) {
            $data[$fieldid] = $rules->counted_values($rubricid, $fieldid)[0] ?? '';
        }
        $full = $rules->settings->fields($rubricid, $data);
        return $full === null ? null : $rules->settings->eqtd($rubricid, $full, $agent);
    }

    /**
     * Ajoute une ligne saisie par l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @param line_rules $rules Règles.
     * @param string $rubricid Rubrique.
     * @param array $values Champ => valeur.
     * @return array [ligne ou null, erreurs]
     */
    public static function add(\stdClass $campaign, \stdClass $agent, line_rules $rules, string $rubricid, array $values): array {
        global $DB, $USER;

        $plan = self::plan((int) $campaign->id, (int) $agent->id);
        if (!self::editable($campaign, $plan)) {
            throw new \moodle_exception('error:plannotopen', 'mod_ose');
        }
        if (!self::allowed($campaign, 'add', $rubricid)) {
            throw new \moodle_exception('error:plannotallowed', 'mod_ose');
        }
        [$data, $errors] = self::check($rules, $rubricid, $values);
        if ($errors) {
            return [null, $errors];
        }
        $now = time();
        $line = (object) ['campaignid' => $campaign->id, 'planid' => $plan->id, 'agentid' => $agent->id, 'rubric' => $rubricid,
            'origin' => self::ORIGIN_AGENT, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'deleted' => 0,
            'state' => self::LINE_PENDING, 'usermodified' => $USER->id, 'timecreated' => $now, 'timemodified' => $now];
        $line->id = $DB->insert_record('ose_plan_line', $line);
        self::trace($campaign, 'plan_line_added', $line, null, $line->data);
        self::touch($plan);
        return [$DB->get_record('ose_plan_line', ['id' => $line->id]), []];
    }

    /**
     * Modifie une ligne. Une proposition de l'administration modifiée passe à valider ; rendue à
     * ses valeurs d'origine, elle redevient la proposition.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne.
     * @param line_rules $rules Règles.
     * @param array $values Champ => valeur.
     * @return array [ligne ou null, erreurs]
     * @param string|null $stamp Version affichée (stamp()) ; null pour ne pas la contrôler.
     */
    public static function update(
        \stdClass $campaign,
        \stdClass $line,
        line_rules $rules,
        array $values,
        ?string $stamp = null
    ): array {
        return self::guarded($line, $stamp, function (\stdClass $fresh) use ($campaign, $rules, $values): array {
            return self::update_line($campaign, $fresh, $rules, $values);
        });
    }

    /**
     * Corps de update(), sous le verrou de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne relue sous verrou.
     * @param line_rules $rules Règles.
     * @param array $values Champ => valeur.
     * @return array [ligne ou null, erreurs]
     */
    private static function update_line(\stdClass $campaign, \stdClass $line, line_rules $rules, array $values): array {
        global $DB, $USER;

        $plan = $DB->get_record('ose_plan', ['id' => $line->planid], '*', MUST_EXIST);
        if (!self::editable($campaign, $plan) || $line->deleted) {
            throw new \moodle_exception('error:plannotopen', 'mod_ose');
        }
        if (!self::allowed($campaign, 'edit', (string) $line->rubric, $line)) {
            throw new \moodle_exception('error:plannotallowed', 'mod_ose');
        }
        [$data, $errors] = self::check($rules, (string) $line->rubric, $values);
        if ($errors) {
            return [null, $errors];
        }
        $state = self::LINE_PENDING;
        if ($line->origin === self::ORIGIN_ADMIN && !self::differs($data, (array) json_decode((string) $line->origdata, true))) {
            $state = self::LINE_ADMIN;
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $DB->update_record('ose_plan_line', (object) ['id' => $line->id, 'data' => $json,
            'state' => $state, 'reason' => null, 'decidedby' => 0, 'timedecided' => 0, 'usermodified' => $USER->id,
            'timemodified' => time()]);
        self::trace($campaign, 'plan_line_updated', $line, $line->data, $json);
        self::touch($plan);
        return [$DB->get_record('ose_plan_line', ['id' => $line->id]), []];
    }

    /**
     * Supprime une ligne : celle de l'agent disparaît, celle de l'administration est marquée
     * supprimée et passe à valider.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne.
     * @param string|null $stamp Version affichée (stamp()) ; null pour ne pas la contrôler.
     */
    public static function delete(\stdClass $campaign, \stdClass $line, ?string $stamp = null): void {
        self::guarded($line, $stamp, function (\stdClass $fresh) use ($campaign): void {
            self::delete_line($campaign, $fresh);
        });
    }

    /**
     * Corps de delete(), sous le verrou de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne relue sous verrou.
     */
    private static function delete_line(\stdClass $campaign, \stdClass $line): void {
        global $DB, $USER;

        $plan = $DB->get_record('ose_plan', ['id' => $line->planid], '*', MUST_EXIST);
        if (!self::editable($campaign, $plan)) {
            throw new \moodle_exception('error:plannotopen', 'mod_ose');
        }
        if (!self::allowed($campaign, 'delete', (string) $line->rubric, $line)) {
            throw new \moodle_exception('error:plannotallowed', 'mod_ose');
        }
        self::trace($campaign, 'plan_line_deleted', $line, $line->data, null);
        if ($line->origin === self::ORIGIN_AGENT) {
            $DB->delete_records('ose_plan_line', ['id' => $line->id]);
        } else {
            $DB->update_record('ose_plan_line', (object) ['id' => $line->id, 'deleted' => 1, 'state' => self::LINE_PENDING,
                'reason' => null, 'decidedby' => 0, 'timedecided' => 0, 'usermodified' => $USER->id, 'timemodified' => time()]);
        }
        self::touch($plan);
    }

    /**
     * Rend une proposition de l'administration telle qu'elle était.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne.
     * @param string|null $stamp Version affichée (stamp()) ; null pour ne pas la contrôler.
     */
    public static function restore(\stdClass $campaign, \stdClass $line, ?string $stamp = null): void {
        self::guarded($line, $stamp, function (\stdClass $fresh) use ($campaign): void {
            self::restore_line($campaign, $fresh);
        });
    }

    /**
     * Corps de restore(), sous le verrou de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne relue sous verrou.
     */
    private static function restore_line(\stdClass $campaign, \stdClass $line): void {
        global $DB, $USER;

        $plan = $DB->get_record('ose_plan', ['id' => $line->planid], '*', MUST_EXIST);
        if (!self::editable($campaign, $plan) || $line->origin !== self::ORIGIN_ADMIN) {
            throw new \moodle_exception('error:plannotopen', 'mod_ose');
        }
        self::trace($campaign, 'plan_line_restored', $line, $line->data, $line->origdata);
        $DB->update_record('ose_plan_line', (object) ['id' => $line->id, 'deleted' => 0, 'data' => $line->origdata,
            'state' => self::LINE_ADMIN, 'reason' => null, 'decidedby' => 0, 'timedecided' => 0, 'usermodified' => $USER->id,
            'timemodified' => time()]);
        self::touch($plan);
    }

    /**
     * L'agent soumet son prévisionnel à la direction. Selon les paramètres, la direction valide ses
     * seuls changements, toutes les lignes, ou rien : sans ligne à valider, il est validé d'emblée.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return \stdClass Le prévisionnel.
     */
    public static function submit(\stdClass $campaign, \stdClass $agent): \stdClass {
        global $DB, $USER;

        $plan = self::plan((int) $campaign->id, (int) $agent->id);
        if (!self::editable($campaign, $plan)) {
            throw new \moodle_exception('error:plannotopen', 'mod_ose');
        }
        $now = time();
        $validation = plan_options::get($campaign)['validation'];
        $transaction = $DB->start_delegated_transaction();
        if ($validation === plan_options::VALIDATION_ALL) {
            // Les propositions laissées telles quelles passent elles aussi par la direction.
            $DB->set_field('ose_plan_line', 'state', self::LINE_PENDING, ['planid' => $plan->id, 'state' => self::LINE_ADMIN]);
        } else if ($validation === plan_options::VALIDATION_NONE) {
            // Validation d'office : les changements de l'enseignant sont retenus tels quels.
            $DB->execute('UPDATE {ose_plan_line} SET state = :validated, decidedby = 0, timedecided = :now
                           WHERE planid = :planid AND state = :pending', ['validated' => self::LINE_VALIDATED, 'now' => $now,
                'planid' => $plan->id, 'pending' => self::LINE_PENDING]);
        }
        $DB->update_record('ose_plan', (object) ['id' => $plan->id, 'state' => self::PLAN_SUBMITTED, 'timesubmitted' => $now,
            'submittedby' => $USER->id, 'timemodified' => $now]);
        journal::add($campaign->oseid, $campaign->id, 'plan_submitted', 'plan', $plan->id, ['agentid' => (int) $agent->id]);
        self::trigger(\mod_ose\event\plan_submitted::class, $campaign, $plan, $agent);
        self::settle($campaign, (int) $plan->id);
        $transaction->allow_commit();
        return $DB->get_record('ose_plan', ['id' => $plan->id], '*', MUST_EXIST);
    }

    /**
     * La direction rend le prévisionnel à l'enseignant, qui peut de nouveau le modifier. Le motif
     * est obligatoire : l'enseignant le lit en tête de son prévisionnel et le reçoit par courriel.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $plan Prévisionnel, tel qu'il était affiché.
     * @param string $reason Motif.
     */
    public static function give_back(\stdClass $campaign, \stdClass $plan, string $reason): void {
        global $DB;

        $reason = trim($reason);
        if ($reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        if (!self::decidable($campaign) || $plan->state === self::PLAN_DRAFT) {
            throw new \moodle_exception('error:planstate', 'mod_ose');
        }
        $lock = self::lock((int) $plan->id);
        try {
            $transaction = $DB->start_delegated_transaction();
            // Un prévisionnel rendu ou rappelé entre l'affichage et l'envoi n'est pas rendu deux fois.
            if ($DB->get_field('ose_plan', 'state', ['id' => $plan->id]) !== $plan->state) {
                $transaction->rollback(new \moodle_exception('error:planstate', 'mod_ose'));
            }
            $DB->execute(
                'UPDATE {ose_plan} SET state = :draft, timemodified = :now WHERE id = :id AND state = :state',
                ['draft' => self::PLAN_DRAFT, 'now' => time(), 'id' => $plan->id, 'state' => $plan->state]
            );
            $logid = journal::add($campaign->oseid, $campaign->id, 'plan_given_back', 'plan', $plan->id, [
                'agentid' => (int) $plan->agentid, 'reason' => $reason]);
            $userid = (int) $DB->get_field('ose_agent', 'userid', ['id' => $plan->agentid]);
            if ($userid) {
                mailer::queue($campaign, mailer::TYPE_PLANGIVENBACK, 0, $userid, $logid);
            }
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        mailer::send_queued((int) $campaign->id);
    }

    /**
     * Motif du dernier retour à l'enseignant, tant que le prévisionnel est en saisie après ce
     * retour ; vide sinon.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass|null $plan Prévisionnel.
     * @return string
     */
    public static function given_back_reason(\stdClass $campaign, ?\stdClass $plan): string {
        global $DB;

        if (!$plan || $plan->state !== self::PLAN_DRAFT || !(int) $plan->timesubmitted) {
            return '';
        }
        // Le dernier geste qui a remis le prévisionnel en saisie : un rappel par l'enseignant
        // n'a pas de motif, et ne doit pas faire réapparaître celui d'un retour plus ancien.
        $entries = $DB->get_records_select(
            'ose_log',
            "campaignid = :campaignid AND objecttype = :objecttype AND objectid = :planid AND action IN (:given, :recalled)",
            ['campaignid' => $campaign->id, 'objecttype' => 'plan', 'planid' => $plan->id, 'given' => 'plan_given_back',
                'recalled' => 'plan_recalled'],
            'id DESC',
            'id, action, detail',
            0,
            1
        );
        $entry = reset($entries);
        if (!$entry || $entry->action !== 'plan_given_back') {
            return '';
        }
        return (string) (json_decode((string) $entry->detail, true)['reason'] ?? '');
    }

    /**
     * L'enseignant peut-il rappeler son prévisionnel soumis ? Tant que la direction n'a rien
     * décidé depuis la soumission, que la saisie reste ouverte et l'échéance non passée.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass|null $plan Prévisionnel.
     * @return bool
     */
    public static function can_recall(\stdClass $campaign, ?\stdClass $plan): bool {
        global $DB;

        if (
            !$plan || $plan->state !== self::PLAN_SUBMITTED || $campaign->state === campaign_manager::STATE_CLOTUREE
                || $campaign->planstate !== campaign_manager::PLAN_SAISIE
                || plan_options::locked_by_deadline(plan_options::get($campaign))
        ) {
            return false;
        }
        return !$DB->record_exists_select(
            'ose_plan_line',
            'planid = :planid AND decidedby > 0 AND timedecided >= :since',
            ['planid' => $plan->id, 'since' => (int) $plan->timesubmitted]
        );
    }

    /**
     * L'enseignant rappelle son prévisionnel soumis pour le modifier. Les propositions laissées
     * telles quelles, que la soumission avait passées à valider, redeviennent des propositions.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $agent Agent.
     * @return \stdClass Le prévisionnel.
     */
    public static function recall(\stdClass $campaign, \stdClass $agent): \stdClass {
        global $DB;

        $plan = self::plan((int) $campaign->id, (int) $agent->id, false);
        if (!self::can_recall($campaign, $plan)) {
            throw new \moodle_exception('error:plannotrecallable', 'mod_ose');
        }
        $lock = self::lock((int) $plan->id);
        try {
            $transaction = $DB->start_delegated_transaction();
            // Une décision ou un retour de la direction arrivé entre l'affichage et l'envoi l'emporte.
            $decided = $DB->record_exists_select(
                'ose_plan_line',
                'planid = :planid AND decidedby > 0 AND timedecided >= :since',
                ['planid' => $plan->id, 'since' => (int) $plan->timesubmitted]
            );
            if ($decided || $DB->get_field('ose_plan', 'state', ['id' => $plan->id]) !== self::PLAN_SUBMITTED) {
                $transaction->rollback(new \moodle_exception('error:plannotrecallable', 'mod_ose'));
            }
            $DB->execute(
                'UPDATE {ose_plan} SET state = :draft, timemodified = :now WHERE id = :id AND state = :submitted',
                ['draft' => self::PLAN_DRAFT, 'now' => time(), 'id' => $plan->id, 'submitted' => self::PLAN_SUBMITTED]
            );
            foreach ($DB->get_records('ose_plan_line', ['planid' => $plan->id, 'state' => self::LINE_PENDING]) as $line) {
                $data = (array) json_decode((string) $line->data, true);
                $untouched = $line->origin === self::ORIGIN_ADMIN && !$line->deleted
                    && !self::differs($data, (array) json_decode((string) $line->origdata, true));
                if ($untouched) {
                    $DB->set_field('ose_plan_line', 'state', self::LINE_ADMIN, ['id' => $line->id]);
                }
            }
            journal::add($campaign->oseid, $campaign->id, 'plan_recalled', 'plan', $plan->id, ['agentid' => (int) $agent->id]);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        return $DB->get_record('ose_plan', ['id' => $plan->id], '*', MUST_EXIST);
    }

    /**
     * Verrou d'un prévisionnel : rappel par l'enseignant et retour par la direction ne se
     * croisent pas ; le second lit l'état laissé par le premier et refuse s'il a changé.
     *
     * @param int $planid Prévisionnel.
     * @return \core\lock\lock
     */
    private static function lock(int $planid): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_plan')->get_lock('ose_plan_' . $planid, 10);
        if (!$lock) {
            throw new \moodle_exception('error:locktimeout', 'mod_ose');
        }
        return $lock;
    }

    /**
     * Décision de la direction sur une ligne à valider. Refus : une ligne ajoutée est écartée,
     * une proposition modifiée ou supprimée revient à la proposition de l'administration.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne.
     * @param bool $accept Valider ou refuser.
     * @param string $reason Motif, obligatoire pour un refus.
     * @return \stdClass La ligne à jour.
     * @param string|null $stamp Version affichée (stamp()) ; null pour ne pas la contrôler.
     */
    public static function decide(
        \stdClass $campaign,
        \stdClass $line,
        bool $accept,
        string $reason = '',
        ?string $stamp = null
    ): \stdClass {
        return self::guarded($line, $stamp, function (\stdClass $fresh) use ($campaign, $accept, $reason): \stdClass {
            return self::decide_line($campaign, $fresh, $accept, $reason);
        });
    }

    /**
     * Corps de decide(), sous le verrou de l'agent.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne relue sous verrou.
     * @param bool $accept Valider ou refuser.
     * @param string $reason Motif.
     * @return \stdClass La ligne à jour.
     */
    private static function decide_line(\stdClass $campaign, \stdClass $line, bool $accept, string $reason): \stdClass {
        global $DB, $USER;

        $reason = trim($reason);
        if (!self::decidable($campaign)) {
            throw new \moodle_exception('error:planstate', 'mod_ose');
        }
        if ($line->state !== self::LINE_PENDING) {
            throw new \moodle_exception('error:plandecided', 'mod_ose');
        }
        if (!$accept && $reason === '') {
            throw new \moodle_exception('error:reasonrequired', 'mod_ose');
        }
        $now = time();
        $update = (object) ['id' => $line->id, 'decidedby' => $USER->id, 'timedecided' => $now, 'timemodified' => $now,
            'reason' => $reason === '' ? null : $reason];
        $untouched = $line->origin === self::ORIGIN_ADMIN && !$line->deleted
            && !self::differs((array) json_decode((string) $line->data, true), (array) json_decode((string) $line->origdata, true));
        if ($accept) {
            $update->state = self::LINE_VALIDATED;
        } else if ($untouched) {
            // Proposition soumise telle quelle (toutes les lignes à valider) : refusée, elle est écartée.
            $update->state = self::LINE_REJECTED;
        } else if ($line->origin === self::ORIGIN_ADMIN) {
            $update->state = self::LINE_ADMIN;
            $update->data = $line->origdata;
            $update->deleted = 0;
        } else {
            $update->state = self::LINE_REJECTED;
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            self::write_decision($campaign, $line, $accept, $reason, $update);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        $plan = $DB->get_record('ose_plan', ['id' => $line->planid], '*', MUST_EXIST);
        $agent = $DB->get_record('ose_agent', ['id' => $line->agentid], '*', MUST_EXIST);
        self::trigger(\mod_ose\event\plan_line_decided::class, $campaign, $plan, $agent);
        if (!$accept) {
            mailer::send_queued((int) $campaign->id);
        }
        return $DB->get_record('ose_plan_line', ['id' => $line->id], '*', MUST_EXIST);
    }

    /**
     * Écritures d'une décision, dans la transaction de decide_line().
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $line Ligne.
     * @param bool $accept Valider ou refuser.
     * @param string $reason Motif.
     * @param \stdClass $update Mise à jour de la ligne.
     */
    private static function write_decision(
        \stdClass $campaign,
        \stdClass $line,
        bool $accept,
        string $reason,
        \stdClass $update
    ): void {
        global $DB;

        $DB->update_record('ose_plan_line', $update);
        if (!$accept) {
            // L'enseignant apprend le refus et son motif par courriel : une ligne, un envoi.
            $userid = (int) $DB->get_field('ose_agent', 'userid', ['id' => $line->agentid]);
            if ($userid) {
                mailer::queue($campaign, mailer::TYPE_PLANREFUSED, 0, $userid, (int) $line->id);
            }
        }
        journal::add($campaign->oseid, $campaign->id, 'plan_line_decided', 'plan_line', $line->id, [
            'agentid' => (int) $line->agentid, 'accept' => $accept, 'reason' => $reason, 'state' => $update->state,
            'before' => json_decode((string) $line->data, true), 'after' => isset($update->data)
                ? json_decode((string) $update->data, true) : json_decode((string) $line->data, true)]);
        self::settle($campaign, (int) $line->planid);
    }

    /**
     * Version d'une ligne du prévisionnel : ce qu'elle dit et où elle en est. Une page la reçoit à
     * l'affichage et la renvoie ; si elle a changé entre-temps, l'envoi est refusé.
     *
     * @param \stdClass $line Ligne.
     * @return string Empreinte.
     */
    public static function stamp(\stdClass $line): string {
        return sha1(json_encode([(string) $line->data, (int) $line->deleted, (string) $line->state,
            (int) $line->timemodified, (int) $line->usermodified]));
    }

    /**
     * Exécute une écriture sur une ligne sous le verrou de l'agent, sur la ligne relue : deux
     * personnes (l'agent et la direction) peuvent agir sur la même ligne.
     *
     * @param \stdClass $line Ligne telle que la page l'a lue.
     * @param string|null $stamp Version affichée, ou null.
     * @param callable $action Reçoit la ligne relue.
     * @return mixed Ce que rend l'action.
     */
    private static function guarded(\stdClass $line, ?string $stamp, callable $action) {
        global $DB;

        return declaration_manager::locked((int) $line->agentid, function () use ($line, $stamp, $action, $DB) {
            $fresh = $DB->get_record('ose_plan_line', ['id' => $line->id]);
            if (!$fresh || ($stamp !== null && $stamp !== self::stamp($fresh))) {
                throw new \moodle_exception('error:planlinestale', 'mod_ose');
            }
            return $action($fresh);
        });
    }

    /**
     * Un prévisionnel soumis dont aucune ligne n'est plus à valider est validé.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $planid Prévisionnel.
     */
    private static function settle(\stdClass $campaign, int $planid): void {
        global $DB, $USER;

        $plan = $DB->get_record('ose_plan', ['id' => $planid], '*', MUST_EXIST);
        if ($plan->state !== self::PLAN_SUBMITTED) {
            return;
        }
        if ($DB->record_exists('ose_plan_line', ['planid' => $planid, 'state' => self::LINE_PENDING])) {
            return;
        }
        $now = time();
        $DB->update_record('ose_plan', (object) ['id' => $planid, 'state' => self::PLAN_VALIDATED, 'timedecided' => $now,
            'decidedby' => $USER->id, 'timemodified' => $now]);
        journal::add($campaign->oseid, $campaign->id, 'plan_validated', 'plan', $planid, ['agentid' => (int) $plan->agentid]);
    }

    /**
     * Lignes retenues : propositions laissées telles quelles et lignes validées, non supprimées.
     *
     * @param int $campaignid Campagne.
     * @param int[]|null $agentids Agents, ou tous.
     * @return \stdClass[]
     */
    public static function retained(int $campaignid, ?array $agentids = null): array {
        global $DB;

        $params = ['campaignid' => $campaignid, 'admin' => self::LINE_ADMIN, 'validated' => self::LINE_VALIDATED];
        $where = 'campaignid = :campaignid AND deleted = 0 AND state IN (:admin, :validated)';
        if ($agentids !== null) {
            if (!$agentids) {
                return [];
            }
            [$insql, $inparams] = $DB->get_in_or_equal($agentids, SQL_PARAMS_NAMED);
            $where .= " AND agentid $insql";
            $params += $inparams;
        }
        return $DB->get_records_select('ose_plan_line', $where, $params, 'agentid, id');
    }

    /**
     * Le prévisionnel amont de la campagne sert-il au préremplissage ?
     *
     * @param \stdClass $campaign Campagne.
     * @return bool
     */
    public static function in_force(\stdClass $campaign): bool {
        return ($campaign->planstate ?? '') === campaign_manager::PLAN_VALIDE && plan_options::get($campaign)['useinprefill'];
    }

    /**
     * Continuité : lignes de grille d'une source saisie par l'enseignant, tirées de son
     * prévisionnel validé (rubrique enseignement vers S1), dans les restrictions de la source.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $sourcedef Source attendue.
     * @param \stdClass $agent Agent.
     * @return array Lignes de grille.
     */
    public static function grid_rows(\stdClass $campaign, \stdClass $sourcedef, \stdClass $agent): array {
        if (!self::in_force($campaign) || $sourcedef->sourcetype !== 'S1') {
            return [];
        }
        $restrictions = sourcedef_manager::restrictions($sourcedef);
        $rows = [];
        foreach (self::retained((int) $campaign->id, [(int) $agent->id]) as $line) {
            if ($line->rubric !== line_builder::TEACHING) {
                continue;
            }
            $data = (array) json_decode((string) $line->data, true);
            $row = ['agent' => $agent->lastname . ' ' . $agent->firstname];
            foreach (self::S1_FIELDS as $from => $to) {
                $row[$to] = (string) ($data[$from] ?? '');
            }
            if (!sourcedef_manager::outside($restrictions, $row)) {
                $rows[] = ['line' => count($rows) + 1, 'sheet' => '', 'data' => $row];
            }
        }
        return $rows;
    }

    /**
     * Deux jeux de valeurs diffèrent-ils ?
     *
     * @param array $a Valeurs.
     * @param array $b Valeurs.
     * @return bool
     */
    private static function differs(array $a, array $b): bool {
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $key) {
            if ((string) ($a[$key] ?? '') !== (string) ($b[$key] ?? '')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Note la modification du prévisionnel.
     *
     * @param \stdClass $plan Prévisionnel.
     */
    private static function touch(\stdClass $plan): void {
        global $DB;

        $DB->set_field('ose_plan', 'timemodified', time(), ['id' => $plan->id]);
    }

    /**
     * Déclenche un événement du prévisionnel.
     *
     * @param string $class Classe de l'événement.
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $plan Prévisionnel.
     * @param \stdClass $agent Agent.
     */
    private static function trigger(string $class, \stdClass $campaign, \stdClass $plan, \stdClass $agent): void {
        $params = [
            'objectid' => $plan->id,
            'context' => campaign_manager::context((int) $campaign->oseid),
            'other' => ['label' => $campaign->label, 'agentid' => (int) $agent->id],
        ];
        if (!empty($agent->userid)) {
            $params['relateduserid'] = (int) $agent->userid;
        }
        $class::create($params)->trigger();
    }

    /**
     * Valeurs permises d'un champ liste.
     *
     * @param line_rules $rules Règles de la campagne.
     * @param array $field Champ.
     * @return string[]
     */
    private static function choices(line_rules $rules, array $field): array {
        return $rules->settings->list((string) $field['list']);
    }

    /**
     * Garde la trace d'une action de l'enseignant sur son prévisionnel : valeurs avant et après.
     *
     * @param \stdClass $campaign Campagne.
     * @param string $action Action du journal.
     * @param \stdClass $line Ligne.
     * @param string|null $before Valeurs avant, en JSON.
     * @param string|null $after Valeurs après, en JSON.
     */
    private static function trace(\stdClass $campaign, string $action, \stdClass $line, ?string $before, ?string $after): void {
        journal::add($campaign->oseid, $campaign->id, $action, 'plan_line', (int) $line->id, [
            'agentid' => (int) $line->agentid, 'rubric' => (string) $line->rubric,
            'before' => $before === null ? null : json_decode($before, true),
            'after' => $after === null ? null : json_decode($after, true)]);
    }
}
