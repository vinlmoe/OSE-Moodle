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
 * Exécution d'une action sous un verrou, dans une transaction validée avant que le verrou ne
 * soit rendu.
 *
 * L'ordre compte. Si la transaction est validée après la libération du verrou, celui qui prend
 * le verrou juste après lit encore l'état d'avant (lecture validée sur PostgreSQL comme sur
 * MariaDB) : son contrôle de version passe, et deux décisions s'appliquent à la même ligne.
 *
 * La transaction n'est ouverte que s'il n'y en a pas déjà une : une annulation imbriquée
 * annulerait aussi celle de l'appelant, qui n'a peut-être pas fini. Quand l'appelant tient déjà
 * une transaction, c'est à lui de la valider ; il ne doit alors pas l'avoir ouverte avant de
 * prendre le verrou.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class atomic {
    /**
     * Exécute une action sous un verrou de Moodle, dans une transaction.
     *
     * @param string $factory Type de verrou (lock_config::get_lock_factory).
     * @param string $resource Ressource verrouillée.
     * @param callable $action Action.
     * @param string $error Clé de l'erreur si le verrou n'est pas obtenu.
     * @return mixed Ce que rend l'action.
     */
    public static function locked(string $factory, string $resource, callable $action, string $error = 'error:locktimeout') {
        $lock = \core\lock\lock_config::get_lock_factory($factory)->get_lock($resource, 10);
        if (!$lock) {
            throw new \moodle_exception($error, 'mod_ose');
        }
        try {
            return self::run($action);
        } finally {
            $lock->release();
        }
    }

    /**
     * Exécute une action dans une transaction, ouverte seulement s'il n'y en a pas déjà une.
     *
     * @param callable $action Action.
     * @return mixed Ce que rend l'action.
     */
    public static function run(callable $action) {
        global $DB;

        $transaction = $DB->is_transaction_started() ? null : $DB->start_delegated_transaction();
        try {
            $result = $action();
        } catch (\Throwable $e) {
            if ($transaction) {
                $transaction->rollback($e);
            }
            throw $e;
        }
        if ($transaction) {
            $transaction->allow_commit();
        }
        return $result;
    }
}
