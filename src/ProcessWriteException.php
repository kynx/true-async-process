<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use function sprintf;

final class ProcessWriteException extends ProcessException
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
