<?php

namespace Dossmedaziz\QueuePilot\Support;

/**
 * Parses the class and message out of a stringified exception, as stored in
 * Laravel's failed_jobs.exception column ("Class: message in file:line ...").
 */
final class ExceptionParser
{
    /**
     * @return array{class: string|null, message: string|null}
     */
    public static function parse(?string $exception): array
    {
        if ($exception === null || trim($exception) === '') {
            return ['class' => null, 'message' => null];
        }

        if (preg_match('/^(?<class>[A-Za-z_\x80-\xff][\w\\\\\x80-\xff]*)(?:: (?<message>.*?))? in \S+:\d+\s*(?:\R|$)/s', ltrim($exception), $m) === 1) {
            return ['class' => $m['class'], 'message' => isset($m['message']) && $m['message'] !== '' ? $m['message'] : null];
        }

        $firstLine = strtok(ltrim($exception), "\r\n");

        return ['class' => null, 'message' => $firstLine === false ? null : $firstLine];
    }
}
