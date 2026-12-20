<?php

namespace Dossmedaziz\QueuePilot\Actions;

use RuntimeException;

/**
 * An action that cannot be performed for a reason the user should see
 * (the message is shown as-is in the dashboard and on the console).
 */
class ActionException extends RuntimeException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
