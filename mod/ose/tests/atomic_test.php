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

use mod_ose\local\atomic;
use mod_ose\local\declaration\declaration_manager;

/**
 * Verrou et transaction : la transaction est validée avant que le verrou ne soit rendu,
 * annulée si l'action échoue, et le verrou d'un agent se reprend sans attendre dans la même
 * requête.
 *
 * Ces tests désactivent la transaction propre à chaque test PHPUnit : avec elle, aucune
 * transaction du module ne serait réellement ouverte ni validée.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\atomic
 * @covers    \mod_ose\local\declaration\declaration_manager
 */
final class atomic_test extends \advanced_testcase {
    /**
     * Préparation.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    /**
     * Le verrou est-il libre ? Le prend et le rend aussitôt.
     *
     * @param int $agentid Agent.
     * @return bool
     */
    private function free(int $agentid): bool {
        $lock = \core\lock\lock_config::get_lock_factory('mod_ose_declaration')->get_lock('ose_declaration_' . $agentid, 0);
        if (!$lock) {
            return false;
        }
        $lock->release();
        return true;
    }

    /**
     * L'action s'exécute dans une transaction, validée avant le retour : rien ne reste ouvert
     * quand le verrou est rendu.
     */
    public function test_commits_before_release(): void {
        global $DB;

        $this->assertFalse($DB->is_transaction_started());
        $inside = declaration_manager::locked(41, function () use ($DB): array {
            $id = $DB->insert_record('ose_log', (object) ['oseid' => 0, 'campaignid' => 0, 'action' => 'test',
                'objecttype' => 'agent', 'objectid' => 41, 'detail' => '', 'userid' => 0, 'timecreated' => time()]);
            return [$DB->is_transaction_started(), $id];
        });
        [$transaction, $id] = $inside;
        $this->assertTrue($transaction, 'L\'action tourne dans une transaction.');
        $this->assertFalse($DB->is_transaction_started(), 'La transaction est validée avant le retour.');
        $this->assertTrue($DB->record_exists('ose_log', ['id' => $id]));
        $this->assertTrue($this->free(41), 'Le verrou est rendu.');
    }

    /**
     * Une action qui échoue n'écrit rien et rend le verrou.
     */
    public function test_rolls_back_on_failure(): void {
        global $DB;

        try {
            declaration_manager::locked(42, function () use ($DB): void {
                $DB->insert_record('ose_log', (object) ['oseid' => 0, 'campaignid' => 0, 'action' => 'rollback',
                    'objecttype' => 'agent', 'objectid' => 42, 'detail' => '', 'userid' => 0, 'timecreated' => time()]);
                throw new \moodle_exception('error:statechanged', 'mod_ose');
            });
            $this->fail('L\'exception de l\'action remonte.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:statechanged', $e->errorcode);
        }
        $this->assertFalse($DB->is_transaction_started());
        $this->assertFalse($DB->record_exists('ose_log', ['action' => 'rollback']));
        $this->assertTrue($this->free(42));
    }

    /**
     * Une action sous verrou peut en appeler une autre sur le même agent (un arbitrage qui
     * décide de ses lignes) : le verrou n'est pas repris, et la transaction extérieure couvre
     * tout, validée une seule fois à la sortie.
     */
    public function test_reentrant(): void {
        global $DB;

        $value = declaration_manager::locked(43, function () use ($DB): string {
            $inner = declaration_manager::locked_many([44, 43], function () use ($DB): bool {
                return $DB->is_transaction_started();
            });
            return $inner && $DB->is_transaction_started() ? 'imbriqué' : 'hors transaction';
        });
        $this->assertSame('imbriqué', $value);
        $this->assertFalse($DB->is_transaction_started());
        $this->assertTrue($this->free(43));
        $this->assertTrue($this->free(44));
    }

    /**
     * Dans une transaction de l'appelant, aucune n'est ouverte ni validée : c'est à l'appelant
     * de le faire, et une annulation n'emporte pas son travail en cours.
     */
    public function test_joins_caller_transaction(): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        atomic::run(function () use ($DB): void {
            $DB->insert_record('ose_log', (object) ['oseid' => 0, 'campaignid' => 0, 'action' => 'joined',
                'objecttype' => 'agent', 'objectid' => 45, 'detail' => '', 'userid' => 0, 'timecreated' => time()]);
        });
        $this->assertTrue($DB->is_transaction_started());
        $transaction->allow_commit();
        $this->assertTrue($DB->record_exists('ose_log', ['action' => 'joined']));
    }
}
