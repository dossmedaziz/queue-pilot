<?php

namespace Dossmedaziz\QueuePilot\Support;

final class Truncator
{
    /**
     * Truncate a string to at most $maxBytes bytes (UTF-8 safe), appending a
     * marker that says how much was dropped.
     */
    public static function bytes(?string $value, int $maxBytes): ?string
    {
        if ($value === null || $maxBytes <= 0 || strlen($value) <= $maxBytes) {
            return $value;
        }

        $dropped = strlen($value) - $maxBytes;

        return mb_strcut($value, 0, $maxBytes, 'UTF-8')."\n…[truncated {$dropped} bytes]";
    }
}
