<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use RuntimeException;
use Throwable;

use function json_encode;

use const JSON_UNESCAPED_SLASHES;

/**
 * Base class for catchable exceptions thrown by processes
 */
abstract class ProcessException extends RuntimeException
{
    public readonly array|string $command;

    protected function __construct(
        array|string $command,
        string $message = "",
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->command = $command;
    }

    protected static function getCommandString(array|string $command): string
    {
        return (string) json_encode($command, JSON_UNESCAPED_SLASHES);
    }
}
