<?php

declare(strict_types=1);

namespace Kynx\TrueAsync\Process;

use DomainException;
use Throwable;

use function sprintf;

/**
 * @internal This exception should not be caught.
 *
 * @psalm-internal \Kynx\TrueAsync\Process
 * @psalm-internal \KynxTest\TrueAsync\Process
 */
final class SerializationException extends DomainException
{
    private function __construct(string $message = "", int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    public static function cannotSerialize(): self
    {
        return new self(sprintf('%s cannot be serialized', Process::class));
    }
}
