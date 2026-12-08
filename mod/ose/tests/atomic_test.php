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
 * Deux requêtes simultanées sont simulées par une seconde connexion à la base : les verrous de
 * PostgreSQL et de MariaDB appartiennent à la connexion, et une écriture non validée n'est vue
 * que de la sienne. PHP n'exécutant qu'un fil, la seconde « requête » agit entre deux étapes de
 * la première, pas en même temps qu'elle.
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

    /**
     * Seconde connexion à la base, comme celle d'une autre requête.
     *
     * @return \moodle_database
     */
    private function other_connection(): \moodle_database {
        global $CFG;

        $db = \moodle_database::get_driver_instance($CFG->dbtype, $CFG->dblibrary);
        $db->connect($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, $CFG->dbname, $CFG->prefix, $CFG->dboptions ?? []);
        return $db;
    }

    /**
     * Verrou d'un agent pris par une autre requête : la fabrique de verrous est créée sur la
     * seconde connexion, à qui le verrou appartient donc.
     *
     * @param \moodle_database $other Seconde connexion.
     * @param int $agentid Agent.
     * @return \core\lock\lock
     */
    private function lock_elsewhere(\moodle_database $other, int $agentid): \core\lock\lock {
        global $DB;

        $mine = $DB;
        $DB = $other;
        try {
            $class = \core\lock\lock_config::get_lock_factory_class();
            $lock = (new $class('mod_ose_declaration'))->get_lock('ose_declaration_' . $agentid, 0);
        } finally {
            $DB = $mine;
        }
        $this->assertNotFalse($lock, 'L\'autre requête prend le verrou.');
        return $lock;
    }

    /**
     * Ce qu'écrit l'action n'est visible d'une autre requête qu'une fois l'action finie, et
     * alors entièrement : l'autre requête ne lit jamais un état à moitié écrit, et le trouve
     * écrit dès que le verrou est rendu.
     */
    public function test_other_request_sees_all_or_nothing(): void {
        $other = $this->other_connection();
        try {
            $seen = declaration_manager::locked(51, function () use ($other): array {
                global $DB;

                foreach (['first', 'second'] as $action) {
                    $DB->insert_record('ose_log', (object) ['oseid' => 0, 'campaignid' => 0, 'action' => $action,
                        'objecttype' => 'agent', 'objectid' => 51, 'detail' => '', 'userid' => 0, 'timecreated' => time()]);
                }
                return [$DB->count_records('ose_log', ['objectid' => 51]), $other->count_records('ose_log', ['objectid' => 51])];
            });
            $this->assertSame([2, 0], $seen, 'Pendant l\'action, l\'autre requête ne voit rien.');
            $this->assertSame(2, $other->count_records('ose_log', ['objectid' => 51]), 'Après, elle voit tout.');
        } finally {
            $other->dispose();
        }
    }

    /**
     * Agent verrouillé par une autre requête : l'action attend, puis renonce sans rien écrire,
     * avec un message qui invite à réessayer ; une fois le verrou rendu, elle passe.
     */
    public function test_waits_for_other_request(): void {
        global $DB;

        $other = $this->other_connection();
        $lock = null;
        try {
            $lock = $this->lock_elsewhere($other, 52);
            $start = time();
            try {
                declaration_manager::locked(52, function () use ($DB): void {
                    $DB->insert_record('ose_log', (object) ['oseid' => 0, 'campaignid' => 0, 'action' => 'blocked',
                        'objecttype' => 'agent', 'objectid' => 52, 'detail' => '', 'userid' => 0, 'timecreated' => time()]);
                });
                $this->fail('L\'action ne passe pas tant que l\'autre requête tient le verrou.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:declarationlocked', $e->errorcode);
            }
            $this->assertGreaterThanOrEqual(5, time() - $start, 'L\'action a attendu avant de renoncer.');
            $this->assertFalse($DB->record_exists('ose_log', ['action' => 'blocked']));

            $lock->release();
            $lock = null;
            $this->assertTrue(declaration_manager::locked(52, static function (): bool {
                return true;
            }));
        } finally {
            if ($lock) {
                $lock->release();
            }
            $other->dispose();
        }
    }
}
