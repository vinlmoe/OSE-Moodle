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

use mod_ose\local\declaration\declaration_manager;
use mod_ose\local\source\batch_manager;

/**
 * Compteurs du suivi d'une campagne et actions en attente du gestionnaire, affichés sur sa page
 * d'arrivée.
 *
 * Chaque compteur est une requête groupée : la page ne parcourt jamais les agents un à un.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_counters {
    /** Phase pendant laquelle chaque échéance court : passée cette phase, elle n'est plus suivie. */
    const DEADLINE_PHASES = [
        'sourcesdue' => [campaign_manager::STATE_PREPARATION, campaign_manager::STATE_COLLECTE],
        'declarationsdue' => [campaign_manager::STATE_PREPARATION, campaign_manager::STATE_COLLECTE,
            campaign_manager::STATE_CONTROLE, campaign_manager::STATE_DECLARATION],
        'verificationdue' => [campaign_manager::STATE_PREPARATION, campaign_manager::STATE_COLLECTE,
            campaign_manager::STATE_CONTROLE, campaign_manager::STATE_DECLARATION, campaign_manager::STATE_VERIFICATION],
    ];

    /**
     * Compteurs d'une campagne, dans l'ordre d'affichage.
     *
     * @param \stdClass $campaign Campagne.
     * @return array Clé du libellé => valeur.
     */
    public static function get(\stdClass $campaign): array {
        global $DB;

        // Déclarations par état, en une requête.
        $states = $DB->get_records_sql_menu(
            'SELECT state, COUNT(1) FROM {ose_declaration} WHERE campaignid = :campaignid GROUP BY state',
            ['campaignid' => $campaign->id]
        );
        $sum = static function (array $wanted) use ($states): int {
            $total = 0;
            foreach ($wanted as $state) {
                $total += (int) ($states[$state] ?? 0);
            }
            return $total;
        };
        $published = array_sum(array_map('intval', $states)) - (int) ($states[declaration_manager::STATE_UNPUBLISHED] ?? 0);
        $toverify = [declaration_manager::STATE_SUBMITTED, declaration_manager::STATE_INREVIEW,
            declaration_manager::STATE_AWAITING];

        return [
            'countsourcesexpected' => $DB->count_records('ose_source_def', ['campaignid' => $campaign->id]),
            'countsourcesreceived' => $DB->count_records_sql(
                'SELECT COUNT(DISTINCT sourcedefid)
                   FROM {ose_source_batch}
                  WHERE campaignid = :campaignid AND state IN (:s1, :s2, :s3)',
                ['campaignid' => $campaign->id, 's1' => batch_manager::STATE_SUBMITTED, 's2' => batch_manager::STATE_CHECKED,
                    's3' => batch_manager::STATE_ACCEPTED]
            ),
            'countsourcestocheck' => self::batches_to_check((int) $campaign->id),
            'countdeclarationspublished' => $published,
            // Soumises : toutes celles que l'agent a déposées, qu'elles soient vérifiées ou non.
            'countdeclarationssubmitted' => $sum(array_merge($toverify, [declaration_manager::STATE_VALIDATED])),
            'countdeclarationstoverify' => $sum($toverify),
            'countdeclarationsvalidated' => $sum([declaration_manager::STATE_VALIDATED]),
            'countreopenings' => $DB->count_records_select(
                'ose_reopening',
                'campaignid = :campaignid AND deadline > :now',
                ['campaignid' => $campaign->id, 'now' => time()]
            ),
        ];
    }

    /**
     * Nombre de dépôts contrôlés qui attendent la décision du gestionnaire.
     *
     * @param int $campaignid Campagne.
     * @return int
     */
    public static function batches_to_check(int $campaignid): int {
        global $DB;

        return $DB->count_records('ose_source_batch', ['campaignid' => $campaignid, 'state' => batch_manager::STATE_CHECKED]);
    }

    /**
     * Actions en attente, la plus pressante d'abord : chacune avec son nombre et la liste déjà
     * filtrée qui permet de la traiter. Les actions à zéro et celles que l'utilisateur ne peut
     * pas traiter sont omises.
     *
     * @param \stdClass $campaign Campagne.
     * @param \context_module $context Contexte de l'activité.
     * @return array[] key (suffixe de la chaîne myaction_), count, url.
     */
    public static function actions(\stdClass $campaign, \context_module $context): array {
        global $DB;

        $campaignid = (int) $campaign->id;
        $base = ['id' => $context->instanceid, 'campaignid' => $campaignid];
        $url = static function (string $script, array $params = []) use ($base): \moodle_url {
            return new \moodle_url('/mod/ose/' . $script, $base + $params);
        };
        $actions = [];
        $add = static function (string $key, int $count, \moodle_url $target) use (&$actions): void {
            if ($count > 0) {
                $actions[] = ['key' => $key, 'count' => $count, 'url' => $target];
            }
        };

        if (has_capability('mod/ose:prefill', $context)) {
            $add('prefillblocking', self::prefill_blocking($campaign), $url('prefill.php'));
        }
        if (has_capability('mod/ose:managesources', $context)) {
            $add('batches', self::batches_to_check($campaignid), $url('sources.php', ['status' => batch_manager::STATE_CHECKED]));
            $add('names', $DB->count_records('ose_unmatched', ['campaignid' => $campaignid,
                'status' => \mod_ose\local\matching\name_matcher::STATUS_PENDING]), $url('names.php'));
        }
        if (has_capability('mod/ose:prefill', $context)) {
            $add('linechanges', $DB->count_records('ose_line_change', ['campaignid' => $campaignid,
                'state' => \mod_ose\local\prefill\source_changes::STATE_PENDING]), $url('line_changes.php'));
            $add('proposals', $DB->count_records('ose_prefill_proposal', ['campaignid' => $campaignid,
                'state' => \mod_ose\local\prefill\proposals::STATE_PENDING]), $url('prefill_proposals.php'));
        }
        if (has_capability('mod/ose:verify', $context)) {
            $verif = \mod_ose\local\verification\verification_view::counters($campaignid);
            $vocabulary = \mod_ose\local\verification\vocabulary::class;
            $queue = static function (array $params) use ($url): \moodle_url {
                return $url('verify_queue.php', $params);
            };
            $add('alert', $verif['alert'], $queue(['alert' => 1, 'pending' => 1]));
            $add('answers', $verif['answers'], $url('verify_requests.php', ['state' => $vocabulary::REQUEST_ANSWERED]));
            $add('tocheck', $verif['tocheck'], $queue(['status' => $vocabulary::STATUS_TOCHECK]));
            $add('incomplete', $verif['incomplete'], $queue(['status' => $vocabulary::STATUS_INCOMPLETE]));
            $add('ready', $verif['ready'], $url('verify_ready.php'));
        }
        if (has_any_capability(['mod/ose:manageappeals', 'mod/ose:verify'], $context)) {
            $claims = \mod_ose\local\output\claim_manager::class;
            $pending = $claims::pending($campaignid);
            $add('appeals', (int) ($pending[$claims::STATUS_APPEAL] ?? 0), $url(
                'claims.php',
                ['status' => $claims::STATUS_APPEAL]
            ));
            $add('republish', (int) ($pending[$claims::STATUS_REOPENED] ?? 0), $url(
                'claims.php',
                ['status' => $claims::STATUS_REOPENED]
            ));
        }
        if (has_any_capability(['mod/ose:validateplan', 'mod/ose:managecampaign'], $context)) {
            $add('plans', $DB->count_records('ose_plan', ['campaignid' => $campaignid,
                'state' => \mod_ose\local\plan\plan_manager::PLAN_SUBMITTED]), $url('plan_admin.php', ['filter' => 'submitted']));
        }
        return $actions;
    }

    /**
     * Cas des contrôles bloquants du dernier préremplissage, tant qu'il reste des initiales à
     * publier : après la publication, ils ne bloquent plus rien.
     *
     * @param \stdClass $campaign Campagne.
     * @return int
     */
    public static function prefill_blocking(\stdClass $campaign): int {
        global $DB;

        if (
            !in_array($campaign->state, \mod_ose\local\prefill\publisher::CAMPAIGN_STATES, true)
                || !\mod_ose\local\prefill\generator::latest_done((int) $campaign->id)
        ) {
            return 0;
        }
        $published = count(\mod_ose\local\prefill\publisher::published_agents((int) $campaign->id));
        if ($published >= $DB->count_records('ose_agent', ['campaignid' => $campaign->id, 'included' => 1])) {
            return 0;
        }
        $count = 0;
        foreach ((new \mod_ose\local\prefill\controls($campaign))->blocking() as $control) {
            $count += (int) $control->count;
        }
        return $count;
    }

    /**
     * Échéances dépassées : la date est passée et la campagne est encore dans la phase que
     * l'échéance borne.
     *
     * @param \stdClass $campaign Campagne.
     * @param int|null $now Instant.
     * @return bool[] Champ de l'échéance => dépassée.
     */
    public static function overdue(\stdClass $campaign, ?int $now = null): array {
        $now = $now ?? time();
        $result = [];
        foreach (self::DEADLINE_PHASES as $field => $phases) {
            $due = (int) ($campaign->$field ?? 0);
            // L'échéance est un jour : elle n'est dépassée qu'à la fin de ce jour.
            $result[$field] = $due && $now >= usergetmidnight($due) + DAYSECS && in_array($campaign->state, $phases, true);
        }
        return $result;
    }
}
