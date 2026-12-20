<?php

namespace Dossmedaziz\QueuePilot\Support;

use Closure;
use Illuminate\Database\ConnectionInterface;

/**
 * Runs statements that are allowed to fail without poisoning the caller's
 * transaction.
 *
 * On PostgreSQL any failed statement aborts the whole surrounding
 * transaction ("current transaction is aborted"), so a tracking write that
 * fails inside a transaction opened by a job (or by the app around a
 * dispatch) would break that transaction. Inside a transaction the callback
 * runs in a savepoint, which is rolled back on its own if it fails; outside
 * one it simply runs.
 */
final class Savepoint
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function run(ConnectionInterface $connection, Closure $callback): mixed
    {
        if ($connection->transactionLevel() === 0) {
            return $callback();
        }

        return $connection->transaction(fn () => $callback());
    }
}
