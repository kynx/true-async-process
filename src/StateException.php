<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use function sprintf;

/**
 * Thrown when process is not in a state that supports the requested operation
 */
final class StateException extends ProcessException
{
    public static function notRunning(array|string $command): self
    {
        return new self($command, sprintf("%s is not running", self::getCommandString($command)));
    }
}
