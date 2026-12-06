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

namespace mod_ose\local\calc;

use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\prefill\settings;

/**
 * Résultats enregistrés des agents (ose_result) : trois jeux distincts, « initial », « déclaré »
 * et « validé », chacun pour le réalisé et pour le prévisionnel.
 *
 * Le jeu initial se calcule sur l'instantané publié, sans jamais le modifier ; le jeu déclaré
 * sur la déclaration de l'agent ; le jeu validé sur les lignes que la vérification aura validées
 * (rien tant qu'aucune n'existe).
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class result_store {
    /** @var callable[] Fournisseurs de lignes par jeu, ajoutés par d'autres parties du module. */
    private static $providers = [];

    /**
     * Déclare d'où viennent les lignes d'un jeu (la vérification fournira le jeu validé).
     *
     * @param string $kind Jeu.
     * @param callable|null $provider fonction(int $campaignid, int $agentid): ?iterable ; nul pour retirer.
     */
    public static function set_provider(string $kind, ?callable $provider): void {
        if ($provider === null) {
            unset(self::$providers[$kind]);
        } else {
            self::$providers[$kind] = $provider;
        }
    }

    /**
     * Lignes d'un jeu pour un agent.
     *
     * @param string $kind Jeu.
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @return iterable|null Nul si le jeu n'existe pas (encore) pour cet agent.
     */
    public static function lines(string $kind, int $campaignid, int $agentid): ?iterable {
        global $DB;

        if (isset(self::$providers[$kind])) {
            return (self::$providers[$kind])($campaignid, $agentid);
        }
        $params = ['campaignid' => $campaignid, 'agentid' => $agentid];
        switch ($kind) {
            case campaign_calculator::KIND_INITIAL:
                $lines = $DB->get_records('ose_line_initial', $params, 'id', 'id, ref, rubric, data');
                return $lines ?: null;
            case campaign_calculator::KIND_DECLARED:
                if (!$DB->record_exists('ose_line', $params) && !$DB->record_exists('ose_line_initial', $params)) {
                    return null;
                }
                return $DB->get_records('ose_line', $params, 'id', 'id, ref, rubric, data');
            case campaign_calculator::KIND_VALIDATED:
                return \mod_ose\local\verification\verification_manager::validated_lines($campaignid, $agentid);
        }
        return null;
    }

    /**
     * Calcule les résultats d'un agent.
     *
     * @param campaign_calculator $calculator Calculateur.
     * @param \stdClass $agent Agent.
     * @param string[] $kinds Jeux.
     * @return array Jeu => période => identifiant => ['value', 'error'] ; un jeu sans lignes est absent.
     */
    public static function compute(campaign_calculator $calculator, \stdClass $agent, array $kinds): array {
        $results = [];
        foreach ($kinds as $kind) {
            $lines = self::lines($kind, (int) $agent->campaignid, (int) $agent->id);
            if ($lines === null) {
                continue;
            }
            // Le jeu validé ne compte le congé que si le validateur l'a fixé (P1).
            $seen = $kind === campaign_calculator::KIND_VALIDATED
                ? \mod_ose\local\verification\verification_manager::validated_agent($agent) : $agent;
            $prepared = $calculator->prepare($lines, $seen);
            $computed = $calculator->agent($seen, $prepared);
            $results[$kind] = campaign_calculator::results($computed);
            if ($kind === campaign_calculator::KIND_VALIDATED) {
                // Le jeu validé porte aussi le bilan de paiement de l'agent.
                $results[$kind][campaign_calculator::MODE_REALISED] += \mod_ose\local\output\payment::results(
                    $calculator,
                    $seen,
                    $prepared,
                    $computed[campaign_calculator::MODE_REALISED]
                );
            }
        }
        return $results;
    }

    /**
     * Résultats enregistrés d'un agent.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param string[] $kinds Jeux.
     * @return array Jeu => période => identifiant => enregistrement.
     */
    public static function stored(int $campaignid, int $agentid, array $kinds = campaign_calculator::KINDS): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($kinds, SQL_PARAMS_NAMED);
        $params += ['campaignid' => $campaignid, 'agentid' => $agentid];
        $stored = [];
        $rows = $DB->get_records_select(
            'ose_result',
            "campaignid = :campaignid AND agentid = :agentid AND kind $insql",
            $params,
            'id'
        );
        foreach ($rows as $row) {
            $stored[$row->kind][$row->mode][$row->item] = $row;
        }
        return $stored;
    }

    /**
     * Deux valeurs enregistrables sont-elles égales au dix-millième ?
     *
     * @param mixed $a Valeur.
     * @param mixed $b Valeur.
     * @return bool
     */
    public static function same($a, $b): bool {
        if ($a === null || $a === '' || $b === null || $b === '') {
            return ($a === null || $a === '') && ($b === null || $b === '');
        }
        return decimal::of($a)->round()->cmp(decimal::of($b)->round()) === 0;
    }

    /**
     * Écarts entre des résultats calculés et ceux qui sont enregistrés.
     *
     * @param array $computed Jeu => période => identifiant => ['value', 'error'].
     * @param array $stored Jeu => période => identifiant => enregistrement.
     * @param string[] $kinds Jeux recalculés : leurs résultats enregistrés sans équivalent disparaissent.
     * @return array[] [kind, mode, item, old (enregistrement|null), new (['value', 'error']|null)].
     */
    public static function diff(array $computed, array $stored, array $kinds): array {
        $changes = [];
        foreach ($kinds as $kind) {
            foreach ($computed[$kind] ?? [] as $mode => $items) {
                foreach ($items as $item => $new) {
                    $old = $stored[$kind][$mode][$item] ?? null;
                    if ($old && self::same($old->value, $new['value']) && (string) $old->error === (string) $new['error']) {
                        continue;
                    }
                    $changes[] = ['kind' => $kind, 'mode' => $mode, 'item' => $item, 'old' => $old, 'new' => $new];
                }
            }
            foreach ($stored[$kind] ?? [] as $mode => $items) {
                foreach ($items as $item => $old) {
                    if (!isset($computed[$kind][$mode][$item])) {
                        $changes[] = ['kind' => $kind, 'mode' => $mode, 'item' => $item, 'old' => $old, 'new' => null];
                    }
                }
            }
        }
        return $changes;
    }

    /**
     * Écrit un écart.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param string $kind Jeu.
     * @param string $mode Période.
     * @param string $item Identifiant.
     * @param array|null $new ['value', 'error'], ou nul pour supprimer.
     * @param int $version Version du paramétrage.
     * @param int $now Instant.
     */
    public static function write(
        int $campaignid,
        int $agentid,
        string $kind,
        string $mode,
        string $item,
        ?array $new,
        int $version,
        int $now
    ): void {
        // Lire puis écrire sur un index unique : sous le verrou de l'agent et dans une
        // transaction, deux calculs simultanés ne créent jamais le même résultat deux fois.
        declaration_manager::locked($agentid, function () use ($campaignid, $agentid, $kind, $mode, $item, $new, $version, $now) {
            global $DB;

            $transaction = $DB->start_delegated_transaction();
            $key = ['campaignid' => $campaignid, 'agentid' => $agentid, 'kind' => $kind, 'mode' => $mode, 'item' => $item];
            $existing = $DB->get_record('ose_result', $key, 'id');
            if ($new === null) {
                if ($existing) {
                    $DB->delete_records('ose_result', ['id' => $existing->id]);
                }
            } else {
                $record = (object) ($key + ['value' => $new['value'], 'error' => $new['error'], 'configversion' => $version,
                    'timemodified' => $now]);
                if ($existing) {
                    $record->id = $existing->id;
                    $DB->update_record('ose_result', $record);
                } else {
                    $DB->insert_record('ose_result', $record);
                }
            }
            $transaction->allow_commit();
        });
    }

    /**
     * Recalcule et enregistre les résultats d'un agent, après la modification d'une de ses lignes
     * ou de ses attributs.
     *
     * @param int $campaignid Campagne.
     * @param int $agentid Agent.
     * @param string[] $kinds Jeux à recalculer.
     * @param campaign_calculator|null $calculator Calculateur, s'il est déjà construit.
     * @return int Nombre de résultats changés.
     */
    public static function refresh_agent(
        int $campaignid,
        int $agentid,
        array $kinds = campaign_calculator::KINDS,
        ?campaign_calculator $calculator = null
    ): int {
        // Calcul et écriture sous le verrou de l'agent : un calcul concurrent attend, puis repart
        // des résultats enregistrés par celui-ci.
        return declaration_manager::locked($agentid, function () use ($campaignid, $agentid, $kinds, $calculator): int {
            global $DB;

            $agent = $DB->get_record('ose_agent', ['id' => $agentid, 'campaignid' => $campaignid]);
            if (!$agent) {
                return 0;
            }
            $count = 0;
            $now = time();
            $transaction = $DB->start_delegated_transaction();
            foreach (self::calculators($campaignid, $kinds, $calculator) as [$groupcalculator, $groupkinds]) {
                $changes = self::diff(
                    self::compute($groupcalculator, $agent, $groupkinds),
                    self::stored($campaignid, $agentid, $groupkinds),
                    $groupkinds
                );
                foreach ($changes as $change) {
                    self::write(
                        $campaignid,
                        $agentid,
                        $change['kind'],
                        $change['mode'],
                        $change['item'],
                        $change['new'],
                        $groupcalculator->settings->version,
                        $now
                    );
                }
                $count += count($changes);
            }
            $transaction->allow_commit();
            return $count;
        });
    }

    /**
     * Calculateur de chaque groupe de jeux : le jeu déclaré suit le paramétrage en vigueur ; une fois
     * la campagne validée, les jeux validé et initial restent calculés sur la version figée à la
     * validation (settings::of_record()), quel que soit le calculateur donné.
     *
     * @param int $campaignid Campagne.
     * @param string[] $kinds Jeux demandés.
     * @param campaign_calculator|null $calculator Calculateur du paramétrage en vigueur, s'il est déjà construit.
     * @return array[] Liste de [calculateur, jeux].
     */
    public static function calculators(int $campaignid, array $kinds, ?campaign_calculator $calculator = null): array {
        $frozen = settings::frozen_version($campaignid);
        $live = $frozen ? array_values(array_diff($kinds, campaign_calculator::FROZEN_KINDS)) : array_values($kinds);
        $fixed = $frozen ? array_values(array_intersect($kinds, campaign_calculator::FROZEN_KINDS)) : [];
        $groups = [];
        if ($live) {
            // Un calculateur construit sur la version figée (outils de la vérification) ne sert pas au
            // jeu déclaré, qui suit la version en vigueur.
            $stale = $calculator && $frozen && $calculator->settings->version === $frozen
                && $frozen !== \mod_ose\local\config\config_manager::current_version($campaignid);
            $groups[] = [$calculator && !$stale ? $calculator : new campaign_calculator(new settings($campaignid)), $live];
        }
        if ($fixed) {
            $groups[] = [
                $calculator && $calculator->settings->version === $frozen ? $calculator
                    : new campaign_calculator(settings::of_record($campaignid)),
                $fixed,
            ];
        }
        return $groups;
    }
}
