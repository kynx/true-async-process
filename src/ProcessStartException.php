<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use function sprintf;

/**
 * Thrown when a process fails to start
 */
final class ProcessStartException extends ProcessException
{
    public static function failedToStart(array|string $command, int $type, string $message): self
    {
        return new self(
            $command,
            sprintf(
                "%s failed to start: %s",
                self::getCommandString($command),
                $message
            ),
            $type
        );
    }
}
