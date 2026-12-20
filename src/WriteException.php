<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use function sprintf;

/**
 * Thrown when the process's STDIN cannot be written to
 */
final class WriteException extends ProcessException
{
    public static function invalidBytes(array|string $command, int $expected, int $actual): self
    {
        return new self(
            $command,
            sprintf(
                "%s write failed: %d of %d bytes written",
                self::getCommandString($command),
                $actual,
                $expected
            ),
        );
    }
}
