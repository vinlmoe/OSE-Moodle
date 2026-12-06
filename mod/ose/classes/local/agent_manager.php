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

namespace mod_ose\local;

/**
 * Agents d'une campagne : lecture, liste filtrée, enregistrement, cloisonnement des données
 * d'absence.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class agent_manager {
    /** Champs d'absence et de maladie : données sensibles, lues par peu de monde. */
    const SENSITIVE = ['onleave', 'leavestart', 'leaveend', 'leaveeqtd'];

    /** Champs qu'un enregistrement peut modifier. */
    const FIELDS = ['userid', 'hrid', 'lastname', 'firstname', 'shortname', 'email', 'campus', 'status', 'corps', 'discipline',
        'deptid', 'parttime', 'quota', 'januaryentry', 'onleave', 'leavestart', 'leaveend', 'leaveeqtd', 'included',
        'exclusionreason'];

    /** Colonnes de tri permises dans la liste. */
    const SORTABLE = ['lastname', 'status', 'campus', 'quota', 'included'];

    /**
     * Champs de la fiche dont les valeurs viennent d'une liste du paramétrage de la campagne, et
     * identifiant de cette liste (le même que lisent les contrôles et le préremplissage).
     */
    const LIST_FIELDS = ['status' => 'statuts_agent', 'campus' => 'campus'];

    /** Filtre de département : les agents qui n'en ont pas. */
    const NO_DEPARTMENT = -1;

    /**
     * Fiche de l'agent qu'est un utilisateur dans une campagne.
     *
     * @param int $campaignid Campagne.
     * @param int $userid Utilisateur.
     * @return \stdClass|null
     */
    public static function get_for_user(int $campaignid, int $userid): ?\stdClass {
        global $DB;

        return $DB->get_record('ose_agent', ['campaignid' => $campaignid, 'userid' => $userid], '*', IGNORE_MULTIPLE) ?: null;
    }

    /**
     * Dit si une personne peut lire la fiche d'un agent : la RH, le gestionnaire de la campagne, le
     * validateur et la direction (lecture de toutes les déclarations) lisent toutes les fiches ;
     * l'agent lit la sienne ; entre collègues, seul le responsable d'un département lit celles des
     * agents de ce département.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $agent Agent.
     * @param int $userid Personne qui lit.
     * @return bool
     */
    public static function can_view(\context_module $context, \stdClass $agent, int $userid): bool {
        if ((int) ($agent->userid ?? 0) === $userid && $userid > 0) {
            return true;
        }
        // La direction lit tout, agents sans département compris : sa capacité suffit, sans passer
        // par un département qu'un agent n'a pas toujours.
        $readers = ['mod/ose:managehr', 'mod/ose:managecampaign', 'mod/ose:verify', 'mod/ose:viewall'];
        if (has_any_capability($readers, $context, $userid)) {
            return true;
        }
        return !empty($agent->deptid) && responsibility::can_view_department($context, (int) $agent->deptid, $userid);
    }

    /**
     * Dit si une personne peut lire les dates d'absence et de maladie d'un agent : la RH, le
     * validateur, et l'agent pour les siennes.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $agent Agent.
     * @param int $userid Personne qui lit.
     * @return bool
     */
    public static function can_view_sensitive(\context_module $context, \stdClass $agent, int $userid): bool {
        if ((int) ($agent->userid ?? 0) === $userid && $userid > 0) {
            return true;
        }
        return has_any_capability(['mod/ose:managehr', 'mod/ose:verify'], $context, $userid);
    }

    /**
     * Fiche d'un agent telle qu'une personne a le droit de la lire.
     *
     * @param \context_module $context Contexte de l'activité.
     * @param \stdClass $agent Agent.
     * @param int $userid Personne qui lit.
     * @return \stdClass La fiche, sans les données d'absence si la personne n'y a pas droit.
     */
    public static function for_reader(\context_module $context, \stdClass $agent, int $userid): \stdClass {
        $agent = clone $agent;
        if (!self::can_view_sensitive($context, $agent, $userid)) {
            foreach (self::SENSITIVE as $field) {
                unset($agent->$field);
            }
        }
        return $agent;
    }

    /**
     * Conditions SQL de la liste des agents.
     *
     * @param int $campaignid Campagne.
     * @param array $filters search, deptid (NO_DEPARTMENT pour « sans département »), status, included ('' , '0' ou '1').
     * @return array [where, params].
     */
    private static function filter_sql(int $campaignid, array $filters): array {
        global $DB;

        $where = ['campaignid = :campaignid'];
        $params = ['campaignid' => $campaignid];
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $DB->sql_like_escape($search) . '%';
            $where[] = '(' . $DB->sql_like('lastname', ':s1', false, false)
                . ' OR ' . $DB->sql_like('firstname', ':s2', false, false)
                . ' OR ' . $DB->sql_like('email', ':s3', false, false) . ')';
            $params += ['s1' => $like, 's2' => $like, 's3' => $like];
        }
        $deptid = (int) ($filters['deptid'] ?? 0);
        if ($deptid === self::NO_DEPARTMENT) {
            $where[] = 'deptid IS NULL';
        } else if ($deptid > 0) {
            $where[] = 'deptid = :deptid';
            $params['deptid'] = $deptid;
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['included'] ?? '') !== '') {
            $where[] = 'included = :included';
            $params['included'] = (int) $filters['included'];
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Nombre d'agents répondant aux filtres.
     *
     * @param int $campaignid Campagne.
     * @param array $filters Filtres.
     * @return int
     */
    public static function count(int $campaignid, array $filters = []): int {
        global $DB;

        [$where, $params] = self::filter_sql($campaignid, $filters);
        return $DB->count_records_select('ose_agent', $where, $params);
    }

    /**
     * Agents répondant aux filtres.
     *
     * @param int $campaignid Campagne.
     * @param array $filters Filtres.
     * @param string $sort Colonne de tri.
     * @param string $dir ASC ou DESC.
     * @param int $limitfrom Première ligne.
     * @param int $limitnum Nombre de lignes.
     * @return \stdClass[]
     */
    public static function get_list(
        int $campaignid,
        array $filters = [],
        string $sort = 'lastname',
        string $dir = 'ASC',
        int $limitfrom = 0,
        int $limitnum = 0
    ): array {
        global $DB;

        [$where, $params] = self::filter_sql($campaignid, $filters);
        $sort = in_array($sort, self::SORTABLE, true) ? $sort : 'lastname';
        $dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        return $DB->get_records_select(
            'ose_agent',
            $where,
            $params,
            "$sort $dir, lastname ASC, firstname ASC, id ASC",
            '*',
            $limitfrom,
            $limitnum
        );
    }

    /**
     * Statuts présents parmi les agents d'une campagne, pour le filtre de la liste.
     *
     * @param int $campaignid Campagne.
     * @return string[]
     */
    public static function statuses(int $campaignid): array {
        global $DB;

        $statuses = $DB->get_fieldset_select('ose_agent', 'DISTINCT status', "campaignid = ? AND status <> ''", [$campaignid]);
        sort($statuses);
        return $statuses;
    }

    /**
     * Contrôle une fiche avant enregistrement.
     *
     * @param \stdClass $data Fiche.
     * @return string[] Champ => message.
     */
    public static function validate(\stdClass $data): array {
        $errors = [];
        if (trim((string) ($data->lastname ?? '')) === '') {
            $errors['lastname'] = get_string('required');
        }
        if (isset($data->quota) && ((float) $data->quota < 0 || (float) $data->quota > 100)) {
            $errors['quota'] = get_string('error:agentquota', 'mod_ose');
        }
        // L'exclusion d'un agent est toujours une décision : elle se motive.
        if (isset($data->included) && !$data->included && trim((string) ($data->exclusionreason ?? '')) === '') {
            $errors['exclusionreason'] = get_string('error:exclusionreason', 'mod_ose');
        }
        if (!empty($data->leavestart) && !empty($data->leaveend) && $data->leaveend < $data->leavestart) {
            $errors['leaveend'] = get_string('error:leavedates', 'mod_ose');
        }
        return $errors;
    }

    /**
     * Valeurs permises des champs de la fiche qui prennent leurs valeurs dans une liste du
     * paramétrage en vigueur. Une liste absente ou vide laisse le champ libre.
     *
     * @param int $campaignid Campagne.
     * @return array Champ => valeurs permises (vide : saisie libre).
     */
    public static function allowed_values(int $campaignid): array {
        $settings = new \mod_ose\local\prefill\settings($campaignid);
        $allowed = [];
        foreach (self::LIST_FIELDS as $field => $listid) {
            $allowed[$field] = $settings->list($listid);
        }
        return $allowed;
    }

    /**
     * Valeur de la liste qui correspond à une saisie, sans tenir compte de la casse ni des accents
     * (« VETO » d'un export RH est la valeur « Veto » de la liste).
     *
     * @param string[] $values Valeurs de la liste.
     * @param string $value Saisie.
     * @return string|null La valeur de la liste, nul si aucune ne correspond.
     */
    public static function canonical(array $values, string $value): ?string {
        $key = \mod_ose\local\import\table_reader::normalise_header($value);
        foreach ($values as $candidate) {
            if (\mod_ose\local\import\table_reader::normalise_header($candidate) === $key) {
                return $candidate;
            }
        }
        return null;
    }

    /**
     * Ramène les champs à valeurs de liste d'une ligne importée à la valeur de la liste, ou dit
     * pourquoi la ligne est refusée : même contrôle qu'à la saisie dans la fiche.
     *
     * @param array $allowed Champ => valeurs permises (allowed_values).
     * @param array $values Champ => valeur, complétées.
     * @param string[] $messages Messages de la ligne, complétés.
     * @return bool Faux si une valeur n'est pas dans sa liste.
     */
    public static function match_lists(array $allowed, array &$values, array &$messages): bool {
        $valid = true;
        foreach (array_keys(self::LIST_FIELDS) as $field) {
            if (empty($allowed[$field]) || !isset($values[$field]) || $values[$field] === '') {
                continue;
            }
            $match = self::canonical($allowed[$field], (string) $values[$field]);
            if ($match === null) {
                $messages[] = get_string('error:valuenotinlist', 'mod_ose', (object) ['value' => $values[$field],
                    'values' => implode(', ', $allowed[$field])]);
                $valid = false;
            } else {
                $values[$field] = $match;
            }
        }
        return $valid;
    }

    /**
     * Contrôle les champs à valeurs de liste. Une valeur déjà enregistrée qui n'est plus dans la
     * liste reste acceptée tant qu'on ne la change pas : la fiche d'une année précédente doit
     * pouvoir s'enregistrer, la valeur restant signalée par les contrôles de la campagne.
     *
     * @param array $allowed Champ => valeurs permises (allowed_values).
     * @param \stdClass $data Fiche.
     * @param \stdClass|null $original Fiche enregistrée, pour une modification.
     * @return string[] Erreurs par champ.
     */
    public static function check_lists(array $allowed, \stdClass $data, ?\stdClass $original = null): array {
        $errors = [];
        foreach (array_keys(self::LIST_FIELDS) as $field) {
            if (!property_exists($data, $field) || empty($allowed[$field])) {
                continue;
            }
            $value = trim((string) $data->$field);
            if ($value === '' || in_array($value, $allowed[$field], true)) {
                continue;
            }
            if ($original && (string) ($original->$field ?? '') === $value) {
                continue;
            }
            $errors[$field] = get_string('error:valuenotinlist', 'mod_ose', (object) ['value' => $value,
                'values' => implode(', ', $allowed[$field])]);
        }
        return $errors;
    }

    /**
     * Crée ou modifie un agent. Seuls les champs présents dans la fiche sont touchés.
     *
     * @param \stdClass $campaign Campagne.
     * @param \stdClass $data Fiche ; « id » pour une modification.
     * @param string $origin D'où vient l'enregistrement : form, import…
     * @return \stdClass L'agent enregistré.
     */
    public static function save(\stdClass $campaign, \stdClass $data, string $origin = 'form'): \stdClass {
        global $DB, $USER;

        campaign_manager::require_not_closed($campaign);
        $now = time();
        $existing = empty($data->id) ? null
            : $DB->get_record('ose_agent', ['id' => $data->id, 'campaignid' => $campaign->id], '*', MUST_EXIST);
        $record = $existing ? clone $existing : (object) ['campaignid' => $campaign->id, 'timecreated' => $now];
        $changed = [];
        foreach (self::FIELDS as $field) {
            if (!property_exists($data, $field)) {
                continue;
            }
            $value = $data->$field;
            if (in_array($field, ['userid', 'deptid'], true)) {
                $value = $value ? (int) $value : null;
            } else if ($field === 'leaveeqtd') {
                $value = ($value === '' || $value === null) ? null : (float) $value;
            } else if (is_string($value)) {
                $value = trim($value);
            }
            if (!$existing || (string) $existing->$field !== (string) $value) {
                $changed[] = $field;
            }
            $record->$field = $value;
        }
        if (!empty($record->included)) {
            $record->exclusionreason = '';
        }
        $errors = self::validate($record) + self::check_lists(self::allowed_values((int) $campaign->id), $record, $existing);
        if ($errors) {
            throw new \moodle_exception('error:agentinvalid', 'mod_ose', '', implode(' ', $errors));
        }
        if ($existing && !$changed) {
            return $existing;
        }
        $record->timemodified = $now;
        $record->usermodified = $USER->id;

        $transaction = $DB->start_delegated_transaction();
        if ($existing) {
            $DB->update_record('ose_agent', $record);
        } else {
            $record->id = $DB->insert_record('ose_agent', $record);
        }
        // Le journal dit quels champs ont changé, jamais les valeurs : il est lu par des
        // personnes qui n'ont pas droit aux données d'absence.
        journal::add($campaign->oseid, $campaign->id, $existing ? 'agent_updated' : 'agent_created', 'agent', $record->id, [
            'fields' => $changed,
            'origin' => $origin,
        ]);
        $transaction->allow_commit();

        \mod_ose\event\agent_saved::create([
            'objectid' => $record->id,
            'context' => campaign_manager::context($campaign->oseid),
            'relateduserid' => !empty($record->userid) ? $record->userid : null,
            'other' => ['label' => $campaign->label, 'created' => !$existing],
        ])->trigger();

        return $DB->get_record('ose_agent', ['id' => $record->id], '*', MUST_EXIST);
    }

    /**
     * Groupes d'agents inclus qui partagent la même adresse de courriel : des doublons probables.
     *
     * @param int $campaignid Campagne.
     * @return array Courriel (en minuscules) => agents.
     */
    public static function duplicates(int $campaignid): array {
        global $DB;

        $groups = [];
        $agents = $DB->get_records_select('ose_agent', "campaignid = ? AND email <> ''", [$campaignid], 'lastname, firstname');
        foreach ($agents as $agent) {
            $groups[\core_text::strtolower(trim($agent->email))][] = $agent;
        }
        return array_filter($groups, static function (array $agents): bool {
            return count($agents) > 1;
        });
    }

    /**
     * Copie dans une nouvelle campagne les agents inclus d'une autre, avec leur département. Ce
     * qui tient à l'année (congés, entrée au 1er janvier) n'est pas repris.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @param int[] $deptmap Ancien identifiant de département => nouvel identifiant.
     * @return int[] Ancien identifiant d'agent => nouvel identifiant.
     */
    public static function copy(\stdClass $campaign, \stdClass $previous, array $deptmap): array {
        global $DB, $USER;

        $map = [];
        $now = time();
        foreach ($DB->get_records('ose_agent', ['campaignid' => $previous->id, 'included' => 1], 'id') as $agent) {
            $oldid = $agent->id;
            unset($agent->id);
            $agent->campaignid = $campaign->id;
            $agent->deptid = $agent->deptid ? ($deptmap[$agent->deptid] ?? null) : null;
            $agent->januaryentry = 0;
            $agent->onleave = 0;
            $agent->leavestart = 0;
            $agent->leaveend = 0;
            $agent->leaveeqtd = null;
            $agent->timecreated = $now;
            $agent->timemodified = $now;
            $agent->usermodified = $USER->id;
            $map[$oldid] = (int) $DB->insert_record('ose_agent', $agent);
        }
        return $map;
    }

    /**
     * Copie les alias de noms d'une campagne dans une autre.
     *
     * @param \stdClass $campaign Nouvelle campagne.
     * @param \stdClass $previous Campagne reprise.
     * @param int[] $agentmap Ancien identifiant d'agent => nouvel identifiant.
     * @return int Nombre d'alias copiés.
     */
    public static function copy_aliases(\stdClass $campaign, \stdClass $previous, array $agentmap): int {
        global $DB, $USER;

        $count = 0;
        foreach ($DB->get_records('ose_alias', ['campaignid' => $previous->id], 'id') as $alias) {
            if ($alias->agentid && !isset($agentmap[$alias->agentid])) {
                // L'agent n'a pas été repris : son alias ne désignerait plus personne.
                continue;
            }
            unset($alias->id);
            $alias->campaignid = $campaign->id;
            $alias->agentid = $alias->agentid ? $agentmap[$alias->agentid] : null;
            $alias->timecreated = time();
            $alias->usermodified = $USER->id;
            $DB->insert_record('ose_alias', $alias);
            $count++;
        }
        return $count;
    }
}
