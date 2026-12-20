<?php

namespace Dossmedaziz\QueuePilot\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Connection;

/**
 * Driver-specific SQL fragments used by aggregate queries.
 */
final class Sql
{
    /**
     * Milliseconds between two timestamp SQL expressions ($to - $from).
     * Pass column names through Sql::column() first.
     */
    public static function diffMs(Connection $connection, string $from, string $to): Expression
    {
        return $connection->raw(match ($connection->getDriverName()) {
            'sqlite' => "((julianday({$to}) - julianday({$from})) * 86400000.0)",
            'mysql', 'mariadb' => "(TIMESTAMPDIFF(MICROSECOND, {$from}, {$to}) / 1000)",
            'pgsql' => "(EXTRACT(EPOCH FROM ({$to} - {$from})) * 1000)",
            'sqlsrv' => "DATEDIFF_BIG(millisecond, {$from}, {$to})",
            default => "({$to} - {$from})",
        });
    }

    /**
     * A wrapped (quoted, prefixed) column name.
     */
    public static function column(Connection $connection, string $column): string
    {
        return $connection->getQueryGrammar()->wrap($column);
    }

    /**
     * A timestamp column truncated to the minute or hour, as a
     * "Y-m-d H:i:00" string.
     */
    public static function truncate(Connection $connection, string $column, string $unit): Expression
    {
        $column = $connection->getQueryGrammar()->wrap($column);
        $hour = $unit === 'hour';

        return $connection->raw(match ($connection->getDriverName()) {
            'sqlite' => "strftime('".($hour ? '%Y-%m-%d %H:00:00' : '%Y-%m-%d %H:%M:00')."', {$column})",
            'mysql', 'mariadb' => "DATE_FORMAT({$column}, '".($hour ? '%Y-%m-%d %H:00:00' : '%Y-%m-%d %H:%i:00')."')",
            'pgsql' => "to_char(date_trunc('".($hour ? 'hour' : 'minute')."', {$column}), 'YYYY-MM-DD HH24:MI:SS')",
            'sqlsrv' => "FORMAT({$column}, '".($hour ? 'yyyy-MM-dd HH:00:00' : 'yyyy-MM-dd HH:mm:00')."')",
            default => $column,
        });
    }
}
